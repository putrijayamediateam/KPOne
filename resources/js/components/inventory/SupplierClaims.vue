<script setup lang="ts">
// STK-74 (owner, 16 Dec 2026, "Finance, open to settled"): supplier claims on one bill. The Finance Officer opens a claim
// and moves it Open → Sent → Credit note received → Closed; Open or Sent may close with a reason. KPJaya sends nothing.
// Others who see the bill see its claims read only; amounts only for people who see cost.
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import type { Claim, ClaimReason, CloseReason } from '@/lib/supplier-claims';
import { claimStatusLabel } from '@/lib/supplier-claims';
import { trimQuantity } from '@/lib/supplier-terms';

type BillLine = {
    lineId: number;
    item: string;
    stockUnit: string;
    invoicedQuantity: string;
    invoicedSen?: number;
};

const props = defineProps<{
    bill: {
        publicId: string;
        number: string;
        supplier?: string;
        totalSen?: number;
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
const box =
    'h-11 w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] lg:h-[34px] dark:border-white/25';
// The claimed amount follows the ticked lines' RM until the person types their own.
const claimedTyped = ref(false);
watch(
    () =>
        props.bill.lines
            .filter((l) => opening.lines[l.lineId]?.on)
            .map((l) => opening.lines[l.lineId].amount),
    (amounts) => {
        if (claimedTyped.value) {
            return;
        }

        const sen = amounts.reduce(
            (sum, value) => sum + Math.round(Number(value || 0) * 100),
            0,
        );
        opening.claimed =
            Number.isFinite(sen) && sen > 0 ? (sen / 100).toFixed(2) : '';
    },
);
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
    claimedTyped.value = false;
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

    <!-- Page 8 (owner pick A, 23 Dec 2026): reason pills, one table of bill lines, the claimed amount adds itself up. -->
    <Dialog
        :open="opening.open"
        @update:open="(open) => !open && (opening.open = false)"
    >
        <DialogContent class="confirm-card form-card sm:max-w-[640px]"
            ><DialogTitle>Supplier claim</DialogTitle
            ><DialogDescription class="sr-only"
                >{{ bill.number }} · {{ bill.supplier }}</DialogDescription
            >
            <ConfirmHero
                label="Supplier claim"
                :value="
                    showAmounts && bill.totalSen != null
                        ? money(bill.totalSen)
                        : bill.number
                "
                :detail="`${bill.supplier} · ${bill.number}`"
            />
            <form data-testid="claim-form" @submit.prevent="submitOpen">
                <div class="form-panel">
                    <fieldset>
                        <legend class="mb-1.5 text-[13px] font-semibold">
                            Why?
                        </legend>
                        <div class="relative flex w-fit max-w-full flex-wrap">
                            <SlidingPill />
                            <button
                                v-for="reason in reasons"
                                :key="reason.value"
                                type="button"
                                :aria-pressed="opening.reason === reason.value"
                                @click="opening.reason = reason.value"
                            >
                                {{ reason.label }}
                            </button>
                        </div>
                    </fieldset>
                    <table class="w-full border-collapse text-[13px]">
                        <thead>
                            <tr
                                class="text-left text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                            >
                                <th class="w-8 px-1.5 py-[9px]">
                                    <span class="sr-only">Claim this line</span>
                                </th>
                                <th class="px-1.5 py-[9px] font-medium">
                                    Bill line
                                </th>
                                <th class="w-24 px-1.5 py-[9px] font-medium">
                                    Qty
                                </th>
                                <th
                                    v-if="showAmounts"
                                    class="w-28 px-1.5 py-[9px] font-medium"
                                >
                                    RM
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in bill.lines"
                                :key="line.lineId"
                                class="align-middle [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                            >
                                <td class="px-1.5 py-[9px]">
                                    <Checkbox
                                        :model-value="
                                            opening.lines[line.lineId].on
                                        "
                                        :aria-label="`Claim ${line.item}`"
                                        @update:model-value="
                                            (on) =>
                                                (opening.lines[line.lineId].on =
                                                    on === true)
                                        "
                                    />
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    {{ line.item }}
                                    <span
                                        class="block text-xs text-[#6e6e73] dark:text-muted-foreground"
                                        >billed
                                        {{
                                            trimQuantity(line.invoicedQuantity)
                                        }}
                                        {{ line.stockUnit
                                        }}<template
                                            v-if="
                                                showAmounts &&
                                                line.invoicedSen != null
                                            "
                                        >
                                            ·
                                            {{
                                                money(line.invoicedSen)
                                            }}</template
                                        ></span
                                    >
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    <input
                                        v-model="
                                            opening.lines[line.lineId].quantity
                                        "
                                        inputmode="decimal"
                                        :aria-label="`Quantity (${line.stockUnit}) for ${line.item}`"
                                        :class="box"
                                        @input="
                                            opening.lines[line.lineId].on = true
                                        "
                                    />
                                </td>
                                <td v-if="showAmounts" class="px-1.5 py-[9px]">
                                    <input
                                        v-model="
                                            opening.lines[line.lineId].amount
                                        "
                                        inputmode="decimal"
                                        :aria-label="`Amount in RM for ${line.item}`"
                                        :class="box"
                                        @input="
                                            opening.lines[line.lineId].on = true
                                        "
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="grid gap-3 sm:grid-cols-[1fr_2fr]">
                        <label class="block text-[13px]" for="claim-amount"
                            ><span class="block font-medium"
                                >Amount claimed (RM)</span
                            ><input
                                id="claim-amount"
                                v-model="opening.claimed"
                                inputmode="decimal"
                                placeholder="0.00"
                                :class="['mt-1', box]"
                                @input="claimedTyped = true"
                        /></label>
                        <label class="block text-[13px]" for="claim-note"
                            ><span class="block font-medium"
                                >Note{{
                                    opening.reason === 'other'
                                        ? ' (required)'
                                        : ' (optional)'
                                }}</span
                            ><input
                                id="claim-note"
                                v-model="opening.note"
                                maxlength="200"
                                placeholder="No patient details"
                                :class="['mt-1', box]"
                        /></label>
                    </div>
                    <label
                        v-if="holdable"
                        class="flex min-h-11 items-center gap-2 text-[13px] lg:min-h-0"
                        data-testid="claim-hold"
                    >
                        <Checkbox
                            :model-value="opening.hold"
                            @update:model-value="
                                (on) => (opening.hold = on === true)
                            "
                        />
                        Hold the bill until the supplier answers
                    </label>
                    <p
                        v-else
                        class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                    >
                        The bill cannot be held now: it is already on hold,
                        paid, or not yet matched or accepted.
                    </p>
                    <InputError :message="openError || openServerError" />
                    <p
                        class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                    >
                        KPJaya records the claim; you send it to the supplier
                        yourself.
                    </p>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        @click="opening.open = false"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="busy">Open claim</Button>
                </div>
            </form>
        </DialogContent>
    </Dialog>

    <OperationalConfirmDialog
        :open="stepping.claim !== null"
        :title="stepTitle"
        :description="stepDescription"
        :hero="{
            label: 'Supplier bill',
            value: bill.number,
            detail: bill.supplier,
        }"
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
