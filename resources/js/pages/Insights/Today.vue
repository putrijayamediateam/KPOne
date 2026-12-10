<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import AreaLineChart from '@/components/insights/charts/AreaLineChart.vue';
import DonutChart from '@/components/insights/charts/DonutChart.vue';
import RankingBars from '@/components/insights/charts/RankingBars.vue';
import SparkTile from '@/components/insights/charts/SparkTile.vue';
import SalesReconciliation from '@/components/insights/SalesReconciliation.vue';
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
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { useScrollStrip } from '@/composables/useScrollStrip';
import { formatDate } from '@/lib/presentation';
import type { InsightRankingItem, TodayInsightsReport } from '@/types/insights';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Business Analysis', href: '/insights/today' },
            { title: 'Today', href: '/insights/today' },
        ],
    },
});

const props = defineProps<{
    canOverview?: boolean;
    branch: string;
    branches: { code: string; name: string }[];
    // INS-BM-1: false for a branch-only account (for example a Branch Manager or CA), which sees its own branch only.
    canSeeAllBranches?: boolean;
    report: TodayInsightsReport;
}>();

// BIL-31: the Overview tab shows only to holders of the overview permission (Director, Finance Officer).
// The eyebrow names the date only when there is one (no "Insights · —").
const eyebrow = computed(() => {
    const date = formatDate(props.report.date);

    return date === '—' ? 'Insights' : `Insights · ${date}`;
});

// The report tabs scroll sideways on a phone, so they get the same edge fade as the other report pages.
const reportTabs = ref<HTMLElement | null>(null);
const { measure: measureReportTabs, fadeStyle: reportTabsFade } =
    useScrollStrip(reportTabs, '[aria-current="page"]');

const sections = [
    { id: 'today', title: 'Today', href: '/insights/today' },
    ...(props.canOverview
        ? [{ id: 'overview', title: 'Overview', href: '/insights/overview' }]
        : []),
    { id: 'sales', title: 'Sales', href: '/insights/sales' },
    { id: 'in-clinic', title: 'In-clinic', href: '/insights/in-clinic' },
    { id: 'payments', title: 'Payments', href: '/insights/payments' },
    { id: 'inventory', title: 'Inventory', href: '/insights/inventory' },
    { id: 'patients', title: 'Patients', href: '/insights/patients' },
];

const branchSelection = ref(props.branch);
const branchOptions = computed(() => [
    ...(props.canSeeAllBranches === false
        ? []
        : [{ value: 'all', label: 'All branches' }]),
    ...props.branches.map((branch) => ({
        value: branch.code,
        label: branch.name,
    })),
]);
const detailOpen = ref(false);
const detailTitle = ref('');
const detailKind = ref('');
const detailRows = ref<InsightRankingItem[]>([]);
const search = ref('');
const sortKey = ref<'name' | 'salesSen' | 'patients' | 'unitsSold'>('salesSen');
const descending = ref(true);
let refreshTimer: number | undefined;

const filteredRows = computed(() => {
    const query = search.value.trim().toLocaleLowerCase();

    const matching = detailRows.value.filter(
        (row) => !query || row.name.toLocaleLowerCase().includes(query),
    );

    // DSP-4: the fixed OTC row stays last whatever the sort.
    return [
        ...matching
            .filter((row) => !row.fixed)
            .sort((left, right) => {
                const a = left[sortKey.value] ?? 0;
                const b = right[sortKey.value] ?? 0;
                const comparison =
                    typeof a === 'string'
                        ? a.localeCompare(String(b))
                        : Number(a) - Number(b);

                return descending.value ? -comparison : comparison;
            }),
        ...matching.filter((row) => row.fixed),
    ];
});

const salesTrendSummary = computed(() => {
    const amounts = props.report.salesTrend.map((point) => point.salesSen);
    const highest = amounts.length === 0 ? 0 : Math.max(...amounts);
    const lowest = amounts.length === 0 ? 0 : Math.min(...amounts);
    const average =
        amounts.length === 0
            ? 0
            : Math.round(
                  amounts.reduce((sum, amount) => sum + amount, 0) /
                      amounts.length,
              );

    return `For today: highest ${money(highest)}, lowest ${money(lowest)}, average ${money(average)} per hour.`;
});

const money = (amountSen: number) =>
    new Intl.NumberFormat('en-MY', {
        style: 'currency',
        currency: 'MYR',
        maximumFractionDigits: 2,
    }).format(amountSen / 100);

const openDetails = (
    title: string,
    items: InsightRankingItem[],
    kind: string,
) => {
    detailTitle.value = title;
    detailKind.value = kind;
    detailRows.value = items;
    search.value = '';
    detailOpen.value = true;
};

const toggleSort = (key: typeof sortKey.value) => {
    if (sortKey.value === key) {
        descending.value = !descending.value;
    } else {
        sortKey.value = key;
        descending.value = key !== 'name';
    }
};

// Page review (owner pick, 9 Dec 2026): a dashboard. The tiles show today's figures with the change from
// yesterday; the sales and time tiles switch the big chart. Every figure is the server's own; nothing is recalculated.
type Metric = 'sales' | 'inClinic' | 'waiting' | 'serving';
const metric = ref<Metric>('sales');
const metricTitles: Record<Metric, string> = {
    sales: 'Net invoice sales by hour',
    inClinic: 'Average in-clinic time by hour',
    waiting: 'Average waiting time by hour',
    serving: 'Average serving time by hour',
};
const hourLabel = (hour: number) =>
    `${hour % 12 === 0 ? 12 : hour % 12}${hour < 12 ? 'am' : 'pm'}`;
const minutes = (value: number) => `${value} min`;

const change = (
    current: number,
    previous: number,
    format: (value: number) => string,
) =>
    current === previous
        ? 'Same as yesterday'
        : `${current > previous ? '+' : '−'}${format(Math.abs(current - previous))} vs yesterday`;
// Up is good for sales and patients, and bad for a longer wait.
const tone = (
    current: number,
    previous: number,
    upIsGood: boolean,
): 'good' | 'bad' | 'neutral' =>
    current === previous
        ? 'neutral'
        : current > previous === upIsGood
          ? 'good'
          : 'bad';

const salesTiles = computed(() => {
    const sales = props.report.sales;

    return [
        {
            key: 'sales' as const,
            label: 'Net invoice sales',
            value: money(sales.totalSen),
            delta: change(sales.totalSen, sales.previousTotalSen, money),
            tone: tone(sales.totalSen, sales.previousTotalSen, true),
            points: props.report.salesTrend.map((point) => point.salesSen),
        },
        {
            key: null,
            label: 'Patients',
            value: String(sales.patientCount),
            delta: change(
                sales.patientCount,
                sales.previousPatientCount,
                String,
            ),
            tone: tone(sales.patientCount, sales.previousPatientCount, true),
            points: undefined,
        },
        {
            key: null,
            label: 'Net sales per patient',
            value: money(sales.averagePerPatientSen),
            delta: change(
                sales.averagePerPatientSen,
                sales.previousAveragePerPatientSen,
                money,
            ),
            tone: tone(
                sales.averagePerPatientSen,
                sales.previousAveragePerPatientSen,
                true,
            ),
            points: undefined,
        },
    ];
});
const timeTiles = computed(() =>
    (
        [
            { key: 'inClinic', label: 'Average in-clinic time' },
            { key: 'waiting', label: 'Average waiting time' },
            { key: 'serving', label: 'Average serving time' },
        ] as const
    ).map(({ key, label }) => {
        const time = props.report.time[key];

        return {
            key,
            label,
            value: minutes(time.average),
            delta: change(time.average, time.previousAverage, minutes),
            tone: tone(time.average, time.previousAverage, false),
            points: time.trend.map((point) => point.minutes),
        };
    }),
);

const chart = computed(() => {
    if (metric.value === 'sales') {
        return {
            summary: salesTrendSummary.value,
            format: money,
            average: null,
            averageLabel: '',
            points: props.report.salesTrend.map((point) => ({
                label: hourLabel(point.hour),
                value: point.salesSen,
                detail: money(point.salesSen),
            })),
        };
    }

    const time = props.report.time[metric.value];

    return {
        summary: `Today · average ${time.average} min; longest ${time.longest} min${time.longestAt ? ` at ${time.longestAt}` : ''}`,
        format: minutes,
        average: time.previousAverage,
        averageLabel: `Yesterday's average, ${time.previousAverage} min`,
        points: time.trend.map((point) => ({
            label: hourLabel(point.hour),
            value: point.minutes,
            detail: minutes(point.minutes),
        })),
    };
});

const rankingTab = ref<'service' | 'medicine' | 'provider' | 'package'>(
    'service',
);
const rankingTabs = computed(() => [
    {
        kind: 'service' as const,
        label: 'Services',
        title: 'Services · gross item sales',
        items: props.report.rankings.services,
    },
    {
        kind: 'medicine' as const,
        label: 'Medicines',
        title: 'Medicines · gross item sales',
        items: props.report.rankings.medicines,
    },
    {
        kind: 'provider' as const,
        label: 'Doctors',
        title: 'Provider · net invoice sales',
        items: props.report.rankings.providers,
    },
    {
        kind: 'package' as const,
        label: 'Packages',
        title: 'Packages ranking',
        items: props.report.rankings.packages,
    },
]);
const ranking = computed(
    () =>
        rankingTabs.value.find((tab) => tab.kind === rankingTab.value) ??
        rankingTabs.value[0],
);

const changeBranch = () =>
    router.get(
        '/insights/today',
        branchSelection.value === 'all'
            ? {}
            : { branch: branchSelection.value },
        { preserveScroll: true, replace: true },
    );

const refresh = () => {
    if (document.visibilityState === 'visible') {
        router.reload({ only: ['report'] });
    }
};

onMounted(() => {
    refreshTimer = window.setInterval(refresh, 60_000);
});

onUnmounted(() => {
    if (refreshTimer !== undefined) {
        window.clearInterval(refreshTimer);
    }
});
</script>

<template>
    <Head title="Business Analysis · Today" />
    <div
        class="kp-page-report flex min-w-0 flex-1 flex-col gap-4 px-4 py-6 md:px-6 lg:px-8"
    >
        <PageHeader
            :eyebrow="eyebrow"
            title="Today"
            description="Sales and clinic activity, refreshed every minute."
        >
            <template #actions>
                <OperationalSelect
                    id="insights-today-branch"
                    v-model="branchSelection"
                    label="Branch"
                    :options="branchOptions"
                    trigger-class="h-10 min-w-60"
                    @update:model-value="changeBranch"
                />
            </template>
        </PageHeader>

        <nav
            ref="reportTabs"
            class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
            :style="reportTabsFade"
            aria-label="Insights reports"
            @scroll.passive="measureReportTabs"
        >
            <SlidingPill remember="insights" />
            <Link
                v-for="item in sections"
                :key="item.id"
                :href="item.href"
                prefetch
                :aria-current="item.id === 'today' ? 'page' : undefined"
                class="inline-flex shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11 lg:min-h-9"
                :class="
                    item.id === 'today'
                        ? 'bg-card text-foreground shadow-card'
                        : 'text-muted-foreground hover:text-foreground'
                "
                >{{ item.title }}</Link
            >
        </nav>

        <section
            class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6"
            aria-label="Today's figures"
        >
            <SparkTile
                v-for="tile in [...salesTiles, ...timeTiles]"
                :key="tile.label"
                :label="tile.label"
                :value="tile.value"
                :delta="tile.delta"
                :delta-tone="tile.tone"
                :points="tile.points"
                :selectable="tile.key !== null"
                :active="tile.key === metric"
                @select="tile.key && (metric = tile.key)"
            />
        </section>

        <div
            class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]"
        >
            <section
                class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                aria-labelledby="today-chart-title"
            >
                <h2 id="today-chart-title" class="font-semibold">
                    {{ metricTitles[metric] }}
                </h2>
                <p class="mt-1 mb-4 text-sm text-muted-foreground">
                    {{ chart.summary }}
                </p>
                <AreaLineChart
                    :label="`${metricTitles[metric]}. ${chart.summary}`"
                    :points="chart.points"
                    :average="chart.average"
                    :average-label="chart.averageLabel"
                    :format="chart.format"
                />
                <p class="mt-3 text-xs text-muted-foreground">
                    Press a sales or time tile above to change this chart.
                </p>
            </section>
            <section
                class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                aria-labelledby="today-mix-title"
            >
                <h2 id="today-mix-title" class="mb-4 font-semibold">
                    New and returning net sales
                </h2>
                <DonutChart
                    label="New and returning net sales"
                    :slices="[
                        {
                            label: 'New',
                            value: report.sales.newSen,
                            display: money(report.sales.newSen),
                        },
                        {
                            label: 'Returning',
                            value: report.sales.returningSen,
                            display: money(report.sales.returningSen),
                        },
                    ]"
                    total-label="Net invoice sales"
                    :total-display="money(report.sales.totalSen)"
                />
            </section>
        </div>

        <SalesReconciliation :totals="report.sales.reconciliation" />

        <section
            class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
            aria-label="Today's rankings"
        >
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">{{ ranking.title }}</h2>
                <div
                    class="flex w-fit max-w-full [scrollbar-width:none] gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
                    role="group"
                    aria-label="Ranking"
                >
                    <SlidingPill />
                    <button
                        v-for="tab in rankingTabs"
                        :key="tab.kind"
                        type="button"
                        :aria-pressed="rankingTab === tab.kind"
                        class="inline-flex shrink-0 items-center rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11 lg:min-h-8"
                        :class="
                            rankingTab === tab.kind
                                ? 'bg-card text-foreground shadow-card'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="rankingTab = tab.kind"
                    >
                        {{ tab.label }}
                    </button>
                </div>
            </div>
            <RankingBars
                :key="ranking.kind"
                :label="ranking.title"
                :items="
                    ranking.items.map((item) => ({
                        name: item.name,
                        value: item.salesSen,
                        display: money(item.salesSen),
                        fixed: item.fixed,
                    }))
                "
                :empty-message="
                    ranking.kind === 'package'
                        ? 'Package sales are not supported by the current billing catalogue.'
                        : 'No sales yet today.'
                "
            />
            <button
                v-if="ranking.kind !== 'package' && ranking.items.length"
                type="button"
                class="mt-4 inline-flex min-h-11 items-center rounded-full border border-border px-4 text-[13px] font-medium hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                @click="openDetails(ranking.title, ranking.items, ranking.kind)"
            >
                View all
            </button>
        </section>

        <details
            class="group rounded-2xl bg-card px-4 py-3 shadow-card md:px-5 dark:ring-1 dark:ring-white/5"
            aria-label="How this tab counts"
        >
            <summary
                class="cursor-pointer text-[15px] font-semibold marker:text-muted-foreground"
            >
                How this tab counts
            </summary>
            <ul class="mt-2 grid gap-1.5 text-[13px] text-muted-foreground">
                <li>Comparisons are against yesterday.</li>
                <li>
                    Sales are net of invoice adjustments; item rankings stay
                    gross.
                </li>
                <li>
                    Aggregates only. No patient list or patient-level ranking.
                </li>
                <li>Today has no download. Use Sales or Payments.</li>
            </ul>
        </details>
    </div>

    <Dialog v-model:open="detailOpen">
        <DialogContent
            class="flex max-h-[85vh] flex-col gap-0 overflow-hidden sm:max-w-4xl"
        >
            <DialogHeader class="pb-4">
                <DialogTitle>{{ detailTitle }}</DialogTitle>
                <DialogDescription>
                    Search and sort today's complete ranking.
                </DialogDescription>
            </DialogHeader>
            <div class="pb-3">
                <Input
                    v-model="search"
                    aria-label="Search ranking"
                    placeholder="Search…"
                />
            </div>
            <div class="min-h-0 flex-1 overflow-auto rounded-md border">
                <table class="w-full text-left text-sm">
                    <thead class="sticky top-0 bg-card-quiet">
                        <tr>
                            <th class="px-3 py-2">#</th>
                            <th class="px-3 py-2">
                                <button
                                    type="button"
                                    @click="toggleSort('name')"
                                >
                                    {{
                                        detailKind === 'provider'
                                            ? 'Doctor'
                                            : 'Service / medication'
                                    }}
                                </button>
                            </th>
                            <th class="px-3 py-2 text-right">
                                <button
                                    type="button"
                                    @click="toggleSort('salesSen')"
                                >
                                    Sales
                                </button>
                            </th>
                            <th class="px-3 py-2 text-right">
                                <button
                                    type="button"
                                    @click="
                                        toggleSort(
                                            detailKind === 'service' ||
                                                detailKind === 'provider'
                                                ? 'patients'
                                                : 'unitsSold',
                                        )
                                    "
                                >
                                    {{
                                        detailKind === 'service' ||
                                        detailKind === 'provider'
                                            ? 'Patients'
                                            : 'Unit sold'
                                    }}
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(item, index) in filteredRows"
                            :key="`${item.code ?? item.name}-${index}`"
                            class="border-t"
                        >
                            <td class="px-3 py-2 text-muted-foreground">
                                {{ index + 1 }}
                            </td>
                            <td class="px-3 py-2 font-medium">
                                {{ item.name }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ money(item.salesSen) }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{
                                    detailKind === 'service' ||
                                    detailKind === 'provider'
                                        ? item.patients
                                        : item.unitsSold
                                }}
                            </td>
                        </tr>
                        <tr v-if="filteredRows.length === 0">
                            <td
                                colspan="4"
                                class="px-3 py-8 text-center text-muted-foreground"
                            >
                                No matching results.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <DialogFooter class="pt-4">
                <button
                    type="button"
                    class="rounded-md border border-border px-4 py-2 text-sm font-medium hover:bg-muted"
                    @click="detailOpen = false"
                >
                    Done
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
