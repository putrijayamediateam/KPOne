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
    // Rebuild page 3 (owner, 21 Dec 2026): the visit pop-up shows the prototype's "Not ready to call" select instead
    // of the button; a reason saves at once, "Ready to call" clears (through the dialog when a Panel note may be added).
    variant?: 'button' | 'select';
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
const shown = computed(
    () =>
        props.row.statusTone === 'waiting' &&
        (props.row.callHold?.active
            ? props.row.callHold.canClear
            : props.row.callHold?.canSet),
);
const activeCode = computed(
    () =>
        reasons.find((item) => item[1] === props.row.callHold?.reason)?.[0] ??
        'current',
);
const pick = (event: Event) => {
    const select = event.target as HTMLSelectElement;
    const value = select.value;

    if (props.row.callHold?.active) {
        if (value !== '') {
            // Another reason replaces the active flag in one step.
            submit(value);

            return;
        }

        if (canNote.value) {
            select.value = activeCode.value;
            open.value = true;

            return;
        }
    } else {
        if (value === '') {
            return;
        }

        reason.value = value;
    }

    submit();
};
const submit = (replaceWith?: string) => {
    if (busy.value) {
        return;
    }

    const clear = props.row.callHold?.active && !replaceWith;

    if (!clear && !replaceWith && !reason.value) {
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
                    : replaceWith
                      ? {
                            reason_code: replaceWith,
                            replace_call_hold_id: props.row.callHold?.id,
                            lock_version: props.row.callHold?.lockVersion,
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
    <label v-if="variant === 'select' && shown" class="block w-full"
        ><span
            class="mb-1 block text-[12px] font-semibold text-[#3a3a3c] dark:text-foreground/80"
            >Not ready to call</span
        >
        <select
            :value="row.callHold?.active ? activeCode : ''"
            :disabled="busy"
            class="h-10 w-full rounded-[10px] border-[1px] border-solid border-[#c7c7cc] bg-card px-3 dark:border-white/20"
            data-testid="readiness-select"
            @change="pick"
        >
            <option value="">Ready to call</option>
            <option v-for="item in reasons" :key="item[0]" :value="item[0]">
                {{ item[1] }}
            </option>
        </select>
        <span
            v-if="error && !open"
            role="alert"
            class="mt-1 block text-sm text-destructive"
            >{{ error }}</span
        >
    </label>
    <Button
        v-else-if="variant !== 'select' && shown"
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
                    @click="submit()"
                    >Confirm</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
