<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { AlertTriangle, ArrowRight, Check, Info, X } from '@lucide/vue';
import {
    computed,
    defineAsyncComponent,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { formatDate, formatDateTime } from '@/lib/presentation';
import type PatientDirectoryPage from '@/pages/Patient/Index.vue';

// Lazy: a page imported statically by another page loses its own Vite manifest entry, so a full load of it fails.
const PatientDirectory = defineAsyncComponent(
    () => import('@/pages/Patient/Index.vue'),
);

type MergeRequestRow = {
    publicId: string;
    kind: 'merge' | 'unmerge';
    status: 'proposed' | 'approved' | 'rejected' | 'withdrawn';
    keptPatientNumber: string | null;
    keptName: string | null;
    mergedPatientNumber: string | null;
    mergedName: string | null;
    reason: string;
    proposedBy: string | null;
    proposedAt: string;
    decidedBy: string | null;
    decidedAt: string | null;
    lockVersion: number;
    canDecide: boolean;
    canWithdraw: boolean;
};
// The masked summary the existing merge-compare endpoint returns (the same one the Patient profile's merge panel uses).
type Summary = {
    patientNumber: string;
    fullName: string;
    dateOfBirth: string | null;
    sex: string | null;
    identifier: { type: string; maskedValue: string } | null;
    maskedPhone: string | null;
    visitCount: number;
    lastVisitAt: string | null;
};

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patients', href: '/patients' },
            { title: 'Merge requests' },
        ],
    },
});
const props = defineProps<{
    requests: { open: MergeRequestRow[]; recent: MergeRequestRow[] };
    /** Page review (owner, 4 Dec 2026): the Patient directory behind the popup (deferred; blurred and inert). */
    directory?: InstanceType<typeof PatientDirectoryPage>['$props'] | null;
}>();

// Page review 14 (owner, 7 Dec 2026): layout B, two panes. The requests on the left (Waiting or Recent decisions),
// the chosen one on the right: the two records side by side, the checks, then the decision.
const tab = ref<'open' | 'recent'>(
    props.requests.open.length ? 'open' : 'recent',
);
const selectedId = ref<string | null>(null);
const list = computed(() =>
    tab.value === 'open' ? props.requests.open : props.requests.recent,
);
// A decided request leaves the Waiting list, so the choice falls back to the first one left.
const request = computed<MergeRequestRow | null>(
    () =>
        list.value.find((row) => row.publicId === selectedId.value) ??
        list.value[0] ??
        null,
);
const chooseTab = (value: 'open' | 'recent') => {
    tab.value = value;
    selectedId.value = null;
};

const comparison = ref<{
    kept: Summary;
    other: Summary;
    blockers: string[];
} | null>(null);
const comparing = ref(false);
const compareError = ref('');
let compareRequest: AbortController | null = null;
const loadComparison = async (row: MergeRequestRow | null) => {
    compareRequest?.abort();
    comparison.value = null;
    compareError.value = '';

    if (!row?.keptPatientNumber || !row.mergedPatientNumber) {
        comparing.value = false;

        return;
    }

    const controller = new AbortController();
    compareRequest = controller;
    comparing.value = true;

    try {
        const response = await fetch(
            '/patients/' +
                encodeURIComponent(row.keptPatientNumber) +
                '/merge-compare?other_patient_number=' +
                encodeURIComponent(row.mergedPatientNumber),
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                signal: controller.signal,
            },
        );

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        comparison.value = await response.json();
    } catch {
        if (!controller.signal.aborted) {
            compareError.value =
                "The two records couldn't be compared. Open each record to check them.";
        }
    } finally {
        if (!controller.signal.aborted) {
            comparing.value = false;
        }
    }
};
watch(
    () => request.value?.publicId,
    () => loadComparison(request.value),
    { immediate: true },
);

const sexLabels: Record<string, string> = {
    female: 'Female',
    male: 'Male',
    indeterminate: 'Indeterminate',
    unknown: 'Unknown',
};
const identifierLabels: Record<string, string> = {
    nric: 'IC',
    passport: 'Passport',
};
const identifierText = (summary: Summary) =>
    summary.identifier
        ? `${identifierLabels[summary.identifier.type] ?? summary.identifier.type} ${summary.identifier.maskedValue}`
        : 'Not recorded';
// The endpoint sends the last visit as the database prints it ("2026-12-04 03:26:55"), in UTC as KPJaya stores it.
const databaseTime = (value: string | null) => {
    if (!value) {
        return null;
    }

    const iso = value.replace(' ', 'T').replace(/([+-]\d{2})$/, '$1:00');

    return /(?:Z|[+-]\d{2}:\d{2})$/i.test(iso) ? iso : `${iso}Z`;
};
const visitsText = (summary: Summary) =>
    summary.visitCount === 0
        ? 'No visits'
        : `${summary.visitCount} · last ${formatDate(databaseTime(summary.lastVisitAt))}`;
const sameText = (a: string | null, b: string | null) =>
    (a ?? '').trim().toLowerCase() === (b ?? '').trim().toLowerCase();
const compareRows = computed(() => {
    if (!comparison.value) {
        return [];
    }

    const { kept, other } = comparison.value;
    const row = (
        label: string,
        keep: string,
        duplicate: string,
        same: boolean | null,
    ) => ({ label, keep, duplicate, same });

    return [
        row(
            'Name',
            kept.fullName,
            other.fullName,
            sameText(kept.fullName, other.fullName),
        ),
        row(
            'Birth date',
            kept.dateOfBirth ? formatDate(kept.dateOfBirth) : 'Not recorded',
            other.dateOfBirth ? formatDate(other.dateOfBirth) : 'Not recorded',
            kept.dateOfBirth === other.dateOfBirth,
        ),
        row(
            'Gender',
            sexLabels[kept.sex ?? ''] ?? 'Not recorded',
            sexLabels[other.sex ?? ''] ?? 'Not recorded',
            kept.sex === other.sex,
        ),
        row(
            'IC / passport',
            identifierText(kept),
            identifierText(other),
            identifierText(kept) === identifierText(other),
        ),
        row(
            'Phone',
            kept.maskedPhone ?? 'Not recorded',
            other.maskedPhone ?? 'Not recorded',
            kept.maskedPhone === other.maskedPhone,
        ),
        // Visits stay on their own record, so they are information, never a match.
        row('Visits', visitsText(kept), visitsText(other), null),
    ];
});
// The safety checks matter only for a merge still waiting; the server checks them again when anyone approves.
const blockers = computed(() =>
    request.value?.kind === 'merge' &&
    request.value.status === 'proposed' &&
    comparison.value
        ? comparison.value.blockers
        : [],
);
const columnLabels = computed(() =>
    request.value?.kind === 'unmerge'
        ? { keep: 'Kept record', duplicate: 'To split out' }
        : { keep: 'Keep', duplicate: 'Duplicate' },
);

const patientHref = (number: string) =>
    '/patients/' + encodeURIComponent(number);
const statusTone = (status: MergeRequestRow['status']) =>
    status === 'approved'
        ? 'success'
        : status === 'rejected'
          ? 'danger'
          : 'neutral';

const branchId = (
    usePage().props.branchContext as { active?: { id: number } } | undefined
)?.active?.id;
const statusLabel: Record<MergeRequestRow['status'], string> = {
    proposed: 'Waiting',
    approved: 'Approved',
    rejected: 'Rejected',
    withdrawn: 'Withdrawn',
};

// A KPJaya dialog instead of the browser's own confirm box, naming both records.
const pending = ref<{
    request: MergeRequestRow;
    action: 'approve' | 'reject' | 'withdraw';
} | null>(null);
const deciding = ref(false);
const dialogText = computed(() => {
    if (!pending.value) {
        return { title: '', description: '', confirm: '' };
    }

    const { request: row, action } = pending.value;
    const pair = `${row.mergedPatientNumber} and ${row.keptPatientNumber}`;

    if (action === 'approve') {
        return row.kind === 'merge'
            ? {
                  title: 'Approve this merge?',
                  description: `${row.mergedPatientNumber} will point to ${row.keptPatientNumber}. Nothing is moved, and ${row.mergedPatientNumber} takes no new visits or edits after this.`,
                  confirm: 'Approve merge',
              }
            : {
                  title: 'Approve this unmerge?',
                  description: `${row.mergedPatientNumber} is split out from ${row.keptPatientNumber} and becomes a record of its own again.`,
                  confirm: 'Approve unmerge',
              };
    }

    return action === 'reject'
        ? {
              title: 'Reject this request?',
              description: `${pair} stay as they are. The person who asked can send a new request.`,
              confirm: 'Reject',
          }
        : {
              title: 'Withdraw your request?',
              description: `${pair} stay as they are, and nobody needs to decide it.`,
              confirm: 'Withdraw',
          };
});
const decide = (
    request: MergeRequestRow,
    action: 'approve' | 'reject' | 'withdraw',
) => {
    pending.value = { request, action };
};
const confirmDecision = () => {
    if (!pending.value) {
        return;
    }

    const { request, action } = pending.value;
    router.post(
        `/patient-merges/${request.publicId}/${action}`,
        { expected_branch_id: branchId, lock_version: request.lockVersion },
        {
            preserveScroll: true,
            onStart: () => (deciding.value = true),
            onFinish: () => {
                deciding.value = false;
                pending.value = null;
            },
        },
    );
};

// Dialog behaviour: Escape closes back to the Patient directory, unless the confirm dialog is open.
const closeOnEscape = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && !event.defaultPrevented && !pending.value) {
        router.visit('/patients');
    }
};
onMounted(() => window.addEventListener('keydown', closeOnEscape));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', closeOnEscape);
    compareRequest?.abort();
});
</script>

<template>
    <Head title="Merge requests" />
    <!-- Clean Look port (demo PatientMerge). Page review (owner, 4 Dec 2026): a popup over the blurred Patient
         directory, like Register visit. Page review 14 (owner, 7 Dec 2026): layout B, two panes. -->
    <div class="relative min-h-svh">
        <div
            v-if="directory"
            aria-hidden="true"
            inert
            class="pointer-events-none absolute inset-0 overflow-hidden blur-[2px] select-none"
        >
            <PatientDirectory v-bind="directory" backdrop />
        </div>
        <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
        <main
            role="dialog"
            aria-modal="true"
            aria-labelledby="merge-requests-title"
            class="relative z-30 mx-auto my-10 flex max-h-[calc(100vh-80px)] w-[min(1040px,calc(100%-32px))] flex-col gap-4 overflow-hidden rounded-[20px] border border-white/65 bg-card/95 px-6 pt-[22px] pb-6 shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:my-4 max-sm:max-h-[calc(100vh-32px)] max-sm:px-4 dark:border-border"
        >
            <header class="flex flex-wrap items-center gap-3">
                <h1
                    id="merge-requests-title"
                    class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Merge requests
                </h1>
                <span class="text-[13px] text-muted-foreground"
                    >Duplicate patient merges and unmerges</span
                >
                <Link
                    href="/patients"
                    aria-label="Close"
                    class="ml-auto flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:size-11"
                    ><X class="size-4"
                /></Link>
            </header>
            <p
                class="flex items-start gap-2 rounded-[12px] bg-primary/6 px-3.5 py-2.5 text-[13px] text-foreground/80 dark:bg-primary/12"
            >
                <Info
                    aria-hidden="true"
                    class="mt-px size-4 shrink-0 text-primary"
                />
                Nothing changes until a different CA Supervisor or Director
                approves. You never decide your own request.
            </p>
            <div
                class="-m-1 grid min-h-0 flex-1 gap-4 overflow-y-auto p-1 md:grid-cols-[280px_minmax(0,1fr)] md:overflow-hidden"
            >
                <!-- Left pane: Waiting and Recent decisions, each request one row. -->
                <nav
                    aria-label="Merge requests"
                    class="flex min-h-0 flex-col gap-3 md:overflow-y-auto"
                >
                    <div
                        role="tablist"
                        aria-label="Show requests"
                        class="flex w-fit items-center gap-0.5 rounded-full bg-muted p-[3px]"
                    >
                        <SlidingPill />
                        <button
                            v-for="option in [
                                {
                                    value: 'open',
                                    label: 'Waiting',
                                    count: requests.open.length,
                                },
                                {
                                    value: 'recent',
                                    label: 'Recent decisions',
                                    count: requests.recent.length,
                                },
                            ] as const"
                            :key="option.value"
                            type="button"
                            role="tab"
                            :aria-selected="tab === option.value"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-[13px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                            :class="
                                tab === option.value
                                    ? 'bg-card text-foreground shadow-card'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            @click="chooseTab(option.value)"
                        >
                            {{ option.label }}
                            <!-- Owner rule: pill counts are solid blue badges on every tab, 0 included. -->
                            <span
                                class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                                >{{ option.count }}</span
                            >
                        </button>
                    </div>
                    <p
                        v-if="!list.length"
                        class="rounded-[16px] border border-dashed border-border p-6 text-center text-[13.5px] text-muted-foreground"
                    >
                        {{
                            tab === 'open'
                                ? 'No requests are waiting.'
                                : 'No decisions yet.'
                        }}
                    </p>
                    <ul v-else class="flex flex-col gap-1.5">
                        <li v-for="row in list" :key="row.publicId">
                            <button
                                type="button"
                                :aria-current="
                                    request?.publicId === row.publicId
                                        ? 'true'
                                        : undefined
                                "
                                class="flex w-full flex-col gap-0.5 rounded-[12px] px-3 py-2.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="
                                    request?.publicId === row.publicId
                                        ? 'row-chosen'
                                        : 'bg-card ring-1 ring-border/70 ring-inset hover:bg-muted/40'
                                "
                                data-testid="merge-request-row"
                                @click="selectedId = row.publicId"
                            >
                                <span
                                    class="flex items-center gap-1.5 font-mono text-[12.5px] font-semibold text-foreground"
                                    >{{ row.mergedPatientNumber
                                    }}<ArrowRight
                                        aria-hidden="true"
                                        class="size-3.5 shrink-0 text-muted-foreground"
                                    />{{ row.keptPatientNumber }}</span
                                >
                                <span
                                    class="truncate text-[13px] text-foreground"
                                    :class="{
                                        'font-semibold':
                                            request?.publicId === row.publicId,
                                    }"
                                    :title="row.mergedName ?? undefined"
                                    >{{ row.mergedName }}</span
                                >
                                <span
                                    class="flex flex-wrap items-center gap-x-1.5 text-[12px] text-muted-foreground"
                                >
                                    <span>{{
                                        row.kind === 'merge'
                                            ? 'Merge'
                                            : 'Unmerge'
                                    }}</span>
                                    ·
                                    <span>{{
                                        formatDate(
                                            row.status === 'proposed'
                                                ? row.proposedAt
                                                : row.decidedAt,
                                        )
                                    }}</span>
                                    <StatusBadge
                                        v-if="row.status !== 'proposed'"
                                        :status="row.status"
                                        :label="statusLabel[row.status]"
                                        :tone="statusTone(row.status)"
                                    />
                                </span>
                            </button>
                        </li>
                    </ul>
                </nav>

                <!-- Right pane: the chosen request. -->
                <section
                    v-if="request"
                    aria-labelledby="merge-request-title"
                    class="flex min-h-0 flex-col gap-4 rounded-[16px] bg-card p-4 shadow-card md:overflow-y-auto dark:ring-1 dark:ring-border"
                    data-testid="open-merge-request"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <h2
                            id="merge-request-title"
                            class="text-[15px] font-semibold text-foreground"
                        >
                            {{
                                request.kind === 'merge'
                                    ? 'Merge request'
                                    : 'Unmerge request'
                            }}
                        </h2>
                        <span
                            class="rounded-full bg-muted px-2.5 py-0.5 text-[12.5px] text-foreground"
                            >{{ request.reason }}</span
                        >
                        <StatusBadge
                            v-if="request.status !== 'proposed'"
                            :status="request.status"
                            :label="statusLabel[request.status]"
                            :tone="statusTone(request.status)"
                        />
                        <span
                            class="ml-auto text-[12.5px] text-muted-foreground"
                            >Asked by {{ request.proposedBy }} ·
                            {{ formatDateTime(request.proposedAt) }}</span
                        >
                    </div>

                    <div role="table" aria-label="The two records">
                        <div
                            role="row"
                            class="grid grid-cols-[96px_minmax(0,1fr)_minmax(0,1fr)_72px] gap-3 border-b border-border/70 pb-2 text-[13px] max-sm:grid-cols-[72px_minmax(0,1fr)_minmax(0,1fr)]"
                        >
                            <span role="columnheader"
                                ><span class="sr-only">Detail</span></span
                            >
                            <span
                                role="columnheader"
                                class="min-w-0 border-l border-border/70 pl-3"
                            >
                                <span class="block font-semibold text-primary"
                                    >{{ columnLabels.keep }}
                                </span>
                                <Link
                                    v-if="request.keptPatientNumber"
                                    :href="
                                        patientHref(request.keptPatientNumber)
                                    "
                                    class="font-mono text-[12px] whitespace-nowrap text-primary hover:underline max-sm:text-[11px]"
                                    >{{ request.keptPatientNumber }} →</Link
                                >
                            </span>
                            <span
                                role="columnheader"
                                class="min-w-0 border-l border-border/70 pl-3"
                            >
                                <span
                                    class="block font-semibold text-foreground"
                                    >{{ columnLabels.duplicate }}
                                </span>
                                <Link
                                    v-if="request.mergedPatientNumber"
                                    :href="
                                        patientHref(request.mergedPatientNumber)
                                    "
                                    class="font-mono text-[12px] whitespace-nowrap text-primary hover:underline max-sm:text-[11px]"
                                    >{{ request.mergedPatientNumber }} →</Link
                                >
                            </span>
                            <span role="columnheader" class="max-sm:hidden"
                                ><span class="sr-only">Match</span></span
                            >
                        </div>
                        <p
                            v-if="comparing"
                            class="py-4 text-[13px] text-muted-foreground"
                        >
                            Comparing the two records…
                        </p>
                        <p
                            v-else-if="compareError"
                            class="py-4 text-[13px] text-muted-foreground"
                        >
                            {{ compareError }}
                        </p>
                        <div
                            v-for="row in compareRows"
                            :key="row.label"
                            role="row"
                            class="grid grid-cols-[96px_minmax(0,1fr)_minmax(0,1fr)_72px] items-center gap-3 border-b border-border/50 py-2 text-[13px] last:border-b-0 max-sm:grid-cols-[72px_minmax(0,1fr)_minmax(0,1fr)]"
                        >
                            <span
                                role="rowheader"
                                class="text-muted-foreground"
                                >{{ row.label }}</span
                            >
                            <span
                                role="cell"
                                class="min-w-0 border-l border-border/70 pl-3 break-words text-foreground max-sm:row-span-2"
                                >{{ row.keep }}</span
                            >
                            <span
                                role="cell"
                                class="min-w-0 border-l border-border/70 pl-3 break-words text-foreground max-sm:row-span-2"
                                >{{ row.duplicate }}</span
                            >
                            <span
                                role="cell"
                                class="max-sm:col-start-1 max-sm:row-start-2"
                            >
                                <span
                                    v-if="row.same !== null"
                                    class="inline-flex rounded-full px-2 py-0.5 text-[11.5px] font-semibold"
                                    :class="
                                        row.same
                                            ? 'bg-success-wash text-success'
                                            : 'bg-warning-wash text-warning-strong'
                                    "
                                    >{{ row.same ? 'Same' : 'Differs' }}</span
                                >
                            </span>
                        </div>
                    </div>

                    <template v-if="request.status === 'proposed'">
                        <!-- Checks first: what would stop the merge is shown before anyone presses Approve. -->
                        <div
                            v-if="blockers.length"
                            class="rounded-[12px] bg-warning-wash px-3.5 py-3 text-[13px] text-warning-strong"
                            data-testid="merge-blockers"
                        >
                            <p class="flex items-center gap-2 font-semibold">
                                <AlertTriangle
                                    aria-hidden="true"
                                    class="size-4 shrink-0"
                                />
                                Fix these before it can be approved
                            </p>
                            <ul class="mt-1.5 list-disc pl-9">
                                <li v-for="blocker in blockers" :key="blocker">
                                    {{ blocker }}
                                </li>
                            </ul>
                        </div>
                        <p
                            v-else-if="
                                request.kind === 'merge' &&
                                comparison &&
                                !comparing
                            "
                            class="flex items-center gap-2 text-[13px] font-medium text-success"
                        >
                            <Check aria-hidden="true" class="size-4 shrink-0" />
                            Ready to approve: no blocks found
                        </p>
                        <p
                            v-if="request.kind === 'merge'"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            After approval the records are linked and nothing is
                            moved: visits, bills, Panel claims and documents
                            stay where they are.
                            {{ request.mergedPatientNumber }}
                            takes no new visits or edits.
                        </p>
                        <div
                            class="mt-auto flex flex-wrap items-center justify-end gap-2 border-t border-border/50 pt-3"
                        >
                            <template v-if="request.canDecide">
                                <Button
                                    variant="ghost"
                                    class="rounded-full bg-muted hover:bg-muted/70 max-lg:min-h-11"
                                    @click="decide(request, 'reject')"
                                    >Reject</Button
                                >
                                <Button
                                    class="rounded-full px-5 max-lg:min-h-11"
                                    :disabled="blockers.length > 0"
                                    @click="decide(request, 'approve')"
                                    >{{
                                        request.kind === 'merge'
                                            ? 'Approve merge'
                                            : 'Approve unmerge'
                                    }}</Button
                                >
                            </template>
                            <Button
                                v-if="request.canWithdraw"
                                variant="ghost"
                                class="rounded-full bg-muted hover:bg-muted/70 max-lg:min-h-11"
                                @click="decide(request, 'withdraw')"
                                >Withdraw</Button
                            >
                            <span
                                v-if="
                                    !request.canDecide && !request.canWithdraw
                                "
                                class="rounded-full bg-muted px-3 py-1 text-[12.5px] text-muted-foreground"
                                >Needs another approver</span
                            >
                        </div>
                    </template>
                    <p
                        v-else
                        class="border-t border-border/50 pt-3 text-[13px] text-muted-foreground"
                    >
                        {{ statusLabel[request.status] }}
                        <template v-if="request.decidedBy"
                            >by {{ request.decidedBy }}</template
                        >
                        · {{ formatDateTime(request.decidedAt) }}
                    </p>
                </section>
            </div>
        </main>
        <OperationalConfirmDialog
            :open="pending !== null"
            :title="dialogText.title"
            :description="dialogText.description"
            :confirm-label="dialogText.confirm"
            processing-label="Saving…"
            :processing="deciding"
            :destructive="pending?.action === 'reject'"
            @update:open="(open) => !open && (pending = null)"
            @confirm="confirmDecision"
        />
    </div>
</template>
