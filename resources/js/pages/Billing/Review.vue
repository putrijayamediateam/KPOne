<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import BackLink from '@/components/BackLink.vue';
/**
 * BIL-37: the Resident Doctor's read-only bill of their own patient's visit. View only: no money action, no print.
 * The server records every open before it builds this page.
 */
import ReadOnlyBanner from '@/components/ReadOnlyBanner.vue';
import { PageHeader } from '@/components/ui/page-header';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { myr } from '@/types/billing';

type Line = {
    name: string;
    quantity: string | number;
    unitPriceSen: number;
    totalSen: number;
    inPackage?: true;
};
type Payment = {
    receivedAt: string;
    method: string;
    amountSen: number;
    status: string;
    recordedBy: string;
};
type Totals = {
    subtotalSen: number;
    adjustmentSen: number;
    panelAdjustmentSen: number;
    refundCreditSen: number;
    totalSen: number;
    paidSen: number;
    panelSen: number;
    payLaterSen: number;
    dueNowSen: number;
};

defineProps<{
    review: {
        visit: { number: string; status: string };
        patient: { name: string; patientNumber: string };
        invoice: {
            number: string;
            status: string;
            finalizedAt: string | null;
            lines: Line[];
            totals: Totals | null;
            payments: Payment[];
        } | null;
    };
    backUrl: string;
}>();

// Daniel: the Items line shows whenever anything changes the total, so the total adds up by eye.
const adjusted = (totals: Totals): boolean =>
    totals.adjustmentSen !== 0 ||
    totals.panelAdjustmentSen !== 0 ||
    totals.refundCreditSen !== 0;
const quantity = (value: string | number): string =>
    String(Number(value)).replace(/\.0+$/, '');
// Kumar: "Paid" only when the patient's own payments settle it; a Panel or pay-later share is named as such.
const statusLabel = (totals: Totals): string =>
    totals.dueNowSen > 0
        ? 'Due'
        : totals.payLaterSen > 0
          ? 'Settled (part on pay later)'
          : totals.panelSen > 0
            ? totals.paidSen > 0
                ? 'Settled (part by Panel)'
                : 'Covered by Panel'
            : 'Paid';
</script>

<template>
    <Head title="Bill (read only)" />
    <main class="grid w-full gap-4 px-4 py-6">
        <ReadOnlyBanner />

        <PageHeader
            title="Bill"
            :description="`${review.patient.name} · ${review.patient.patientNumber} · ${review.visit.number}`"
        >
            <template #back>
                <BackLink
                    :href="backUrl"
                    label="Back"
                    data-testid="review-back"
                />
            </template>
        </PageHeader>

        <EmptyState
            v-if="!review.invoice"
            title="Not finalised yet."
            description="The bill shows here once the counter finalises it."
            data-testid="review-no-invoice"
        />

        <!-- Page review 42 (owner, 9 Dec 2026, layout B): items and payments on the left, the blue total card on the right. -->
        <div
            v-else
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]"
        >
            <section
                class="grid gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 text-sm max-lg:order-first lg:sticky lg:top-4 lg:col-start-2 lg:row-start-1 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                aria-labelledby="review-invoice"
                data-testid="review-summary"
            >
                <div>
                    <h2
                        id="review-invoice"
                        class="text-[13px] font-normal text-muted-foreground"
                    >
                        Invoice {{ review.invoice.number }}
                        <template v-if="review.invoice.finalizedAt">
                            · Finalised
                            {{ review.invoice.finalizedAt }}</template
                        >
                    </h2>
                    <p
                        v-if="review.invoice.totals"
                        class="text-[30px] leading-tight font-bold tracking-[-0.03em] tabular-nums"
                    >
                        {{ myr(review.invoice.totals.totalSen) }}
                    </p>
                    <p
                        class="font-medium text-primary"
                        data-testid="review-status"
                    >
                        {{
                            review.invoice.status === 'voided'
                                ? 'Void'
                                : review.invoice.totals
                                  ? statusLabel(review.invoice.totals)
                                  : 'Finalised'
                        }}
                    </p>
                </div>
                <dl
                    v-if="review.invoice.totals"
                    class="rounded-xl bg-card/70 px-3 py-1.5"
                    data-testid="review-totals"
                >
                    <div
                        v-if="adjusted(review.invoice.totals)"
                        class="flex justify-between gap-4 border-t py-1.5 first:border-t-0 dark:border-foreground/10"
                    >
                        <dt class="text-muted-foreground">Items</dt>
                        <dd class="tabular-nums">
                            {{ myr(review.invoice.totals.subtotalSen) }}
                        </dd>
                    </div>
                    <div
                        v-if="review.invoice.totals.adjustmentSen !== 0"
                        class="flex justify-between gap-4 border-t py-1.5 first:border-t-0 dark:border-foreground/10"
                    >
                        <dt class="text-muted-foreground">
                            {{
                                review.invoice.totals.adjustmentSen < 0
                                    ? 'Discount'
                                    : 'Surcharge'
                            }}
                        </dt>
                        <dd class="tabular-nums">
                            {{ myr(review.invoice.totals.adjustmentSen) }}
                        </dd>
                    </div>
                    <div
                        v-if="review.invoice.totals.panelAdjustmentSen !== 0"
                        class="flex justify-between gap-4 border-t py-1.5 first:border-t-0 dark:border-foreground/10"
                    >
                        <dt class="text-muted-foreground">
                            Panel claim adjustment
                        </dt>
                        <dd class="tabular-nums">
                            {{ myr(review.invoice.totals.panelAdjustmentSen) }}
                        </dd>
                    </div>
                    <div
                        v-if="review.invoice.totals.refundCreditSen !== 0"
                        class="flex justify-between gap-4 border-t py-1.5 first:border-t-0 dark:border-foreground/10"
                    >
                        <dt class="text-muted-foreground">Refunded</dt>
                        <dd class="tabular-nums">
                            {{ myr(-review.invoice.totals.refundCreditSen) }}
                        </dd>
                    </div>
                    <div
                        class="flex justify-between gap-4 border-t py-1.5 font-medium first:border-t-0 dark:border-foreground/10"
                    >
                        <dt>Total</dt>
                        <dd class="tabular-nums">
                            {{ myr(review.invoice.totals.totalSen) }}
                        </dd>
                    </div>
                    <div
                        class="flex justify-between gap-4 border-t py-1.5 first:border-t-0 dark:border-foreground/10"
                    >
                        <dt class="text-muted-foreground">Paid</dt>
                        <dd class="tabular-nums">
                            {{ myr(review.invoice.totals.paidSen) }}
                        </dd>
                    </div>
                    <div
                        v-if="review.invoice.totals.panelSen > 0"
                        class="flex justify-between gap-4 border-t py-1.5 first:border-t-0 dark:border-foreground/10"
                    >
                        <dt class="text-muted-foreground">Panel cover</dt>
                        <dd class="tabular-nums">
                            {{ myr(review.invoice.totals.panelSen) }}
                        </dd>
                    </div>
                    <div
                        v-if="review.invoice.totals.payLaterSen > 0"
                        class="flex justify-between gap-4 border-t py-1.5 first:border-t-0 dark:border-foreground/10"
                    >
                        <dt class="text-muted-foreground">Pay later</dt>
                        <dd class="tabular-nums">
                            {{ myr(review.invoice.totals.payLaterSen) }}
                        </dd>
                    </div>
                    <div
                        class="flex justify-between gap-4 border-t py-1.5 font-semibold first:border-t-0 dark:border-foreground/10"
                    >
                        <dt>Due now</dt>
                        <dd class="tabular-nums">
                            {{ myr(review.invoice.totals.dueNowSen) }}
                        </dd>
                    </div>
                </dl>
            </section>

            <div class="grid min-w-0 gap-4 lg:col-start-1 lg:row-start-1">
                <section
                    v-if="review.invoice.lines.length"
                    class="rounded-2xl bg-card px-4 py-3 text-sm shadow-card dark:ring-1 dark:ring-white/5"
                    aria-labelledby="review-lines"
                >
                    <h2
                        id="review-lines"
                        class="text-[13px] font-medium text-muted-foreground"
                    >
                        Items
                    </h2>
                    <ul class="mt-1">
                        <li
                            v-for="(line, index) in review.invoice.lines"
                            :key="index"
                            class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-t py-2 first:border-t-0 dark:border-foreground/10"
                        >
                            <span
                                class="min-w-0 flex-1 max-sm:basis-full"
                                :class="{ 'pl-6': line.inPackage }"
                                >{{ line.name }}</span
                            >
                            <span class="text-muted-foreground tabular-nums"
                                >{{ quantity(line.quantity) }} ×
                                {{ myr(line.unitPriceSen) }}</span
                            >
                            <span
                                class="w-24 text-right font-medium whitespace-nowrap tabular-nums"
                                >{{ myr(line.totalSen) }}</span
                            >
                        </li>
                    </ul>
                </section>

                <section
                    v-if="review.invoice.payments.length"
                    class="rounded-2xl bg-card px-4 py-3 text-sm shadow-card dark:ring-1 dark:ring-white/5"
                    aria-labelledby="review-payments"
                >
                    <h2
                        id="review-payments"
                        class="text-[13px] font-medium text-muted-foreground"
                    >
                        Payments
                    </h2>
                    <ul class="mt-1">
                        <li
                            v-for="(payment, index) in review.invoice.payments"
                            :key="index"
                            class="grid gap-1 border-t py-2 first:border-t-0 sm:grid-cols-[1fr_auto] sm:items-baseline dark:border-foreground/10"
                            data-testid="review-payment"
                        >
                            <span class="min-w-0">
                                {{ payment.receivedAt }} · {{ payment.method }}
                                <span class="text-muted-foreground"
                                    >· {{ payment.recordedBy }}</span
                                >
                                <!-- Daniel: a reversed receipt reads apart from live ones, so nobody adds it up. -->
                                <StatusBadge
                                    v-if="payment.status === 'reversed'"
                                    status="reversed"
                                    label="Reversed"
                                    tone="neutral"
                                    class="ml-2"
                                    data-testid="review-payment-reversed"
                                />
                            </span>
                            <span
                                class="whitespace-nowrap tabular-nums sm:text-right"
                                :class="
                                    payment.status === 'reversed'
                                        ? 'text-muted-foreground line-through'
                                        : 'font-medium'
                                "
                                >{{ myr(payment.amountSen) }}</span
                            >
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </main>
</template>
