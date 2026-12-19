<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CircleCheckBig } from '@lucide/vue';
import { ref, watch } from 'vue';
import IssuePrintButton from '@/components/billing/IssuePrintButton.vue';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';

const props = defineProps<{
    open: boolean;
    visitNumber: string;
    branchId: number;
    visitLockVersion: number;
    invoiceLockVersion: number;
    // Clinic operation (owner, 20 Dec 2026, from the prototype): right after the payment the same question opens as
    // "Payment received", with the new receipt and its Print receipt button above Complete Visitation.
    paidReceipt?: {
        number: string;
        amount: string;
        method: string;
        printUrl: string | null;
    } | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const processing = ref(false);
const error = ref('');

watch(
    () => [props.open, props.visitNumber],
    () => {
        error.value = '';
    },
);

const updateOpen = (open: boolean) => {
    if (!processing.value) {
        emit('update:open', open);
    }
};

const submit = () => {
    if (processing.value) {
        return;
    }

    processing.value = true;
    error.value = '';
    router.post(
        `/visits/${encodeURIComponent(props.visitNumber)}/billing/complete`,
        {
            expected_branch_id: props.branchId,
            lock_version: props.invoiceLockVersion,
            visit_lock_version: props.visitLockVersion,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                error.value =
                    Object.values(errors)[0] ??
                    'The Visit could not be completed.';
            },
            onSuccess: () => {
                emit('update:open', false);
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
        :title="
            paidReceipt
                ? 'Payment received'
                : `Complete Visitation ${visitNumber}?`
        "
        :description="
            paidReceipt
                ? `Print the receipt for the patient, then complete Visitation ${visitNumber}. This preserves the finalized financial evidence and closes ordinary Visit editing.`
                : 'This preserves the finalized financial evidence and closes ordinary Visit editing.'
        "
        confirm-label="Complete Visitation"
        processing-label="Completing…"
        :processing="processing"
        :error="error"
        @update:open="updateOpen"
        @confirm="submit"
    >
        <template #icon><CircleCheckBig class="size-5" /></template>
        <div
            v-if="paidReceipt"
            class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-success-wash px-4 py-3 text-sm"
            data-testid="payment-received"
        >
            <div class="min-w-0">
                <p class="font-semibold tabular-nums">
                    Paid {{ paidReceipt.amount }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ paidReceipt.number }} · {{ paidReceipt.method }}
                </p>
            </div>
            <IssuePrintButton
                v-if="paidReceipt.printUrl"
                :url="paidReceipt.printUrl"
                label="Print receipt"
                return-to="billing"
            />
        </div>
    </OperationalConfirmDialog>
</template>
