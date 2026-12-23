<script setup lang="ts">
// STK-74 (owner, 16 Dec 2026, "Finance, open to settled"): supplier claims on one bill. The Finance Officer opens a claim
// and moves it Open → Sent → Credit note received → Closed; Open or Sent may close with a reason. KPJaya sends nothing.
// Others who see the bill see its claims read only; amounts only for people who see cost.
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { StatusBadge } from '@/components/ui/status';
import type { Claim, ClaimReason, CloseReason } from '@/lib/supplier-claims';
import { claimStatusLabel } from '@/lib/supplier-claims';
import { trimQuantity } from '@/lib/supplier-terms';

type BillLine = {
    lineId: number;
    item: string;
    stockUnit: string;
    invoicedQuantity: string;
};

const props = defineProps<{
    bill: {
        publicId: string;
        number: string;
        status: string;
        lines: BillLine[];
        claims: Claim[];
    };
    // The bill can be held now: payable, not paid and not already on hold.
    holdable: boolean;
    canClaim: boolean;
    showAmounts: boolean;
    expectedBranchId: number;
    today: string;
    // Kept on the redirect so the person stays on the same list.
    back: { tab: string; pay: string; claims?: string };
}>();

const reasons: { value: ClaimReason; label: string }[] = [
    { value: 'short_delivery', label: 'Short delivery' },
    { value: 'damaged', label: 'Damaged goods' },
    { value: 'wrong_item', label: 'Wrong item' },
    { value: 'over_charged', label: 'Over-charged' },
    { value: 'other', label: 'Other' },
];
const closeReasons: { value: CloseReason; label: string }[] = [
    { value: 'supplier_refused', label: 'Supplier refused' },
    { value: 'settled_another_way', label: 'Settled another way' },
    { value: 'opened_by_mistake', label: 'Opened by mistake' },
];
const label = (
    list: { value: string; label: string }[],
    value: string | null,
) => list.find((r) => r.value === value)?.label ?? '';
const money = (sen: number | null | undefined) =>
    sen === null || sen === undefined
        ? '—'
        : `RM ${String(Math.trunc(sen / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, ',')}.${String(sen % 100).padStart(2, '0')}`;

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);
const busy = ref(false);
const live = computed(
    () => props.bill.claims.find((c) => c.status !== 'closed') ?? null,
);
const post = (url: string, data: Record<string, unknown>, done: () => void) =>
    router.post(
        url,
        { expected_branch_id: props.expectedBranchId, ...data, ...props.back },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: done,
        },
    );

// Opening a claim.
const opening = reactive<{
    open: boolean;
    key: string;
    reason: ClaimReason | '';
    note: string;
    claimed: string;
    hold: boolean;
    lines: Record<number, { on: boolean; quantity: string; amount: string }>;
}>({
    open: false,
    key: '',
    reason: '',
    note: '',
    claimed: '',
    hold: false,
    lines: {},
});
const openError = ref('');
// Page 8 (owner, 23 Dec 2026): the page's "+ Supplier claim" and "Ask for credit note" start a claim here.
defineExpose({ startOpen: () => startOpen() });
const startOpen = () => {
    Object.assign(opening, {
        open: true,
        key: crypto.randomUUID(),
        reason: '',
        note: '',
        claimed: '',
        // Offered ticked: a bill under claim usually waits until the supplier answers.
        hold: props.holdable,
        lines: Object.fromEntries(
            props.bill.lines.map((l) => [
                l.lineId,
                { on: props.bill.lines.length === 1, quantity: '', amount: '' },
            ]),
        ),
    });
    openError.value = '';
};
const submitOpen = () => {
    const picked = props.bill.lines
        .filter((l) => opening.lines[l.lineId]?.on)
        .map((l) => ({
            line_id: l.lineId,
            quantity: opening.lines[l.lineId].quantity.trim() || null,
            amount: props.showAmounts
                ? opening.lines[l.lineId].amount.trim() || null
                : null,
        }));
    openError.value = !opening.reason
        ? 'Pick a reason to continue.'
        : opening.reason === 'other' && opening.note.trim() === ''
          ? 'Add a note to explain why.'
          : picked.length === 0
            ? 'Pick at least one bill line.'
            : picked.some((l) => !l.quantity && !l.amount)
              ? 'Enter a quantity or an amount for each line you picked.'
              : opening.claimed.trim() === ''
                ? 'Enter the amount you are claiming.'
                : '';

    if (openError.value) {
        return;
    }

    post(
        `/inventory/supplier-invoices/${props.bill.publicId}/claims`,
        {
            idempotency_key: opening.key,
            reason: opening.reason,
            note: opening.note.trim() || null,
            claimed: opening.claimed.trim(),
            hold: props.holdable && opening.hold,
            lines: picked,
        },
        () => (opening.open = false),
    );
};
const openServerError = computed(() =>
    opening.open
        ? (Object.entries(errors.value).find(([field]) =>
              /^(reason|note|claimed|lines|status|idempotency_key)/.test(field),
          )?.[1] ?? '')
        : '',
);

// One status step at a time.
type Step = 'sent' | 'credit_note' | 'close';
const stepping = reactive<{
    claim: Claim | null;
    step: Step;
    key: string;
    sentOn: string;
    reference: string;
    amount: string;
    closedReason: CloseReason | '';
}>({
    claim: null,
    step: 'sent',
    key: '',
    sentOn: '',
    reference: '',
    amount: '',
    closedReason: '',
});
const stepError = ref('');
const startStep = (claim: Claim, step: Step) => {
    Object.assign(stepping, {
        claim,
        step,
        key: crypto.randomUUID(),
        sentOn: props.today,
        reference: '',
        amount: '',
        closedReason: '',
    });
    stepError.value = '';
};
const needsCloseReason = computed(
    () =>
        stepping.step === 'close' &&
        stepping.claim?.status !== 'credit_note_received',
);
const stepTitle = computed(
    () =>
        ({
            sent: 'Mark the claim as sent?',
            credit_note: 'Record the credit note?',
            close: 'Close the claim?',
        })[stepping.step],
);
const stepDescription = computed(
    () =>
        ({
            sent: 'This records only the date you sent the claim to the supplier outside KPJaya. KPJaya sends nothing.',
            credit_note:
                "Enter the supplier's credit note number and amount as printed.",
            close: needsCloseReason.value
                ? 'The claim ends without a credit note. Pick why.'
                : 'The claim is settled. A held bill stays on hold until you release it.',
        })[stepping.step],
);
const submitStep = () => {
    const claim = stepping.claim;

    if (!claim) {
        return;
    }

    stepError.value =
        stepping.step === 'sent' && !stepping.sentOn
            ? 'Enter the date you sent the claim.'
            : stepping.step === 'credit_note' &&
                (!stepping.reference.trim() || !stepping.amount.trim())
              ? 'Enter the credit note number and amount.'
              : needsCloseReason.value && !stepping.closedReason
                ? 'Pick a reason to continue.'
                : '';

    if (stepError.value) {
        return;
    }

    post(
        `/inventory/supplier-claims/${claim.publicId}/${stepping.step}`,
        {
            idempotency_key: stepping.key,
            lock_version: claim.lockVersion,
            sent_on: stepping.step === 'sent' ? stepping.sentOn : undefined,
            credit_note_reference:
                stepping.step === 'credit_note'
                    ? stepping.reference.trim()
                    : undefined,
            credit_note_amount:
                stepping.step === 'credit_note'
                    ? stepping.amount.trim()
                    : undefined,
            closed_reason: needsCloseReason.value
                ? stepping.closedReason
                : undefined,
        },
        () => (stepping.claim = null),
    );
};
const stepServerError = computed(() =>
    stepping.claim
        ? (errors.value.sent_on ??
          errors.value.credit_note_reference ??
          errors.value.credit_note_amount ??
          errors.value.closed_reason ??
          errors.value.status ??
          errors.value.lock_version ??
          errors.value.idempotency_key ??
          '')
        : '',
);
</script>

<template>
    <div
        v-if="bill.claims.length || (canClaim && bill.status !== 'rejected')"
        class="mt-2 flex flex-col gap-2 rounded-xl bg-muted/50 p-3"
        data-testid="invoice-claims"
    >
        <h3 class="text-[13px] font-semibold">Supplier claim</h3>
        <ul v-if="bill.claims.length" class="flex flex-col gap-2">
            <li
                v-for="claim in bill.claims"
                :key="claim.publicId"
                class="flex flex-col gap-1.5 rounded-xl bg-card p-3 text-[12.5px]"
                data-testid="claim"
            >
                <span class="flex flex-wrap items-center gap-2">
                    <StatusBadge
                        status="claim"
                        :label="claimStatusLabel[claim.status]"
                        :tone="
                            claim.status === 'closed' ? 'neutral' : 'warning'
                        "
                        dot
                    />
                    <span class="font-medium">{{
                        label(reasons, claim.reason)
                    }}</span>
                    <span v-if="showAmounts" class="tabular-nums"
                        >· claimed {{ money(claim.claimedSen) }}</span
                    >
                </span>
                <span class="text-muted-foreground"
                    >Opened {{ claim.openedOn }} by {{ claim.openedBy
                    }}<template v-if="claim.note"> · {{ claim.note }}</template
                    ><template v-if="claim.sentOn">
                        · sent {{ claim.sentOn }}</template
                    ><template
                        v-if="
                            claim.status === 'credit_note_received' ||
                            (claim.status === 'closed' && !claim.closedReason)
                        "
                    >
                        · credit note
                        {{ claim.creditNoteReference ?? '' }}
                        <template v-if="showAmounts">{{
                            money(claim.creditNoteSen)
                        }}</template></template
                    ><template v-if="claim.closedReason">
                        ·
                        {{
                            label(
                                closeReasons,
                                claim.closedReason,
                            ).toLowerCase()
                        }}</template
                    ></span
                >
                <ul class="text-muted-foreground" aria-label="Claim lines">
                    <li v-for="(line, index) in claim.lines" :key="index">
                        {{ line.item
                        }}<template v-if="line.quantity">
                            · {{ trimQuantity(line.quantity) }}
                            {{ line.stockUnit }}</template
                        ><template v-if="showAmounts && line.amountSen != null">
                            · {{ money(line.amountSen) }}</template
                        >
                    </li>
                </ul>
                <div
                    v-if="canClaim && claim.status !== 'closed'"
                    class="flex flex-wrap gap-2"
                >
                    <Button
                        v-if="claim.status === 'open'"
                        type="button"
                        variant="outline"
                        class="min-h-11 rounded-full lg:min-h-9"
                        data-testid="claim-sent"
                        @click="startStep(claim, 'sent')"
                        >Mark as sent</Button
                    >
                    <Button
                        v-if="claim.status === 'sent'"
                        type="button"
                        variant="outline"
                        class="min-h-11 rounded-full lg:min-h-9"
                        data-testid="claim-credit-note"
                        @click="startStep(claim, 'credit_note')"
                        >Credit note received</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 rounded-full lg:min-h-9"
                        data-testid="claim-close"
                        @click="startStep(claim, 'close')"
                        >Close claim</Button
                    >
                </div>
            </li>
        </ul>
        <template v-if="canClaim && !live && bill.status !== 'rejected'">
            <p class="text-[12.5px] text-muted-foreground">
                Short, damaged or over-charged? Open a claim and send it to the
                supplier yourself.
            </p>
            <Button
                type="button"
                variant="outline"
                class="min-h-11 self-start rounded-full lg:min-h-9"
                data-testid="open-claim"
                @click="startOpen"
                >Open a claim</Button
            >
        </template>
    </div>

    <OperationalConfirmDialog
        :open="opening.open"
        :title="`Open a claim on invoice ${bill.number}?`"
        description="This records the claim in KPJaya. Send it to the supplier yourself; KPJaya sends nothing."
        confirm-label="Open claim"
        :processing="busy"
        :error="openError || openServerError"
        @update:open="(open) => !open && (opening.open = false)"
        @confirm="submitOpen"
    >
        <div class="space-y-3" data-testid="claim-form">
            <fieldset class="space-y-1">
                <legend class="mb-1 text-sm font-medium">
                    Reason (required)
                </legend>
                <label
                    v-for="reason in reasons"
                    :key="reason.value"
                    class="flex min-h-11 items-center gap-2 text-sm lg:min-h-9"
                >
                    <input
                        v-model="opening.reason"
                        type="radio"
                        name="claim-reason"
                        :value="reason.value"
                        class="size-4"
                    />
                    {{ reason.label }}
                </label>
            </fieldset>
            <label class="grid gap-1.5 text-[13px] font-medium" for="claim-note"
                ><span
                    >Note{{
                        opening.reason === 'other'
                            ? ' (required)'
                            : ' (optional)'
                    }}</span
                >
                <Input
                    id="claim-note"
                    v-model="opening.note"
                    maxlength="200"
                    class="h-11 lg:h-9"
                />
                <span class="text-[12.5px] font-normal text-muted-foreground"
                    >{{ opening.note.length }} / 200 · no patient details</span
                >
            </label>
            <fieldset class="space-y-2">
                <legend class="mb-1 text-sm font-medium">
                    Bill lines (pick at least one)
                </legend>
                <div
                    v-for="line in bill.lines"
                    :key="line.lineId"
                    class="grid gap-2 rounded-xl bg-muted/50 p-2"
                >
                    <label
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-9"
                    >
                        <input
                            v-model="opening.lines[line.lineId].on"
                            type="checkbox"
                            class="size-4"
                        />
                        {{ line.item }} · billed
                        {{ trimQuantity(line.invoicedQuantity) }}
                        {{ line.stockUnit }}
                    </label>
                    <div
                        v-if="opening.lines[line.lineId].on"
                        class="grid grid-cols-2 gap-2"
                    >
                        <label class="grid gap-1 text-[12.5px]"
                            ><span>Quantity ({{ line.stockUnit }})</span>
                            <Input
                                v-model="opening.lines[line.lineId].quantity"
                                inputmode="decimal"
                                class="h-11 lg:h-9"
                        /></label>
                        <label
                            v-if="showAmounts"
                            class="grid gap-1 text-[12.5px]"
                            ><span>Amount (RM)</span>
                            <Input
                                v-model="opening.lines[line.lineId].amount"
                                inputmode="decimal"
                                class="h-11 lg:h-9"
                        /></label>
                    </div>
                </div>
            </fieldset>
            <label
                class="grid gap-1.5 text-[13px] font-medium"
                for="claim-amount"
                ><span>Amount claimed (RM, required)</span>
                <Input
                    id="claim-amount"
                    v-model="opening.claimed"
                    inputmode="decimal"
                    placeholder="0.00"
                    class="h-11 lg:h-9"
                />
            </label>
            <label
                v-if="holdable"
                class="flex min-h-11 items-center gap-2 text-sm lg:min-h-9"
                data-testid="claim-hold"
            >
                <input v-model="opening.hold" type="checkbox" class="size-4" />
                Hold the bill too (off the unpaid list until you release it)
            </label>
            <p v-else class="text-[12.5px] text-muted-foreground">
                The bill cannot be held now: it is already on hold, paid, or not
                yet matched or accepted.
            </p>
        </div>
    </OperationalConfirmDialog>

    <OperationalConfirmDialog
        :open="stepping.claim !== null"
        :title="stepTitle"
        :description="stepDescription"
        :confirm-label="
            {
                sent: 'Mark as sent',
                credit_note: 'Record credit note',
                close: 'Close claim',
            }[stepping.step]
        "
        :processing="busy"
        :error="stepError || stepServerError"
        @update:open="(open) => !open && (stepping.claim = null)"
        @confirm="submitStep"
    >
        <div class="space-y-3" data-testid="claim-step-form">
            <div v-if="stepping.step === 'sent'" class="grid gap-1.5">
                <label for="claim-sent-on" class="text-[13px] font-medium"
                    >Date sent (required)</label
                >
                <DateField
                    id="claim-sent-on"
                    v-model="stepping.sentOn"
                    :min="stepping.claim?.openedIso"
                    :max="today"
                />
                <InputError :message="errors.sent_on" />
            </div>
            <template v-if="stepping.step === 'credit_note'">
                <label
                    class="grid gap-1.5 text-[13px] font-medium"
                    for="claim-cn-ref"
                    ><span>Credit note number (required)</span>
                    <Input
                        id="claim-cn-ref"
                        v-model="stepping.reference"
                        maxlength="60"
                        class="h-11 lg:h-9"
                    />
                </label>
                <label
                    class="grid gap-1.5 text-[13px] font-medium"
                    for="claim-cn-amount"
                    ><span>Credit note amount (RM, required)</span>
                    <Input
                        id="claim-cn-amount"
                        v-model="stepping.amount"
                        inputmode="decimal"
                        placeholder="0.00"
                        class="h-11 lg:h-9"
                    />
                </label>
            </template>
            <fieldset v-if="needsCloseReason" class="space-y-1">
                <legend class="mb-1 text-sm font-medium">
                    Reason (required)
                </legend>
                <label
                    v-for="reason in closeReasons"
                    :key="reason.value"
                    class="flex min-h-11 items-center gap-2 text-sm lg:min-h-9"
                >
                    <input
                        v-model="stepping.closedReason"
                        type="radio"
                        name="claim-close-reason"
                        :value="reason.value"
                        class="size-4"
                    />
                    {{ reason.label }}
                </label>
            </fieldset>
        </div>
    </OperationalConfirmDialog>
</template>
