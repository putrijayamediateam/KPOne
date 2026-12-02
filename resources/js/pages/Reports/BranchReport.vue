<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import MultiSelectFilterChip from '@/components/reports/MultiSelectFilterChip.vue';
import ReportNav from '@/components/reports/ReportNav.vue';
import ScrollFade from '@/components/reports/ScrollFade.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { OperationalTable } from '@/components/ui/table';
import { formatDateTime } from '@/lib/presentation';
import {
    isIdentifierHeading,
    numericColumns,
    reportCell,
} from '@/lib/report-cells';
type Filters = {
    expected_branch_id: number;
    from: string;
    to: string;
    page: number;
    methods: string[];
    visit_types: string[];
};
type Result = {
    generatedAt: string;
    count: number;
    page: number;
    pages: number;
    columns: string[];
    rows: string[][];
    totals: Record<string, string>;
    // Clean Look Stage 3: the breakdowns behind two Daily summary columns, from the server (each adds up to its total).
    breakdowns?: {
        panel?: { name: string; invoices: number; amount: string }[];
        due?: { label: string; bills: number; amount: string }[];
    };
};
type Payload = {
    title: string;
    basis: string;
    basisSummary?: string;
    basisLines?: { label: string | null; text: string }[];
    endpoint: string;
    branch: { id: number; name: string; timezone: string };
    canExport: boolean;
    filters: Filters;
    options: Partial<
        Record<'methods' | 'visit_types', { value: string; label: string }[]>
    > | null;
    result: Result | null;
};
const props = defineProps<Payload>();
defineOptions({ layout: { wide: true } });
const page = usePage();
const clone = <T,>(value: T): T => JSON.parse(JSON.stringify(value));
const draft = ref(clone(props.filters));
const applied = ref(clone(props.filters));
const data = ref<Result | null>(null);
// DD-23: right-align columns that hold only numbers, so money and counts line up, and show
// dates in the usual KPOne form. Computed once per result, not per render.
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
// PCA-3 (Daniel): Panel claim adjustments read as one signed form everywhere: + or a real minus, zero plain.
const ADJUSTMENTS = 'Panel claim adjustments (confirmation date, MYR)';
const adjustmentColumn = computed(
    () => data.value?.columns.indexOf(ADJUSTMENTS) ?? -1,
);
const signed = (value: string) =>
    value === '0.00'
        ? value
        : value.startsWith('-')
          ? `−${value.slice(1)}`
          : `+${value}`;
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

        return value === undefined
            ? ''
            : column === ADJUSTMENTS
              ? signed(value)
              : value;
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
// The Panel and Due cards open a breakdown (Daily summary only); the lists come from the server and add up to the cards.
const PANEL_LABEL = 'Panel approved (invoice finalisation date, MYR)';
const DUE_LABEL =
    'Due approved pay-later outstanding (invoice finalisation date, MYR)';
const openBreakdown = ref<'panel' | 'due' | null>(null);
const breakdownKind = (label: string): 'panel' | 'due' | null =>
    data.value?.breakdowns && label === PANEL_LABEL
        ? 'panel'
        : data.value?.breakdowns && label === DUE_LABEL
          ? 'due'
          : null;
const toggleBreakdown = (kind: 'panel' | 'due') =>
    (openBreakdown.value = openBreakdown.value === kind ? null : kind);
watch(data, () => (openBreakdown.value = null));
// The breakdown's Total row: the amount is the card's own server total (so it cannot disagree with the card); the count
// adds the rows' counts.
const breakdownTotal = computed(() => {
    const result = data.value;
    const kind = openBreakdown.value;
    const rows =
        kind === 'panel'
            ? (result?.breakdowns?.panel ?? [])
            : (result?.breakdowns?.due ?? []);

    if (!result || !kind || rows.length === 0) {
        return null;
    }

    return {
        count: rows.reduce(
            (sum, row) => sum + ('invoices' in row ? row.invoices : row.bills),
            0,
        ),
        amount: result.totals[kind === 'panel' ? PANEL_LABEL : DUE_LABEL] ?? '',
    };
});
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
const AGE_SHADES = ['#f2a9c4', '#e0457f', '#c2185b', '#7a1040'];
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
// Table rule (30 Nov): no sideways scroll at 1366 px. Transaction Detail and Daily summary have too many columns for one
// row each, so related server columns share a cell: "id" = two lines (name over detail), "stack" = labelled lines, "one" =
// a single right-aligned figure. Every figure is the server's own; nothing is added, summed or hidden.
type Group = {
    head: string;
    kind: 'id' | 'stack' | 'one';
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
            cols: [['Patient name (current)'], ['KPOne patient number']],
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
    '/reports/daily-summary': [
        { head: 'Date', kind: 'one', cols: [['Local date']] },
        {
            head: 'Cash (MYR)',
            kind: 'stack',
            numeric: true,
            cols: [
                ['Cash original (receipt date, MYR)', 'Original'],
                ['Cash reversed (receipt date, MYR)', 'Reversed'],
                ['Cash net (receipt date, MYR)', 'Net'],
            ],
        },
        {
            head: 'Non-cash (MYR)',
            kind: 'stack',
            numeric: true,
            cols: [
                ['Non-cash original (receipt date, MYR)', 'Original'],
                ['Non-cash reversed (receipt date, MYR)', 'Reversed'],
                ['Non-cash net (receipt date, MYR)', 'Net'],
            ],
        },
        {
            head: 'Total receipts (MYR)',
            kind: 'stack',
            numeric: true,
            cols: [
                ['Total original receipts (receipt date, MYR)', 'Original'],
                ['Total reversed receipts (receipt date, MYR)', 'Reversed'],
                [
                    'Total received (Cash + Non-cash) (receipt date, MYR)',
                    'Received',
                ],
            ],
        },
        {
            head: 'Panel approved (MYR)',
            kind: 'one',
            numeric: true,
            cols: [['Panel approved (invoice finalisation date, MYR)']],
        },
        {
            head: 'Due approved pay-later (MYR)',
            kind: 'one',
            numeric: true,
            cols: [
                [
                    'Due approved pay-later outstanding (invoice finalisation date, MYR)',
                ],
            ],
        },
        {
            head: 'Refunds (MYR)',
            kind: 'stack',
            numeric: true,
            cols: [
                ['Cash refunds paid (payout date, MYR)', 'Cash paid'],
                [
                    'Cash reversed, refund recorded (receipt date, MYR)',
                    'Cash reversed',
                ],
                ['Non-cash refunds paid (payout date, MYR)', 'Non-cash paid'],
                [
                    'Refunded after completion (payout date, MYR)',
                    'After completion',
                ],
            ],
        },
        {
            head: 'Panel claim adjustments (MYR)',
            kind: 'one',
            numeric: true,
            cols: [['Panel claim adjustments (confirmation date, MYR)']],
        },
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

    return shown?.datetime
        ? shown.text
        : at === adjustmentColumn.value
          ? signed(row[at] ?? '')
          : (row[at] ?? '');
};
const groupTotal = (name: string): string => {
    const at = columnAt(name);

    return at < 0 ? '' : (totalCells.value?.[at] ?? '');
};
// Static wording from what KPOne already documents for these reports (no server change).
const PRIVACY_RULES = [
    'No identity-document number is shown.',
    'Each page and each download is recorded before rows show.',
    'One branch and up to 31 dates per run.',
    'A download over 5,000 rows is refused, never cut.',
];
const pending = ref<Record<string, boolean>>({});
const error = ref('');
const busy = ref(false);
const alive = ref(true);
let request: AbortController | null = null;
let generation = 0;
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
    pending.value = {};
    draft.value = clone(props.filters);
    applied.value = clone(props.filters);
}
watch(() => props.branch.id, clear);
watch(() => page.props.branchContext?.active?.id, clear);
onBeforeUnmount(() => {
    alive.value = false;
    clear();
});
async function perform(download = false, targetPage = 1) {
    if (
        busy.value ||
        (download && (dirty.value || !data.value || !props.canExport))
    ) {
        return;
    }

    busy.value = true;
    error.value = '';
    request = new AbortController();
    const branchId = props.branch.id;
    const ownGeneration = generation;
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
                signal: request.signal,
            },
        );

        if (
            !alive.value ||
            branchId !== props.branch.id ||
            ownGeneration !== generation
        ) {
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

            if (
                !alive.value ||
                branchId !== props.branch.id ||
                ownGeneration !== generation
            ) {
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

            if (
                !alive.value ||
                branchId !== props.branch.id ||
                ownGeneration !== generation
            ) {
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
            alive.value &&
            branchId === props.branch.id &&
            ownGeneration === generation
        ) {
            error.value = reason.message;

            if (!download) {
                data.value = null;
            }
        }
    } finally {
        if (
            alive.value &&
            branchId === props.branch.id &&
            ownGeneration === generation
        ) {
            busy.value = false;
        }
    }
}
function applySelection(key: 'methods' | 'visit_types', value: string[]) {
    draft.value[key] = value;

    if (data.value) {
        void perform();
    }
}
</script>
<template>
    <Head :title="title" />
    <div class="kp-page-report flex min-w-0 flex-1 flex-col">
        <header
            class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-foreground/5 bg-background/80 px-5 py-3.5 backdrop-blur lg:px-7"
        >
            <div class="text-[13px] text-muted-foreground">Reports</div>
            <span aria-hidden="true" class="text-muted-foreground/60">/</span>
            <div class="text-[13px] font-semibold">{{ title }}</div>
            <span
                class="w-full text-[12.5px] text-muted-foreground sm:ml-auto sm:w-auto"
                >{{ `${branch.name} · ${branch.timezone}` }}</span
            >
        </header>
        <div
            class="flex min-w-0 flex-1 flex-col gap-4 px-4 pt-4 pb-5 min-[1760px]:flex-row min-[1760px]:items-start lg:px-5"
        >
            <ReportNav />
            <div class="flex min-w-0 flex-1 flex-col gap-3.5">
                <section
                    aria-label="Report filters"
                    class="space-y-2 rounded-[22px] bg-card px-3.5 py-3 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                >
                    <div class="flex flex-wrap items-end gap-2.5">
                        <label
                            class="grid min-w-0 flex-[1_1_150px] gap-1 text-[12px] font-medium text-muted-foreground max-sm:flex-[1_1_100%]"
                            >From<DateField v-model="draft.from" :echo="false"
                        /></label>
                        <label
                            class="grid min-w-0 flex-[1_1_150px] gap-1 text-[12px] font-medium text-muted-foreground max-sm:flex-[1_1_100%]"
                            >To<DateField v-model="draft.to" :echo="false"
                        /></label>
                        <MultiSelectFilterChip
                            v-if="options?.methods"
                            label="Payment method"
                            :options="options.methods"
                            :model-value="draft.methods"
                            @update:model-value="
                                applySelection('methods', $event)
                            "
                            @pending="pending.methods = $event"
                        />
                        <MultiSelectFilterChip
                            v-if="options?.visit_types"
                            label="Visit type"
                            :options="options.visit_types"
                            :model-value="draft.visit_types"
                            @update:model-value="
                                applySelection('visit_types', $event)
                            "
                            @pending="pending.visit_types = $event"
                        />
                        <Button
                            class="min-h-10 rounded-full bg-foreground px-[22px] font-semibold text-background hover:bg-foreground/90 dark:bg-primary dark:text-primary-foreground dark:hover:bg-primary/90"
                            :disabled="busy"
                            @click="perform()"
                            >Run report</Button
                        >
                    </div>
                    <p class="text-[12.5px] text-muted-foreground">
                        Maximum 31 local dates. Downloads use applied filters
                        and current records at their own generation time.
                    </p>
                </section>
                <p v-if="dirty" class="text-sm text-muted-foreground">
                    Filters have unapplied changes. Run report before
                    downloading.
                </p>
                <p
                    v-if="error"
                    role="alert"
                    class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
                >
                    {{ error }}
                </p>
                <template v-if="data">
                    <div
                        v-if="panelSummary"
                        class="flex flex-wrap gap-2.5"
                        data-testid="panel-summary-strip"
                    >
                        <div
                            v-for="tile in panelTiles"
                            :key="tile.label"
                            class="flex min-w-0 flex-[1_1_140px] flex-wrap items-baseline gap-x-2 rounded-[18px] px-4 py-2.5"
                            :class="
                                tile.hot
                                    ? 'bg-[linear-gradient(120deg,#e0457f,#c2185b_45%,#7a2bd1)] text-white'
                                    : 'bg-card shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]'
                            "
                        >
                            <span
                                class="flex-none text-[18px] font-semibold tracking-[-0.02em] whitespace-nowrap tabular-nums"
                                >RM {{ money(tile.value) }}</span
                            >
                            <span
                                class="text-[12.5px]"
                                :class="
                                    tile.hot
                                        ? 'opacity-85'
                                        : 'text-muted-foreground'
                                "
                                >{{ tile.label }}</span
                            >
                        </div>
                    </div>
                    <dl v-if="!panelSummary" class="flex flex-wrap gap-2.5">
                        <div
                            v-for="(value, label) in data.totals"
                            :key="label"
                            class="relative flex min-w-0 flex-[1_1_150px] flex-col gap-0.5 rounded-[18px] bg-card px-4 py-2.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                        >
                            <button
                                v-if="breakdownKind(label)"
                                type="button"
                                class="absolute top-1 right-1 inline-flex size-11 items-center justify-center rounded-full text-muted-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:size-9"
                                :aria-expanded="
                                    openBreakdown === breakdownKind(label)
                                "
                                :aria-controls="`breakdown-${breakdownKind(label)}`"
                                :aria-label="
                                    breakdownKind(label) === 'panel'
                                        ? 'Panel by Panel'
                                        : 'Due by week'
                                "
                                @click="toggleBreakdown(breakdownKind(label)!)"
                            >
                                <ChevronDown
                                    class="size-4 transition-transform"
                                    :class="
                                        openBreakdown === breakdownKind(label)
                                            ? 'rotate-180'
                                            : ''
                                    "
                                    aria-hidden="true"
                                />
                            </button>
                            <dd
                                class="order-1 text-[18px] font-semibold tracking-[-0.02em] whitespace-nowrap tabular-nums"
                            >
                                {{
                                    label === ADJUSTMENTS
                                        ? signed(value)
                                        : value
                                }}
                            </dd>
                            <dt
                                class="order-2 text-[12.5px] text-muted-foreground"
                            >
                                {{ label }}
                            </dt>
                            <dd
                                v-if="label === ADJUSTMENTS"
                                class="order-3 text-[12.5px] text-muted-foreground"
                            >
                                Counted on the day it was confirmed.
                            </dd>
                        </div>
                    </dl>
                    <section
                        v-if="openBreakdown && data.breakdowns"
                        :id="`breakdown-${openBreakdown}`"
                        class="space-y-3 rounded-[26px] bg-card px-4 pt-4 pb-2.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                        data-testid="report-breakdown"
                    >
                        <h2 class="text-lg font-semibold tracking-[-0.015em]">
                            {{
                                openBreakdown === 'panel'
                                    ? 'Panel by Panel'
                                    : 'Due by week'
                            }}
                        </h2>
                        <OperationalTable
                            :label="
                                openBreakdown === 'panel'
                                    ? 'Panel by Panel'
                                    : 'Due by week'
                            "
                            :columns="3"
                            min-width="320px"
                            :empty="
                                !(data.breakdowns[openBreakdown]?.length ?? 0)
                            "
                            empty-message="No matching rows."
                        >
                            <template #head>
                                <tr>
                                    <th scope="col">
                                        {{
                                            openBreakdown === 'panel'
                                                ? 'Panel'
                                                : 'Week'
                                        }}
                                    </th>
                                    <th scope="col" class="text-right">
                                        {{
                                            openBreakdown === 'panel'
                                                ? 'Invoices'
                                                : 'Bills'
                                        }}
                                    </th>
                                    <th scope="col" class="text-right">MYR</th>
                                </tr>
                            </template>
                            <template #body>
                                <tr
                                    v-for="(item, i) in openBreakdown ===
                                    'panel'
                                        ? (data.breakdowns.panel ?? [])
                                        : (data.breakdowns.due ?? [])"
                                    :key="i"
                                >
                                    <td>
                                        {{
                                            'name' in item
                                                ? item.name
                                                : item.label
                                        }}
                                    </td>
                                    <td class="text-right tabular-nums">
                                        {{
                                            'invoices' in item
                                                ? item.invoices
                                                : item.bills
                                        }}
                                    </td>
                                    <td
                                        class="text-right whitespace-nowrap tabular-nums"
                                    >
                                        {{ item.amount }}
                                    </td>
                                </tr>
                                <tr
                                    v-if="breakdownTotal"
                                    class="border-t-2 bg-card-quiet font-semibold"
                                    data-testid="breakdown-total-row"
                                >
                                    <td>Total</td>
                                    <td class="text-right tabular-nums">
                                        {{ breakdownTotal.count }}
                                    </td>
                                    <td
                                        class="text-right whitespace-nowrap tabular-nums"
                                    >
                                        {{ breakdownTotal.amount }}
                                    </td>
                                </tr>
                            </template>
                        </OperationalTable>
                    </section>
                    <section
                        class="space-y-3 rounded-[26px] bg-card px-4 pt-4 pb-2.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    >
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-3">
                                <h2
                                    class="text-[18px] font-semibold tracking-[-0.015em]"
                                >
                                    {{ title }}
                                </h2>
                                <Button
                                    v-if="canExport"
                                    class="ml-auto min-h-9 rounded-full border-0 bg-muted font-medium text-foreground shadow-none hover:bg-muted/70"
                                    variant="outline"
                                    :disabled="busy || !data || dirty"
                                    @click="perform(true)"
                                    >Download CSV</Button
                                >
                            </div>
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ data.count }}
                                {{ data.count === 1 ? 'row' : 'rows' }} ·
                                Generated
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
                                <button
                                    v-for="mode in AGE_MODES"
                                    :key="mode.key"
                                    type="button"
                                    role="radio"
                                    :aria-checked="ageMode === mode.key"
                                    class="min-h-[34px] rounded-full px-3.5 text-[12.5px]"
                                    :class="
                                        ageMode === mode.key
                                            ? 'bg-card font-semibold shadow-[0_1px_2px_rgba(17,17,26,0.1)]'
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
                                            class="border-b px-2 pb-1 text-center text-[11.5px] font-semibold whitespace-nowrap text-muted-foreground"
                                        >
                                            {{ activeMode.title }} by age (RM)
                                        </th>
                                    </tr>
                                    <tr
                                        class="text-[11.5px] font-semibold tracking-[0.03em] text-muted-foreground"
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
                                            {{
                                                cell(
                                                    row,
                                                    'Claimed current (MYR)',
                                                )
                                            }}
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
                                                    ? 'font-semibold text-[#c2185b]'
                                                    : j === 2
                                                      ? 'text-[#8a5a00] dark:text-amber-200'
                                                      : ''
                                            "
                                        >
                                            {{
                                                cell(row, column.name) ===
                                                '0.00'
                                                    ? '—'
                                                    : cell(row, column.name)
                                            }}
                                        </td>
                                    </tr>

                                    <tr
                                        class="border-t-2 border-foreground font-semibold"
                                        data-testid="report-total-row"
                                    >
                                        <th
                                            scope="row"
                                            class="h-11 px-2 text-left"
                                        >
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
                                                total(
                                                    'Accepted outstanding (MYR)',
                                                )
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
                                        :class="
                                            group.numeric ? 'text-right' : ''
                                        "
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
                                        :class="
                                            group.numeric ? 'text-right' : ''
                                        "
                                    >
                                        <template v-if="group.kind === 'id'">
                                            <span class="block font-medium">{{
                                                groupValue(
                                                    row,
                                                    i,
                                                    group.cols[0][0],
                                                )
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
                                        <template
                                            v-else-if="group.kind === 'stack'"
                                        >
                                            <span
                                                v-for="[
                                                    name,
                                                    label,
                                                ] in group.cols"
                                                :key="name"
                                                class="flex justify-between gap-3 text-[13px]"
                                            >
                                                <span
                                                    class="text-xs text-muted-foreground"
                                                    >{{ label }}</span
                                                >
                                                <span>{{
                                                    groupValue(row, i, name)
                                                }}</span>
                                            </span>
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
                                        :class="
                                            group.numeric ? 'text-right' : ''
                                        "
                                    >
                                        <template v-if="g === 0"
                                            >Total</template
                                        >
                                        <template
                                            v-else-if="group.kind === 'stack'"
                                        >
                                            <span
                                                v-for="[
                                                    name,
                                                    label,
                                                ] in group.cols"
                                                :key="name"
                                                class="flex justify-between gap-3 text-[13px]"
                                            >
                                                <span
                                                    class="text-xs font-normal text-muted-foreground"
                                                    >{{ label }}</span
                                                >
                                                <span>{{
                                                    groupTotal(name)
                                                }}</span>
                                            </span>
                                        </template>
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
                                <dl
                                    class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2"
                                >
                                    <template v-for="(cell, j) in row" :key="j">
                                        <div v-if="j > 0" class="min-w-0">
                                            <dt
                                                class="text-xs text-muted-foreground"
                                            >
                                                {{ data.columns[j] }}
                                            </dt>
                                            <dd
                                                class="wrap-anywhere tabular-nums"
                                            >
                                                {{
                                                    cells[i]?.[j]?.datetime
                                                        ? cells[i][j].text
                                                        : j === adjustmentColumn
                                                          ? signed(cell)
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
                                    data.columns.length > 12
                                        ? '1500px'
                                        : '1000px'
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
                                            ><template v-else>{{
                                                j === adjustmentColumn
                                                    ? signed(cell)
                                                    : cell
                                            }}</template>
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
                                            <template v-if="j === 0"
                                                >Total</template
                                            ><template v-else>{{
                                                value
                                            }}</template>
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
                            during the selected period. Approved count
                            variances, expiry and other stock write-offs and
                            reversals are also included in Adjusted.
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
                                :disabled="
                                    busy || dirty || data.page >= data.pages
                                "
                                @click="perform(false, data.page + 1)"
                                >Next</Button
                            >
                        </nav>
                    </section>
                </template>
                <p
                    v-else-if="!busy && !error"
                    class="rounded-[26px] bg-card p-6 text-sm text-muted-foreground shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                >
                    Choose a period and run the report. Rows are not loaded
                    automatically.
                </p>
            </div>
            <aside
                class="kp-right flex min-w-0 flex-none flex-col gap-3.5 min-[1760px]:w-[300px]"
            >
                <details
                    class="rounded-[26px] bg-card px-[18px] py-4 text-[13px] shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    data-testid="report-basis"
                >
                    <summary
                        class="cursor-pointer font-medium marker:text-muted-foreground"
                    >
                        How this report counts<template v-if="basisSummary"
                            >:
                            <span class="font-normal">{{
                                basisSummary
                            }}</span></template
                        ><template v-else>
                            (read before comparing totals)</template
                        >
                    </summary>
                    <div
                        v-if="basisLines?.length"
                        class="mt-2 space-y-2 text-muted-foreground"
                    >
                        <p v-for="(line, i) in basisLines" :key="i">
                            <template v-if="line.label"
                                ><strong class="font-semibold text-foreground"
                                    >{{ line.label }}:</strong
                                >
                            </template>
                            {{ line.text }}
                        </p>
                    </div>
                    <p v-else class="mt-2 text-muted-foreground">
                        {{ basis }}
                    </p>
                </details>
                <section
                    v-if="panelSummary"
                    class="flex flex-col gap-2.5 rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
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
                    <span class="text-[11.5px] text-muted-foreground"
                        >Darker means older. Each group also says its days in
                        words.</span
                    >
                </section>
                <section
                    v-if="endpoint === '/reports/stock-movement'"
                    class="flex flex-col gap-2 rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-label="Who sees this"
                >
                    <h2 class="text-[15px] font-semibold">Who sees this</h2>
                    <span class="text-[12.5px] text-muted-foreground"
                        >Director, Finance Officer and Administrator. Quantities
                        only: no cost, value, supplier or patient is shown.
                        Every run and download is recorded.</span
                    >
                </section>
                <section
                    v-if="endpoint === '/reports/transactions'"
                    class="flex flex-col gap-2 rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-label="Privacy and limits"
                >
                    <h2 class="text-[15px] font-semibold">
                        Privacy and limits
                    </h2>
                    <div
                        v-for="rule in PRIVACY_RULES"
                        :key="rule"
                        class="flex gap-2 text-[12.5px]"
                    >
                        <span aria-hidden="true" class="text-[#1d7a3a]">✓</span>
                        <span>{{ rule }}</span>
                    </div>
                </section>
                <section
                    v-if="endpoint === '/reports/transactions'"
                    class="flex flex-col gap-2 rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-label="Your recent runs"
                >
                    <h2 class="text-[15px] font-semibold">Your recent runs</h2>
                    <span class="text-[12.5px] text-muted-foreground"
                        >No recent runs to show. Files are not kept in
                        KPOne.</span
                    >
                </section>
                <section
                    v-if="endpoint === '/reports/daily-summary'"
                    class="flex flex-col rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-label="Your downloads"
                >
                    <h2 class="mb-1 text-[15px] font-semibold">
                        Your downloads
                    </h2>
                    <p class="text-[12.5px] text-muted-foreground">
                        No downloads to show.
                    </p>
                </section>
            </aside>
        </div>
    </div>
</template>
