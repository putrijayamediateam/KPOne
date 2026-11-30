<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import ComparisonCard from '@/components/insights/ComparisonCard.vue';
import HourlyTrendChart from '@/components/insights/HourlyTrendChart.vue';
import RankingCard from '@/components/insights/RankingCard.vue';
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
import { OperationalSelect } from '@/components/ui/select';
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

// Aside: today's averages and the difference from yesterday, both straight from the server's own report values.
const timeAverages = computed(() =>
    (
        [
            { key: 'waiting', title: 'Average waiting time' },
            { key: 'serving', title: 'Average serving time' },
            { key: 'inClinic', title: 'Average in-clinic time' },
        ] as const
    ).map(({ key, title }) => {
        const average = props.report.time[key].average;
        const change = average - props.report.time[key].previousAverage;

        return {
            key,
            title,
            average,
            delta:
                change === 0
                    ? 'same as yesterday'
                    : `${change > 0 ? '+' : '−'}${Math.abs(change)} min vs yesterday`,
        };
    }),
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
    <div class="flex min-w-0 flex-1 flex-col">
        <header
            class="flex items-center gap-3 border-b border-foreground/5 bg-background/80 px-5 py-3.5 backdrop-blur lg:px-7"
        >
            <div class="text-[13px] text-muted-foreground">Insights</div>
            <span aria-hidden="true" class="text-muted-foreground/60">/</span>
            <div class="text-[13px] font-semibold">Today</div>
            <span class="ml-auto text-[12.5px] text-muted-foreground"
                >Aggregates only. No patient list or patient-level
                ranking.</span
            >
        </header>
        <div
            class="flex min-w-0 flex-1 flex-col gap-3.5 px-4 pt-4 pb-5 lg:px-5"
        >
            <main class="flex min-w-0 flex-1 flex-col gap-5 md:gap-6">
                <header
                    class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
                >
                    <div>
                        <p
                            class="text-[13px] font-medium text-muted-foreground"
                        >
                            {{ eyebrow }}
                        </p>
                        <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                            Today
                        </h1>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Sales and clinic activity, refreshed every minute.
                        </p>
                    </div>
                    <label
                        class="grid gap-1.5 text-xs font-medium text-muted-foreground"
                    >
                        Branch
                        <OperationalSelect
                            id="insights-today-branch"
                            v-model="branchSelection"
                            label="Branch"
                            :options="branchOptions"
                            trigger-class="h-10 min-w-60"
                            @update:model-value="changeBranch"
                        />
                    </label>
                </header>

                <nav
                    ref="reportTabs"
                    class="flex w-fit max-w-full gap-1 overflow-x-auto rounded-full bg-muted p-[3px]"
                    :style="reportTabsFade"
                    aria-label="Insights reports"
                    @scroll.passive="measureReportTabs"
                >
                    <a
                        v-for="item in sections"
                        :key="item.id"
                        :href="item.href"
                        :aria-current="item.id === 'today' ? 'page' : undefined"
                        class="inline-flex items-center rounded-full px-4 py-1.5 text-sm whitespace-nowrap max-lg:min-h-11"
                        :class="
                            item.id === 'today'
                                ? 'bg-card font-medium text-foreground shadow-card'
                                : 'text-foreground hover:bg-accent'
                        "
                    >
                        {{ item.title }}
                    </a>
                </nav>

                <section
                    class="grid gap-3 md:grid-cols-2"
                    aria-label="New and returning sales"
                >
                    <div
                        class="rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] md:p-5"
                    >
                        <p class="text-xs text-muted-foreground">
                            New net sales
                        </p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums">
                            {{ money(report.sales.newSen) }}
                        </p>
                    </div>
                    <div
                        class="rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] md:p-5"
                    >
                        <p class="text-xs text-muted-foreground">
                            Returning net sales
                        </p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums">
                            {{ money(report.sales.returningSen) }}
                        </p>
                    </div>
                </section>

                <section
                    class="grid gap-3 sm:grid-cols-3"
                    aria-label="Today's totals"
                >
                    <div
                        class="rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] md:p-5"
                    >
                        <p class="text-xs text-muted-foreground">
                            Net invoice sales
                        </p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums">
                            {{ money(report.sales.totalSen) }}
                        </p>
                    </div>
                    <div
                        class="rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] md:p-5"
                    >
                        <p class="text-xs text-muted-foreground">Patients</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums">
                            {{ report.sales.patientCount }}
                        </p>
                    </div>
                    <div
                        class="rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] md:p-5"
                    >
                        <p class="text-xs text-muted-foreground">
                            Net sales per patient
                        </p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums">
                            {{ money(report.sales.averagePerPatientSen) }}
                        </p>
                    </div>
                </section>

                <section
                    class="grid gap-3 lg:grid-cols-3"
                    aria-label="Sales and patient comparisons with yesterday"
                >
                    <ComparisonCard
                        title="Net invoice sales comparison"
                        :current="report.sales.totalSen"
                        :previous="report.sales.previousTotalSen"
                        :money="true"
                        unit=""
                    />
                    <ComparisonCard
                        title="Average patient comparison"
                        :current="report.sales.patientCount"
                        :previous="report.sales.previousPatientCount"
                        unit=" patients"
                    />
                    <ComparisonCard
                        title="Net sales per patient comparison"
                        :current="report.sales.averagePerPatientSen"
                        :previous="report.sales.previousAveragePerPatientSen"
                        :money="true"
                        unit=""
                    />
                </section>

                <HourlyTrendChart
                    title="Net invoice sales trend"
                    :summary="salesTrendSummary"
                    :points="
                        report.salesTrend.map((point) => ({
                            hour: point.hour,
                            value: point.salesSen,
                        }))
                    "
                    :money="true"
                />

                <SalesReconciliation :totals="report.sales.reconciliation" />
                <section
                    class="grid gap-4 xl:grid-cols-2"
                    aria-label="Today's rankings"
                >
                    <RankingCard
                        title="Services · gross item sales"
                        kind="service"
                        :items="report.rankings.services"
                        @view-all="openDetails"
                    />
                    <RankingCard
                        title="Medicines · gross item sales"
                        kind="medicine"
                        :items="report.rankings.medicines"
                        @view-all="openDetails"
                    />
                    <RankingCard
                        title="Packages ranking"
                        kind="package"
                        :items="report.rankings.packages"
                        empty-message="Package sales are not supported by the current billing catalogue."
                    />
                    <RankingCard
                        title="Provider · net invoice sales"
                        kind="provider"
                        :items="report.rankings.providers"
                        @view-all="openDetails"
                    />
                </section>

                <section
                    class="grid gap-4 xl:grid-cols-3"
                    aria-label="Clinic time averages"
                >
                    <div
                        v-for="metric in [
                            {
                                key: 'inClinic',
                                title: 'Average in-clinic time',
                            },
                            { key: 'waiting', title: 'Average waiting time' },
                            { key: 'serving', title: 'Average serving time' },
                        ] as const"
                        :key="metric.key"
                        class="space-y-3"
                    >
                        <ComparisonCard
                            :title="`${metric.title} comparison`"
                            :current="report.time[metric.key].average"
                            :previous="report.time[metric.key].previousAverage"
                            unit=" min"
                        />
                        <HourlyTrendChart
                            :title="`${metric.title} trend`"
                            :summary="`Today · average ${report.time[metric.key].average} min; longest ${report.time[metric.key].longest} min${report.time[metric.key].longestAt ? ` at ${report.time[metric.key].longestAt}` : ''}`"
                            :points="
                                report.time[metric.key].trend.map((point) => ({
                                    hour: point.hour,
                                    value: point.minutes,
                                }))
                            "
                        />
                    </div>
                </section>
            </main>
            <aside
                class="flex min-w-0 flex-none flex-col gap-3.5"
                aria-label="About this page"
            >
                <section
                    class="flex flex-col gap-2 rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-labelledby="today-time-averages"
                >
                    <h2
                        id="today-time-averages"
                        class="text-[15px] font-semibold"
                    >
                        Clinic time averages
                    </h2>
                    <div
                        v-for="metric in timeAverages"
                        :key="metric.key"
                        class="flex items-baseline justify-between gap-3 border-b border-border/60 py-1.5 text-[13px] last:border-0"
                    >
                        <span>{{ metric.title }}</span>
                        <span class="text-right">
                            <span class="block font-semibold tabular-nums"
                                >{{ metric.average }} min</span
                            >
                            <span
                                class="block text-[11.5px] text-muted-foreground"
                                >{{ metric.delta }}</span
                            >
                        </span>
                    </div>
                </section>
                <section
                    class="flex flex-col gap-2 rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-label="Downloads"
                >
                    <h2 class="text-[15px] font-semibold">Downloads</h2>
                    <p class="text-[12.5px] text-muted-foreground">
                        Today has no download. Use Sales or Payments.
                    </p>
                </section>
                <section
                    class="flex flex-col gap-2 rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-label="How this tab counts"
                >
                    <h2 class="text-[15px] font-semibold">
                        How this tab counts
                    </h2>
                    <p class="rounded-xl bg-muted px-2.5 py-2 text-[12.5px]">
                        Comparisons are against yesterday.
                    </p>
                    <p class="rounded-xl bg-muted px-2.5 py-2 text-[12.5px]">
                        Sales are net of invoice adjustments; item rankings stay
                        gross.
                    </p>
                </section>
                <section
                    class="flex flex-col gap-2 rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-label="About this page"
                >
                    <h2 class="text-[15px] font-semibold">About this page</h2>
                    <p class="text-[12.5px] text-muted-foreground">
                        Aggregate reports across the clinic. Aggregates only. No
                        patient list or patient-level ranking.
                    </p>
                </section>
                <nav
                    class="flex flex-col gap-2 rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-label="Related pages"
                >
                    <h2 class="text-[15px] font-semibold">Related pages</h2>
                    <a
                        v-for="item in sections.filter(
                            (entry) => entry.id !== 'today',
                        )"
                        :key="item.id"
                        :href="item.href"
                        class="flex min-h-11 items-center justify-center rounded-full bg-muted px-3 text-sm font-semibold hover:bg-muted/70 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >{{ item.title }}</a
                    >
                </nav>
            </aside>
        </div>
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
