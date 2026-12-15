<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, Info, TriangleAlert } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CsvDownloadButton from '@/components/inventory/CsvDownloadButton.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import ReportNav from '@/components/reports/ReportNav.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import { OperationalTabs } from '@/components/ui/tabs';
import { quantityWithUnit } from '@/lib/inventory-words';
import { formatDate } from '@/lib/presentation';

/**
 * STK-28 in Classic: stock value, cost of goods sold, margin and losses (Director only), with the STK-29 journal summary
 * download. The only Stock value page since Classic only (CO-6 removed the V2 copy; owner decision 2026-11-19,
 * replacing the 2026-11-15 "new layout only" page). Figures come from the server; this page
 * only formats them. Every figure uses the weighted average cost policy the clinic's accountant approved verbally on
 * 25 Nov 2026 (REL-STK); it is still a management report, so the banner shows once, above the summary.
 */
type StockRow = {
    sku: string;
    medicine: string;
    unit: string;
    quantity: string;
    uncostedQuantity: string;
    averageMilliSen: number | null;
    valueSen: number;
    includesEstimate: boolean;
    group: string;
    priceSen: number | null;
    marginPercent: number | null;
};
type MedicineRow = {
    medicine: string;
    code: string;
    salesSen: number;
    costSen: number | null;
    marginSen: number | null;
    marginPercent: number | null;
    reason: string | null;
};
type LossRow = {
    key: string;
    label: string;
    count: number;
    sen: number;
    uncosted: boolean;
};
type Report = {
    banner: string;
    handCostChanges?: { id: number; message: string }[];
    filters: {
        branch: string;
        from: string;
        to: string;
        today: string;
        maxDays: number;
    };
    branches: { id: string; name: string }[];
    scopeLabel: string;
    periodEnd: string;
    generatedAt: string;
    timezone: string;
    summary: {
        stockValueSen: number;
        cogsSen: number;
        dispenseCostSen: number;
        usageCostSen: number;
        salesSen: number;
        marginSen: number;
        marginPercent: number | null;
        lossesSen: number;
        inTransitSen: number;
        uncostedSkus: number;
        estimateSkus: number;
        noPriceSkus: number;
        groups: { group: string; valueSen: number }[];
        marginHealth: {
            high: number;
            mid: number;
            low: number;
            missing: number;
        };
    };
    stock: StockRow[];
    medicines: MedicineRow[];
    losses: { rows: LossRow[]; creditsWithoutAmount: number };
    refused?: string[];
};

const props = defineProps<{ report: Report; canDownload?: boolean }>();

const PAGE_SIZE = 25;

// A filter refused by the server shows the default period, with its reason at the top of the page.
const refused = computed(() => props.report.refused ?? []);

// ---- Formatting (no maths beyond display) ----
/** Whole sen to "RM 1,234.50", with a real minus sign for a negative figure; RM never wraps from its number. */
const money = (sen: number | null | undefined): string => {
    if (sen === null || sen === undefined) {
        return '—';
    }

    const abs = Math.abs(sen);
    const ringgit = String(Math.trunc(abs / 100)).replace(
        /\B(?=(\d{3})+(?!\d))/g,
        ',',
    );

    return `${sen < 0 ? '\u2212' : ''}RM\u00a0${ringgit}.${String(abs % 100).padStart(2, '0')}`;
};
/** An average per stock unit, in thousandths of a sen, to "RM 0.1234": up to four places so a tablet's cost is
 *  readable, with trailing zeros dropped down to two (page 47, owner pick B: "RM 0.60", not "RM 0.6000"). */
const perUnit = (milliSen: number | null): string =>
    milliSen === null
        ? '—'
        : `RM\u00a0${(milliSen / 100_000).toFixed(4).replace(/(\.\d{2}\d*?)0+$/, '$1')}`;
const percent = (value: number | null): string =>
    value === null
        ? '—'
        : `${value < 0 ? '\u2212' : ''}${Math.abs(value).toFixed(1)}%`;
/** A word beside a margin, so colour is never the only signal. */
const marginWord = (sen: number | null): string | null =>
    sen === null ? null : sen < 0 ? 'Loss' : sen === 0 ? 'No margin' : null;
const unbroken = (code: string) => code.replaceAll('-', '‑');
const s = props.report.summary;

// Menu 6 (owner, 15 Dec 2026): the prototype's "Stock value by group" donut and "Margin health" bars.
const GROUP_OPACITY = [1, 0.75, 0.55, 0.4, 0.28, 0.16];
const groupTotal = computed(() =>
    s.groups.reduce((sum, g) => sum + g.valueSen, 0),
);
const groupArcs = computed(() => {
    let offset = 0;

    return s.groups.map((g, index) => {
        const part =
            groupTotal.value > 0 ? (g.valueSen / groupTotal.value) * 100 : 0;
        const arc = {
            ...g,
            part,
            offset,
            opacity: GROUP_OPACITY[index] ?? 0.16,
        };
        offset += part;

        return arc;
    });
});
const healthRows = computed(() => {
    const h = s.marginHealth;
    const count = h.high + h.mid + h.low + h.missing;

    return [
        { label: 'Margin 30% or more', n: h.high, bar: 'bg-success' },
        { label: 'Margin 10% to 30%', n: h.mid, bar: 'bg-primary' },
        { label: 'Margin below 10%', n: h.low, bar: 'bg-destructive' },
        {
            label: 'Cost or price not set',
            n: h.missing,
            bar: 'bg-muted-foreground/50',
        },
    ].map((r) => ({ ...r, count, width: count > 0 ? (r.n / count) * 100 : 0 }));
});
const periodWords = computed(
    () =>
        `${formatDate(props.report.filters.from)} to ${formatDate(props.report.filters.to)}`,
);

// ---- Filters: an explicit Show; dates day first ----
const branch = ref(props.report.filters.branch);
const from = ref(props.report.filters.from);
const to = ref(props.report.filters.to);
const branchOptions = computed(() => [
    ...props.report.branches.map((b) => ({ value: b.id, label: b.name })),
    { value: 'all', label: 'All branches' },
]);
const days = computed(() =>
    /^\d{4}-\d{2}-\d{2}$/.test(from.value) &&
    /^\d{4}-\d{2}-\d{2}$/.test(to.value)
        ? Math.round(
              (Date.parse(`${to.value}T00:00:00Z`) -
                  Date.parse(`${from.value}T00:00:00Z`)) /
                  86_400_000,
          ) + 1
        : null,
);
const rangeError = computed<string | undefined>(() => {
    if (from.value && to.value && from.value > to.value) {
        return 'From must be on or before To.';
    }

    if (days.value !== null && days.value > props.report.filters.maxDays) {
        return `Choose ${props.report.filters.maxDays} days or fewer.`;
    }

    return undefined;
});
const ready = computed(
    () =>
        from.value !== '' && to.value !== '' && rangeError.value === undefined,
);
// Which hub the page was opened from: `via` rides along on every visit from here.
const inertiaPage = usePage();
const viaReports = computed(
    () =>
        new URLSearchParams(inertiaPage.url.split('?')[1] ?? '').get('via') ===
        'reports',
);
const headerLine = computed(
    () =>
        `${props.report.scopeLabel} · ${periodWords.value} · Generated ${props.report.generatedAt}`,
);
const busy = ref(false);
const show = () => {
    if (!ready.value) {
        return;
    }

    router.get(
        '/inventory/stock-value',
        {
            via: viaReports.value ? 'reports' : undefined,
            branch: branch.value,
            from: from.value,
            to: to.value,
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );
};

// ---- Period shortcuts: fill the dates and show, using the same Show request ----
const isoDay = (d: Date) => d.toISOString().slice(0, 10);
const periodShortcuts = computed(() => {
    const today = props.report.filters.today;
    const [y, m] = today.split('-').map(Number);
    const monthStart = isoDay(new Date(Date.UTC(y, m - 1, 1)));
    const lastMonthStart = isoDay(new Date(Date.UTC(y, m - 2, 1)));
    const lastMonthEnd = isoDay(new Date(Date.UTC(y, m - 1, 0)));
    const thirty = isoDay(
        new Date(Date.parse(`${today}T00:00:00Z`) - 29 * 86_400_000),
    );

    return [
        { label: 'This month', from: monthStart, to: today },
        { label: 'Last month', from: lastMonthStart, to: lastMonthEnd },
        { label: 'Last 30 days', from: thirty, to: today },
    ];
});
// Two shortcuts can cover the same dates (This month and Last 30 days on the 30th): only the first match looks pressed.
const pressedPeriod = computed(
    () =>
        periodShortcuts.value.find(
            (period) =>
                period.from === props.report.filters.from &&
                period.to === props.report.filters.to,
        )?.label ?? '',
);
// Page 47 (owner pick B): From and To open from "Choose dates", and stay open for a period no shortcut covers.
const datesOpen = ref(pressedPeriod.value === '');
// Owner, 10 Dec 2026: the cost policy sentence folds under a short label that stays visible (AGENTS valuation label).
const policyOpen = ref(false);
const applyShortcut = (period: { from: string; to: string }) => {
    from.value = period.from;
    to.value = period.to;
    show();
};

// ---- STK-29: monthly journal summary download ----
const monthNames = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];
/** The shown period, when it is one calendar month (to its last day, or to today for this month); otherwise null. */
const journalMonth = computed(() => {
    const { from: f, to: t, today, branch: b } = props.report.filters;

    if (!/^\d{4}-\d{2}-01$/.test(f) || f.slice(0, 7) !== t.slice(0, 7)) {
        return null;
    }

    const [year, month] = f.split('-').map(Number);
    const lastDay = new Date(Date.UTC(year, month, 0)).getUTCDate();
    const fullMonth =
        t === `${f.slice(0, 8)}${String(lastDay).padStart(2, '0')}`;
    const toDate = !fullMonth && t === today;

    if (!fullMonth && !toDate) {
        return null;
    }

    return {
        month: f.slice(0, 7),
        branch: b,
        label: `${monthNames[month - 1]} ${year} · ${props.report.scopeLabel} · ${fullMonth && t < today ? 'full month' : 'month to date'}`,
    };
});
const downloading = ref(false);
const journalError = ref<string | null>(null);
const journalDone = ref('');
const downloadJournal = async () => {
    if (downloading.value || !journalMonth.value) {
        return;
    }

    downloading.value = true;
    journalError.value = null;
    journalDone.value = '';

    try {
        const query = new URLSearchParams({
            branch: journalMonth.value.branch,
            month: journalMonth.value.month,
        });
        const response = await fetch(
            `/inventory/stock-value/journal?${query}`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            },
        );

        if (!response.ok) {
            const body = (await response.json().catch(() => null)) as {
                message?: string;
                errors?: Record<string, string[]>;
            } | null;
            journalError.value =
                Object.values(body?.errors ?? {})[0]?.[0] ??
                body?.message ??
                'The journal summary could not be prepared. Try again.';

            return;
        }

        const name =
            /filename="([^"]+)"/.exec(
                response.headers.get('Content-Disposition') ?? '',
            )?.[1] ?? 'kpjaya-stock-journal.csv';
        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = name;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
        journalDone.value = `Downloaded ${name}`;
    } catch {
        journalError.value =
            'The journal summary could not be prepared. Try again.';
    } finally {
        downloading.value = false;
    }
};

// ---- Summary ----
// With no medicine sales there is no margin to describe, so no word either.
const marginStatus = s.salesSen > 0 ? marginWord(s.marginSen) : null;
const summaryItems = computed(() => [
    {
        label: `Stock value on ${formatDate(props.report.periodEnd)}`,
        value: money(s.stockValueSen),
        detail:
            s.uncostedSkus > 0
                ? `${s.uncostedSkus} ${s.uncostedSkus === 1 ? 'medicine' : 'medicines'} with no cost recorded`
                : undefined,
        status: undefined,
        tone: 'neutral' as const,
    },
    {
        label: 'Cost of goods sold',
        value: money(s.cogsSen),
        // Page 47 (owner pick B): one short line; the dispensed part is in Cost and margin.
        detail:
            s.usageCostSen > 0
                ? `Includes treatment-room use ${money(s.usageCostSen)}`
                : undefined,
        status: undefined,
        tone: 'neutral' as const,
    },
    {
        label: 'Medicine sales',
        value: money(s.salesSen),
        detail: 'Before invoice discounts or surcharges',
        status: undefined,
        tone: 'neutral' as const,
    },
    {
        label: 'Gross margin',
        value: money(s.marginSen),
        detail:
            s.marginPercent === null
                ? 'No medicine sales in this period'
                : `${percent(s.marginPercent)} of medicine sales`,
        status: marginStatus ?? undefined,
        tone: marginStatus ? ('warning' as const) : ('neutral' as const),
    },
    {
        label: 'Losses',
        // A negative total means the credit notes outweighed the losses: shown as a gain in words, never "−RM … Gain".
        value: money(Math.abs(s.lossesSen)),
        detail:
            s.lossesSen < 0
                ? 'Supplier credits were more than the losses'
                : undefined,
        status: s.lossesSen < 0 ? 'Net gain' : undefined,
        tone: s.lossesSen < 0 ? ('success' as const) : ('neutral' as const),
    },
]);

// ---- Tabs and paging (25 a page, one pager per tab) ----
const tab = ref('value');
const tabs = computed(
    () =>
        [
            {
                value: 'value',
                label: 'Stock value',
                count: props.report.stock.length,
            },
            {
                value: 'margin',
                label: 'Cost and margin',
                count: props.report.medicines.length,
            },
            {
                value: 'losses',
                label: 'Losses',
                count: props.report.losses.rows.filter((r) => r.count > 0)
                    .length,
            },
            { value: 'counted', label: 'How this is counted' },
        ] as { value: string; label: string; count?: number }[],
);
const tabLabel = computed(
    () => tabs.value.find((t) => t.value === tab.value)?.label ?? '',
);
const page = ref(1);
watch(tab, () => (page.value = 1));
const rowsOf = <T,>(rows: T[]) =>
    rows.slice((page.value - 1) * PAGE_SIZE, page.value * PAGE_SIZE);
const lastPage = (rows: unknown[]) =>
    Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
const showing = (rows: unknown[]) =>
    `Showing ${rowsOf(rows).length} of ${rows.length}`;
const uncostedNames = computed(() =>
    props.report.stock
        .filter((r) => r.uncostedQuantity !== '0')
        .map(
            (r) =>
                `${r.medicine} ${r.sku} (${quantityWithUnit(r.uncostedQuantity, r.unit)})`,
        ),
);
const usageCost = s.usageCostSen;
const lossesTotal = s.lossesSen;
const lossHelp: Record<string, string> = {
    credit: 'Cost of the returned stock minus the supplier credit note amount. A gain when the credit was more than the cost.',
    count: 'Count losses and adjustments out, less count gains and adjustments in.',
};
</script>

<template>
    <Head title="Stock value and cost" />
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <!-- Page 47 (owner pick C, 8 Dec 2026): a tab of the Stock hub; the blue card holds the period, the journal
             download, the cost policy and the five figures. -->
        <!-- Owner, 9 Dec 2026 (pick B): opened from Reports (?via=reports) the page shows the Reports header and tabs,
             otherwise the Stock hub's. Never both; the server ignores `via`. -->
        <template v-if="viaReports">
            <PageHeader title="Reports" :description="headerLine" />
            <ReportNav />
        </template>
        <template v-else>
            <PageHeader title="Sales & cost" :description="headerLine">
                <template v-if="canDownload" #actions>
                    <CsvDownloadButton
                        kind="stock-value"
                        :query="{
                            branch: report.filters.branch,
                            from: report.filters.from,
                            to: report.filters.to,
                        }"
                    />
                </template>
            </PageHeader>
            <InventoryHubTabs hub="sales" current="value" />
        </template>

        <!-- STK-46: a month restated by an accepted hand-typed cost says so (owner rule (a), from the start). -->
        <section
            v-if="report.handCostChanges?.length"
            aria-labelledby="hand-cost-changes-title"
            class="rounded-2xl bg-info-wash px-4 py-2.5 text-[13px] text-foreground"
            data-testid="hand-cost-changes"
        >
            <h2 id="hand-cost-changes-title" class="font-semibold">
                Historical figures updated
            </h2>
            <ul class="mt-1.5 grid gap-1.5">
                <li
                    v-for="change in report.handCostChanges"
                    :key="change.id"
                    class="break-words"
                >
                    {{ change.message }}
                </li>
            </ul>
        </section>

        <p
            v-if="refused.length"
            role="alert"
            class="rounded-xl bg-destructive/10 p-3 text-sm font-medium text-destructive"
            data-testid="valuation-refused"
        >
            {{ refused.join(' ') }} Showing the default period instead.
        </p>

        <!-- Page 47 (owner pick B, 9 Dec 2026): one slim blue card holds the period, branch, dates, journal download,
             cost policy and the five figures; the separate filter card is gone. -->
        <section
            class="flex flex-col gap-2.5 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-3 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Stock value summary and period"
            data-testid="valuation-hero"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-1.5">
                    <div
                        class="relative inline-flex max-w-full flex-nowrap items-center gap-0.5 rounded-full bg-muted p-[3px]"
                        role="group"
                        aria-label="Period shortcuts"
                        data-testid="valuation-period-shortcuts"
                    >
                        <SlidingPill remember="inventory-stock-value-period" />
                        <button
                            v-for="period in periodShortcuts"
                            :key="period.label"
                            type="button"
                            class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3 text-[12.5px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50 lg:min-h-7"
                            :class="
                                period.label === pressedPeriod
                                    ? 'font-semibold text-foreground'
                                    : ''
                            "
                            :aria-pressed="period.label === pressedPeriod"
                            :disabled="busy"
                            @click="applyShortcut(period)"
                        >
                            {{ period.label }}
                        </button>
                    </div>
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center rounded-full px-3 text-[12.5px] font-medium whitespace-nowrap text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            datesOpen || pressedPeriod === ''
                                ? 'bg-card text-foreground shadow-card'
                                : ''
                        "
                        :aria-expanded="datesOpen"
                        aria-controls="valuation-dates"
                        @click="datesOpen = !datesOpen"
                    >
                        {{
                            pressedPeriod === '' ? periodWords : 'Choose dates…'
                        }}
                    </button>
                </div>
                <div class="flex min-w-0 flex-wrap items-center gap-2">
                    <label class="min-w-0">
                        <span class="sr-only">Branch</span>
                        <select
                            v-model="branch"
                            class="h-11 rounded-full border border-input bg-background px-4 text-sm lg:h-8"
                            data-testid="valuation-branch"
                            :disabled="busy"
                            @change="show"
                        >
                            <option
                                v-for="option in branchOptions"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </label>
                    <!-- STK-29: the monthly journal summary CSV, only for one calendar month. -->
                    <div data-testid="journal-download">
                        <template v-if="journalMonth">
                            <button
                                type="button"
                                class="inline-flex min-h-11 w-full items-center justify-center rounded-full bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50 sm:w-fit lg:min-h-8"
                                :disabled="downloading"
                                :aria-busy="downloading"
                                :aria-describedby="'journal-scope'"
                                data-testid="journal-button"
                                @click="downloadJournal"
                            >
                                {{
                                    downloading
                                        ? 'Preparing…'
                                        : 'Download journal summary (CSV)'
                                }}
                            </button>
                        </template>
                    </div>
                </div>
            </div>
            <form
                v-show="datesOpen"
                id="valuation-dates"
                class="flex min-w-0 flex-wrap items-end gap-2"
                aria-label="Report filters"
                novalidate
                @submit.prevent="show"
            >
                <label
                    class="grid min-w-0 flex-1 basis-40 gap-1 text-[12.5px] sm:max-w-56"
                    ><span class="text-muted-foreground">From</span>
                    <DateField
                        v-model="from"
                        required
                        :max="report.filters.today"
                        :aria-invalid="rangeError ? true : undefined"
                        :aria-describedby="
                            rangeError ? 'valuation-range-error' : undefined
                        "
                    />
                </label>
                <label
                    class="grid min-w-0 flex-1 basis-40 gap-1 text-[12.5px] sm:max-w-56"
                    ><span class="text-muted-foreground">To</span>
                    <DateField
                        v-model="to"
                        required
                        :max="report.filters.today"
                        :aria-invalid="rangeError ? true : undefined"
                        :aria-describedby="
                            rangeError ? 'valuation-range-error' : undefined
                        "
                    />
                </label>
                <Button
                    type="submit"
                    class="h-11 w-full rounded-full px-5 sm:w-auto lg:h-9"
                    :disabled="!ready || busy"
                >
                    {{ busy ? 'Showing…' : 'Show' }}
                </Button>
                <p
                    v-if="rangeError"
                    id="valuation-range-error"
                    role="alert"
                    class="basis-full text-sm text-destructive"
                    data-testid="valuation-range-error"
                >
                    {{ rangeError }}
                </p>
            </form>
            <div
                class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 text-[12.5px]"
            >
                <div class="min-w-0" data-testid="valuation-banner">
                    <button
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full text-foreground/80 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7"
                        :aria-expanded="policyOpen"
                        aria-controls="valuation-policy"
                        @click="policyOpen = !policyOpen"
                    >
                        <Info
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        Management report · weighted average cost
                        <ChevronDown
                            class="size-3.5 shrink-0 transition-transform"
                            :class="policyOpen ? 'rotate-180' : ''"
                            aria-hidden="true"
                        />
                    </button>
                    <p
                        v-show="policyOpen"
                        id="valuation-policy"
                        class="mt-1 pl-5.5 text-foreground/80"
                    >
                        {{ report.banner }}
                    </p>
                </div>
                <span
                    v-if="journalMonth"
                    id="journal-scope"
                    class="text-xs text-muted-foreground"
                    data-testid="journal-scope"
                    >Journal: {{ journalMonth.label }} · a management summary
                    only; no accounting system receives this file.</span
                >
                <p
                    v-else
                    class="text-xs text-muted-foreground"
                    data-testid="journal-other-period"
                >
                    The journal summary is for one calendar month. Choose the
                    1st to the last day of a month.
                </p>
                <p
                    v-if="journalError"
                    role="alert"
                    class="basis-full text-sm text-destructive"
                    data-testid="journal-error"
                >
                    {{ journalError }}
                </p>
                <p role="status" class="sr-only">{{ journalDone }}</p>
            </div>
            <ul
                class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-5"
                aria-label="Stock value summary"
                data-testid="valuation-summary"
            >
                <li
                    v-for="item in summaryItems"
                    :key="item.label"
                    class="min-w-0 rounded-xl bg-card/70 px-3 py-2"
                >
                    <p class="text-xs text-muted-foreground">
                        {{ item.label }}
                    </p>
                    <p
                        class="text-lg font-semibold whitespace-nowrap tabular-nums"
                    >
                        {{ item.value }}
                    </p>
                    <p
                        v-if="item.status"
                        class="text-xs font-medium"
                        :class="
                            item.tone === 'warning'
                                ? 'text-warning-strong'
                                : item.tone === 'success'
                                  ? 'text-success'
                                  : 'text-foreground'
                        "
                    >
                        {{ item.status }}
                    </p>
                    <p v-if="item.detail" class="text-xs text-muted-foreground">
                        {{ item.detail }}
                    </p>
                </li>
            </ul>
        </section>

        <div
            v-if="report.stock.length"
            class="grid gap-3 lg:grid-cols-2"
            data-testid="valuation-glance"
        >
            <section
                class="grid gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                aria-labelledby="valuation-groups-title"
                data-testid="valuation-groups"
            >
                <h2
                    id="valuation-groups-title"
                    class="text-[15px] font-semibold"
                >
                    Stock value by group
                </h2>
                <div class="flex flex-wrap items-center gap-4">
                    <svg
                        viewBox="0 0 42 42"
                        class="size-32 shrink-0 -rotate-90"
                        aria-hidden="true"
                    >
                        <circle
                            cx="21"
                            cy="21"
                            r="15.915"
                            fill="none"
                            class="stroke-muted"
                            stroke-width="6"
                        />
                        <circle
                            v-for="arc in groupArcs"
                            :key="arc.group"
                            cx="21"
                            cy="21"
                            r="15.915"
                            fill="none"
                            class="stroke-primary"
                            :stroke-opacity="arc.opacity"
                            stroke-width="6"
                            :stroke-dasharray="`${arc.part} ${100 - arc.part}`"
                            :stroke-dashoffset="-arc.offset"
                        />
                    </svg>
                    <ul class="grid min-w-0 flex-1 gap-1.5 text-[13px]">
                        <li
                            v-for="arc in groupArcs"
                            :key="arc.group"
                            class="flex items-center justify-between gap-3"
                        >
                            <span class="flex min-w-0 items-center gap-2">
                                <span
                                    class="size-2.5 shrink-0 rounded-full bg-primary"
                                    :style="{ opacity: arc.opacity }"
                                    aria-hidden="true"
                                />
                                <span class="truncate">{{ arc.group }}</span>
                            </span>
                            <span class="whitespace-nowrap tabular-nums"
                                >{{ money(arc.valueSen) }} ·
                                {{ Math.round(arc.part) }}%</span
                            >
                        </li>
                    </ul>
                </div>
            </section>
            <section
                class="grid content-start gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                aria-labelledby="valuation-health-title"
                data-testid="valuation-health"
            >
                <h2
                    id="valuation-health-title"
                    class="text-[15px] font-semibold"
                >
                    Margin health
                </h2>
                <ul class="grid gap-2.5 text-[13px]">
                    <li
                        v-for="row in healthRows"
                        :key="row.label"
                        class="grid gap-1"
                    >
                        <span class="flex justify-between gap-3">
                            <span>{{ row.label }}</span>
                            <span class="tabular-nums"
                                >{{ row.n }} of {{ row.count }}</span
                            >
                        </span>
                        <span class="h-2 overflow-hidden rounded-full bg-muted">
                            <span
                                class="block h-full rounded-full"
                                :class="row.bar"
                                :style="{ width: `${row.width}%` }"
                            />
                        </span>
                    </li>
                </ul>
                <p class="text-[12.5px] text-muted-foreground">
                    Margin is the Self-pay patient price against the average
                    cost.
                    <template v-if="s.noPriceSkus"
                        >{{ s.noPriceSkus }} with no patient price in the same
                        unit.</template
                    >
                    Set costs in Costs to fill in and prices in Prices.
                </p>
            </section>
        </div>

        <section
            class="space-y-4 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
        >
            <OperationalTabs
                v-model="tab"
                :tabs="tabs"
                label="Report sections"
                variant="pill"
                wrap
            />

            <div
                role="tabpanel"
                :aria-label="tabLabel"
                class="flex min-w-0 flex-col gap-3"
            >
                <!-- Stock value -->
                <template v-if="tab === 'value'">
                    <p
                        v-if="uncostedNames.length"
                        class="flex items-start gap-2 rounded-xl bg-warning-wash p-3 text-sm text-warning-strong"
                        data-testid="valuation-uncosted"
                    >
                        <TriangleAlert
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span
                            >{{ uncostedNames.length }}
                            {{
                                uncostedNames.length === 1
                                    ? 'medicine has'
                                    : 'medicines have'
                            }}
                            stock with no cost recorded. They are marked below
                            and left out of the value.</span
                        >
                    </p>
                    <p
                        v-if="
                            report.filters.branch === 'all' &&
                            s.inTransitSen > 0
                        "
                        class="text-sm text-muted-foreground"
                    >
                        Stock in transit between branches:
                        <span
                            class="font-medium whitespace-nowrap text-foreground tabular-nums"
                            >{{ money(s.inTransitSen) }}</span
                        >
                        (not in any branch's value).
                    </p>
                    <!-- Page 47 (owner pick B, 9 Dec 2026): one line a medicine, its value on the right. -->
                    <p
                        v-if="report.stock.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No stock on hand at the end of this period.
                    </p>
                    <ul
                        v-else
                        aria-label="Stock value per medicine"
                        class="text-sm"
                        data-testid="valuation-stock-rows"
                    >
                        <li
                            v-for="row in rowsOf(report.stock)"
                            :key="row.sku"
                            class="flex items-center justify-between gap-4 border-b border-border/60 px-1 py-2.5"
                        >
                            <div class="min-w-0">
                                <p
                                    class="flex min-w-0 flex-wrap items-center gap-x-2"
                                >
                                    <span class="font-medium">{{
                                        row.medicine
                                    }}</span>
                                    <span
                                        class="font-mono text-xs text-muted-foreground"
                                        >{{ unbroken(row.sku) }}</span
                                    >
                                    <StatusBadge
                                        v-if="row.includesEstimate"
                                        status="estimate"
                                        tone="neutral"
                                        label="Includes an estimate"
                                    />
                                </p>
                                <p
                                    class="text-[13px] text-muted-foreground tabular-nums"
                                >
                                    {{
                                        quantityWithUnit(row.quantity, row.unit)
                                    }}
                                    on hand<template
                                        v-if="row.averageMilliSen === null"
                                        >,
                                        <span class="text-warning-strong"
                                            >no cost recorded</span
                                        ></template
                                    ><template v-else>
                                        ·
                                        {{ perUnit(row.averageMilliSen) }}
                                        each<span
                                            v-if="row.uncostedQuantity !== '0'"
                                            class="text-warning-strong"
                                        >
                                            ·
                                            {{
                                                quantityWithUnit(
                                                    row.uncostedQuantity,
                                                    row.unit,
                                                )
                                            }}
                                            with no cost recorded</span
                                        ></template
                                    >
                                </p>
                                <p
                                    class="text-[13px] text-muted-foreground tabular-nums"
                                    data-testid="valuation-row-price"
                                >
                                    <template v-if="row.priceSen === null"
                                        >No patient price</template
                                    ><template v-else
                                        >Patient price {{ money(row.priceSen)
                                        }}<template
                                            v-if="row.marginPercent !== null"
                                        >
                                            · margin
                                            <span
                                                :class="
                                                    row.marginPercent < 10
                                                        ? 'font-medium text-destructive'
                                                        : 'text-foreground'
                                                "
                                                >{{ row.marginPercent }}%</span
                                            ></template
                                        ></template
                                    >
                                    · {{ row.group }}
                                </p>
                            </div>
                            <p
                                class="shrink-0 text-right font-medium whitespace-nowrap tabular-nums"
                            >
                                <span
                                    v-if="row.averageMilliSen === null"
                                    class="text-xs font-normal text-muted-foreground"
                                    >Not valued</span
                                >
                                <template v-else>{{
                                    money(row.valueSen)
                                }}</template>
                            </p>
                        </li>
                        <li
                            class="flex items-center justify-between gap-4 px-1 pt-2.5 pb-1"
                            data-total
                        >
                            <span class="font-semibold"
                                >Total
                                <span class="font-normal text-muted-foreground"
                                    >· {{ report.stock.length }}
                                    {{
                                        report.stock.length === 1
                                            ? 'medicine'
                                            : 'medicines'
                                    }}</span
                                ></span
                            >
                            <span
                                class="font-semibold whitespace-nowrap tabular-nums"
                                >{{ money(s.stockValueSen) }}</span
                            >
                        </li>
                    </ul>
                </template>

                <!-- Cost and margin -->
                <template v-else-if="tab === 'margin'">
                    <p class="text-sm text-muted-foreground">
                        Treatment-room use is a cost with no sale:
                        <span
                            class="font-medium whitespace-nowrap text-foreground tabular-nums"
                            >{{ money(usageCost) }}</span
                        >
                        in this period, not in the margins below.
                    </p>
                    <OperationalTable
                        label="Sales, cost and margin per medicine"
                        :columns="5"
                        min-width="0px"
                        :empty="report.medicines.length === 0"
                        empty-message="No medicine sold or dispensed in this period."
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Medicine</th>
                                <th
                                    scope="col"
                                    class="hidden text-right md:table-cell"
                                >
                                    Sales
                                </th>
                                <th
                                    scope="col"
                                    class="hidden text-right md:table-cell"
                                >
                                    Cost
                                </th>
                                <th scope="col" class="text-right">Margin</th>
                                <th
                                    scope="col"
                                    class="hidden text-right md:table-cell"
                                >
                                    Margin %
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="row in rowsOf(report.medicines)"
                                :key="row.code"
                            >
                                <td>
                                    <span class="block font-medium">{{
                                        row.medicine
                                    }}</span>
                                    <span
                                        v-if="row.code"
                                        class="block font-mono text-xs [overflow-wrap:anywhere] text-muted-foreground"
                                        >{{ unbroken(row.code) }}</span
                                    >
                                    <span
                                        v-if="row.reason"
                                        class="block text-xs text-muted-foreground"
                                        >{{ row.reason }}</span
                                    >
                                    <!-- Below md, sales, cost and margin % move here, so Margin stays on screen. -->
                                    <span
                                        class="mt-1 block text-xs text-muted-foreground tabular-nums md:hidden"
                                        >Sales {{ money(row.salesSen) }} · Cost
                                        {{ money(row.costSen) }} ·
                                        {{ percent(row.marginPercent) }}</span
                                    >
                                </td>
                                <td
                                    class="hidden text-right whitespace-nowrap tabular-nums md:table-cell"
                                >
                                    {{ money(row.salesSen) }}
                                </td>
                                <td
                                    class="hidden text-right whitespace-nowrap tabular-nums md:table-cell"
                                >
                                    {{ money(row.costSen) }}
                                </td>
                                <td
                                    class="text-right font-medium whitespace-nowrap tabular-nums"
                                >
                                    <span
                                        class="inline-flex flex-col items-end"
                                    >
                                        <span>{{ money(row.marginSen) }}</span>
                                        <span
                                            v-if="marginWord(row.marginSen)"
                                            class="text-xs font-medium text-warning-strong"
                                            >{{
                                                marginWord(row.marginSen)
                                            }}</span
                                        >
                                    </span>
                                </td>
                                <td
                                    class="hidden text-right whitespace-nowrap tabular-nums md:table-cell"
                                >
                                    {{ percent(row.marginPercent) }}
                                </td>
                            </tr>
                            <tr data-total>
                                <th scope="row" class="font-semibold">
                                    Total
                                    <span
                                        class="block text-xs font-normal text-muted-foreground tabular-nums md:hidden"
                                        >Sales {{ money(s.salesSen) }} · Cost
                                        {{ money(s.dispenseCostSen) }}
                                        ·
                                        {{ percent(s.marginPercent) }}</span
                                    >
                                </th>
                                <td
                                    class="hidden text-right font-semibold whitespace-nowrap tabular-nums md:table-cell"
                                >
                                    {{ money(s.salesSen) }}
                                </td>
                                <td
                                    class="hidden text-right font-semibold whitespace-nowrap tabular-nums md:table-cell"
                                >
                                    {{ money(s.dispenseCostSen) }}
                                </td>
                                <td
                                    class="text-right font-semibold whitespace-nowrap tabular-nums"
                                >
                                    <span
                                        class="inline-flex flex-col items-end"
                                    >
                                        <span>{{ money(s.marginSen) }}</span>
                                        <span
                                            v-if="marginStatus"
                                            class="text-xs font-medium text-warning-strong"
                                            >{{ marginStatus }}</span
                                        >
                                    </span>
                                </td>
                                <td
                                    class="hidden text-right font-semibold whitespace-nowrap tabular-nums md:table-cell"
                                >
                                    {{ percent(s.marginPercent) }}
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </template>

                <!-- Losses -->
                <template v-else-if="tab === 'losses'">
                    <p
                        v-if="report.losses.creditsWithoutAmount > 0"
                        class="flex items-start gap-2 rounded-xl bg-warning-wash p-3 text-sm text-warning-strong"
                    >
                        <TriangleAlert
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span
                            >{{ report.losses.creditsWithoutAmount }}
                            {{
                                report.losses.creditsWithoutAmount === 1
                                    ? 'credit note was'
                                    : 'credit notes were'
                            }}
                            recorded with no amount, so not counted.</span
                        >
                    </p>
                    <OperationalTable
                        label="Losses in this period"
                        :columns="3"
                        min-width="0px"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Loss</th>
                                <th scope="col" class="text-right">Records</th>
                                <th scope="col" class="text-right">Amount</th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="row in report.losses.rows"
                                :key="row.key"
                            >
                                <td>
                                    <span class="block font-medium">{{
                                        row.label
                                    }}</span>
                                    <span
                                        v-if="lossHelp[row.key]"
                                        class="block text-xs text-muted-foreground"
                                        >{{ lossHelp[row.key] }}</span
                                    >
                                    <span
                                        v-if="row.uncosted"
                                        class="block text-xs text-warning-strong"
                                        >Part of this stock had no cost
                                        recorded.</span
                                    >
                                </td>
                                <td
                                    class="text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ row.count }}
                                </td>
                                <td
                                    class="text-right font-medium whitespace-nowrap tabular-nums"
                                >
                                    <span
                                        class="inline-flex flex-col items-end"
                                    >
                                        <span>{{
                                            money(Math.abs(row.sen))
                                        }}</span>
                                        <!-- Every non-zero row says which way it goes, so the column adds up in words too. -->
                                        <span
                                            v-if="row.sen !== 0"
                                            class="text-xs font-medium"
                                            :class="
                                                row.sen > 0
                                                    ? 'text-warning-strong'
                                                    : ''
                                            "
                                            >{{
                                                row.sen > 0 ? 'Loss' : 'Gain'
                                            }}</span
                                        >
                                    </span>
                                </td>
                            </tr>
                            <tr data-total>
                                <th scope="row" class="font-semibold">Total</th>
                                <td aria-hidden="true" />
                                <td
                                    class="text-right font-semibold whitespace-nowrap tabular-nums"
                                >
                                    <span
                                        class="inline-flex flex-col items-end"
                                    >
                                        <span>{{
                                            money(Math.abs(lossesTotal))
                                        }}</span>
                                        <span
                                            v-if="lossesTotal !== 0"
                                            class="text-xs font-medium"
                                            :class="
                                                lossesTotal > 0
                                                    ? 'text-warning-strong'
                                                    : ''
                                            "
                                            >{{
                                                lossesTotal > 0
                                                    ? 'Net loss'
                                                    : 'Net gain'
                                            }}</span
                                        >
                                    </span>
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </template>

                <!-- How this is counted -->
                <template v-else>
                    <ul
                        class="list-disc space-y-2 pl-5 text-sm"
                        data-testid="valuation-rules"
                    >
                        <li>
                            <strong>Weighted average cost</strong>
                            per medicine per branch. A purchase receipt moves
                            the average: value before plus the receipt's cost,
                            divided by the quantity before plus what was
                            received. The receipt's cost is the lot total paid,
                            else the unit cost times the quantity.
                        </li>
                        <li>
                            <strong>Opening stock</strong> enters at the unit
                            cost entered for it.
                        </li>
                        <li>
                            <strong>Stock leaving</strong>
                            (dispensing, treatment-room use and waste,
                            write-offs, supplier returns, count losses) leaves
                            at the average at that moment.
                        </li>
                        <li>
                            <strong>Transfers</strong> leave one branch at its
                            average and arrive at the same cost.
                        </li>
                        <li>
                            <strong>Purchase order estimates</strong>
                            are used when nothing was paid yet, and marked
                            "Includes an estimate" until that stock is gone.
                        </li>
                        <li>
                            <strong>Stock with no cost</strong>
                            enters at the current average. With no average yet
                            it is counted apart and named, never valued at zero.
                        </li>
                        <li>
                            <strong
                                >Patient returns, count gains and adjustments
                                in</strong
                            >
                            enter at the current average. Returned medicine is
                            not taken off the cost of goods sold.
                        </li>
                        <li>
                            <strong>Held stock</strong> is valued.
                            <strong>Rejected lots</strong> never enter stock.
                        </li>
                        <li>
                            <strong>Supplier credit notes</strong>
                            do not move the average; the difference between the
                            credit and the cost of the returned stock is shown
                            under Losses.
                        </li>
                        <li>
                            <strong>Medicine sales</strong> are the medicine
                            lines of invoices finalised in the period and not
                            voided, before invoice discounts or surcharges.
                        </li>
                        <li>No delivery or other costs are added to stock.</li>
                    </ul>
                </template>

                <p
                    v-if="tab === 'value' && report.stock.length > 0"
                    class="text-xs text-muted-foreground"
                    data-testid="valuation-decimals"
                >
                    Unit costs show up to 4 decimals; values are rounded to sen.
                </p>
                <p
                    v-if="tab === 'value' && lastPage(report.stock) > 1"
                    class="text-sm text-muted-foreground"
                >
                    {{ showing(report.stock) }} medicines
                </p>
                <p
                    v-if="tab === 'margin' && lastPage(report.medicines) > 1"
                    class="text-sm text-muted-foreground"
                >
                    {{ showing(report.medicines) }} medicines
                </p>
                <CompactPagination
                    v-if="tab === 'value' && lastPage(report.stock) > 1"
                    :current-page="page"
                    :last-page="lastPage(report.stock)"
                    :total="report.stock.length"
                    @change="(p) => (page = p)"
                />
                <CompactPagination
                    v-if="tab === 'margin' && lastPage(report.medicines) > 1"
                    :current-page="page"
                    :last-page="lastPage(report.medicines)"
                    :total="report.medicines.length"
                    @change="(p) => (page = p)"
                />
            </div>
        </section>
    </main>
</template>
