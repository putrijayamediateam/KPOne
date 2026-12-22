<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { AlertTriangle, Check } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import PatientsFrame from '@/components/patient/PatientsFrame.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { formatDate } from '@/lib/presentation';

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
defineProps<{
    requests: { open: MergeRequestRow[]; recent: MergeRequestRow[] };
    frameCounts?: {
        today: number | null;
        onlineCheckIn: number | null;
        followUps?: number | null;
    } | null;
    canSeeMergeRequests?: boolean;
}>();

// Rebuild page 7 (owner, 22 Dec 2026): the prototype's Merge requests tab. Two cards (Merge requests waiting, Recent
// decisions); Compare opens the two records side by side in a pop-up with the checks and the decision.
const request = ref<MergeRequestRow | null>(null);
const openCompare = (row: MergeRequestRow) => {
    request.value = row;
    loadComparison(row);
};
const closeCompare = () => {
    compareRequest?.abort();
    request.value = null;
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

const page = usePage();
const branchId = (
    page.props.branchContext as { active?: { id: number } } | undefined
)?.active?.id;
const canPropose = computed(() =>
    (
        (page.props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? []
    ).includes('patients.merge.propose.organisation'),
);
const decisionLabel = (row: MergeRequestRow) =>
    row.status === 'approved'
        ? row.kind === 'merge'
            ? 'Merged'
            : 'Unmerged'
        : row.status === 'rejected'
          ? 'Rejected'
          : row.status === 'withdrawn'
            ? 'Withdrawn'
            : 'Waiting for approval';
const chipTone = (row: MergeRequestRow) =>
    row.status === 'approved'
        ? 'bg-[#e3f4e8] text-[#1d6b34] dark:bg-green-950 dark:text-green-300'
        : row.status === 'proposed'
          ? 'bg-[#fff4dc] text-[#7a4f00] dark:bg-amber-950 dark:text-amber-300'
          : 'bg-[#fde7e9] text-[#a3121c] dark:bg-red-950 dark:text-red-300';
const shortDate = (value: string | null) =>
    value
        ? new Date(value).toLocaleDateString('en-GB', {
              day: 'numeric',
              month: 'short',
              timeZone: 'Asia/Kuala_Lumpur',
          })
        : '';

// "Ask for a merge": a merge is asked from the record to keep (its lock version and checks live there), so the pop-up
// takes that record's KP number and opens its Record history, where "Merge a duplicate into this record" sends it.
const askOpen = ref(false);
const askNumber = ref('');
const askError = ref('');
const openAsk = () => {
    askNumber.value = '';
    askError.value = '';
    askOpen.value = true;
};
const submitAsk = () => {
    const raw = askNumber.value.trim().toUpperCase();
    const digits = raw.replace(/^KP-?/, '');

    if (!/^\d{1,12}$/.test(digits)) {
        askError.value =
            'Type the KP number of the record to keep, like KP-00000877.';

        return;
    }

    router.visit(
        '/patients/KP-' + digits.padStart(8, '0') + '?tab=history&merge=1',
    );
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
                closeCompare();
            },
        },
    );
};

onBeforeUnmount(() => compareRequest?.abort());
</script>

<template>
    <Head title="Merge requests" />
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 pt-[22px] pb-10 text-[14px] leading-[1.45] text-[#1d1d1f] sm:px-[26px] dark:text-foreground"
    >
        <PatientsFrame
            active="merge"
            :frame-counts="frameCounts"
            :can-see-merge-requests="canSeeMergeRequests ?? true"
        />
        <div class="flex flex-wrap items-start gap-4">
            <!-- Card 1: requests still waiting. -->
            <section
                aria-labelledby="merge-requests-title"
                class="min-w-0 flex-[1_1_480px] rounded-[18px] bg-white p-[14px] dark:bg-card"
                data-testid="merge-requests-card"
            >
                <div class="mb-2 flex items-start justify-between gap-3">
                    <div>
                        <h2
                            id="merge-requests-title"
                            class="text-[15px] font-bold"
                        >
                            Merge requests
                        </h2>
                        <p
                            class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                        >
                            Two records of one person become one. Another person
                            approves.
                        </p>
                    </div>
                    <button
                        v-if="canPropose"
                        type="button"
                        class="shrink-0 rounded-full bg-[#006ae0] px-4 py-2 text-[13px] font-bold text-white hover:bg-[#0058bb]"
                        @click="openAsk"
                    >
                        Ask for a merge
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <div class="min-w-[860px]">
                        <div
                            class="grid grid-cols-[1.4fr_1.4fr_1.6fr_0.9fr_1.1fr_0.7fr] gap-3 border-b border-black/10 px-2.5 py-2 text-[12px] font-semibold text-[#6e6e73] dark:border-white/10 dark:text-zinc-400"
                        >
                            <span>Keep</span><span>Merge into it</span
                            ><span>Reason</span><span>Asked by</span
                            ><span>Status</span><span></span>
                        </div>
                        <div
                            v-for="row in requests.open"
                            :key="row.publicId"
                            class="grid grid-cols-[1.4fr_1.4fr_1.6fr_0.9fr_1.1fr_0.7fr] items-center gap-3 border-b border-black/5 px-2.5 py-3 last:border-0 dark:border-white/5"
                            data-testid="merge-request-row"
                        >
                            <b class="font-bold"
                                >{{ row.keptName }} ·
                                {{ row.keptPatientNumber }}</b
                            >
                            <span
                                >{{ row.mergedName }} ·
                                {{ row.mergedPatientNumber }}</span
                            >
                            <span>{{ row.reason }}</span>
                            <span>{{ row.proposedBy }}</span>
                            <span
                                ><span
                                    class="rounded-full px-[9px] py-0.5 text-[12px] font-bold"
                                    :class="chipTone(row)"
                                    >{{
                                        row.kind === 'unmerge'
                                            ? 'Unmerge waiting'
                                            : decisionLabel(row)
                                    }}</span
                                ></span
                            >
                            <span class="flex flex-wrap justify-end gap-2">
                                <button
                                    v-if="row.canWithdraw"
                                    type="button"
                                    class="text-[13px] font-semibold text-[#a3121c] dark:text-red-400"
                                    @click="decide(row, 'withdraw')"
                                >
                                    Withdraw
                                </button>
                                <button
                                    type="button"
                                    class="text-[13px] font-semibold text-[#006ae0] dark:text-blue-400"
                                    @click="openCompare(row)"
                                >
                                    Compare
                                </button>
                            </span>
                        </div>
                        <p
                            v-if="!requests.open.length"
                            class="px-2.5 py-6 text-center text-[13px] text-[#6e6e73] dark:text-zinc-400"
                        >
                            No merge requests waiting.
                        </p>
                    </div>
                </div>
            </section>

            <!-- Card 2: decided in the last 30 days. -->
            <section
                aria-labelledby="merge-recent-title"
                class="min-w-0 flex-[1_1_480px] rounded-[18px] bg-white p-[14px] dark:bg-card"
                data-testid="merge-recent-card"
            >
                <div class="mb-2">
                    <h2 id="merge-recent-title" class="text-[15px] font-bold">
                        Recent decisions
                    </h2>
                    <p class="text-[12px] text-[#6e6e73] dark:text-zinc-400">
                        Last 30 days
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <div class="min-w-[760px]">
                        <div
                            class="grid grid-cols-[1.4fr_1.4fr_0.9fr_1.1fr_0.9fr] gap-3 border-b border-black/10 px-2.5 py-2 text-[12px] font-semibold text-[#6e6e73] dark:border-white/10 dark:text-zinc-400"
                        >
                            <span>Kept</span><span>Merged into it</span
                            ><span>Decision</span><span>By</span
                            ><span>When</span>
                        </div>
                        <button
                            v-for="row in requests.recent"
                            :key="row.publicId"
                            type="button"
                            class="grid w-full grid-cols-[1.4fr_1.4fr_0.9fr_1.1fr_0.9fr] items-center gap-3 border-b border-black/5 px-2.5 py-3 text-left last:border-0 hover:bg-black/[0.03] dark:border-white/5 dark:hover:bg-white/5"
                            data-testid="merge-recent-row"
                            @click="openCompare(row)"
                        >
                            <b class="font-bold"
                                >{{ row.keptName }} ·
                                {{ row.keptPatientNumber }}</b
                            >
                            <span>{{ row.mergedPatientNumber }}</span>
                            <span
                                ><span
                                    class="rounded-full px-[9px] py-0.5 text-[12px] font-bold"
                                    :class="chipTone(row)"
                                    >{{ decisionLabel(row) }}</span
                                ></span
                            >
                            <span>{{ row.decidedBy ?? row.proposedBy }}</span>
                            <span>{{
                                shortDate(row.decidedAt ?? row.proposedAt)
                            }}</span>
                        </button>
                        <p
                            v-if="!requests.recent.length"
                            class="px-2.5 py-6 text-center text-[13px] text-[#6e6e73] dark:text-zinc-400"
                        >
                            No decisions in the last 30 days.
                        </p>
                    </div>
                </div>
            </section>
        </div>

        <!-- Compare records: the two records, what differs, the checks, then the decision. -->
        <Dialog
            :open="request !== null"
            @update:open="(open) => !open && closeCompare()"
        >
            <DialogContent
                class="max-h-[calc(100vh-48px)] gap-3 overflow-y-auto rounded-[20px] sm:max-w-[640px]"
                data-testid="open-merge-request"
            >
                <template v-if="request">
                    <div>
                        <DialogTitle class="text-[19px] font-bold"
                            >Compare records</DialogTitle
                        >
                        <DialogDescription
                            class="mt-0.5 text-[13px] text-[#6e6e73] dark:text-zinc-400"
                            >Asked by {{ request.proposedBy }} ·
                            {{
                                shortDate(request.proposedAt)
                            }}</DialogDescription
                        >
                    </div>
                    <dl class="grid grid-cols-2 gap-2 text-[13px]">
                        <div
                            class="rounded-[12px] bg-[#f5f5f7] px-3 py-2 dark:bg-muted"
                        >
                            <dt
                                class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                            >
                                Status
                            </dt>
                            <dd class="font-bold">
                                {{ decisionLabel(request) }}
                            </dd>
                        </div>
                        <div
                            class="rounded-[12px] bg-[#f5f5f7] px-3 py-2 dark:bg-muted"
                        >
                            <dt
                                class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                            >
                                Reason
                            </dt>
                            <dd class="font-bold">{{ request.reason }}</dd>
                        </div>
                    </dl>
                    <p
                        v-if="comparing"
                        class="text-[13px] text-[#6e6e73] dark:text-zinc-400"
                    >
                        Comparing the two records…
                    </p>
                    <p
                        v-else-if="compareError"
                        role="alert"
                        class="text-[13px] text-[#a3121c] dark:text-red-400"
                    >
                        {{ compareError }}
                    </p>
                    <template v-else-if="comparison">
                        <!-- The prototype's blocks: each record's lines, then same or differs, then the check. -->
                        <div
                            v-for="block in [
                                {
                                    h: `Record kept: ${comparison.kept.fullName} · ${comparison.kept.patientNumber}`,
                                    side: 'keep' as const,
                                },
                                {
                                    h: `${request.kind === 'unmerge' ? 'Record to split out' : 'Record merged into it'}: ${comparison.other.fullName} · ${comparison.other.patientNumber}`,
                                    side: 'duplicate' as const,
                                },
                            ]"
                            :key="block.side"
                            class="text-[13px]"
                        >
                            <div
                                class="border-b border-black/10 pb-1 text-[12px] font-bold dark:border-white/10"
                            >
                                {{ block.h }}
                            </div>
                            <div
                                v-for="row in compareRows.filter(
                                    (r) => r.label !== 'Name',
                                )"
                                :key="row.label"
                                class="flex justify-between gap-3 border-b border-black/5 py-1.5 dark:border-white/5"
                            >
                                <span>{{ row.label }}</span>
                                <b class="text-right">{{ row[block.side] }}</b>
                            </div>
                        </div>
                        <div class="text-[13px]">
                            <div
                                class="border-b border-black/10 pb-1 text-[12px] font-bold dark:border-white/10"
                            >
                                Same or differs
                            </div>
                            <div
                                v-for="row in compareRows.filter(
                                    (r) => r.same !== null,
                                )"
                                :key="row.label"
                                class="flex justify-between gap-3 border-b border-black/5 py-1.5 dark:border-white/5"
                            >
                                <span>{{ row.label }}</span>
                                <b>{{ row.same ? 'Same' : 'Differs' }}</b>
                            </div>
                        </div>
                        <div
                            v-if="
                                request.kind === 'merge' &&
                                request.status === 'proposed'
                            "
                            class="text-[13px]"
                        >
                            <div
                                class="border-b border-black/10 pb-1 text-[12px] font-bold dark:border-white/10"
                            >
                                Check
                            </div>
                            <ul
                                v-if="blockers.length"
                                class="flex flex-col gap-1.5 py-1.5 text-[#a3121c] dark:text-red-300"
                                data-testid="merge-blockers"
                            >
                                <li
                                    v-for="blocker in blockers"
                                    :key="blocker"
                                    class="flex items-start gap-2"
                                >
                                    <AlertTriangle
                                        aria-hidden="true"
                                        class="mt-0.5 size-4 shrink-0"
                                    />{{ blocker }}
                                </li>
                            </ul>
                            <div
                                v-else
                                class="flex justify-between gap-3 border-b border-black/5 py-1.5 dark:border-white/5"
                            >
                                <span class="flex items-center gap-1.5"
                                    ><Check
                                        aria-hidden="true"
                                        class="size-4 shrink-0 text-[#1d6b34] dark:text-green-400"
                                    />Ready to approve</span
                                ><b>No blocks found</b>
                            </div>
                        </div>
                    </template>
                    <p
                        class="rounded-[10px] bg-[#fff4dc] px-2.5 py-2 text-[12px] text-[#3a3a3c] dark:bg-amber-950 dark:text-amber-200"
                    >
                        A different CA Supervisor or the Director approves. The
                        person who asked cannot.<template
                            v-if="
                                request.kind === 'merge' &&
                                request.status === 'proposed'
                            "
                        >
                            After approval the records are linked and nothing is
                            moved: visits, bills, Panel claims and documents
                            stay where they are.</template
                        >
                    </p>
                    <div
                        v-if="request.status === 'proposed'"
                        class="flex flex-wrap justify-end gap-2"
                    >
                        <template v-if="request.canDecide">
                            <button
                                type="button"
                                class="rounded-full border border-[#a3121c]/30 px-4 py-2 text-[13px] font-bold text-[#a3121c] dark:text-red-400"
                                @click="decide(request, 'reject')"
                            >
                                Reject
                            </button>
                            <button
                                type="button"
                                class="rounded-full bg-[#006ae0] px-4 py-2 text-[13px] font-bold text-white disabled:opacity-50"
                                :disabled="blockers.length > 0"
                                @click="decide(request, 'approve')"
                            >
                                {{
                                    request.kind === 'merge'
                                        ? 'Approve merge'
                                        : 'Approve unmerge'
                                }}
                            </button>
                        </template>
                        <button
                            v-if="request.canWithdraw"
                            type="button"
                            class="rounded-full border border-black/15 px-4 py-2 text-[13px] font-bold dark:border-white/20"
                            @click="decide(request, 'withdraw')"
                        >
                            Withdraw
                        </button>
                        <span
                            v-if="!request.canDecide && !request.canWithdraw"
                            class="rounded-full bg-[#ececf0] px-3 py-1.5 text-[12px] font-bold text-[#48484a] dark:bg-muted dark:text-zinc-300"
                            >Needs another approver</span
                        >
                    </div>
                    <div class="flex justify-end gap-2">
                        <Link
                            v-if="request.keptPatientNumber"
                            :href="
                                '/patients/' +
                                encodeURIComponent(request.keptPatientNumber)
                            "
                            class="rounded-full border border-black/15 px-4 py-2 text-[13px] font-bold dark:border-white/20"
                            >Open record kept</Link
                        >
                        <button
                            type="button"
                            class="rounded-full border border-black/15 px-4 py-2 text-[13px] font-bold dark:border-white/20"
                            @click="closeCompare"
                        >
                            Close
                        </button>
                    </div>
                </template>
            </DialogContent>
        </Dialog>

        <!-- Ask for a merge: name the record to keep; its Record history sends the request. -->
        <Dialog :open="askOpen" @update:open="(open) => (askOpen = open)">
            <DialogContent class="rounded-[20px] sm:max-w-[440px]">
                <div>
                    <DialogTitle class="text-[19px] font-bold"
                        >Ask for a merge</DialogTitle
                    >
                    <DialogDescription
                        class="mt-0.5 text-[13px] text-[#6e6e73] dark:text-zinc-400"
                        >Another person approves. Type the record to keep; its
                        Record history opens with the merge
                        form.</DialogDescription
                    >
                </div>
                <form class="flex flex-col gap-3" @submit.prevent="submitAsk">
                    <label
                        class="flex flex-col gap-1 text-[13px] font-semibold"
                    >
                        Record to keep (KP number)
                        <input
                            v-model="askNumber"
                            required
                            autocomplete="off"
                            placeholder="KP-00000877"
                            class="rounded-full border border-black/15 px-4 py-2 font-normal dark:border-white/20 dark:bg-card"
                            :aria-invalid="askError ? 'true' : undefined"
                        />
                    </label>
                    <p
                        v-if="askError"
                        role="alert"
                        class="text-[13px] text-[#a3121c] dark:text-red-400"
                    >
                        {{ askError }}
                    </p>
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-full border border-black/15 px-4 py-2 text-[13px] font-bold dark:border-white/20"
                            @click="askOpen = false"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            class="rounded-full bg-[#006ae0] px-4 py-2 text-[13px] font-bold text-white"
                        >
                            Open record
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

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
    </main>
</template>
