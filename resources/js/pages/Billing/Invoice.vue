<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { FileText, UserRound, X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import ForeignPatientNote from '@/components/billing/ForeignPatientNote.vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
import InvoiceActivityDrawer from '@/components/billing/InvoiceActivityDrawer.vue';
import InvoiceActivityList from '@/components/billing/InvoiceActivityList.vue';
import InvoiceBillTo from '@/components/billing/InvoiceBillTo.vue';
import InvoiceNotes from '@/components/billing/InvoiceNotes.vue';
import IssuePrintButton from '@/components/billing/IssuePrintButton.vue';
import OutstandingBills from '@/components/billing/OutstandingBills.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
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
</script>

<template>
    <Head
        :title="`Invoice ${invoice.financial?.invoiceNumber ?? invoice.visit.visitNumber}`"
    />
    <!-- Clean Look port (demo InvoiceView): a dialog-style card over a dimmed page; Escape and the X go back. -->
    <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
    <main
        role="dialog"
        aria-modal="true"
        class="invoice-workspace relative z-30 mx-auto my-10 flex max-h-[calc(100vh-72px)] w-[min(1180px,calc(100%-32px))] flex-col overflow-y-auto rounded-[20px] border border-white/65 bg-card/95 text-sm shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] backdrop-blur-xl max-sm:rounded-b-none"
        data-testid="completed-invoice"
    >
        <!-- CL3 (demo InvoiceView): back link above; title and subline; the page's actions on the right. -->
        <header class="flex flex-col gap-2 px-4 pt-4 pb-2 sm:px-6 lg:px-8">
            <div class="flex items-center gap-2">
                <BackLink :href="invoice.links.back" label="Registration" />
                <Link
                    :href="invoice.links.back"
                    aria-label="Close"
                    class="ml-auto flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-foreground hover:bg-muted/70 max-lg:size-11"
                    ><X class="size-4"
                /></Link>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h1
                    class="mr-1 text-[26px] leading-tight font-semibold tracking-[-0.02em]"
                >
                    Invoice
                    {{
                        invoice.financial?.invoiceNumber ??
                        '· ' + invoice.visit.visitNumber
                    }}
                </h1>
                <span
                    class="min-w-0 text-[13px] break-words text-muted-foreground"
                    data-testid="invoice-subline"
                    >{{ invoice.visit.branch }} · {{ invoice.patient.name }} ·
                    {{ invoice.visit.visitNumber }}</span
                >
                <div
                    class="flex w-full flex-wrap items-center gap-2 lg:ml-auto lg:w-auto lg:justify-end"
                    data-testid="invoice-header-actions"
                >
                    <ActionLink
                        :href="invoice.links.consultation"
                        variant="outline"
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
            </div>
        </header>

        <div
            class="grid items-start gap-4 px-4 py-4 sm:px-6 lg:grid-cols-[minmax(0,250px)_minmax(0,1fr)_minmax(0,320px)] lg:px-8 xl:grid-cols-[minmax(0,270px)_minmax(0,1fr)_minmax(0,360px)]"
            data-testid="invoice-columns"
        >
            <aside class="grid min-w-0 gap-3" data-testid="invoice-patient">
                <section class="overflow-hidden rounded-xl border bg-card">
                    <div class="flex items-start gap-3 p-4">
                        <div
                            class="flex h-14 w-12 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground"
                        >
                            <UserRound class="size-6" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-semibold break-words">
                                {{ invoice.patient.name }}
                            </div>
                            <div class="mt-1 text-xs text-muted-foreground">
                                {{
                                    [invoice.patient.age, invoice.patient.sex]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}
                            </div>
                            <div class="mt-1 text-xs text-muted-foreground">
                                {{ invoice.patient.patientNumber }}
                            </div>
                            <ForeignPatientNote
                                :foreign="invoice.patient.foreign"
                            />
                        </div>
                        <ActionLink
                            v-if="invoice.patient.profileUrl"
                            :href="invoice.patient.profileUrl"
                            variant="outline"
                            >View profile</ActionLink
                        >
                    </div>
                    <div class="border-t p-4">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <h2 class="font-medium text-muted-foreground">
                                Invoice
                            </h2>
                            <InvoiceNotes :context="invoice.notes" />
                        </div>
                        <InvoiceBillTo :context="invoice.billTo" class="mt-3" />
                        <dl
                            class="mt-3 grid grid-cols-[auto_1fr] gap-x-3 gap-y-2 text-xs"
                        >
                            <dt class="text-muted-foreground">
                                Payment method
                            </dt>
                            <dd class="text-right break-words">
                                {{ invoice.visit.coverage }}
                            </dd>
                            <dt class="text-muted-foreground">Registered</dt>
                            <dd class="text-right">
                                {{ invoice.visit.registeredAt }}
                            </dd>
                            <dt class="text-muted-foreground">Completed</dt>
                            <dd class="text-right">
                                {{ invoice.visit.completedAt }}
                            </dd>
                        </dl>
                    </div>
                </section>
                <OutstandingBills :groups="invoice.outstanding" />
                <!-- CL3 (demo InvoiceView): the visit's timeline and the page's helpful info. -->
                <div
                    v-if="invoice.links.activity"
                    class="rounded-xl border bg-card p-4"
                    data-testid="invoice-timeline"
                >
                    <InvoiceActivityList :context="invoice.links.activity" />
                </div>
                <HelpfulInfo
                    about="A completed visit's invoice and receipt, with Bill to and every recorded print."
                    :tips="[
                        'First print of a version is ORIGINAL. A reprint of the same content is COPY. If the invoice changes, it prints as REVISED with a new version.',
                        'Bill to prints on the invoice only. It does not change the Panel, the claim or who pays.',
                    ]"
                />
            </aside>

            <!-- BIL-37 (Daniel): for the doctor the items card would only repeat the Bill page line; the card next to
                 the actions carries it once. -->
            <div class="grid min-w-0 gap-4" data-testid="invoice-middle">
                <!-- CL3 (demo InvoiceView summary strip): figures the page already has. -->
                <div
                    v-if="invoice.financial"
                    class="grid grid-cols-2 gap-3 sm:grid-cols-4"
                    data-testid="invoice-strip"
                >
                    <div class="rounded-xl border bg-card p-3">
                        <p
                            class="text-lg font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ myr(invoice.financial.state.total) }}
                        </p>
                        <p class="text-xs text-muted-foreground">Total</p>
                    </div>
                    <div
                        v-for="[label, amount] in totals"
                        :key="label"
                        class="rounded-xl border bg-card p-3"
                    >
                        <p
                            class="text-lg font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ myr(amount) }}
                        </p>
                        <p class="text-xs text-muted-foreground">{{ label }}</p>
                    </div>
                </div>
                <section
                    v-if="
                        invoice.canSeeFinancial ||
                        invoice.canSeeLines ||
                        !invoice.links.billView
                    "
                    class="min-w-0 overflow-hidden rounded-xl border bg-card"
                    data-testid="invoice-lines"
                >
                    <!-- BIL-37 (Daniel): without billing access the tabs only ever counted 0, so they are hidden. -->
                    <OperationalTabs
                        v-if="invoice.canSeeFinancial || invoice.canSeeLines"
                        v-model="tab"
                        :tabs="tabs"
                        label="Invoice items"
                        class="p-3"
                    />
                    <div aria-live="polite">
                        <div
                            v-if="!invoice.canSeeLines && tab !== 'documents'"
                            class="p-4 text-xs text-muted-foreground"
                        >
                            {{
                                invoice.canSeeFinancial
                                    ? 'Totals only for your access.'
                                    : 'Billing details are not shown for your role.'
                            }}
                        </div>
                        <ul v-else class="divide-y">
                            <li
                                v-for="(line, index) in visibleLines"
                                :key="index"
                                class="flex items-start justify-between gap-4 px-4 py-4"
                                data-testid="invoice-line"
                            >
                                <div class="min-w-0">
                                    <div class="font-semibold break-words">
                                        {{ line.name }}
                                    </div>
                                    <div
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        {{ myr(line.unitPriceSen) }} ×
                                        {{ line.quantity }} {{ line.unit }}
                                    </div>
                                </div>
                                <span class="shrink-0 tabular-nums">{{
                                    myr(line.totalSen)
                                }}</span>
                            </li>
                            <template
                                v-if="tab === 'all' || tab === 'documents'"
                            >
                                <li
                                    v-for="document in documents"
                                    :key="document.url"
                                    class="flex flex-wrap items-center justify-between gap-3 px-4 py-4"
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
                            class="p-4 text-xs text-muted-foreground"
                        >
                            No billed items in this category.
                        </p>
                        <p
                            v-if="tab === 'documents' && !documents.length"
                            class="p-4 text-xs text-muted-foreground"
                        >
                            {{
                                invoice.financial?.panelNoInvoicePrint
                                    ? 'Panel patient: no invoice is printed. A receipt prints only for cash the patient paid.'
                                    : 'No printable documents for your access.'
                            }}
                        </p>
                    </div>
                </section>
            </div>

            <aside
                class="grid min-w-0 gap-4 max-lg:-order-1"
                data-testid="invoice-right"
            >
                <!-- CL3 (demo InvoiceView "Print invoice" card): moved from the patient card; same button and route. -->
                <section
                    v-if="
                        invoice.financial?.printUrl ||
                        invoice.financial?.panelNoInvoicePrint
                    "
                    class="space-y-2 rounded-xl border bg-card p-4"
                    :class="
                        documents.length && invoice.financial?.printUrl
                            ? 'max-lg:hidden'
                            : ''
                    "
                    aria-labelledby="invoice-print-heading"
                    data-testid="invoice-print"
                >
                    <h2
                        id="invoice-print-heading"
                        class="text-[15px] font-semibold"
                    >
                        Print invoice
                    </h2>
                    <IssuePrintButton
                        v-if="invoice.financial?.printUrl"
                        :url="issueUrl(invoice.financial.printUrl)"
                        label="Print invoice"
                        variant="outline"
                        return-to="invoice"
                    />
                    <p
                        v-if="invoice.financial?.panelNoInvoicePrint"
                        class="text-xs text-muted-foreground"
                        data-testid="panel-no-invoice-print"
                    >
                        Panel patient: no invoice is printed. A receipt prints
                        only for cash the patient paid.
                    </p>
                </section>
                <section
                    class="min-w-0 rounded-xl border bg-card p-4"
                    data-testid="invoice-financial"
                >
                    <template v-if="invoice.financial">
                        <dl class="grid grid-cols-[1fr_auto] gap-x-3 gap-y-3">
                            <dt class="font-semibold">Subtotal</dt>
                            <dd class="text-right font-semibold tabular-nums">
                                {{ myr(adjustment.subtotalSen) }}
                            </dd>
                            <template v-if="adjustment.adjustmentSen !== 0"
                                ><dt>
                                    {{
                                        adjustment.adjustmentSen < 0
                                            ? 'Discount'
                                            : 'Surcharge'
                                    }}
                                </dt>
                                <dd class="text-right tabular-nums">
                                    {{ adjustment.adjustmentSen < 0 ? '−' : '+'
                                    }}{{
                                        myr(Math.abs(adjustment.adjustmentSen))
                                    }}
                                </dd></template
                            >
                            <template v-if="invoice.financial.refundCreditSen"
                                ><dt data-testid="invoice-refund-credit">
                                    Refund credit
                                </dt>
                                <dd class="text-right tabular-nums">
                                    −{{
                                        myr(invoice.financial.refundCreditSen)
                                    }}
                                </dd></template
                            >
                            <dt class="font-semibold">Total</dt>
                            <dd class="text-right font-semibold tabular-nums">
                                {{ myr(invoice.financial.state.total) }}
                            </dd>
                        </dl>
                        <dl
                            class="mt-4 grid grid-cols-[1fr_auto] gap-x-3 gap-y-2 border-t pt-4"
                        >
                            <template
                                v-for="[label, amount] in totals"
                                :key="label"
                                ><dt class="text-xs text-muted-foreground">
                                    {{ label }}
                                </dt>
                                <dd class="text-right text-xs tabular-nums">
                                    {{ myr(amount) }}
                                </dd></template
                            >
                            <dt class="pt-1 font-semibold">Amount due now</dt>
                            <dd
                                class="pt-1 text-right font-semibold tabular-nums"
                            >
                                {{ myr(invoice.financial.state.due_now) }}
                            </dd>
                        </dl>
                        <section
                            class="mt-4 overflow-hidden rounded-lg border"
                            data-testid="invoice-payments"
                        >
                            <header
                                class="flex items-center justify-between gap-2 border-b bg-card-quiet px-3 py-2"
                            >
                                <h2 class="font-medium">Payments</h2>
                                <ActionLink
                                    v-if="invoice.links.payments"
                                    :href="invoice.links.payments"
                                    variant="outline"
                                    >Manage</ActionLink
                                >
                            </header>
                            <p
                                v-if="!invoice.financial.payments.length"
                                class="p-3 text-xs text-muted-foreground"
                            >
                                No payments recorded.
                            </p>
                            <ul v-else class="divide-y">
                                <li
                                    v-for="payment in invoice.financial
                                        .payments"
                                    :key="payment.receiptNumber"
                                    class="p-3"
                                >
                                    <div class="flex justify-between gap-2">
                                        <span class="font-medium">{{
                                            payment.method
                                        }}</span
                                        ><span class="tabular-nums">{{
                                            myr(payment.amountSen)
                                        }}</span>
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
                                            myr(
                                                payment.amountSen -
                                                    payment.refundedSen,
                                            )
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
                    </template>
                    <p v-else class="text-xs text-muted-foreground">
                        {{
                            invoice.canSeeFinancial
                                ? 'No invoice was issued for this visit.'
                                : invoice.links.billView
                                  ? 'The bill is on the read-only Bill page.'
                                  : 'Billing details are not shown for your role.'
                        }}
                    </p>
                    <Button
                        disabled
                        variant="secondary"
                        class="mt-4 w-full bg-muted text-muted-foreground opacity-100 shadow-none"
                        data-testid="invoice-completed"
                        >Visitation completed</Button
                    >
                </section>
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
