<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import type { RefundsContext } from '@/types/billing';
import { myr, toSen } from '@/types/billing';

/**
 * BIL-6: money handed back to the patient for a reversed receipt. One person records it; someone else approves
 * or rejects it. It never changes the invoice or the receipt.
 * BIL-10: after completion, part or all of a posted receipt; once approved, an invoice credit of the same amount
 * lowers the invoice so nothing becomes due again. The receipt itself never changes.
 */
const props = defineProps<{
    refunds: RefundsContext;
    base: string;
    manage?: boolean;
    /** BIL-16: the Correct a receipt panel is shown below, so point staff to it. */
    correctionsBelow?: boolean;
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const forms = reactive<
    Record<
        string,
        { method: string; reason: string; amount: string; key: string }
    >
>({});
const rejectReason = reactive<Record<string, string>>({});
const busy = reactive<Record<string, boolean>>({});
// The receipt whose form or decision was sent last, so its error shows beside it.
const lastSent = ref<string | null>(null);
const form = (publicId: string) =>
    (forms[publicId] ??= {
        method: '',
        reason: '',
        amount: '',
        key: crypto.randomUUID(),
    });
const errorMessage = computed(
    () =>
        errors.value.refund ??
        errors.value.reason_code ??
        errors.value.amount_sen ??
        errors.value.payment_method_id ??
        errors.value.expected_branch_id ??
        errors.value.idempotency_key,
);
const stateText = {
    waiting: 'Waiting for approval',
    approved: 'Approved',
    rejected: 'Rejected',
} as const;

const send = (
    id: string,
    receipt: string,
    url: string,
    data: Record<string, unknown>,
    after?: () => void,
) => {
    busy[id] = true;
    lastSent.value = receipt;
    router.post(
        url,
        {
            expected_branch_id: page.props.branchContext?.active?.id ?? 0,
            return_to: props.manage ? 'payments' : 'billing',
            ...data,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                delete forms[id];
                after?.();
            },
            onFinish: () => {
                busy[id] = false;
            },
        },
    );
};
// UI-P0-8 (S-02): the typed refund amount is checked as you type with the server's own rules and words
// (RefundService::recordAfterCompletion: a whole number of sen, at least 1, not more than is left), so an empty
// or bad amount is never sent as null.
const amountProblem = (receipt: {
    publicId: string;
    refundableSen: number;
}) => {
    const text = form(receipt.publicId).amount.trim();

    if (text === '') {
        return '';
    }

    const sen = toSen(text);

    if (sen === null) {
        return 'Enter an amount like 12.50.';
    }

    if (BigInt(sen) < 1n) {
        return 'Enter the amount given back.';
    }

    return BigInt(sen) > BigInt(receipt.refundableSen)
        ? 'This is more than is left to refund on this receipt.'
        : '';
};
const record = (receipt: string, afterCompletion: boolean) => {
    const f = form(receipt);

    if (afterCompletion && toSen(f.amount) === null) {
        return;
    }

    send(receipt, receipt, `${props.base}/refunds/${receipt}`, {
        payment_method_id: Number(f.method),
        reason_code: f.reason,
        ...(afterCompletion ? { amount_sen: toSen(f.amount) } : {}),
        idempotency_key: f.key,
    });
};
// UI-P0-1: a refund decision is final, so it is confirmed first; one key per attempt, so a retry is not a second decision.
type Pending = {
    receipt: string;
    refund: string;
    receiptNumber: string;
    amountSen: number;
    decision: 'approved' | 'rejected';
};
const pending = ref<Pending | null>(null);
const decisionKeys = reactive<Record<string, string>>({});
const decide = () => {
    if (!pending.value) {
        return;
    }

    const { receipt, refund, decision } = pending.value;
    decisionKeys[refund] ??= crypto.randomUUID();
    send(
        refund,
        receipt,
        `${props.base}/refunds/${refund}/${decision}`,
        {
            reason_code:
                decision === 'rejected' ? rejectReason[refund] || null : null,
            idempotency_key: decisionKeys[refund],
        },
        () => {
            delete decisionKeys[refund];
            pending.value = null;
        },
    );
};
</script>

<template>
    <section
        class="rounded-[20px] bg-white px-5 py-4 text-[13px] shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:bg-card dark:ring-1 dark:ring-white/5"
        data-testid="receipt-refunds"
    >
        <header class="pb-2">
            <h2 class="text-[15px] font-semibold">Refunds</h2>
            <p
                v-if="refunds.visitCompleted"
                class="text-xs text-muted-foreground"
                data-testid="refund-after-completion-note"
            >
                Give back part or all of what the patient paid on a receipt.
                Someone else must approve it. Once approved, the invoice is
                lowered by the same amount, so nothing becomes due again. The
                receipt does not change.
            </p>
            <p
                v-if="refunds.visitCompleted && correctionsBelow"
                class="text-xs text-muted-foreground"
                data-testid="refund-corrections-pointer"
            >
                If the receipt was entered wrongly, use Correct a receipt below.
            </p>
            <!-- One explainer at a time: this one is for an open visit only (a completed visit has its own above). -->
            <p
                v-if="!refunds.visitCompleted"
                class="text-xs text-muted-foreground"
                data-testid="refund-reversed-note"
            >
                Record money handed back to the patient for a reversed receipt.
                Someone else must approve it. The invoice and receipt do not
                change.
            </p>
        </header>
        <InputError v-if="lastSent === null" :message="errorMessage" />
        <article
            v-for="receipt in refunds.receipts"
            :key="receipt.publicId"
            class="mt-2 space-y-3 rounded-[14px] bg-[#f8f9fc] p-3 dark:bg-white/5"
            data-testid="refund-receipt"
        >
            <p class="text-[13.5px]">
                <span class="font-semibold">{{ receipt.number }}</span>
                · {{ receipt.method }} · {{ myr(receipt.amountSen) }} ·
                {{
                    receipt.kind === 'after_completion'
                        ? `Received · ${receipt.amountSen > receipt.refundableSen ? `${myr(receipt.amountSen - receipt.refundableSen)} refunded · ` : ''}${myr(receipt.refundableSen)} left to refund`
                        : 'Reversed'
                }}
            </p>
            <InputError
                v-if="lastSent === receipt.publicId"
                :message="errorMessage"
            />
            <div
                v-for="refund in receipt.refunds"
                :key="refund.publicId"
                class="rounded-[10px] bg-card-quiet p-2 text-sm"
                data-testid="refund-entry"
            >
                <p>
                    Refund {{ myr(refund.amountSen) }} by {{ refund.method }} ·
                    {{ refund.reason }} ·
                    <span class="font-medium">{{
                        stateText[refund.state]
                    }}</span>
                </p>
                <p class="text-xs text-muted-foreground">
                    Paid out {{ refund.paidOutAt }}, recorded by
                    {{ refund.recordedBy
                    }}{{
                        refund.decidedBy
                            ? ` · ${refund.state === 'approved' ? 'approved' : 'rejected'} by ${refund.decidedBy}`
                            : ''
                    }}{{
                        refund.rejectReason ? ` (${refund.rejectReason})` : ''
                    }}
                </p>
                <div
                    v-if="refund.canDecide"
                    class="mt-2 flex flex-wrap items-end gap-2"
                >
                    <p
                        v-if="refund.canReject === false"
                        class="w-full text-xs text-muted-foreground"
                        data-testid="refund-reject-locked"
                    >
                        This receipt's day is closed and locked, so this refund
                        can be approved but not rejected.
                    </p>
                    <label
                        v-if="refund.canReject !== false"
                        class="grid gap-1 text-xs font-medium"
                    >
                        <span>Reason (needed to reject)</span>
                        <select
                            :value="rejectReason[refund.publicId] ?? ''"
                            @change="
                                rejectReason[refund.publicId] = (
                                    $event.target as HTMLSelectElement
                                ).value
                            "
                            class="h-11 rounded-md border border-input bg-background px-2 text-sm sm:h-9"
                        >
                            <option value="">Choose</option>
                            <option
                                v-for="(label, code) in refunds.rejectReasons"
                                :key="code"
                                :value="code"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </label>
                    <!-- UI-P0-6 (owner pick A, 16 Dec 2026): the destructive action is a quiet red button at the far end, never beside the main one in the same look. -->
                    <Button
                        v-if="refund.canReject !== false"
                        variant="ghost"
                        size="sm"
                        class="text-destructive max-sm:min-h-11"
                        data-touch-target
                        :aria-label="`Reject refund of ${myr(refund.amountSen)}`"
                        :disabled="
                            busy[refund.publicId] ||
                            !rejectReason[refund.publicId]
                        "
                        @click="
                            pending = {
                                receipt: receipt.publicId,
                                refund: refund.publicId,
                                receiptNumber: receipt.number,
                                amountSen: refund.amountSen,
                                decision: 'rejected',
                            }
                        "
                        ><X class="size-4" />Reject</Button
                    >
                    <Button
                        size="sm"
                        class="ml-auto max-sm:min-h-11"
                        data-touch-target
                        :aria-label="`Approve refund of ${myr(refund.amountSen)}`"
                        :disabled="busy[refund.publicId]"
                        @click="
                            pending = {
                                receipt: receipt.publicId,
                                refund: refund.publicId,
                                receiptNumber: receipt.number,
                                amountSen: refund.amountSen,
                                decision: 'approved',
                            }
                        "
                        >Approve refund</Button
                    >
                </div>
                <p
                    v-else-if="
                        refund.state === 'waiting' && refund.recordedByYou
                    "
                    class="mt-1 text-xs text-muted-foreground"
                    data-testid="refund-recorder-hint"
                >
                    {{
                        refunds.can.approve
                            ? 'You recorded this refund. Someone else must approve it.'
                            : 'You recorded this refund. Waiting for a Finance Officer or Director to approve it.'
                    }}
                </p>
            </div>
            <form
                v-if="receipt.canRecord"
                class="grid gap-2 sm:grid-cols-2"
                @submit.prevent="
                    record(
                        receipt.publicId,
                        receipt.kind === 'after_completion',
                    )
                "
            >
                <label
                    v-if="receipt.kind === 'after_completion'"
                    class="grid gap-1 text-xs font-medium"
                >
                    <span>Amount given back (RM)</span>
                    <input
                        v-model="form(receipt.publicId).amount"
                        inputmode="decimal"
                        autocomplete="off"
                        class="h-11 w-full rounded-[12px]! !border-[1px] border-0 border-[#e5e7eb] bg-white px-3 text-sm tabular-nums dark:bg-background"
                        :placeholder="`Up to ${myr(receipt.refundableSen)}`"
                        required
                        :aria-invalid="amountProblem(receipt) !== ''"
                        :aria-describedby="
                            amountProblem(receipt)
                                ? `refund-amount-${receipt.publicId}`
                                : undefined
                        "
                    />
                    <span
                        v-if="amountProblem(receipt)"
                        :id="`refund-amount-${receipt.publicId}`"
                        class="font-normal text-destructive"
                        data-testid="refund-amount-problem"
                        >{{ amountProblem(receipt) }}</span
                    >
                </label>
                <label class="grid gap-1 text-xs font-medium">
                    <span>Given back by</span>
                    <select
                        v-model="form(receipt.publicId).method"
                        class="h-11 rounded-[12px]! !border-[1px] border-0 border-[#e5e7eb] bg-white px-3 text-sm dark:bg-background"
                        required
                    >
                        <option value="">Choose</option>
                        <option
                            v-for="method in refunds.methods"
                            :key="method.id"
                            :value="String(method.id)"
                        >
                            {{ method.name }}
                        </option>
                    </select>
                </label>
                <label class="grid gap-1 text-xs font-medium">
                    <span>Reason</span>
                    <select
                        v-model="form(receipt.publicId).reason"
                        class="h-11 rounded-[12px]! !border-[1px] border-0 border-[#e5e7eb] bg-white px-3 text-sm dark:bg-background"
                        required
                    >
                        <option value="">Choose</option>
                        <option
                            v-for="(label, code) in receipt.kind ===
                            'after_completion'
                                ? refunds.afterCompletionReasons
                                : refunds.reasons"
                            :key="code"
                            :value="code"
                        >
                            {{ label }}
                        </option>
                    </select>
                </label>
                <Button
                    type="submit"
                    class="h-11 w-full rounded-[14px] bg-[#0a66e4] font-semibold hover:bg-[#0a66e4]/90 sm:col-span-2 dark:bg-primary"
                    data-touch-target
                    :disabled="
                        busy[receipt.publicId] ||
                        (receipt.kind === 'after_completion' &&
                            amountProblem(receipt) !== '')
                    "
                    >{{
                        receipt.kind === 'after_completion'
                            ? 'Record refund'
                            : `Record refund of ${myr(receipt.amountSen)}`
                    }}</Button
                >
            </form>
        </article>
        <OperationalConfirmDialog
            :open="pending !== null"
            :title="
                pending?.decision === 'approved'
                    ? 'Approve this refund?'
                    : 'Reject this refund?'
            "
            :description="
                pending?.decision === 'approved'
                    ? 'The refund is final once approved and cannot be undone.'
                    : 'The refund is closed as rejected and cannot be approved later.'
            "
            :hero="{
                label: 'Refund amount',
                value: myr(pending?.amountSen ?? 0),
                detail: `Receipt ${pending?.receiptNumber ?? ''}`,
            }"
            :confirm-label="
                pending?.decision === 'approved'
                    ? 'Approve refund'
                    : 'Reject refund'
            "
            :processing="pending !== null && busy[pending.refund] === true"
            :error="
                pending !== null && lastSent === pending.receipt
                    ? (errorMessage ?? '')
                    : ''
            "
            :destructive="pending?.decision === 'rejected'"
            @update:open="(open) => !open && (pending = null)"
            @confirm="decide"
        />
    </section>
</template>
