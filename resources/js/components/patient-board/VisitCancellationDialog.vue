<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import type { PatientBoardRow } from '@/types';

const props = defineProps<{
    open: boolean;
    row: PatientBoardRow | null;
    branchId: number;
    visitLockVersion: number | null;
    queueLockVersion: number | null;
}>();
const emit = defineEmits<{ 'update:open': [value: boolean]; completed: [] }>();
const reason = ref('');
// The same quick reasons as Visit details; they fill the box and the reason stays free text (server rule unchanged).
const quickReasons = [
    'Patient left before consultation',
    'Registered twice',
    'Wrong branch',
];
const error = ref('');
const processing = ref(false);

watch(
    () => props.open,
    (open) => {
        if (open) {
            reason.value = '';
            error.value = '';
        }
    },
);

const submit = () => {
    if (!props.row || !props.visitLockVersion || processing.value) {
        return;
    }

    processing.value = true;
    error.value = '';
    router.patch(
        `/visits/${encodeURIComponent(props.row.visitNumber)}/cancel`,
        {
            expected_branch_id: props.branchId,
            lock_version: props.visitLockVersion,
            queue_lock_version: props.queueLockVersion,
            cancellation_reason: reason.value,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                error.value =
                    Object.values(errors)[0] ?? 'Visit cancellation failed.';
            },
            onSuccess: () => {
                emit('update:open', false);
                emit('completed');
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};
</script>

<template>
    <OperationalConfirmDialog
        :open="open"
        title="Cancel this visit?"
        description="Choose or write why. The record is kept."
        :hero="{
            label: row?.queueNumber ? 'Queue number' : 'Visit',
            value: row?.queueNumber ?? row?.visitNumber,
            detail: row?.patientName,
        }"
        confirm-label="Cancel Visit"
        cancel-label="Keep Visit"
        processing-label="Cancelling…"
        destructive
        :confirm-disabled="!reason.trim()"
        :processing="processing"
        :error="error"
        @update:open="emit('update:open', $event)"
        @confirm="submit"
    >
        <div class="flex flex-wrap gap-2" data-testid="cancel-quick-reasons">
            <button
                v-for="quick in quickReasons"
                :key="quick"
                type="button"
                class="rounded-full border px-3 py-1 text-xs font-medium hover:bg-muted"
                :aria-pressed="reason === quick"
                @click="reason = quick"
            >
                {{ quick }}
            </button>
        </div>
        <label class="grid gap-1 text-sm">
            <span>Cancellation reason</span>
            <textarea
                v-model="reason"
                maxlength="500"
                rows="4"
                class="rounded-md border bg-background p-3"
            />
        </label>
    </OperationalConfirmDialog>
</template>
