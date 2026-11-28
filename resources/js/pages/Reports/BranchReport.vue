<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    computed,
    nextTick,
    onMounted,
    ref,
    watch,
    onBeforeUnmount,
} from 'vue';
import MultiSelectFilterChip from '@/components/reports/MultiSelectFilterChip.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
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
// Clean Look Stage 3: the report list beside the page. Built in the browser from the permissions the page already receives;
// each link is an existing route and the server still decides who may open it.
const reportLinks = computed(() => {
    const granted: string[] =
        (page.props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? [];

    return [
        [
            'Daily summary',
            '/reports/daily-summary',
            'reports.daily_summary.view.branch',
        ],
        [
            'Transaction Detail',
            '/reports/transactions',
            'reports.transactions.view.branch',
        ],
        [
            'Billing Detail',
            '/reports/billing-detail',
            'reports.patient_billing.view.branch',
        ],
        [
            'Panel summary',
            '/reports/panel-summary',
            'reports.panel_summary.view.branch',
        ],
        [
            'Stock movement summary',
            '/reports/stock-movement',
            'reports.stock_movement.view.branch',
        ],
        ['Panel invoices', '/panel-invoices', 'panel.invoices.export.branch'],
        [
            'Stock value and cost',
            '/inventory/stock-value',
            'inventory.valuation.view.organisation',
        ],
    ]
        .filter(([, , permission]) => granted.includes(permission))
        .map(([label, href]) => ({ label, href }));
});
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
// A soft fade on the table's right edge while more columns wait off screen; it goes once the last column is reached.
// The scroll box is inside the shared table component, so it is found from the wrapper and read on scroll.
const tableBox = ref<HTMLElement | null>(null);
const moreToRight = ref(false);
function measureTable() {
    const box = tableBox.value?.querySelector<HTMLElement>('.overflow-x-auto');
    moreToRight.value =
        !!box && box.scrollLeft + box.clientWidth < box.scrollWidth - 2;
}
watch(data, () => void nextTick(measureTable));
onMounted(() => window.addEventListener('resize', measureTable));
onBeforeUnmount(() => {
    window.removeEventListener('resize', measureTable);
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
    <PageFrame width="wide">
        <PageHeader
            :title="title"
            :description="`${branch.name} · ${branch.timezone}`"
        />
        <div class="flex flex-col gap-4 2xl:flex-row 2xl:items-start">
            <nav
                v-if="reportLinks.length > 1"
                aria-label="Reports"
                class="-mx-4 flex gap-2 overflow-x-auto [mask-image:linear-gradient(to_right,black_calc(100%-2.5rem),transparent)] px-4 pb-1 2xl:mx-0 2xl:w-60 2xl:flex-none 2xl:flex-col 2xl:gap-0.5 2xl:overflow-visible 2xl:rounded-[14px] 2xl:bg-card 2xl:[mask-image:none] 2xl:p-3 2xl:shadow-card"
            >
                <Link
                    v-for="link in reportLinks"
                    :key="link.href"
                    :href="link.href"
                    :aria-current="link.href === endpoint ? 'page' : undefined"
                    class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-sm whitespace-nowrap text-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9 2xl:rounded-xl"
                    :class="
                        link.href === endpoint
                            ? 'bg-muted font-semibold'
                            : 'font-medium'
                    "
                    >{{ link.label }}</Link
                >
            </nav>
            <div class="flex min-w-0 flex-1 flex-col gap-4">
                <section
                    aria-label="Report filters"
                    class="space-y-3 rounded-[14px] border bg-card p-4 shadow-card md:p-5"
                >
                    <div class="flex flex-wrap items-end gap-3">
                        <label
                            class="grid min-w-0 flex-[1_1_9rem] gap-2 text-[13px] font-medium text-muted-foreground max-sm:flex-[1_1_100%]"
                            >From<DateField v-model="draft.from" :echo="false"
                        /></label>
                        <label
                            class="grid min-w-0 flex-[1_1_9rem] gap-2 text-[13px] font-medium text-muted-foreground max-sm:flex-[1_1_100%]"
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
                        <Button :disabled="busy" @click="perform()"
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
                    <dl class="flex flex-wrap gap-3">
                        <div
                            v-for="(value, label) in data.totals"
                            :key="label"
                            class="flex min-w-0 flex-[1_1_180px] flex-col gap-0.5 rounded-[14px] border bg-card px-4 py-3 shadow-card"
                        >
                            <dd
                                class="order-1 text-lg font-semibold tracking-[-0.02em] tabular-nums"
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
                        class="space-y-3 rounded-[14px] border bg-card p-4 shadow-card"
                    >
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-3">
                                <h2
                                    class="text-lg font-semibold tracking-[-0.015em]"
                                >
                                    {{ title }}
                                </h2>
                                <Button
                                    v-if="canExport"
                                    class="ml-auto"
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
                        <div
                            ref="tableBox"
                            class="relative"
                            @scroll.capture="measureTable"
                        >
                            <OperationalTable
                                :label="`${title} table; scroll horizontally`"
                                :columns="data.columns.length"
                                :min-width="
                                    data.columns.length > 12
                                        ? '1500px'
                                        : '1200px'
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
                                </template>
                            </OperationalTable>
                            <div
                                v-if="moreToRight"
                                aria-hidden="true"
                                class="pointer-events-none absolute inset-y-px right-px w-14 rounded-r-[14px] bg-gradient-to-l from-card to-transparent"
                            />
                        </div>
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
                    class="rounded-[14px] bg-card p-6 text-sm text-muted-foreground shadow-card"
                >
                    Choose a period and run the report. Rows are not loaded
                    automatically.
                </p>
                <details
                    class="rounded-[14px] border bg-card px-4 py-3 text-[13px] shadow-card"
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
                        class="mt-2 max-w-prose space-y-2 text-muted-foreground"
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
                    <p v-else class="mt-2 max-w-prose text-muted-foreground">
                        {{ basis }}
                    </p>
                </details>
            </div>
        </div>
    </PageFrame>
</template>
