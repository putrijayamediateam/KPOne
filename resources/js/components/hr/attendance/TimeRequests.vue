<script setup lang="ts">
// Corrections and overtime in one list (owner, 28 Dec 2026, prototype Idea 22): one Approve a row, everything else in the
// request's pop-up. The small question before an overtime decision is here; a correction's is on the page.
import { CalendarCheck, CalendarX, Undo2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrSteps from '@/components/hr/HrSteps.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import type { Correction } from '@/composables/hr/useAttendancePage';
import { useOvertimeDecision } from '@/composables/hr/useOvertimeDecision';
import { dots, HR_CHIP, HR_LINK, HR_NOTE, HR_ROW, HR_TABLE } from '@/lib/hr-ui';
import type {
    OvertimeOptions,
    OvertimeRequestRow,
    OvertimeTabData,
} from './types';

const props = defineProps<{
    /** The list to show; null keeps only the pop-ups, for a request opened from the day. */
    view: 'decide' | 'decided' | 'mine' | null;
    data: Omit<OvertimeTabData, 'summary' | 'prevMonth' | 'nextMonth'>;
    pending: Correction[];
    decided: Correction[];
    options: OvertimeOptions;
    error?: string;
    /** What to do next when a person has no request of their own. */
    empty?: string;
    /** The day the page is on, so a decision comes back to it. */
    query: Record<string, string | number | undefined>;
}>();
const emit = defineEmits<{
    decide: [correction: Correction, approve: boolean];
    withdraw: [correction: Correction];
}>();

const {
    dialog,
    open,
    title,
    confirmLabel,
    needsReason,
    reasonOptions,
    confirm,
    withdrawing,
    withdraw,
    description,
} = useOvertimeDecision(props);

type Request = Correction | OvertimeRequestRow;
const isOvertime = (r: Request): r is OvertimeRequestRow =>
    'minutesRequested' in r;
const list = computed<Request[]>(() =>
    props.view === 'decide'
        ? [...props.pending, ...props.data.pending]
        : [...props.decided, ...props.data.decided],
);
const what = (r: Request) =>
    isOvertime(r)
        ? dots(r.approvedLabel ?? r.requestedLabel, r.dayTypeLabel)
        : r.kindLabel;
const tone = (r: Request) =>
    r.status === 'pending'
        ? HR_CHIP.amber
        : r.status === 'approved'
          ? HR_CHIP.green
          : HR_CHIP.grey;

const canTakeBack = (r: Request) =>
    isOvertime(r) ? r.canWithdraw : r.canCancel;

const opened = ref(false);
const request = ref<Request | null>(null);
const show = (r: Request) => {
    request.value = r;
    opened.value = true;
};
defineExpose({ show });
const facts = computed(() => {
    const r = request.value;

    if (!r) {
        return [];
    }

    return (
        isOvertime(r)
            ? [
                  ['Asked for', r.requestedLabel],
                  ['Approved', r.approvedLabel],
                  ['Day', r.dayTypeLabel],
                  ['That week', dots(r.week?.label, r.week?.chip)],
                  ['Reason', r.reason],
                  ['Note', r.note],
                  ['Decision', r.decisionReason],
              ]
            : [
                  ['What to correct', r.kindLabel],
                  ...r.compare.split(' · ').map((part) => part.split(': ')),
                  ['Reason', r.reason],
                  ['Note', r.note],
              ]
    ).filter(([, value]) => value) as [string, string][];
});
const steps = computed(() => {
    const r = request.value;

    if (!r) {
        return [];
    }

    return [
        {
            text: `Asked by ${isOvertime(r) ? r.requestedBy : r.proposedBy}`,
            done: true,
        },
        r.status === 'pending'
            ? {
                  text: 'Waiting for a decision',
                  chip: { text: 'Now', tone: 'amber' as const },
                  done: false,
              }
            : {
                  text: r.statusLabel,
                  done: true,
                  refused: r.status !== 'approved',
              },
    ];
});
const act = (mode: 'approve' | 'reject' | 'reverse', r: Request) => {
    opened.value = false;

    if (isOvertime(r)) {
        open(r, mode);
    } else {
        emit('decide', r, mode === 'approve');
    }
};
const takeBack = (r: Request) => {
    opened.value = false;

    if (isOvertime(r)) {
        withdraw(r);
    } else {
        emit('withdraw', r);
    }
};
</script>

<template>
    <div v-if="view" class="flex flex-col gap-3" data-test="overtime-tab">
        <ErrorState v-if="error && !dialog.open" :message="error" />
        <p v-if="!data.ready" class="text-[13px] text-muted-foreground">
            Overtime is not set up yet. Save the overtime settings first.
        </p>
        <EmptyState
            v-if="list.length === 0"
            :title="
                view === 'mine'
                    ? 'No requests yet.'
                    : view === 'decide'
                      ? 'Nothing is waiting.'
                      : `Nothing was decided for ${data.monthLabel}.`
            "
            :description="empty ?? ''"
        />
        <OperationalTable
            v-else
            label="Corrections and overtime"
            :columns="5"
            fit
            min-width="760px"
            :class="HR_TABLE"
        >
            <template #head>
                <tr>
                    <th scope="col">Type</th>
                    <th scope="col">Person</th>
                    <th scope="col">Asked for</th>
                    <th scope="col">Status</th>
                    <th scope="col"><span class="sr-only">Action</span></th>
                </tr>
            </template>
            <template #body>
                <tr
                    v-for="r in list"
                    :key="r.publicId"
                    class="cursor-pointer"
                    data-test="time-request-row"
                    @click="show(r)"
                >
                    <td>
                        <span
                            :class="
                                isOvertime(r) ? HR_CHIP.purple : HR_CHIP.blue
                            "
                            >{{
                                isOvertime(r) ? 'Overtime' : 'Correction'
                            }}</span
                        >
                    </td>
                    <td>
                        <button
                            type="button"
                            class="cursor-pointer text-left font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            @click.stop="show(r)"
                        >
                            {{ r.person }}
                        </button>
                        <span
                            class="block text-[12.5px] text-muted-foreground"
                            >{{ r.branch }}</span
                        >
                    </td>
                    <td class="tabular-nums">
                        {{ what(r) }}
                        <span
                            class="block text-[12.5px] text-muted-foreground"
                            >{{
                                dots(
                                    r.dayLabel,
                                    isOvertime(r) ? r.reason : r.compare,
                                )
                            }}</span
                        >
                    </td>
                    <td>
                        <span :class="tone(r)" class="!whitespace-normal">{{
                            r.status === 'pending' ? 'Waiting' : r.statusLabel
                        }}</span>
                        <span
                            v-if="
                                isOvertime(r) &&
                                (r.hoursChanged || r.week?.chip)
                            "
                            class="mt-0.5 block text-[12.5px] text-muted-foreground"
                            >{{
                                r.hoursChanged
                                    ? 'Hours changed after approval'
                                    : r.week?.chip
                            }}</span
                        >
                    </td>
                    <td class="text-right">
                        <Button
                            v-if="r.canDecide"
                            :class="HR_ROW"
                            @click.stop="act('approve', r)"
                            >Approve<span class="sr-only">
                                {{ isOvertime(r) ? 'overtime' : 'correction' }}
                                for {{ r.person }}</span
                            ></Button
                        >
                    </td>
                </tr>
            </template>
        </OperationalTable>
    </div>

    <HrFormDialog
        v-if="request"
        v-model:open="opened"
        :title="request.person"
        :hero="{
            label: isOvertime(request) ? 'Overtime' : 'Time correction',
            value: what(request),
            detail: dots(request.dayLabel, request.branch),
        }"
        data-test="time-request"
    >
        <dl class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            <div
                v-for="[label, value] in facts"
                :key="label"
                class="min-w-0 rounded-[14px] bg-muted/60 px-3 py-2.5"
            >
                <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                <dd
                    class="text-[14px] font-semibold [overflow-wrap:anywhere] tabular-nums"
                >
                    {{ value }}
                </dd>
            </div>
        </dl>
        <p
            v-if="isOvertime(request) && request.hoursChanged"
            class="rounded-[12px] bg-warning-wash px-3.5 py-2.5 text-[13px] text-warning"
        >
            Hours changed after approval. {{ request.changedLabel }}
        </p>
        <p
            v-if="
                request.status === 'pending' &&
                !request.canDecide &&
                !canTakeBack(request)
            "
            :class="HR_NOTE"
        >
            Someone else decides this one.
        </p>
        <HrSteps title="Progress" :steps="steps" />
        <template
            v-if="
                canTakeBack(request) ||
                (isOvertime(request) && request.canReverse)
            "
            #more
        >
            <button
                v-if="canTakeBack(request)"
                type="button"
                :class="HR_LINK.red"
                :disabled="withdrawing !== ''"
                @click="takeBack(request)"
            >
                Withdraw this request
            </button>
            <button
                v-else
                type="button"
                :class="HR_LINK.red"
                @click="act('reverse', request)"
            >
                Reverse approved overtime
            </button>
        </template>
        <template #foot>
            <template v-if="request.canDecide">
                <Button
                    variant="outline"
                    class="text-destructive hover:text-destructive"
                    @click="act('reject', request)"
                    >Reject…</Button
                >
                <Button @click="act('approve', request)">Approve</Button>
            </template>
            <Button v-else variant="outline" @click="opened = false"
                >Close</Button
            >
        </template>
    </HrFormDialog>

    <OperationalConfirmDialog
        v-model:open="dialog.open"
        :title="title"
        :description="description"
        :hero="{
            label: 'Overtime asked',
            value: `${dialog.target?.minutesRequested ?? 0} min`,
            detail: `${dialog.target?.person ?? ''} · ${dialog.target?.dayLabel ?? ''} · ${dialog.target?.dayTypeLabel ?? ''}`,
        }"
        :destructive="dialog.mode !== 'approve'"
        :confirm-label="confirmLabel"
        processing-label="Saving…"
        :processing="dialog.processing"
        :error="dialog.error"
        @confirm="confirm"
    >
        <template #icon>
            <CalendarCheck v-if="dialog.mode === 'approve'" class="size-5" />
            <Undo2 v-else-if="dialog.mode === 'reverse'" class="size-5" />
            <CalendarX v-else class="size-5" />
        </template>
        <div
            v-if="dialog.mode === 'approve'"
            class="grid gap-1"
            data-test="overtime-approve-minutes"
        >
            <Label for="overtime-approve-minutes">Minutes to approve *</Label>
            <Input
                id="overtime-approve-minutes"
                v-model="dialog.minutes"
                inputmode="numeric"
                class="min-h-11 w-40 sm:min-h-9"
                aria-describedby="overtime-approve-help"
            />
            <p id="overtime-approve-help" class="text-xs text-muted-foreground">
                Asked for {{ dialog.target?.minutesRequested }} min. Lower it to
                approve fewer minutes; it is never raised.
            </p>
        </div>
        <p
            v-if="dialog.mode === 'approve' && dialog.target?.lockedMonth"
            class="text-sm"
            data-test="overtime-locked-month"
        >
            {{ dialog.target.lockedMonth }}'s payroll is already locked: after
            approving, add this on an adjustment run.
        </p>
        <p
            v-if="dialog.mode === 'reverse' && dialog.target?.paidIn"
            class="text-sm"
            data-test="overtime-paid-in"
        >
            Paid in the locked {{ dialog.target.paidIn }}. Reversing it does not
            change that run or its payslip: add a recovery on an adjustment run.
        </p>
        <div v-if="needsReason" class="grid gap-2" data-test="overtime-reason">
            <Label for="overtime-decision-reason">Reason *</Label>
            <OperationalSelect
                id="overtime-decision-reason"
                v-model="dialog.reason"
                :options="reasonOptions"
                label="Reason"
                placeholder="Choose a reason"
            />
        </div>
    </OperationalConfirmDialog>
</template>
