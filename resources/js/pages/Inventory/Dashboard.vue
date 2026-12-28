<script setup lang="ts">
/**
 * Inventory build, slice 4 (owner, 18 Dec 2026: "buat la asalkan nampak interactive sikit baru nmpk mcm dashboard
 * professional"): the Reports dashboard from the prototype. Period, branch and (for sales roles) Units or Sales; key
 * figures; top products, by day, expiry in the next 6 months, branches compared; a product card; and the product
 * matrix with a heat cell per branch, sortable, downloadable as CSV. Read only; the server sends sales only to holders
 * of the medicine sales permission; buying prices stay on Cost & margin.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReportCard from '@/components/inventory/InventoryReportCard.vue';
import type { ReportPeriod } from '@/components/inventory/InventoryReportCard.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { periodQuery } from '@/lib/inventory-report';
import { formatRinggit } from '@/lib/supplier-terms';

type Product = {
    code: string;
    name: string;
    unit: string;
    units: number;
    sen: number;
    unitsByBranch: Record<string, number>;
    onHand: number;
    onHandByBranch: Record<string, number>;
    nextExpiry: string | null;
    daysLeft: number | null;
};

const props = defineProps<{
    dashboard: {
        filters: { branch: string; metric: 'units' | 'sales' };
        period: ReportPeriod;
        // Owner, 21 Dec 2026: Margin and Stock value at cost, only for people who may see cost.
        cost: { marginPercent: number | null; stockValueSen: number } | null;
        branches: Array<{ id: number; name: string }>;
        scopeBranches: Array<{ id: number; name: string }>;
        canSales: boolean;
        range: { from: string; to: string };
        days: Array<{ date: string; units: number; sen: number }>;
        expiry: Array<{ month: string; units: number; skus: number }>;
        products: Product[];
        bills: number | null;
    };
}>();

const d = computed(() => props.dashboard);
const sales = computed(() => d.value.filters.metric === 'sales');
const number = (value: number): string =>
    new Intl.NumberFormat('en-MY', { maximumFractionDigits: 1 }).format(value);
const money = (sen: number): string =>
    `RM ${(sen / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const show = (units: number, sen: number): string =>
    sales.value ? money(sen) : number(units);
const shortDate = (iso: string): string =>
    new Date(`${iso}T00:00:00`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
    });
const monthLabel = (ym: string): string =>
    new Date(`${ym}-01T00:00:00`).toLocaleDateString('en-GB', {
        month: 'short',
        year: 'numeric',
    });

const visit = (changes: Record<string, string>): void => {
    router.get(
        '/inventory/dashboard',
        { ...d.value.filters, ...periodQuery(d.value.period), ...changes },
        { preserveScroll: true, preserveState: false },
    );
};

const value = (p: Product): number => (sales.value ? p.sen : p.units);
const selected = ref<string | null>(null);
const pick = (code: string): void => {
    selected.value = code;
};

const totals = computed(() => ({
    units: d.value.products.reduce((sum, p) => sum + p.units, 0),
    sen: d.value.products.reduce((sum, p) => sum + p.sen, 0),
    moving: d.value.products.filter((p) => p.units > 0).length,
    expiringSkus: d.value.expiry
        .slice(0, 3)
        .reduce((sum, month) => sum + month.skus, 0),
}));

// Owner, 21 Dec 2026 (card A): the prototype's tiles, in its order.
const tiles = computed(() => [
    { label: 'Units dispensed', value: number(totals.value.units) },
    ...(d.value.canSales
        ? [
              {
                  label: 'Bills with medicine',
                  value: number(d.value.bills ?? 0),
              },
              { label: 'Medicine sales', value: money(totals.value.sen) },
          ]
        : []),
    ...(d.value.cost
        ? [
              {
                  label: 'Margin',
                  value:
                      d.value.cost.marginPercent === null
                          ? '—'
                          : `${Math.round(d.value.cost.marginPercent)}%`,
                  good: true,
              },
              {
                  label: 'Stock value at cost',
                  value: money(d.value.cost.stockValueSen),
              },
          ]
        : []),
    {
        label: 'SKUs expiring within 3 months',
        value: number(totals.value.expiringSkus),
        warn: totals.value.expiringSkus > 0,
    },
]);
const branchOptions = computed(() => [
    { value: 'all', label: 'All branches' },
    ...d.value.branches.map((b) => ({ value: String(b.id), label: b.name })),
]);
const scopeLabel = computed(() =>
    d.value.filters.branch === 'all'
        ? 'All branches'
        : (d.value.branches.find((b) => String(b.id) === d.value.filters.branch)
              ?.name ?? ''),
);

const width = (part: number, max: number): string =>
    part > 0
        ? `${Math.max(2, Math.round((part / Math.max(1, max)) * 100))}%`
        : '0%';

const top = computed(() => {
    const rows = d.value.products
        .filter((p) => value(p) > 0)
        .sort((a, b) => value(b) - value(a))
        .slice(0, 8);
    const max = Math.max(1, ...rows.map(value));

    return rows.map((p) => ({ p, width: width(value(p), max) }));
});

const dayValue = (day: { units: number; sen: number }): number =>
    sales.value ? day.sen : day.units;
const dayMax = computed(() => Math.max(1, ...d.value.days.map(dayValue)));
const peak = computed(() =>
    d.value.days.reduce(
        (best, day) => (dayValue(day) > dayValue(best) ? day : best),
        d.value.days[0],
    ),
);

const expiryMax = computed(() =>
    Math.max(1, ...d.value.expiry.map((month) => month.units)),
);

const branchRows = computed(() => {
    const rows = d.value.scopeBranches.map((branch) => {
        const units = d.value.products.reduce(
            (sum, p) => sum + (p.unitsByBranch[String(branch.id)] ?? 0),
            0,
        );

        return { branch, units };
    });
    const max = Math.max(1, ...rows.map((row) => row.units));

    return rows.map((row) => ({ ...row, width: width(row.units, max) }));
});

const speed = (p: Product): { label: string; tone: string } =>
    p.daysLeft !== null && p.daysLeft < 30
        ? { label: 'Fast', tone: 'bg-primary/10 text-primary' }
        : p.daysLeft === null || p.daysLeft > 90
          ? { label: 'Slow', tone: 'bg-muted text-muted-foreground' }
          : {
                label: 'Normal',
                tone: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
            };
const daysTone = (days: number | null): string =>
    days === null
        ? ''
        : days < 14
          ? 'text-red-700 dark:text-red-400'
          : days < 30
            ? 'text-amber-700 dark:text-amber-400'
            : '';

type SortKey = 'total' | 'name' | 'onHand' | 'days';
const sortBy = ref<SortKey>('total');
const cellMax = computed(() =>
    Math.max(
        1,
        ...d.value.products.flatMap((p) => Object.values(p.unitsByBranch)),
    ),
);
const heat = (units: number): Record<string, string> => {
    const share = units / cellMax.value;

    return {
        backgroundColor: `rgba(0,106,224,${(0.04 + share * 0.5).toFixed(2)})`,
        color: share > 0.6 ? '#fff' : '',
    };
};
const matrix = computed(() => {
    const rows = [...d.value.products];
    const key: Record<SortKey, (p: Product) => number | string> = {
        total: (p) => -value(p),
        name: (p) => p.name,
        onHand: (p) => -p.onHand,
        days: (p) => p.daysLeft ?? Number.MAX_SAFE_INTEGER,
    };
    rows.sort((a, b) => {
        const x = key[sortBy.value](a);
        const y = key[sortBy.value](b);

        return x < y ? -1 : x > y ? 1 : 0;
    });

    return rows;
});

const card = computed(
    () =>
        d.value.products.find((p) => p.code === selected.value) ??
        top.value[0]?.p ??
        null,
);
const cardMax = computed(() =>
    card.value ? Math.max(1, ...Object.values(card.value.onHandByBranch)) : 1,
);

const csvCell = (text: string): string => {
    const safe = /^[=+\-@\t\r]/.test(text) ? `'${text}` : text;

    return /[",\n]/.test(safe) ? `"${safe.replaceAll('"', '""')}"` : safe;
};
const download = (): void => {
    const head = [
        'SKU',
        'Product',
        ...d.value.scopeBranches.map((b) => b.name),
        'Total units',
        ...(d.value.canSales ? ['Sales (RM)'] : []),
        'On hand',
        'Days left',
        'Speed',
        'Next expiry',
    ];
    const lines = matrix.value.map((p) => [
        p.code,
        p.name,
        ...d.value.scopeBranches.map((b) =>
            String(p.unitsByBranch[String(b.id)] ?? 0),
        ),
        String(p.units),
        ...(d.value.canSales ? [formatRinggit(p.sen)] : []),
        String(p.onHand),
        p.daysLeft === null ? '' : String(p.daysLeft),
        speed(p).label,
        p.nextExpiry ?? '',
    ]);
    const csv = [head, ...lines]
        .map((row) => row.map(csvCell).join(','))
        .join('\r\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(
        new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8' }),
    );
    link.download = `kpjaya-inventory-dashboard-${d.value.range.from}-to-${d.value.range.to}.csv`;
    link.click();
    URL.revokeObjectURL(link.href);
};

const pill = (on: boolean): string =>
    on
        ? 'bg-card text-foreground shadow-card'
        : 'text-muted-foreground hover:text-foreground';
</script>

<template>
    <Head title="Inventory dashboard" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Reports" hide-branch />
        <InventoryBranchPicker
            :options="branchOptions"
            :value="d.filters.branch"
            :keep="{ ...periodQuery(d.period), metric: d.filters.metric }"
        />
        <InventoryHubTabs hub="sales" current="dashboard" />
        <InventoryReportCard
            title="Dashboard"
            :scope="scopeLabel"
            :period="d.period"
            :keep="{ branch: d.filters.branch, metric: d.filters.metric }"
            :cols="[]"
            :rows="[]"
            bare
        >
            <template #download>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="min-h-11 rounded-full px-3.5 text-[13px] font-semibold lg:min-h-8"
                    data-testid="dashboard-csv"
                    @click="download"
                    >Download CSV</Button
                >
            </template>
            <section
                class="flex flex-wrap items-center gap-2.5"
                aria-label="Dashboard filters"
            >
                <div
                    v-if="d.canSales"
                    class="relative flex gap-0.5 rounded-full bg-muted p-[3px]"
                    role="group"
                    aria-label="Show"
                >
                    <SlidingPill />
                    <button
                        v-for="option in [
                            { value: 'units', label: 'Units' },
                            { value: 'sales', label: 'Sales (RM)' },
                        ]"
                        :key="option.value"
                        type="button"
                        class="min-h-11 rounded-full px-3 text-xs font-semibold lg:min-h-8"
                        :class="pill(option.value === d.filters.metric)"
                        :aria-pressed="option.value === d.filters.metric"
                        @click="visit({ metric: option.value })"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <p class="text-xs text-muted-foreground">
                    Select a bar or row to view product details. Figures follow
                    the branch filter above.
                </p>
            </section>

            <section
                class="grid grid-cols-[repeat(auto-fit,minmax(140px,1fr))] gap-2.5"
                aria-label="Key figures"
                data-testid="dashboard-tiles"
            >
                <div
                    v-for="tile in tiles"
                    :key="tile.label"
                    class="rounded-[14px] border border-border/60 bg-muted/30 px-3.5 py-3"
                >
                    <p
                        class="text-xl font-semibold whitespace-nowrap tabular-nums 2xl:text-2xl"
                        :class="
                            'warn' in tile && tile.warn
                                ? 'text-amber-700 dark:text-amber-400'
                                : 'good' in tile
                                  ? 'text-emerald-700 dark:text-emerald-400'
                                  : ''
                        "
                    >
                        {{ tile.value }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ tile.label }}
                    </p>
                </div>
            </section>

            <div
                class="grid grid-cols-[repeat(auto-fit,minmax(320px,1fr))] gap-3"
            >
                <section
                    class="rounded-[14px] border border-border/60 bg-muted/30 p-3"
                    aria-labelledby="top-title"
                >
                    <h2 id="top-title" class="text-base font-semibold">
                        Top products by {{ sales ? 'sales' : 'units' }}
                    </h2>
                    <p
                        v-if="top.length === 0"
                        class="mt-3 text-sm text-muted-foreground"
                    >
                        Nothing was dispensed in this period.
                    </p>
                    <ul
                        v-else
                        class="mt-3 space-y-2"
                        data-testid="dashboard-top"
                    >
                        <li v-for="row in top" :key="row.p.code">
                            <button
                                type="button"
                                class="grid w-full grid-cols-[minmax(0,10rem)_minmax(0,1fr)_auto] items-center gap-3 rounded-lg text-left text-[13px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :title="`${row.p.name}: ${show(row.p.units, row.p.sen)}`"
                                @click="pick(row.p.code)"
                            >
                                <span
                                    class="truncate"
                                    :class="
                                        card?.code === row.p.code
                                            ? 'font-semibold'
                                            : ''
                                    "
                                    >{{ row.p.name }}</span
                                >
                                <span class="h-3 rounded-full bg-muted">
                                    <span
                                        class="block h-3 rounded-full"
                                        :class="
                                            card?.code === row.p.code
                                                ? 'bg-primary'
                                                : 'bg-primary/45'
                                        "
                                        :style="{ width: row.width }"
                                    />
                                </span>
                                <span class="tabular-nums">{{
                                    show(row.p.units, row.p.sen)
                                }}</span>
                            </button>
                        </li>
                    </ul>
                </section>

                <section
                    v-if="card"
                    class="rounded-[14px] border border-border/60 bg-muted/30 p-3"
                    aria-labelledby="card-title"
                    data-testid="dashboard-card"
                >
                    <div
                        class="flex flex-wrap items-baseline justify-between gap-2"
                    >
                        <h2 id="card-title" class="text-base font-semibold">
                            {{ card.name }}
                        </h2>
                        <span class="text-xs text-muted-foreground">{{
                            card.code
                        }}</span>
                    </div>
                    <dl
                        class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-[13px] sm:grid-cols-3"
                    >
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Dispensed
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ number(card.units) }} {{ card.unit }}
                            </dd>
                        </div>
                        <div v-if="d.canSales">
                            <dt class="text-xs text-muted-foreground">Sales</dt>
                            <dd class="font-medium tabular-nums">
                                {{ money(card.sen) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                On hand
                            </dt>
                            <dd class="font-medium tabular-nums">
                                {{ number(card.onHand) }} {{ card.unit }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Days left
                            </dt>
                            <dd
                                class="font-medium tabular-nums"
                                :class="daysTone(card.daysLeft)"
                            >
                                {{
                                    card.daysLeft === null
                                        ? '—'
                                        : `${card.daysLeft} days`
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Next expiry
                            </dt>
                            <dd class="font-medium">
                                {{
                                    card.nextExpiry
                                        ? shortDate(card.nextExpiry)
                                        : '—'
                                }}
                            </dd>
                        </div>
                    </dl>
                    <h3 class="mt-4 text-xs text-muted-foreground">
                        On hand by branch
                    </h3>
                    <ul class="mt-1.5 space-y-1.5">
                        <li
                            v-for="branch in d.scopeBranches"
                            :key="branch.id"
                            class="grid grid-cols-[minmax(0,8rem)_minmax(0,1fr)_auto] items-center gap-3 text-[13px]"
                        >
                            <span class="truncate">{{ branch.name }}</span>
                            <span class="h-2.5 rounded-full bg-muted">
                                <span
                                    class="block h-2.5 rounded-full bg-primary/45"
                                    :style="{
                                        width: width(
                                            card.onHandByBranch[
                                                String(branch.id)
                                            ] ?? 0,
                                            cardMax,
                                        ),
                                    }"
                                />
                            </span>
                            <span class="tabular-nums">{{
                                number(
                                    card.onHandByBranch[String(branch.id)] ?? 0,
                                )
                            }}</span>
                        </li>
                    </ul>
                    <Link
                        :href="`/inventory/activity?search=${encodeURIComponent(card.code)}`"
                        class="mt-4 inline-flex min-h-11 items-center text-[13px] font-medium text-primary lg:min-h-8"
                        >Movement</Link
                    >
                </section>

                <section
                    class="rounded-[14px] border border-border/60 bg-muted/30 p-3"
                    aria-labelledby="day-title"
                >
                    <h2 id="day-title" class="text-base font-semibold">
                        {{ sales ? 'Sales' : 'Units' }} by day
                    </h2>
                    <p
                        v-if="peak && dayValue(peak) > 0"
                        class="text-xs text-muted-foreground"
                    >
                        Highest on {{ shortDate(peak.date) }},
                        {{ show(peak.units, peak.sen) }}
                    </p>
                    <div
                        class="mt-3 flex h-40 items-end gap-[3px]"
                        data-testid="dashboard-days"
                    >
                        <div
                            v-for="day in d.days"
                            :key="day.date"
                            class="flex min-w-0 flex-1 flex-col items-center justify-end gap-1"
                            :title="`${shortDate(day.date)}: ${show(day.units, day.sen)}`"
                        >
                            <span
                                class="w-full rounded-t"
                                :class="
                                    day === peak && dayValue(day) > 0
                                        ? 'bg-primary'
                                        : 'bg-primary/45'
                                "
                                :style="{
                                    height: `${Math.max(2, Math.round((dayValue(day) / dayMax) * 130))}px`,
                                }"
                            />
                            <span
                                v-if="d.days.length <= 10"
                                class="text-xs text-muted-foreground"
                                >{{ shortDate(day.date) }}</span
                            >
                        </div>
                    </div>
                </section>

                <section
                    class="rounded-[14px] border border-border/60 bg-muted/30 p-3"
                    aria-labelledby="expiry-title"
                >
                    <h2 id="expiry-title" class="text-base font-semibold">
                        Stock expiring, next 6 months
                    </h2>
                    <ul class="mt-3 space-y-2" data-testid="dashboard-expiry">
                        <li
                            v-for="(month, index) in d.expiry"
                            :key="month.month"
                            class="grid grid-cols-[5rem_minmax(0,1fr)_auto] items-center gap-3 text-[13px]"
                        >
                            <span>{{ monthLabel(month.month) }}</span>
                            <span class="h-3 rounded-full bg-muted">
                                <span
                                    class="block h-3 rounded-full"
                                    :class="
                                        index < 3
                                            ? 'bg-red-600'
                                            : 'bg-amber-500'
                                    "
                                    :style="{
                                        width: width(month.units, expiryMax),
                                    }"
                                />
                            </span>
                            <span class="tabular-nums"
                                >{{ number(month.units) }} units</span
                            >
                        </li>
                    </ul>
                    <p class="mt-2 text-xs text-muted-foreground">
                        Red: within 3 months. Amber: 4 to 6 months.
                    </p>
                </section>

                <section
                    v-if="branchRows.length > 1"
                    class="rounded-[14px] border border-border/60 bg-muted/30 p-3"
                    aria-labelledby="branches-title"
                >
                    <h2 id="branches-title" class="text-base font-semibold">
                        Branches compared
                    </h2>
                    <ul class="mt-3 space-y-2">
                        <li v-for="row in branchRows" :key="row.branch.id">
                            <button
                                type="button"
                                class="grid w-full grid-cols-[minmax(0,8rem)_minmax(0,1fr)_auto] items-center gap-3 text-left text-[13px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :title="`Show ${row.branch.name} only`"
                                @click="
                                    visit({ branch: String(row.branch.id) })
                                "
                            >
                                <span class="truncate">{{
                                    row.branch.name
                                }}</span>
                                <span class="h-3 rounded-full bg-muted">
                                    <span
                                        class="block h-3 rounded-full bg-primary/45"
                                        :style="{ width: row.width }"
                                    />
                                </span>
                                <span class="tabular-nums">{{
                                    number(row.units)
                                }}</span>
                            </button>
                        </li>
                    </ul>
                    <p class="mt-2 text-xs text-muted-foreground">
                        Click a branch to see only that branch.
                    </p>
                </section>
            </div>

            <section
                class="rounded-[14px] border border-border/60 bg-muted/30 p-3"
                aria-labelledby="matrix-title"
            >
                <h2 id="matrix-title" class="text-base font-semibold">
                    Product matrix
                    <span class="text-xs font-normal text-muted-foreground">
                        units dispensed by branch; darker shading means higher
                        volume. Select a row to see the product above.
                    </span>
                </h2>
                <div class="mt-3 max-h-[32rem] overflow-y-auto">
                    <table
                        class="w-full text-[13px]"
                        data-testid="dashboard-matrix"
                    >
                        <thead
                            class="sticky top-0 bg-card text-left text-xs text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="py-2 pr-2">
                                    <button
                                        type="button"
                                        :class="
                                            sortBy === 'name'
                                                ? 'text-primary'
                                                : ''
                                        "
                                        @click="sortBy = 'name'"
                                    >
                                        Product
                                    </button>
                                </th>
                                <th
                                    v-for="branch in d.scopeBranches"
                                    :key="branch.id"
                                    scope="col"
                                    class="px-1 py-2 text-center"
                                >
                                    {{ branch.name }}
                                </th>
                                <th scope="col" class="px-2 py-2 text-right">
                                    <button
                                        type="button"
                                        :class="
                                            sortBy === 'total'
                                                ? 'text-primary'
                                                : ''
                                        "
                                        @click="sortBy = 'total'"
                                    >
                                        Total
                                    </button>
                                </th>
                                <th
                                    v-if="d.canSales"
                                    scope="col"
                                    class="px-2 py-2 text-right"
                                >
                                    Sales
                                </th>
                                <th scope="col" class="px-2 py-2 text-right">
                                    <button
                                        type="button"
                                        :class="
                                            sortBy === 'onHand'
                                                ? 'text-primary'
                                                : ''
                                        "
                                        @click="sortBy = 'onHand'"
                                    >
                                        On hand
                                    </button>
                                </th>
                                <th scope="col" class="px-2 py-2 text-right">
                                    <button
                                        type="button"
                                        :class="
                                            sortBy === 'days'
                                                ? 'text-primary'
                                                : ''
                                        "
                                        @click="sortBy = 'days'"
                                    >
                                        Days left
                                    </button>
                                </th>
                                <th scope="col" class="px-2 py-2">Speed</th>
                                <th scope="col" class="py-2 pl-2">
                                    Next expiry
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="p in matrix"
                                :key="p.code"
                                class="cursor-pointer border-t border-border"
                                :class="
                                    card?.code === p.code ? 'bg-primary/5' : ''
                                "
                                @click="pick(p.code)"
                            >
                                <td
                                    class="max-w-[16rem] truncate py-2 pr-2"
                                    :title="p.name"
                                >
                                    <button
                                        type="button"
                                        class="truncate text-left font-medium"
                                        @click.stop="pick(p.code)"
                                    >
                                        {{ p.name }}
                                    </button>
                                </td>
                                <td
                                    v-for="branch in d.scopeBranches"
                                    :key="branch.id"
                                    class="px-1 py-1 text-center tabular-nums"
                                >
                                    <span
                                        class="block rounded-md px-1 py-1"
                                        :style="
                                            heat(
                                                p.unitsByBranch[
                                                    String(branch.id)
                                                ] ?? 0,
                                            )
                                        "
                                        :title="`${p.name} at ${branch.name}: ${number(p.unitsByBranch[String(branch.id)] ?? 0)} units`"
                                        >{{
                                            number(
                                                p.unitsByBranch[
                                                    String(branch.id)
                                                ] ?? 0,
                                            )
                                        }}</span
                                    >
                                </td>
                                <td class="px-2 py-2 text-right tabular-nums">
                                    {{ number(p.units) }}
                                </td>
                                <td
                                    v-if="d.canSales"
                                    class="px-2 py-2 text-right tabular-nums"
                                >
                                    {{ money(p.sen) }}
                                </td>
                                <td class="px-2 py-2 text-right tabular-nums">
                                    {{ number(p.onHand) }}
                                </td>
                                <td
                                    class="px-2 py-2 text-right tabular-nums"
                                    :class="daysTone(p.daysLeft)"
                                >
                                    {{ p.daysLeft === null ? '—' : p.daysLeft }}
                                </td>
                                <td class="px-2 py-2">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="speed(p).tone"
                                        >{{ speed(p).label }}</span
                                    >
                                </td>
                                <td class="py-2 pl-2">
                                    {{
                                        p.nextExpiry
                                            ? shortDate(p.nextExpiry)
                                            : '—'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </InventoryReportCard>
    </main>
</template>
