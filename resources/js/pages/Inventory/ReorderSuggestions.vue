<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Info, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import AgentRestockCard from '@/components/inventory/AgentRestockCard.vue';
import InventoryEmpty from '@/components/inventory/InventoryEmpty.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { quantityWithUnit } from '@/lib/inventory-words';
import { packLabel, trimQuantity } from '@/lib/supplier-terms';

type Row = {
    key: string;
    skuPublicId: string;
    locationPublicId: string;
    skuCode: string;
    itemName: string;
    location: string;
    stockUnit: string;
    reorderLevel: string;
    maxLevel: string | null;
    onHand: string;
    onOrder: string;
    incoming: string;
    averageDailyUse: string;
    // STK-43: quantity dispensed from this location in the last 7, 14 and 30 days (null when none).
    sold7: string | null;
    sold14: string | null;
    sold30: string | null;
    supplier: {
        name: string;
        leadTimeDays: number;
        packDescription: string;
        packQuantity: string;
        minimumOrderPacks: number | null;
    } | null;
    suggestedPacks: number | null;
    suggestedQuantity: string;
    coveredByOrders: boolean;
    holdingDaysAfterOrder?: number | null;
    holding?: 'within' | 'over' | 'unused' | null;
    estimateSen?: number | null;
};

const props = defineProps<{
    suggestions: {
        branchName: string;
        // Prototype parity (owner, 22 Dec 2026): buyers see all branches together, ordered into the Central store.
        allBranches?: boolean;
        coverDays?: number;
        // The agent's pending restock suggestions, one row per run; buttons decide through the inbox routes.
        agentRestock?:
            | {
                  key: string;
                  date: string | null;
                  items: string[];
                  proposals: { id: number; lockVersion: number }[];
                  cannotReason: string | null;
              }[]
            | null;
        canSeeCost: boolean;
        canRequest: boolean;
        // Menu 3: ticked rows may also go to a quote or purchase order (PO create) or a transfer request.
        canOrder: boolean;
        canTransfer: boolean;
        keepDays: number[];
        lookBackDays: number;
        holdingDays: number;
        filters: { q: string; need: 'order' | 'all'; keep: number | null };
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
        // Owner, 18 Dec 2026: the weekly purchase budget, only for cost holders; it warns and never blocks.
        budget?: {
            weeklySen: number;
            approvedThisWeekSen: number;
            weekFrom: string;
            branchTargetDays: number;
            lockVersion: number;
            canChange: boolean;
        } | null;
    };
}>();

const q = ref(props.suggestions.filters.q);
const need = ref(props.suggestions.filters.need);
// Menu 3 (owner pick C, 15 Dec 2026): "stock to keep" in days; null keeps the reorder level rule alone.
const keep = ref<number | null>(props.suggestions.filters.keep);
const scope = ref<'all' | 'branch'>(
    props.suggestions.allBranches ? 'all' : 'branch',
);
const scopeOptions = computed(() => [
    { value: 'all' as const, label: 'All branches' },
    { value: 'branch' as const, label: `${props.suggestions.branchName} only` },
]);
const pickScope = (value: 'all' | 'branch') => {
    scope.value = value;
    visit();
};
const visit = (page = 1) =>
    router.get(
        '/inventory/reorder-suggestions',
        {
            q: q.value || undefined,
            need: need.value,
            keep: keep.value ?? undefined,
            scope: scope.value,
            page,
        },
        { preserveScroll: true },
    );
const keepOptions = computed(() => [
    { value: null, label: 'Reorder level' },
    ...props.suggestions.keepDays.map((days) => ({
        value: days,
        label: `${days} days`,
    })),
]);
const pickKeep = (value: number | null) => {
    keep.value = value;
    visit();
};

// Owner, 18 Dec 2026: the budget card left Purchase orders (not in the prototype); Change lives here, on the budget bar.
const budgetEditing = ref(false);
const budgetSaving = ref(false);
const budgetForm = ref({ weeklyBudgetRm: '', branchTargetDays: '' });
const openBudgetEdit = () => {
    if (budget.value) {
        budgetForm.value = {
            weeklyBudgetRm: (budget.value.weeklySen / 100).toFixed(2),
            branchTargetDays: String(budget.value.branchTargetDays),
        };
        budgetEditing.value = true;
    }
};
const saveBudget = () =>
    router.patch(
        '/inventory/planning-settings',
        {
            weekly_budget_rm: budgetForm.value.weeklyBudgetRm.trim(),
            branch_target_days: budgetForm.value.branchTargetDays.trim(),
            lock_version: budget.value?.lockVersion ?? 0,
            from: 'reorder-suggestions',
        },
        {
            preserveScroll: true,
            onStart: () => (budgetSaving.value = true),
            onFinish: () => (budgetSaving.value = false),
            onSuccess: () => (budgetEditing.value = false),
        },
    );
// Page 48 (owner pick B): "290 tablets", not "290 tablet".
const quantity = (value: string, unit: string) => quantityWithUnit(value, unit);

// STK-43: "7 d 12 · 14 d 20 · 30 d 41 tablets"; a dash when nothing was dispensed in that window.
const soldWindows = [7, 14, 30] as const;
const soldText = (row: Row, days: (typeof soldWindows)[number]) => {
    const value = row[`sold${days}`];

    return value === null ? '—' : trimQuantity(value);
};

// UI parity (owner, 18 Dec 2026): the prototype's Suggested order table. Each row's Order box starts at the suggestion
// (whole packs where a supplier pack is known) and may be changed; rows set to 0 are left out.
const needsOrder = (row: Row) =>
    !row.coveredByOrders && row.suggestedQuantity !== '0.000';
// Kept in one string so the chip stays on one line and Prettier does not split it.
const atLevelLabel = 'At reorder level, no order needed';
// Page 48 (owner pick C): the method opens on request.
const methodOpen = ref(false);
const needOptions: { value: 'order' | 'all'; label: string }[] = [
    { value: 'order', label: 'Need ordering' },
    { value: 'all', label: 'All low stock' },
];
const pickNeed = (value: 'order' | 'all') => {
    need.value = value;
    visit();
};
const packSize = (row: Row) =>
    row.supplier ? Number(row.supplier.packQuantity) || 1 : 1;
const startPacks = (row: Row) =>
    needsOrder(row)
        ? (row.suggestedPacks ?? Math.ceil(Number(row.suggestedQuantity)))
        : 0;
const packs = ref<Record<string, number>>(
    Object.fromEntries(
        props.suggestions.rows.map((row) => [row.key, startPacks(row)]),
    ),
);
const packsOf = (row: Row) => packs.value[row.key] ?? 0;
const setPacks = (row: Row, value: string) => {
    packs.value = {
        ...packs.value,
        [row.key]: Math.max(0, Math.floor(Number(value) || 0)),
    };
};
const orderQuantity = (row: Row) => packsOf(row) * packSize(row);
const unitsLine = (row: Row) =>
    row.supplier
        ? `${packsOf(row) === 1 ? 'pack' : 'packs'} = ${quantity(String(orderQuantity(row)), row.stockUnit)}`
        : // Prototype parity: "tablets = 500 tablets" when no supplier pack is known.
          `${quantity(String(orderQuantity(row)), row.stockUnit).replace(/^[\d,.]+\s/, '')} = ${quantity(String(orderQuantity(row)), row.stockUnit)}`;
// The supplier price list estimate is for the suggested packs; a changed quantity scales it.
const amountSen = (row: Row) =>
    row.estimateSen === null ||
    row.estimateSen === undefined ||
    !row.suggestedPacks
        ? null
        : Math.round((row.estimateSen / row.suggestedPacks) * packsOf(row));
const amountText = (row: Row) => {
    const sen = amountSen(row);

    return sen === null ? 'No price' : rm(sen);
};
// Owner pick A (22 Dec 2026): nothing is ordered until a row is ticked, so one wanted line never makes POs for every row.
const ticked = ref<Record<string, boolean>>({});
const tickable = computed(() =>
    props.suggestions.rows.filter((row) => packsOf(row) > 0),
);
const allTicked = computed(
    () =>
        tickable.value.length > 0 &&
        tickable.value.every((row) => ticked.value[row.key]),
);
const tickAll = (on: boolean) => {
    ticked.value = Object.fromEntries(
        tickable.value.map((row) => [row.key, on]),
    );
};
const orderRows = computed(() =>
    props.suggestions.rows.filter(
        (row) => ticked.value[row.key] && packsOf(row) > 0,
    ),
);
const orderSuppliers = computed(() => [
    ...new Set(
        orderRows.value.map((row) => row.supplier?.name ?? 'No supplier yet'),
    ),
]);
const orderSen = computed(() =>
    orderRows.value.reduce((sum, row) => sum + (amountSen(row) ?? 0), 0),
);
const oneLocation = computed(
    () => new Set(orderRows.value.map((row) => row.locationPublicId)).size <= 1,
);
// "RM 2,500.00", as the prototype writes it.
const rm = (sen: number) =>
    `RM ${(sen / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const budget = computed(() => props.suggestions.budget ?? null);
const budgetLeftSen = computed(() =>
    budget.value === null
        ? 0
        : budget.value.weeklySen -
          budget.value.approvedThisWeekSen -
          orderSen.value,
);
const pct = (sen: number) =>
    budget.value === null || budget.value.weeklySen <= 0
        ? '0%'
        : `${Math.min(100, Math.round((sen / budget.value.weeklySen) * 100))}%`;
// Page 48 (owner pick B): the four counts over the rows on this page, as one line.
const strip = computed(() => {
    const rows = props.suggestions.rows;

    return [
        { value: rows.filter(needsOrder).length, label: 'to order' },
        {
            value: rows.filter((row) => row.onHand === '0.000').length,
            label: 'out of stock',
        },
        {
            value: rows.filter((row) => row.coveredByOrders).length,
            label: 'covered by orders',
        },
        {
            value: rows.filter(
                (row) =>
                    !row.coveredByOrders && row.suggestedQuantity === '0.000',
            ).length,
            label: 'at reorder level',
        },
    ];
});
// The rows to order, as "sku:quantity" strings of one location; the form there opens filled in and saves nothing yet.
const handOverQuery = () => ({
    location: orderRows.value[0].locationPublicId,
    lines: orderRows.value.map(
        (row) => `${row.skuPublicId}:${orderQuantity(row).toFixed(3)}`,
    ),
});
const canHandOver = () => orderRows.value.length > 0 && oneLocation.value;
const handOver = (url: string) => {
    if (canHandOver()) {
        router.get(url, handOverQuery());
    }
};
const requestThese = () => {
    if (canHandOver()) {
        router.get('/inventory/purchase-requests', handOverQuery());
    }
};
// Menu 3: the same lines may also open a quote round or a transfer request, for those who hold them.
const otherWays = computed(() =>
    [
        props.suggestions.canOrder && {
            key: 'quote',
            label: 'Quote',
            url: '/inventory/rfqs',
        },
        props.suggestions.canTransfer && {
            key: 'transfer',
            label: 'Transfer request',
            url: '/inventory/transfers',
        },
    ].filter((way): way is { key: string; label: string; url: string } =>
        Boolean(way),
    ),
);
// Owner, 28 Dec 2026 (upgrade 6): with nothing to order, the steps, budget bar and Create draft PO are hidden.
const allEnough = computed(
    () =>
        props.suggestions.rows.length === 0 &&
        props.suggestions.filters.need === 'order' &&
        !props.suggestions.filters.q,
);
</script>

<template>
    <Head title="Suggested order" />
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <!-- UI parity (owner, 18 Dec 2026): the prototype's Purchasing › Suggested order card. -->
        <PageHeader title="Inventory" hide-branch> </PageHeader>
        <InventoryHubTabs hub="purchasing" current="reorder" />

        <AgentRestockCard
            v-if="suggestions.agentRestock?.length"
            :runs="suggestions.agentRestock"
            :branch-name="suggestions.branchName"
        />

        <section
            class="flex min-w-0 flex-col gap-2.5 rounded-[18px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="Suggested order"
            data-testid="reorder-hero"
        >
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold">Suggested order</h2>
                    <p
                        v-if="suggestions.allBranches"
                        class="text-xs text-[#6e6e73]"
                        data-testid="reorder-all-branches"
                    >
                        All branches together: reorder level plus the next
                        {{ suggestions.coverDays }} days of use, minus stock and
                        what is already on order. Nothing is saved until you
                        press Create draft PO.
                    </p>
                    <p v-else class="text-xs text-[#6e6e73]">
                        Reorder level plus use over the supplier's lead time,
                        minus stock and what is already on order. Change any
                        Order box. Nothing is saved until you save the draft PO.
                    </p>
                </div>
                <!-- Prototype parity (owner pick A, 22 Dec 2026): the page's extras sit behind one More button. -->
                <button
                    type="button"
                    class="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-full border border-[#d2d2d7] bg-card px-3 py-[5px] text-xs font-semibold whitespace-nowrap hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-0"
                    :aria-expanded="methodOpen"
                    aria-controls="reorder-more"
                    data-testid="reorder-more"
                    @click="methodOpen = !methodOpen"
                >
                    <Info class="size-3.5" aria-hidden="true" />
                    {{ methodOpen ? 'Less' : 'More' }}
                </button>
            </div>

            <ol
                v-if="
                    !allEnough &&
                    (suggestions.canOrder || suggestions.canRequest)
                "
                class="flex flex-wrap gap-x-[18px] gap-y-1 text-xs text-[#3a3a3c] dark:text-muted-foreground"
                data-testid="reorder-steps"
            >
                <li
                    v-for="(step, index) in [
                        'Tick the items to buy',
                        'Check the Order quantity',
                        suggestions.canOrder
                            ? 'Create draft PO (Finance or the Director approves it later)'
                            : 'Request these',
                    ]"
                    :key="step"
                    class="inline-flex items-center gap-[5px]"
                >
                    <span
                        class="inline-flex size-[18px] items-center justify-center rounded-full bg-[#006ae0] text-xs font-semibold text-white"
                        >{{ index + 1 }}</span
                    >{{ step }}
                </li>
            </ol>
            <div
                v-if="budget && !allEnough"
                class="flex flex-col gap-1.5 rounded-[14px] bg-black/[0.04] px-3 py-2.5 dark:bg-white/[0.06]"
                data-testid="reorder-budget"
            >
                <div
                    class="flex flex-wrap justify-between gap-2 text-[13px] tabular-nums"
                >
                    <span
                        >Weekly budget {{ rm(budget.weeklySen) }} · already
                        ordered {{ rm(budget.approvedThisWeekSen) }} · this
                        order {{ rm(orderSen) }}</span
                    >
                    <span class="flex items-center gap-2">
                        <span
                            class="font-bold"
                            :class="
                                budgetLeftSen >= 0
                                    ? 'text-success'
                                    : 'text-destructive'
                            "
                            >{{
                                budgetLeftSen >= 0
                                    ? `${rm(budgetLeftSen)} left`
                                    : `${rm(-budgetLeftSen)} over budget`
                            }}</span
                        >
                        <Button
                            v-if="budget.canChange"
                            size="sm"
                            variant="secondary"
                            class="h-7"
                            data-testid="reorder-budget-change"
                            @click="openBudgetEdit"
                            >Change</Button
                        >
                    </span>
                </div>
                <div
                    class="flex h-2 overflow-hidden rounded-full bg-black/[0.08] dark:bg-white/[0.12]"
                    aria-hidden="true"
                >
                    <div
                        class="h-2 bg-muted-foreground"
                        :style="{ width: pct(budget.approvedThisWeekSen) }"
                    ></div>
                    <div
                        class="h-2"
                        :class="
                            budgetLeftSen >= 0 ? 'bg-primary' : 'bg-destructive'
                        "
                        :style="{ width: pct(orderSen) }"
                    ></div>
                </div>
            </div>

            <div
                v-show="methodOpen"
                id="reorder-more"
                class="flex flex-col gap-2.5"
            >
                <form
                    class="flex flex-wrap items-center gap-2"
                    role="search"
                    @submit.prevent="visit()"
                >
                    <div
                        v-if="suggestions.canOrder"
                        class="relative inline-flex max-w-full flex-nowrap items-center gap-0.5 rounded-full bg-muted p-[3px]"
                        role="group"
                        aria-label="Branches"
                        data-testid="reorder-scope"
                    >
                        <SlidingPill remember="inventory-reorder-scope" />
                        <button
                            v-for="option in scopeOptions"
                            :key="option.value"
                            type="button"
                            class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full px-3 text-[12.5px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7"
                            :class="
                                scope === option.value
                                    ? 'font-semibold text-foreground'
                                    : ''
                            "
                            :aria-pressed="scope === option.value"
                            @click="pickScope(option.value)"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                    <div
                        class="relative inline-flex max-w-full flex-nowrap items-center gap-0.5 rounded-full bg-muted p-[3px]"
                        role="group"
                        aria-label="Show"
                    >
                        <SlidingPill remember="inventory-reorder-need" />
                        <button
                            v-for="option in needOptions"
                            :key="option.value"
                            type="button"
                            class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[12.5px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7"
                            :class="
                                need === option.value
                                    ? 'font-semibold text-foreground'
                                    : ''
                            "
                            :aria-pressed="need === option.value"
                            @click="pickNeed(option.value)"
                        >
                            {{ option.label }}
                            <span
                                v-if="suggestions.filters.need === option.value"
                                class="rounded-full bg-primary px-1.5 text-xs leading-[18px] font-semibold text-primary-foreground tabular-nums"
                                >{{ suggestions.total }}</span
                            >
                        </button>
                    </div>
                    <div
                        class="relative inline-flex max-w-full flex-nowrap items-center gap-0.5 rounded-full bg-muted p-[3px]"
                        role="group"
                        aria-label="Stock to keep"
                        data-testid="reorder-keep"
                    >
                        <SlidingPill remember="inventory-reorder-keep" />
                        <button
                            v-for="option in keepOptions"
                            :key="option.label"
                            type="button"
                            class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full px-3 text-[12.5px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7"
                            :class="
                                keep === option.value
                                    ? 'font-semibold text-foreground'
                                    : ''
                            "
                            :aria-pressed="keep === option.value"
                            @click="pickKeep(option.value)"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                    <div class="relative min-w-[14rem] flex-1">
                        <label class="sr-only" for="reorder-search"
                            >Search medicine, SKU or location</label
                        >
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            id="reorder-search"
                            v-model="q"
                            type="search"
                            maxlength="100"
                            placeholder="Search medicine, SKU or location"
                            class="h-11 rounded-full bg-background pl-10 lg:h-8"
                        />
                    </div>
                    <Button type="submit" class="sr-only">Search</Button>
                </form>
                <section
                    id="reorder-method-panel"
                    class="flex flex-col gap-2 rounded-xl bg-card/70 px-4 py-3 text-[12.5px]"
                    aria-label="How it is worked out"
                >
                    <p class="leading-relaxed" data-testid="reorder-method">
                        Suggested = reorder level − on hand − on order −
                        incoming +
                        {{ suggestions.lookBackDays }}-day average use × lead
                        time, rounded up to whole packs and at least the
                        supplier's minimum order. Where a maximum is set, the
                        maximum is used instead of the reorder level. With a
                        stock to keep of 30, 60 or 90 days, the target is at
                        least that many days of the
                        {{ suggestions.lookBackDays }}-day average use; only
                        items at or below their reorder level are listed.
                        Rule-based, from the reorder levels at
                        {{ suggestions.branchName }}; not the AI agent.
                        <span>Nothing is ordered from this page.</span>
                    </p>
                    <p class="leading-relaxed" data-testid="holding-definition">
                        Days of stock = stock ÷ the average use a day over the
                        last 90 days. A branch holds at most
                        {{ suggestions.holdingDays }} days of one item; a row
                        warns when stock, orders on their way and this
                        suggestion together would hold more. The suggestion is
                        not cut.
                    </p>
                    <p
                        class="text-muted-foreground"
                        data-testid="reorder-sold-note"
                    >
                        Sold counts what was dispensed to patients from this
                        location, OTC included. Treatment-room use is not a sale
                        and is not counted. Medicine returned after dispensing
                        is not taken off. The suggested quantity still uses the
                        {{ suggestions.lookBackDays }}-day average of dispensing
                        and treatment use, as before.
                    </p>
                    <p
                        v-if="!suggestions.canSeeCost"
                        class="text-muted-foreground"
                        data-testid="price-hidden-note"
                    >
                        Estimated costs are shown only to a Director or Finance
                        Officer.
                    </p>
                </section>
                <p
                    class="text-[12.5px] text-muted-foreground tabular-nums"
                    data-testid="reorder-strip"
                >
                    <template v-if="suggestions.lastPage > 1"
                        >On this page:
                    </template>
                    <template v-for="(chip, index) in strip" :key="chip.label"
                        ><template v-if="index > 0"> · </template
                        ><span
                            :class="
                                chip.value > 0
                                    ? 'font-medium text-foreground'
                                    : ''
                            "
                            >{{ chip.value }} {{ chip.label }}</span
                        ></template
                    >
                </p>
            </div>

            <InventoryEmpty
                v-if="allEnough"
                good
                title="Nothing to order. Every product has enough for its reorder level."
                :description="
                    budget
                        ? `Weekly budget ${rm(budget.weeklySen)}, ${budgetLeftSen >= 0 ? `${rm(budgetLeftSen)} left` : `${rm(-budgetLeftSen)} over budget`}.`
                        : undefined
                "
            >
                <Button
                    v-if="budget?.canChange"
                    size="sm"
                    variant="outline"
                    class="rounded-full"
                    @click="openBudgetEdit"
                    >Change budget</Button
                >
            </InventoryEmpty>
            <p
                v-else-if="suggestions.rows.length === 0"
                class="text-[13px] text-muted-foreground"
            >
                {{
                    suggestions.filters.need === 'order'
                        ? 'Nothing to order. Every product has enough for its reorder level.'
                        : 'No stock is at or below its reorder level at this branch.'
                }}
            </p>
            <div v-else class="overflow-x-auto">
                <table
                    class="w-full min-w-[820px] border-collapse text-[13px]"
                    aria-label="Reorder suggestions"
                >
                    <thead>
                        <tr class="text-left text-[13px] text-[#6e6e73]">
                            <th class="w-8 px-2 py-2">
                                <input
                                    type="checkbox"
                                    class="size-4 accent-[#006ae0]"
                                    :checked="allTicked"
                                    :disabled="!tickable.length"
                                    aria-label="Tick every item to order"
                                    @change="
                                        tickAll(
                                            ($event.target as HTMLInputElement)
                                                .checked,
                                        )
                                    "
                                />
                            </th>
                            <th class="px-2 py-2 font-medium">Product</th>
                            <th class="px-2 py-2 font-medium">Supplier</th>
                            <th class="px-2 py-2 text-right font-medium">
                                Daily usage
                            </th>
                            <th class="px-2 py-2 text-right font-medium">
                                On hand
                            </th>
                            <th class="px-2 py-2 text-right font-medium">
                                On order
                            </th>
                            <th class="px-2 py-2 text-right font-medium">
                                Order
                            </th>
                            <th
                                v-if="suggestions.canSeeCost"
                                class="px-2 py-2 text-right font-medium"
                            >
                                Amount
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in suggestions.rows"
                            :key="row.key"
                            class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                            :class="
                                ticked[row.key]
                                    ? 'bg-[#f5f9ff] dark:bg-sky-500/10'
                                    : ''
                            "
                            data-testid="reorder-row"
                        >
                            <td class="px-2 py-[9px]">
                                <input
                                    v-model="ticked[row.key]"
                                    type="checkbox"
                                    class="mt-0.5 size-4 accent-[#006ae0]"
                                    :disabled="packsOf(row) === 0"
                                    :aria-label="`Order ${row.itemName}`"
                                    data-testid="reorder-tick"
                                />
                            </td>
                            <td class="px-2 py-[9px]">
                                <span
                                    class="block font-semibold"
                                    :title="row.skuCode"
                                    >{{ row.itemName }}</span
                                >
                                <span
                                    class="block text-xs text-[#6e6e73] tabular-nums"
                                    data-testid="reorder-line"
                                    >{{ row.location }} · reorder at
                                    {{ trimQuantity(row.reorderLevel)
                                    }}<template v-if="row.maxLevel !== null">
                                        · max
                                        {{
                                            trimQuantity(row.maxLevel)
                                        }}</template
                                    ><template v-if="row.incoming !== '0.000'">
                                        ·
                                        {{ trimQuantity(row.incoming) }}
                                        incoming</template
                                    ></span
                                >
                                <span
                                    v-show="methodOpen"
                                    class="block text-xs text-[#6e6e73] tabular-nums"
                                    data-testid="reorder-sold"
                                    ><template v-if="row.sold30 === null"
                                        >No sales in the last 30 days</template
                                    ><template v-else
                                        >Sold
                                        <template
                                            v-for="(days, index) in soldWindows"
                                            :key="days"
                                            ><template v-if="index > 0">
                                                · </template
                                            >{{ days }} days:
                                            {{ soldText(row, days) }}</template
                                        ></template
                                    ></span
                                >
                                <span
                                    v-show="methodOpen"
                                    class="mt-[3px] flex flex-wrap gap-1"
                                    v-if="
                                        row.onHand === '0.000' ||
                                        row.coveredByOrders ||
                                        !needsOrder(row) ||
                                        (needsOrder(row) && row.holding)
                                    "
                                >
                                    <span
                                        v-if="row.onHand === '0.000'"
                                        class="inline-flex rounded-full bg-[rgba(199,20,31,0.1)] px-[9px] py-[2px] text-xs font-semibold whitespace-nowrap text-[#c7141f]"
                                        data-testid="out-of-stock"
                                        >Out of stock</span
                                    >
                                    <span
                                        v-if="row.coveredByOrders"
                                        class="inline-flex rounded-full bg-[#e5f0fc] px-[9px] py-[2px] text-xs font-semibold whitespace-nowrap text-[#006ae0] dark:bg-sky-500/15 dark:text-sky-300"
                                        >Covered by orders</span
                                    >
                                    <span
                                        v-else-if="!needsOrder(row)"
                                        class="inline-flex rounded-full bg-black/[0.06] px-[9px] py-[2px] text-xs font-semibold whitespace-nowrap text-[#6e6e73]"
                                        >{{ atLevelLabel }}</span
                                    >
                                    <span
                                        v-if="
                                            needsOrder(row) &&
                                            row.holding === 'over'
                                        "
                                        class="inline-flex rounded-full bg-[#fff4dc] px-[9px] py-[2px] text-xs font-semibold whitespace-nowrap text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300"
                                        data-testid="holding-over"
                                        >Holds {{ row.holdingDaysAfterOrder }}
                                        days (over
                                        {{ suggestions.holdingDays }})</span
                                    >
                                    <span
                                        v-else-if="
                                            needsOrder(row) &&
                                            row.holding === 'unused'
                                        "
                                        class="inline-flex rounded-full bg-[#fff4dc] px-[9px] py-[2px] text-xs font-semibold whitespace-nowrap text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300"
                                        data-testid="holding-unused"
                                        >No use in 90 days</span
                                    >
                                </span>
                            </td>
                            <td class="px-2 py-[9px]">
                                <template v-if="row.supplier">
                                    {{ row.supplier.name }}
                                    <span
                                        v-show="methodOpen"
                                        class="block text-xs text-[#6e6e73]"
                                        >{{ row.supplier.leadTimeDays }}
                                        {{
                                            row.supplier.leadTimeDays === 1
                                                ? 'day'
                                                : 'days'
                                        }}
                                        ·
                                        {{
                                            packLabel(
                                                row.supplier.packDescription,
                                                row.supplier.packQuantity,
                                                row.stockUnit,
                                            )
                                        }}</span
                                    >
                                </template>
                                <span v-else class="text-xs text-[#8a5a00]"
                                    >No preferred supplier:
                                    <a
                                        href="/inventory/supplier-terms"
                                        class="text-link underline underline-offset-4"
                                        >set one</a
                                    ></span
                                >
                            </td>
                            <td class="px-2 py-[9px] text-right tabular-nums">
                                {{
                                    quantity(row.averageDailyUse, row.stockUnit)
                                }}
                            </td>
                            <td class="px-2 py-[9px] text-right tabular-nums">
                                {{ quantity(row.onHand, row.stockUnit) }}
                            </td>
                            <td class="px-2 py-[9px] text-right tabular-nums">
                                {{
                                    row.onOrder === '0.000'
                                        ? '—'
                                        : quantity(row.onOrder, row.stockUnit)
                                }}
                            </td>
                            <td class="px-2 py-[9px] text-right">
                                <input
                                    type="number"
                                    min="0"
                                    step="1"
                                    inputmode="numeric"
                                    class="h-11 w-[76px] rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-background px-2.5 text-right tabular-nums focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:h-[34px]"
                                    :value="packsOf(row)"
                                    :aria-label="`Quantity to order of ${row.skuCode} at ${row.location}`"
                                    @input="
                                        setPacks(
                                            row,
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        )
                                    "
                                />
                                <span
                                    class="block text-xs text-[#6e6e73] tabular-nums"
                                    >{{ unitsLine(row) }}</span
                                >
                            </td>
                            <td
                                v-if="suggestions.canSeeCost"
                                class="px-2 py-[9px] text-right whitespace-nowrap tabular-nums"
                                :class="
                                    amountSen(row) === null
                                        ? 'text-muted-foreground'
                                        : ''
                                "
                            >
                                {{ amountText(row) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <CompactPagination
                v-if="suggestions.lastPage > 1"
                :current-page="suggestions.page"
                :last-page="suggestions.lastPage"
                :total="suggestions.total"
                @change="(page) => visit(page)"
            />

            <p
                v-if="orderRows.length && !oneLocation"
                role="alert"
                class="rounded-xl bg-warning-wash px-3 py-2.5 text-[12.5px] text-warning"
            >
                A request is for one location. Set the other locations' Order to
                0, or search one location.
            </p>
            <div
                v-if="!allEnough"
                class="flex flex-wrap items-center justify-end gap-2.5"
                data-testid="reorder-request-these"
            >
                <span class="text-xs text-[#6e6e73]">
                    <template v-if="!orderRows.length"
                        >Tick the items to order first.</template
                    >
                    <template v-else-if="oneLocation"
                        >{{ orderRows.length }}
                        {{ orderRows.length === 1 ? 'item' : 'items' }} ticked
                        <template v-if="suggestions.canSeeCost && orderSen > 0"
                            >· {{ rm(orderSen) }}
                        </template>
                        · {{ orderSuppliers.join(', ') }} · for
                        {{ orderRows[0].location }}. The form opens filled in;
                        nothing is sent until you send it.</template
                    >
                </span>
                <Button
                    v-for="way in methodOpen ? otherWays : []"
                    :key="way.key"
                    type="button"
                    variant="outline"
                    class="min-h-11 rounded-full px-4 lg:min-h-9"
                    :disabled="!canHandOver()"
                    :data-testid="`reorder-to-${way.key}`"
                    @click="handOver(way.url)"
                    >{{ way.label }}</Button
                >
                <Button
                    v-if="suggestions.canRequest && !suggestions.canOrder"
                    type="button"
                    class="min-h-11 rounded-full px-5 lg:min-h-9"
                    :disabled="!canHandOver()"
                    @click="requestThese"
                    >Request these</Button
                >
                <Button
                    v-if="suggestions.canOrder"
                    type="button"
                    class="min-h-11 rounded-full bg-[#006ae0] px-[18px] py-[9px] font-semibold text-white lg:min-h-0"
                    :disabled="!canHandOver()"
                    data-testid="reorder-to-order"
                    @click="handOver('/inventory/purchase-orders')"
                    >Create draft PO<template v-if="orderRows.length">
                        · {{ orderRows.length }}
                        {{
                            orderRows.length === 1 ? 'item' : 'items'
                        }}</template
                    ></Button
                >
            </div>
        </section>
    </main>
    <Dialog
        :open="budgetEditing && budget !== null"
        @update:open="(open) => (budgetEditing = open)"
    >
        <DialogContent
            v-if="budget"
            class="confirm-card form-card sm:max-w-[480px]"
            data-testid="reorder-budget-popup"
            ><DialogTitle>Weekly purchase budget</DialogTitle>
            <ConfirmHero
                label="Budget this week"
                :value="rm(budget.weeklySen)"
                detail="Counts approved orders from Monday · never blocks"
            />
            <form @submit.prevent="saveBudget">
                <div class="form-panel">
                    <DialogDescription
                        >Approved orders count from Monday ({{
                            budget.weekFrom
                        }}). The budget warns before an approval; it never
                        blocks.</DialogDescription
                    >
                    <label class="grid gap-1.5" for="weekly-budget-rm">
                        <span>Weekly budget (RM)</span>
                        <Input
                            id="weekly-budget-rm"
                            v-model="budgetForm.weeklyBudgetRm"
                            inputmode="decimal"
                            required
                        />
                    </label>
                    <label class="grid gap-1.5" for="branch-target-days">
                        <span>Branch target (days of use)</span>
                        <Input
                            id="branch-target-days"
                            v-model="budgetForm.branchTargetDays"
                            inputmode="numeric"
                            required
                        />
                    </label>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        @click="budgetEditing = false"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="budgetSaving">Save</Button>
                </div>
            </form></DialogContent
        ></Dialog
    >
</template>
