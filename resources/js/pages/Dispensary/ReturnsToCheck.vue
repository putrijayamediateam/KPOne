<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import DispensingSubTabs from '@/components/registration/DispensingSubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Badge } from '@/components/ui/badge';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import {
    refuseReasonLabels,
    returnConditionLabels,
    returnReasonLabels,
} from '@/lib/dispensary-returns';

/**
 * DSP-7b (approved by B.E.R.N.I.S.S for the owner, 2026-11-06): the branch list of medicine returns waiting for a
 * check. Read only: each row opens its case, where a CA Supervisor who did not record the return checks it.
 */
type Row = {
    publicId: string;
    recordedAt: string;
    patient: string;
    visitNumber: string;
    medicine: string;
    quantity: string;
    unit: string;
    reason: string;
    condition: string;
    controlled: boolean;
    recordedBy: string;
    recordedByMe: boolean;
    caseUrl: string;
    // DSP-28: set only on the checked list.
    outcome?: 'dispose' | 'quarantine' | 'refuse' | null;
    refuseReason?: string | null;
    checkedBy?: string | null;
    checkedByMe?: boolean;
    checkedAt?: string | null;
};

const props = defineProps<{
    returns: {
        branchName: string;
        view?: 'waiting' | 'checked';
        controlled?: 'all' | 'yes' | 'no';
        monthLabel?: string;
        counts?: { waiting: number; checked: number };
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();

const caseLink = (row: Row) => `${row.caseUrl}#medicine-returns`;
const reason = (row: Row) => returnReasonLabels[row.reason] ?? row.reason;
const condition = (row: Row) =>
    returnConditionLabels[row.condition] ?? row.condition;
const by = (row: Row) => (row.recordedByMe ? 'You' : row.recordedBy);
// DSP-28 (owner, 25 Nov 2026, Clean Look gap list B3 and B5): a second tab for the returns checked this month, and a
// controlled-medicine filter on both. Still read only: paging, the tab and the filter are plain GETs.
const view = computed(() => props.returns.view ?? 'waiting');
const controlled = computed(() => props.returns.controlled ?? 'all');
const checked = computed(() => view.value === 'checked');
const go = (params: { page?: number; view?: string; controlled?: string }) =>
    router.get(
        '/dispensary/returns-to-check',
        {
            page: params.page ?? 1,
            view:
                (params.view ?? view.value) === 'checked'
                    ? 'checked'
                    : undefined,
            controlled:
                (params.controlled ?? controlled.value) === 'all'
                    ? undefined
                    : (params.controlled ?? controlled.value),
        },
        { preserveScroll: false },
    );
const visit = (page: number) => go({ page });
const tabs = computed(() => [
    {
        value: 'waiting',
        label: 'Waiting for a check',
        count: props.returns.counts?.waiting,
    },
    {
        value: 'checked',
        label: 'Checked this month',
        count: props.returns.counts?.checked,
    },
]);
const filters = [
    { value: 'all', label: 'All medicines' },
    { value: 'yes', label: 'Controlled only' },
    { value: 'no', label: 'Not controlled' },
] as const;
// Daniel: the outcome as a dot-plus-word chip; Quarantined is the info tone, the rest neutral.
const outcomeClass = (row: Row) =>
    row.outcome === 'quarantine'
        ? 'bg-info-wash text-info'
        : 'bg-muted text-foreground';
onMounted(() =>
    // DD-30: a tab chosen from the address is scrolled into view, with its count, on a phone.
    nextTick(() =>
        document
            .querySelector<HTMLElement>('[role="tab"][aria-selected="true"]')
            ?.scrollIntoView?.({ block: 'nearest', inline: 'end' }),
    ),
);
const outcome = (row: Row) =>
    row.outcome === 'dispose'
        ? 'Disposed'
        : row.outcome === 'quarantine'
          ? 'Quarantined'
          : row.outcome === 'refuse'
            ? `Refused: ${refuseReasonLabels[row.refuseReason ?? ''] ?? row.refuseReason ?? 'Other'}`
            : '';
const ownNote = 'You recorded this. Another CA Supervisor must check it.';
const help = computed(() =>
    checked.value
        ? `${props.returns.branchName} · ${props.returns.monthLabel ?? 'This month'}, newest first`
        : `${props.returns.branchName} · Oldest first`,
);
// Page review 29/31 (owner, 8 Dec 2026, C): pick a return on the left to see it on the right; the case is where it is checked.
const selectedId = ref<string | null>(null);
const selected = computed(
    () =>
        props.returns.rows.find((row) => row.publicId === selectedId.value) ??
        props.returns.rows[0] ??
        null,
);
watch(
    () => props.returns.rows,
    () => (selectedId.value = null),
);
const pick = (row: Row) => {
    selectedId.value = row.publicId;

    // Below 1024 px the chosen return's card sits above the list.
    if (window.matchMedia?.('(max-width: 1023.98px)').matches) {
        nextTick(() =>
            document
                .getElementById('selected-return')
                ?.scrollIntoView?.({ block: 'start', behavior: 'smooth' }),
        );
    }
};
</script>

<template>
    <Head title="Returns to check" />
    <main class="flex w-full min-w-0 flex-col gap-4 px-4 py-6 md:px-6">
        <PageHeader title="Returns to check" :description="help">
            <template #back>
                <BackLink
                    href="/registration?tab=dispensary"
                    label="Registration board"
                    data-testid="returns-back"
                />
            </template>
        </PageHeader>
        <DispensingSubTabs current="returns" />
        <!-- Page review 31 (C): the tabs and the medicine filter on one row. -->
        <div
            class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
            data-testid="returns-toolbar"
        >
            <OperationalTabs
                variant="segmented"
                :model-value="view"
                label="Medicine returns"
                :tabs="tabs"
                @update:model-value="(value: string) => go({ view: value })"
            />
            <div
                class="relative grid w-full grid-cols-3 gap-1 rounded-full bg-muted p-1 sm:inline-grid sm:w-fit"
                role="group"
                aria-label="Which medicines"
            >
                <SlidingPill />
                <button
                    v-for="option in filters"
                    :key="option.value"
                    type="button"
                    class="rounded-full px-1.5 text-center text-[13px] leading-tight whitespace-nowrap transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring max-lg:min-h-11 sm:px-3 sm:text-sm lg:h-8"
                    :class="
                        controlled === option.value
                            ? 'bg-background font-medium text-foreground shadow-sm'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="controlled === option.value"
                    data-testid="returns-controlled-filter"
                    @click="go({ controlled: option.value })"
                >
                    {{ option.label }}
                </button>
            </div>
        </div>

        <EmptyState
            v-if="returns.rows.length === 0 && checked"
            title="No returns checked"
            :description="`No medicine return in ${returns.branchName} was checked in ${returns.monthLabel ?? 'this month'}.`"
        />
        <EmptyState
            v-else-if="returns.rows.length === 0"
            title="No returns waiting"
            :description="`No medicine return in ${returns.branchName} is waiting for a check.`"
        />

        <div
            v-else
            class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_360px] lg:items-start"
        >
            <div class="flex min-w-0 flex-col gap-3">
                <ul class="flex flex-col gap-2" aria-label="Returns to check">
                    <li
                        v-for="row in returns.rows"
                        :key="row.publicId"
                        data-testid="return-to-check-row"
                    >
                        <button
                            type="button"
                            class="flex w-full flex-col gap-1 rounded-2xl px-4 py-3 text-left text-sm shadow-card focus-visible:ring-3 focus-visible:ring-ring/40 max-lg:min-h-11"
                            :class="
                                selected?.publicId === row.publicId
                                    ? 'row-chosen'
                                    : 'bg-card'
                            "
                            :aria-pressed="selected?.publicId === row.publicId"
                            @click="pick(row)"
                        >
                            <span
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <span
                                    class="flex min-w-0 flex-wrap items-center gap-2"
                                >
                                    <span
                                        :class="
                                            selected?.publicId === row.publicId
                                                ? 'font-semibold'
                                                : 'font-medium'
                                        "
                                        >{{ row.medicine }}</span
                                    >
                                    <Badge
                                        v-if="row.controlled"
                                        variant="outline"
                                        data-testid="return-controlled"
                                        >Controlled</Badge
                                    >
                                </span>
                                <span
                                    v-if="checked"
                                    class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="outcomeClass(row)"
                                    data-testid="return-outcome"
                                    ><span
                                        class="size-1.5 rounded-full bg-current"
                                        aria-hidden="true"
                                    ></span
                                    >{{ outcome(row) }}</span
                                >
                                <span v-else class="flex items-center gap-1.5">
                                    <span
                                        v-if="row.recordedByMe"
                                        class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium"
                                        >Yours</span
                                    >
                                    <StatusBadge status="waiting_check" />
                                </span>
                            </span>
                            <span
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                {{ row.quantity }} {{ row.unit }} ·
                                {{ row.patient }} ·
                                {{ checked ? row.checkedAt : row.recordedAt }}
                            </span>
                        </button>
                    </li>
                </ul>
                <CompactPagination
                    :current-page="returns.page"
                    :last-page="returns.lastPage"
                    :total="returns.total"
                    @change="(page: number) => visit(page)"
                />
            </div>

            <section
                v-if="selected"
                id="selected-return"
                class="order-first scroll-mt-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-5 shadow-card lg:sticky lg:top-4 lg:order-none dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))] dark:ring-1 dark:ring-white/5"
                aria-live="polite"
                data-testid="selected-return"
            >
                <h2 class="text-lg font-semibold">
                    {{ selected.quantity }} {{ selected.unit }} ·
                    {{ selected.medicine }}
                </h2>
                <Badge v-if="selected.controlled" variant="outline" class="mt-1"
                    >Controlled</Badge
                >
                <dl class="mt-4 grid gap-3 text-sm">
                    <div>
                        <dt class="text-xs text-muted-foreground">Patient</dt>
                        <dd>
                            {{ selected.patient }} ·
                            <span class="font-mono text-xs">{{
                                selected.visitNumber
                            }}</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Why and how it came back
                        </dt>
                        <dd>
                            {{ reason(selected) }} · {{ condition(selected) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Recorded</dt>
                        <dd>{{ by(selected) }} · {{ selected.recordedAt }}</dd>
                    </div>
                    <div v-if="checked">
                        <dt class="text-xs text-muted-foreground">Checked</dt>
                        <dd>
                            {{ outcome(selected) }} ·
                            {{
                                selected.checkedByMe
                                    ? 'You'
                                    : selected.checkedBy
                            }}
                            · {{ selected.checkedAt }}
                        </dd>
                    </div>
                </dl>
                <p
                    v-if="selected.recordedByMe && !checked"
                    class="mt-4 text-xs text-muted-foreground"
                >
                    {{ ownNote }}
                </p>
                <ActionLink
                    :href="caseLink(selected)"
                    :variant="
                        checked || selected.recordedByMe ? 'outline' : 'default'
                    "
                    class="mt-4 min-h-11 w-full justify-center"
                    :aria-label="`Open case for ${selected.medicine}, ${selected.visitNumber}`"
                >
                    {{
                        checked || selected.recordedByMe
                            ? 'Open case'
                            : 'Open case to check'
                    }}
                </ActionLink>
            </section>
        </div>
    </main>
</template>
