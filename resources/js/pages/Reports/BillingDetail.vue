<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import {
    PopoverRoot,
    PopoverTrigger,
    PopoverPortal,
    PopoverContent,
} from 'reka-ui';
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import CountNotes from '@/components/insights/CountNotes.vue';
import PeriodBar from '@/components/insights/PeriodBar.vue';
import InvoiceDetailTable from '@/components/reports/InvoiceDetailTable.vue';
import MultiSelectFilterChip from '@/components/reports/MultiSelectFilterChip.vue';
import ReportNav from '@/components/reports/ReportNav.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { rememberReportPeriod, reportPeriod } from '@/lib/insights-filters';
import type { Period } from '@/lib/insights-filters';
import { formatDateTime } from '@/lib/presentation';
import type { InvoiceReportResult } from '@/types/reports';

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
type Payload = {
    branch: { id: number; name: string; timezone: string };
    options: Record<
        'doctors' | 'methods' | 'visit_types',
        { value: string; label: string }[]
    >;
    filters: Filters;
    canExport: boolean;
    basis: string;
    result: InvoiceReportResult | null;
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
const userId = page.props.auth.user?.id ?? 0;
// The same period as the other Branch reports: This month, or the one last chosen on another report (idea 6).
const start = (): Filters => ({
    ...clone(props.filters),
    ...reportPeriod(userId),
});
const draft = ref(start());
const applied = ref(start());
const data = ref<InvoiceReportResult | null>(null);
const error = ref('');
const busy = ref(false);
const saving = ref(false);
const pending = ref<Record<string, boolean>>({});
const timeOpen = ref(false);
const times = ref({ from: props.filters.time_from, to: props.filters.time_to });
const alive = ref(true);
let request: AbortController | null = null;
let generation = 0;
let turn = 0;
const dirty = computed(
    () =>
        JSON.stringify({ ...draft.value, page: 1 }) !==
            JSON.stringify({ ...applied.value, page: 1 }) ||
        Object.values(pending.value).some(Boolean) ||
        (timeOpen.value &&
            (times.value.from !== draft.value.time_from ||
                times.value.to !== draft.value.time_to)),
);
const timeLabel = computed(() =>
    draft.value.time_from === '00:00' && draft.value.time_to === '23:59'
        ? 'All day'
        : `${draft.value.time_from}–${draft.value.time_to}`,
);
// Every explanation in one closed row (idea 12).
const notes = computed(() => [
    { text: props.basis },
    {
        label: 'Privacy',
        text: 'No identity-document number is shown. Each page and each download is recorded before rows show.',
    },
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
    timeOpen.value = false;
    draft.value = start();
    applied.value = start();
    times.value = { from: props.filters.time_from, to: props.filters.time_to };
}
// The figures show at once: on opening, on every change, and again when the branch changes.
watch(
    [() => props.branch.id, () => page.props.branchContext?.active?.id],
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
            `/reports/billing-detail/${download ? 'download' : 'run'}`,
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
            link.download = `billing-detail_${filters.from}_${filters.to}.csv`;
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
function applySelection(
    key: 'doctors' | 'methods' | 'visit_types',
    value: string[],
) {
    draft.value[key] = value;
    void perform();
}
function applyTime() {
    draft.value.time_from = times.value.from;
    draft.value.time_to = times.value.to;
    timeOpen.value = false;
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
    <Head title="Invoice Detail Report" />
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
                label="Doctor"
                :options="options.doctors"
                :model-value="draft.doctors"
                @update:model-value="applySelection('doctors', $event)"
                @pending="pending.doctors = $event"
            />
            <MultiSelectFilterChip
                label="Payment method"
                :options="options.methods"
                :model-value="draft.methods"
                @update:model-value="applySelection('methods', $event)"
                @pending="pending.methods = $event"
            />
            <MultiSelectFilterChip
                label="Visit type"
                :options="options.visit_types"
                :model-value="draft.visit_types"
                @update:model-value="applySelection('visit_types', $event)"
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
                    ><Button variant="outline" size="sm" class="rounded-full"
                        >Time · {{ timeLabel }}</Button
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
                            ><span>From</span
                            ><Input v-model="times.from" type="time" /></label
                        ><label class="mt-3 block text-sm"
                            ><span>To</span
                            ><Input v-model="times.to" type="time"
                        /></label>
                        <div class="mt-3 flex justify-between">
                            <Button
                                variant="ghost"
                                size="sm"
                                @click="timeOpen = false"
                                >Cancel</Button
                            ><Button size="sm" @click="applyTime">Apply</Button>
                        </div></PopoverContent
                    ></PopoverPortal
                ></PopoverRoot
            >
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
                v-if="data"
                class="transition-opacity"
                :class="busy ? 'opacity-60' : ''"
                :aria-busy="busy"
            >
                <InvoiceDetailTable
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
