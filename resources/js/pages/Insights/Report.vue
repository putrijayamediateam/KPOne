<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DateRangePicker from '@/components/insights/DateRangePicker.vue';
import SalesReconciliation from '@/components/insights/SalesReconciliation.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import { useScrollStrip } from '@/composables/useScrollStrip';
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
const exportDirty = computed(
    () =>
        selectedBranch.value !== props.filters.branch ||
        from.value !== props.filters.from ||
        to.value !== props.filters.to ||
        doctor.value !==
            (props.filters.doctor ? String(props.filters.doctor) : ''),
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

// BIL-31: the Overview tab shows only to holders of the overview permission (Director, Finance Officer).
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

// Under a long trend (a month of bars) only every 2nd or 5th date and its number is shown, so the labels never run together.
const labelStep = computed(() =>
    chartPoints.value.length > 24 ? 5 : chartPoints.value.length > 12 ? 2 : 1,
);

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
const titles: Record<InsightsRangeFilters['section'], string> = {
    sales: 'Sales',
    'in-clinic': 'In-clinic',
    payments: 'Payments',
    inventory: 'Inventory',
    patients: 'Patients',
};
const title = computed(() => titles[section.value]);

// 390 px: the report tabs are one scrolling row; the current report is brought into view and the hidden edge fades.
const reportTabs = ref<HTMLElement | null>(null);
const { measure: measureReportTabs, fadeStyle: reportTabsFade } =
    useScrollStrip(reportTabs, '[aria-current="page"]');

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
                note: 'Stocktake losses, damage adjustments and approved write-offs for expiry or other reasons. Reversed write-offs and reversed count losses are left out. Counts all stock units together.',
            },
            {
                label: 'Treatment-room waste',
                value: `${value.summary.treatmentWasteUnits} units`,
                note: 'Stock wasted in treatment rooms (opened, spilled or broken, contaminated or other). Reversed entries are left out. Not included in Recorded wastage. Counts all stock units together.',
            },
            {
                label: 'Inventory value',
                value: 'Unavailable',
                note: 'Inventory receipt costs are not recorded.',
            },
            {
                label: 'Cost of inventory sold',
                value: 'Unavailable',
                note: 'No stock-cost valuation method is recorded.',
            },
        ];
    }

    return [
        { label: 'Patients', value: String(value.summary.patients) },
        { label: 'Visits', value: String(value.summary.visits) },
        {
            label: 'Appointments',
            value: 'Unavailable',
            note: 'Appointment records are not part of the current system.',
        },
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
            { title: 'Packages ranking', rows: value.packages },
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

    if (value.kind === 'inventory') {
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
const chartMax = computed(() =>
    Math.max(1, ...chartPoints.value.map((point) => point.value)),
);
const hourlyPatients = computed(() =>
    report.value.kind === 'in-clinic'
        ? report.value.hourlyPatients.map((point) => ({
              label: String(point.hour).padStart(2, '0'),
              value: point.patients,
              detail: `${point.patients} visits`,
          }))
        : [],
);
const hourlyMax = computed(() =>
    Math.max(1, ...hourlyPatients.value.map((point) => point.value)),
);
const timeTrends = computed(() =>
    report.value.kind === 'in-clinic'
        ? [
              {
                  title: 'In-clinic time trend',
                  points: report.value.time.inClinic.trend,
              },
              {
                  title: 'Waiting time trend',
                  points: report.value.time.waiting.trend,
              },
              {
                  title: 'Serving time trend',
                  points: report.value.time.serving.trend,
              },
          ]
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
    router.get(
        `/insights/${section.value}`,
        {
            branch:
                selectedBranch.value === 'all'
                    ? undefined
                    : selectedBranch.value,
            from: from.value,
            to: to.value,
            doctor: doctor.value || undefined,
        },
        { preserveScroll: true, replace: true },
    );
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
</script>

<template>
    <Head :title="`Insights · ${title}`" />
    <div class="flex min-w-0 flex-1 flex-col">
        <header
            class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-foreground/5 bg-background/80 px-5 py-3.5 backdrop-blur lg:px-7"
        >
            <div class="text-[13px] text-muted-foreground">Insights</div>
            <span aria-hidden="true" class="text-muted-foreground/60">/</span>
            <div class="text-[13px] font-semibold">{{ title }}</div>
            <span
                class="w-full text-[12.5px] text-muted-foreground sm:ml-auto sm:w-auto"
                >Aggregates only. No patient list or patient-level
                ranking.</span
            >
        </header>
        <div
            class="flex min-w-0 flex-1 flex-col gap-3.5 px-4 pt-4 pb-5 lg:px-5"
        >
            <main class="flex min-w-0 flex-1 flex-col gap-5 md:gap-6">
                <PageHeader
                    :title="title"
                    :description="`${formatDate(data.from)}${data.from === data.to ? '' : ` – ${formatDate(data.to)}`} · Compared with ${formatDate(data.previousFrom)}${data.previousFrom === data.previousTo ? '' : ` – ${formatDate(data.previousTo)}`}`"
                />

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
                        :aria-current="item.id === section ? 'page' : undefined"
                        class="inline-flex items-center rounded-full px-4 py-1.5 text-sm whitespace-nowrap max-lg:min-h-11"
                        :class="
                            item.id === section
                                ? 'bg-card font-medium text-foreground shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]'
                                : 'text-foreground hover:bg-accent'
                        "
                    >
                        {{ item.title }}
                    </a>
                </nav>

                <form
                    class="flex flex-wrap items-end gap-3 rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    @submit.prevent="applyFilters"
                >
                    <label class="grid gap-1 text-xs font-medium">
                        Branch
                        <OperationalSelect
                            id="insights-filter-branch"
                            v-model="selectedBranch"
                            label="Branch"
                            :options="branchOptions"
                            trigger-class="h-10 min-w-52"
                        />
                    </label>
                    <label
                        v-if="section !== 'inventory'"
                        class="grid gap-1 text-xs font-medium"
                    >
                        Doctor
                        <OperationalSelect
                            id="insights-filter-doctor"
                            v-model="doctor"
                            label="Doctor"
                            :options="doctorOptions"
                            trigger-class="h-10 min-w-52"
                        />
                    </label>
                    <label class="grid gap-1 text-xs font-medium">
                        Date range
                        <DateRangePicker
                            :from="from"
                            :to="to"
                            @change="applyDateRange"
                        />
                    </label>
                    <Button
                        type="submit"
                        class="rounded-full bg-foreground px-5 font-semibold text-background hover:bg-foreground/90 dark:bg-primary dark:text-primary-foreground dark:hover:bg-primary/90"
                        >Apply filters</Button
                    >
                </form>

                <div
                    v-if="section === 'sales' && summaryDownloadUrl"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-label="Sales summary download"
                >
                    <div class="min-w-0 text-sm">
                        <h2 class="font-semibold">Sales summary</h2>
                        <p class="text-muted-foreground">
                            Aggregate summary only. Current results for the
                            applied filters; generated time is included. Tables
                            are not included.
                        </p>
                        <p v-if="exportDirty" role="status">
                            Apply filters before downloading.
                        </p>
                        <p v-if="downloadError" role="alert">
                            {{ downloadError }}
                        </p>
                    </div>
                    <Button
                        v-if="!exportDirty"
                        as-child
                        variant="outline"
                        class="w-full sm:w-auto"
                        ><a :href="summaryDownloadUrl"
                            >Download summary CSV</a
                        ></Button
                    >
                    <Button
                        v-else
                        disabled
                        variant="outline"
                        class="w-full sm:w-auto"
                        >Download summary CSV</Button
                    >
                </div>

                <section
                    v-if="dailyDownloadUrl"
                    aria-label="Daily aggregate download"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                >
                    <div class="min-w-0 text-sm">
                        <h2 class="font-semibold">
                            {{
                                section === 'sales'
                                    ? 'Daily net invoice sales'
                                    : 'Daily receipts by payment method'
                            }}
                        </h2>
                        <p class="text-muted-foreground">
                            {{
                                section === 'sales'
                                    ? 'Invoice finalisation date, current adjusted payable; refund credits and Panel claim adjustments on the day they were approved or confirmed. Matches the daily trend. Empty dates are zero.'
                                    : 'Receipt date, not invoice date. Original receipts less reversed receipts = currently posted receipts. Later reversals restate the original receipt date; not refund-date cash flow. Panel claim remittances excluded.'
                            }}
                        </p>
                        <p v-if="exportDirty" role="status">
                            Apply filters before downloading.
                        </p>
                        <p v-if="downloadError" role="alert">
                            {{ downloadError }}
                        </p>
                    </div>
                    <Button
                        v-if="!exportDirty"
                        as-child
                        variant="outline"
                        class="w-full sm:w-auto"
                        ><a :href="dailyDownloadUrl">{{
                            section === 'sales'
                                ? 'Download daily CSV'
                                : 'Download receipts by payment method CSV'
                        }}</a></Button
                    >
                    <Button
                        v-else
                        disabled
                        variant="outline"
                        class="w-full sm:w-auto"
                        >{{
                            section === 'sales'
                                ? 'Download daily CSV'
                                : 'Download receipts by payment method CSV'
                        }}</Button
                    >
                </section>

                <section
                    v-if="report.kind === 'payments'"
                    aria-label="Receipt-date reconciliation"
                    class="min-w-0 rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                >
                    <h2 class="font-semibold">
                        Receipts by local business date and payment method
                    </h2>
                    <p class="my-2 text-sm text-muted-foreground">
                        Receipt amounts, including later reversals on their
                        original receipt date. Net matches the current posted
                        receipts used by terminal reconciliation. The existing
                        Payments received card and Payment method ranking use
                        posted allocations against finalised invoices and may
                        differ. These bases are not combined. Zero-only rows are
                        hidden here; the CSV includes every date/method.
                    </p>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <th class="p-2">Local receipt date</th>
                                    <th class="p-2">Payment method</th>
                                    <th class="p-2">Receipts (MYR)</th>
                                    <th class="p-2">Reversed (MYR)</th>
                                    <th class="p-2">Net received (MYR)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="visibleReceiptRows.length === 0">
                                    <td
                                        colspan="5"
                                        class="p-2 text-muted-foreground"
                                    >
                                        No receipts for this period.
                                    </td>
                                </tr>
                                <tr
                                    v-for="row in visibleReceiptRows"
                                    :key="`${row.date}:${row.methodCode}`"
                                >
                                    <td class="p-2 whitespace-nowrap">
                                        {{ formatDate(row.date) }}
                                    </td>
                                    <td class="p-2">
                                        {{
                                            row.methodCode === '(none)'
                                                ? 'No receipts'
                                                : `${row.method} (${row.methodCode})`
                                        }}
                                    </td>
                                    <td class="p-2">
                                        {{ money(row.receiptsSen) }}
                                    </td>
                                    <td class="p-2">
                                        {{ money(row.reversedSen) }}
                                    </td>
                                    <td class="p-2">{{ money(row.netSen) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section
                    class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                    :aria-label="`${title} summary`"
                >
                    <article
                        v-for="card in cardRows"
                        :key="card.label"
                        class="min-h-28 rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    >
                        <p class="text-xs text-muted-foreground">
                            {{ card.label }}
                        </p>
                        <p class="mt-2 text-2xl font-semibold tabular-nums">
                            {{ card.value }}
                        </p>
                        <p
                            v-if="'previous' in card"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            Previous period: {{ card.previous }}
                        </p>
                        <p
                            v-if="'note' in card"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{ card.note }}
                        </p>
                    </article>
                </section>

                <SalesReconciliation
                    v-if="report.kind === 'sales'"
                    :totals="report.summary.reconciliation"
                />

                <section
                    v-if="chartPoints.length"
                    class="rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] md:p-5"
                >
                    <h2 class="font-semibold">
                        {{
                            section === 'sales'
                                ? 'Net invoice sales trend'
                                : section === 'patients'
                                  ? 'Patient age distribution'
                                  : 'Daily patient visits'
                        }}
                    </h2>
                    <p
                        v-if="report.kind === 'sales'"
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        The number under each date is that day's patients.
                        Patients are distinct patient records in the net-sales
                        invoice cohort, once per local finalisation date across
                        selected branches. Repeat invoices on that date count
                        once; another date counts again. Daily counts need not
                        sum to the period distinct count.
                    </p>
                    <div
                        class="mt-5 flex h-56 items-end gap-1 overflow-x-auto border-b border-l px-2"
                    >
                        <div
                            v-for="(point, pointIndex) in chartPoints"
                            :key="point.label"
                            class="group flex h-full min-w-5 flex-1 flex-col justify-end"
                        >
                            <div
                                class="relative w-full rounded-t bg-primary/75 hover:bg-primary"
                                :style="{
                                    height: `${Math.max(point.value > 0 ? 3 : 0, (point.value / chartMax) * 100)}%`,
                                }"
                                :aria-label="`${point.label}: ${point.detail}`"
                            >
                                <span
                                    class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded bg-foreground px-2 py-1 text-xs whitespace-nowrap text-background group-hover:block"
                                    >{{ point.label }} ·
                                    {{ point.detail }}</span
                                >
                            </div>
                            <span
                                class="mt-1 truncate text-center text-[10px] text-muted-foreground"
                                :class="
                                    pointIndex % labelStep ? 'invisible' : ''
                                "
                                >{{ point.label }}</span
                            >
                            <span
                                v-if="point.patients !== undefined"
                                class="text-center text-[10px] text-muted-foreground"
                                :class="
                                    pointIndex % labelStep ? 'invisible' : ''
                                "
                                >{{ point.patients }}</span
                            >
                        </div>
                    </div>
                </section>

                <p
                    v-if="report.kind === 'payments'"
                    class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
                >
                    Panel claim packs, accepted amounts and current outstanding
                    are grouped by the Invoice finalization date in this range.
                    Panel remittances received use their recorded receipt date.
                    Panel claim remittances are separate from patient receipts
                    and do not change Invoice balances.
                </p>

                <section
                    v-if="hourlyPatients.length"
                    class="rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] md:p-5"
                >
                    <h2 class="font-semibold">Average hourly patients</h2>
                    <div
                        class="mt-5 flex h-48 items-end gap-1 overflow-x-auto border-b border-l px-2"
                    >
                        <div
                            v-for="point in hourlyPatients"
                            :key="point.label"
                            class="group flex h-full min-w-5 flex-1 flex-col justify-end"
                        >
                            <div
                                class="relative w-full rounded-t bg-primary/75 hover:bg-primary"
                                :style="{
                                    height: `${Math.max(point.value > 0 ? 3 : 0, (point.value / hourlyMax) * 100)}%`,
                                }"
                                :aria-label="`${point.label}: ${point.detail}`"
                            >
                                <span
                                    class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded bg-foreground px-2 py-1 text-xs whitespace-nowrap text-background group-hover:block"
                                    >{{ point.label }} ·
                                    {{ point.detail }}</span
                                >
                            </div>
                            <span
                                class="mt-1 text-center text-[10px] text-muted-foreground"
                                >{{ point.label }}</span
                            >
                        </div>
                    </div>
                </section>

                <section
                    v-if="timeTrends.length"
                    class="grid gap-4 xl:grid-cols-3"
                >
                    <article
                        v-for="trend in timeTrends"
                        :key="trend.title"
                        class="rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    >
                        <h2 class="font-semibold">{{ trend.title }}</h2>
                        <div
                            class="mt-4 flex h-36 items-end gap-1 overflow-x-auto border-b border-l px-2"
                        >
                            <div
                                v-for="point in trend.points"
                                :key="point.date"
                                class="group flex h-full min-w-5 flex-1 flex-col justify-end"
                            >
                                <div
                                    class="relative w-full rounded-t bg-primary/75 hover:bg-primary"
                                    :style="{
                                        height: `${Math.max(point.minutes > 0 ? 3 : 0, (point.minutes / Math.max(1, ...trend.points.map((item) => item.minutes))) * 100)}%`,
                                    }"
                                    :aria-label="`${formatDate(point.date)}: ${point.minutes} minutes`"
                                >
                                    <span
                                        class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded bg-foreground px-2 py-1 text-xs whitespace-nowrap text-background group-hover:block"
                                        >{{ formatDate(point.date) }} ·
                                        {{ point.minutes }} min</span
                                    >
                                </div>
                                <span
                                    class="mt-1 truncate text-center text-[10px] text-muted-foreground"
                                    >{{ formatDayMonth(point.date) }}</span
                                >
                            </div>
                        </div>
                    </article>
                </section>

                <section
                    v-if="report.kind === 'in-clinic'"
                    class="grid gap-4 xl:grid-cols-2"
                >
                    <article
                        class="rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    >
                        <h2 class="font-semibold">Visit priority</h2>
                        <p class="mt-2 text-sm text-muted-foreground">
                            Urgent {{ report.priority.urgent }} · Normal
                            {{ report.priority.normal }}
                        </p>
                    </article>
                    <article
                        class="overflow-x-auto rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] xl:col-span-2"
                    >
                        <h2 class="font-semibold">
                            Clinic activity by weekday and hour
                        </h2>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Based on registered visits; not a staffing or
                            appointment schedule.
                        </p>
                        <table
                            class="mt-4 w-full min-w-[760px] text-center text-xs"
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
                        class="rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    >
                        <h2 class="font-semibold">Gender</h2>
                        <dl class="mt-3 space-y-2 text-sm">
                            <div
                                v-for="(count, label) in report.gender"
                                :key="label"
                                class="flex justify-between border-b py-2"
                            >
                                <dt class="capitalize">{{ label }}</dt>
                                <dd class="font-medium tabular-nums">
                                    {{ count }}
                                </dd>
                            </div>
                        </dl>
                    </article>
                    <article
                        class="rounded-[22px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    >
                        <h2 class="font-semibold">Visits per patient</h2>
                        <dl class="mt-3 space-y-2 text-sm">
                            <div
                                v-for="(count, label) in report.visitFrequency"
                                :key="label"
                                class="flex justify-between border-b py-2"
                            >
                                <dt>{{ label }}</dt>
                                <dd class="font-medium tabular-nums">
                                    {{ count }}
                                </dd>
                            </div>
                        </dl>
                    </article>
                    <p
                        class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground xl:col-span-2"
                    >
                        Walk-in versus appointment is not available: the current
                        system records visits but has no appointment records.
                    </p>
                </section>

                <section
                    v-if="tableGroups.length"
                    class="grid gap-4 xl:grid-cols-2"
                    aria-label="Rankings"
                >
                    <article
                        v-for="group in visibleGroups"
                        :key="group.title"
                        class="min-w-0 overflow-hidden rounded-[22px] bg-card shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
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
                                                    >{{
                                                        money(
                                                            row.approvedSen ??
                                                                0,
                                                        )
                                                    }}
                                                    approved ·
                                                    {{
                                                        money(
                                                            row.rejectedSen ??
                                                                0,
                                                        )
                                                    }}
                                                    rejected</template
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
                                            {{
                                                group.title ===
                                                'Packages ranking'
                                                    ? 'Package billing is not supported.'
                                                    : 'No data for this period.'
                                            }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </article>
                </section>

                <p
                    v-if="report.kind === 'sales'"
                    class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
                >
                    Package sales are unavailable because package line items are
                    not supported by the current billing catalogue.
                </p>
            </main>
            <aside
                class="flex min-w-0 flex-none flex-col gap-3.5"
                aria-label="About this page"
            >
                <section
                    class="flex flex-col gap-2 rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-label="How this tab counts"
                >
                    <h2 class="text-[15px] font-semibold">
                        How this tab counts
                    </h2>
                    <p class="rounded-xl bg-muted px-2.5 py-2 text-[12.5px]">
                        Each figure is compared with the previous period of the
                        same length.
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
            </aside>
        </div>
    </div>
</template>
