<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed, ref } from 'vue';
import AgePyramid from '@/components/insights/charts/AgePyramid.vue';
import AreaLineChart from '@/components/insights/charts/AreaLineChart.vue';
import CalendarHeatmap from '@/components/insights/charts/CalendarHeatmap.vue';
import ColumnChart from '@/components/insights/charts/ColumnChart.vue';
import DonutChart from '@/components/insights/charts/DonutChart.vue';
import RankingBars from '@/components/insights/charts/RankingBars.vue';
import { labelStep } from '@/components/insights/charts/shades';
import SparkTile from '@/components/insights/charts/SparkTile.vue';
import StackedColumnChart from '@/components/insights/charts/StackedColumnChart.vue';
import CountNotes from '@/components/insights/CountNotes.vue';
import InsightsTabs from '@/components/insights/InsightsTabs.vue';
import PeriodBar from '@/components/insights/PeriodBar.vue';
import ReceiptDays from '@/components/insights/ReceiptDays.vue';
import SalesReconciliation from '@/components/insights/SalesReconciliation.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { rememberInsightsChoice } from '@/lib/insights-filters';
import { formatDayMonth } from '@/lib/presentation';
import type {
    InsightsRangeFilters,
    InsightsRangeReport,
    RangeInsightRow,
} from '@/types/insights';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Business Analysis', href: '/insights/today' },
            { title: 'Report', href: '/insights/today' },
        ],
    },
});

const props = defineProps<{
    canOverview?: boolean;
    // Owner, 28 Dec 2026: false for people outside management, who get no sales or payment figures.
    canSeeSales?: boolean;
    summaryDownloadUrl: string | null;
    dailyDownloadUrl: string | null;
    filters: InsightsRangeFilters;
    branches: { code: string; name: string }[];
    // INS-BM-1: false for a branch-only account (for example a Branch Manager or CA), which sees its own branch only.
    canSeeAllBranches?: boolean;
    doctors: { id: number; name: string; branch: string }[];
    data: {
        section: string;
        branch: string;
        from: string;
        to: string;
        previousFrom: string;
        previousTo: string;
        doctor: number | null;
        report: InsightsRangeReport;
    };
}>();

const selectedBranch = ref(props.filters.branch);
const from = ref(props.filters.from);
const to = ref(props.filters.to);
const doctor = ref(props.filters.doctor ? String(props.filters.doctor) : '');
const page = usePage();
const downloadError = computed(
    () =>
        page.props.errors.export ||
        page.props.errors.from ||
        page.props.errors.to ||
        page.props.errors.branch ||
        page.props.errors.doctor ||
        '',
);
const searches = ref<Record<string, string>>({});
const section = computed(() => props.filters.section);
const report = computed(() => props.data.report);
const branchOptions = computed(() => [
    ...(props.canSeeAllBranches === false
        ? []
        : [{ value: 'all', label: 'All branches' }]),
    ...props.branches.map((branch) => ({
        value: branch.code,
        label: branch.name,
    })),
]);
const doctorOptions = computed(() => [
    { value: '', label: 'All doctors' },
    ...props.doctors.map((item) => ({
        value: String(item.id),
        label: `${item.name}${item.branch ? ` · ${item.branch}` : ''}`,
    })),
]);

// Short search placeholders (owner-approved wording): the full ranking title does not fit the box.
const searchPlaceholder = (title: string) =>
    title.startsWith('Services')
        ? 'Search services'
        : title.startsWith('Medicines')
          ? 'Search medicines'
          : title.startsWith('Packages')
            ? 'Search packages'
            : title.startsWith('Provider')
              ? 'Search providers'
              : `Search ${title.toLocaleLowerCase()}`;

const titles: Record<InsightsRangeFilters['section'], string> = {
    sales: 'Sales',
    'in-clinic': 'In-clinic',
    payments: 'Payments',
    inventory: 'Inventory',
    patients: 'Patients',
};
const title = computed(() => titles[section.value]);

const money = (amountSen: number) =>
    new Intl.NumberFormat('en-MY', {
        style: 'currency',
        currency: 'MYR',
        maximumFractionDigits: 2,
    }).format(amountSen / 100);

const cardRows = computed(() => {
    const value = report.value;

    if (value.kind === 'sales') {
        return [
            { label: 'New net sales', value: money(value.summary.newSen) },
            {
                label: 'Returning net sales',
                value: money(value.summary.returningSen),
            },
            {
                label: 'Net invoice sales',
                value: money(value.summary.totalSen),
                previous: money(value.summary.previousTotalSen),
            },
            {
                label: 'Patients',
                value: String(value.summary.patients),
                previous: String(value.summary.previousPatients),
            },
            {
                label: 'Net sales per patient',
                value: money(value.summary.perPatientSen),
                previous: money(value.summary.previousPerPatientSen),
            },
        ];
    }

    if (value.kind === 'in-clinic') {
        return [
            {
                label: 'Average in-clinic time',
                value: `${value.time.inClinic.average} min`,
                previous: `${value.time.inClinic.previousAverage} min`,
                note: `Longest ${value.time.inClinic.longest} min${value.time.inClinic.longestAt ? ` · ${formatDate(value.time.inClinic.longestAt)}` : ''}`,
            },
            {
                label: 'Average waiting time',
                value: `${value.time.waiting.average} min`,
                previous: `${value.time.waiting.previousAverage} min`,
                note: `Longest ${value.time.waiting.longest} min${value.time.waiting.longestAt ? ` · ${formatDate(value.time.waiting.longestAt)}` : ''}`,
            },
            {
                label: 'Average serving time',
                value: `${value.time.serving.average} min`,
                previous: `${value.time.serving.previousAverage} min`,
                note: `Longest ${value.time.serving.longest} min${value.time.serving.longestAt ? ` · ${formatDate(value.time.serving.longestAt)}` : ''}`,
            },
            { label: 'Urgent visits', value: String(value.priority.urgent) },
            { label: 'Normal visits', value: String(value.priority.normal) },
        ];
    }

    if (value.kind === 'payments') {
        return [
            {
                label: 'Self-pay net invoice sales',
                value: money(value.summary.selfPaySalesSen),
            },
            {
                label: 'Panel net invoice sales',
                value: money(value.summary.panelSalesSen),
            },
            {
                label: 'Payments received',
                value: money(value.summary.receivedSen),
            },
            {
                label: 'Outstanding balance',
                value: money(value.summary.outstandingSen),
            },
            {
                label: 'Outstanding invoices',
                value: String(value.summary.outstandingInvoices),
            },
            {
                label: 'Panel claim packs',
                value: money(value.summary.panelClaimPacksSen),
            },
            {
                label: 'Panel decisions accepted',
                value: money(value.summary.panelClaimsAcceptedSen),
            },
            {
                label: 'Panel remittances received',
                value: money(value.summary.panelRemittancesReceivedSen),
            },
            {
                label: 'Panel claims outstanding',
                value: money(value.summary.panelClaimsOutstandingSen),
            },
        ];
    }

    if (value.kind === 'inventory') {
        return [
            {
                label: 'Low-stock items',
                value: String(value.summary.lowStockItems),
            },
            {
                label: 'Batches expiring within 30 days',
                value: String(value.summary.expiringBatchesNext30Days),
            },
            {
                label: 'Recorded wastage',
                value: `${value.summary.wastageUnits} units`,
            },
            {
                label: 'Treatment-room waste',
                value: `${value.summary.treatmentWasteUnits} units`,
            },
            // Owner, 28 Dec 2026: the Stock value report's own figures, only for people who may see cost.
            ...(value.cost
                ? [
                      {
                          label: 'Inventory value',
                          value: money(value.cost.valueSen),
                          note: `At weighted average cost, at the end of the period.${value.cost.uncostedItems ? ` ${value.cost.uncostedItems} items have stock with no cost yet, which is not counted.` : ''}`,
                      },
                      {
                          label: 'Cost of inventory sold',
                          value:
                              value.cost.usedSen === null
                                  ? '—'
                                  : money(value.cost.usedSen),
                          note:
                              value.cost.usedSen === null
                                  ? 'Choose 92 days or fewer to see this.'
                                  : 'At weighted average cost: stock dispensed and used in treatment rooms.',
                      },
                  ]
                : []),
        ];
    }

    return [
        { label: 'Patients', value: String(value.summary.patients) },
        { label: 'Visits', value: String(value.summary.visits) },
    ];
});

type TableGroup = {
    title: string;
    rows: RangeInsightRow[];
    truncated?: boolean;
};
const tableGroups = computed<TableGroup[]>(() => {
    const value = report.value;

    if (value.kind === 'sales') {
        return [
            {
                title: 'Services · gross item sales',
                rows: value.services,
                truncated: value.rankingTruncated.services,
            },
            {
                title: 'Medicines · gross item sales',
                rows: value.medicines,
                truncated: value.rankingTruncated.medicines,
            },
            {
                title: 'Packages ranking',
                rows: value.packages,
                truncated: value.rankingTruncated.packages,
            },
            {
                title: 'Provider · net invoice sales',
                rows: value.providers,
                truncated: value.rankingTruncated.providers,
            },
        ];
    }

    if (value.kind === 'payments') {
        return [
            { title: 'Panel claim outcomes', rows: value.panelClaims },
            { title: 'Panel ranking', rows: value.panels },
            { title: 'Payment method', rows: value.paymentMethods },
        ];
    }

    if (value.kind === 'inventory' && value.medicineSales) {
        return [
            {
                title: 'Medicines · gross item sales',
                rows: value.medicineSales,
            },
        ];
    }

    return [];
});

const visibleReceiptRows = computed(() =>
    report.value.kind === 'payments'
        ? report.value.dailyReceipts.filter(
              (row) =>
                  row.receiptsSen !== 0 ||
                  row.reversedSen !== 0 ||
                  row.netSen !== 0,
          )
        : [],
);

const patientNoun = (count: number) => (count === 1 ? 'patient' : 'patients');

type ChartPoint = {
    label: string;
    value: number;
    detail: string;
    patients?: number;
};
const chartPoints = computed<ChartPoint[]>(() => {
    const value = report.value;

    if (value.kind === 'sales') {
        return value.dailyTrend.map((point) => ({
            label: `${Number(point.date.slice(8, 10))}/${Number(point.date.slice(5, 7))}`,
            value: point.salesSen,
            detail: `${money(point.salesSen)} · ${point.patients} distinct ${patientNoun(point.patients)}`,
            patients: point.patients,
        }));
    }

    if (value.kind === 'in-clinic') {
        return value.dailyVisits.map((point) => ({
            label: `${Number(point.date.slice(8, 10))}/${Number(point.date.slice(5, 7))}`,
            value: point.patients,
            detail: `${point.patients} visits`,
        }));
    }

    if (value.kind === 'patients') {
        return Object.entries(value.age).map(([label, count]) => ({
            label,
            value: count,
            detail: `${count} patients`,
        }));
    }

    return [];
});
const hourlyPatients = computed(() =>
    report.value.kind === 'in-clinic'
        ? report.value.hourlyPatients.map((point) => ({
              label: String(point.hour).padStart(2, '0'),
              value: point.patients,
              detail: `${point.patients} visits`,
          }))
        : [],
);

const visibleGroups = computed(() => {
    return tableGroups.value.map((group) => {
        const query = (searches.value[group.title] ?? '')
            .trim()
            .toLocaleLowerCase();

        return {
            ...group,
            rows: group.rows.filter((row) =>
                row.name.toLocaleLowerCase().includes(query),
            ),
        };
    });
});

const applyFilters = () => {
    const choice = {
        branch:
            selectedBranch.value === 'all' ? undefined : selectedBranch.value,
        from: from.value,
        to: to.value,
        doctor: doctor.value || undefined,
    };

    rememberInsightsChoice(page.props.auth.user?.id ?? 0, choice);
    router.get(`/insights/${section.value}`, choice, {
        preserveScroll: true,
        replace: true,
    });
};

const applyDateRange = (range: { from: string; to: string }) => {
    from.value = range.from;
    to.value = range.to;
    applyFilters();
};

const formatDate = (value: string) =>
    new Date(`${value}T12:00:00`).toLocaleDateString('en-MY', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

const dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const occupancy = computed(() =>
    report.value.kind === 'in-clinic' ? report.value.doctorOccupancy : {},
);
const occupancyMax = computed(() =>
    Math.max(
        1,
        ...Object.values(occupancy.value).flatMap((hours) =>
            Object.values(hours),
        ),
    ),
);

// Page review (owner pick, 9 Dec 2026): charts you can press. Every figure is the server's own; the charts only
// draw it. The summary tiles carry a small trend line where the report has one.
const tileTrends = computed((): Record<string, number[]> => {
    const value = report.value;

    if (value.kind === 'sales') {
        return {
            'Net invoice sales': value.dailyTrend.map(
                (point) => point.salesSen,
            ),
            Patients: value.dailyTrend.map((point) => point.patients),
        };
    }

    if (value.kind === 'in-clinic') {
        return {
            'Average in-clinic time': value.time.inClinic.trend.map(
                (point) => point.minutes,
            ),
            'Average waiting time': value.time.waiting.trend.map(
                (point) => point.minutes,
            ),
            'Average serving time': value.time.serving.trend.map(
                (point) => point.minutes,
            ),
        };
    }

    return {};
});
const timeKeys: Record<string, 'inClinic' | 'waiting' | 'serving'> = {
    'Average in-clinic time': 'inClinic',
    'Average waiting time': 'waiting',
    'Average serving time': 'serving',
};
const timeMetric = ref<'inClinic' | 'waiting' | 'serving'>('inClinic');
const timeChart = computed(() => {
    if (report.value.kind !== 'in-clinic') {
        return null;
    }

    const time = report.value.time[timeMetric.value];
    const title = {
        inClinic: 'In-clinic time trend',
        waiting: 'Waiting time trend',
        serving: 'Serving time trend',
    }[timeMetric.value];

    return {
        title,
        previousAverage: time.previousAverage,
        points: time.trend.map((point) => ({
            label: formatDayMonth(point.date),
            value: point.minutes,
            detail: `${point.minutes} min`,
        })),
    };
});

// Sales and In-clinic draw each day; the same day can be picked on the columns or the calendar.
const dailyView = ref<'columns' | 'calendar'>('columns');
const selectedDay = ref<number | null>(null);
const calendarDays = computed(() => {
    const value = report.value;

    if (value.kind === 'sales') {
        return value.dailyTrend.map((point) => ({
            date: point.date,
            value: point.salesSen,
            detail: `${money(point.salesSen)} · ${point.patients} ${patientNoun(point.patients)}`,
        }));
    }

    if (value.kind === 'in-clinic') {
        return value.dailyVisits.map((point) => ({
            date: point.date,
            value: point.patients,
            detail: `${point.patients} visits`,
        }));
    }

    return [];
});
const pickedDay = computed(() => {
    if (selectedDay.value === null) {
        return null;
    }

    const value = report.value;

    if (value.kind === 'sales') {
        const point = value.dailyTrend[selectedDay.value];

        return point
            ? {
                  date: formatDate(point.date),
                  lines: [
                      {
                          label: 'Net invoice sales',
                          value: money(point.salesSen),
                      },
                      { label: 'Patients', value: String(point.patients) },
                  ],
              }
            : null;
    }

    if (value.kind === 'in-clinic') {
        const point = value.dailyVisits[selectedDay.value];

        return point
            ? {
                  date: formatDate(point.date),
                  lines: [{ label: 'Visits', value: String(point.patients) }],
              }
            : null;
    }

    return null;
});

const receiptChart = computed(() => {
    if (report.value.kind !== 'payments') {
        return null;
    }

    const rows = visibleReceiptRows.value.filter(
        (row) => row.methodCode !== '(none)',
    );
    const methods = [...new Set(rows.map((row) => row.method))];
    const dates = [...new Set(rows.map((row) => row.date))].sort();

    return {
        series: methods,
        columns: dates.map((date) => ({
            label: formatDayMonth(date),
            parts: methods.map((method) =>
                rows
                    .filter((row) => row.date === date && row.method === method)
                    .reduce((sum, row) => sum + row.netSen, 0),
            ),
        })),
    };
});
const methodSlices = computed(() =>
    report.value.kind === 'payments'
        ? report.value.paymentMethods.map((row) => {
              const amount = row.salesSen ?? row.amountSen ?? 0;

              return { label: row.name, value: amount, display: money(amount) };
          })
        : [],
);
const countSlices = (counts: Record<string, number>) =>
    Object.entries(counts).map(([label, count]) => ({
        label,
        value: count,
        display: String(count),
    }));
const countTotal = (counts: Record<string, number>) =>
    String(Object.values(counts).reduce((sum, count) => sum + count, 0));

const downloads = computed(() => [
    ...(props.summaryDownloadUrl
        ? [{ label: 'Sales summary (CSV)', url: props.summaryDownloadUrl }]
        : []),
    ...(props.dailyDownloadUrl
        ? [
              {
                  label:
                      section.value === 'sales'
                          ? 'Net invoice sales by day (CSV)'
                          : 'Receipts by day and payment method (CSV)',
                  url: props.dailyDownloadUrl,
              },
          ]
        : []),
]);
const notes = computed(() => {
    const kind = report.value.kind;

    return [
        {
            text: 'Each figure is compared with the previous period of the same length.',
        },
        ...(kind === 'sales'
            ? [
                  {
                      label: 'Net invoice sales',
                      text: 'gross items + surcharges − discounts − refund credits ± Panel claim adjustments, on the day the invoice was finalised. Refund credits and Panel claim adjustments count on the day they were approved or confirmed, so past days never change.',
                  },
                  {
                      label: 'Rankings',
                      text: 'gross item values; discounts are not shared out per item.',
                  },
                  {
                      label: 'Patients',
                      text: 'one patient counts once a day, so the days need not add up to the period.',
                  },
                  {
                      label: 'Packages',
                      text: 'a package counts at its price in Packages. Its items count at their share of that price in Services and Medicines.',
                  },
              ]
            : []),
        ...(kind === 'payments'
            ? [
                  {
                      label: 'Receipts',
                      text: 'the day the money was received, not the invoice day. A later reversal is taken off that same day. This matches Card Terminal Reconciliation.',
                  },
                  {
                      label: 'Payments received and Payment method',
                      text: 'money matched to finalised invoices, so they may differ from the receipts by day.',
                  },
                  {
                      label: 'Panel',
                      text: 'claims are grouped by the invoice day; Panel payments use the day they were recorded. They are separate from patient receipts.',
                  },
              ]
            : []),
        ...(kind === 'inventory'
            ? [
                  {
                      label: 'Recorded wastage',
                      text: 'stocktake losses, damage and approved write-offs, all stock units together. Reversed entries are left out.',
                  },
                  {
                      label: 'Treatment-room waste',
                      text: 'stock opened, spilled, broken or contaminated in treatment rooms. Not part of Recorded wastage.',
                  },
              ]
            : []),
        ...(kind === 'patients'
            ? [
                  {
                      label: 'Appointments',
                      text: 'not shown, because KPJaya has no appointment records.',
                  },
              ]
            : []),
        { text: 'Totals only. No patient list or patient-level ranking.' },
    ];
});
</script>

<template>
    <Head :title="`Insights · ${title}`" />
    <div class="flex min-w-0 flex-1 flex-col">
        <div
            class="flex min-w-0 flex-1 flex-col gap-3.5 px-4 pt-6 pb-5 md:px-6 lg:px-8"
        >
            <main class="flex min-w-0 flex-1 flex-col gap-5 md:gap-6">
                <PageHeader
                    eyebrow="Insights"
                    :title="title"
                    :description="`${formatDate(data.from)}${data.from === data.to ? '' : ` – ${formatDate(data.to)}`} · Compared with ${formatDate(data.previousFrom)}${data.previousFrom === data.previousTo ? '' : ` – ${formatDate(data.previousTo)}`}`"
                >
                    <template v-if="downloads.length" #actions>
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child
                                ><Button variant="outline" class="rounded-full"
                                    ><Download
                                        class="size-4"
                                        aria-hidden="true"
                                    />Download</Button
                                ></DropdownMenuTrigger
                            >
                            <DropdownMenuContent align="end" class="w-72">
                                <DropdownMenuItem
                                    v-for="item in downloads"
                                    :key="item.url"
                                    as-child
                                    ><a :href="item.url">{{
                                        item.label
                                    }}</a></DropdownMenuItem
                                >
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </template>
                </PageHeader>

                <InsightsTabs />

                <PeriodBar :from="from" :to="to" @change="applyDateRange">
                    <div
                        class="max-w-44 flex-1 basis-32 max-sm:max-w-none max-sm:basis-full"
                    >
                        <OperationalSelect
                            id="insights-filter-branch"
                            v-model="selectedBranch"
                            label="Branch"
                            :options="branchOptions"
                            trigger-class="h-9 w-full max-lg:h-11"
                            @update:model-value="applyFilters"
                        />
                    </div>
                    <div
                        v-if="section !== 'inventory'"
                        class="max-w-44 flex-1 basis-32 max-sm:max-w-none max-sm:basis-full"
                    >
                        <OperationalSelect
                            id="insights-filter-doctor"
                            v-model="doctor"
                            label="Doctor"
                            :options="doctorOptions"
                            trigger-class="h-9 w-full max-lg:h-11"
                            @update:model-value="applyFilters"
                        />
                    </div>
                </PeriodBar>
                <p
                    v-if="downloadError"
                    role="alert"
                    class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
                >
                    {{ downloadError }}
                </p>

                <section
                    class="grid gap-3 sm:grid-cols-2"
                    :class="
                        { 2: '', 4: 'xl:grid-cols-4', 5: 'xl:grid-cols-5' }[
                            cardRows.length
                        ] ?? 'xl:grid-cols-3'
                    "
                    :aria-label="`${title} summary`"
                >
                    <SparkTile
                        v-for="card in cardRows"
                        :key="card.label"
                        :label="card.label"
                        :value="card.value"
                        :delta="
                            'previous' in card
                                ? `Previous period: ${card.previous}`
                                : undefined
                        "
                        :points="tileTrends[card.label]"
                        :selectable="
                            report.kind === 'in-clinic' &&
                            timeKeys[card.label] !== undefined
                        "
                        :active="
                            report.kind === 'in-clinic' &&
                            timeKeys[card.label] === timeMetric
                        "
                        @select="timeMetric = timeKeys[card.label]"
                    >
                        <p
                            v-if="'note' in card"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{ card.note }}
                        </p>
                    </SparkTile>
                </section>

                <SalesReconciliation
                    v-if="report.kind === 'sales'"
                    :totals="report.summary.reconciliation"
                />

                <section
                    v-if="chartPoints.length"
                    class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                    aria-labelledby="insights-daily-title"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <h2 id="insights-daily-title" class="font-semibold">
                            {{
                                section === 'sales'
                                    ? 'Net invoice sales trend'
                                    : section === 'patients'
                                      ? 'Patient age distribution'
                                      : 'Daily patient visits'
                            }}
                        </h2>
                        <div
                            v-if="calendarDays.length"
                            class="flex w-fit gap-0.5 rounded-full bg-muted p-[3px]"
                            role="group"
                            aria-label="Chart view"
                        >
                            <SlidingPill />
                            <button
                                v-for="view in [
                                    { id: 'columns', label: 'Columns' },
                                    { id: 'calendar', label: 'Calendar' },
                                ] as const"
                                :key="view.id"
                                type="button"
                                :aria-pressed="dailyView === view.id"
                                class="inline-flex items-center rounded-full px-3.5 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11 lg:min-h-8"
                                :class="
                                    dailyView === view.id
                                        ? 'bg-card text-foreground shadow-card'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="dailyView = view.id"
                            >
                                {{ view.label }}
                            </button>
                        </div>
                    </div>
                    <div
                        class="mt-4 grid min-w-0 gap-4"
                        :class="
                            calendarDays.length
                                ? 'lg:grid-cols-[minmax(0,1fr)_15rem]'
                                : ''
                        "
                    >
                        <div class="min-w-0">
                            <CalendarHeatmap
                                v-if="
                                    calendarDays.length &&
                                    dailyView === 'calendar'
                                "
                                v-model:selected="selectedDay"
                                :label="
                                    section === 'sales'
                                        ? 'Net invoice sales by day'
                                        : 'Visits by day'
                                "
                                :from="data.from"
                                :to="data.to"
                                :days="calendarDays"
                                selectable
                            />
                            <ColumnChart
                                v-else
                                v-model:selected="selectedDay"
                                :label="
                                    section === 'patients'
                                        ? 'Patients by age group'
                                        : 'Each day'
                                "
                                :bars="chartPoints"
                                :selectable="calendarDays.length > 0"
                            />
                            <div
                                v-if="
                                    report.kind === 'sales' &&
                                    dailyView === 'columns'
                                "
                                class="flex justify-center gap-1 px-1"
                                aria-hidden="true"
                            >
                                <span
                                    v-for="(point, pointIndex) in chartPoints"
                                    :key="`patients-${pointIndex}`"
                                    class="max-w-16 min-w-0 flex-1 truncate text-center text-xs text-muted-foreground"
                                    :class="
                                        pointIndex %
                                        labelStep(chartPoints.length)
                                            ? 'invisible'
                                            : ''
                                    "
                                    >{{ point.patients }}</span
                                >
                            </div>
                        </div>
                        <aside
                            v-if="calendarDays.length"
                            class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))]"
                            aria-live="polite"
                            data-testid="insights-picked-day"
                        >
                            <template v-if="pickedDay">
                                <p class="text-xs text-muted-foreground">
                                    Picked day
                                </p>
                                <p class="mt-0.5 font-semibold">
                                    {{ pickedDay.date }}
                                </p>
                                <dl class="mt-3 grid gap-2">
                                    <div
                                        v-for="line in pickedDay.lines"
                                        :key="line.label"
                                    >
                                        <dt
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ line.label }}
                                        </dt>
                                        <dd
                                            class="text-xl font-semibold tabular-nums"
                                        >
                                            {{ line.value }}
                                        </dd>
                                    </div>
                                </dl>
                            </template>
                            <p v-else class="text-sm text-muted-foreground">
                                Press a day on the chart to see its figures
                                here.
                            </p>
                        </aside>
                    </div>
                </section>

                <div
                    v-if="receiptChart"
                    class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]"
                >
                    <section
                        class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                        aria-labelledby="insights-receipts-chart"
                    >
                        <h2
                            id="insights-receipts-chart"
                            class="mb-4 font-semibold"
                        >
                            Net received each day, by payment method
                        </h2>
                        <StackedColumnChart
                            v-if="receiptChart.columns.length"
                            label="Net received each day, by payment method"
                            :series="receiptChart.series"
                            :columns="receiptChart.columns"
                            :format="money"
                        />
                        <p
                            v-else
                            class="py-6 text-center text-sm text-muted-foreground"
                        >
                            No receipts for this period.
                        </p>
                    </section>
                    <section
                        class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                        aria-labelledby="insights-method-share"
                    >
                        <h2
                            id="insights-method-share"
                            class="mb-4 font-semibold"
                        >
                            Payment method share
                        </h2>
                        <DonutChart
                            v-if="methodSlices.length"
                            label="Payment method share"
                            :slices="methodSlices"
                            total-label="Payments received"
                            :total-display="
                                report.kind === 'payments'
                                    ? money(report.summary.receivedSen)
                                    : ''
                            "
                        />
                        <p
                            v-else
                            class="py-6 text-center text-sm text-muted-foreground"
                        >
                            No payments for this period.
                        </p>
                    </section>
                </div>

                <ReceiptDays
                    v-if="report.kind === 'payments'"
                    :rows="visibleReceiptRows"
                />

                <section
                    v-if="hourlyPatients.length"
                    class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                >
                    <h2 class="mb-4 font-semibold">Average hourly patients</h2>
                    <ColumnChart
                        label="Average hourly patients"
                        :bars="hourlyPatients"
                        height-class="h-48"
                    />
                </section>

                <section
                    v-if="timeChart"
                    class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                    aria-labelledby="insights-time-chart"
                >
                    <h2 id="insights-time-chart" class="font-semibold">
                        {{ timeChart.title }}
                    </h2>
                    <p class="mt-1 mb-4 text-xs text-muted-foreground">
                        Press a time tile above to change this chart.
                    </p>
                    <AreaLineChart
                        :label="timeChart.title"
                        :points="timeChart.points"
                        :average="timeChart.previousAverage"
                        :average-label="`Previous period average, ${timeChart.previousAverage} min`"
                        :format="(value: number) => `${value} min`"
                    />
                </section>

                <section
                    v-if="report.kind === 'in-clinic'"
                    class="grid gap-4 xl:grid-cols-2"
                >
                    <article
                        class="rounded-2xl bg-card p-4 shadow-card xl:col-span-2 dark:ring-1 dark:ring-white/5"
                    >
                        <h2 class="mb-4 font-semibold">Visit priority</h2>
                        <DonutChart
                            label="Visit priority"
                            :slices="[
                                {
                                    label: 'Urgent',
                                    value: report.priority.urgent,
                                    display: String(report.priority.urgent),
                                },
                                {
                                    label: 'Normal',
                                    value: report.priority.normal,
                                    display: String(report.priority.normal),
                                },
                            ]"
                            total-label="Visits"
                            :total-display="
                                String(
                                    report.priority.urgent +
                                        report.priority.normal,
                                )
                            "
                        />
                    </article>
                    <article
                        class="overflow-x-auto rounded-2xl bg-card p-4 shadow-card xl:col-span-2 dark:ring-1 dark:ring-white/5"
                    >
                        <h2 class="font-semibold">
                            Clinic activity by weekday and hour
                        </h2>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Based on registered visits; not a staffing or
                            appointment schedule.
                        </p>
                        <table
                            class="mt-4 w-full min-w-[640px] text-center text-xs"
                        >
                            <thead>
                                <tr>
                                    <th class="p-1 text-left">Day</th>
                                    <th
                                        v-for="hour in 24"
                                        :key="hour"
                                        class="p-1 font-normal"
                                    >
                                        {{ hour - 1 }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(day, dayIndex) in dayNames"
                                    :key="day"
                                >
                                    <th class="p-1 text-left font-normal">
                                        {{ day }}
                                    </th>
                                    <td
                                        v-for="hour in 24"
                                        :key="hour"
                                        class="p-1"
                                    >
                                        <span
                                            class="block h-5 rounded-sm"
                                            :style="{
                                                backgroundColor: `color-mix(in srgb, var(--primary) ${Math.round(((report.doctorOccupancy[dayIndex]?.[hour - 1] ?? 0) / occupancyMax) * 80)}%, white)`,
                                            }"
                                            :title="`${day} ${hour - 1}:00 · ${report.doctorOccupancy[dayIndex]?.[hour - 1] ?? 0} visits`"
                                        ></span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </article>
                </section>

                <section
                    v-if="report.kind === 'patients'"
                    class="grid gap-4 xl:grid-cols-2"
                >
                    <article
                        class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 xl:col-span-2 dark:ring-1 dark:ring-white/5"
                    >
                        <h2 class="mb-4 font-semibold">Age and gender</h2>
                        <AgePyramid :bands="report.ageByGender" />
                    </article>
                    <article
                        class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    >
                        <h2 class="mb-4 font-semibold">Gender</h2>
                        <DonutChart
                            label="Gender"
                            :slices="countSlices(report.gender)"
                            total-label="Patients"
                            :total-display="countTotal(report.gender)"
                        />
                    </article>
                    <article
                        class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    >
                        <h2 class="mb-4 font-semibold">Visits per patient</h2>
                        <ColumnChart
                            label="Visits per patient"
                            :bars="
                                Object.entries(report.visitFrequency).map(
                                    ([label, count]) => ({
                                        label,
                                        value: count,
                                        detail: `${count} patients`,
                                    }),
                                )
                            "
                            height-class="h-44"
                        />
                    </article>
                </section>

                <section
                    v-if="report.kind === 'inventory' && report.medicineSales"
                    class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                    aria-labelledby="insights-top-medicines"
                >
                    <h2 id="insights-top-medicines" class="mb-4 font-semibold">
                        Top medicines · gross item sales
                    </h2>
                    <RankingBars
                        label="Top medicines"
                        :items="
                            report.medicineSales.map((row) => ({
                                name: row.name,
                                value: row.salesSen ?? 0,
                                display: money(row.salesSen ?? 0),
                            }))
                        "
                    />
                </section>

                <section
                    v-if="tableGroups.length"
                    class="grid gap-4 xl:grid-cols-2"
                    aria-label="Rankings"
                >
                    <article
                        v-for="group in visibleGroups"
                        :key="group.title"
                        class="min-w-0 overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
                        :class="
                            group.title === 'Panel claim outcomes' ||
                            visibleGroups.length === 1
                                ? 'xl:col-span-2'
                                : ''
                        "
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-3 border-b p-4"
                        >
                            <h2 class="font-semibold">{{ group.title }}</h2>
                            <Input
                                v-model="searches[group.title]"
                                class="h-9 max-w-56"
                                :placeholder="searchPlaceholder(group.title)"
                                :aria-label="`Search ${group.title}`"
                            />
                        </div>
                        <div class="overflow-x-auto p-4">
                            <p
                                v-if="group.truncated"
                                class="mb-3 rounded-md bg-muted px-3 py-2 text-xs text-muted-foreground"
                                role="status"
                            >
                                Showing the top 100 results. Search covers only
                                the results shown.
                            </p>
                            <table
                                class="w-full text-left text-sm"
                                :class="
                                    group.title === 'Panel claim outcomes'
                                        ? 'min-w-[760px]'
                                        : 'sm:min-w-[420px]'
                                "
                            >
                                <thead>
                                    <tr
                                        class="border-b text-xs text-muted-foreground"
                                    >
                                        <th class="p-2">#</th>
                                        <th class="p-2">Name</th>
                                        <template
                                            v-if="
                                                group.title ===
                                                'Panel claim outcomes'
                                            "
                                        >
                                            <th class="p-2 text-right">
                                                Claim pack
                                            </th>
                                            <th class="p-2 text-right">
                                                Accepted
                                            </th>
                                            <th class="p-2 text-right">
                                                Remitted
                                            </th>
                                            <th class="p-2 text-right">
                                                Outstanding
                                            </th>
                                        </template>
                                        <template v-else>
                                            <th class="p-2 text-right">
                                                Sales / amount
                                            </th>
                                            <th class="p-2 text-right">
                                                Patients / units
                                            </th>
                                        </template>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="(row, rowIndex) in group.rows"
                                        :key="`${group.title}-${rowIndex}`"
                                        class="border-b last:border-0"
                                    >
                                        <td class="p-2 text-muted-foreground">
                                            {{ rowIndex + 1 }}
                                        </td>
                                        <td
                                            class="p-2 font-medium max-sm:[overflow-wrap:anywhere]"
                                        >
                                            <span
                                                class="sm:line-clamp-2"
                                                :title="row.name"
                                                >{{ row.name }}</span
                                            >
                                        </td>
                                        <template
                                            v-if="
                                                group.title ===
                                                'Panel claim outcomes'
                                            "
                                        >
                                            <td
                                                class="p-2 text-right whitespace-nowrap tabular-nums"
                                            >
                                                {{
                                                    money(
                                                        row.claimAmountSen ?? 0,
                                                    )
                                                }}
                                            </td>
                                            <td
                                                class="p-2 text-right whitespace-nowrap tabular-nums"
                                            >
                                                {{
                                                    money(
                                                        row.acceptedClaimSen ??
                                                            0,
                                                    )
                                                }}
                                            </td>
                                            <td
                                                class="p-2 text-right whitespace-nowrap tabular-nums"
                                            >
                                                {{
                                                    money(
                                                        row.remittedClaimSen ??
                                                            0,
                                                    )
                                                }}
                                            </td>
                                            <td
                                                class="p-2 text-right whitespace-nowrap tabular-nums"
                                            >
                                                {{
                                                    money(
                                                        row.outstandingClaimSen ??
                                                            0,
                                                    )
                                                }}
                                            </td>
                                        </template>
                                        <template v-else>
                                            <td
                                                class="p-2 text-right whitespace-nowrap tabular-nums"
                                            >
                                                {{
                                                    money(
                                                        row.salesSen ??
                                                            row.amountSen ??
                                                            row.billedSen ??
                                                            0,
                                                    )
                                                }}
                                            </td>
                                            <td
                                                class="p-2 text-right whitespace-nowrap tabular-nums"
                                            >
                                                <template
                                                    v-if="
                                                        row.billedSen !==
                                                        undefined
                                                    "
                                                    ><span class="block"
                                                        >{{
                                                            money(
                                                                row.approvedSen ??
                                                                    0,
                                                            )
                                                        }}
                                                        approved</span
                                                    ><span
                                                        class="block text-xs text-muted-foreground"
                                                        >{{
                                                            money(
                                                                row.rejectedSen ??
                                                                    0,
                                                            )
                                                        }}
                                                        rejected</span
                                                    ></template
                                                >
                                                <template v-else>{{
                                                    row.patients ??
                                                    row.unitsSold ??
                                                    '—'
                                                }}</template>
                                            </td>
                                        </template>
                                    </tr>
                                    <tr v-if="group.rows.length === 0">
                                        <td
                                            :colspan="
                                                group.title ===
                                                'Panel claim outcomes'
                                                    ? 6
                                                    : 4
                                            "
                                            class="p-6 text-center text-muted-foreground"
                                        >
                                            No data for this period.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </article>
                </section>
            </main>
            <CountNotes :lines="notes" />
        </div>
    </div>
</template>
