<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import CountNotes from '@/components/insights/CountNotes.vue';
import PeriodBar from '@/components/insights/PeriodBar.vue';
import DailySummaryFigures from '@/components/reports/DailySummaryFigures.vue';
import MultiSelectFilterChip from '@/components/reports/MultiSelectFilterChip.vue';
import PanelSummaryFigures from '@/components/reports/PanelSummaryFigures.vue';
import ReceiptDetailTable from '@/components/reports/ReceiptDetailTable.vue';
import ReportNav from '@/components/reports/ReportNav.vue';
import StockMovementTable from '@/components/reports/StockMovementTable.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { rememberReportPeriod, reportPeriod } from '@/lib/insights-filters';
import type { Period } from '@/lib/insights-filters';
import { formatDateTime } from '@/lib/presentation';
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
// Each report has its own page part (ideas 7 to 11).
const figures = computed(
    () =>
        ({
            '/reports/daily-summary': DailySummaryFigures,
            '/reports/transactions': ReceiptDetailTable,
            '/reports/panel-summary': PanelSummaryFigures,
            '/reports/stock-movement': StockMovementTable,
        })[props.endpoint],
);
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
    ...(props.endpoint === '/reports/panel-summary'
        ? [{ text: 'Cancelled supplementary claims are not counted.' }]
        : []),
    ...(props.endpoint === '/reports/stock-movement'
        ? [
              {
                  text: 'Adjusted includes opening-balance entries recorded during the selected period. Approved count variances, expiry and other stock write-offs and reversals are also included in Adjusted.',
              },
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
    ...(data.value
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
                v-if="figures && data"
                class="flex min-w-0 flex-col gap-4 transition-opacity"
                :class="busy ? 'opacity-60' : ''"
                :aria-busy="busy"
            >
                <component
                    :is="figures"
                    :result="data"
                    :busy="busy || dirty"
                    @page="perform(false, $event)"
                />
            </div>
            <p
                v-else-if="!error"
                role="status"
                class="rounded-2xl bg-card p-6 text-sm text-muted-foreground shadow-card dark:ring-1 dark:ring-white/5"
            >
                Preparing…
            </p>
        </div>
        <CountNotes :lines="notes" />
    </div>
</template>
