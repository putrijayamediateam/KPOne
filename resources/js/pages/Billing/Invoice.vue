<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { FileText } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import ForeignPatientNote from '@/components/billing/ForeignPatientNote.vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
import InvoiceActivityDrawer from '@/components/billing/InvoiceActivityDrawer.vue';
import InvoiceBillTo from '@/components/billing/InvoiceBillTo.vue';
import InvoiceNotes from '@/components/billing/InvoiceNotes.vue';
import IssuePrintButton from '@/components/billing/IssuePrintButton.vue';
import OutstandingBills from '@/components/billing/OutstandingBills.vue';
import { ActionLink } from '@/components/ui/action-link';
import { OperationalTabs } from '@/components/ui/tabs';
import { myr } from '@/types/billing';
import type { CompletedInvoicePage } from '@/types/completedInvoice';

const props = defineProps<{ invoice: CompletedInvoicePage }>();
// Dialog behaviour: Escape closes back to where the invoice was opened from.
const closeOnEscape = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && !event.defaultPrevented) {
        router.visit(props.invoice.links.back);
    }
};
onMounted(() => window.addEventListener('keydown', closeOnEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', closeOnEscape));
const tab = ref('all');
// BIL-5: billing prints are recorded; the old print address only redirects to Issued copies (BIL-14).
const billingPrint = /\/billing\/[^/]+\/(?:receipts\/[^/]+\/)?print$/;
const isBillingPrint = (url: string) => billingPrint.test(url);
const issueUrl = (url: string) => url.replace(/\/print$/, '/issue');
const lines = computed(() => props.invoice.financial?.lines ?? []);
const documents = computed(() => {
    const financial = props.invoice.financial;

    if (!financial) {
        return [];
    }

    return [
        ...(financial.printUrl
            ? [
                  {
                      name: `Invoice ${financial.invoiceNumber}`,
                      url: financial.printUrl,
                  },
              ]
            : []),
        ...financial.payments.flatMap((payment) =>
            payment.printUrl
                ? [
                      {
                          name: `Receipt ${payment.receiptNumber}`,
                          url: payment.printUrl,
                      },
                  ]
                : [],
        ),
    ];
});
const tabs = computed(() => [
    {
        value: 'all',
        label: 'All',
        count: lines.value.length + documents.value.length,
    },
    {
        value: 'items',
        label: 'Items',
        count: lines.value.filter((line) => line.type === 'medicine').length,
    },
    {
        value: 'services',
        label: 'Services',
        count: lines.value.filter((line) => line.type !== 'medicine').length,
    },
    { value: 'documents', label: 'Documents', count: documents.value.length },
]);
const visibleLines = computed(() =>
    lines.value.filter(
        (line) =>
            tab.value === 'all' ||
            (tab.value === 'items' && line.type === 'medicine') ||
            (tab.value === 'services' && line.type !== 'medicine'),
    ),
);
// CL3: a short name, so the deeper layout keeps each figure on one line.
const adjustment = computed(
    () =>
        props.invoice.financial?.adjustment ?? {
            subtotalSen: 0,
            adjustmentSen: 0,
        },
);
// Page 37 (layout C): one line under the patient's name in the blue card.
const heroLine = computed(() =>
    [
        props.invoice.patient.patientNumber,
        props.invoice.visit.visitNumber,
        props.invoice.visit.coverage,
        props.invoice.visit.branch,
        props.invoice.patient.age,
        props.invoice.patient.sex,
    ]
        .filter(Boolean)
        .join(' · '),
);
const showLines = computed(
    () =>
        props.invoice.canSeeFinancial ||
        props.invoice.canSeeLines ||
        !props.invoice.links.billView,
);
const totals = computed(() => {
    const state = props.invoice.financial?.state;

    return state
        ? ([
              ['Self-pay received', state.self_pay],
              ['Panel responsibility', state.panel],
              ['Pay later still owed', state.deferred],
          ] as Array<[string, number]>)
        : [];
});
// Page 37 (layout C): a reversed receipt's amount is struck through.
const isReversed = (payment: { status: string }) =>
    payment.status === 'reversed';
// Page 37 (layout C): the blue card's four tiles.
const tiles = computed(() =>
    props.invoice.financial
        ? ([
              ['Total', props.invoice.financial.state.total],
              ...totals.value,
          ] as Array<[string, number]>)
        : [],
);
</script>

<template>
    <Head
        :title="`Invoice ${invoice.financial?.invoiceNumber ?? invoice.visit.visitNumber}`"
    />
    <!-- Clean Look port (demo InvoiceView): a dialog-style card over a dimmed page; Escape and the back link go back. -->
    <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
    <main
        role="dialog"
        aria-modal="true"
        class="invoice-workspace relative z-30 mx-auto my-10 flex max-h-[calc(100vh-80px)] w-[min(1180px,calc(100%-32px))] flex-col overflow-y-auto rounded-[20px] border border-white/65 bg-card/95 text-sm shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:rounded-b-none"
        data-testid="completed-invoice"
    >
        <!-- Page 37 (layout C): one way back, the title, a Completed chip and the page's actions on the right. -->
        <header
            class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 pt-5 pb-3 sm:px-6 lg:px-8"
        >
            <BackLink :href="invoice.links.back" label="Registration" />
            <h1
                class="text-[26px] leading-tight font-semibold tracking-[-0.02em]"
            >
                Invoice
                {{
                    invoice.financial?.invoiceNumber ??
                    '· ' + invoice.visit.visitNumber
                }}
            </h1>
            <span
                class="rounded-full bg-success-wash px-2.5 py-0.5 text-xs font-medium text-success"
                data-testid="invoice-completed"
                >Visitation completed</span
            >
            <div
                class="flex w-full flex-wrap items-center gap-2 lg:ml-auto lg:w-auto lg:justify-end"
                data-testid="invoice-header-actions"
            >
                <ActionLink :href="invoice.links.consultation" variant="outline"
                    >View consultation</ActionLink
                >
                <InvoiceActivityDrawer
                    :context="invoice.links.activity"
                    :notes-context="invoice.notes"
                />
                <ActionLink
                    v-if="invoice.links.billView"
                    :href="invoice.links.billView"
                    variant="outline"
                    data-testid="invoice-view-bill"
                    >View bill</ActionLink
                >
                <ActionLink
                    v-if="invoice.links.panelClaim"
                    :href="invoice.links.panelClaim.href"
                    variant="outline"
                    data-testid="panel-claim-link"
                    >{{ invoice.links.panelClaim.label }}</ActionLink
                >
            </div>
        </header>

        <!-- Page 37 (layout C): the same blue card as Manage payments; the money is shown here once. -->
        <section
            class="mx-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:mx-6 sm:p-5 lg:mx-8 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
            data-testid="invoice-hero"
        >
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h2 class="text-lg font-semibold break-words">
                            {{ invoice.patient.name }}
                        </h2>
                        <ActionLink
                            v-if="invoice.patient.profileUrl"
                            :href="invoice.patient.profileUrl"
                            variant="outline"
                            >View profile</ActionLink
                        >
                    </div>
                    <p class="mt-1 text-sm break-words text-muted-foreground">
                        {{ heroLine }}
                    </p>
                    <ForeignPatientNote :foreign="invoice.patient.foreign" />
                </div>
                <dl v-if="invoice.financial" class="sm:text-right">
                    <dt class="text-xs font-medium text-muted-foreground">
                        Amount due now
                    </dt>
                    <dd
                        class="mt-1 text-3xl font-semibold tracking-tight whitespace-nowrap tabular-nums"
                    >
                        {{ myr(invoice.financial.state.due_now) }}
                    </dd>
                </dl>
            </div>
            <dl
                v-if="invoice.financial"
                class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4"
                data-testid="invoice-strip"
            >
                <div
                    v-for="[label, amount] in tiles"
                    :key="label"
                    class="flex flex-col-reverse rounded-xl bg-card/70 p-3 dark:bg-white/5"
                >
                    <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                    <dd
                        class="text-base font-semibold whitespace-nowrap tabular-nums"
                    >
                        {{ myr(amount) }}
                    </dd>
                </div>
            </dl>
        </section>

        <div
            class="grid items-start gap-4 px-4 py-4 sm:px-6 lg:px-8"
            :class="
                showLines
                    ? 'lg:grid-cols-[minmax(0,1fr)_minmax(0,340px)] xl:grid-cols-[minmax(0,1fr)_minmax(0,370px)]'
                    : 'lg:grid-cols-2'
            "
            data-testid="invoice-columns"
        >
            <!-- BIL-37 (Daniel): for the doctor the items card would only repeat the Bill page line. -->
            <section
                v-if="showLines"
                class="min-w-0 rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
                data-testid="invoice-lines"
            >
                <!-- BIL-37 (Daniel): without billing access the tabs only ever counted 0, so they are hidden. -->
                <OperationalTabs
                    v-if="invoice.canSeeFinancial || invoice.canSeeLines"
                    v-model="tab"
                    :tabs="tabs"
                    label="Invoice items"
                    class="px-4 pt-4 pb-2"
                />
                <div aria-live="polite">
                    <div
                        v-if="!invoice.canSeeLines && tab !== 'documents'"
                        class="px-4 py-3 text-xs text-muted-foreground"
                    >
                        {{
                            invoice.canSeeFinancial
                                ? 'Totals only for your access.'
                                : 'Billing details are not shown for your role.'
                        }}
                    </div>
                    <ul v-else class="divide-y divide-border/60 px-4">
                        <li
                            v-for="(line, index) in visibleLines"
                            :key="index"
                            class="flex items-start justify-between gap-4 py-3"
                            data-testid="invoice-line"
                        >
                            <div class="min-w-0">
                                <div
                                    class="break-words"
                                    :class="
                                        line.inPackage
                                            ? 'pl-6 font-normal'
                                            : 'font-medium'
                                    "
                                >
                                    {{ line.name }}
                                </div>
                                <div class="mt-1 text-xs text-muted-foreground">
                                    {{ myr(line.unitPriceSen) }} ×
                                    {{ line.quantity }} {{ line.unit }}
                                </div>
                            </div>
                            <span class="shrink-0 tabular-nums">{{
                                myr(line.totalSen)
                            }}</span>
                        </li>
                        <template v-if="tab === 'all' || tab === 'documents'">
                            <li
                                v-for="document in documents"
                                :key="document.url"
                                class="flex flex-wrap items-center justify-between gap-3 py-3"
                            >
                                <span class="font-medium">{{
                                    document.name
                                }}</span>
                                <IssuePrintButton
                                    v-if="isBillingPrint(document.url)"
                                    :url="issueUrl(document.url)"
                                    :label="
                                        /\/receipts\//.test(document.url)
                                            ? 'Print receipt'
                                            : 'Print invoice'
                                    "
                                    variant="outline"
                                    return-to="invoice"
                                />
                                <ActionLink
                                    v-else
                                    :href="document.url"
                                    variant="outline"
                                    ><FileText class="size-3" />Print
                                    document</ActionLink
                                >
                            </li>
                        </template>
                    </ul>
                    <p
                        v-if="
                            invoice.canSeeLines &&
                            !visibleLines.length &&
                            tab !== 'documents'
                        "
                        class="px-4 py-3 text-xs text-muted-foreground"
                    >
                        No billed items in this category.
                    </p>
                    <p
                        v-if="
                            invoice.financial?.panelNoInvoicePrint &&
                            (tab === 'all' || tab === 'documents')
                        "
                        class="px-4 py-3 text-xs text-muted-foreground"
                        data-testid="panel-no-invoice-print"
                    >
                        Panel patient: no invoice is printed. A receipt prints
                        only for cash the patient paid.
                    </p>
                    <p
                        v-else-if="tab === 'documents' && !documents.length"
                        class="px-4 py-3 text-xs text-muted-foreground"
                    >
                        No printable documents for your access.
                    </p>
                </div>
                <!-- Page 37 (layout C): the invoice sum sits under its lines, like the paper invoice. -->
                <dl
                    v-if="invoice.financial && tab !== 'documents'"
                    class="m-4 mt-2 grid grid-cols-[1fr_auto] gap-x-3 gap-y-2 rounded-xl bg-muted/50 p-3 dark:bg-white/5"
                    data-testid="invoice-financial"
                >
                    <dt class="text-muted-foreground">Subtotal</dt>
                    <dd class="text-right tabular-nums">
                        {{ myr(adjustment.subtotalSen) }}
                    </dd>
                    <template v-if="adjustment.adjustmentSen !== 0"
                        ><dt class="text-muted-foreground">
                            {{
                                adjustment.adjustmentSen < 0
                                    ? 'Discount'
                                    : 'Surcharge'
                            }}
                        </dt>
                        <dd class="text-right tabular-nums">
                            {{ adjustment.adjustmentSen < 0 ? '−' : '+'
                            }}{{ myr(Math.abs(adjustment.adjustmentSen)) }}
                        </dd></template
                    >
                    <template v-if="invoice.financial.refundCreditSen"
                        ><dt
                            class="text-muted-foreground"
                            data-testid="invoice-refund-credit"
                        >
                            Refund credit
                        </dt>
                        <dd class="text-right tabular-nums">
                            −{{ myr(invoice.financial.refundCreditSen) }}
                        </dd></template
                    >
                    <dt class="font-semibold">Total</dt>
                    <dd class="text-right font-semibold tabular-nums">
                        {{ myr(invoice.financial.state.total) }}
                    </dd>
                </dl>
            </section>

            <aside class="grid min-w-0 gap-4" data-testid="invoice-right">
                <section
                    v-if="invoice.financial"
                    class="min-w-0 rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="invoice-payments"
                >
                    <header
                        class="flex items-center justify-between gap-2 px-4 pt-4 pb-3"
                    >
                        <h2 class="text-[15px] font-semibold">Payments</h2>
                        <ActionLink
                            v-if="invoice.links.payments"
                            :href="invoice.links.payments"
                            variant="outline"
                            >Manage</ActionLink
                        >
                    </header>
                    <p
                        v-if="!invoice.financial.payments.length"
                        class="px-4 pb-4 text-xs text-muted-foreground"
                    >
                        No payments recorded.
                    </p>
                    <ul v-else class="space-y-2 px-4 pb-4">
                        <li
                            v-for="payment in invoice.financial.payments"
                            :key="payment.receiptNumber"
                            class="rounded-xl bg-muted/50 p-3 dark:bg-white/5"
                        >
                            <div class="flex justify-between gap-2">
                                <span class="font-medium">{{
                                    payment.method
                                }}</span
                                ><span
                                    class="tabular-nums"
                                    :class="
                                        isReversed(payment) &&
                                        'text-muted-foreground line-through'
                                    "
                                    >{{ myr(payment.amountSen) }}</span
                                >
                            </div>
                            <div
                                class="mt-1 text-xs break-words text-muted-foreground"
                            >
                                {{ payment.receiptNumber }} ·
                                {{ payment.receivedAt }}
                                <span
                                    >·
                                    <span class="capitalize">{{
                                        payment.status
                                    }}</span></span
                                >
                            </div>
                            <p
                                v-if="payment.refundedSen"
                                class="mt-1 text-xs text-muted-foreground tabular-nums"
                                data-testid="payment-refunded"
                            >
                                Refunded
                                {{ myr(payment.refundedSen) }} ·
                                {{
                                    myr(payment.amountSen - payment.refundedSen)
                                }}
                                kept
                            </p>
                            <p
                                class="mt-1 text-xs break-words text-muted-foreground"
                                data-testid="payment-recorded-by"
                            >
                                Recorded by {{ payment.recordedBy }}
                            </p>
                        </li>
                    </ul>
                </section>
                <p
                    v-else
                    class="rounded-2xl bg-card p-4 text-xs text-muted-foreground shadow-card dark:ring-1 dark:ring-white/5"
                >
                    {{
                        invoice.canSeeFinancial
                            ? 'No invoice was issued for this visit.'
                            : invoice.links.billView
                              ? 'The bill is on the read-only Bill page.'
                              : 'Billing details are not shown for your role.'
                    }}
                </p>
                <section
                    class="min-w-0 space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="invoice-details"
                >
                    <InvoiceBillTo :context="invoice.billTo" />
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-2 text-xs"
                    >
                        <dt class="text-muted-foreground">Registered</dt>
                        <dd class="text-right">
                            {{ invoice.visit.registeredAt }}
                        </dd>
                        <dt class="text-muted-foreground">Completed</dt>
                        <dd class="text-right">
                            {{ invoice.visit.completedAt }}
                        </dd>
                    </dl>
                    <InvoiceNotes :context="invoice.notes" />
                </section>
                <OutstandingBills :groups="invoice.outstanding" />
                <HelpfulInfo
                    about="A completed visit's invoice and receipt, with Bill to and every recorded print."
                    :tips="[
                        'First print of a version is ORIGINAL. A reprint of the same content is COPY. If the invoice changes, it prints as REVISED with a new version.',
                        'Bill to prints on the invoice only. It does not change the Panel, the claim or who pays.',
                    ]"
                />
            </aside>
        </div>
    </main>
</template>

<style scoped>
.invoice-workspace :deep(button),
.invoice-workspace :deep(a[data-slot='button']) {
    min-height: 28px;
    height: 30px;
    padding-inline: 10px;
    font-size: 12px;
}
</style>
