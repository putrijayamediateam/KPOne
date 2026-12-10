<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import ReportNav from '@/components/reports/ReportNav.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { OperationalSelect } from '@/components/ui/select';
import { openRow } from '@/composables/useRowLink';

type Row = {
    invoiceNumber: string;
    // A link to the invoice only for someone who can already open it; otherwise null and the number is plain text.
    invoiceUrl: string | null;
    visitNumber: string;
    visitDate: string;
    visitTime: string;
    patientName: string;
    memberReference: string;
    panelName: string;
    doctorName: string;
    visitType: string;
    invoiceTotalSen: number;
    panelAmountSen: number;
    panelAdjustmentSen: number;
    claimNo: string;
    claimStatus: string;
};

const props = defineProps<{
    branch: { id: number; name: string };
    filters: {
        from: string;
        to: string;
        timeFrom: string;
        timeTo: string;
        panel: string;
        doctor: string;
        visitType: string;
        treatment: string;
    };
    panels: string[];
    can: {
        clinicalFilters: boolean;
        recordRemittances?: boolean;
        reversePayments?: boolean;
    };
    maxRows: number;
    downloadUrl: string | null;
    ready: boolean;
    rows: Row[];
    total: number;
    // Sums for the whole result (every page), as integer sen, from the server.
    totals: {
        invoiceTotalSen: number;
        panelAmountSen: number;
        panelAdjustmentSen: number;
    };
    // The person's own recent downloads at this branch (filters and row count only), from the audit trail.
    downloads: {
        panel: string;
        from: string;
        to: string;
        rowCount: number;
        at: string;
    }[];
    currentPage: number;
    lastPage: number;
    truncated: boolean;
}>();

const form = reactive({ ...props.filters });
const myr = (sen: number) =>
    `RM ${(sen / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const adjustment = (sen: number) =>
    sen === 0 ? myr(0) : `${sen > 0 ? '+' : '−'}${myr(Math.abs(sen))}`;
// DD-98 (Daniel): "PCL-00000001 · Paid", not a bare "Paid · 1". Display only;
// the payload and the CSV keep the plain claim id.
const claimLabel = (row: Row) =>
    row.claimNo
        ? `PCL-${row.claimNo.padStart(8, '0')} · ${row.claimStatus}`
        : row.claimStatus;
const panelOptions = computed(() =>
    props.panels.map((name) => ({ value: name, label: name })),
);
const visitTypeOptions = [
    { value: '', label: 'All' },
    { value: 'consultation', label: 'Consultation' },
    { value: 'otc', label: 'OTC' },
];

// Page review 111 (owner, 9 Dec 2026): opened from Reports (?via=reports), the page shows the Reports tabs; otherwise
// the Panel claims tabs. Never both. `via` rides along on every visit from here; the server ignores it.
const inertiaPage = usePage();
const viaReports = computed(
    () =>
        new URLSearchParams(inertiaPage.url.split('?')[1] ?? '').get('via') ===
        'reports',
);
const query = (page = 1) => ({
    via: viaReports.value ? 'reports' : undefined,
    from: form.from || undefined,
    to: form.to || undefined,
    time_from: form.timeFrom || undefined,
    time_to: form.timeTo || undefined,
    panel: form.panel || undefined,
    doctor: form.doctor || undefined,
    visit_type: form.visitType || undefined,
    treatment: props.can.clinicalFilters
        ? form.treatment || undefined
        : undefined,
    page: page > 1 ? page : undefined,
});
const search = (page = 1) =>
    router.get('/panel-invoices', query(page), {
        preserveScroll: true,
        preserveState: true,
    });
const reset = () => {
    Object.assign(form, {
        from: '',
        to: '',
        timeFrom: '',
        timeTo: '',
        panel: '',
        doctor: '',
        visitType: '',
        treatment: '',
    });
    router.get('/panel-invoices', viaReports.value ? { via: 'reports' } : {});
};
const canDownload = computed(() => props.ready && props.total > 0);
// Page review 111 (owner, 8 Dec 2026): Panel and dates stay on one line; the other filters fold under More filters,
// open when one of them is set.
const moreOpen = ref(
    [
        props.filters.timeFrom,
        props.filters.timeTo,
        props.filters.doctor,
        props.filters.visitType,
        props.filters.treatment,
    ].some(Boolean),
);
// The applied date range as "1 Dec 2026"; the filter values are plain YYYY-MM-DD dates.
const dayLabel = (value: string) =>
    value
        ? new Date(`${value}T00:00:00Z`).toLocaleDateString('en-GB', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
              timeZone: 'UTC',
          })
        : '';
</script>

<template>
    <Head title="Panel invoices" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <!-- Same header as the hub the page was opened from, so its tab bar stays in one place. -->
        <template v-if="viaReports">
            <header>
                <h1
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Reports
                </h1>
                <p class="mt-0.5 text-[13px] text-muted-foreground">
                    {{ branch.name }}
                </p>
            </header>
            <ReportNav />
        </template>
        <template v-else>
            <header>
                <h1
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Panel claims
                </h1>
                <p class="mt-0.5 text-[13px] text-muted-foreground">
                    {{ branch.name }}
                </p>
            </header>
            <PanelHubTabs hub="claims" current="invoices" />
        </template>

        <form
            class="grid grid-cols-1 gap-3 rounded-2xl bg-card p-4 shadow-card md:grid-cols-4"
            data-testid="panel-invoice-filters"
            @submit.prevent="search()"
        >
            <label
                class="grid min-w-0 gap-1 text-[13px] font-medium md:col-span-2"
            >
                Panel
                <OperationalSelect
                    v-model="form.panel"
                    :options="panelOptions"
                    label="Panel"
                    placeholder="Select a Panel"
                    trigger-class="h-9 w-full min-w-0"
                />
            </label>
            <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                Visit date from
                <DateField v-model="form.from" :echo="false" />
            </label>
            <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                Visit date to
                <DateField v-model="form.to" :echo="false" />
            </label>
            <div class="flex flex-wrap items-end gap-2 md:col-span-4">
                <Button
                    type="button"
                    variant="outline"
                    :aria-expanded="moreOpen"
                    aria-controls="panel-invoice-more"
                    @click="moreOpen = !moreOpen"
                    >More filters<ChevronDown
                        class="size-4 transition-transform"
                        :class="moreOpen ? 'rotate-180' : ''"
                        aria-hidden="true"
                /></Button>
                <Button
                    type="submit"
                    class="rounded-full px-[22px] font-semibold"
                    >Show invoices</Button
                >
            </div>
            <div
                v-show="moreOpen"
                id="panel-invoice-more"
                class="grid grid-cols-1 gap-3 border-t border-border/60 pt-3 sm:grid-cols-2 md:col-span-4 lg:grid-cols-5"
            >
                <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                    Time from
                    <Input v-model="form.timeFrom" type="time" />
                </label>
                <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                    Time to
                    <Input v-model="form.timeTo" type="time" />
                </label>
                <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                    Doctor
                    <Input v-model="form.doctor" maxlength="100" />
                </label>
                <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                    Visit type
                    <OperationalSelect
                        v-model="form.visitType"
                        :options="visitTypeOptions"
                        label="Visit type"
                        placeholder="All"
                        trigger-class="h-9 w-full min-w-0"
                    />
                </label>
                <label
                    v-if="can.clinicalFilters"
                    class="grid min-w-0 gap-1 text-[13px] font-medium"
                >
                    Treatment
                    <Input v-model="form.treatment" maxlength="100" />
                </label>
                <div class="flex items-end sm:col-span-2 lg:col-span-5">
                    <Button type="button" variant="ghost" @click="reset">
                        Reset filters
                    </Button>
                </div>
            </div>
        </form>

        <div
            v-if="!ready"
            class="rounded-2xl bg-card p-10 text-center shadow-card dark:ring-1 dark:ring-white/5"
            data-testid="panel-invoices-empty"
        >
            <p class="font-medium">
                Apply a date range and a Panel to display data
            </p>
            <p class="text-sm text-muted-foreground">
                Use the filters above, then press Show invoices.
            </p>
        </div>
        <template v-else>
            <!-- Page review 111, layout C (owner, 8 Dec 2026): the blue card names what is shown and holds the four
                 figures for the whole result and the download. -->
            <section
                aria-label="Panel invoice figures"
                data-testid="panel-invoice-hero"
                class="grid gap-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))]"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2
                            class="text-[17px] font-semibold tracking-[-0.01em] wrap-anywhere"
                        >
                            {{ filters.panel }}
                        </h2>
                        <p class="text-[13px] text-muted-foreground">
                            <template v-if="filters.from || filters.to"
                                >{{ dayLabel(filters.from) }} to
                                {{ dayLabel(filters.to) }} ·
                            </template>
                            Invoices billed to a Panel at this branch.
                        </p>
                    </div>
                    <div>
                        <Button
                            v-if="canDownload && downloadUrl"
                            as-child
                            variant="outline"
                        >
                            <a :href="downloadUrl" download>Download CSV</a>
                        </Button>
                        <Button v-else type="button" variant="outline" disabled
                            >Download CSV</Button
                        >
                    </div>
                </div>
                <dl
                    class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                    data-testid="panel-invoice-summary"
                >
                    <div
                        class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                    >
                        <dt class="text-xs text-muted-foreground">Invoices</dt>
                        <dd class="text-base font-semibold tabular-nums">
                            {{ total.toLocaleString() }}
                        </dd>
                    </div>
                    <div
                        class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Invoice total
                        </dt>
                        <dd
                            class="text-base font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ myr(totals.invoiceTotalSen) }}
                        </dd>
                    </div>
                    <div
                        class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Panel amount
                        </dt>
                        <dd
                            class="text-base font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ myr(totals.panelAmountSen) }}
                        </dd>
                    </div>
                    <div
                        class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                    >
                        <dt class="text-xs text-muted-foreground">
                            Panel adjustment (included in Panel amount)
                        </dt>
                        <dd
                            class="text-base font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ adjustment(totals.panelAdjustmentSen) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                aria-labelledby="panel-invoice-list-heading"
                class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            >
                <h2
                    id="panel-invoice-list-heading"
                    class="text-[15px] font-semibold"
                >
                    Panel invoices
                </h2>
                <p
                    v-if="truncated"
                    class="rounded-xl bg-warning-wash px-3 py-2 text-sm text-warning"
                >
                    Only the first {{ maxRows.toLocaleString() }} invoices are
                    shown and downloaded. Narrow the date range to see the rest.
                </p>
                <p
                    v-if="rows.length === 0"
                    class="rounded-xl bg-muted/60 p-6 text-center text-sm text-muted-foreground"
                >
                    No invoices match these filters.
                </p>
                <ul
                    v-else
                    class="grid gap-3 md:grid-cols-2 lg:hidden"
                    data-testid="panel-invoice-cards"
                >
                    <li
                        v-for="row in rows"
                        :key="row.invoiceNumber"
                        class="min-w-0 rounded-2xl bg-muted/50 p-4 text-sm"
                        :class="
                            row.invoiceUrl && 'cursor-pointer hover:bg-muted/70'
                        "
                        @click="openRow($event, row.invoiceUrl)"
                    >
                        <div
                            class="flex min-w-0 items-start justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <p class="font-medium wrap-anywhere">
                                    {{ row.patientName }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ row.visitDate }} ·
                                    {{ row.visitTime }}
                                </p>
                            </div>
                            <Link
                                v-if="row.invoiceUrl"
                                :href="row.invoiceUrl"
                                class="shrink-0 font-mono text-xs text-link underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >{{ row.invoiceNumber }}</Link
                            ><span v-else class="shrink-0 font-mono text-xs">{{
                                row.invoiceNumber
                            }}</span>
                        </div>
                        <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2">
                            <div class="min-w-0">
                                <dt class="text-xs text-muted-foreground">
                                    Member reference
                                </dt>
                                <dd class="wrap-anywhere">
                                    {{ row.memberReference || 'N/A' }}
                                </dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-xs text-muted-foreground">
                                    Visit
                                </dt>
                                <dd class="wrap-anywhere">
                                    {{ row.visitNumber }} ·
                                    {{ row.visitType }}
                                </dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-xs text-muted-foreground">
                                    Doctor
                                </dt>
                                <dd class="wrap-anywhere">
                                    {{ row.doctorName || '—' }}
                                </dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-xs text-muted-foreground">
                                    Claim
                                </dt>
                                <dd class="wrap-anywhere">
                                    {{ claimLabel(row) }}
                                </dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-xs text-muted-foreground">
                                    Invoice total
                                </dt>
                                <dd class="tabular-nums">
                                    {{ myr(row.invoiceTotalSen) }}
                                </dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-xs text-muted-foreground">
                                    Panel amount
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{ myr(row.panelAmountSen) }}
                                </dd>
                            </div>
                            <div class="col-span-2 min-w-0">
                                <dt class="text-xs text-muted-foreground">
                                    Panel adjustment (included in Panel amount)
                                </dt>
                                <dd class="tabular-nums">
                                    {{ adjustment(row.panelAdjustmentSen) }}
                                </dd>
                            </div>
                        </dl>
                    </li>
                </ul>
                <div
                    v-if="rows.length > 0"
                    class="hidden overflow-x-auto rounded-xl border bg-card lg:block"
                >
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr
                                class="border-b border-border/60 text-xs text-muted-foreground"
                            >
                                <th class="p-3 font-medium">Invoice · visit</th>
                                <th class="p-3 font-medium">Patient</th>
                                <th class="p-3 font-medium">Doctor · type</th>
                                <th class="p-3 text-right font-medium">
                                    Invoice total
                                </th>
                                <th class="p-3 text-right font-medium">
                                    Panel amount
                                </th>
                                <th
                                    class="p-3 text-right font-medium"
                                    title="Panel adjustment (included in Panel amount)"
                                >
                                    Adjustment
                                </th>
                                <th class="p-3 font-medium">Claim</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in rows"
                                :key="row.invoiceNumber"
                                class="border-b border-border/60 last:border-0"
                                :class="
                                    row.invoiceUrl &&
                                    'cursor-pointer hover:bg-muted/40'
                                "
                                @click="openRow($event, row.invoiceUrl)"
                            >
                                <td class="p-3">
                                    <Link
                                        v-if="row.invoiceUrl"
                                        :href="row.invoiceUrl"
                                        class="font-mono text-xs whitespace-nowrap text-link underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        >{{ row.invoiceNumber }}</Link
                                    ><span
                                        v-else
                                        class="font-mono text-xs whitespace-nowrap"
                                        >{{ row.invoiceNumber }}</span
                                    >
                                    <div class="text-xs text-muted-foreground">
                                        {{ row.visitDate }} ·
                                        {{ row.visitTime }} ·
                                        {{ row.visitNumber }}
                                    </div>
                                </td>
                                <td class="p-3">
                                    <span class="wrap-anywhere">{{
                                        row.patientName
                                    }}</span>
                                    <div
                                        class="text-xs wrap-anywhere text-muted-foreground"
                                    >
                                        {{ row.memberReference || 'N/A' }}
                                    </div>
                                </td>
                                <td class="p-3">
                                    {{ row.doctorName || '—' }}
                                    <div class="text-xs text-muted-foreground">
                                        {{ row.visitType }}
                                    </div>
                                </td>
                                <td
                                    class="p-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(row.invoiceTotalSen) }}
                                </td>
                                <td
                                    class="p-3 text-right font-medium whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(row.panelAmountSen) }}
                                </td>
                                <td
                                    class="p-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{
                                        row.panelAdjustmentSen === 0
                                            ? myr(0)
                                            : `${row.panelAdjustmentSen > 0 ? '+' : '−'}${myr(Math.abs(row.panelAdjustmentSen))}`
                                    }}
                                </td>
                                <td class="p-3">{{ claimLabel(row) }}</td>
                            </tr>
                        </tbody>
                        <tfoot
                            class="border-t-2 bg-card-quiet font-semibold"
                            data-testid="panel-invoice-total-row"
                        >
                            <tr>
                                <td colspan="3" class="p-3">Total</td>
                                <td
                                    class="p-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(totals.invoiceTotalSen) }}
                                </td>
                                <td
                                    class="p-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(totals.panelAmountSen) }}
                                </td>
                                <td
                                    class="p-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ adjustment(totals.panelAdjustmentSen) }}
                                </td>
                                <td class="p-3"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="flex items-center justify-between text-sm">
                    <span class="text-muted-foreground">
                        {{ total.toLocaleString() }} invoice{{
                            total === 1 ? '' : 's'
                        }}
                    </span>
                    <div v-if="lastPage > 1" class="flex items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            :disabled="currentPage <= 1"
                            @click="search(currentPage - 1)"
                        >
                            Previous
                        </Button>
                        <span>{{ currentPage }} / {{ lastPage }}</span>
                        <Button
                            variant="outline"
                            size="sm"
                            :disabled="currentPage >= lastPage"
                            @click="search(currentPage + 1)"
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </section>
        </template>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <section
                class="space-y-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                data-testid="panel-invoice-downloads"
            >
                <h2 class="text-[15px] font-semibold">Your downloads</h2>
                <p
                    v-if="downloads.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No downloads yet.
                </p>
                <ul v-else class="divide-y divide-border/60 text-sm">
                    <li
                        v-for="(download, i) in downloads"
                        :key="i"
                        class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2 first:pt-0 last:pb-0"
                    >
                        <span class="min-w-0 font-medium wrap-anywhere">
                            {{ download.panel }} · {{ download.from }} to
                            {{ download.to }}
                        </span>
                        <span class="text-muted-foreground tabular-nums">
                            {{ download.rowCount.toLocaleString() }}
                            invoice{{ download.rowCount === 1 ? '' : 's' }} ·
                            {{ download.at }}
                        </span>
                    </li>
                </ul>
            </section>
            <details
                class="group rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                data-testid="panel-invoice-about"
            >
                <summary
                    class="flex min-h-6 cursor-pointer list-none items-center justify-between gap-2 text-[15px] font-semibold"
                >
                    About this list
                    <ChevronDown
                        class="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                        aria-hidden="true"
                    />
                </summary>
                <dl class="mt-3 space-y-2 text-sm">
                    <div>
                        <dt class="inline font-semibold">Invoices:</dt>
                        <dd class="inline text-muted-foreground">
                            Finalised invoices with an approved Panel share, one
                            row each.
                        </dd>
                    </div>
                    <div>
                        <dt class="inline font-semibold">Panel amount:</dt>
                        <dd class="inline text-muted-foreground">
                            The approved Panel share. A Panel adjustment is
                            shown separately and is already included in the
                            Panel amount.
                        </dd>
                    </div>
                    <div>
                        <dt class="inline font-semibold">Download:</dt>
                        <dd class="inline text-muted-foreground">
                            The CSV uses the same filters and holds up to
                            {{ maxRows.toLocaleString() }} invoices.
                        </dd>
                    </div>
                    <div>
                        <dt class="inline font-semibold">Recorded:</dt>
                        <dd class="inline text-muted-foreground">
                            Each download is recorded with its filters and row
                            count only. Up to 10 a minute.
                        </dd>
                    </div>
                </dl>
            </details>
        </div>
    </main>
</template>
