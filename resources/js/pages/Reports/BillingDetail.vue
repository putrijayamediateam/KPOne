<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import {
    PopoverRoot,
    PopoverTrigger,
    PopoverPortal,
    PopoverContent,
} from 'reka-ui';
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import MultiSelectFilterChip from '@/components/reports/MultiSelectFilterChip.vue';
import ReportNav from '@/components/reports/ReportNav.vue';
import ScrollFade from '@/components/reports/ScrollFade.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/presentation';

type Method = { id: number; code: string; name: string; amountSen: number };
type Filters = {
    expected_branch_id: number;
    from: string;
    to: string;
    time_from: string;
    time_to: string;
    doctors: string[];
    methods: string[];
    visit_types: string[];
    page: number;
};
type Row = {
    number: number;
    finalizedAt: string;
    patientNumber: string;
    patientName: string;
    visitNumber: string;
    invoiceNumber: string;
    netSen: number;
    receivedSen: number;
    panelSen: number;
    panelAdjustmentSen: number;
    deferredSen: number;
    dueSen: number;
    methods: Method[];
};
type Result = {
    generatedAt: string;
    count: number;
    page: number;
    pages: number;
    totals: Record<string, number>;
    methods: Method[];
    rows: Row[];
};
type Payload = {
    branch: { id: number; name: string; timezone: string };
    options: Record<
        'doctors' | 'methods' | 'visit_types',
        { value: string; label: string }[]
    >;
    filters: Filters;
    canExport: boolean;
    basis: string;
    result: Result | null;
};
const props = defineProps<Payload>();
defineOptions({
    layout: {
        wide: true,
        breadcrumbs: [
            { title: 'Clinic Management', href: '/clinic-management' },
            { title: 'Invoice Detail Report', href: '/reports/billing-detail' },
        ],
    },
});
const page = usePage();
const clone = <T,>(value: T): T => JSON.parse(JSON.stringify(value));
const draft = ref(clone(props.filters));
const applied = ref(clone(props.filters));
const data = ref<Result | null>(null);
const error = ref('');
const busy = ref(false);
const pending = ref<Record<string, boolean>>({});
const timeOpen = ref(false);
const times = ref({ from: props.filters.time_from, to: props.filters.time_to });
const alive = ref(true);
let request: AbortController | null = null;
const dirty = computed(
    () =>
        JSON.stringify({ ...draft.value, page: 1 }) !==
            JSON.stringify({ ...applied.value, page: 1 }) ||
        Object.values(pending.value).some(Boolean) ||
        (timeOpen.value &&
            (times.value.from !== draft.value.time_from ||
                times.value.to !== draft.value.time_to)),
);
// Static wording from what KPOne already documents for this report (no server change).
const PRIVACY_RULES = [
    'No identity-document number is shown.',
    'Each page and each download is recorded before rows show.',
    'One branch and up to 31 dates per run.',
    'A download over 5,000 rows is refused, never cut.',
];
const columns = [
    { key: 'netSen', label: 'Net invoice' },
    { key: 'receivedSen', label: 'Net patient receipts' },
    { key: 'panelSen', label: 'Approved Panel' },
    {
        key: 'panelAdjustmentSen',
        label: 'Panel adjustment (included in Approved Panel)',
    },
    { key: 'deferredSen', label: 'Pay-later outstanding' },
    { key: 'dueSen', label: 'Due now' },
] as const;
const money = (sen: number) =>
    `${sen < 0 ? '-' : ''}${Math.floor(Math.abs(sen) / 100)}.${String(Math.abs(sen) % 100).padStart(2, '0')}`;
// PCA-3 (Daniel): the Panel adjustment reads as one signed form everywhere: + or a real minus, zero plain.
const shown = (key: string, sen: number) =>
    key !== 'panelAdjustmentSen' || sen === 0
        ? money(sen)
        : `${sen > 0 ? '+' : '−'}${money(Math.abs(sen))}`;
const headers = () => ({
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-CSRF-TOKEN':
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? '',
});
function clear() {
    request?.abort();
    data.value = null;
    error.value = '';
    pending.value = {};
    timeOpen.value = false;
    busy.value = false;
    draft.value = clone(props.filters);
    applied.value = clone(props.filters);
    times.value = { from: props.filters.time_from, to: props.filters.time_to };
}
watch(() => props.branch.id, clear);
watch(() => page.props.branchContext?.active?.id, clear);
onBeforeUnmount(() => {
    alive.value = false;
    request?.abort();
    data.value = null;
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
    const filters = {
        ...clone(download || targetPage !== 1 ? applied.value : draft.value),
        page: targetPage,
    };

    try {
        const response = await fetch(
            `/reports/billing-detail/${download ? 'download' : 'run'}`,
            {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: headers(),
                body: JSON.stringify(filters),
                signal: request.signal,
            },
        );

        if (!alive.value || branchId !== props.branch.id) {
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

            if (!alive.value || branchId !== props.branch.id) {
                return;
            }

            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `billing-detail_${filters.from}_${filters.to}.csv`;
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        } else {
            const payload: Payload = await response.json();

            if (!alive.value || branchId !== props.branch.id) {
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
            branchId === props.branch.id
        ) {
            error.value = reason.message;

            if (!download) {
                data.value = null;
            }
        }
    } finally {
        if (alive.value && branchId === props.branch.id) {
            busy.value = false;
        }
    }
}
function applySelection(
    key: 'doctors' | 'methods' | 'visit_types',
    value: string[],
) {
    draft.value[key] = value;

    if (data.value) {
        void perform();
    }
}
function applyTime() {
    draft.value.time_from = times.value.from;
    draft.value.time_to = times.value.to;
    timeOpen.value = false;

    if (data.value) {
        void perform();
    }
}
</script>
<template>
    <Head title="Invoice Detail Report" />
    <div class="kp-page-report flex min-w-0 flex-1 flex-col">
        <header
            class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-foreground/5 bg-background/80 px-5 py-3.5 backdrop-blur lg:px-7"
        >
            <div class="text-[13px] text-muted-foreground">Reports</div>
            <span aria-hidden="true" class="text-muted-foreground/60">/</span>
            <div class="text-[13px] font-semibold">Invoice Detail Report</div>
            <span
                class="w-full text-[12.5px] text-muted-foreground sm:ml-auto sm:w-auto"
                >{{ `${branch.name} · ${branch.timezone} · MYR` }}</span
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
                    <div class="flex flex-wrap items-end gap-3">
                        <label
                            class="grid min-w-0 flex-[1_1_150px] gap-1 text-[12px] font-medium text-muted-foreground max-sm:flex-[1_1_100%]"
                            >From<DateField
                                v-model="draft.from"
                                :disabled="busy"
                                :echo="false" /></label
                        ><label
                            class="grid min-w-0 flex-[1_1_150px] gap-1 text-[12px] font-medium text-muted-foreground max-sm:flex-[1_1_100%]"
                            >To<DateField
                                v-model="draft.to"
                                :disabled="busy"
                                :echo="false" /></label
                        ><Button
                            class="min-h-10 rounded-full bg-foreground px-[22px] font-semibold text-background hover:bg-foreground/90 dark:bg-primary dark:text-primary-foreground dark:hover:bg-primary/90"
                            :disabled="busy"
                            @click="perform()"
                            >{{ busy ? 'Preparing…' : 'Run report' }}</Button
                        >
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Maximum 31 local dates. Change branch using the
                        workspace selector. Download uses applied filters and
                        current records at its own generation time.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <MultiSelectFilterChip
                            label="Doctor"
                            :model-value="draft.doctors"
                            :options="options.doctors"
                            :disabled="busy"
                            @update:model-value="
                                applySelection('doctors', $event)
                            "
                            @pending="pending.doctors = $event"
                        />
                        <MultiSelectFilterChip
                            label="Payment method"
                            :model-value="draft.methods"
                            :options="options.methods"
                            :disabled="busy"
                            @update:model-value="
                                applySelection('methods', $event)
                            "
                            @pending="pending.methods = $event"
                        />
                        <MultiSelectFilterChip
                            label="Visit type"
                            :model-value="draft.visit_types"
                            :options="options.visit_types"
                            :disabled="busy"
                            @update:model-value="
                                applySelection('visit_types', $event)
                            "
                            @pending="pending.visit_types = $event"
                        />
                        <PopoverRoot
                            v-model:open="timeOpen"
                            @update:open="
                                times = {
                                    from: draft.time_from,
                                    to: draft.time_to,
                                }
                            "
                            ><PopoverTrigger as-child
                                ><Button
                                    variant="outline"
                                    size="sm"
                                    :disabled="busy"
                                    class="rounded-full"
                                    >Time · {{ draft.time_from }}–{{
                                        draft.time_to
                                    }}</Button
                                ></PopoverTrigger
                            ><PopoverPortal
                                ><PopoverContent
                                    class="z-50 w-64 rounded-lg border bg-popover p-4 text-popover-foreground shadow-lg"
                                    :side-offset="8"
                                    align="start"
                                    ><p class="mb-3 text-sm">
                                        Local time · {{ branch.timezone }}
                                    </p>
                                    <label class="text-sm"
                                        >From<Input
                                            v-model="times.from"
                                            type="time" /></label
                                    ><label class="text-sm"
                                        >To<Input
                                            v-model="times.to"
                                            type="time"
                                    /></label>
                                    <div class="mt-3 flex justify-between">
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            @click="timeOpen = false"
                                            >Cancel</Button
                                        ><Button size="sm" @click="applyTime"
                                            >Apply</Button
                                        >
                                    </div></PopoverContent
                                ></PopoverPortal
                            ></PopoverRoot
                        >
                    </div>
                    <p v-if="dirty" class="text-sm text-muted-foreground">
                        Unapplied changes. Apply selections or run the report
                        before downloading.
                    </p>
                </section>
                <p
                    v-if="error"
                    role="alert"
                    class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
                >
                    {{ error }}
                </p>
                <template v-if="data">
                    <dl class="flex flex-wrap gap-2.5">
                        <div
                            v-for="column in columns"
                            :key="column.key"
                            class="flex min-w-0 flex-[1_1_150px] flex-col gap-0.5 rounded-[18px] bg-card px-4 py-2.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                        >
                            <dd
                                class="order-1 text-lg font-semibold tracking-[-0.02em] tabular-nums"
                            >
                                {{ shown(column.key, data.totals[column.key]) }}
                            </dd>
                            <dt
                                class="order-2 text-[12.5px] text-muted-foreground"
                            >
                                {{ column.label }} (MYR)
                            </dt>
                        </div>
                    </dl>
                    <section
                        aria-label="Filtered payment method totals"
                        class="rounded-[26px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    >
                        <h2 class="mb-2 text-sm font-medium">
                            Net allocated receipts by method (MYR)
                        </h2>
                        <ul class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                            <li
                                v-for="method in data.methods"
                                :key="method.id"
                                class="break-words"
                            >
                                {{ method.name }}:
                                <strong class="tabular-nums">{{
                                    money(method.amountSen)
                                }}</strong>
                            </li>
                            <li v-if="!data.methods.length">
                                No linked receipts.
                            </li>
                        </ul>
                    </section>
                    <section
                        class="space-y-3 rounded-[26px] bg-card px-4 pt-4 pb-2.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    >
                        <div class="flex flex-wrap items-center gap-3">
                            <h2
                                class="text-lg font-semibold tracking-[-0.015em]"
                            >
                                Invoice Detail Report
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
                        <div class="space-y-1 text-sm">
                            <p>
                                {{ data.count }}
                                {{ data.count === 1 ? 'invoice' : 'invoices' }}
                                · Generated
                                <time :datetime="data.generatedAt">{{
                                    formatDateTime(
                                        data.generatedAt,
                                        branch.timezone,
                                    )
                                }}</time>
                                ({{ branch.timezone }})
                            </p>
                            <p class="text-muted-foreground">
                                Results and totals use the applied filters,
                                across every page. A later download can differ
                                if records change.
                            </p>
                        </div>
                        <ul
                            class="grid gap-3 md:grid-cols-2 lg:hidden"
                            data-testid="billing-detail-cards"
                        >
                            <li
                                v-for="row in data.rows"
                                :key="row.invoiceNumber"
                                class="min-w-0 rounded-[14px] border bg-card p-4 text-sm shadow-card"
                            >
                                <div
                                    class="flex min-w-0 items-start justify-between gap-3"
                                >
                                    <div class="min-w-0">
                                        <p class="font-medium wrap-anywhere">
                                            {{ row.patientName }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ row.patientNumber }}
                                        </p>
                                    </div>
                                    <p class="text-xs text-muted-foreground">
                                        {{ row.number }}
                                    </p>
                                </div>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ row.finalizedAt }} ·
                                    {{ row.invoiceNumber }} ·
                                    {{ row.visitNumber }}
                                </p>
                                <p
                                    v-for="method in row.methods"
                                    :key="method.id"
                                    class="mt-1 tabular-nums"
                                >
                                    {{ method.name }}:
                                    {{ money(method.amountSen) }}
                                </p>
                                <dl
                                    class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2"
                                >
                                    <div
                                        v-for="column in columns"
                                        :key="column.key"
                                        class="min-w-0"
                                    >
                                        <dt
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ column.label }} (MYR)
                                        </dt>
                                        <dd class="tabular-nums">
                                            {{
                                                shown(
                                                    column.key,
                                                    row[column.key],
                                                )
                                            }}
                                        </dd>
                                    </div>
                                </dl>
                            </li>
                            <li
                                v-if="!data.rows.length"
                                class="rounded-[14px] bg-card p-6 text-center text-muted-foreground"
                            >
                                No finalised invoices match these filters.
                            </li>
                        </ul>
                        <ScrollFade class="hidden lg:block">
                            <div
                                class="max-w-full overflow-x-auto rounded-[14px] border bg-card shadow-card"
                                tabindex="0"
                                aria-label="Invoice Detail Report table"
                            >
                                <table
                                    class="w-full min-w-[1000px] text-left text-sm"
                                >
                                    <thead
                                        class="bg-card-quiet text-[13px] font-semibold text-muted-foreground"
                                    >
                                        <tr>
                                            <th class="px-2 py-3">#</th>
                                            <th class="px-2 py-3">
                                                Local finalisation
                                            </th>
                                            <th class="px-2 py-3">Patient</th>
                                            <th class="px-2 py-3">
                                                Visit / Invoice
                                            </th>
                                            <th class="px-2 py-3">
                                                Payment methods (net MYR)
                                            </th>
                                            <th
                                                v-for="column in columns"
                                                :key="column.key"
                                                class="px-2 py-3 text-right"
                                            >
                                                {{ column.label }} (MYR)
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-card">
                                        <tr
                                            v-for="row in data.rows"
                                            :key="row.invoiceNumber"
                                            class="border-t"
                                        >
                                            <td class="px-2 py-3">
                                                {{ row.number }}
                                            </td>
                                            <td
                                                class="px-2 py-3 whitespace-nowrap"
                                            >
                                                {{ row.finalizedAt }}
                                            </td>
                                            <td class="px-2 py-3">
                                                <span
                                                    class="block font-medium"
                                                    >{{ row.patientName }}</span
                                                ><span
                                                    class="text-xs text-muted-foreground"
                                                    >{{
                                                        row.patientNumber
                                                    }}</span
                                                >
                                            </td>
                                            <td class="px-2 py-3">
                                                <span class="block">{{
                                                    row.invoiceNumber
                                                }}</span
                                                ><span
                                                    class="text-xs text-muted-foreground"
                                                    >{{ row.visitNumber }}</span
                                                >
                                            </td>
                                            <td class="px-2 py-3">
                                                <p
                                                    v-for="method in row.methods"
                                                    :key="method.id"
                                                >
                                                    {{ method.name }}:
                                                    {{
                                                        money(method.amountSen)
                                                    }}
                                                </p>
                                                <span v-if="!row.methods.length"
                                                    >—</span
                                                >
                                            </td>
                                            <td
                                                v-for="column in columns"
                                                :key="column.key"
                                                class="px-2 py-3 text-right tabular-nums"
                                            >
                                                {{
                                                    shown(
                                                        column.key,
                                                        row[column.key],
                                                    )
                                                }}
                                            </td>
                                        </tr>
                                        <tr v-if="!data.rows.length">
                                            <td
                                                colspan="10"
                                                class="p-6 text-center text-muted-foreground"
                                            >
                                                No finalised invoices match
                                                these filters.
                                            </td>
                                        </tr>
                                    </tbody>
                                    <tfoot
                                        v-if="data.rows.length"
                                        class="border-t-2 bg-card-quiet font-semibold"
                                        data-testid="report-total-row"
                                    >
                                        <tr>
                                            <td colspan="5" class="px-2 py-3">
                                                Total, all {{ data.count }}
                                                {{
                                                    data.count === 1
                                                        ? 'invoice'
                                                        : 'invoices'
                                                }}
                                            </td>
                                            <td
                                                v-for="column in columns"
                                                :key="column.key"
                                                class="px-2 py-3 text-right tabular-nums"
                                            >
                                                {{
                                                    shown(
                                                        column.key,
                                                        data.totals[column.key],
                                                    )
                                                }}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </ScrollFade>
                        <nav
                            aria-label="Report pages"
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <Button
                                variant="outline"
                                :disabled="busy || dirty || data.page <= 1"
                                @click="perform(false, data.page - 1)"
                                >Previous</Button
                            ><span class="text-sm"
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
                    class="rounded-[26px] bg-card p-6 text-center text-muted-foreground shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                >
                    Choose a period and run the report. Patient rows are not
                    loaded automatically.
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
                        How this report counts
                    </summary>
                    <p class="mt-2 text-muted-foreground">
                        {{ basis }}
                    </p>
                </details>
                <section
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
                    class="flex flex-col gap-2 rounded-[26px] bg-card px-[18px] py-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
                    aria-label="Your recent runs"
                >
                    <h2 class="text-[15px] font-semibold">Your recent runs</h2>
                    <span class="text-[12.5px] text-muted-foreground"
                        >No recent runs to show. Files are not kept in
                        KPOne.</span
                    >
                </section>
            </aside>
        </div>
    </div>
</template>
