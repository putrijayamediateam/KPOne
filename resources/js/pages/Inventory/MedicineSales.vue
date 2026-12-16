<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import { computed, ref } from 'vue';
import CsvDownloadButton from '@/components/inventory/CsvDownloadButton.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalTable } from '@/components/ui/table';
import { openRow } from '@/composables/useRowLink';

/**
 * STK-44: the medicine sales page (Director and Finance Officer). The top 25 medicines for one month, with the cost of
 * what was dispensed and the profit, and every medicine with a line sold below cost. Every figure comes from the server
 * (MedicineSalesReportService); this page only formats them. Figures use the weighted average cost policy the clinic's
 * accountant approved verbally on 25 Nov 2026 (REL-STK); the management-report banner sits above them.
 */
type Units = { unit: string; quantity: string }[];
type Row = {
    id: number;
    rank: number;
    medicine: string;
    code: string;
    units: Units;
    salesSen: number;
    costSen: number | null;
    profitSen: number | null;
    marginPercent: number | null;
    costComplete: boolean;
    estimate: boolean;
    belowLines: number;
    shortfallSen: number;
    freeLines: number;
    // PKG-4c: lines sold inside a package, counted at their share of the package price.
    packageLines: number;
    // PNL-MED-5: this medicine's sales by who pays, and our cost a unit (null when not one complete stock unit).
    selfPaySen: number;
    panelSen: number;
    unitCostSen: number | null;
};
type AboveLimit = {
    id: number;
    medicine: string;
    code: string;
    unit: string;
    panel: string;
    unitCostSen: number;
    limitSen: number;
    panelSen: number;
};
type Report = {
    banner: string;
    filters: { month: string; branch: string; rank: string; belowPage: number };
    months: { value: string; label: string }[];
    monthLabel: string;
    branches: { id: string; name: string }[];
    scopeLabel: string;
    generatedAt: string;
    summary: {
        salesSen: number;
        costSen: number;
        profitSen: number;
        marginPercent: number | null;
        estimate: boolean;
        incompleteMedicines: number;
        belowLines: number;
        freeLines: number;
        packageLines: number;
        lineCount: number;
    };
    rows: Row[];
    medicineCount: number;
    below: { rows: Row[]; page: number; lastPage: number; total: number };
    aboveLimit: AboveLimit[];
    aboveLimitTotal: number;
    refused?: string[];
};

const props = defineProps<{ report: Report; canDownload?: boolean }>();

const refused = computed(() => props.report.refused ?? []);
const s = computed(() => props.report.summary);

// ---- Formatting only ----
const NBSP = '\u00a0';
/** A real minus sign (−), so a negative figure is never read as a range. */
const MINUS = '\u2212';
/** Whole sen to "RM 1,234.50"; a negative figure gets a minus sign ("−RM 12.00"), never colour alone. */
const money = (sen: number | null): string => {
    if (sen === null) {
        return '—';
    }

    const abs = Math.abs(sen);
    const ringgit = String(Math.trunc(abs / 100)).replace(
        /\B(?=(\d{3})+(?!\d))/g,
        ',',
    );

    return `${sen < 0 ? MINUS : ''}RM${NBSP}${ringgit}.${String(abs % 100).padStart(2, '0')}`;
};
const percent = (value: number | null): string =>
    value === null
        ? '—'
        : `${value < 0 ? MINUS : ''}${Math.abs(value).toFixed(1)}%`;
/** "(estimate)" stays joined to its figure, so it never wraps alone. */
const withEstimate = (text: string, estimate: boolean): string =>
    estimate ? `${text}${NBSP}(estimate)` : text;
const count = (n: number): string => (n === 0 ? '—' : String(n));
const NOT_COMPLETE = 'Cost not complete';
const NOT_COMPLETE_REASON =
    'Cost not complete: some stock sold has no cost recorded.';
const unbroken = (code: string) => code.replaceAll('-', '\u2011');

// ---- Filters: a GET form with an outline Apply and a Reset ----
const month = ref(props.report.filters.month);
const branch = ref(props.report.filters.branch);
const rank = ref(props.report.filters.rank);
const branchOptions = computed(() => [
    ...props.report.branches.map((b) => ({ value: b.id, label: b.name })),
    { value: 'all', label: 'All branches' },
]);
const busy = ref(false);
const visit = (query: Record<string, string | number>) =>
    router.get('/inventory/medicine-sales', query, {
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
    });
const apply = () =>
    visit({ month: month.value, branch: branch.value, rank: rank.value });
const belowPage = (page: number) =>
    visit({ ...props.report.filters, below_page: page });

const anyIncomplete = computed(() => s.value.incompleteMedicines > 0);
const moneyCards = computed(() => [
    { label: 'Medicine sales', value: money(s.value.salesSen) },
    {
        label: 'Cost of medicines sold',
        value: money(s.value.costSen),
        // On a narrow card "(estimate)" sits on its own line under the figure, so it never pushes the card wider.
        note: s.value.estimate ? '(estimate)' : null,
    },
    { label: 'Gross profit', value: money(s.value.profitSen) },
    {
        label: 'Margin',
        value: percent(s.value.marginPercent),
        // A bare dash must not be read as zero.
        note: s.value.salesSen === 0 ? 'No sales yet' : null,
    },
]);
// Page review C (owner, 9 Dec 2026): pressing a row shows that medicine's own figures in the side panel.
// PNL-MED-5: the Panels whose price limit is below our cost, by medicine.
const aboveFor = (id: number) =>
    props.report.aboveLimit.filter((a) => a.id === id);
const share = (part: number, whole: number) =>
    whole > 0 ? Math.round((part * 100) / whole) : 0;
const chosenId = ref<number | null>(props.report.rows[0]?.id ?? null);
const chosen = computed(
    () =>
        props.report.rows.find((row) => row.id === chosenId.value) ??
        props.report.rows[0] ??
        null,
);
const countCards = computed(() => [
    { label: 'Lines below cost', value: String(s.value.belowLines) },
    { label: 'Free lines', value: String(s.value.freeLines) },
    { label: 'Sold in packages', value: String(s.value.packageLines) },
]);
</script>

<template>
    <Head title="Medicine sales" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader class="text-base" title="Sales & cost">
            <template v-if="canDownload" #actions>
                <CsvDownloadButton
                    kind="medicine-sales"
                    :query="{
                        month: report.filters.month,
                        branch: report.filters.branch,
                        rank: report.filters.rank,
                    }"
                />
            </template>
        </PageHeader>
        <InventoryHubTabs hub="sales" current="sales" />
        <section
            class="flex flex-col gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-labelledby="sales-totals-heading"
            data-testid="sales-hero"
        >
            <p
                class="text-[13px] text-muted-foreground"
                data-testid="hub-page-note"
            >
                Your best-selling medicines for one month, with the cost of what
                was dispensed and the profit.
            </p>

            <form
                class="flex min-w-0 flex-col gap-2"
                aria-label="Medicine sales filters"
                data-testid="sales-filters"
                @submit.prevent="apply"
            >
                <div class="flex min-w-0 flex-wrap items-end gap-2">
                    <label class="grid min-w-0 flex-1 basis-48 gap-1 text-sm"
                        >Month
                        <select
                            v-model="month"
                            class="h-11 rounded-full border border-input bg-card px-4 lg:h-9"
                            data-testid="sales-month"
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
                            data-testid="sales-branch"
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
                    <label class="grid min-w-0 flex-1 basis-40 gap-1 text-sm"
                        >Rank by
                        <select
                            v-model="rank"
                            class="h-11 rounded-full border border-input bg-card px-4 lg:h-9"
                            data-testid="sales-rank"
                        >
                            <option value="sales">Sales</option>
                            <option value="profit">Gross profit</option>
                        </select>
                    </label>
                    <div class="flex w-full items-center gap-2 sm:w-auto">
                        <Button
                            type="submit"
                            variant="outline"
                            class="h-11 flex-1 rounded-full bg-card px-5 sm:flex-none lg:h-9"
                            :disabled="busy"
                        >
                            {{ busy ? 'Applying…' : 'Apply' }}
                        </Button>
                        <ActionLink
                            href="/inventory/medicine-sales"
                            variant="ghost"
                            class="min-h-11 rounded-full lg:min-h-9"
                            data-testid="sales-reset"
                            >Reset</ActionLink
                        >
                    </div>
                </div>
                <p
                    class="text-[12.5px] text-muted-foreground"
                    data-testid="sales-void-note"
                >
                    Figures can change if an invoice is voided later.
                </p>
            </form>

            <p
                v-if="refused.length"
                role="alert"
                class="rounded-xl bg-destructive/10 p-3 text-sm font-medium text-destructive"
                data-testid="sales-refused"
            >
                {{ refused.join(' ') }} Showing the default view instead.
            </p>

            <p
                class="flex items-start gap-2 rounded-xl bg-card/70 px-3 py-2 text-[12.5px] font-medium text-foreground"
                data-testid="sales-banner"
            >
                <Info
                    class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <span>{{ report.banner }}</span>
            </p>

            <div class="grid gap-3">
                <h2 id="sales-totals-heading" class="text-[17px] font-semibold">
                    {{ report.monthLabel }} · {{ report.scopeLabel }}
                </h2>
                <div
                    class="grid gap-2 sm:gap-3 xl:grid-cols-[minmax(0,1fr)_minmax(0,17rem)]"
                >
                    <ul
                        class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4"
                        aria-label="Money totals"
                        data-testid="sales-money-cards"
                    >
                        <li
                            v-for="card in moneyCards"
                            :key="card.label"
                            class="min-w-0 rounded-xl bg-card/70 p-3"
                        >
                            <p
                                class="text-lg font-semibold break-words tabular-nums sm:text-xl"
                            >
                                {{ card.value }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ card.label }}
                            </p>
                            <p
                                v-if="'note' in card && card.note"
                                class="text-xs text-muted-foreground"
                                data-testid="sales-card-note"
                            >
                                {{ card.note }}
                            </p>
                        </li>
                    </ul>
                    <ul
                        class="grid grid-cols-2 gap-2 sm:max-w-md sm:gap-3 xl:max-w-none"
                        aria-label="Line counts"
                        data-testid="sales-count-cards"
                    >
                        <li
                            v-for="card in countCards"
                            :key="card.label"
                            class="min-w-0 rounded-xl bg-card/70 px-3 py-2"
                        >
                            <p class="text-base font-semibold tabular-nums">
                                {{ card.value }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ card.label }}
                            </p>
                        </li>
                    </ul>
                </div>
                <p
                    v-if="anyIncomplete"
                    class="flex items-center gap-2 text-sm"
                    data-testid="sales-incomplete-line"
                >
                    <span
                        class="size-2 shrink-0 rounded-full bg-warning"
                        aria-hidden="true"
                    />
                    <span
                        >{{ s.incompleteMedicines }}
                        {{
                            s.incompleteMedicines === 1
                                ? 'medicine with cost not complete is'
                                : 'medicines with cost not complete are'
                        }}
                        left out of cost, profit and margin.</span
                    >
                </p>
            </div>
        </section>

        <div
            class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_300px] lg:items-start"
        >
            <section
                class="min-w-0 space-y-3 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                aria-labelledby="sales-top-heading"
            >
                <h2 id="sales-top-heading" class="text-[17px] font-semibold">
                    {{
                        report.medicineCount === 0
                            ? 'Top medicines'
                            : `Top ${Math.min(25, report.medicineCount)} medicines`
                    }}
                    by
                    {{
                        report.filters.rank === 'profit'
                            ? 'gross profit'
                            : 'sales'
                    }}
                </h2>

                <p
                    v-if="report.rows.length === 0"
                    class="hidden rounded-xl bg-card-quiet p-3 text-sm text-muted-foreground lg:block"
                    data-testid="sales-empty"
                >
                    No medicine was sold this month.
                </p>
                <div v-else class="hidden lg:block" data-testid="sales-table">
                    <OperationalTable
                        label="Top medicines"
                        :columns="9"
                        min-width="0px"
                    >
                        <template #head>
                            <tr>
                                <th scope="col" class="text-right">Rank</th>
                                <th scope="col">Medicine</th>
                                <th scope="col" class="text-right">Units</th>
                                <th scope="col" class="text-right">Sales</th>
                                <th scope="col" class="text-right">Cost</th>
                                <th scope="col" class="text-right">
                                    Gross profit
                                </th>
                                <th scope="col" class="text-right">Margin</th>
                                <th scope="col" class="text-right">
                                    Lines below cost
                                </th>
                                <th scope="col" class="text-right">
                                    Free lines
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="row in report.rows"
                                :key="row.id"
                                class="cursor-pointer hover:bg-muted/40"
                                :class="
                                    chosen?.id === row.id ? 'row-chosen' : ''
                                "
                                @click="
                                    openRow($event, () => (chosenId = row.id))
                                "
                            >
                                <td class="text-right tabular-nums">
                                    {{ row.rank }}
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        class="block text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        :class="
                                            chosen?.id === row.id
                                                ? 'font-semibold'
                                                : 'font-medium'
                                        "
                                        :aria-pressed="chosen?.id === row.id"
                                        @click="chosenId = row.id"
                                    >
                                        {{ row.medicine }}
                                    </button>
                                    <span
                                        v-if="row.packageLines > 0"
                                        class="ml-1.5 rounded-full bg-primary/10 px-2 py-px text-[11.5px] font-medium text-primary"
                                        data-testid="sales-package-pill"
                                        >Package</span
                                    >
                                    <span
                                        v-if="row.code"
                                        class="block font-mono text-xs text-muted-foreground"
                                        >{{ unbroken(row.code) }}</span
                                    >
                                </td>
                                <td class="text-right tabular-nums">
                                    <span
                                        v-for="u in row.units"
                                        :key="u.unit"
                                        class="block whitespace-nowrap"
                                        >{{ u.quantity }} {{ u.unit }}</span
                                    >
                                    <span
                                        v-if="row.units.length > 1"
                                        class="block text-xs text-muted-foreground"
                                        >mixed units</span
                                    >
                                </td>
                                <td
                                    class="text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ money(row.salesSen) }}
                                </td>
                                <template v-if="row.costComplete">
                                    <td
                                        class="text-right whitespace-nowrap tabular-nums"
                                    >
                                        {{
                                            withEstimate(
                                                money(row.costSen),
                                                row.estimate,
                                            )
                                        }}
                                    </td>
                                    <td
                                        class="text-right whitespace-nowrap tabular-nums"
                                    >
                                        {{ money(row.profitSen) }}
                                    </td>
                                    <td
                                        class="text-right whitespace-nowrap tabular-nums"
                                    >
                                        {{ percent(row.marginPercent) }}
                                    </td>
                                </template>
                                <td
                                    v-else
                                    colspan="3"
                                    class="text-right text-sm text-muted-foreground"
                                    :title="NOT_COMPLETE_REASON"
                                    :aria-label="NOT_COMPLETE_REASON"
                                    data-testid="sales-not-complete"
                                >
                                    {{ NOT_COMPLETE }}
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ count(row.belowLines) }}
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ count(row.freeLines) }}
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </div>

                <ul
                    class="space-y-2 lg:hidden"
                    aria-label="Top medicines"
                    data-testid="sales-cards"
                >
                    <li
                        v-if="report.rows.length === 0"
                        class="rounded-xl bg-card-quiet p-3 text-sm text-muted-foreground"
                    >
                        No medicine was sold this month.
                    </li>
                    <li
                        v-for="row in report.rows"
                        :key="row.id"
                        class="min-w-0 rounded-xl bg-card-quiet p-3"
                    >
                        <p class="font-medium">
                            <span class="tabular-nums">{{ row.rank }}.</span>
                            {{ row.medicine }}
                            <span
                                v-if="row.code"
                                class="font-mono text-xs text-muted-foreground"
                                >{{ unbroken(row.code) }}</span
                            >
                        </p>
                        <dl
                            class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-sm tabular-nums"
                        >
                            <dt class="text-muted-foreground">Sales</dt>
                            <dd class="text-right">
                                {{ money(row.salesSen) }}
                            </dd>
                            <template v-if="row.costComplete">
                                <dt class="text-muted-foreground">Cost</dt>
                                <dd class="text-right">
                                    {{
                                        withEstimate(
                                            money(row.costSen),
                                            row.estimate,
                                        )
                                    }}
                                </dd>
                                <dt class="text-muted-foreground">
                                    Gross profit
                                </dt>
                                <dd class="text-right">
                                    {{ money(row.profitSen) }}
                                </dd>
                                <dt class="text-muted-foreground">Margin</dt>
                                <dd class="text-right">
                                    {{ percent(row.marginPercent) }}
                                </dd>
                            </template>
                            <template v-else>
                                <dt class="text-muted-foreground">Cost</dt>
                                <dd
                                    class="text-right text-muted-foreground"
                                    :aria-label="NOT_COMPLETE_REASON"
                                >
                                    {{ NOT_COMPLETE }}
                                </dd>
                            </template>
                            <dt class="text-muted-foreground">Units</dt>
                            <dd class="text-right">
                                <span
                                    v-for="u in row.units"
                                    :key="u.unit"
                                    class="block"
                                    >{{ u.quantity }} {{ u.unit }}</span
                                >
                                <span
                                    v-if="row.units.length > 1"
                                    class="block text-xs text-muted-foreground"
                                    >mixed units</span
                                >
                            </dd>
                            <template v-if="row.belowLines > 0">
                                <dt class="text-muted-foreground">
                                    Lines below cost
                                </dt>
                                <dd class="text-right">{{ row.belowLines }}</dd>
                            </template>
                            <template v-if="row.freeLines > 0">
                                <dt class="text-muted-foreground">
                                    Free lines
                                </dt>
                                <dd class="text-right">{{ row.freeLines }}</dd>
                            </template>
                        </dl>
                        <p
                            v-if="!row.costComplete"
                            class="mt-2 text-xs text-muted-foreground"
                        >
                            {{ NOT_COMPLETE_REASON }}
                        </p>
                    </li>
                </ul>

                <p
                    v-if="report.rows.some((r) => !r.costComplete)"
                    class="text-xs text-muted-foreground"
                    data-testid="sales-not-complete-note"
                >
                    {{ NOT_COMPLETE_REASON }}
                </p>
                <p
                    v-if="report.medicineCount > 0"
                    class="text-sm text-muted-foreground"
                    data-testid="sales-showing"
                >
                    Showing the top {{ report.rows.length }} of
                    {{ report.medicineCount }}
                    {{ report.medicineCount === 1 ? 'medicine' : 'medicines' }}
                    sold this month.
                </p>
            </section>

            <div class="grid min-w-0 gap-4">
                <section
                    v-if="chosen"
                    class="hidden min-w-0 gap-3 rounded-2xl bg-card p-4 shadow-card lg:grid dark:ring-1 dark:ring-white/5"
                    aria-label="Chosen medicine"
                    data-testid="sales-chosen"
                >
                    <div>
                        <p class="text-xs text-muted-foreground tabular-nums">
                            Rank {{ chosen.rank }}
                        </p>
                        <h2 class="text-[15px] font-semibold break-words">
                            {{ chosen.medicine }}
                        </h2>
                        <p
                            v-if="chosen.code"
                            class="font-mono text-xs text-muted-foreground"
                        >
                            {{ unbroken(chosen.code) }}
                        </p>
                    </div>
                    <dl class="grid grid-cols-2 gap-2 tabular-nums">
                        <div class="rounded-xl bg-card-quiet px-3 py-2">
                            <dd class="text-base font-semibold">
                                {{ money(chosen.salesSen) }}
                            </dd>
                            <dt class="text-xs text-muted-foreground">Sales</dt>
                        </div>
                        <div class="rounded-xl bg-card-quiet px-3 py-2">
                            <dd
                                v-for="u in chosen.units"
                                :key="u.unit"
                                class="text-base font-semibold"
                            >
                                {{ u.quantity }}
                                <span class="text-xs font-normal">{{
                                    u.unit
                                }}</span>
                            </dd>
                            <dt class="text-xs text-muted-foreground">Units</dt>
                        </div>
                        <template v-if="chosen.costComplete">
                            <div class="rounded-xl bg-card-quiet px-3 py-2">
                                <dd class="text-base font-semibold">
                                    {{
                                        withEstimate(
                                            money(chosen.costSen),
                                            chosen.estimate,
                                        )
                                    }}
                                </dd>
                                <dt class="text-xs text-muted-foreground">
                                    Cost
                                </dt>
                            </div>
                            <div class="rounded-xl bg-card-quiet px-3 py-2">
                                <dd class="text-base font-semibold">
                                    {{ money(chosen.profitSen) }}
                                </dd>
                                <dt class="text-xs text-muted-foreground">
                                    Gross profit ·
                                    {{ percent(chosen.marginPercent) }}
                                </dt>
                            </div>
                        </template>
                    </dl>
                    <div class="space-y-1.5" data-testid="sales-split-bar">
                        <div
                            class="flex h-2 overflow-hidden rounded-full bg-card-quiet"
                            aria-hidden="true"
                        >
                            <span
                                class="bg-[#006ae0]"
                                :style="{
                                    width: `${share(chosen.selfPaySen, chosen.salesSen)}%`,
                                }"
                            />
                            <span
                                class="bg-[#1c1c1e] dark:bg-white/70"
                                :style="{
                                    width: `${share(chosen.panelSen, chosen.salesSen)}%`,
                                }"
                            />
                        </div>
                        <p
                            class="text-[12.5px] text-muted-foreground tabular-nums"
                        >
                            <span class="text-[#006ae0]">●</span> Self-pay
                            {{ money(chosen.selfPaySen) }} ·
                            <span>●</span> Panel {{ money(chosen.panelSen) }}
                        </p>
                    </div>
                    <p
                        v-for="a in aboveFor(chosen.id)"
                        :key="a.panel"
                        class="rounded-xl bg-destructive/10 px-3 py-2 text-[12.5px] text-destructive tabular-nums"
                    >
                        Our cost {{ money(a.unitCostSen) }} a {{ a.unit }} is
                        above {{ a.panel }}'s limit of {{ money(a.limitSen) }}.
                    </p>
                    <p
                        v-if="!chosen.costComplete"
                        class="text-[12.5px] text-muted-foreground"
                    >
                        {{ NOT_COMPLETE_REASON }}
                    </p>
                    <p class="text-[12.5px] text-muted-foreground tabular-nums">
                        Lines below cost: {{ count(chosen.belowLines)
                        }}<template v-if="chosen.belowLines > 0">
                            · short by
                            {{ money(chosen.shortfallSen) }}</template
                        >
                        · Free lines: {{ count(chosen.freeLines) }}
                    </p>
                    <p
                        v-if="chosen.packageLines > 0"
                        class="rounded-xl bg-primary/10 px-3 py-2 text-[12.5px] text-primary"
                        data-testid="sales-package-note"
                    >
                        {{ count(chosen.packageLines) }} sold in a package,
                        counted at their share of the package price.
                    </p>
                </section>
                <section
                    class="min-w-0 space-y-3 rounded-2xl bg-[#1c1c1e] p-4 text-white sm:p-5"
                    aria-labelledby="sales-limit-heading"
                    data-testid="sales-above-limit"
                >
                    <h2
                        id="sales-limit-heading"
                        class="text-[17px] font-semibold"
                    >
                        Cost above a Panel's limit
                    </h2>
                    <p
                        v-if="report.aboveLimitTotal === 0"
                        class="rounded-xl bg-white/10 p-3 text-sm text-white/70"
                    >
                        No medicine sold this month costs more than a Panel pays
                        for it.
                    </p>
                    <ul v-else class="space-y-2">
                        <li
                            v-for="a in report.aboveLimit"
                            :key="`${a.id}-${a.panel}`"
                            class="flex items-start justify-between gap-3 rounded-xl bg-white/10 px-3 py-2"
                        >
                            <span class="min-w-0">
                                <span class="block font-medium break-words">{{
                                    a.medicine
                                }}</span>
                                <span class="block text-xs text-white/60"
                                    >{{ a.panel }} pays up to
                                    {{ money(a.limitSen) }} a {{ a.unit }}</span
                                >
                            </span>
                            <span
                                class="shrink-0 text-right text-sm font-semibold whitespace-nowrap text-[#ff6961] tabular-nums"
                                >Cost {{ money(a.unitCostSen) }}</span
                            >
                        </li>
                    </ul>
                    <p
                        v-if="report.aboveLimitTotal > report.aboveLimit.length"
                        class="text-xs text-white/60"
                    >
                        Showing {{ report.aboveLimit.length }} of
                        {{ report.aboveLimitTotal }}, largest gap first.
                    </p>
                </section>
                <section
                    class="min-w-0 space-y-3 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                    aria-labelledby="sales-below-heading"
                >
                    <h2
                        id="sales-below-heading"
                        class="text-[17px] font-semibold"
                    >
                        Sold below cost
                    </h2>
                    <p
                        v-if="report.below.total === 0"
                        class="rounded-xl bg-card-quiet p-3 text-sm text-muted-foreground"
                        data-testid="sales-below-empty"
                    >
                        No medicine was sold below cost this month.
                    </p>
                    <template v-else>
                        <div
                            class="hidden lg:block"
                            data-testid="sales-below-table"
                        >
                            <OperationalTable
                                label="Medicines sold below cost"
                                :columns="3"
                                min-width="0px"
                            >
                                <template #head>
                                    <tr>
                                        <th scope="col">Medicine</th>
                                        <th scope="col" class="text-right">
                                            Lines below cost
                                        </th>
                                        <th scope="col" class="text-right">
                                            Shortfall
                                        </th>
                                    </tr>
                                </template>
                                <template #body>
                                    <tr
                                        v-for="row in report.below.rows"
                                        :key="row.id"
                                    >
                                        <td>
                                            <span class="block font-medium">{{
                                                row.medicine
                                            }}</span>
                                            <span
                                                v-if="row.code"
                                                class="block font-mono text-xs text-muted-foreground"
                                                >{{ unbroken(row.code) }}</span
                                            >
                                        </td>
                                        <td class="text-right tabular-nums">
                                            {{ row.belowLines }}
                                        </td>
                                        <td
                                            class="text-right whitespace-nowrap tabular-nums"
                                        >
                                            {{ money(row.shortfallSen) }}
                                        </td>
                                    </tr>
                                </template>
                            </OperationalTable>
                        </div>
                        <ul
                            class="space-y-2 lg:hidden"
                            aria-label="Medicines sold below cost"
                            data-testid="sales-below-cards"
                        >
                            <li
                                v-for="row in report.below.rows"
                                :key="row.id"
                                class="min-w-0 rounded-xl bg-card-quiet p-3"
                            >
                                <p class="font-medium">
                                    {{ row.medicine }}
                                    <span
                                        v-if="row.code"
                                        class="font-mono text-xs text-muted-foreground"
                                        >{{ unbroken(row.code) }}</span
                                    >
                                </p>
                                <dl
                                    class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-sm tabular-nums"
                                >
                                    <dt class="text-muted-foreground">
                                        Lines below cost
                                    </dt>
                                    <dd class="text-right">
                                        {{ row.belowLines }}
                                    </dd>
                                    <dt class="text-muted-foreground">
                                        Shortfall
                                    </dt>
                                    <dd class="text-right">
                                        {{ money(row.shortfallSen) }}
                                    </dd>
                                </dl>
                            </li>
                        </ul>
                        <CompactPagination
                            v-if="report.below.lastPage > 1"
                            :current-page="report.below.page"
                            :last-page="report.below.lastPage"
                            :total="report.below.total"
                            @change="belowPage"
                        />
                    </template>
                </section>
            </div>
        </div>

        <details
            class="group rounded-lg border bg-card"
            data-testid="sales-how"
        >
            <summary
                class="flex min-h-11 cursor-pointer list-none items-center px-3 text-sm font-medium focus-visible:rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
            >
                How this page counts
            </summary>
            <ul
                class="list-disc space-y-1 px-8 pb-3 text-sm text-muted-foreground"
            >
                <li>
                    Sales are the medicine lines of invoices finalised in the
                    month, at each branch's own time. Invoice discounts and
                    surcharges are not split across lines, so lines show their
                    full price.
                </li>
                <li>
                    Units and cost come from what was dispensed for those lines.
                    Cost is the average cost at which that stock left, so a sale
                    and its cost stay together.
                </li>
                <li>
                    "(estimate)" means part of the cost comes from a purchase
                    order's estimated price, not a supplier receipt.
                </li>
                <li>
                    "Cost not complete" means some stock sold has no cost
                    recorded. Those medicines are left out of the cost, profit
                    and margin totals (their sales still count); margin is
                    profit divided by the sales of the other medicines.
                </li>
                <li>
                    A line charged RM 0.00 is a free line, not a sale below
                    cost. Its cost still counts in the cost and profit totals.
                </li>
                <li>
                    Each row's profit is rounded on its own and the totals are
                    rounded once, so rows can add up to a few sen different from
                    the totals.
                </li>
                <li>
                    Medicine returned after dispensing is not taken off, and
                    treatment-room use is not a sale.
                </li>
                <li>
                    Stock value and cost counts cost by the day stock was
                    dispensed, so near the end of a month the two pages can
                    differ slightly.
                </li>
                <li>
                    A month changes later if one of its invoices is voided.
                    Generated {{ report.generatedAt }}.
                </li>
            </ul>
        </details>
    </main>
</template>
