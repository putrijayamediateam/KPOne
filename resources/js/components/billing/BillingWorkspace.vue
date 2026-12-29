<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    ChevronRight,
    Banknote,
    CalendarClock,
    Check,
    CreditCard,
    Ellipsis,
    QrCode,
    TriangleAlert,
    Undo2,
    Wallet,
} from '@lucide/vue';
import { computed, onUnmounted, reactive, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import BillingChargeRows from '@/components/billing/BillingChargeRows.vue';
import BillingCompletionDialog from '@/components/billing/BillingCompletionDialog.vue';
import DayCloseNotice from '@/components/billing/DayCloseNotice.vue';
import DispensePayDialog from '@/components/billing/DispensePayDialog.vue';
import ForeignPatientNote from '@/components/billing/ForeignPatientNote.vue';
import InvoiceActivityDrawer from '@/components/billing/InvoiceActivityDrawer.vue';
import InvoiceActivityList from '@/components/billing/InvoiceActivityList.vue';
import InvoiceAdjustmentDialog from '@/components/billing/InvoiceAdjustmentDialog.vue';
import InvoiceBillTo from '@/components/billing/InvoiceBillTo.vue';
import InvoiceNotes from '@/components/billing/InvoiceNotes.vue';
import IssuedCopies from '@/components/billing/IssuedCopies.vue';
import IssuePrintButton from '@/components/billing/IssuePrintButton.vue';
import OutstandingBills from '@/components/billing/OutstandingBills.vue';
import PanelAdjustmentPanel from '@/components/billing/PanelAdjustmentPanel.vue';
import ReceiptCorrections from '@/components/billing/ReceiptCorrections.vue';
import ReceiptRefunds from '@/components/billing/ReceiptRefunds.vue';
import PanelMedicineWarnings from '@/components/PanelMedicineWarnings.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { StatusBadge } from '@/components/ui/status';
import { formatDate } from '@/lib/presentation';
import type {
    BillingPage,
    BillingState,
    Receipt,
    Responsibility,
} from '@/types/billing';
import { myr, myrNoBreak, outstandingSen, toSen } from '@/types/billing';

const props = withDefaults(
    defineProps<{ billing: BillingPage; manage?: boolean }>(),
    { manage: false },
);
const responsibilityTotals: Array<[keyof BillingState, string]> = [
    ['self_pay', 'Self-pay received'],
    ['panel', 'Panel responsibility'],
    ['deferred', 'Pay later still owed'],
];
const page = usePage();
const busy = ref(false);
const voidOpen = ref(false);
// BIL-25 (Siti): a reversed receipt is a settled correction, so it stays grey.
// 'reversed' has no tone in presentation.ts today; this keeps it grey if one is added.
const receiptTone = (status: string) =>
    status === 'reversed' ? ('neutral' as const) : undefined;
const contextCleared = ref(false);
const completionOpen = ref(false);
const moreOpen = ref(false);
const initials = computed(() =>
    props.billing.patient.name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0])
        .join('')
        .toUpperCase(),
);
const paymentOpen = ref(false);
const responsibilityOpen = ref(false);
const responsibilityKind = ref<'panel' | 'deferment'>('panel');
const reversalOpen = ref(false);
const reversalReceipt = ref<Receipt | null>(null);
const closeDialogs = () => {
    paymentOpen.value = false;
    responsibilityOpen.value = false;
    reversalOpen.value = false;
};
const updateDialog = (
    kind: 'payment' | 'responsibility' | 'reversal',
    open: boolean,
) => {
    if (busy.value) {
        return;
    }

    if (kind === 'payment') {
        paymentOpen.value = open;
    }

    if (kind === 'responsibility') {
        responsibilityOpen.value = open;
    }

    if (kind === 'reversal') {
        reversalOpen.value = open;
    }
};
const openEntry = (kind: 'payment' | 'panel' | 'deferment') => {
    if (busy.value || contextCleared.value) {
        return;
    }

    if (
        kind === 'payment'
            ? !props.billing.can.pay
            : kind === 'panel'
              ? !props.billing.can.panelPropose
              : !props.billing.can.deferPropose
    ) {
        return;
    }

    error.value = '';

    if (kind === 'payment') {
        paymentOpen.value = true;
    } else {
        responsibilityKind.value = kind;
        responsibilityOpen.value = true;
    }
};
// CL3: the "Pay with" card opens the same payment dialog, with the amount due filled in when it is empty.
const startPayment = () => {
    if (!form.amount && dueNowText.value) {
        form.amount = dueNowText.value;
    }

    openEntry('payment');
};
const cashMethods = computed(() => props.billing.methods.filter((m) => m.cash));
const nonCashMethods = computed(() =>
    props.billing.methods.filter((m) => !m.cash),
);
// Clinic operation (owner, 20 Dec 2026, from the prototype): every payment method from Settings › Payment methods is
// one equal icon tile, Cash first; Pay later is the last tile and opens Request pay later. The icon is a picture only.
const payTiles = computed(() => [
    ...cashMethods.value,
    ...nonCashMethods.value,
]);
const chooseMethod = (method: (typeof props.billing.methods)[number]) => {
    form.method = method.code;
};
const methodIcon = (method: { cash: boolean; name: string; code: string }) => {
    const words = `${method.name} ${method.code}`.toLowerCase();

    if (method.cash) {
        return Banknote;
    }

    if (/card|debit|credit|visa|master/.test(words)) {
        return CreditCard;
    }

    if (/qr|duitnow/.test(words)) {
        return QrCode;
    }

    return Wallet;
};
// BIL-32: a locked day's receipt is reversed only together with its refund (the day-close notice offers that).
const lockedReceiptIds = computed(
    () =>
        new Set(
            (props.billing.dayClose?.lockedReceipts ?? []).map(
                (r) => r.publicId,
            ),
        ),
);
const openReversal = (receipt: Receipt) => {
    if (
        busy.value ||
        !props.billing.can.reverse ||
        receipt.status !== 'posted' ||
        lockedReceiptIds.value.has(receipt.publicId)
    ) {
        return;
    }

    error.value = '';
    reversalReceipt.value = receipt;
    reversalOpen.value = true;
};
const error = ref('');
const form = reactive({
    amount: '',
    responsibility_amount: '',
    method: '',
    reference: '',
    reason: '',
    due_date: '',
    panel_id: '',
    member_reference: '',
    recording_error_only: false,
});
let paymentKey = crypto.randomUUID();
const clearEntry = () => {
    Object.assign(form, {
        amount: '',
        responsibility_amount: '',
        method: '',
        reference: '',
        reason: '',
        due_date: '',
        panel_id: '',
        member_reference: '',
        recording_error_only: false,
    });
    error.value = '';
    closeDialogs();
    reversalReceipt.value = null;
    paymentKey = crypto.randomUUID();
};
const stopStart = router.on('start', (event) => {
    if (event.detail.visit.url.pathname === '/branch-context') {
        contextCleared.value = true;
        clearEntry();
    }
});
const stopSuccess = router.on('success', (event) => {
    if (
        ['Billing/Show', 'Billing/Payments'].includes(
            event.detail.page.component,
        )
    ) {
        contextCleared.value = false;
    }
});
watch(
    [
        () => props.billing.visit.visitNumber,
        () => page.props.branchContext?.active?.id,
    ],
    clearEntry,
);
onUnmounted(() => {
    stopStart();
    stopSuccess();
});
const base = computed(
    () =>
        `/visits/${encodeURIComponent(props.billing.visit.visitNumber)}/billing`,
);
const invoiceBase = computed(
    () => `${base.value}/${props.billing.invoice?.publicId}`,
);
// CL3: a short name for the invoice adjustment, so the deeper summary column keeps its lines unwrapped.
const adjustment = computed(
    () =>
        props.billing.invoice?.adjustment ?? {
            subtotalSen: 0,
            adjustmentSen: 0,
        },
);
const isCompleted = computed(() => props.billing.visit.status === 'completed');
// CL3 (demo ManagePayments strip): from the receipts and refunds the page already holds.
const manageStrip = computed(() => {
    const payments = props.billing.payments;
    const sum = (status: string) =>
        payments
            .filter((p) => p.status === status)
            .reduce((total, p) => total + p.amountSen, 0);
    const waitingForYou = (props.billing.refunds?.receipts ?? [])
        .flatMap((receipt) => receipt.refunds)
        .filter(
            (refund) => refund.state === 'waiting' && refund.canDecide,
        ).length;

    return {
        waitingForYou,
        receivedSen: sum('posted'),
        reversedSen: sum('reversed'),
        totalSen: props.billing.invoice?.state.total ?? 0,
    };
});
// The exact amount due now as a plain MYR figure, for the "Use amount due" shortcuts.
const dueNowText = computed(() =>
    props.billing.invoice
        ? (props.billing.invoice.state.due_now / 100).toFixed(2)
        : '',
);
const methodOptions = computed(() => [
    { value: '', label: 'Select method' },
    ...props.billing.methods.map((method) => ({
        value: method.code,
        label: method.name,
    })),
]);
const panelOptions = computed(() => [
    { value: '', label: 'Select Panel' },
    ...props.billing.panels.map((panel) => ({
        value: panel.id,
        label: panel.name,
    })),
]);
const panel = computed(() => props.billing.panel?.panelName);
const lines = computed(() => props.billing.invoice?.lines ?? []);
// DSP-PAY-1: `after` runs once the request succeeded and the page holds the new figures.
const post = (
    url: string,
    extra: Record<string, string | number | boolean | null> = {},
    after?: () => void,
) => {
    if (busy.value || contextCleared.value) {
        return;
    }

    let succeeded = false;
    busy.value = true;
    error.value = '';
    router.post(
        url,
        {
            expected_branch_id: page.props.branchContext?.active?.id ?? 0,
            lock_version: props.billing.invoice?.lockVersion ?? null,
            return_to: props.manage ? 'payments' : 'billing',
            ...extra,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                error.value =
                    Object.values(errors)[0] ??
                    'The request could not be completed.';
            },
            onSuccess: () => {
                clearEntry();
                succeeded = true;
            },
            onFinish: () => {
                busy.value = false;

                if (succeeded) {
                    after?.();
                }
            },
        },
    );
};
const payment = () => {
    const sen = toSen(form.amount);

    if (sen === null) {
        error.value =
            'Enter an exact MYR amount with at most two decimal places.';

        return;
    }

    post(
        `${invoiceBase.value}/payments`,
        {
            amount_sen: sen,
            method: form.method,
            reference: form.reference || null,
            idempotency_key: paymentKey,
        },
        openCompletionWhenPaid,
    );
};
// DSP-PAY-1 (owner, 14 Dec 2026): dispense, then pay on one page. Confirming the bill finalises it and opens the
// payment straight away; once nothing is due, the Complete Visitation question opens by itself.
const openCompletionWhenPaid = () => {
    if (
        !props.manage &&
        props.billing.can.complete &&
        props.billing.invoice?.state.due_now === 0
    ) {
        completionOpen.value = true;
        justPaid.value = true;
    }
};
// The newest posted receipt, shown as "Payment received" only when the question opens right after a payment.
const justPaid = ref(false);
watch(completionOpen, (open) => {
    if (!open) {
        justPaid.value = false;
    }
});
const paidReceipt = computed(() => {
    const receipt = [...props.billing.payments]
        .reverse()
        .find((r) => r.status === 'posted');

    if (!justPaid.value || !receipt) {
        return null;
    }

    return {
        number: receipt.number,
        amount: myr(receipt.amountSen),
        method: receipt.method,
        printUrl: props.billing.can.print
            ? `${invoiceBase.value}/receipts/${receipt.publicId}/issue`
            : null,
    };
});
// Clinic operation (owner, 20 Dec 2026, from the prototype): "Dispense and pay" in one pop-up. It opens by itself
// right after dispensing, and from "Confirm bill and take RM". Take confirms a draft bill first, then records the
// payment of the amount due with the existing actions.
const payOpen = ref(false);
const canDispensePay = computed(
    () =>
        !props.manage &&
        !!props.billing.invoice &&
        props.billing.invoice.state.due_now > 0 &&
        props.billing.methods.length > 0 &&
        (props.billing.can.pay ||
            (props.billing.can.finalize && props.billing.can.payNext)),
);

// Owner, 21 Dec 2026 (card A): "Take payment" on the board opens the same pop-up over the board (?pay=1), as in the
// prototype. With nothing left to pay, the Complete Visitation question opens over the board instead.
const payFromBoard = /[?&]pay=1(&|$)/.test(page.url ?? '');

if (
    ((page.flash as { dispensePay?: boolean } | undefined)?.dispensePay ||
        payFromBoard) &&
    canDispensePay.value
) {
    payOpen.value = true;
} else if (payFromBoard) {
    openCompletionWhenPaid();
}

// Owner, 21 Dec 2026 ("why open patient billing at the back?"): right after dispensing, as in the prototype, the
// pop-up sits straight over the board. The Patient Billing page stays hidden behind it, and closing the pop-up (or
// the Payment received one after it) goes back to the board. Opened from "Confirm bill" on the page, the page stays.
const overBoard = ref(payOpen.value || completionOpen.value);
const hideBehind = computed(
    () => overBoard.value && (payOpen.value || completionOpen.value),
);
watch(hideBehind, (hide) => {
    if (!hide && overBoard.value) {
        router.visit('/registration?tab=billing');
    }
});

const takeFromDialog = (choice: { method: string; reference: string }) => {
    // The same payment entry as Record new payment, for the amount due.
    const pay = () => {
        form.amount = dueNowText.value;
        form.method = choice.method;
        form.reference = choice.reference;
        payment();
    };

    if (props.billing.can.finalize) {
        post(`${invoiceBase.value}/finalize`, {}, pay);
    } else {
        pay();
    }
};
watch(completionOpen, (open) => {
    if (open) {
        payOpen.value = false;
    }
});
const payLaterFromDialog = () => {
    // Pay later is a form on the billing page, so show the page again.
    overBoard.value = false;
    payOpen.value = false;
    openEntry('deferment');
};
const confirmBill = () =>
    canDispensePay.value
        ? (payOpen.value = true)
        : post(`${invoiceBase.value}/finalize`, {}, () => {
              if (props.billing.can.payNext && dueNowText.value !== '0.00') {
                  if (props.billing.methods.length === 1) {
                      form.method = props.billing.methods[0].code;
                  }

                  startPayment();
              } else {
                  openCompletionWhenPaid();
              }
          });
const propose = (kind: string) => {
    const sen = toSen(form.responsibility_amount);

    if (sen === null) {
        error.value =
            'Enter the amount the Panel or pay later will cover, in MYR with at most two decimal places.';

        return;
    }

    post(`${invoiceBase.value}/responsibility/${kind}`, {
        amount_sen: sen,
        reason: form.reason,
        due_date: form.due_date || null,
        panel_id: form.panel_id || null,
        member_reference: form.member_reference || null,
    });
};
const approve = (kind: string, proposal: Responsibility) =>
    post(
        `${invoiceBase.value}/responsibility/${kind}/${proposal.publicId}/approve`,
        { proposal_lock_version: proposal.lockVersion },
    );
const reverse = (receipt: Receipt) =>
    post(`${invoiceBase.value}/payments/${receipt.publicId}/reverse`, {
        payment_lock_version: receipt.lockVersion,
        reason: form.reason,
        recording_error_only: form.recording_error_only,
    });
</script>

<template>
    <Head :title="manage ? 'Payments' : 'Patient Billing'" />
    <main
        v-if="contextCleared"
        class="mx-auto max-w-3xl space-y-3 p-6 text-sm"
        role="status"
    >
        <p>Billing context cleared.</p>
        <ActionLink href="/workspace" variant="secondary">
            Return to Workspace
        </ActionLink>
    </main>
    <main
        v-else
        :style="hideBehind ? { visibility: 'hidden' } : undefined"
        class="billing-workspace flex w-full flex-1 flex-col text-sm"
        :class="!manage && 'bg-[#f5f7fb]! dark:bg-background!'"
        data-testid="active-billing"
    >
        <!-- CL3 (demo PatientBilling): back link above; title and subline; the page's actions on the right. -->
        <header class="flex flex-col gap-2 px-4 pt-4 pb-2 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <BackLink v-if="manage" :href="base" label="Billing" />
                <BackLink
                    v-else-if="billing.backLink"
                    :href="billing.backLink.href"
                    :label="billing.backLink.label"
                />
                <h1
                    class="leading-tight tracking-[-0.02em]"
                    :class="
                        manage
                            ? 'text-[26px] font-semibold'
                            : 'text-[24px] font-bold text-[#17171c] dark:text-foreground'
                    "
                >
                    {{
                        manage
                            ? 'Payments'
                            : isCompleted
                              ? 'Completed Visit'
                              : 'Patient Billing'
                    }}
                </h1>
                <span
                    class="min-w-0 text-[13px] break-words text-muted-foreground"
                    data-testid="billing-subline"
                    >{{ billing.branch }} ·
                    <template v-if="manage"
                        >{{ billing.patient.name }} · </template
                    >{{ billing.visit.visitNumber
                    }}<template v-if="manage">
                        ·
                        <span class="whitespace-nowrap">{{
                            billing.invoice?.number ?? 'No invoice'
                        }}</span></template
                    ></span
                >
                <StatusBadge v-if="manage" :status="billing.visit.status" />
                <span
                    v-if="isCompleted"
                    class="text-[13px] text-muted-foreground"
                    >Read-only Visit record</span
                >
                <div
                    class="flex w-full flex-wrap items-center gap-2 lg:ml-auto lg:w-auto lg:justify-end"
                    data-testid="billing-header-actions"
                >
                    <ActionLink
                        v-if="!manage && billing.panelClaim"
                        :href="billing.panelClaim.href"
                        variant="outline"
                        data-testid="panel-claim-link"
                        >{{ billing.panelClaim.label }}</ActionLink
                    >
                    <ActionLink
                        v-if="!manage && billing.familyBillUrl"
                        :href="billing.familyBillUrl"
                        variant="outline"
                        data-testid="family-bill-link"
                        class="rounded-full"
                        >Family bill</ActionLink
                    >

                    <template v-if="!manage && billing.invoice"
                        ><IssuePrintButton
                            v-if="billing.can.print && billing.can.printInvoice"
                            :url="`${invoiceBase}/issue`"
                            label="Print invoice"
                            variant="outline"
                            soft
                            return-to="billing"
                    /></template>
                    <Button
                        v-if="!manage"
                        variant="outline"
                        size="icon"
                        class="size-10 rounded-[12px] border-0 bg-white shadow-[0_1px_2px_rgba(0,0,0,0.06)] hover:bg-white/80 dark:bg-card"
                        aria-label="More about this bill"
                        data-testid="billing-more-button"
                        @click="moreOpen = true"
                        ><Ellipsis class="size-4" aria-hidden="true"
                    /></Button>
                </div>
            </div>
        </header>
        <p
            v-if="error"
            role="alert"
            class="mx-4 mt-3 rounded-[14px] border border-destructive/25 bg-destructive/10 p-3 text-destructive sm:mx-6 lg:mx-8"
        >
            {{ error }}
        </p>
        <!-- BIL-32 (Daniel): the day-close state sits at the top, above the columns, so nobody hunts for a missing button. -->
        <div
            v-if="billing.dayClose"
            class="mx-4 mt-3 flex items-start gap-2 rounded-[14px] border p-3 text-sm sm:mx-6 lg:mx-8"
            :class="
                billing.dayClose.paused
                    ? 'border-warning/25 bg-warning-wash text-warning-strong'
                    : 'border-border bg-card-quiet'
            "
            role="status"
            data-testid="day-close-banner"
        >
            <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
                {{
                    billing.dayClose.paused
                        ? billing.dayClose.message
                        : 'This day is locked. Only a refund is possible.'
                }}
            </p>
        </div>
        <div
            :class="
                manage
                    ? 'mx-auto grid w-full max-w-[1440px] gap-4 px-4 py-4 sm:px-6 lg:px-8'
                    : 'grid min-w-0 items-start gap-4 px-4 py-4 sm:px-6 lg:grid-cols-[minmax(0,1fr)_380px] lg:px-8'
            "
            data-testid="billing-columns"
        >
            <!-- Page review 34 (layout C, owner 8 Dec 2026): the patient, Due now and the way of paying sit in one blue card
                 at the top, first on a phone too. Cash or Non-cash is chosen first, then the non-cash type. -->
            <section
                v-if="!manage"
                class="min-w-0 rounded-[22px] bg-[linear-gradient(150deg,#0a66e4,#2b8bff)] p-5 text-white lg:col-start-2 lg:row-start-1"
                data-testid="billing-hero"
            >
                <!-- Page 5 (prototype): name, then Due now, the four totals and the ways of paying, top to bottom. -->
                <div class="flex flex-col gap-2">
                    <div class="contents">
                        <dl
                            v-if="billing.invoice"
                            class="order-2 grid"
                            data-testid="billing-hero-tiles"
                        >
                            <div
                                v-for="tile in [
                                    {
                                        label: 'Invoice total',
                                        value: billing.invoice.state.total,
                                    },
                                    {
                                        label: 'Paid',
                                        value: billing.invoice.state.self_pay,
                                    },
                                    {
                                        label: 'Panel',
                                        value: billing.invoice.state.panel,
                                    },
                                    {
                                        label: 'Pay later',
                                        value: billing.invoice.state.deferred,
                                    },
                                ]"
                                :key="tile.label"
                                v-show="
                                    tile.label === 'Invoice total' ||
                                    tile.value !== 0
                                "
                                class="flex justify-between gap-3 py-1.5 text-[13.5px] text-[#dbe8ff]"
                            >
                                <dt>{{ tile.label }}</dt>
                                <dd class="whitespace-nowrap tabular-nums">
                                    {{ tile.label === 'Paid' ? '− ' : ''
                                    }}{{ myr(tile.value) }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <div class="contents [&>*]:order-3">
                        <template v-if="billing.invoice">
                            <div
                                class="!order-1"
                                data-testid="billing-due-now-hero"
                            >
                                <p
                                    class="text-[13px] font-medium text-white/80"
                                >
                                    Due now
                                </p>
                                <p
                                    class="text-[42px] leading-tight font-bold tracking-[-0.035em] whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(billing.invoice.state.due_now) }}
                                </p>
                            </div>
                        </template>
                    </div>
                </div>
            </section>
            <Dialog v-if="!manage" v-model:open="moreOpen"
                ><DialogContent
                    class="max-h-[90dvh] overflow-y-auto sm:max-w-xl"
                    ><DialogHeader
                        ><DialogTitle class="text-base"
                            >More about this bill</DialogTitle
                        ><DialogDescription
                            >Bill to, notes, other bills and
                            activity.</DialogDescription
                        ></DialogHeader
                    >
                    <aside
                        class="grid min-w-0 gap-3"
                        data-testid="billing-more"
                    >
                        <div class="flex flex-wrap gap-2">
                            <InvoiceActivityDrawer
                                v-if="!manage"
                                :context="billing.activity"
                                :notes-context="billing.notes"
                            />
                        </div>
                        <p
                            v-if="
                                billing.can.print && !billing.can.printInvoice
                            "
                            class="text-[13px] text-muted-foreground"
                            data-testid="panel-no-invoice-print"
                        >
                            Panel patient: no invoice is printed. A receipt
                            prints only for cash the patient paid.
                        </p>
                        <IssuedCopies
                            v-if="billing.issuedCopies"
                            :copies="billing.issuedCopies"
                            :base="base"
                            :return-to="manage ? 'payments' : 'billing'"
                        />
                        <template v-if="billing.invoice"
                            ><InvoiceAdjustmentDialog
                                v-if="!manage"
                                :billing="billing"
                        /></template>
                        <section
                            v-if="billing.waitingToPay"
                            class="overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
                            aria-labelledby="billing-waiting-heading"
                            data-testid="billing-waiting-to-pay"
                        >
                            <h2
                                id="billing-waiting-heading"
                                class="px-4 pt-4 pb-2 text-[15px] font-semibold"
                            >
                                Waiting to pay ·
                                {{ billing.waitingToPay.total }}
                            </h2>
                            <p
                                v-if="!billing.waitingToPay.rows.length"
                                class="px-4 pb-4 text-[13px] text-muted-foreground"
                            >
                                No one is waiting to pay.
                            </p>
                            <ul v-else class="px-2 pb-2">
                                <li
                                    v-for="row in billing.waitingToPay.rows"
                                    :key="row.visitNumber"
                                >
                                    <component
                                        :is="
                                            row.billingUrl && !row.current
                                                ? 'a'
                                                : 'div'
                                        "
                                        :href="
                                            row.billingUrl && !row.current
                                                ? row.billingUrl
                                                : undefined
                                        "
                                        :aria-current="
                                            row.current ? 'page' : undefined
                                        "
                                        class="flex min-h-11 items-center gap-3 rounded-[10px] px-2 py-1.5 text-[13.5px]"
                                        :class="
                                            row.current
                                                ? 'bg-primary/10 font-semibold'
                                                : 'hover:bg-muted'
                                        "
                                        data-testid="billing-waiting-row"
                                    >
                                        <span
                                            class="w-14 shrink-0 font-semibold tabular-nums"
                                            >{{ row.queueNumber ?? '—' }}</span
                                        >
                                        <span class="min-w-0 truncate">{{
                                            row.patient
                                        }}</span>
                                    </component>
                                </li>
                            </ul>
                        </section>
                        <!-- Page review 34: the patient sits in the blue card; this card keeps only Bill to and the notes. -->
                        <section
                            v-if="billing.billTo || billing.notes"
                            class="divide-y overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
                            data-testid="billing-bill-to-card"
                        >
                            <div v-if="billing.billTo" class="p-4">
                                <InvoiceBillTo :context="billing.billTo" />
                            </div>
                            <div
                                v-if="billing.notes"
                                class="flex flex-wrap items-center justify-between gap-2 p-4"
                            >
                                <span class="font-medium">Invoice notes</span>
                                <InvoiceNotes :context="billing.notes" />
                            </div>
                        </section>
                        <OutstandingBills :groups="billing.outstanding" />
                        <section
                            v-if="billing.voidedInvoices?.length"
                            class="rounded-2xl bg-card p-4 text-[13px] shadow-card dark:ring-1 dark:ring-white/5"
                            aria-labelledby="voided-invoices-heading"
                            data-testid="voided-invoices"
                        >
                            <h2
                                id="voided-invoices-heading"
                                class="font-semibold"
                            >
                                Voided invoices
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Kept for the record. They no longer count
                                towards what is owed.
                            </p>
                            <div
                                v-for="voided in billing.voidedInvoices"
                                :key="voided.number"
                                class="mt-2 rounded-[10px] bg-card-quiet p-2"
                            >
                                <p class="text-sm tabular-nums">
                                    <span class="font-medium">{{
                                        voided.number
                                    }}</span>
                                    · {{ myr(voided.totalSen) }}
                                    <StatusBadge
                                        status="voided"
                                        tone="neutral"
                                        class="ml-1 align-middle"
                                    />
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ voided.voidedAt }} by
                                    {{ voided.voidedBy }}
                                </p>
                                <ul
                                    class="mt-1 space-y-0.5"
                                    :aria-label="`Receipts of ${voided.number}`"
                                >
                                    <li
                                        v-for="r in voided.receipts"
                                        :key="r.number"
                                        class="text-xs tabular-nums"
                                    >
                                        {{ r.number }} · {{ r.method }} ·
                                        {{ myr(r.amountSen) }} ·
                                        {{
                                            r.status === 'reversed'
                                                ? 'Reversed'
                                                : 'Received'
                                        }}
                                    </li>
                                </ul>
                            </div>
                        </section>
                        <!-- CL3 (demo PatientBilling): the visit's timeline and the page's helpful info. -->
                        <div
                            v-if="billing.activity"
                            class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                            data-testid="billing-timeline"
                        >
                            <InvoiceActivityList :context="billing.activity" />
                        </div></aside></DialogContent
            ></Dialog>
            <section
                v-if="!manage"
                class="min-w-0 overflow-hidden rounded-[20px] bg-card shadow-[0_1px_2px_rgba(16,24,40,0.05)] max-lg:order-1 lg:col-start-1 lg:row-span-2 lg:row-start-1 dark:ring-1 dark:ring-white/5"
            >
                <!-- Gaya 2 (owner pick, 24 Dec 2026): the patient leads the bill card; Due now and paying sit on the right. -->
                <div
                    class="flex flex-wrap items-center gap-3 px-5 pt-5"
                    data-testid="billing-patient"
                >
                    <span
                        class="grid size-11 shrink-0 place-items-center rounded-[14px] bg-primary/10 font-bold text-primary"
                        aria-hidden="true"
                        >{{ initials }}</span
                    >
                    <div class="min-w-0 flex-1">
                        <h2 class="text-[15px] font-semibold break-words">
                            <a
                                v-if="billing.patient.profileUrl"
                                :href="billing.patient.profileUrl"
                                class="hover:text-primary"
                                >{{ billing.patient.name }}</a
                            ><template v-else>{{
                                billing.patient.name
                            }}</template>
                        </h2>
                        <p class="text-[13px] text-muted-foreground">
                            {{ billing.patient.patientNumber }} ·
                            <span class="whitespace-nowrap">{{
                                billing.visit.visitNumber
                            }}</span>
                            · {{ billing.visit.coverage
                            }}<template v-if="billing.visit.completedAt">
                                · Completed
                                {{ billing.visit.completedAt }}</template
                            >
                        </p>
                        <ForeignPatientNote
                            :foreign="billing.patient.foreign"
                        />
                    </div>
                    <span
                        class="rounded-[8px] px-2 py-[3px] text-[12px] font-semibold whitespace-nowrap"
                        :class="
                            billing.invoice?.status === 'finalized'
                                ? 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-success/15 dark:text-success'
                                : 'bg-[#fff4dc] text-[#8a5a00] dark:bg-warning/15 dark:text-warning'
                        "
                        data-testid="billing-invoice-heading"
                        >{{
                            billing.invoice
                                ? `${billing.invoice.number ?? 'Draft Invoice'} · ${billing.invoice.status === 'finalized' ? 'Finalized' : 'Draft'}`
                                : 'Awaiting billing'
                        }}</span
                    >
                </div>

                <div
                    v-if="billing.familyBillUrl"
                    class="mx-4 mt-4 flex flex-wrap items-center gap-3 rounded-[14px] border border-dashed bg-card-quiet p-3"
                    data-testid="billing-family-card"
                >
                    <div class="min-w-0 flex-1">
                        <p class="text-[13.5px] font-semibold">
                            Family bill available
                        </p>
                        <p class="text-[12.5px] text-muted-foreground">
                            Family members have open bills. Each keeps a
                            separate invoice and receipt.
                        </p>
                    </div>
                    <ActionLink
                        :href="billing.familyBillUrl"
                        variant="outline"
                        class="rounded-full"
                        >Open family bill</ActionLink
                    >
                </div>
                <p
                    v-if="!billing.invoice"
                    class="px-4 py-6 text-xs text-muted-foreground"
                >
                    Awaiting billing. Build the draft from completed fulfilment
                    and confirmed services. No stock is moved here.
                </p>
                <BillingChargeRows v-else :lines="lines" :panel="panel" list />
                <div
                    v-if="billing.invoice"
                    class="mx-5 flex min-h-12 items-center justify-between border-t border-[#f0f2f6] pt-3 pb-4 text-[14px] font-bold dark:border-border"
                    data-testid="billing-invoice-total"
                >
                    <span>Invoice total</span
                    ><span class="whitespace-nowrap tabular-nums">{{
                        myr(billing.invoice.state.total)
                    }}</span>
                </div>
                <div
                    v-if="billing.can.build && billing.invoice"
                    class="flex flex-wrap gap-2 border-t p-3"
                >
                    <Button
                        variant="outline"
                        size="sm"
                        class="rounded-[12px]"
                        :disabled="busy"
                        @click="post(`${base}/build`)"
                        >Refresh draft</Button
                    >
                </div>
            </section>
            <!-- Page 35 (layout C): on Manage payments the patient, Due now and the receipt totals sit in one blue card. -->
            <section
                v-if="manage"
                class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                data-testid="manage-hero"
            >
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold">
                            {{ billing.patient.name }}
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ billing.patient.patientNumber }} ·
                            {{ billing.visit.visitNumber }} ·
                            {{ billing.visit.coverage }}
                        </p>
                        <ForeignPatientNote
                            :foreign="billing.patient.foreign"
                        />
                    </div>
                    <dl v-if="billing.invoice" class="sm:text-right">
                        <dt class="text-xs font-medium text-muted-foreground">
                            Due now
                        </dt>
                        <dd
                            class="mt-1 text-3xl font-semibold tracking-tight whitespace-nowrap tabular-nums"
                        >
                            {{ myr(billing.invoice.state.due_now) }}
                        </dd>
                    </dl>
                </div>
                <dl
                    v-if="billing.invoice"
                    class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4"
                    data-testid="manage-strip"
                >
                    <div
                        v-for="tile in [
                            {
                                label: 'Invoice total',
                                value: myr(manageStrip.totalSen),
                            },
                            {
                                label: 'Received',
                                value: myr(manageStrip.receivedSen),
                            },
                            {
                                label: 'Reversed',
                                value: myr(manageStrip.reversedSen),
                            },
                            {
                                label:
                                    manageStrip.waitingForYou === 1
                                        ? 'Refund waiting for you'
                                        : 'Refunds waiting for you',
                                value: String(manageStrip.waitingForYou),
                                warn: manageStrip.waitingForYou > 0,
                            },
                        ]"
                        :key="tile.label"
                        class="flex flex-col-reverse rounded-xl p-3"
                        :class="
                            tile.warn
                                ? 'bg-warning-wash text-warning-strong'
                                : 'bg-card/70 dark:bg-white/5'
                        "
                    >
                        <dt
                            class="text-xs"
                            :class="!tile.warn && 'text-muted-foreground'"
                        >
                            {{ tile.label }}
                        </dt>
                        <dd
                            class="text-base font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ tile.value }}
                        </dd>
                    </div>
                </dl>
            </section>
            <aside
                v-if="manage || billing.invoice"
                class="min-w-0 max-lg:order-2 max-lg:flex max-lg:flex-col max-lg:gap-3 max-lg:space-y-0"
                :class="
                    manage
                        ? 'space-y-4 xl:flow-root xl:[&>*:not([data-testid=billing-financial-summary])]:mr-[346px]'
                        : 'grid items-start gap-3 sm:grid-cols-2 lg:col-start-1 lg:row-start-3 sm:[&>*]:col-span-2'
                "
                data-testid="billing-financial"
            >
                <!-- Page 35 (layout C): on Manage payments the summary is a soft card on the right from xl. -->
                <!-- Design A (owner 24 Dec 2026): Due now lives in the dark card, so this card shows only for an adjustment, a refund credit or a hold. -->
                <div
                    v-if="
                        manage ||
                        adjustment.adjustmentSen !== 0 ||
                        billing.invoice?.refundCreditSen ||
                        billing.invoice?.correctionHold
                    "
                    class="min-w-0 space-y-3"
                    :class="
                        manage
                            ? 'rounded-2xl bg-card p-4 shadow-card xl:float-right xl:w-[330px] dark:ring-1 dark:ring-white/5'
                            : 'rounded-[18px] bg-card p-4 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)] sm:!col-span-1 dark:ring-1 dark:ring-white/5'
                    "
                    data-testid="billing-financial-summary"
                >
                    <template v-if="billing.invoice">
                        <!-- Page 5 (prototype): the Pay tab keeps a short summary; the full rows stay on the next tab. -->
                        <template v-if="!manage">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <h2 class="font-semibold">
                                        Financial summary
                                    </h2>
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            billing.invoice.number ??
                                            'Draft Invoice'
                                        }}
                                    </p>
                                </div>
                            </div>
                            <dl
                                class="divide-y border-t text-[13px]"
                                data-testid="billing-pay-summary"
                            >
                                <div class="flex justify-between py-2">
                                    <dt>Outstanding</dt>
                                    <dd class="tabular-nums">
                                        {{
                                            myr(
                                                outstandingSen(
                                                    billing.invoice.state,
                                                ),
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div
                                    class="flex justify-between py-2 font-semibold"
                                >
                                    <dt>Due Now</dt>
                                    <dd class="tabular-nums">
                                        {{ myr(billing.invoice.state.due_now) }}
                                    </dd>
                                </div>
                            </dl>
                        </template>
                        <div
                            v-if="manage"
                            class="flex items-start justify-between gap-3"
                        >
                            <div>
                                <p class="text-xs text-muted-foreground">
                                    Financial summary
                                </p>
                                <h2 class="font-semibold">
                                    {{
                                        billing.invoice.number ??
                                        'Draft Invoice'
                                    }}
                                </h2>
                            </div>
                            <StatusBadge :status="billing.invoice.status" />
                        </div>
                        <dl
                            v-if="manage"
                            class="billing-summary-grid mt-4 grid auto-rows-[44px] text-[13px]"
                            :class="
                                manage &&
                                'gap-x-8 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-1'
                            "
                            data-testid="billing-summary-grid"
                        >
                            <div class="billing-summary-row">
                                <dt class="font-medium">Invoice Total</dt>
                                <dd class="font-semibold tabular-nums">
                                    {{ myr(billing.invoice.state.total) }}
                                </dd>
                            </div>
                            <div
                                v-for="[key, label] in responsibilityTotals"
                                :key="key"
                                class="billing-summary-row"
                            >
                                <dt class="text-muted-foreground">
                                    {{ label }}
                                </dt>
                                <dd class="text-right tabular-nums">
                                    {{ myr(billing.invoice.state[key]) }}
                                </dd>
                            </div>
                            <div class="billing-summary-row">
                                <dt class="font-medium">Outstanding</dt>
                                <dd class="text-right font-medium tabular-nums">
                                    {{
                                        myr(
                                            outstandingSen(
                                                billing.invoice.state,
                                            ),
                                        )
                                    }}
                                </dd>
                            </div>
                            <div
                                class="billing-summary-row"
                                :class="!manage && 'rounded-lg bg-muted'"
                            >
                                <dt class="font-semibold">Due Now</dt>
                                <dd class="font-semibold tabular-nums">
                                    {{ myr(billing.invoice.state.due_now) }}
                                </dd>
                            </div>
                        </dl>
                        <dl
                            v-if="
                                adjustment.adjustmentSen !== 0 ||
                                billing.invoice.refundCreditSen
                            "
                            class="mt-2 border-t pt-2 text-xs"
                        >
                            <div class="flex justify-between py-1">
                                <dt>Original subtotal</dt>
                                <dd>
                                    {{ myr(adjustment.subtotalSen) }}
                                </dd>
                            </div>
                            <div
                                v-if="adjustment.adjustmentSen !== 0"
                                class="flex justify-between py-1"
                            >
                                <dt>
                                    {{
                                        adjustment.adjustmentSen < 0
                                            ? 'Discount'
                                            : 'Surcharge'
                                    }}
                                </dt>
                                <dd class="tabular-nums">
                                    {{ adjustment.adjustmentSen < 0 ? '−' : '+'
                                    }}{{
                                        myr(Math.abs(adjustment.adjustmentSen))
                                    }}
                                </dd>
                            </div>
                            <div
                                v-if="billing.invoice.refundCreditSen"
                                class="flex justify-between py-1"
                                data-testid="billing-refund-credit"
                            >
                                <dt>Refund credit</dt>
                                <dd class="tabular-nums">
                                    −{{ myr(billing.invoice.refundCreditSen) }}
                                </dd>
                            </div>
                        </dl>
                        <p v-if="billing.invoice.correctionHold" role="status">
                            Correction hold — review required.
                        </p>
                        <details
                            v-if="billing.can.pay || billing.can.panelPropose"
                            class="mt-3 text-xs"
                        >
                            <summary class="cursor-pointer font-medium">
                                Billing help
                            </summary>
                            <p
                                v-if="
                                    billing.can.pay || billing.can.panelPropose
                                "
                                class="mt-3 rounded-[10px] bg-card-quiet p-3 text-xs text-muted-foreground"
                                data-testid="billing-howto"
                            >
                                <span class="font-semibold text-foreground"
                                    >How to settle this invoice.</span
                                >
                                Use Add → Record new payment for money received.
                                Use Add → Propose Panel responsibility or
                                Request pay later for approval, then collect any
                                remaining patient balance.
                            </p>
                        </details></template
                    >
                </div>
                <p
                    v-if="manage && !billing.invoice"
                    class="text-xs text-muted-foreground"
                >
                    Build a draft to see the financial summary.
                </p>
                <section
                    v-if="billing.invoice"
                    :class="
                        manage
                            ? 'rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5'
                            : 'overflow-hidden rounded-[20px] bg-card shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5'
                    "
                    data-testid="billing-payments"
                >
                    <header
                        class="flex items-center justify-between gap-2"
                        :class="manage ? 'px-4 pt-4 pb-3' : 'px-5 pt-4 pb-1'"
                    >
                        <h3 class="font-semibold">Payments</h3>
                        <span
                            v-if="!manage"
                            class="text-[13px] text-muted-foreground"
                            >{{ billing.payments.length }}
                            {{
                                billing.payments.length === 1
                                    ? 'receipt'
                                    : 'receipts'
                            }}</span
                        >
                        <div v-if="manage" class="flex gap-2">
                            <DropdownMenu
                                v-if="
                                    manage &&
                                    (billing.can.pay ||
                                        billing.can.panelPropose ||
                                        billing.can.deferPropose)
                                "
                                ><DropdownMenuTrigger as-child
                                    ><Button
                                        type="button"
                                        variant="outline"
                                        :disabled="busy"
                                        >Add</Button
                                    ></DropdownMenuTrigger
                                ><DropdownMenuContent align="end"
                                    ><DropdownMenuItem
                                        v-if="billing.can.pay"
                                        @select="openEntry('payment')"
                                        >Record new payment</DropdownMenuItem
                                    ><DropdownMenuItem
                                        v-if="billing.can.panelPropose"
                                        @select="openEntry('panel')"
                                        >Propose Panel
                                        responsibility</DropdownMenuItem
                                    ><DropdownMenuItem
                                        v-if="billing.can.deferPropose"
                                        @select="openEntry('deferment')"
                                        >Request pay later</DropdownMenuItem
                                    ></DropdownMenuContent
                                ></DropdownMenu
                            >
                        </div>
                    </header>
                    <p
                        v-if="!billing.payments.length"
                        class="p-3 text-xs text-muted-foreground"
                    >
                        No payments recorded.
                    </p>
                    <ul
                        v-else-if="manage"
                        class="hidden space-y-2 px-4 pb-4 sm:block"
                        aria-label="Receipts"
                    >
                        <li
                            v-for="receipt in billing.payments"
                            :key="receipt.publicId"
                            class="flex items-center gap-4 rounded-xl bg-muted/50 px-4 py-3 text-sm dark:bg-white/5"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="font-medium">
                                    {{ receipt.method }}
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >· {{ receipt.number }}</span
                                    >
                                </p>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    {{ receipt.receivedAt
                                    }}<span v-if="receipt.recordedBy">
                                        · Recorded by
                                        {{ receipt.recordedBy }}</span
                                    >
                                </p>
                                <p
                                    v-if="receipt.refundedSen"
                                    class="text-xs text-muted-foreground tabular-nums"
                                    data-testid="payment-refunded"
                                >
                                    Refunded {{ myr(receipt.refundedSen) }} ·
                                    {{
                                        myr(
                                            receipt.amountSen -
                                                receipt.refundedSen,
                                        )
                                    }}
                                    kept
                                </p>
                            </div>
                            <p
                                class="text-right font-semibold whitespace-nowrap tabular-nums"
                                :class="
                                    receipt.status === 'reversed' &&
                                    'text-muted-foreground line-through'
                                "
                            >
                                {{ myr(receipt.amountSen) }}
                            </p>
                            <StatusBadge
                                :status="receipt.status"
                                :tone="receiptTone(receipt.status)"
                            />
                            <div class="flex flex-wrap justify-end gap-2">
                                <IssuePrintButton
                                    v-if="billing.can.print"
                                    :url="`${invoiceBase}/receipts/${receipt.publicId}/issue`"
                                    label="Print receipt"
                                    variant="outline"
                                    :return-to="manage ? 'payments' : 'billing'"
                                /><Button
                                    v-if="
                                        billing.can.reverse &&
                                        receipt.status === 'posted' &&
                                        !lockedReceiptIds.has(receipt.publicId)
                                    "
                                    type="button"
                                    variant="outline"
                                    :disabled="busy"
                                    @click="openReversal(receipt)"
                                    >Reverse recording error</Button
                                >
                            </div>
                        </li>
                    </ul>
                    <!-- Page 5 (owner pick A): one bill pop-up, so every receipt carries its Print and Reverse here. -->
                    <ul
                        v-if="billing.payments.length"
                        class="space-y-2 px-3 pb-3"
                        :class="manage && 'sm:hidden'"
                        aria-label="Receipts"
                    >
                        <li
                            v-for="receipt in billing.payments"
                            :key="receipt.publicId"
                            class="flex items-center gap-3 rounded-[14px] bg-[#f8f9fc] p-3 dark:bg-white/5"
                        >
                            <span
                                class="grid size-9 shrink-0 place-items-center rounded-[10px]"
                                :class="
                                    receipt.status === 'posted'
                                        ? 'bg-success-wash text-success'
                                        : 'bg-muted text-muted-foreground'
                                "
                                aria-hidden="true"
                                ><Check
                                    v-if="receipt.status === 'posted'"
                                    class="size-4" /><Undo2
                                    v-else
                                    class="size-4"
                            /></span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="font-semibold tabular-nums"
                                    :class="
                                        receipt.status === 'reversed' &&
                                        'text-muted-foreground line-through'
                                    "
                                >
                                    {{ myr(receipt.amountSen) }} ·
                                    {{ receipt.method }}
                                </p>
                                <p
                                    class="text-xs break-words text-muted-foreground"
                                >
                                    {{ receipt.number }} ·
                                    {{ receipt.receivedAt
                                    }}<template v-if="receipt.recordedBy">
                                        · Recorded by
                                        {{ receipt.recordedBy }}</template
                                    >
                                </p>
                                <p
                                    v-if="receipt.refundedSen"
                                    class="text-xs text-muted-foreground tabular-nums"
                                    data-testid="payment-refunded"
                                >
                                    Refunded {{ myr(receipt.refundedSen) }} ·
                                    {{
                                        myr(
                                            receipt.amountSen -
                                                receipt.refundedSen,
                                        )
                                    }}
                                    kept
                                </p>
                            </div>
                            <StatusBadge
                                :status="receipt.status"
                                :tone="receiptTone(receipt.status)"
                                v-if="receipt.status !== 'posted'"
                            />
                            <IssuePrintButton
                                v-if="billing.can.print"
                                :url="`${invoiceBase}/receipts/${receipt.publicId}/issue`"
                                label="Print receipt"
                                variant="outline"
                                icon
                                :return-to="manage ? 'payments' : 'billing'"
                            /><Button
                                v-if="
                                    billing.can.reverse &&
                                    receipt.status === 'posted' &&
                                    !lockedReceiptIds.has(receipt.publicId)
                                "
                                type="button"
                                variant="outline"
                                size="icon"
                                class="size-8 rounded-[10px] border-[#e5e7eb] bg-white text-foreground/80 shadow-none hover:bg-muted dark:border-border dark:bg-card"
                                title="Reverse recording error"
                                :disabled="busy"
                                @click="openReversal(receipt)"
                                ><Undo2
                                    class="size-4"
                                    aria-hidden="true"
                                /><span class="sr-only"
                                    >Reverse recording error</span
                                ></Button
                            >
                        </li>
                    </ul>
                </section>
                <!-- BIL-32: the locked receipts and their Reverse and refund, beside the receipts they explain. -->
                <DayCloseNotice
                    v-if="
                        billing.dayClose &&
                        !billing.dayClose.paused &&
                        billing.dayClose.lockedReceipts.length
                    "
                    :day-close="billing.dayClose"
                    :base="invoiceBase"
                    :invoice-lock-version="billing.invoice?.lockVersion ?? null"
                    :manage="manage"
                />
                <InvoiceActivityList
                    v-if="manage && billing.invoice"
                    :context="billing.activity"
                    class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                />
                <div
                    v-if="billing.panelVisitLimit?.over"
                    role="note"
                    data-testid="panel-visit-limit"
                    class="rounded-[14px] border border-warning/25 bg-warning-wash p-3 text-xs text-warning-strong"
                >
                    <p class="flex items-center gap-2 font-semibold">
                        <span
                            aria-hidden="true"
                            class="size-2 shrink-0 rounded-full bg-current"
                        />
                        Above the Panel's limit per visit
                    </p>
                    <p>
                        This visit's total is
                        {{ myrNoBreak(billing.panelVisitLimit.totalSen) }}; the
                        Panel's limit is
                        {{ myrNoBreak(billing.panelVisitLimit.limitSen) }}. This
                        is a warning only. You can continue.
                    </p>
                </div>
                <div
                    v-if="billing.panelShortfall"
                    role="note"
                    data-testid="panel-shortfall"
                    class="rounded-[14px] border border-warning/25 bg-warning-wash p-3 text-xs text-warning-strong"
                >
                    <p class="font-semibold">
                        Panel shortfall:
                        {{ myr(billing.panelShortfall.shortfallSen) }}
                    </p>
                    <p>
                        {{
                            billing.panelShortfall.decision === 'rejected'
                                ? 'The Panel rejected the claim.'
                                : billing.panelShortfall.decision ===
                                    'partially_accepted'
                                  ? 'The Panel accepted only part of the claim.'
                                  : 'The claim was for less than the Panel share.'
                        }}
                        The Panel accepted
                        {{ myr(billing.panelShortfall.acceptedSen) }} of its
                        {{ myr(billing.panelShortfall.panelShareSen) }}
                        share.
                    </p>
                    <p class="mt-1">
                        Shown for information only. What the patient owes is
                        unchanged.
                    </p>
                </div>
                <PanelAdjustmentPanel
                    v-if="!manage && billing.panelAdjustment"
                    :adjustment="billing.panelAdjustment"
                />
                <details
                    v-if="!manage && billing.can.void"
                    class="group space-y-3 rounded-[20px] bg-white px-5 py-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:bg-card dark:ring-1 dark:ring-white/5"
                >
                    <summary
                        class="flex cursor-pointer list-none items-center gap-2 font-semibold [&::-webkit-details-marker]:hidden"
                    >
                        <ChevronRight
                            class="size-4 text-muted-foreground transition-transform group-open:rotate-90"
                            aria-hidden="true"
                        />Governed correction
                        <span
                            class="ml-auto text-[12.5px] font-normal text-muted-foreground"
                            >Void and reissue</span
                        >
                    </summary>
                    <p class="text-[12.5px] text-muted-foreground">
                        Recording errors only. No refunds or post-completion
                        accounting correction.
                    </p>
                    <label class="grid gap-1 text-[12.5px] font-medium"
                        ><span>Reason</span
                        ><textarea
                            v-model="form.reason"
                            class="billing-input min-h-20 rounded-[12px]! !border-[1px] border-0 border-[#e5e7eb] bg-white px-3 py-2 text-[14px] dark:bg-background"
                            maxlength="500"
                        /></label
                    ><label class="flex items-center gap-2 text-[13px]"
                        ><input
                            v-model="form.recording_error_only"
                            type="checkbox"
                        />No real refund: recording error only</label
                    ><Button
                        v-if="billing.can.void"
                        variant="outline"
                        class="h-11 w-full rounded-[14px] border-destructive/30 bg-white font-semibold text-destructive hover:bg-destructive/5 dark:bg-card"
                        :disabled="busy || !form.reason"
                        @click="
                            error = '';
                            voidOpen = true;
                        "
                        >Void for reissue</Button
                    >
                </details>
                <!-- UI-P0-1: voiding cannot be undone, so it is confirmed with the invoice and its total named. -->
                <OperationalConfirmDialog
                    v-if="!manage && billing.can.void"
                    v-model:open="voidOpen"
                    title="Void this invoice?"
                    description="The invoice is cancelled for good and cannot be brought back. A new invoice is issued in its place."
                    :hero="{
                        label: 'Invoice total',
                        value: myr(billing.invoice?.state.total ?? 0),
                        detail: `Invoice ${billing.invoice?.number ?? ''} · ${billing.patient.name}`,
                    }"
                    confirm-label="Void invoice"
                    processing-label="Voiding…"
                    :processing="busy"
                    :error="error"
                    destructive
                    @confirm="
                        post(
                            `${invoiceBase}/void`,
                            { reason: form.reason },
                            () => (voidOpen = false),
                        )
                    "
                />
                <ReceiptRefunds
                    v-if="billing.refunds"
                    :refunds="billing.refunds"
                    :base="base"
                    :manage="manage"
                    :corrections-below="!!billing.corrections"
                />
                <ReceiptCorrections
                    v-if="billing.corrections"
                    :corrections="billing.corrections"
                    :base="invoiceBase"
                    :due-now-sen="billing.invoice?.state.due_now ?? 0"
                    :manage="manage"
                />
                <BillingCompletionDialog
                    v-if="!manage && billing.invoice"
                    v-model:open="completionOpen"
                    :visit-number="billing.visit.visitNumber"
                    :patient-name="billing.patient.name"
                    :branch-id="page.props.branchContext?.active?.id ?? 0"
                    :visit-lock-version="billing.visit.lockVersion"
                    :invoice-lock-version="billing.invoice.lockVersion"
                    :paid-receipt="paidReceipt"
                />
                <p
                    class="text-xs text-muted-foreground"
                    :class="!manage && 'px-1'"
                >
                    Billing never deducts stock. Panel and approved pay later
                    are not cash receipts.
                </p>
            </aside>
            <!-- Patient Billing design A (owner 24 Dec 2026): the way of paying, Take and Complete sit in one bar at the bottom. -->
            <section
                v-if="!manage"
                class="grid min-w-0 gap-3 lg:col-start-2 lg:row-span-2 lg:row-start-2"
                data-testid="billing-pay-bar"
            >
                <template v-if="billing.invoice">
                    <section
                        v-if="
                            billing.can.pay ||
                            billing.can.panelPropose ||
                            billing.can.deferPropose
                        "
                        class="grid gap-3"
                        aria-labelledby="billing-pay-with-heading"
                        data-testid="billing-pay-with"
                    >
                        <h3 id="billing-pay-with-heading" class="sr-only">
                            Pay with
                        </h3>
                        <div
                            v-if="
                                (billing.can.pay && billing.methods.length) ||
                                billing.can.deferPropose
                            "
                            role="radiogroup"
                            aria-labelledby="billing-pay-with-heading"
                            class="grid grid-cols-[repeat(auto-fit,minmax(78px,1fr))] gap-2"
                            data-testid="billing-pay-tiles"
                        >
                            <template v-if="billing.can.pay">
                                <button
                                    v-for="method in payTiles"
                                    :key="method.code"
                                    type="button"
                                    role="radio"
                                    :aria-checked="form.method === method.code"
                                    class="pay-tile kp-option flex min-h-[64px] flex-col items-center justify-center gap-1 px-1 py-2 text-center text-[12.5px] font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :class="
                                        form.method === method.code
                                            ? 'text-primary'
                                            : 'text-foreground'
                                    "
                                    :disabled="busy"
                                    @click="chooseMethod(method)"
                                >
                                    <component
                                        :is="methodIcon(method)"
                                        class="size-5"
                                        aria-hidden="true"
                                    />
                                    <span class="line-clamp-2">{{
                                        method.name
                                    }}</span>
                                </button>
                            </template>
                            <button
                                v-if="billing.can.deferPropose"
                                type="button"
                                class="pay-tile kp-option flex min-h-[64px] flex-col items-center justify-center gap-1 px-1 py-2 text-center text-[12.5px] font-semibold text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :disabled="busy"
                                data-testid="billing-pay-later-tile"
                                @click="openEntry('deferment')"
                            >
                                <CalendarClock
                                    class="size-5"
                                    aria-hidden="true"
                                />
                                Pay later<span class="sr-only"
                                    >: Request pay later</span
                                >
                            </button>
                        </div>
                        <Button
                            v-if="billing.can.pay && form.method && dueNowText"
                            type="button"
                            class="h-12 w-full rounded-[14px] bg-[#0a66e4] text-[15px] font-bold hover:bg-[#0a66e4]/90 dark:bg-primary"
                            :disabled="busy"
                            data-testid="billing-take-payment"
                            @click="startPayment"
                            >Take RM {{ dueNowText }}
                            {{
                                billing.methods.find(
                                    (m) => m.code === form.method,
                                )?.name
                            }}</Button
                        >
                        <div class="grid gap-2">
                            <Button
                                v-if="billing.can.pay"
                                type="button"
                                variant="outline"
                                class="h-11 w-full rounded-[14px] border-[#e5e7eb] bg-white text-[14px] font-semibold dark:border-border dark:bg-card"
                                :disabled="busy"
                                data-testid="billing-pay-with-record"
                                @click="startPayment"
                                >Record new payment</Button
                            >
                            <Button
                                v-if="billing.can.panelPropose"
                                type="button"
                                variant="outline"
                                class="h-11 w-full rounded-[14px] border-[#e5e7eb] bg-white text-[14px] font-semibold dark:border-border dark:bg-card"
                                :disabled="busy"
                                @click="openEntry('panel')"
                                >Propose Panel responsibility</Button
                            >
                        </div>
                    </section>
                    <!-- PNL-MED-3: the draft bill's medicines against the Panel's list, before Confirm bill. Warns only. -->
                    <PanelMedicineWarnings
                        :warnings="billing.panelMedicineWarnings ?? []"
                        place="summary"
                    />
                    <Button
                        v-if="billing.can.finalize"
                        class="h-12 w-full rounded-[14px] text-[15px] font-bold"
                        :disabled="busy"
                        data-testid="billing-hero-finalize"
                        @click="confirmBill"
                        >{{
                            billing.can.payNext && dueNowText !== '0.00'
                                ? `Confirm bill and take RM ${dueNowText}`
                                : 'Finalize invoice'
                        }}</Button
                    >
                    <Button
                        v-if="!manage && billing.can.complete"
                        class="h-12 w-full rounded-[14px] text-[15px] font-semibold"
                        :variant="
                            billing.invoice && billing.invoice.state.due_now > 0
                                ? 'outline'
                                : 'default'
                        "
                        :disabled="busy"
                        @click="completionOpen = true"
                        >Complete Visitation</Button
                    >
                </template>
                <template v-else>
                    <p class="text-sm sm:text-right">
                        {{
                            billing.can.build
                                ? 'Ready to bill. Build the invoice from the finished dispensing and services.'
                                : 'No invoice yet.'
                        }}
                    </p>
                    <Button
                        v-if="billing.can.build"
                        class="h-12 w-full rounded-[14px] text-[15px] font-bold"
                        :disabled="busy"
                        data-testid="billing-hero-build"
                        @click="post(`${base}/build`)"
                        >Build invoice</Button
                    >
                </template>
                <div
                    v-for="kind in ['panel', 'deferment'] as const"
                    :key="kind"
                    :class="
                        billing[kind] &&
                        (billing[kind]!.status === 'proposed'
                            ? 'space-y-1 rounded-[16px] bg-[#fff8eb] p-[14px] text-[13px] dark:bg-warning/10'
                            : 'space-y-1 rounded-[16px] bg-white p-[14px] text-[13px] shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:bg-card')
                    "
                >
                    <template v-if="billing[kind]"
                        ><div class="flex items-center justify-between gap-3">
                            <p class="font-bold">
                                {{ kind === 'panel' ? 'Panel' : 'Pay later' }}
                                {{ myr(billing[kind]!.amountSen)
                                }}<template
                                    v-if="billing[kind]!.status === 'proposed'"
                                >
                                    · waiting for approval</template
                                >
                            </p>
                            <StatusBadge
                                v-if="billing[kind]!.status !== 'proposed'"
                                :status="billing[kind]!.status"
                            />
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ billing[kind]!.reason }}
                        </p>
                        <p
                            v-if="billing[kind]!.panelName"
                            class="text-muted-foreground"
                        >
                            {{ billing[kind]!.panelName
                            }}<span v-if="billing[kind]!.memberReference">
                                · {{ billing[kind]!.memberReference }}</span
                            >
                        </p>
                        <p
                            v-if="
                                kind === 'deferment' &&
                                billing[kind]!.status === 'approved' &&
                                billing[kind]!.remainingSen === 0
                            "
                            class="flex items-center gap-1 text-xs font-medium text-success"
                            data-testid="pay-later-settled"
                        >
                            <Check class="size-3.5" aria-hidden="true" />
                            <span>Paid in full · nothing left to collect</span>
                        </p>
                        <p v-else-if="billing[kind]!.dueDate" class="text-xs">
                            <template
                                v-if="
                                    kind === 'deferment' &&
                                    billing[kind]!.status === 'approved' &&
                                    billing[kind]!.remainingSen !== null &&
                                    billing[kind]!.remainingSen! <
                                        billing[kind]!.amountSen
                                "
                                >{{ myr(billing[kind]!.remainingSen!) }}
                                still to collect ·
                            </template>
                            Due {{ formatDate(billing[kind]!.dueDate) }}
                        </p>
                        <p
                            v-if="billing[kind]!.status === 'proposed'"
                            class="text-xs text-muted-foreground"
                            data-testid="proposal-hint"
                        >
                            {{
                                (
                                    kind === 'panel'
                                        ? billing.can.panelApprove
                                        : billing.can.deferApprove
                                )
                                    ? 'Check the details, then press Approve.'
                                    : 'Waiting for approval. Someone with approval rights must press Approve before this counts.'
                            }}
                        </p>
                        <Button
                            v-if="
                                billing[kind]!.status === 'proposed' &&
                                (kind === 'panel'
                                    ? billing.can.panelApprove
                                    : billing.can.deferApprove)
                            "
                            size="sm"
                            class="mt-2 rounded-[12px]"
                            :disabled="busy"
                            @click="approve(kind, billing[kind]!)"
                            >Approve</Button
                        ></template
                    >
                </div>
            </section>
        </div>

        <div data-testid="billing-inline-forms">
            <DispensePayDialog
                v-model:open="payOpen"
                :billing="billing"
                :busy="busy"
                :error="error"
                @take="takeFromDialog"
                @pay-later="payLaterFromDialog"
            />
            <Dialog
                :open="paymentOpen"
                @update:open="updateDialog('payment', $event)"
                ><DialogContent
                    class="confirm-card form-card sm:max-w-[480px]"
                    :show-close-button="!busy"
                    @escape-key-down="busy && $event.preventDefault()"
                    @interact-outside="busy && $event.preventDefault()"
                    ><DialogTitle>Record new payment</DialogTitle>
                    <ConfirmHero
                        label="Due now"
                        :value="myr(billing.invoice?.state.due_now ?? 0)"
                        :detail="
                            [billing.invoice?.number, billing.patient.name]
                                .filter(Boolean)
                                .join(' · ')
                        "
                    />
                    <div class="form-panel">
                        <DialogDescription
                            >Patient receipts are separate from approved Panel
                            responsibility and pay later.</DialogDescription
                        >
                        <dl
                            v-if="billing.invoice"
                            class="grid grid-cols-2 gap-2 rounded-[10px] border bg-card-quiet p-3 text-xs"
                        >
                            <dt>Invoice Total</dt>
                            <dd class="text-right">
                                {{ myr(billing.invoice.state.total) }}
                            </dd>
                            <dt>Self-pay received</dt>
                            <dd class="text-right">
                                {{ myr(billing.invoice.state.self_pay) }}
                            </dd>
                            <dt>Outstanding</dt>
                            <dd class="text-right">
                                {{ myr(outstandingSen(billing.invoice.state)) }}
                            </dd>
                            <dt>Due Now</dt>
                            <dd class="text-right font-semibold">
                                {{ myr(billing.invoice.state.due_now) }}
                            </dd>
                        </dl>
                        <p v-if="error" role="alert" class="text-destructive">
                            {{ error }}
                        </p>
                        <div v-if="billing.can.pay" class="pt-2">
                            <h3 class="text-[13px] font-semibold">
                                {{
                                    isCompleted
                                        ? 'Outstanding Receivable'
                                        : 'Record Payment'
                                }}
                            </h3>
                            <p
                                v-if="isCompleted"
                                class="text-xs text-muted-foreground"
                            >
                                This governed settlement is separate from the
                                completed Visit record.
                            </p>
                        </div>
                        <template v-if="billing.can.pay"
                            ><p class="text-xs text-muted-foreground">
                                For money the patient pays now. Panel
                                responsibility is recorded separately.
                            </p>
                            <label class="block pt-2"
                                ><span>Amount received (MYR)</span
                                ><input
                                    v-model="form.amount"
                                    inputmode="decimal"
                                    class="billing-input border"
                                    autocomplete="off"
                            /></label>
                            <Button
                                v-if="
                                    dueNowText &&
                                    (!isCompleted ||
                                        (billing.invoice?.state.due_now ?? 0) >
                                            0)
                                "
                                type="button"
                                variant="outline"
                                class="mt-1 mb-2 h-auto min-h-11 w-fit text-xs text-primary"
                                @click="form.amount = dueNowText"
                            >
                                Use amount due (RM {{ dueNowText }})
                            </Button>
                            <label
                                id="payment-method-label"
                                class="block pt-2"
                                for="payment-method"
                                >Payment method</label
                            >
                            <OperationalSelect
                                id="payment-method"
                                labelledby="payment-method-label"
                                v-model="form.method"
                                :options="methodOptions"
                                label="Payment method"
                                placeholder="Select method"
                            />
                            <label class="block pt-2"
                                ><span
                                    >Transaction reference (no card
                                    details)</span
                                ><input
                                    v-model="form.reference"
                                    class="billing-input border"
                                    maxlength="100"
                                    autocomplete="off"
                            /></label>
                            <p
                                v-if="!form.method"
                                class="text-xs text-muted-foreground"
                            >
                                {{
                                    isCompleted
                                        ? 'Choose a payment method to enable Settle Outstanding Balance.'
                                        : 'Choose a payment method to enable Add Payment.'
                                }}
                            </p></template
                        >
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="busy"
                            @click="updateDialog('payment', false)"
                            >Cancel</Button
                        ><Button
                            v-if="billing.can.pay"
                            :disabled="busy || !form.method"
                            @click="payment"
                            >{{
                                isCompleted
                                    ? 'Settle Outstanding Balance'
                                    : 'Add Payment'
                            }}</Button
                        >
                    </div></DialogContent
                ></Dialog
            >
            <Dialog
                :open="responsibilityOpen"
                @update:open="updateDialog('responsibility', $event)"
                ><DialogContent
                    class="confirm-card form-card sm:max-w-[640px]"
                    :show-close-button="!busy"
                    @escape-key-down="busy && $event.preventDefault()"
                    @interact-outside="busy && $event.preventDefault()"
                    ><DialogTitle>{{
                        responsibilityKind === 'panel'
                            ? 'Panel responsibility'
                            : 'Pay later'
                    }}</DialogTitle>
                    <ConfirmHero
                        label="Bill"
                        :value="myr(billing.invoice?.state.total ?? 0)"
                        :detail="
                            [billing.invoice?.number, billing.patient.name]
                                .filter(Boolean)
                                .join(' · ')
                        "
                    />
                    <div class="form-panel">
                        <DialogDescription
                            >Pay by Panel or pay later. This request needs
                            approval and is not a cash
                            receipt.</DialogDescription
                        >
                        <p v-if="error" role="alert" class="text-destructive">
                            {{ error }}
                        </p>
                        <div class="space-y-2">
                            <details
                                v-if="
                                    responsibilityKind === 'panel' &&
                                    billing.can.panelPropose
                                "
                                class="my-2 text-xs"
                            >
                                <summary class="cursor-pointer">
                                    Panel approval steps
                                </summary>
                                <ol
                                    v-if="
                                        responsibilityKind === 'panel' &&
                                        billing.can.panelPropose
                                    "
                                    class="my-2 list-decimal space-y-1 pl-5 text-xs text-muted-foreground"
                                    data-testid="panel-steps"
                                >
                                    <li>
                                        Enter the amount the Panel will cover.
                                    </li>
                                    <li>
                                        Add the reason or the Panel confirmation
                                        reference.
                                    </li>
                                    <li>
                                        Choose the verified Panel and add the
                                        member reference if the Panel needs one.
                                    </li>
                                    <li>Press Propose Panel responsibility.</li>
                                    <li>
                                        Someone with Panel approval rights
                                        presses Approve. Due Now then drops by
                                        the Panel amount.
                                    </li>
                                    <li>
                                        Collect any remaining balance under
                                        Record Payment, then Complete
                                        Visitation.
                                    </li>
                                </ol>
                            </details>
                            <label class="block"
                                ><span
                                    >Amount the Panel or pay later will cover
                                    (MYR)</span
                                ><input
                                    v-model="form.responsibility_amount"
                                    inputmode="decimal"
                                    class="billing-input border"
                                    autocomplete="off"
                            /></label>
                            <Button
                                v-if="dueNowText && !isCompleted"
                                type="button"
                                variant="outline"
                                class="mt-1 mb-2 h-auto min-h-11 w-fit text-xs text-primary"
                                @click="form.responsibility_amount = dueNowText"
                            >
                                Use amount due (RM {{ dueNowText }})
                            </Button>
                            <label class="block"
                                ><span>Reason / verification evidence</span
                                ><textarea
                                    v-model="form.reason"
                                    maxlength="500"
                                    class="billing-input border"
                                /></label
                            ><template
                                v-if="
                                    responsibilityKind === 'panel' &&
                                    billing.can.panelPropose
                                "
                                ><label
                                    id="verified-panel-label"
                                    class="block"
                                    for="verified-panel"
                                    >Verified Panel</label
                                >
                                <OperationalSelect
                                    id="verified-panel"
                                    labelledby="verified-panel-label"
                                    v-model="form.panel_id"
                                    :options="panelOptions"
                                    label="Verified Panel"
                                    placeholder="Select Panel"
                                />
                                <label class="block"
                                    ><span>Member reference (if required)</span
                                    ><input
                                        v-model="form.member_reference"
                                        class="billing-input border"
                                        maxlength="100"
                                /></label>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    This only sends the request for approval.
                                    The Panel amount counts after it is
                                    approved.
                                </p></template
                            ><template
                                v-if="
                                    responsibilityKind === 'deferment' &&
                                    billing.can.deferPropose
                                "
                                ><p class="mt-3 text-xs text-muted-foreground">
                                    Pay later: the patient pays on the due date.
                                    It needs approval and is not a cash receipt.
                                </p>
                                <label class="mt-2 block"
                                    ><span>Pay later due date</span
                                    ><DateField
                                        v-model="form.due_date" /></label
                            ></template>
                        </div>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="busy"
                            @click="updateDialog('responsibility', false)"
                            >Cancel</Button
                        ><Button
                            v-if="
                                responsibilityKind === 'panel' &&
                                billing.can.panelPropose
                            "
                            :disabled="busy"
                            @click="propose('panel')"
                            >Propose Panel responsibility</Button
                        ><Button
                            v-else-if="
                                responsibilityKind === 'deferment' &&
                                billing.can.deferPropose
                            "
                            :disabled="busy"
                            @click="propose('deferment')"
                            >Request pay later</Button
                        >
                    </div></DialogContent
                ></Dialog
            >
            <OperationalConfirmDialog
                :open="reversalOpen"
                title="Reverse recording error?"
                description="Recording errors only. No refunds or post-completion accounting correction."
                :hero="{
                    label: 'Receipt amount',
                    value: myr(reversalReceipt?.amountSen ?? 0),
                    detail: `Receipt ${reversalReceipt?.number ?? ''}`,
                }"
                confirm-label="Reverse recording error"
                processing-label="Reversing…"
                destructive
                :confirm-disabled="
                    !form.reason ||
                    !form.recording_error_only ||
                    !reversalReceipt
                "
                :processing="busy"
                :error="error"
                @update:open="updateDialog('reversal', $event)"
                @confirm="reversalReceipt && reverse(reversalReceipt)"
            >
                <label
                    ><span>Reason</span
                    ><textarea
                        v-model="form.reason"
                        maxlength="500"
                        class="billing-input border"
                    /></label
                ><label class="flex gap-2 text-sm"
                    ><input
                        v-model="form.recording_error_only"
                        type="checkbox"
                    />No real refund: recording error only</label
                >
            </OperationalConfirmDialog>
        </div>
    </main>
</template>

<style scoped>
.billing-summary-row {
    display: flex;
    height: 44px;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    border-bottom: 1px solid var(--border);
    padding-inline: 0.75rem;
    line-height: 1.25rem;
}
.billing-entry :deep(button:not(.pay-tile)),
.billing-workspace :deep(button:not(.pay-tile)),
.billing-workspace :deep(a[data-slot='button']) {
    min-height: 36px;
    height: 36px;
    padding-inline: 14px;
    font-size: 13px;
}
/* Phone touch targets (GUIDE: 44 px): buttons marked data-touch-target escape the compact height above. */
@media (max-width: 639.98px) {
    .billing-entry :deep([data-touch-target]),
    .billing-workspace :deep([data-touch-target]) {
        height: auto;
        min-height: 44px;
    }
}
/* DD-29 (owner's design clean-up): below 1024 px every Billing button reaches 44 px, as on the Dispensary pages
   (DD-24). Wide screens use 36 px (Clean Look spec, owner-approved 27 Nov). */
@media (max-width: 1023.98px) {
    .billing-entry :deep(button),
    .billing-workspace :deep(button),
    .billing-workspace :deep(a[data-slot='button']) {
        height: auto;
        min-height: 44px;
    }
}
.billing-entry :deep(input),
.billing-entry :deep(textarea),
.billing-workspace :deep(input),
.billing-workspace :deep(textarea) {
    font-size: 12px;
}
.billing-input {
    display: block;
    width: 100%;
    margin-block: 0.25rem 0.5rem;
    padding: 0.4rem 0.5rem;
    min-height: 30px;
    border: 1px solid var(--input);
    /* Owner, 29 Dec 2026: every field has 10 px corners (app.css), no more pills. */
    border-radius: 10px;
    background: var(--card);
    font: inherit;
}
.billing-input:hover:not(:disabled) {
    border-color: color-mix(in oklab, var(--foreground) 30%, var(--input));
}
.billing-input:disabled,
.billing-input[readonly] {
    cursor: not-allowed;
    background: var(--muted);
    color: var(--muted-foreground);
}
.billing-input:is(textarea) {
    min-height: 5rem;
}
.billing-input:focus-visible {
    border-color: var(--brand);
    outline: 2px solid var(--ring);
    outline-offset: 2px;
}
</style>
