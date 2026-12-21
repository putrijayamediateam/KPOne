<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { PatientBoardRow, QueueRow } from '@/types';
const props = defineProps<{
    row: PatientBoardRow;
    branchId: number;
    from: 'queue' | 'registration';
}>();
const emit = defineEmits<{ changed: [] }>();
const open = ref(false);
const reason = ref('');
const error = ref('');
const busy = ref(false);
const panelNote = ref('');
let key = '';
// Owner, 4 Dec 2026: while clearing the flag the CA records the Panel balance as the visit's Panel note.
const canNote = computed(
    () =>
        !!props.row.callHold?.active &&
        props.row.can.update &&
        props.row.coverageLabel !== 'Self-pay',
);
const reasons = [
    ['awaiting_panel_confirmation', 'Awaiting Panel confirmation'],
    ['awaiting_patient_details', 'Awaiting patient details'],
    ['awaiting_payment_or_deposit', 'Awaiting payment or deposit'],
    ['other_administrative', 'Other administrative'],
];
watch(
    () => [
        props.branchId,
        props.row.callHold?.id,
        props.row.callHold?.lockVersion,
    ],
    () => {
        open.value = false;
        reason.value = '';
        key = '';
        error.value = '';
    },
);
watch(open, (value) => {
    if (value) {
        panelNote.value = props.row.panelNote ?? '';
    }
});
watch([reason, panelNote], () => {
    key = '';
});
const submit = () => {
    if (busy.value) {
        return;
    }

    const clear = props.row.callHold?.active;

    if (!clear && !reason.value) {
        error.value = 'Select a reason.';

        return;
    }

    key ||= crypto.randomUUID();
    busy.value = true;
    error.value = '';
    const entry = props.row.source as QueueRow;
    let succeeded = false;
    const note =
        canNote.value && panelNote.value.trim() !== (props.row.panelNote ?? '')
            ? {
                  panel_note: panelNote.value,
                  visit_lock_version: entry.visitLockVersion,
              }
            : {};
    router.visit(
        `/visits/${encodeURIComponent(props.row.visitNumber)}/queue/readiness`,
        {
            method: clear ? 'patch' : 'post',
            data: {
                expected_branch_id: props.branchId,
                queue_lock_version: entry.queueLockVersion,
                ...(clear
                    ? {
                          lock_version: props.row.callHold?.lockVersion,
                          call_hold_id: props.row.callHold?.id,
                          ...note,
                      }
                    : { reason_code: reason.value }),
                idempotency_key: key,
                from: props.from,
            },
            preserveScroll: true,
            preserveState: props.from === 'registration',
            onError: (errors) => {
                error.value = Object.values(errors)[0] ?? 'The action failed.';
            },
            onSuccess: () => {
                open.value = false;
                succeeded = true;
            },
            onFinish: () => {
                busy.value = false;

                if (succeeded) {
                    emit('changed');
                }
            },
        },
    );
};
</script>
<template>
    <Button
        v-if="
            row.statusTone === 'waiting' &&
            (row.callHold?.active
                ? row.callHold.canClear
                : row.callHold?.canSet)
        "
        type="button"
        variant="outline"
        class="h-auto min-h-11 w-full py-2 text-xs leading-4 whitespace-normal lg:min-h-7 lg:w-auto lg:rounded-full lg:px-3 lg:py-0.5"
        @click="open = true"
    >
        {{ row.callHold?.active ? 'Ready to be called' : 'Mark not ready' }}
    </Button>
    <Dialog v-model:open="open">
        <DialogContent
            :show-close-button="false"
            class="max-h-[90dvh] overflow-y-auto"
        >
            <DialogHeader>
                <DialogTitle>{{
                    row.callHold?.active
                        ? 'Ready to be called?'
                        : 'Not ready to call'
                }}</DialogTitle>
                <DialogDescription>{{
                    row.callHold?.active
                        ? 'Clear this flag when the issue is resolved. The doctor will be notified.'
                        : 'Select an administrative reason. The queue order and patient number stay unchanged.'
                }}</DialogDescription>
            </DialogHeader>
            <p v-if="row.callHold?.active" class="break-words">
                {{ row.callHold.reason }}
            </p>
            <label v-if="canNote" class="grid gap-2"
                ><span>Panel note (optional)</span>
                <textarea
                    v-model="panelNote"
                    maxlength="500"
                    rows="3"
                    placeholder="For example: Balance RM 120 on the Panel portal"
                    class="w-full rounded-md border bg-background px-3 py-2 text-sm"
                    data-testid="readiness-panel-note"
                ></textarea>
                <span class="text-xs text-muted-foreground"
                    >The doctor sees this note in the Payment column.</span
                >
            </label>
            <label v-else class="grid gap-2"
                ><span>Reason</span>
                <select
                    v-model="reason"
                    class="min-h-11 w-full rounded-md border bg-background px-3"
                >
                    <option value="">Select a reason</option>
                    <option
                        v-for="item in reasons"
                        :key="item[0]"
                        :value="item[0]"
                    >
                        {{ item[1] }}
                    </option>
                </select>
            </label>
            <p v-if="error" role="alert" class="text-sm text-destructive">
                {{ error }}
            </p>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11"
                    :disabled="busy"
                    @click="open = false"
                    >Cancel</Button
                >
                <Button
                    type="button"
                    class="min-h-11"
                    :disabled="busy"
                    @click="submit"
                    >Confirm</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
