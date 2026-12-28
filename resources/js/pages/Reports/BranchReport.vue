<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import CountNotes from '@/components/insights/CountNotes.vue';
import PeriodBar from '@/components/insights/PeriodBar.vue';
import DailySummaryFigures from '@/components/reports/DailySummaryFigures.vue';
import MultiSelectFilterChip from '@/components/reports/MultiSelectFilterChip.vue';
import ReportNav from '@/components/reports/ReportNav.vue';
import ScrollFade from '@/components/reports/ScrollFade.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { OperationalTable } from '@/components/ui/table';
import { rememberReportPeriod, reportPeriod } from '@/lib/insights-filters';
import type { Period } from '@/lib/insights-filters';
import { formatDateTime } from '@/lib/presentation';
import {
    isIdentifierHeading,
    numericColumns,
    reportCell,
} from '@/lib/report-cells';
import type { ReportResult } from '@/types/reports';

type Filters = {
    expected_branch_id: number;
    from: string;
    to: string;
    page: number;
    methods: string[];
    visit_types: string[];
};
type Payload = {
    title: string;
    basis: string;
    basisLines?: { label: string | null; text: string }[];
    endpoint: string;
    branch: { id: number; name: string; timezone: string };
    canExport: boolean;
    filters: Filters;
    options: Partial<
        Record<'methods' | 'visit_types', { value: string; label: string }[]>
    > | null;
    result: ReportResult | null;
};
const props = defineProps<Payload>();
defineOptions({ layout: { wide: true } });
const page = usePage();
const clone = <T,>(value: T): T => JSON.parse(JSON.stringify(value));
const userId = page.props.auth.user?.id ?? 0;
// Every Branch report opens on the same period: This month, or the one last chosen on another report (idea 6).
const start = (): Filters => ({
    ...clone(props.filters),
    ...reportPeriod(userId),
});
const draft = ref(start());
const applied = ref(start());
const data = ref<ReportResult | null>(null);
// DD-23: right-align columns that hold only numbers, so money and counts line up, and show
// dates in the usual KPJaya form. Computed once per result, not per render.
const numeric = computed(() =>
    data.value ? numericColumns(data.value.rows, data.value.columns) : [],
);
// Dates and reference numbers (KP-…, KPV-…, KPI-…, SKU) stay on one line.
const unbroken = computed(
    () => data.value?.columns.map(isIdentifierHeading) ?? [],
);
const cells = computed(
    () => data.value?.rows.map((row) => row.map(reportCell)) ?? [],
);
// Clean Look Stage 3: the table's Total row shows the report's own totals, computed on the server across every page
// (the same figures as the cards above). A column with no matching total stays empty; nothing is summed here.
const TOTAL_ALIASES: Record<string, string> = {
    'Original receipt (MYR)': 'Original receipts (MYR)',
    'Reversed (MYR)': 'Reversed receipts (MYR)',
};
const totalCells = computed<string[] | null>(() => {
    const result = data.value;

    if (!result) {
        return null;
    }

    const found = result.columns.map((column, j) => {
        if (j === 0) {
            return '';
        }

        const key = column in result.totals ? column : TOTAL_ALIASES[column];
        const value = key === undefined ? undefined : result.totals[key];

        return value ?? '';
    });

    return found.some((value) => value !== '') ? found : null;
});
// The first column (date or row) stays in view while a wide report scrolls sideways.
// Opaque backgrounds mix the header and hover tints over the card so scrolled cells never show through.
// DD-97: a clear edge (a solid line and a soft shadow strip) so columns that
// scroll under the first column read as passing beneath it, not as cut off.
// Drawn with ::after because browsers do not paint box-shadow on cells of a
// border-collapse table.
const stickyBase =
    "sticky left-0 z-10 after:pointer-events-none after:absolute after:inset-y-0 after:right-0 after:w-2 after:translate-x-full after:border-l after:border-border after:bg-gradient-to-r after:from-[color-mix(in_oklab,var(--foreground)_14%,transparent)] after:to-transparent after:content-['']";
const stickyHead = `${stickyBase} bg-[color-mix(in_oklab,var(--muted)_60%,var(--card))]`;
const stickyCell = `${stickyBase} bg-card transition-colors [tr:hover_&]:bg-[color-mix(in_oklab,var(--muted)_40%,var(--card))]`;
// Panel summary only (demo layout): a mode toggle picks which age columns the table and the bar card show. Every figure
// is read from the server's own columns and totals; nothing is computed here except bar widths and a row of "N/A" fallbacks.
const panelSummary = computed(
    () => props.endpoint === '/reports/panel-summary' && !!data.value,
);
const ageMode = ref<'out' | 'unc' | 'wait'>('out');
const AGE_MODES: {
    key: 'out' | 'unc' | 'wait';
    label: string;
    title: string;
    prefix: string;
}[] = [
    {
        key: 'out',
        label: 'Claim outstanding',
        title: 'Claim outstanding',
        prefix: 'Claim outstanding',
    },
    {
        key: 'unc',
        label: 'Unclaimed',
        title: 'Unclaimed share',
        prefix: 'Unclaimed',
    },
    {
        key: 'wait',
        label: 'Awaiting decision',
        title: 'Awaiting decision',
        prefix: 'Awaiting decision',
    },
];
const AGE_SUFFIX = [
    ['0-30 days (MYR)', '0 to 30 days', '0-30'],
    ['31-60 days (MYR)', '31 to 60 days', '31-60'],
    ['61-90 days (MYR)', '61 to 90 days', '61-90'],
    ['over 90 days (MYR)', 'Over 90 days', 'Over 90'],
] as const;
// Page review (owner, 8 Dec 2026): blue, not the logo pink; darker still means older.
const AGE_SHADES = ['#b5d4f4', '#5aa1f0', '#007aff', '#0b4fa0'];
const activeMode = computed(
    () => AGE_MODES.find((mode) => mode.key === ageMode.value) ?? AGE_MODES[0],
);
const colIndex = (name: string) => data.value?.columns.indexOf(name) ?? -1;
const cell = (row: string[], name: string) => {
    const at = colIndex(name);

    return at < 0 ? '' : (row[at] ?? '');
};
const total = (name: string) => data.value?.totals[name] ?? '';
const money = (value: string) => (value === '' ? '—' : value);
const ageColumns = computed(() =>
    AGE_SUFFIX.map(([suffix, long, short]) => ({
        name: `${activeMode.value.prefix} ${suffix}`,
        long,
        short,
    })),
);
const ageBars = computed(() => {
    const values = ageColumns.value.map(
        (column) =>
            Number.parseFloat(total(column.name).replace(/,/g, '')) || 0,
    );
    const max = Math.max(...values, 0) || 1;

    return ageColumns.value.map((column, i) => ({
        label: column.long,
        value: total(column.name) || '0.00',
        width: Math.round((values[i] / max) * 100),
        shade: AGE_SHADES[i],
    }));
});
const panelTiles = computed(() => [
    {
        value: total('Accepted outstanding (MYR)'),
        label: 'accepted, not yet paid',
        hot: true,
    },
    {
        value: total('Approved responsibility (MYR)'),
        label: 'approved Panel share',
        hot: false,
    },
    {
        value: total('Unclaimed responsibility (MYR)'),
        label: 'not claimed yet',
        hot: false,
    },
    {
        value: total('Claim outstanding over 90 days (MYR)'),
        label: 'outstanding over 90 days',
        hot: false,
    },
]);
// Table rule (30 Nov): no sideways scroll at 1366 px. Receipt detail has too many columns for one
// row each, so related server columns share a cell: "id" = two lines (name over detail), "one" =
// a single right-aligned figure. Every figure is the server's own; nothing is added, summed or hidden.
type Group = {
    head: string;
    kind: 'id' | 'one';
    cols: [string, string?][];
    numeric?: boolean;
};
const GROUPS: Record<string, Group[]> = {
    '/reports/transactions': [
        {
            head: 'Receipt',
            kind: 'id',
            cols: [['Local receipt date/time'], ['Row', 'Row']],
        },
        {
            head: 'Patient',
            kind: 'id',
            cols: [['Patient name (current)'], ['KPJaya patient number']],
        },
        {
            head: 'Visit / Invoice',
            kind: 'id',
            cols: [['Visit number(s)'], ['Invoice number(s)']],
        },
        {
            head: 'Method',
            kind: 'id',
            cols: [
                ['Payment method (receipt snapshot)'],
                ['Classification (current)'],
            ],
        },
        {
            head: 'Original (MYR)',
            kind: 'one',
            numeric: true,
            cols: [['Original receipt (MYR)']],
        },
        {
            head: 'Reversed (MYR)',
            kind: 'one',
            numeric: true,
            cols: [['Reversed (MYR)']],
        },
        {
            head: 'Net received (MYR)',
            kind: 'one',
            numeric: true,
            cols: [['Net received (MYR)']],
        },
        { head: 'Status', kind: 'one', cols: [['Status']] },
        {
            head: 'Refunded after completion (MYR)',
            kind: 'one',
            numeric: true,
            cols: [['Refunded after completion (MYR)']],
        },
    ],
    '/reports/stock-movement': [
        { head: 'Item', kind: 'id', cols: [['Item'], ['SKU']] },
        { head: 'Stock unit', kind: 'one', cols: [['Stock unit']] },
        {
            head: 'Opening quantity',
            kind: 'one',
            numeric: true,
            cols: [['Opening quantity']],
        },
        {
            head: 'Received quantity',
            kind: 'one',
            numeric: true,
            cols: [['Received quantity']],
        },
        {
            head: 'Dispensed quantity',
            kind: 'one',
            numeric: true,
            cols: [['Dispensed quantity']],
        },
        {
            head: 'Adjusted quantity (net)',
            kind: 'one',
            numeric: true,
            cols: [['Adjusted quantity (net)']],
        },
        {
            head: 'Transferred quantity (net)',
            kind: 'one',
            numeric: true,
            cols: [['Transferred quantity (net)']],
        },
        {
            head: 'Closing quantity',
            kind: 'one',
            numeric: true,
            cols: [['Closing quantity']],
        },
        { head: 'Reconciles', kind: 'one', cols: [['Reconciles']] },
    ],
};
const groups = computed<Group[] | null>(() =>
    data.value ? (GROUPS[props.endpoint] ?? null) : null,
);
const columnAt = (name: string) => data.value?.columns.indexOf(name) ?? -1;
const groupValue = (
    row: string[],
    i: number,
    name: string,
    fallback = '',
): string => {
    const at = columnAt(name);

    if (at < 0) {
        return fallback;
    }

    const shown = cells.value[i]?.[at];

    return shown?.datetime ? shown.text : (row[at] ?? '');
};
const groupTotal = (name: string): string => {
    const at = columnAt(name);

    return at < 0 ? '' : (totalCells.value?.[at] ?? '');
};
const daily = computed(() => props.endpoint === '/reports/daily-summary');
// Every explanation in one closed row (idea 12).
const notes = computed(() => [
    ...(props.basisLines?.length
        ? props.basisLines.map((line) => ({
              label: line.label ?? undefined,
              text: line.text,
          }))
        : [{ text: props.basis }]),
    ...(props.endpoint === '/reports/transactions'
        ? [
              {
                  label: 'Privacy',
                  text: 'No identity-document number is shown. Each page and each download is recorded before rows show.',
              },
          ]
        : []),
    ...(props.endpoint === '/reports/stock-movement'
        ? [
              {
                  label: 'Who sees this',
                  text: 'Director, Finance Officer and Administrator. Quantities only: no cost, value, supplier or patient is shown. Every run and download is recorded.',
              },
          ]
        : []),
    {
        label: 'Limits',
        text: 'One branch and up to 31 days at a time. A download over 5,000 rows is refused, never cut.',
    },
    ...(daily.value && data.value
        ? [
              {
                  label: 'Prepared',
                  text: `${formatDateTime(data.value.generatedAt, props.branch.timezone)} (${props.branch.timezone}). A later download can differ.`,
              },
          ]
        : []),
]);
const pending = ref<Record<string, boolean>>({});
const error = ref('');
const busy = ref(false);
const saving = ref(false);
const alive = ref(true);
let request: AbortController | null = null;
let generation = 0;
let turn = 0;
const dirty = computed(
    () =>
        JSON.stringify({ ...draft.value, page: 1 }) !==
            JSON.stringify({ ...applied.value, page: 1 }) ||
        Object.values(pending.value).some(Boolean),
);
const headers = () => ({
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-CSRF-TOKEN':
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? '',
});
function clear() {
    generation++;
    request?.abort();
    data.value = null;
    error.value = '';
    busy.value = false;
    saving.value = false;
    pending.value = {};
    draft.value = start();
    applied.value = start();
}
// The figures show at once: on opening, on every change, and again when the branch changes.
watch(
    [
        () => props.branch.id,
        () => page.props.branchContext?.active?.id,
        () => props.endpoint,
    ],
    () => {
        clear();
        void perform();
    },
    { immediate: true },
);
onBeforeUnmount(() => {
    alive.value = false;
    clear();
});
async function perform(download = false, targetPage = 1) {
    if (
        download &&
        (saving.value ||
            busy.value ||
            dirty.value ||
            !data.value ||
            !props.canExport)
    ) {
        return;
    }

    const branchId = props.branch.id;
    const ownGeneration = generation;
    let ownTurn = turn;
    const controller = new AbortController();

    if (download) {
        saving.value = true;
    } else {
        // A newer choice replaces the one still loading.
        ownTurn = ++turn;
        request?.abort();
        request = controller;
        busy.value = true;
    }

    const stale = () =>
        !alive.value ||
        branchId !== props.branch.id ||
        ownGeneration !== generation ||
        (!download && ownTurn !== turn);

    error.value = '';
    const filters = {
        ...clone(download || targetPage !== 1 ? applied.value : draft.value),
        page: targetPage,
    };

    try {
        const response = await fetch(
            `${props.endpoint}/${download ? 'download' : 'run'}`,
            {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: headers(),
                body: JSON.stringify(filters),
                signal: controller.signal,
            },
        );

        if (stale()) {
            return;
        }

        if (!response.ok) {
            const payload = await response.json().catch(() => null);

            throw new Error(
                payload?.errors
                    ? Object.values(payload.errors).flat().join(' ')
                    : response.status === 429
                      ? 'Too many requests. Try again shortly.'
                      : response.status === 403
                        ? 'Report access is no longer available. Reload the page.'
                        : 'Unable to prepare the report. Try again.',
            );
        }

        if (download) {
            const blob = await response.blob();

            if (stale()) {
                return;
            }

            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `${props.endpoint.split('/').pop()}_${filters.from}_${filters.to}.csv`;
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        } else {
            const payload: Payload = await response.json();

            if (stale()) {
                return;
            }

            data.value = payload.result;
            applied.value = clone(payload.filters);
            draft.value = clone(payload.filters);
        }
    } catch (reason) {
        if (
            reason instanceof Error &&
            reason.name !== 'AbortError' &&
            !stale()
        ) {
            error.value = reason.message;

            if (!download) {
                data.value = null;
            }
        }
    } finally {
        if (!stale()) {
            (download ? saving : busy).value = false;
        }
    }
}
function applySelection(key: 'methods' | 'visit_types', value: string[]) {
    draft.value[key] = value;
    void perform();
}
function applyPeriod(period: Period) {
    rememberReportPeriod(userId, period);
    draft.value.from = period.from;
    draft.value.to = period.to;
    void perform();
}
</script>
<template>
    <Head :title="title" />
    <div
        class="kp-page-report flex min-w-0 flex-1 flex-col gap-4 px-4 py-6 md:px-6 lg:px-8"
    >
        <!-- Reports hub (owner, 8 Dec 2026, layout A): one header, the reports as page tabs, then one column. -->
        <PageHeader title="Reports"
            ><template v-if="canExport" #actions
                ><Button
                    variant="outline"
                    class="rounded-full"
                    :disabled="saving || busy || !data || dirty"
                    @click="perform(true)"
                    ><Download class="size-4" aria-hidden="true" />Download
                    CSV</Button
                ></template
            ></PageHeader
        >
        <ReportNav />
        <PeriodBar
            :from="draft.from"
            :to="draft.to"
            :max-days="30"
            @change="applyPeriod"
        >
            <MultiSelectFilterChip
                v-if="options?.methods"
                label="Payment method"
                :options="options.methods"
                :model-value="draft.methods"
                @update:model-value="applySelection('methods', $event)"
                @pending="pending.methods = $event"
            />
            <MultiSelectFilterChip
                v-if="options?.visit_types"
                label="Visit type"
                :options="options.visit_types"
                :model-value="draft.visit_types"
                @update:model-value="applySelection('visit_types', $event)"
                @pending="pending.visit_types = $event"
            />
        </PeriodBar>
        <div class="flex min-w-0 flex-col gap-4">
            <p
                v-if="error"
                role="alert"
                class="flex flex-wrap items-center gap-3 rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ error }}
                <Button
                    v-if="!data"
                    variant="outline"
                    size="sm"
                    class="rounded-full"
                    @click="perform()"
                    >Try again</Button
                >
            </p>
            <div
                v-if="daily && data"
                class="flex min-w-0 flex-col gap-4 transition-opacity"
                :class="busy ? 'opacity-60' : ''"
                :aria-busy="busy"
            >
                <DailySummaryFigures
                    :result="data"
                    :busy="busy || dirty"
                    @page="perform(false, $event)"
                />
            </div>
            <template v-else-if="data">
                <div
                    v-if="panelSummary"
                    class="flex flex-wrap gap-2.5"
                    data-testid="panel-summary-strip"
                >
                    <div
                        v-for="tile in panelTiles"
                        :key="tile.label"
                        class="flex min-w-0 flex-[1_1_140px] flex-wrap items-baseline gap-x-2 rounded-2xl px-4 py-2.5"
                        :class="
                            tile.hot
                                ? 'bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] shadow-card dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))] dark:ring-1 dark:ring-white/5'
                                : 'bg-card shadow-card dark:ring-1 dark:ring-white/5'
                        "
                    >
                        <span
                            class="flex-none text-[18px] font-semibold tracking-[-0.02em] whitespace-nowrap tabular-nums"
                            >RM {{ money(tile.value) }}</span
                        >
                        <span class="text-[12.5px] text-muted-foreground">{{
                            tile.label
                        }}</span>
                    </div>
                </div>
                <dl v-if="!panelSummary" class="flex flex-wrap gap-2.5">
                    <div
                        v-for="(value, label) in data.totals"
                        :key="label"
                        class="relative flex min-w-0 flex-[1_1_150px] flex-col gap-0.5 rounded-2xl bg-card px-4 py-2.5 shadow-card dark:ring-1 dark:ring-white/5"
                    >
                        <dd
                            class="order-1 text-[18px] font-semibold tracking-[-0.02em] whitespace-nowrap tabular-nums"
                        >
                            {{ value }}
                        </dd>
                        <dt class="order-2 text-[12.5px] text-muted-foreground">
                            {{ label }}
                        </dt>
                    </div>
                </dl>
                <section
                    class="space-y-3 rounded-2xl bg-card px-4 pt-4 pb-2.5 shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-3">
                            <h2
                                class="text-[18px] font-semibold tracking-[-0.015em]"
                            >
                                {{ title }}
                            </h2>
                        </div>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{ data.count }}
                            {{ data.count === 1 ? 'row' : 'rows' }} · Generated
                            <time :datetime="data.generatedAt">{{
                                formatDateTime(
                                    data.generatedAt,
                                    branch.timezone,
                                )
                            }}</time>
                            ({{ branch.timezone }}). A later download can
                            differ.
                        </p>
                    </div>
                    <!-- Wider when a report has more than 12 columns (Daily summary has 15 since BIL-6b). -->
                    <template v-if="panelSummary">
                        <div
                            role="radiogroup"
                            aria-label="Age groups show"
                            class="inline-flex gap-0.5 self-start rounded-full bg-muted p-[3px]"
                        >
                            <SlidingPill />
                            <button
                                v-for="mode in AGE_MODES"
                                :key="mode.key"
                                type="button"
                                role="radio"
                                :aria-checked="ageMode === mode.key"
                                class="min-h-[34px] rounded-full px-3.5 text-[12.5px]"
                                :class="
                                    ageMode === mode.key
                                        ? 'bg-card font-semibold shadow-card'
                                        : 'text-muted-foreground'
                                "
                                @click="ageMode = mode.key"
                            >
                                {{ mode.label }}
                            </button>
                        </div>
                        <OperationalTable
                            label="Panel summary table; scroll horizontally"
                            :columns="11"
                            min-width="760px"
                            :empty="!data!.rows.length"
                            empty-message="No matching rows."
                            data-testid="panel-summary-table"
                        >
                            <template #head>
                                <tr>
                                    <th colspan="7"></th>
                                    <th
                                        colspan="4"
                                        scope="colgroup"
                                        class="border-b px-2 pb-1 text-center text-xs font-semibold whitespace-nowrap text-muted-foreground"
                                    >
                                        {{ activeMode.title }} by age (RM)
                                    </th>
                                </tr>
                                <tr
                                    class="text-xs font-semibold tracking-[0.03em] text-muted-foreground"
                                >
                                    <th
                                        scope="col"
                                        class="border-b px-2 pb-2 text-left whitespace-nowrap"
                                    >
                                        Panel
                                    </th>
                                    <th
                                        scope="col"
                                        class="border-b px-2 pb-2 text-right whitespace-nowrap"
                                    >
                                        Invoices
                                    </th>
                                    <th
                                        scope="col"
                                        class="border-b px-2 pb-2 text-right whitespace-nowrap"
                                    >
                                        Approved (RM)
                                    </th>
                                    <th
                                        scope="col"
                                        class="border-b px-2 pb-2 text-right whitespace-nowrap"
                                    >
                                        Claimed (RM)
                                    </th>
                                    <th
                                        scope="col"
                                        class="border-b px-2 pb-2 text-right whitespace-nowrap"
                                    >
                                        Unclaimed (RM)
                                    </th>
                                    <th
                                        scope="col"
                                        class="border-b px-2 pb-2 text-right whitespace-nowrap"
                                    >
                                        Accepted (RM)
                                    </th>
                                    <th
                                        scope="col"
                                        class="border-b px-2 pb-2 text-right whitespace-nowrap"
                                    >
                                        Outstanding (RM)
                                    </th>
                                    <th
                                        v-for="column in ageColumns"
                                        :key="column.name"
                                        scope="col"
                                        class="border-b px-2 pb-2 text-right whitespace-nowrap"
                                    >
                                        {{ column.short }}
                                    </th>
                                </tr>
                            </template>
                            <template #body>
                                <tr
                                    v-for="(row, i) in data!.rows"
                                    :key="i"
                                    class="border-b"
                                >
                                    <th
                                        scope="row"
                                        class="h-[42px] px-2 text-left font-medium whitespace-nowrap"
                                    >
                                        {{ row[0] }}
                                    </th>
                                    <td
                                        class="px-2 text-right whitespace-nowrap"
                                    >
                                        {{ cell(row, 'Approved invoices') }}
                                    </td>
                                    <td
                                        class="px-2 text-right whitespace-nowrap"
                                    >
                                        {{
                                            cell(
                                                row,
                                                'Approved responsibility (MYR)',
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-2 text-right whitespace-nowrap"
                                    >
                                        {{ cell(row, 'Claimed current (MYR)') }}
                                    </td>
                                    <td
                                        class="px-2 text-right whitespace-nowrap"
                                    >
                                        {{
                                            cell(
                                                row,
                                                'Unclaimed responsibility (MYR)',
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-2 text-right whitespace-nowrap"
                                    >
                                        {{ cell(row, 'Accepted (MYR)') }}
                                    </td>
                                    <td
                                        class="px-2 text-right font-semibold whitespace-nowrap"
                                    >
                                        {{
                                            cell(
                                                row,
                                                'Accepted outstanding (MYR)',
                                            )
                                        }}
                                    </td>
                                    <td
                                        v-for="(column, j) in ageColumns"
                                        :key="column.name"
                                        class="px-2 text-right whitespace-nowrap"
                                        :class="
                                            j === 3
                                                ? 'font-semibold text-destructive'
                                                : j === 2
                                                  ? 'text-[#8a5a00] dark:text-amber-200'
                                                  : ''
                                        "
                                    >
                                        {{
                                            cell(row, column.name) === '0.00'
                                                ? '—'
                                                : cell(row, column.name)
                                        }}
                                    </td>
                                </tr>

                                <tr
                                    class="border-t-2 border-foreground font-semibold"
                                    data-testid="report-total-row"
                                >
                                    <th scope="row" class="h-11 px-2 text-left">
                                        Total
                                    </th>
                                    <td class="px-2 text-right">
                                        {{ total('Approved invoices') }}
                                    </td>
                                    <td
                                        class="px-2 text-right whitespace-nowrap"
                                    >
                                        {{
                                            total(
                                                'Approved responsibility (MYR)',
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-2 text-right whitespace-nowrap"
                                    >
                                        {{ total('Claimed current (MYR)') }}
                                    </td>
                                    <td
                                        class="px-2 text-right whitespace-nowrap"
                                    >
                                        {{
                                            total(
                                                'Unclaimed responsibility (MYR)',
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="px-2 text-right whitespace-nowrap"
                                    >
                                        {{ total('Accepted (MYR)') }}
                                    </td>
                                    <td
                                        class="px-2 text-right whitespace-nowrap"
                                    >
                                        {{
                                            total('Accepted outstanding (MYR)')
                                        }}
                                    </td>
                                    <td
                                        v-for="column in ageColumns"
                                        :key="column.name"
                                        class="px-2 text-right whitespace-nowrap"
                                    >
                                        {{ money(total(column.name)) }}
                                    </td>
                                </tr>
                            </template>
                        </OperationalTable>
                    </template>
                    <OperationalTable
                        v-if="groups"
                        :label="`${title} table`"
                        :columns="groups.length"
                        min-width="720px"
                        class="hidden lg:block"
                        :empty="!data.rows.length"
                        empty-message="No matching rows."
                        data-testid="grouped-report-table"
                    >
                        <template #head>
                            <tr>
                                <th
                                    v-for="group in groups"
                                    :key="group.head"
                                    scope="col"
                                    :class="group.numeric ? 'text-right' : ''"
                                >
                                    {{ group.head }}
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr v-for="(row, i) in data.rows" :key="i">
                                <td
                                    v-for="group in groups"
                                    :key="group.head"
                                    class="align-top tabular-nums"
                                    :class="group.numeric ? 'text-right' : ''"
                                >
                                    <template v-if="group.kind === 'id'">
                                        <span class="block font-medium">{{
                                            groupValue(row, i, group.cols[0][0])
                                        }}</span>
                                        <span
                                            class="block text-xs text-muted-foreground"
                                            >{{
                                                group.cols[1]?.[1]
                                                    ? `${group.cols[1][1]} `
                                                    : ''
                                            }}{{
                                                groupValue(
                                                    row,
                                                    i,
                                                    group.cols[1]![0],
                                                )
                                            }}</span
                                        >
                                    </template>
                                    <template v-else>{{
                                        groupValue(row, i, group.cols[0][0])
                                    }}</template>
                                </td>
                            </tr>
                            <tr
                                v-if="totalCells && data.rows.length"
                                class="border-t-2 bg-card-quiet font-semibold"
                                data-testid="report-total-row"
                            >
                                <td
                                    v-for="(group, g) in groups"
                                    :key="group.head"
                                    class="align-top tabular-nums"
                                    :class="group.numeric ? 'text-right' : ''"
                                >
                                    <template v-if="g === 0">Total</template>
                                    <template
                                        v-else-if="group.kind === 'one'"
                                        >{{
                                            groupTotal(group.cols[0][0])
                                        }}</template
                                    >
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                    <ul
                        v-if="!panelSummary"
                        class="grid gap-3 md:grid-cols-2 lg:hidden"
                        data-testid="report-cards"
                    >
                        <li
                            v-for="(row, i) in data.rows"
                            :key="i"
                            class="min-w-0 rounded-[14px] border bg-card p-4 text-sm shadow-card"
                        >
                            <p class="font-semibold wrap-anywhere">
                                {{ cells[i]?.[0]?.text ?? row[0] }}
                            </p>
                            <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2">
                                <template v-for="(cell, j) in row" :key="j">
                                    <div v-if="j > 0" class="min-w-0">
                                        <dt
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ data.columns[j] }}
                                        </dt>
                                        <dd class="wrap-anywhere tabular-nums">
                                            {{
                                                cells[i]?.[j]?.datetime
                                                    ? cells[i][j].text
                                                    : cell
                                            }}
                                        </dd>
                                    </div>
                                </template>
                            </dl>
                        </li>
                        <li
                            v-if="!data.rows.length"
                            class="rounded-[14px] bg-card p-6 text-center text-muted-foreground"
                        >
                            No matching rows.
                        </li>
                    </ul>
                    <ScrollFade
                        v-if="!panelSummary && !groups"
                        class="hidden lg:block"
                    >
                        <OperationalTable
                            :label="`${title} table; scroll horizontally`"
                            :columns="data.columns.length"
                            :min-width="
                                data.columns.length > 12 ? '1500px' : '1000px'
                            "
                            :empty="!data.rows.length"
                            empty-message="No matching rows."
                        >
                            <template #head>
                                <tr>
                                    <th
                                        v-for="(column, j) in data.columns"
                                        :key="column"
                                        scope="col"
                                        :class="[
                                            numeric[j] ? 'text-right' : '',
                                            j === 0 ? stickyHead : '',
                                        ]"
                                    >
                                        {{ column }}
                                    </th>
                                </tr>
                            </template>
                            <template #body>
                                <tr v-for="(row, i) in data.rows" :key="i">
                                    <td
                                        v-for="(cell, j) in row"
                                        :key="j"
                                        class="tabular-nums"
                                        :class="[
                                            {
                                                'text-right': numeric[j],
                                                'whitespace-nowrap':
                                                    unbroken[j] ||
                                                    cells[i]?.[j]?.datetime,
                                            },
                                            j === 0 ? stickyCell : '',
                                        ]"
                                    >
                                        <time
                                            v-if="cells[i]?.[j]?.datetime"
                                            :datetime="
                                                cells[i][j].datetime ??
                                                undefined
                                            "
                                            >{{ cells[i][j].text }}</time
                                        ><template v-else>{{ cell }}</template>
                                    </td>
                                </tr>
                                <tr
                                    v-if="totalCells && data.rows.length"
                                    class="border-t-2 bg-card-quiet font-semibold"
                                    data-testid="report-total-row"
                                >
                                    <td
                                        v-for="(value, j) in totalCells"
                                        :key="j"
                                        class="tabular-nums"
                                        :class="[
                                            {
                                                'text-right':
                                                    numeric[j] && j > 0,
                                            },
                                            j === 0
                                                ? `${stickyCell} whitespace-nowrap`
                                                : '',
                                        ]"
                                    >
                                        <template v-if="j === 0">Total</template
                                        ><template v-else>{{ value }}</template>
                                    </td>
                                </tr>
                            </template>
                        </OperationalTable>
                    </ScrollFade>
                    <p
                        v-if="endpoint === '/reports/stock-movement'"
                        class="text-sm text-muted-foreground"
                    >
                        Adjusted includes opening-balance entries recorded
                        during the selected period. Approved count variances,
                        expiry and other stock write-offs and reversals are also
                        included in Adjusted.
                    </p>
                    <p
                        v-if="endpoint === '/reports/panel-summary'"
                        class="text-sm text-muted-foreground"
                    >
                        Cancelled supplementary claims are not counted.
                    </p>
                    <nav
                        class="flex flex-wrap items-center justify-between gap-3"
                        aria-label="Report pages"
                    >
                        <Button
                            variant="outline"
                            :disabled="busy || dirty || data.page <= 1"
                            @click="perform(false, data.page - 1)"
                            >Previous</Button
                        ><span
                            class="text-[13px] text-muted-foreground tabular-nums"
                            >Page {{ data.page }} of {{ data.pages }}</span
                        ><Button
                            variant="outline"
                            :disabled="busy || dirty || data.page >= data.pages"
                            @click="perform(false, data.page + 1)"
                            >Next</Button
                        >
                    </nav>
                </section>
            </template>
            <p
                v-else-if="!error"
                role="status"
                class="rounded-2xl bg-card p-6 text-sm text-muted-foreground shadow-card dark:ring-1 dark:ring-white/5"
            >
                Preparing…
            </p>
        </div>
        <aside
            v-if="panelSummary"
            class="kp-right grid min-w-0 items-start gap-4 md:grid-cols-2"
        >
            <section
                class="flex flex-col gap-2.5 rounded-2xl bg-card px-[18px] py-4 shadow-card dark:ring-1 dark:ring-white/5"
                aria-labelledby="h-age"
            >
                <h2 id="h-age" class="text-[15px] font-semibold">
                    {{ activeMode.title }} by age
                </h2>
                <div
                    v-for="bar in ageBars"
                    :key="bar.label"
                    class="flex flex-col gap-1"
                >
                    <div class="flex justify-between text-[12.5px]">
                        <span>{{ bar.label }}</span
                        ><span class="font-semibold tabular-nums"
                            >RM {{ bar.value }}</span
                        >
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-muted">
                        <div
                            class="h-full rounded-full"
                            :style="{
                                width: bar.width + '%',
                                background: bar.shade,
                            }"
                        ></div>
                    </div>
                </div>
                <span class="text-xs text-muted-foreground"
                    >Darker means older. Each group also says its days in
                    words.</span
                >
            </section>
        </aside>
        <CountNotes :lines="notes" />
    </div>
</template>
