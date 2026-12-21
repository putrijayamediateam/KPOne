<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Info, Search, TriangleAlert } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';

import { Textarea } from '@/components/ui/textarea';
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
const reasonLabel = (code: string) =>
    reasons.find(([value]) => value === code)?.[1] ?? code;
const q = ref(props.costs.filters.q);
const state = ref(props.costs.filters.state);
// Page review C (owner, 9 Dec 2026): state tiles in the blue top card, the list on the left and the chosen
// entry's work on the right. Same server filters and calls as before.
const stateOptions = [
    {
        value: 'all',
        label: 'All cost entries',
        hint: 'Every branch',
    },
    { value: 'needs_cost', label: 'Needs a cost', hint: 'No cost entered yet' },
    {
        value: 'waiting',
        label: 'Waiting for a check',
        hint: 'A second person checks it',
    },
    {
        value: 'accepted',
        label: 'Has an accepted cost',
        hint: 'Checked and counting',
    },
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
const shownCost = (row: Row) => waitingCost(row) ?? acceptedCost(row);
// "3.6000" -> "3.60", "0.4550" -> "0.455": at least two decimals, no trailing zeros past them.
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
                    class="flex flex-wrap items-center gap-2"
                    role="search"
                    data-testid="hand-cost-state-tabs"
                    @submit.prevent="visit()"
                >
                    <label for="hand-cost-state" class="sr-only">Show</label>
                    <select
                        id="hand-cost-state"
                        v-model="state"
                        class="h-9 rounded-full border bg-card px-3 text-[13px]"
                        @change="chooseState(state)"
                    >
                        <option
                            v-for="option in stateOptions"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </select>
                    <span
                        class="rounded-full bg-primary px-1.5 text-xs leading-[18px] font-semibold text-primary-foreground tabular-nums"
                        data-testid="hand-cost-total"
                        >{{ costs.total }}</span
                    >
                    <div class="relative">
                        <label for="hand-cost-search" class="sr-only"
                            >Search item, SKU or batch</label
                        >
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            id="hand-cost-search"
                            v-model="q"
                            type="search"
                            maxlength="100"
                            placeholder="Search item, SKU or batch"
                            class="h-9 w-56 rounded-full bg-card pl-9"
                        />
                    </div>
                </form>
            </div>
            <p
                class="flex gap-2 rounded-xl bg-amber-500/10 px-3 py-2 text-[12.5px] font-medium text-[#8a5a00] dark:text-amber-200"
            >
                <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />{{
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
                <table class="w-full text-left text-[13px]">
                    <thead class="text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-2 py-2 font-medium">SKU</th>
                            <th class="px-2 py-2 font-medium">Qty</th>
                            <th class="px-2 py-2 font-medium">Source</th>
                            <th class="px-2 py-2 font-medium">Cost entered</th>
                            <th class="px-2 py-2 font-medium">Invoice</th>
                            <th class="px-2 py-2 font-medium">
                                Last price paid
                            </th>
                            <th class="px-2 py-2 font-medium">Entered by</th>
                            <th class="px-2 py-2 font-medium">Status</th>
                            <th class="px-2 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in costs.rows"
                            :key="row.publicId"
                            class="cursor-pointer border-b align-top last:border-b-0 hover:bg-muted/40"
                            data-testid="hand-cost-row"
                            @click="openRow($event, () => choose(row))"
                        >
                            <td class="px-2 py-2.5 font-semibold break-words">
                                {{ row.skuCode }} · {{ row.item }}
                                <div
                                    class="text-xs font-normal text-muted-foreground"
                                >
                                    Batch {{ row.batch }} · {{ row.date }}
                                </div>
                            </td>
                            <td class="px-2 py-2.5 tabular-nums">
                                {{ trimQuantity(row.quantity) }} {{ row.unit }}
                            </td>
                            <td class="px-2 py-2.5 break-words">
                                {{ row.source }}
                            </td>
                            <td class="px-2 py-2.5 tabular-nums">
                                <template v-if="shownCost(row)">
                                    RM
                                    {{ shortRm(shownCost(row)!.perUnit) }} per
                                    {{ singular(row.unit) }}
                                    <template v-if="versusLast(row)"
                                        >({{ versusLast(row) }} vs
                                        last)</template
                                    >
                                </template>
                                <template v-else>—</template>
                            </td>
                            <td class="px-2 py-2.5 break-words">
                                {{ shownCost(row)?.reference ?? '—' }}
                            </td>
                            <td class="px-2 py-2.5 tabular-nums">
                                {{
                                    row.lastPaid
                                        ? `RM ${row.lastPaid} per ${singular(row.unit)}`
                                        : '—'
                                }}
                            </td>
                            <td class="px-2 py-2.5">
                                {{ shownCost(row)?.enteredBy ?? '—' }}
                            </td>
                            <td class="px-2 py-2.5">
                                <StatusBadge
                                    status="cost_state"
                                    :tone="rowState(row).tone"
                                    :label="rowState(row).label"
                                />
                            </td>
                            <td
                                class="px-2 py-2.5 text-right whitespace-nowrap"
                            >
                                <template v-if="waitingCost(row)?.canCheck">
                                    <Button
                                        size="sm"
                                        class="mr-1.5 rounded-full"
                                        data-testid="hand-cost-row-match"
                                        @click.stop="
                                            check(
                                                row,
                                                waitingCost(row)!,
                                                'accepted',
                                            )
                                        "
                                        >Matches invoice</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        class="mr-1.5 rounded-full"
                                        @click.stop="
                                            check(
                                                row,
                                                waitingCost(row)!,
                                                'rejected',
                                            )
                                        "
                                        >Send back</Button
                                    >
                                </template>
                                <Button
                                    v-if="row.canEnter && !waitingCost(row)"
                                    size="sm"
                                    class="mr-1.5 rounded-full"
                                    data-testid="hand-cost-row-enter"
                                    @click.stop="start(row)"
                                    >{{
                                        row.acceptedId
                                            ? 'Replace cost'
                                            : 'Enter cost'
                                    }}</Button
                                >
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="rounded-full"
                                    @click.stop="choose(row)"
                                    >Open</Button
                                >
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
                <thead class="text-xs text-muted-foreground">
                    <tr class="border-b">
                        <th class="px-2 py-2 font-medium">SKU</th>
                        <th class="px-2 py-2 font-medium">History</th>
                        <th class="px-2 py-2 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="line in historyRows"
                        :key="line.key"
                        class="border-b last:border-b-0"
                    >
                        <td class="px-2 py-2.5 font-semibold">
                            {{ line.sku }}
                        </td>
                        <td class="px-2 py-2.5 tabular-nums">
                            {{ line.trail }}
                        </td>
                        <td class="px-2 py-2.5">{{ line.status }}</td>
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
    <Sheet
        :open="selected !== null"
        @update:open="
            (open) => {
                if (!open && !entry.processing) selected = null;
            }
        "
    >
        <SheetContent
            class="w-full! gap-0 overflow-y-auto sm:max-w-lg! [&>button]:size-11"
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
            <SheetHeader class="px-4 pt-5 pr-12 pb-3"
                ><SheetTitle>{{
                    selected?.acceptedId ? 'Replace cost' : 'Enter cost'
                }}</SheetTitle
                ><SheetDescription
                    >A second person must check this before it counts. Accepted
                    history is never edited.</SheetDescription
                ></SheetHeader
            >
            <form
                v-if="selected"
                id="hand-cost-form"
                class="flex flex-1 flex-col gap-3 px-4 pb-4"
                @submit.prevent="send"
            >
                <p
                    v-if="entry.hasErrors"
                    role="alert"
                    tabindex="-1"
                    class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
                >
                    {{ Object.values(entry.errors).join(' ') }}
                </p>
                <!-- What will be sent for checking; it follows the form. -->
                <div
                    class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                    aria-live="polite"
                    data-testid="hand-cost-preview"
                >
                    <p class="text-base font-semibold tabular-nums">
                        {{
                            parsedSen === null
                                ? 'Enter the total paid'
                                : `RM ${(parsedSen / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} total`
                        }}
                    </p>
                    <p class="text-[12.5px] text-white/85">
                        {{ selected.item }} · Batch {{ selected.batch }} ·
                        {{ trimQuantity(selected.quantity) }}
                        {{ selected.unit }}
                    </p>
                    <p class="mt-1 flex flex-wrap gap-1.5">
                        <span
                            v-if="perUnit !== null"
                            class="rounded-full bg-white/[0.18] px-2 py-px text-xs tabular-nums"
                            >RM {{ perUnit }} per {{ selected.unit }}</span
                        >
                        <span
                            v-if="parsedSen === 0"
                            class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                            >Free (entered by hand)</span
                        >
                        <span
                            v-if="selected.acceptedId"
                            class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                            >Replaces the accepted cost</span
                        >
                        <span
                            class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                            >Goes to a second person</span
                        >
                    </p>
                </div>
                <section
                    class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <h3 class="text-sm font-semibold">Cost</h3>
                    <label for="hand-total" class="text-[12.5px] font-medium"
                        >Total paid (RM)</label
                    >
                    <Input
                        id="hand-total"
                        v-model="amount"
                        inputmode="decimal"
                        autocomplete="off"
                        class="tabular-nums max-lg:min-h-11"
                        :disabled="entry.processing"
                        :aria-invalid="!!entry.errors.cost_total_sen"
                        aria-describedby="hand-unit"
                        required
                    />
                    <p
                        id="hand-unit"
                        class="text-[12.5px] text-muted-foreground tabular-nums"
                    >
                        {{
                            perUnit === null
                                ? 'Enter the total paid, with up to two decimal places.'
                                : `= RM ${perUnit} per ${selected.unit}`
                        }}<span v-if="parsedSen === 0">
                            · Free (entered by hand)</span
                        >
                    </p>
                </section>
                <section
                    class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <h3 class="text-sm font-semibold">Why</h3>
                    <fieldset
                        :disabled="entry.processing"
                        class="flex min-w-0 flex-col gap-1.5"
                    >
                        <legend class="mb-1.5 text-[12.5px] font-medium">
                            Reason
                        </legend>
                        <div
                            class="relative grid grid-cols-2 rounded-[18px] bg-muted p-[3px]"
                            data-testid="hand-cost-reasons"
                        >
                            <SlidingPill />
                            <label
                                v-for="[code, label] in reasons"
                                :key="code"
                                class="flex min-h-11 cursor-pointer items-center justify-center rounded-full px-3 text-center text-sm text-muted-foreground has-checked:bg-card has-checked:text-foreground has-checked:shadow-card has-focus-visible:ring-2 has-focus-visible:ring-ring sm:min-h-9"
                                ><input
                                    v-model="entry.reason_code"
                                    type="radio"
                                    name="hand-reason"
                                    :value="code"
                                    required
                                    class="sr-only"
                                    :aria-invalid="!!entry.errors.reason_code"
                                />{{ label }}</label
                            >
                        </div>
                        <p
                            v-if="!entry.reason_code"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            Pick a reason to continue.
                        </p>
                    </fieldset>
                    <div class="flex flex-col gap-1.5">
                        <label
                            for="hand-reference"
                            class="text-[12.5px] font-medium"
                            >Reference (optional)</label
                        >
                        <Input
                            id="hand-reference"
                            v-model="entry.reference"
                            maxlength="200"
                            class="max-lg:min-h-11"
                            :disabled="entry.processing"
                            :aria-invalid="!!entry.errors.reference"
                        />
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="hand-note" class="text-[12.5px] font-medium"
                            >Note
                            {{
                                entry.reason_code === 'other'
                                    ? '(required)'
                                    : '(optional)'
                            }}</label
                        >
                        <Textarea
                            id="hand-note"
                            v-model="entry.note"
                            maxlength="200"
                            rows="3"
                            :required="entry.reason_code === 'other'"
                            :disabled="entry.processing"
                            :aria-invalid="!!entry.errors.note"
                            aria-describedby="hand-note-hint"
                        />
                        <p
                            id="hand-note-hint"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            {{ entry.note.length }} / 200 · Do not include
                            patient details.
                        </p>
                    </div>
                </section>
            </form>
            <div
                class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                data-testid="hand-cost-foot"
            >
                <Button
                    type="button"
                    variant="secondary"
                    class="min-h-11 flex-1"
                    :disabled="entry.processing"
                    @click="selected = null"
                    >Cancel</Button
                ><Button
                    type="submit"
                    form="hand-cost-form"
                    class="min-h-11 flex-[2]"
                    :disabled="
                        entry.processing ||
                        parsedSen === null ||
                        !entry.reason_code
                    "
                    >{{
                        entry.processing ? 'Sending…' : 'Send for checking'
                    }}</Button
                >
            </div>
        </SheetContent>
    </Sheet>

    <Dialog
        :open="checking !== null"
        @update:open="
            (open) => {
                if (!open && !decision.processing) checking = null;
            }
        "
    >
        <DialogContent
            class="max-h-[90dvh] overflow-y-auto [&>button]:size-11"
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
            <DialogHeader
                ><DialogTitle>{{
                    checking?.status === 'accepted'
                        ? 'Accept this cost?'
                        : 'Reject this cost?'
                }}</DialogTitle
                ><DialogDescription>{{
                    checking?.status === 'accepted'
                        ? 'Check the item and the total before accepting.'
                        : 'Give a reason so another entry can be prepared.'
                }}</DialogDescription></DialogHeader
            >
            <form v-if="checking" class="grid gap-4" @submit.prevent="decide">
                <p
                    v-if="checking.status === 'accepted'"
                    class="flex gap-2 rounded-xl bg-warning-wash p-3 text-sm text-foreground"
                >
                    <TriangleAlert
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />This changes earlier months: the average is worked out
                    again from the start.
                </p>
                <p class="text-sm">
                    {{ checking.row.item }} · Batch {{ checking.row.batch
                    }}<br />{{ trimQuantity(checking.row.quantity) }}
                    {{ checking.row.unit }}<br /><span class="tabular-nums"
                        >Total paid RM {{ checking.cost.total }} · RM
                        {{ checking.cost.perUnit }} per
                        {{ checking.row.unit }}</span
                    >
                </p>
                <p
                    v-if="decision.hasErrors"
                    role="alert"
                    tabindex="-1"
                    class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
                >
                    {{ Object.values(decision.errors).join(' ') }}
                </p>
                <label
                    v-if="checking.status === 'rejected'"
                    class="grid gap-1 text-sm"
                    ><span>Reason for rejection</span
                    ><textarea
                        v-model="decision.reason"
                        required
                        maxlength="200"
                        rows="3"
                        class="rounded-2xl border border-input bg-background p-3"
                        :disabled="decision.processing"
                        :aria-invalid="!!decision.errors.reason"
                    /><span class="text-muted-foreground"
                        >{{ decision.reason.length }} / 200 · Do not include
                        patient details.</span
                    ></label
                >
                <DialogFooter
                    ><Button
                        type="button"
                        variant="outline"
                        class="min-h-11"
                        :disabled="decision.processing"
                        @click="checking = null"
                        >Cancel</Button
                    ><Button
                        type="submit"
                        class="min-h-11"
                        :disabled="
                            decision.processing ||
                            (checking.status === 'rejected' &&
                                !decision.reason.trim())
                        "
                        >{{
                            decision.processing
                                ? 'Saving…'
                                : checking.status === 'accepted'
                                  ? 'Accept cost'
                                  : 'Reject cost'
                        }}</Button
                    ></DialogFooter
                >
            </form>
        </DialogContent>
    </Dialog>
</template>
