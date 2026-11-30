<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/ui/status';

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

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patients', href: '/patients' },
            { title: 'Merge requests' },
        ],
    },
});
const showSide = ref(true);
defineProps<{
    requests: { open: MergeRequestRow[]; recent: MergeRequestRow[] };
}>();

const branchId = (
    usePage().props.branchContext as { active?: { id: number } } | undefined
)?.active?.id;
const formatTime = (value: string | null) =>
    value
        ? new Intl.DateTimeFormat('en-MY', {
              dateStyle: 'medium',
              timeStyle: 'short',
              timeZone: 'Asia/Kuala_Lumpur',
          }).format(new Date(value))
        : '';
const statusLabel: Record<MergeRequestRow['status'], string> = {
    proposed: 'Waiting',
    approved: 'Approved',
    rejected: 'Rejected',
    withdrawn: 'Withdrawn',
};
const decide = (
    request: MergeRequestRow,
    action: 'approve' | 'reject' | 'withdraw',
) => {
    const question =
        action === 'approve'
            ? request.kind === 'merge'
                ? `Approve merging ${request.mergedPatientNumber} into ${request.keptPatientNumber}?`
                : `Approve unmerging ${request.mergedPatientNumber} from ${request.keptPatientNumber}?`
            : action === 'reject'
              ? 'Reject this request?'
              : 'Withdraw your request?';

    if (!confirm(question)) {
        return;
    }

    router.post(
        `/patient-merges/${request.publicId}/${action}`,
        { expected_branch_id: branchId, lock_version: request.lockVersion },
        { preserveScroll: true },
    );
};
</script>

<template>
    <Head title="Merge requests" />
    <!-- Clean Look port (demo PatientMerge, the Merge requests tab): title, two tiles, guidance, list cards, side cards. -->
    <main
        class="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <header class="flex flex-wrap items-center gap-3">
            <h1
                class="text-[26px] font-semibold tracking-[-0.02em] text-foreground"
            >
                Merge requests
            </h1>
            <span class="text-[13px] text-muted-foreground"
                >Duplicate patient merges and unmerges</span
            >
            <Button
                type="button"
                variant="ghost"
                class="ml-auto rounded-full bg-muted hover:bg-muted/70"
                :aria-expanded="showSide ? 'true' : 'false'"
                @click="showSide = !showSide"
                >{{
                    showSide ? 'Hide helpful info' : 'Show helpful info'
                }}</Button
            >
        </header>
        <div class="flex flex-wrap items-start gap-5">
            <div class="flex min-w-0 flex-[999_1_640px] flex-col gap-4">
                <div class="grid grid-cols-2 gap-3">
                    <div
                        class="flex min-w-0 flex-wrap items-baseline gap-x-2 rounded-[14px] border bg-card px-4 py-3 shadow-card"
                    >
                        <span class="text-[20px] font-semibold tabular-nums">{{
                            requests.open.length
                        }}</span>
                        <span class="text-[13px] text-muted-foreground"
                            >merge requests</span
                        >
                    </div>
                    <div
                        class="flex min-w-0 flex-wrap items-baseline gap-x-2 rounded-[14px] border bg-card px-4 py-3 shadow-card"
                    >
                        <span class="text-[20px] font-semibold tabular-nums">{{
                            requests.recent.length
                        }}</span>
                        <span class="text-[13px] text-muted-foreground"
                            >recent merge decisions</span
                        >
                    </div>
                </div>
                <p class="text-[13px] text-muted-foreground">
                    Duplicate patient merges and unmerges waiting for a second
                    person. Nothing changes until a different CA Supervisor or
                    Director approves.
                </p>

                <section
                    class="overflow-hidden rounded-[14px] border bg-card shadow-card"
                >
                    <h2 class="px-5 pt-4 pb-2 text-[15px] font-semibold">
                        Waiting for approval
                    </h2>
                    <p
                        v-if="!requests.open.length"
                        class="px-5 pb-5 text-[13px] text-muted-foreground"
                    >
                        No requests are waiting.
                    </p>
                    <div
                        v-for="request in requests.open"
                        :key="request.publicId"
                        class="flex flex-col gap-3 border-t px-5 py-3.5 text-sm md:flex-row md:items-center md:justify-between"
                        data-testid="open-merge-request"
                    >
                        <div class="min-w-0 space-y-1 break-words">
                            <div>
                                <span class="font-medium">{{
                                    request.kind === 'merge'
                                        ? 'Merge'
                                        : 'Unmerge'
                                }}</span>
                                {{ ' ' }}
                                <Link
                                    v-if="request.mergedPatientNumber"
                                    class="font-mono text-link underline"
                                    :href="
                                        '/patients/' +
                                        encodeURIComponent(
                                            request.mergedPatientNumber,
                                        )
                                    "
                                    >{{ request.mergedPatientNumber }}</Link
                                >
                                ({{ request.mergedName }})
                                {{ request.kind === 'merge' ? 'into' : 'from' }}
                                <Link
                                    v-if="request.keptPatientNumber"
                                    class="font-mono text-link underline"
                                    :href="
                                        '/patients/' +
                                        encodeURIComponent(
                                            request.keptPatientNumber,
                                        )
                                    "
                                    >{{ request.keptPatientNumber }}</Link
                                >
                                ({{ request.keptName }})
                            </div>
                            <div class="text-muted-foreground">
                                {{ request.reason }} · proposed by
                                {{ request.proposedBy }} ·
                                {{ formatTime(request.proposedAt) }}
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <template v-if="request.canDecide">
                                <Button
                                    class="rounded-full max-lg:min-h-11"
                                    @click="decide(request, 'approve')"
                                    >Approve</Button
                                >
                                <Button
                                    variant="ghost"
                                    class="rounded-full bg-muted hover:bg-muted/70 max-lg:min-h-11"
                                    @click="decide(request, 'reject')"
                                    >Reject</Button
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
                                class="text-[12.5px] text-muted-foreground"
                                >Waiting for a different CA Supervisor or
                                Director.</span
                            >
                        </div>
                    </div>
                </section>

                <section
                    class="overflow-hidden rounded-[14px] border bg-card shadow-card"
                >
                    <h2 class="px-5 pt-4 pb-2 text-[15px] font-semibold">
                        Recent decisions
                    </h2>
                    <p
                        v-if="!requests.recent.length"
                        class="px-5 pb-5 text-[13px] text-muted-foreground"
                    >
                        No decisions yet.
                    </p>
                    <div
                        v-for="request in requests.recent"
                        :key="request.publicId"
                        class="flex flex-col gap-1 border-t px-5 py-3.5 text-sm md:flex-row md:justify-between"
                    >
                        <div class="min-w-0 break-words">
                            <span class="font-medium">{{
                                request.kind === 'merge' ? 'Merge' : 'Unmerge'
                            }}</span>
                            {{ ' ' }}
                            <span class="font-mono">
                                {{ request.mergedPatientNumber }}</span
                            >
                            {{ request.kind === 'merge' ? 'into' : 'from' }}
                            <span class="font-mono">{{
                                request.keptPatientNumber
                            }}</span>
                            · {{ request.reason }}
                        </div>
                        <div
                            class="flex flex-wrap items-center gap-2 text-[13px] text-muted-foreground"
                        >
                            <StatusBadge
                                :status="request.status"
                                :label="statusLabel[request.status]"
                                :tone="
                                    request.status === 'approved'
                                        ? 'success'
                                        : request.status === 'rejected'
                                          ? 'danger'
                                          : 'neutral'
                                "
                            />
                            by {{ request.decidedBy }} ·
                            {{ formatTime(request.decidedAt) }}
                        </div>
                    </div>
                </section>
            </div>
            <aside
                v-if="showSide"
                aria-label="Helpful information"
                class="flex w-full min-w-0 flex-[1_1_280px] flex-col gap-3 lg:max-w-[320px]"
            >
                <section
                    class="rounded-[14px] border bg-card px-5 py-4 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">About this tab</h2>
                    <p class="mt-1 text-[13px] text-muted-foreground">
                        Keep ← duplicate. A different person (CA Supervisor or
                        Director) approves; you never decide a request you
                        proposed.
                    </p>
                </section>
                <section
                    class="rounded-[14px] border bg-card px-5 py-4 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">Today at a glance</h2>
                    <dl class="mt-1 text-[13.5px]">
                        <div
                            class="flex min-h-9 items-center justify-between border-t"
                        >
                            <dt>Merge requests</dt>
                            <dd class="tabular-nums">
                                {{ requests.open.length }}
                            </dd>
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between border-t"
                        >
                            <dt>Recent merge decisions</dt>
                            <dd class="tabular-nums">
                                {{ requests.recent.length }}
                            </dd>
                        </div>
                    </dl>
                </section>
            </aside>
        </div>
    </main>
</template>
