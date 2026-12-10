<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { computed } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { Button } from '@/components/ui/button';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import type { BillingPage, IssuedCopy, Receipt } from '@/types/billing';
import { myr } from '@/types/billing';
import type { BillToRecipientData } from '@/types/billTo';

/**
 * Page review 36 (owner, 8 Dec 2026, layout C): the screen around an issued invoice or receipt. The patient on the left,
 * the paper (the Billing/Print page, the slot) in the middle, this copy and every issued copy of the visit on the right.
 * Only the paper prints. Opening another copy records nothing; a new recorded copy is still printed from the Billing page.
 */
type IssuedProps = {
    billing: BillingPage;
    receipt: Receipt | null;
    billTo?: BillToRecipientData | null;
    issued?: {
        recordedLabel: 'original' | 'revised' | 'copy';
        version: number;
        printedAt: string;
        printedByYou: boolean;
        notes: string[];
        backUrl: string;
        backLabel: string;
        viewOnly?: boolean;
        documentId?: string;
        from?: 'billing' | 'payments' | 'invoice' | 'history';
        copies?: IssuedCopy[];
    } | null;
};

const page = usePage<IssuedProps>();
const props = computed(() => page.props);
const issued = computed(() => props.value.issued ?? null);
const copies = computed(() => issued.value?.copies ?? []);
const print = () => window.print();

const copyName = (copy: IssuedCopy) =>
    copy.type === 'invoice' ? 'Invoice' : `Receipt ${copy.number}`;
const openHref = (copy: IssuedCopy) =>
    copy.publicId === issued.value?.documentId || !copy.openUrl
        ? null
        : `${copy.openUrl}?from=${issued.value?.from ?? 'billing'}`;
const documentName = computed(() =>
    props.value.receipt
        ? `Receipt ${props.value.receipt.number}`
        : `Invoice ${props.value.billing.invoice?.number ?? ''}`,
);
// One tab per document of the visit, on its latest version; a document never printed has no copy to open.
const documentTabs = computed(() => {
    const current = copies.value.find(
        (copy) => copy.publicId === issued.value?.documentId,
    );

    return copies.value
        .filter((copy) => copy.latest)
        .map((copy) => {
            const isCurrent =
                !!current &&
                copy.type === current.type &&
                copy.number === current.number;

            return {
                key: copy.publicId,
                label: copyName(copy),
                current: isCurrent,
                href: isCurrent ? null : openHref(copy),
            };
        });
});
// The figures as they stood when this copy was issued (the frozen copy), never today's. A receipt copy freezes only its
// own amount, so it shows that alone.
const figures = computed(() => {
    const receipt = props.value.receipt;

    if (receipt) {
        return [{ label: 'This receipt', value: receipt.amountSen }];
    }

    const state = props.value.billing.invoice?.state;

    return [
        { label: 'Invoice total', value: state?.total ?? 0 },
        { label: 'Paid', value: state?.self_pay ?? 0 },
        { label: 'Panel', value: state?.panel ?? 0 },
        { label: 'Due now', value: state?.due_now ?? 0 },
    ];
});
const chipClass = (label: string) =>
    label === 'original'
        ? 'bg-emerald-500/12 text-emerald-800 dark:text-emerald-300'
        : label === 'revised'
          ? 'bg-amber-500/14 text-amber-900 dark:text-amber-200'
          : 'bg-muted text-muted-foreground';
</script>

<template>
    <div
        class="min-h-screen bg-muted/60 print:min-h-0 print:bg-white"
        data-testid="issued-frame"
    >
        <div
            class="mx-auto grid max-w-[1440px] gap-4 p-4 lg:grid-cols-[250px_minmax(0,1fr)_300px] lg:p-6 print:block print:p-0"
        >
            <header
                v-if="issued"
                class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 max-lg:order-1 lg:col-span-3 print:hidden"
                data-testid="issued-header"
            >
                <BackLink
                    :href="issued.backUrl"
                    :label="issued.backLabel"
                    plain
                />
                <div class="min-w-0">
                    <h1 class="text-xl font-semibold tracking-tight">
                        {{ documentName }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ props.billing.visit.visitNumber }}
                    </p>
                </div>
                <!-- Our usual pill (as Collect and close): each document loads on hover, and the pill slides on to it. -->
                <nav
                    v-if="documentTabs.length > 1"
                    class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px] sm:ml-auto"
                    aria-label="Documents of this visit"
                    data-testid="issued-document-tabs"
                >
                    <SlidingPill remember="issued-documents" />
                    <component
                        :is="tab.href ? Link : 'span'"
                        v-for="tab in documentTabs"
                        :key="tab.key"
                        :href="tab.href ?? undefined"
                        :prefetch="tab.href ? true : undefined"
                        :aria-current="tab.current ? 'page' : undefined"
                        class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                        :class="
                            tab.current
                                ? 'bg-card text-foreground shadow-card'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        >{{ tab.label }}</component
                    >
                </nav>
            </header>

            <aside
                v-if="issued"
                class="grid min-w-0 grid-cols-1 content-start gap-3 max-lg:order-4 print:hidden"
                data-testid="issued-left"
            >
                <section
                    class="grid gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                    data-testid="issued-patient"
                >
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold break-words">
                            {{ props.billing.patient.name }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{ props.billing.patient.patientNumber }}
                        </p>
                    </div>
                    <dl
                        class="grid gap-2"
                        :class="figures.length > 1 ? 'grid-cols-2' : ''"
                    >
                        <div
                            v-for="tile in figures"
                            :key="tile.label"
                            class="flex flex-col-reverse rounded-xl bg-card/70 p-3 dark:bg-white/5"
                        >
                            <dt class="text-xs text-muted-foreground">
                                {{ tile.label }}
                            </dt>
                            <dd
                                class="text-base font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{ myr(tile.value) }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="props.receipt"
                        class="text-sm"
                        data-testid="issued-receipt-line"
                    >
                        {{ props.receipt.method }} ·
                        {{ props.receipt.receivedAt }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        As printed on this copy.
                    </p>
                </section>
                <section
                    v-if="!props.receipt"
                    class="grid grid-cols-1 gap-1 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="issued-bill-to"
                >
                    <h2 class="font-semibold">Bill to</h2>
                    <p v-if="props.billTo" class="break-words">
                        {{ props.billTo.display_name }}
                    </p>
                    <p v-else class="text-sm text-muted-foreground">
                        Printed with the patient's own details.
                    </p>
                </section>
            </aside>

            <!-- On a phone: the title, this copy and its Print button, then the paper, then the patient. -->
            <slot />

            <aside
                v-if="issued"
                class="grid min-w-0 grid-cols-1 content-start gap-3 max-lg:order-2 print:hidden"
                data-testid="issued-right"
            >
                <section
                    class="grid grid-cols-1 gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="issued-this-copy"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-semibold">This copy</h2>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                            :class="chipClass(issued.recordedLabel)"
                            >{{ issued.recordedLabel.toUpperCase() }}</span
                        >
                    </div>
                    <p
                        v-if="issued.viewOnly"
                        class="text-sm text-muted-foreground"
                        data-testid="view-only-note"
                    >
                        Viewing the last recorded print (version
                        {{ issued.version }}). This invoice is not printed again
                        for a Panel patient.
                    </p>
                    <p v-else class="text-sm text-muted-foreground">
                        Version {{ issued.version }} · printed{{
                            issued.printedByYou ? ' by you' : ''
                        }}
                        at {{ issued.printedAt }} (branch time).
                    </p>
                    <p
                        v-for="note in issued.notes"
                        :key="note"
                        class="rounded-xl bg-amber-500/10 px-3 py-2 text-sm text-amber-900 dark:text-amber-200"
                    >
                        {{ note }}
                    </p>
                    <template v-if="!issued.viewOnly">
                        <Button
                            class="min-h-11 rounded-full"
                            data-testid="issued-print"
                            @click="print"
                        >
                            <Printer class="size-4" aria-hidden="true" />
                            Print {{ props.receipt ? 'receipt' : 'invoice' }}
                        </Button>
                        <p class="text-xs text-muted-foreground">
                            Prints this paper. A new recorded copy is printed
                            from the Billing page.
                        </p>
                    </template>
                </section>
                <section
                    v-if="copies.length"
                    class="grid grid-cols-1 gap-1 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    data-testid="issued-visit-copies"
                >
                    <h2 class="mb-1 font-semibold">Issued copies</h2>
                    <component
                        :is="openHref(copy) ? Link : 'div'"
                        v-for="copy in copies"
                        :key="copy.publicId"
                        :href="openHref(copy) ?? undefined"
                        class="flex min-h-12 items-center gap-3 rounded-xl px-2 py-1.5"
                        :class="
                            copy.publicId === issued.documentId
                                ? 'bg-primary/8'
                                : 'hover:bg-muted'
                        "
                        :aria-current="
                            copy.publicId === issued.documentId
                                ? 'true'
                                : undefined
                        "
                    >
                        <span class="min-w-0 flex-1">
                            <span
                                class="block truncate text-sm font-medium"
                                :title="copyName(copy)"
                                >{{ copyName(copy) }}</span
                            >
                            <span class="block text-xs text-muted-foreground">
                                Version {{ copy.version }} ·
                                {{ copy.issuedAt }} · {{ copy.issuedBy }} ·
                                {{ copy.prints }}
                                {{ copy.prints === 1 ? 'print' : 'prints' }}
                            </span>
                        </span>
                        <span
                            class="shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold"
                            :class="chipClass(copy.firstPrintedAs)"
                            >{{ copy.firstPrintedAs.toUpperCase() }}</span
                        >
                    </component>
                </section>
            </aside>
        </div>
    </div>
</template>
