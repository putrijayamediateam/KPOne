<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ChevronRight, Info, Search, TriangleAlert } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';

import { openRow } from '@/composables/useRowLink';
import { handCostPerUnit } from '@/lib/hand-cost';
import { ringgitToSen, trimQuantity } from '@/lib/supplier-terms';

type Cost = {
    publicId: string;
    status: string;
    totalSen: number;
    total: string;
    perUnit: string;
    reason: string;
    note: string | null;
    reference: string | null;
    enteredBy: string;
    enteredAt: string;
    decidedBy: string | null;
    decidedAt: string | null;
    decisionReason: string | null;
    selfEntered: boolean;
    version: number;
    canCheck: boolean;
};
type Row = {
    publicId: string;
    skuCode: string;
    item: string;
    batch: string;
    branch: string;
    date: string;
    quantity: string;
    quantityScaled: number;
    unit: string;
    originalBasis: string;
    source: string;
    from: string;
    lastPaidSen: number | null;
    lastPaid: string | null;
    reversed: boolean;
    canEnter: boolean;
    acceptedId: string | null;
    history: Cost[];
};
const props = defineProps<{
    costs: {
        expectedBranchId: number;
        timezone: string;
        banner: string;
        filters: { q: string; state: string };
        counts: Record<string, number>;
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();
const reasons = [
    ['supplier_invoice_found', 'Supplier invoice found'],
    ['opening_price_list', 'Opening price list'],
    ['estimate_was_wrong', 'Estimate was wrong'],
    ['other', 'Other'],
];
const reasonOptions = reasons.map(([value, label]) => ({ value, label }));
const reasonLabel = (code: string) =>
    reasons.find(([value]) => value === code)?.[1] ?? code;
const q = ref(props.costs.filters.q);
const state = ref(props.costs.filters.state);
// Page review C (owner, 9 Dec 2026): state tiles in the blue top card, the list on the left and the chosen
// entry's work on the right. Same server filters and calls as before.
const stateOptions = [
    { value: 'all', label: 'All' },
    { value: 'needs_cost', label: 'No cost yet' },
    { value: 'waiting', label: 'Waiting for check' },
    { value: 'accepted', label: 'Accepted' },
];
const chooseState = (value: string) => {
    state.value = value;
    visit();
};
const waitingCost = (row: Row) =>
    row.history.find((cost) => cost.status === 'waiting') ?? null;
const acceptedCost = (row: Row) =>
    row.history.find((cost) => cost.publicId === row.acceptedId) ?? null;
const rowState = (row: Row) =>
    waitingCost(row)
        ? { label: 'Waiting for check', tone: 'accent' as const }
        : row.acceptedId
          ? { label: 'Accepted', tone: 'success' as const }
          : { label: 'No cost yet', tone: 'warning' as const };
// Prototype chip colours (owner, 22 Dec 2026: inventory pages identical to the prototype).
const chipClass = {
    warning:
        'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-200',
    accent: 'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-blue-500/15 dark:text-blue-200',
    success:
        'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-green-500/15 dark:text-green-200',
    danger: 'bg-[#fdecec] text-[#c7141f] dark:bg-red-500/15 dark:text-red-200',
};
const shownCost = (row: Row) => waitingCost(row) ?? acceptedCost(row);
// "3.6000" -> "3.60", "0.4550" -> "0.455": at least two decimals, no trailing zeros past them.
// "23 Dec 2026, 11:14 AM" -> "23 Dec".
const shortDay = (when: string) => when.split(' ').slice(0, 2).join(' ');
const shortRm = (perUnit: string) => perUnit.replace(/(\.\d\d\d*?)0+$/, '$1');
const singular = (unit: string) => unit.replace(/s$/, '');
const versusLast = (row: Row) => {
    const cost = shownCost(row);

    if (!cost || !row.lastPaidSen) {
        return null;
    }

    const change = Math.round(
        ((Number(cost.perUnit) * 100 - row.lastPaidSen) / row.lastPaidSen) *
            100,
    );

    return change === 0 ? 'same' : `${change > 0 ? '+' : ''}${change}%`;
};
const month = (when: string | null) =>
    when?.split(' ')[1]?.replace(',', '') ?? '';
const historyRows = computed(() => {
    const bySku = new Map<
        string,
        { key: string; sku: string; costs: Cost[] }
    >();

    for (const row of props.costs.rows) {
        const line = bySku.get(row.skuCode) ?? {
            key: row.skuCode,
            sku: `${row.skuCode} · ${row.item}`,
            costs: [],
        };
        line.costs.push(
            ...row.history.filter((cost) => cost.status !== 'waiting'),
        );
        bySku.set(row.skuCode, line);
    }

    return [...bySku.values()]
        .filter((line) => line.costs.length > 0)
        .map((line) => {
            const oldest = [...line.costs].reverse();

            return {
                key: line.key,
                sku: line.sku,
                trail: oldest
                    .map(
                        (cost) =>
                            `RM ${shortRm(cost.perUnit)} (${month(cost.decidedAt)})`,
                    )
                    .join(' → '),
                status: statusLabel(oldest[oldest.length - 1]),
                tone: (oldest[oldest.length - 1].status === 'accepted'
                    ? 'success'
                    : oldest[oldest.length - 1].status === 'rejected'
                      ? 'danger'
                      : 'accent') as keyof typeof chipClass,
            };
        });
});
const statusLabel = (cost: Cost) =>
    cost.status === 'accepted'
        ? 'Accepted'
        : cost.status === 'rejected'
          ? 'Rejected'
          : 'Waiting for a check';
const chosenId = ref<string | null>(props.costs.rows[0]?.publicId ?? null);
const chosen = computed(
    () =>
        props.costs.rows.find((row) => row.publicId === chosenId.value) ??
        props.costs.rows[0] ??
        null,
);
const detail = ref<HTMLElement | null>(null);
const costOpen = ref(false);
const choose = (row: Row) => {
    chosenId.value = row.publicId;
    costOpen.value = true;
    void nextTick(() => detail.value?.scrollIntoView({ block: 'start' }));
};

const visit = (page = 1) =>
    router.get(
        '/inventory/hand-costs',
        { q: q.value, state: state.value, page },
        { preserveScroll: true },
    );
const selected = ref<Row | null>(null);
const amount = ref('');
const entry = useForm({
    expected_branch_id: props.costs.expectedBranchId,
    movement_public_id: '',
    lock_version: 0,
    idempotency_key: '',
    cost_total_sen: null as number | null,
    reason_code: '',
    note: '',
    reference: '',
});
const parsedSen = computed(() => {
    const sen = ringgitToSen(amount.value);

    return typeof sen === 'number' && sen <= 999999999999 ? sen : null;
});
const perUnit = computed(() =>
    parsedSen.value === null || !selected.value
        ? null
        : handCostPerUnit(parsedSen.value, selected.value.quantityScaled),
);
watch(
    [amount, () => entry.reason_code, () => entry.note, () => entry.reference],
    () => {
        entry.idempotency_key = crypto.randomUUID();
    },
);
let entryTrigger: HTMLElement | null = null;
let checkTrigger: HTMLElement | null = null;
const start = (row: Row) => {
    entryTrigger =
        document.activeElement instanceof HTMLElement
            ? document.activeElement
            : null;
    selected.value = row;
    amount.value = '';
    entry.reset();
    entry.clearErrors();
    entry.expected_branch_id = props.costs.expectedBranchId;
    entry.movement_public_id = row.publicId;
    entry.idempotency_key = crypto.randomUUID();
};
const focusError = () =>
    nextTick(() => {
        const invalid = document.querySelector<HTMLElement>(
            '[role="dialog"] [aria-invalid="true"]',
        );
        const alert = document.querySelector<HTMLElement>(
            '[role="dialog"] [role="alert"]',
        );
        (invalid ?? alert)?.focus();
    });
const send = () => {
    entry.cost_total_sen = parsedSen.value;
    entry.post('/inventory/hand-costs', {
        preserveScroll: true,
        onSuccess: () => {
            selected.value = null;
        },
        onFinish: () => {
            if (entry.hasErrors) {
                void focusError();
            }
        },
    });
};
const checking = ref<{
    row: Row;
    cost: Cost;
    status: 'accepted' | 'rejected';
} | null>(null);
const decision = useForm({
    expected_branch_id: props.costs.expectedBranchId,
    lock_version: 1,
    idempotency_key: '',
    status: '',
    reason: '',
});
watch(
    () => decision.reason,
    () => {
        decision.idempotency_key = crypto.randomUUID();
    },
);
const check = (row: Row, cost: Cost, status: 'accepted' | 'rejected') => {
    checkTrigger =
        document.activeElement instanceof HTMLElement
            ? document.activeElement
            : null;
    checking.value = { row, cost, status };
    decision.reset();
    decision.clearErrors();
    decision.expected_branch_id = props.costs.expectedBranchId;
    decision.lock_version = cost.version;
    decision.status = status;
    decision.idempotency_key = crypto.randomUUID();
};
const decide = () => {
    if (!checking.value) {
        return;
    }

    decision.post(
        `/inventory/hand-costs/${checking.value.cost.publicId}/decision`,
        {
            preserveScroll: true,
            onSuccess: () => {
                checking.value = null;
            },
            onFinish: () => {
                if (decision.hasErrors) {
                    void focusError();
                }
            },
        },
    );
};
watch(selected, (value, old) => {
    if (!value && old) {
        nextTick(() =>
            (entryTrigger?.isConnected
                ? entryTrigger
                : document.getElementById(`hand-entry-${old.publicId}`)
            )?.focus(),
        );
    }
});
watch(checking, (value, old) => {
    if (!value && old) {
        nextTick(() =>
            (checkTrigger?.isConnected
                ? checkTrigger
                : document.getElementById(`hand-entry-${old.row.publicId}`)
            )?.focus(),
        );
    }
});
watch(
    () => props.costs.expectedBranchId,
    () => {
        selected.value = null;
        checking.value = null;
    },
);
</script>

<template>
    <Head title="Costs to fill in" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader class="text-base" title="Inventory" hide-branch>
        </PageHeader>
        <InventoryHubTabs hub="purchasing" current="bills" sub="costs" />

        <!-- UI parity (owner, 18-20 Dec 2026): the prototype's "Costs to fill in" card with Source and Last price paid,
             then the Cost history card. The state filter and search sit small in the card header; the work opens in a pop-up. -->
        <section
            class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            data-testid="hand-cost-table"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold">Costs to fill in</h2>
                    <p class="text-xs text-muted-foreground">
                        Stock that came in without a cost (opening stock, or a
                        delivery with no price). One person types the cost from
                        the supplier invoice, another person checks it against
                        that invoice and the last price paid. Only then it
                        counts in stock value.
                    </p>
                </div>
                <form
                    class="relative"
                    role="search"
                    data-testid="hand-cost-search-form"
                    @submit.prevent="visit()"
                >
                    <label for="hand-cost-search" class="sr-only"
                        >Search item, SKU or batch</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-[#6e6e73]"
                        aria-hidden="true"
                    />
                    <input
                        id="hand-cost-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search item, SKU or batch"
                        class="h-11 w-60 min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card pr-2.5 pl-8 text-[13px] lg:h-[34px] dark:border-white/25"
                    />
                </form>
            </div>
            <!-- Design A (owner, 23 Dec 2026): status as an underline row with counts, like Quotations. -->
            <div
                class="flex flex-wrap gap-x-[18px] border-b border-black/[0.08] dark:border-white/10"
                role="group"
                aria-label="Costs by status"
                data-testid="hand-cost-state-tabs"
            >
                <button
                    v-for="option in stateOptions"
                    :key="option.value"
                    type="button"
                    class="-mb-px min-h-11 border-b-2 py-1.5 text-[13px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-0"
                    :class="
                        state === option.value
                            ? 'border-[#006ae0] font-semibold text-[#006ae0]'
                            : 'border-transparent text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="state === option.value"
                    @click="chooseState(option.value)"
                >
                    {{ option.label }}
                    <span
                        class="ml-1 inline-block rounded-full px-1.5 text-xs leading-[18px] font-semibold tabular-nums"
                        :class="
                            option.value === 'needs_cost' ||
                            option.value === 'waiting'
                                ? 'bg-[#006ae0] text-white'
                                : 'bg-muted text-muted-foreground'
                        "
                        >{{ costs.counts[option.value] ?? 0 }}</span
                    >
                </button>
            </div>
            <p
                class="flex gap-1.5 text-xs font-medium text-[#8a5a00] dark:text-amber-200"
            >
                <Info class="mt-px size-3.5 shrink-0" aria-hidden="true" />{{
                    costs.banner
                }}
                Dates are in branch time ({{ costs.timezone }}).
            </p>
            <p
                v-if="costs.rows.length === 0"
                class="py-4 text-muted-foreground"
            >
                Nothing needs a cost.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[900px] text-left text-[13px]">
                    <thead>
                        <tr>
                            <th
                                class="min-w-[200px] px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Product
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Qty
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                From
                            </th>
                            <th
                                class="min-w-[140px] px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Cost
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium whitespace-nowrap text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Last paid
                            </th>
                            <th
                                class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Status
                            </th>
                            <th
                                class="w-px px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                            >
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in costs.rows"
                            :key="row.publicId"
                            class="cursor-pointer align-middle hover:bg-muted/40 [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                            data-testid="hand-cost-row"
                            @click="openRow($event, () => choose(row))"
                        >
                            <td class="px-1.5 py-[9px]">
                                <span class="font-semibold">{{
                                    row.item
                                }}</span>
                                <div
                                    class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                                >
                                    {{ row.skuCode }} · Batch {{ row.batch }} ·
                                    {{ shortDay(row.date) }}
                                </div>
                            </td>
                            <td
                                class="px-1.5 py-[9px] whitespace-nowrap tabular-nums"
                            >
                                {{ trimQuantity(row.quantity) }} {{ row.unit }}
                            </td>
                            <td class="px-1.5 py-[9px]" :title="row.source">
                                <span
                                    class="inline-flex items-center gap-1.5 whitespace-nowrap"
                                    ><span
                                        class="size-[7px] shrink-0 rounded-full"
                                        :class="
                                            row.from === 'Opening stock'
                                                ? 'bg-[#8a8a93]'
                                                : 'bg-[#006ae0]'
                                        "
                                        aria-hidden="true"
                                    />{{ row.from }}</span
                                >
                            </td>
                            <td class="px-1.5 py-[9px] tabular-nums">
                                <template v-if="shownCost(row)"
                                    ><span
                                        class="font-semibold whitespace-nowrap"
                                        >RM
                                        {{ shortRm(shownCost(row)!.perUnit) }} /
                                        {{ singular(row.unit) }}</span
                                    ><span
                                        v-if="versusLast(row)"
                                        class="ml-1 text-xs text-[#6e6e73] dark:text-muted-foreground"
                                        >{{ versusLast(row) }} vs last</span
                                    >
                                    <div
                                        class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                                    >
                                        {{
                                            [
                                                shownCost(row)!.reference,
                                                shownCost(row)!.enteredBy,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                    </div></template
                                ><span v-else class="text-[#6e6e73]">—</span>
                            </td>
                            <td
                                class="px-1.5 py-[9px] whitespace-nowrap tabular-nums"
                            >
                                <template v-if="row.lastPaid"
                                    >RM {{ row.lastPaid }} /
                                    {{ singular(row.unit) }}</template
                                ><span v-else class="text-[#6e6e73]">—</span>
                            </td>
                            <td class="px-1.5 py-[9px]">
                                <span
                                    class="inline-block rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap"
                                    :class="chipClass[rowState(row).tone]"
                                    >{{ rowState(row).label }}</span
                                >
                            </td>
                            <td
                                class="px-1.5 py-[9px] text-right whitespace-nowrap"
                            >
                                <!-- Owner, 23 Dec 2026: one button per row; the row itself opens the entry. -->
                                <button
                                    v-if="waitingCost(row)?.canCheck"
                                    type="button"
                                    class="inline-flex min-h-11 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white hover:bg-[#006ae0]/90 lg:min-h-0"
                                    data-testid="hand-cost-row-match"
                                    @click.stop="
                                        check(
                                            row,
                                            waitingCost(row)!,
                                            'accepted',
                                        )
                                    "
                                >
                                    Check
                                </button>
                                <button
                                    v-else-if="
                                        row.canEnter && !waitingCost(row)
                                    "
                                    type="button"
                                    class="inline-flex min-h-11 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white hover:bg-[#006ae0]/90 lg:min-h-0"
                                    data-testid="hand-cost-row-enter"
                                    @click.stop="start(row)"
                                >
                                    {{
                                        row.acceptedId
                                            ? 'Replace cost'
                                            : 'Enter cost'
                                    }}
                                </button>
                                <ChevronRight
                                    class="ml-1 inline size-4 align-middle text-[#6e6e73]"
                                    aria-hidden="true"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section
            class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            data-testid="hand-cost-history"
        >
            <div>
                <h2 class="text-base font-bold">Cost history</h2>
                <p class="text-xs text-muted-foreground">
                    Every cost entered and checked for a SKU, oldest to newest,
                    so a jump is easy to see.
                </p>
            </div>
            <p
                v-if="historyRows.length === 0"
                class="text-[13px] text-muted-foreground"
            >
                No checked costs on this page yet.
            </p>
            <table v-else class="w-full text-left text-[13px]">
                <thead>
                    <tr>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            SKU
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            History
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Status
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="line in historyRows"
                        :key="line.key"
                        class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                    >
                        <td class="px-1.5 py-[9px] font-semibold">
                            {{ line.sku }}
                        </td>
                        <td class="px-1.5 py-[9px] tabular-nums">
                            {{ line.trail }}
                        </td>
                        <td class="px-1.5 py-[9px]">
                            <span
                                class="inline-block rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap"
                                :class="chipClass[line.tone]"
                                >{{ line.status }}</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <!-- prettier-ignore -->
        <div v-if="costs.rows.length > 0" v-show="costOpen" class="fixed inset-0 z-40 overflow-y-auto bg-black/40 p-4 sm:p-8" role="dialog" aria-modal="true" aria-label="Cost entry" data-testid="hand-cost-popup" @keydown.esc="costOpen = false" @click.self="costOpen = false"><div class="mx-auto flex max-w-3xl flex-col gap-2 rounded-[22px] bg-background p-3"><div class="flex justify-end"><Button size="sm" variant="outline" class="rounded-full" @click="costOpen = false">Close</Button></div>
            <section
                v-if="chosen"
                ref="detail"
                class="grid min-w-0 scroll-mt-4 gap-4"
                :aria-label="`${chosen.skuCode} · ${chosen.batch}`"
                data-testid="hand-cost-detail"
            >
                <div
                    class="grid gap-3 rounded-2xl bg-muted/60 p-4"
                >
                    <div>
                        <h2
                            :id="`hand-entry-${chosen.publicId}`"
                            tabindex="-1"
                            class="text-lg font-semibold break-words"
                        >
                            {{ chosen.item }}
                        </h2>
                        <p class="text-muted-foreground">
                            <span class="font-mono">{{ chosen.skuCode }}</span>
                            · Batch {{ chosen.batch }} · {{ chosen.branch }} ·
                            {{ chosen.date }}
                        </p>
                    </div>
                    <dl class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        <div class="rounded-xl bg-card/70 px-3 py-2">
                            <dd class="text-base font-semibold tabular-nums">
                                {{ trimQuantity(chosen.quantity) }}
                            </dd>
                            <dt class="text-xs text-muted-foreground">
                                {{ chosen.unit }} received
                            </dt>
                        </div>
                        <div class="rounded-xl bg-card/70 px-3 py-2">
                            <dd class="text-base font-semibold tabular-nums">
                                {{
                                    acceptedCost(chosen)
                                        ? `RM ${acceptedCost(chosen)?.total}`
                                        : '—'
                                }}
                            </dd>
                            <dt class="text-xs text-muted-foreground">
                                Accepted cost
                            </dt>
                        </div>
                        <div class="rounded-xl bg-card/70 px-3 py-2">
                            <dd class="text-base font-semibold tabular-nums">
                                {{
                                    waitingCost(chosen)
                                        ? `RM ${waitingCost(chosen)?.total}`
                                        : '—'
                                }}
                            </dd>
                            <dt class="text-xs text-muted-foreground">
                                Waiting for a check
                            </dt>
                        </div>
                    </dl>
                    <p class="text-[12.5px] text-muted-foreground">
                        {{ chosen.originalBasis }}
                    </p>
                    <p v-if="chosen.reversed" class="text-[12.5px]">
                        Receipt reversed. Its cost history is kept. A waiting
                        cost can be rejected, but cannot be accepted.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <template
                            v-if="
                                waitingCost(chosen)?.canCheck &&
                                !waitingCost(chosen)?.selfEntered
                            "
                        >
                            <Button
                                v-if="!chosen.reversed"
                                class="min-h-11 rounded-full lg:min-h-9"
                                @click="
                                    check(
                                        chosen,
                                        waitingCost(chosen)!,
                                        'accepted',
                                    )
                                "
                                >Accept RM
                                {{ waitingCost(chosen)?.total }}</Button
                            >
                            <Button
                                variant="outline"
                                class="min-h-11 rounded-full lg:min-h-9"
                                @click="
                                    check(
                                        chosen,
                                        waitingCost(chosen)!,
                                        'rejected',
                                    )
                                "
                                >Reject</Button
                            >
                        </template>
                        <Button
                            v-if="chosen.canEnter"
                            :variant="
                                waitingCost(chosen)?.canCheck
                                    ? 'outline'
                                    : 'default'
                            "
                            class="min-h-11 rounded-full lg:min-h-9"
                            @click="start(chosen)"
                            >{{
                                chosen.acceptedId
                                    ? 'Replace cost'
                                    : 'Enter cost'
                            }}</Button
                        >
                    </div>
                    <p
                        v-if="waitingCost(chosen)?.selfEntered"
                        class="text-[12.5px]"
                    >
                        You entered this, so someone else checks it.
                    </p>
                </div>

                <div
                    v-for="cost in [
                        waitingCost(chosen),
                        acceptedCost(chosen),
                    ].filter((item): item is Cost => item !== null)"
                    :key="cost.publicId"
                    class="grid gap-1 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h3 class="font-semibold">
                            {{
                                cost.status === 'waiting'
                                    ? 'Waiting cost'
                                    : 'Accepted cost'
                            }}
                        </h3>
                        <StatusBadge
                            :status="cost.status"
                            :tone="
                                cost.status === 'waiting' ? 'accent' : 'success'
                            "
                            :label="
                                cost.status === 'waiting'
                                    ? 'Entered by hand · waiting for a check'
                                    : cost.totalSen === 0
                                      ? 'Free (entered by hand)'
                                      : 'Entered by hand · accepted'
                            "
                        />
                    </div>
                    <p class="tabular-nums">
                        Total paid RM {{ cost.total }} · RM
                        {{ cost.perUnit }} per
                        {{ chosen.unit }}
                    </p>
                    <p class="text-muted-foreground">
                        {{ cost.enteredBy }} · {{ cost.enteredAt }} ·
                        {{ reasonLabel(cost.reason)
                        }}<template v-if="cost.reference">
                            · Reference: {{ cost.reference }}</template
                        >
                    </p>
                    <p v-if="cost.note" class="break-words">{{ cost.note }}</p>
                    <p
                        v-if="cost.status === 'accepted'"
                        class="text-muted-foreground"
                    >
                        Checked by {{ cost.decidedBy }} · {{ cost.decidedAt }}.
                        This accepted cost continues to count while a
                        replacement waits.
                    </p>
                </div>

                <section
                    v-if="chosen.history.length"
                    class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    aria-label="Cost history"
                >
                    <h3 class="font-semibold">
                        Cost history ({{ chosen.history.length }})
                    </h3>
                    <ol class="mt-2 grid gap-3">
                        <li
                            v-for="cost in chosen.history"
                            :key="cost.publicId"
                            class="space-y-0.5 border-l-2 border-border pl-3"
                        >
                            <p class="font-medium tabular-nums">
                                {{ statusLabel(cost) }} · RM {{ cost.total
                                }}<span
                                    v-if="cost.publicId === chosen.acceptedId"
                                >
                                    · Latest accepted</span
                                >
                            </p>
                            <p class="text-muted-foreground">
                                {{ cost.enteredBy }} · {{ cost.enteredAt }} ·
                                {{ reasonLabel(cost.reason) }}
                            </p>
                            <p v-if="cost.reference" class="break-words">
                                Reference: {{ cost.reference }}
                            </p>
                            <p v-if="cost.note" class="break-words">
                                {{ cost.note }}
                            </p>
                            <p
                                v-if="cost.decidedAt"
                                class="text-muted-foreground"
                            >
                                {{ cost.decidedBy }} · {{ cost.decidedAt }}
                            </p>
                            <p v-if="cost.decisionReason" class="break-words">
                                {{ cost.decisionReason }}
                            </p>
                        </li>
                    </ol>
                </section>
            </section>
        </div></div>

        <CompactPagination
            v-if="costs.lastPage > 1"
            :current-page="costs.page"
            :last-page="costs.lastPage"
            :total="costs.total"
            @change="visit"
        />
    </main>
    <Dialog
        :open="selected !== null"
        @update:open="
            (open) => {
                if (!open && !entry.processing) selected = null;
            }
        "
    >
        <DialogContent
            class="confirm-card form-card sm:max-w-[480px]"
            data-testid="hand-cost-sheet"
            @escape-key-down="
                (event) => {
                    if (entry.processing) event.preventDefault();
                }
            "
            @interact-outside="
                (event) => {
                    if (entry.processing) event.preventDefault();
                }
            "
        >
            <DialogTitle
                >{{ selected?.acceptedId ? 'Replace cost for' : 'Cost for' }}
                {{ selected?.skuCode }}</DialogTitle
            >
            <ConfirmHero
                :label="selected?.skuCode ?? ''"
                :value="selected?.item"
                :detail="`Batch ${selected?.batch} · ${trimQuantity(selected?.quantity ?? '')} ${selected?.unit}`"
            />
            <form v-if="selected" id="hand-cost-form" @submit.prevent="send">
                <div class="form-panel">
                    <DialogDescription class="sr-only"
                        >{{ selected?.item }} · Batch {{ selected?.batch }} ·
                        {{ trimQuantity(selected?.quantity ?? '') }}
                        {{ selected?.unit }}</DialogDescription
                    >
                    <p
                        v-if="entry.hasErrors"
                        role="alert"
                        tabindex="-1"
                        class="rounded-[10px] bg-[#fdecec] p-2.5 text-xs text-[#c7141f] dark:bg-red-500/15 dark:text-red-200"
                    >
                        {{ Object.values(entry.errors).join(' ') }}
                    </p>
                    <label class="flex flex-col gap-1 text-xs">
                        <span class="block font-medium">Total paid (RM)</span>
                        <input
                            id="hand-total"
                            v-model="amount"
                            inputmode="decimal"
                            autocomplete="off"
                            class="h-11 w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] tabular-nums lg:h-[34px] dark:border-white/25"
                            :disabled="entry.processing"
                            :aria-invalid="!!entry.errors.cost_total_sen"
                            aria-describedby="hand-unit"
                            required
                        />
                    </label>
                    <div class="flex flex-col gap-1 text-xs">
                        <span id="hand-reason-label" class="block font-medium"
                            >Why</span
                        >
                        <OperationalSelect
                            v-model="entry.reason_code"
                            :options="reasonOptions"
                            label="Why"
                            labelledby="hand-reason-label"
                            placeholder="Pick a reason"
                            :invalid="!!entry.errors.reason_code"
                            data-testid="hand-cost-reasons"
                            trigger-class="h-11 rounded-[10px] border-0 !border-[1px] border-solid border-[#8a8a93] !bg-card px-2.5 text-[13px] font-normal shadow-none data-[size=default]:h-11 lg:h-[34px] lg:data-[size=default]:h-[34px] dark:border-white/25"
                            :disabled="entry.processing"
                        />
                    </div>
                    <label class="flex flex-col gap-1 text-xs">
                        <span class="block font-medium"
                            >Invoice no. (optional)</span
                        >
                        <input
                            id="hand-reference"
                            v-model="entry.reference"
                            maxlength="200"
                            class="h-11 w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] lg:h-[34px] dark:border-white/25"
                            :disabled="entry.processing"
                            :aria-invalid="!!entry.errors.reference"
                        />
                    </label>
                    <label
                        v-if="entry.reason_code === 'other'"
                        class="flex flex-col gap-1 text-xs"
                    >
                        <span class="block font-medium">Note (required)</span>
                        <input
                            id="hand-note"
                            v-model="entry.note"
                            maxlength="200"
                            required
                            class="h-11 w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] lg:h-[34px] dark:border-white/25"
                            :disabled="entry.processing"
                            :aria-invalid="!!entry.errors.note"
                        />
                    </label>
                    <p
                        id="hand-unit"
                        class="text-xs text-muted-foreground tabular-nums"
                        aria-live="polite"
                        data-testid="hand-cost-preview"
                    >
                        <template v-if="perUnit !== null"
                            >= RM {{ perUnit }} per {{ selected.unit
                            }}<template v-if="parsedSen === 0"> (free)</template
                            >. </template
                        >From the supplier invoice. Another person checks it.
                    </p>
                </div>
                <div class="confirm-actions">
                    <Button
                        variant="outline"
                        type="button"
                        :disabled="entry.processing"
                        @click="selected = null"
                    >
                        Back
                    </Button>
                    <Button
                        type="submit"
                        :disabled="
                            entry.processing ||
                            parsedSen === null ||
                            !entry.reason_code
                        "
                    >
                        {{ entry.processing ? 'Saving…' : 'Save' }}
                    </Button>
                </div>
            </form></DialogContent
        >
    </Dialog>

    <Dialog
        :open="checking !== null"
        @update:open="
            (open) => {
                if (!open && !decision.processing) checking = null;
            }
        "
    >
        <DialogContent
            class="confirm-card form-card sm:max-w-[480px]"
            data-testid="hand-cost-check"
            @escape-key-down="
                (event) => {
                    if (decision.processing) event.preventDefault();
                }
            "
            @interact-outside="
                (event) => {
                    if (decision.processing) event.preventDefault();
                }
            "
        >
            <DialogTitle
                >Check cost for {{ checking?.row.skuCode }}</DialogTitle
            >
            <ConfirmHero
                label="Cost entered"
                :value="`RM ${checking?.cost.total}`"
                :detail="`${checking?.row.item} · batch ${checking?.row.batch}`"
            />
            <form v-if="checking" @submit.prevent="decide">
                <div class="form-panel">
                    <DialogDescription class="sr-only"
                        >{{ checking?.row.item }} · Batch
                        {{ checking?.row.batch }} ·
                        {{ trimQuantity(checking?.row.quantity ?? '') }}
                        {{ checking?.row.unit }}</DialogDescription
                    >
                    <dl class="grid grid-cols-3 gap-2 text-xs">
                        <div class="rounded-[10px] bg-muted/60 p-2.5">
                            <dt
                                class="text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Cost entered
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                RM {{ shortRm(checking.cost.perUnit) }} /
                                {{ singular(checking.row.unit) }}
                            </dd>
                        </div>
                        <div class="rounded-[10px] bg-muted/60 p-2.5">
                            <dt
                                class="text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Invoice
                            </dt>
                            <dd class="font-semibold break-words">
                                {{ checking.cost.reference ?? '—' }}
                            </dd>
                        </div>
                        <div class="rounded-[10px] bg-muted/60 p-2.5">
                            <dt
                                class="text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Last paid
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                {{
                                    checking.row.lastPaid
                                        ? `RM ${checking.row.lastPaid}`
                                        : '—'
                                }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                    >
                        Total RM {{ checking.cost.total }} · entered by
                        {{ checking.cost.enteredBy }}
                    </p>
                    <div
                        class="relative grid grid-cols-2 gap-1 rounded-full bg-muted p-[3px]"
                        role="radiogroup"
                        aria-label="Your check"
                    >
                        <SlidingPill />
                        <button
                            v-for="[value, label] in [
                                ['accepted', 'Matches invoice'],
                                ['rejected', 'Send back'],
                            ] as const"
                            :key="value"
                            type="button"
                            role="radio"
                            :aria-checked="checking.status === value"
                            class="min-h-11 rounded-full text-[13px] font-semibold lg:min-h-[34px]"
                            :class="
                                checking.status === value
                                    ? 'text-foreground'
                                    : 'text-muted-foreground'
                            "
                            :disabled="decision.processing"
                            @click="
                                checking.status = value;
                                decision.status = value;
                            "
                        >
                            {{ label }}
                        </button>
                    </div>
                    <p
                        v-if="checking.status === 'accepted'"
                        class="flex gap-1.5 text-xs text-[#8a5a00] dark:text-amber-200"
                    >
                        <TriangleAlert
                            class="mt-px size-3.5 shrink-0"
                            aria-hidden="true"
                        />This changes earlier months: the average is worked out
                        again from the start.
                    </p>
                    <label v-else class="flex flex-col gap-1 text-xs"
                        ><span class="block font-medium">Why send it back?</span
                        ><textarea
                            v-model="decision.reason"
                            required
                            maxlength="200"
                            rows="2"
                            class="w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 py-2 text-[13px] dark:border-white/25"
                            :disabled="decision.processing"
                            :aria-invalid="!!decision.errors.reason"
                        />
                    </label>
                    <p
                        v-if="decision.hasErrors"
                        role="alert"
                        tabindex="-1"
                        class="rounded-[10px] bg-[#fdecec] p-2.5 text-xs text-[#c7141f] dark:bg-red-500/15 dark:text-red-200"
                    >
                        {{ Object.values(decision.errors).join(' ') }}
                    </p>
                </div>
                <div class="confirm-actions">
                    <Button
                        variant="outline"
                        type="button"
                        :disabled="decision.processing"
                        @click="checking = null"
                    >
                        Back
                    </Button>
                    <Button
                        type="submit"
                        :disabled="
                            decision.processing ||
                            (checking.status === 'rejected' &&
                                !decision.reason.trim())
                        "
                    >
                        {{ decision.processing ? 'Saving…' : 'Save' }}
                    </Button>
                </div>
            </form></DialogContent
        >
    </Dialog>
</template>
