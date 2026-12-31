<script setup lang="ts">
import { computed } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrSteps from '@/components/hr/HrSteps.vue';
import { Button } from '@/components/ui/button';
import { dots, HR_LINK, HR_NOTE } from '@/lib/hr-ui';
import { myr } from '@/types/billing';
import ReceiptList from './ReceiptList.vue';
import { paidLine } from './types';
import type { AnyClaimRow } from './types';

/** One staff claim (owner, 28 Dec 2026, prototype Idea 8): the facts, the receipts, where it is and what to do next. */
const props = defineProps<{
    row: AnyClaimRow;
    /** The person's own claim, in My Employment. */
    own?: boolean;
    canApprove?: boolean;
    canPay?: boolean;
}>();
const emit = defineEmits<{
    approve: [];
    reject: [];
    pay: [];
    reverse: [];
    withdraw: [];
    resend: [];
}>();
const open = defineModel<boolean>('open', { required: true });

const facts = computed(() => {
    const r = props.row;

    return [
        ['Category', r.category],
        [props.own ? 'Paid by you on' : 'Date', r.spentOn],
        ['Branch', r.branch],
        ['Limit a claim', r.perClaimLimitSen ? myr(r.perClaimLimitSen) : null],
        ['Limit a month', r.monthlyLimitSen ? myr(r.monthlyLimitSen) : null],
        [
            `${r.category} this month`,
            r.monthTotalSen === undefined ? null : myr(r.monthTotalSen),
        ],
        ['What it was for', r.purpose],
    ].filter(([, value]) => value) as [string, string][];
});
const steps = computed(() => {
    const r = props.row;
    const now = { text: 'Now', tone: 'amber' as const };
    const sent = { text: `Sent by ${r.person}`, when: r.sentOn, done: true };
    const by = r.decidedBy ? ` by ${r.decidedBy}` : '';

    if (r.status === 'withdrawn') {
        return [sent, { text: 'Cancelled', done: true, refused: true }];
    }

    if (r.status === 'rejected') {
        return [
            sent,
            {
                text: `Rejected${by}`,
                sub: dots(r.rejectReason, r.rejectNote),
                when: r.decidedOn ?? '',
                done: true,
                refused: true,
            },
        ];
    }

    return [
        sent,
        r.status === 'waiting'
            ? { text: r.waitingFor ?? 'Approval', chip: now, done: false }
            : { text: `Approved${by}`, when: r.decidedOn ?? '', done: true },
        r.paid
            ? {
                  text: `Payment recorded by ${r.paid.by}`,
                  sub: paidLine(r),
                  done: true,
              }
            : {
                  text: 'Payment',
                  sub: r.reversed
                      ? `Payment reversed on ${r.reversed.on}: ${r.reversed.reason}`
                      : undefined,
                  chip: r.status === 'approved' ? now : undefined,
                  done: false,
              },
    ];
});
const decides = computed(
    () => props.canApprove && props.row.status === 'waiting' && free.value,
);
const pays = computed(
    () => props.canPay && props.row.status === 'approved' && free.value,
);
const reverses = computed(
    () => props.canPay && props.row.status === 'paid' && free.value,
);
const free = computed(() => !props.row.refusal);
</script>

<template>
    <HrFormDialog
        v-model:open="open"
        :title="own ? row.number : row.person"
        :hero="{
            label: own ? row.category : dots(row.number, row.category),
            value: row.amount,
            detail: dots(row.spentOn, row.branch),
        }"
        data-test="claim-dialog"
    >
        <dl class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            <div
                v-for="[label, value] in facts"
                :key="label"
                class="min-w-0 rounded-[14px] bg-muted/60 px-3 py-2.5"
                :class="label === 'What it was for' && 'col-span-full'"
            >
                <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                <dd
                    class="text-[14px] font-semibold [overflow-wrap:anywhere] tabular-nums"
                >
                    {{ value }}
                </dd>
            </div>
        </dl>
        <ul
            v-if="row.warnings?.length"
            class="flex flex-col gap-1 rounded-[12px] bg-warning-wash px-3.5 py-2.5 text-[13px] text-warning"
            data-test="claim-warnings"
        >
            <li v-for="w in row.warnings" :key="w">{{ w }}</li>
        </ul>
        <ReceiptList :receipts="row.receipts" thumbnails />
        <p
            v-if="row.refusal && (canApprove || canPay)"
            :class="HR_NOTE"
            data-test="claim-refusal"
        >
            {{ row.refusal }}
        </p>
        <HrSteps title="Progress" :steps="steps" />
        <template v-if="row.canWithdraw || reverses" #more>
            <button
                v-if="row.canWithdraw"
                type="button"
                :class="HR_LINK.red"
                @click="emit('withdraw')"
            >
                Cancel claim
            </button>
            <button
                v-else
                type="button"
                :class="HR_LINK.red"
                @click="emit('reverse')"
            >
                Reverse payment
            </button>
        </template>
        <template #foot>
            <template v-if="decides">
                <Button
                    variant="outline"
                    class="text-destructive hover:text-destructive"
                    data-test="claim-reject"
                    @click="emit('reject')"
                    >Reject…</Button
                >
                <Button data-test="claim-approve" @click="emit('approve')"
                    >Approve</Button
                >
            </template>
            <template v-else>
                <Button variant="outline" @click="open = false">Close</Button>
                <Button
                    v-if="pays"
                    data-test="claim-record-payment"
                    @click="emit('pay')"
                    >Record payment</Button
                >
                <Button
                    v-if="row.canResend"
                    data-test="claim-resend"
                    @click="emit('resend')"
                    >Send a new claim</Button
                >
            </template>
        </template>
    </HrFormDialog>
</template>
