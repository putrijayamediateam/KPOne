<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';

/**
 * Inventory rebuild, Menu 6 (owner, 15 Dec 2026): the prototype's "Self pay vs panel" tab (Director and Finance
 * Officer). Six full months of medicine sales by who pays for the visit, a forecast for the next three (the last
 * three months' average, grown by the change from the three before, held within 15%), and the chosen month split
 * with cost and profit. Every figure comes from MedicineSalesReportService.
 */
type Payer = 'self_pay' | 'panel' | 'other';
type PayerRow = {
    payer: Payer;
    salesSen: number;
    lines: number;
    costSen: number;
    profitSen: number;
    incompleteLines: number;
};
type Report = {
    banner: string;
    filters: { month: string; branch: string; rank: string };
    months: { value: string; label: string }[];
    monthLabel: string;
    branches: { id: string; name: string }[];
    scopeLabel: string;
    summary: { salesSen: number; payers: PayerRow[] };
    payerHistory: {
        month: string;
        label: string;
        self_pay: number;
        panel: number;
        other: number;
    }[];
    forecast: {
        growthPercent: { self_pay: number; panel: number };
        months: { label: string; self_pay: number; panel: number }[];
    };
    panelCompanies: {
        panel: string;
        lastSen: number;
        beforeSen: number;
        changePercent: number | null;
        sharePercent: number;
    }[];
    refused?: string[];
};

const props = defineProps<{ report: Report }>();

const NBSP = ' ';
const MINUS = '−';
const money = (sen: number): string => {
    const abs = Math.abs(sen);
    const ringgit = String(Math.trunc(abs / 100)).replace(
        /\B(?=(\d{3})+(?!\d))/g,
        ',',
    );

    return `${sen < 0 ? MINUS : ''}RM${NBSP}${ringgit}.${String(abs % 100).padStart(2, '0')}`;
};
const NAMES: Record<Payer, string> = {
    self_pay: 'Self pay',
    panel: 'Panel',
    other: 'No visit',
};

// Both payers always show, so a month with no Panel sales reads RM 0.00, not a missing row.
const rows = computed(() =>
    (['self_pay', 'panel', 'other'] as Payer[])
        .map(
            (payer) =>
                props.report.summary.payers.find((p) => p.payer === payer) ??
                (payer === 'other'
                    ? null
                    : {
                          payer,
                          salesSen: 0,
                          lines: 0,
                          costSen: 0,
                          profitSen: 0,
                          incompleteLines: 0,
                      }),
        )
        .filter((row): row is PayerRow => row !== null),
);
const share = (sen: number) =>
    props.report.summary.salesSen > 0
        ? Math.round((sen * 100) / props.report.summary.salesSen)
        : 0;

// Six actual months, then the three forecast months, oldest first.
const timeline = computed(() => [
    ...props.report.payerHistory.map((m) => ({
        label: m.label,
        self_pay: m.self_pay,
        panel: m.panel,
        forecast: false,
    })),
    ...props.report.forecast.months.map((m) => ({ ...m, forecast: true })),
]);
const peak = computed(() =>
    Math.max(1, ...timeline.value.flatMap((m) => [m.self_pay, m.panel])),
);
const height = (sen: number) => `${Math.max(2, (sen / peak.value) * 100)}%`;
const panelShare = (self: number, panel: number) =>
    self + panel > 0 ? Math.round((panel * 100) / (self + panel)) : 0;
const growth = (now: number, before: number): number | null =>
    before > 0 ? Math.round(((now - before) / before) * 1000) / 10 : null;
const signed = (value: number | null) =>
    value === null
        ? '—'
        : `${value > 0 ? '+' : value < 0 ? MINUS : ''}${Math.abs(value)}%`;
const shortMonth = (label: string) => label.slice(0, 3);

const figures = computed(() => {
    const history = props.report.payerHistory;
    const last = history[history.length - 1] ?? { self_pay: 0, panel: 0 };
    const before = history[history.length - 2] ?? { self_pay: 0, panel: 0 };
    const next = props.report.forecast.months[0] ?? { self_pay: 0, panel: 0 };
    const nextLabel = props.report.forecast.months[0]?.label ?? '';
    const selfGrowth = growth(last.self_pay, before.self_pay);
    const panelGrowth = growth(last.panel, before.panel);

    return [
        { label: 'Self pay, last month', value: money(last.self_pay) },
        { label: 'Panel, last month', value: money(last.panel) },
        {
            label: 'Panel share of sales',
            value: `${panelShare(last.self_pay, last.panel)}%`,
        },
        {
            label: `Self pay forecast, ${shortMonth(nextLabel)}`,
            value: money(next.self_pay),
        },
        {
            label: `Panel forecast, ${shortMonth(nextLabel)}`,
            value: money(next.panel),
        },
        {
            label: 'Self pay vs the month before',
            value: signed(selfGrowth),
            down: (selfGrowth ?? 0) < 0,
        },
        {
            label: 'Panel vs the month before',
            value: signed(panelGrowth),
            down: (panelGrowth ?? 0) < 0,
        },
        {
            label: 'Forecast, 3 months',
            value: money(
                props.report.forecast.months.reduce(
                    (sum, m) => sum + m.self_pay + m.panel,
                    0,
                ),
            ),
        },
    ];
});

const month = ref(props.report.filters.month);
const branch = ref(props.report.filters.branch);
const apply = () =>
    router.get(
        '/inventory/payer-mix',
        { month: month.value, branch: branch.value },
        { preserveScroll: true },
    );

const BAR: Record<Payer, string> = {
    self_pay: 'bg-primary',
    panel: 'bg-primary/45',
    other: 'bg-muted-foreground/40',
};
</script>

<template>
    <Head title="Self pay vs panel" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader title="Sales & cost" :description="report.scopeLabel">
        </PageHeader>
        <InventoryHubTabs hub="sales" current="payer" />

        <form
            class="flex min-w-0 flex-wrap items-end gap-2 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Self pay vs panel filters"
            data-testid="payer-filters"
            @submit.prevent="apply"
        >
            <label class="grid min-w-0 flex-1 basis-48 gap-1 text-sm"
                >Month
                <select
                    v-model="month"
                    class="h-11 rounded-full border border-input bg-card px-4 lg:h-9"
                >
                    <option
                        v-for="option in report.months"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </label>
            <label class="grid min-w-0 flex-1 basis-48 gap-1 text-sm"
                >Branch
                <select
                    v-model="branch"
                    class="h-11 rounded-full border border-input bg-card px-4 lg:h-9"
                >
                    <option
                        v-for="option in report.branches"
                        :key="option.id"
                        :value="option.id"
                    >
                        {{ option.name }}
                    </option>
                    <option value="all">All branches</option>
                </select>
            </label>
            <Button
                type="submit"
                variant="outline"
                class="h-11 rounded-full bg-card px-5 lg:h-9"
                >Apply</Button
            >
            <p
                class="w-full text-[12.5px] font-medium text-muted-foreground"
                data-testid="payer-banner"
            >
                {{ report.banner }} Medicine lines only, by who pays for the
                visit. Profit counts only lines with a cost.
            </p>
        </form>

        <p
            v-if="report.refused?.length"
            role="alert"
            class="rounded-xl bg-destructive/10 p-3 text-sm font-medium text-destructive"
        >
            {{ report.refused.join(' ') }} Showing the default view instead.
        </p>

        <!-- Menu 6 (owner, 15 Dec 2026): the prototype's eight figures, chart and month table, from real invoices. -->
        <ul
            class="grid grid-cols-2 gap-3 lg:grid-cols-4"
            data-testid="payer-figures"
        >
            <li
                v-for="figure in figures"
                :key="figure.label"
                class="grid gap-1 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            >
                <span class="text-[12.5px] text-muted-foreground">{{
                    figure.label
                }}</span>
                <span
                    class="text-lg font-semibold tabular-nums"
                    :class="figure.down ? 'text-destructive' : ''"
                    >{{ figure.value }}</span
                >
            </li>
        </ul>

        <section
            class="grid gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="payer-chart-title"
            data-testid="payer-chart"
        >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="payer-chart-title" class="text-[15px] font-semibold">
                    Six months and a 3-month forecast
                </h2>
                <ul class="flex gap-4 text-[12.5px]">
                    <li class="flex items-center gap-1.5">
                        <span
                            class="size-2.5 rounded-full bg-primary"
                            aria-hidden="true"
                        />Self pay
                    </li>
                    <li class="flex items-center gap-1.5">
                        <span
                            class="size-2.5 rounded-full bg-foreground/70"
                            aria-hidden="true"
                        />Panel
                    </li>
                    <li class="flex items-center gap-1.5">
                        <span
                            class="size-2.5 rounded-full bg-primary/35"
                            aria-hidden="true"
                        />Forecast (lighter)
                    </li>
                </ul>
            </div>
            <div
                class="grid h-44 grid-cols-9 items-end gap-2"
                aria-hidden="true"
            >
                <div
                    v-for="m in timeline"
                    :key="m.label"
                    class="flex h-full items-end justify-center gap-0.5"
                    :title="`${m.label}: Self pay ${money(m.self_pay)}, Panel ${money(m.panel)}${m.forecast ? ' (forecast)' : ''}`"
                >
                    <span
                        class="w-1/3 rounded-t-md"
                        :class="m.forecast ? 'bg-primary/35' : 'bg-primary'"
                        :style="{ height: height(m.self_pay) }"
                    />
                    <span
                        class="w-1/3 rounded-t-md"
                        :class="
                            m.forecast ? 'bg-foreground/25' : 'bg-foreground/70'
                        "
                        :style="{ height: height(m.panel) }"
                    />
                </div>
            </div>
            <div
                class="grid grid-cols-9 gap-2 text-center text-[11.5px] text-muted-foreground"
            >
                <span v-for="m in timeline" :key="m.label"
                    >{{ shortMonth(m.label)
                    }}<template v-if="m.forecast"
                        ><br />Forecast</template
                    ></span
                >
            </div>
        </section>

        <section
            class="min-w-0 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="Self pay and Panel by month"
            data-testid="payer-months"
        >
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-[12.5px] text-muted-foreground">
                        <th class="py-2 font-medium">Month</th>
                        <th class="py-2 text-right font-medium">Self pay</th>
                        <th class="py-2 text-right font-medium">Panel</th>
                        <th class="py-2 text-right font-medium">Total</th>
                        <th class="py-2 text-right font-medium">Panel share</th>
                        <th class="py-2 pl-3 text-left font-medium">Type</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="m in timeline"
                        :key="m.label"
                        class="border-t border-border tabular-nums"
                        :class="m.forecast ? 'text-muted-foreground' : ''"
                    >
                        <td class="py-2">{{ m.label }}</td>
                        <td class="py-2 text-right">{{ money(m.self_pay) }}</td>
                        <td class="py-2 text-right">{{ money(m.panel) }}</td>
                        <td class="py-2 text-right">
                            {{ money(m.self_pay + m.panel) }}
                        </td>
                        <td class="py-2 text-right">
                            {{ panelShare(m.self_pay, m.panel) }}%
                        </td>
                        <td class="py-2 pl-3">
                            <span
                                class="rounded-full px-2 py-0.5 text-[11.5px] font-medium"
                                :class="
                                    m.forecast
                                        ? 'bg-primary/10 text-primary'
                                        : 'bg-muted text-foreground'
                                "
                                >{{ m.forecast ? 'Forecast' : 'Actual' }}</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="mt-2 text-[12.5px] text-muted-foreground">
                The forecast takes the last 3 months' average and grows it by
                the change from the 3 months before (self pay
                {{ signed(report.forecast.growthPercent.self_pay) }}, Panel
                {{ signed(report.forecast.growthPercent.panel) }}, held within
                15%). It is a guide, not a promise.
            </p>
        </section>

        <!-- Owner, 15 Dec 2026: Panel sales per Panel company, last full month against the month before. -->
        <section
            class="min-w-0 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="payer-panels-title"
            data-testid="payer-panels"
        >
            <h2 id="payer-panels-title" class="text-[15px] font-semibold">
                Sales by Panel, last month
            </h2>
            <table
                v-if="report.panelCompanies.length"
                class="mt-2 w-full text-sm"
            >
                <thead>
                    <tr class="text-left text-[12.5px] text-muted-foreground">
                        <th class="py-2 font-medium">Panel</th>
                        <th class="py-2 text-right font-medium">Last month</th>
                        <th class="py-2 text-right font-medium">
                            Month before
                        </th>
                        <th class="py-2 text-right font-medium">Change</th>
                        <th class="py-2 text-right font-medium">
                            Share of Panel
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in report.panelCompanies"
                        :key="row.panel"
                        class="border-t border-border tabular-nums"
                    >
                        <td class="max-w-0 truncate py-2" :title="row.panel">
                            {{ row.panel }}
                        </td>
                        <td class="py-2 text-right">
                            {{ money(row.lastSen) }}
                        </td>
                        <td class="py-2 text-right">
                            {{ money(row.beforeSen) }}
                        </td>
                        <td
                            class="py-2 text-right"
                            :class="
                                (row.changePercent ?? 0) < 0
                                    ? 'text-destructive'
                                    : ''
                            "
                        >
                            {{ signed(row.changePercent) }}
                        </td>
                        <td class="py-2 text-right">{{ row.sharePercent }}%</td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="mt-2 text-[12.5px] text-muted-foreground">
                No Panel medicine sales in the last two months.
            </p>
        </section>

        <h2
            class="pt-2 text-[15px] font-semibold"
            data-testid="payer-month-title"
        >
            {{ report.monthLabel }}: cost and profit
        </h2>
        <!-- Menu 6 (owner pick C, 15 Dec 2026): a split bar for the share, then one card per payer. -->
        <section
            class="grid gap-2 rounded-2xl bg-card p-4 shadow-card"
            aria-label="Share of medicine sales"
            data-testid="payer-share"
        >
            <div class="flex h-4 w-full overflow-hidden rounded-full bg-muted">
                <span
                    v-for="row in rows"
                    :key="row.payer"
                    :class="BAR[row.payer]"
                    :style="{ width: `${share(row.salesSen)}%` }"
                />
            </div>
            <ul class="flex flex-wrap gap-4 text-[12.5px]">
                <li
                    v-for="row in rows"
                    :key="row.payer"
                    class="flex items-center gap-1.5"
                >
                    <span
                        class="size-2.5 rounded-full"
                        :class="BAR[row.payer]"
                        aria-hidden="true"
                    />
                    {{ NAMES[row.payer] }} {{ share(row.salesSen) }}%
                </li>
            </ul>
        </section>

        <ul class="grid gap-3 sm:grid-cols-2" data-testid="payer-cards">
            <li
                v-for="row in rows"
                :key="row.payer"
                class="grid gap-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            >
                <div class="flex items-baseline justify-between gap-2">
                    <h2 class="text-[15px] font-semibold">
                        {{ NAMES[row.payer] }}
                    </h2>
                    <span class="text-[12.5px] text-muted-foreground"
                        >{{ share(row.salesSen) }}% of sales ·
                        {{ row.lines }} lines</span
                    >
                </div>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ money(row.salesSen) }}
                </p>
                <dl class="grid grid-cols-2 gap-1 text-[12.5px]">
                    <dt class="text-muted-foreground">Cost</dt>
                    <dd class="text-right tabular-nums">
                        {{ money(row.costSen) }}
                    </dd>
                    <dt class="text-muted-foreground">Gross profit</dt>
                    <dd class="text-right tabular-nums">
                        {{ money(row.profitSen) }}
                    </dd>
                </dl>
                <p
                    v-if="row.incompleteLines"
                    class="text-[12.5px] text-warning-strong"
                >
                    {{ row.incompleteLines }} lines have no cost yet.
                </p>
            </li>
        </ul>
    </main>
</template>
