<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/ui/status';
import { rfqStatusLabel, rfqStatusTone } from '@/lib/rfq';
import type { RfqStatus } from '@/lib/rfq';
import { trimQuantity } from '@/lib/supplier-terms';
import type { PrintLetterhead } from '@/types/letterhead';

// STK-48: an A4 request for quotation for the supplier: items and quantities only, never a price, note or cost.
// White in both themes. KPJaya sends nothing; staff print it or save it as PDF and send it themselves.
type Line = {
    number: number;
    skuCode: string;
    item: string;
    stockUnit: string;
    quantity: string;
};

const props = defineProps<{
    letterhead: PrintLetterhead;
    rfq: {
        number: string;
        status: RfqStatus;
        roundPublicId: string;
        date: string;
        quoteBy: string;
        supplier: {
            name: string;
            contact: string | null;
            phone: string | null;
            email: string | null;
        };
        deliverTo: { branch: string; location: string };
        lines: Line[];
        printedAt: string;
    };
}>();

const addressLines = computed(() =>
    [
        props.letterhead.details.address_line_1,
        props.letterhead.details.address_line_2,
        [props.letterhead.details.postcode, props.letterhead.details.city]
            .filter(Boolean)
            .join(' '),
        [props.letterhead.details.state, props.letterhead.details.country]
            .filter(Boolean)
            .join(', '),
    ].filter((line): line is string => !!line),
);
const phones = computed(() =>
    [
        props.letterhead.details.phone,
        props.letterhead.details.phone_secondary,
    ].filter((number): number is string => !!number),
);
const roundUrl = computed(
    () => `/inventory/rfqs/rounds/${props.rfq.roundPublicId}`,
);
const print = () => window.print();
</script>

<template>
    <Head :title="`Request for quotation ${rfq.number}`" />
    <div
        class="mx-auto flex w-full max-w-3xl min-w-0 flex-col gap-4 px-4 py-6 print:max-w-none print:p-0"
    >
        <header class="flex items-start gap-3 print:hidden">
            <BackLink :href="roundUrl" label="Quote round" />
            <div class="min-w-0">
                <p class="text-[19px] font-semibold tracking-[-0.01em]">
                    Request for quotation print
                </p>
                <p class="text-[13px] text-muted-foreground">
                    {{ rfq.deliverTo.branch }}
                </p>
            </div>
        </header>

        <section
            class="grid gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))] print:hidden"
            aria-labelledby="rfq-toolbar-heading"
            data-testid="rfq-toolbar"
        >
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2
                            id="rfq-toolbar-heading"
                            class="text-lg font-semibold tracking-[-0.01em] wrap-anywhere tabular-nums"
                        >
                            {{ rfq.number }}
                        </h2>
                        <StatusBadge
                            :status="rfq.status"
                            :label="rfqStatusLabel[rfq.status] ?? rfq.status"
                            :tone="rfqStatusTone[rfq.status] ?? 'neutral'"
                            data-testid="rfq-state"
                        />
                    </div>
                    <p class="text-sm wrap-anywhere text-muted-foreground">
                        {{ rfq.supplier.name }} · deliver to
                        {{ rfq.deliverTo.location }}
                    </p>
                </div>
                <Button
                    type="button"
                    class="min-h-11 w-full rounded-full px-[22px] font-semibold sm:w-auto lg:min-h-9"
                    data-testid="rfq-print"
                    @click="print"
                >
                    Print or save as PDF
                </Button>
            </div>
            <dl
                aria-label="Request figures"
                class="grid grid-cols-3 gap-2"
                data-testid="rfq-figures"
            >
                <div
                    class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-2.5 py-2 sm:px-3"
                >
                    <dt class="text-xs text-muted-foreground">Items</dt>
                    <dd class="text-sm font-semibold tabular-nums sm:text-base">
                        {{ rfq.lines.length }}
                    </dd>
                </div>
                <div
                    class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-2.5 py-2 sm:px-3"
                >
                    <dt class="text-xs text-muted-foreground">
                        Please quote by
                    </dt>
                    <dd class="text-sm font-semibold tabular-nums sm:text-base">
                        {{ rfq.quoteBy }}
                    </dd>
                </div>
                <div
                    class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-2.5 py-2 sm:px-3"
                >
                    <dt class="text-xs text-muted-foreground">Date</dt>
                    <dd class="text-sm font-semibold tabular-nums sm:text-base">
                        {{ rfq.date }}
                    </dd>
                </div>
            </dl>
            <p class="text-[12.5px] text-muted-foreground">
                Use A4 paper. KPJaya does not send this: print it or save it as
                PDF and send it to the supplier yourself, then mark it as sent.
            </p>
        </section>

        <article
            class="rfq-sheet document-print"
            aria-label="Request for quotation"
        >
            <header class="rfq-letterhead" aria-label="Clinic letterhead">
                <img
                    v-if="letterhead.logo"
                    :src="letterhead.logo.url"
                    alt="Clinic logo"
                    class="max-h-20 w-24 shrink-0 object-contain"
                />
                <div class="min-w-0 break-words">
                    <p class="text-lg font-bold uppercase">
                        {{ letterhead.details.clinic_name }}
                    </p>
                    <p v-for="line in addressLines" :key="line">{{ line }}</p>
                    <p v-if="letterhead.details.email">
                        Email: {{ letterhead.details.email }}
                    </p>
                    <p v-if="phones.length > 0">
                        Tel:
                        <template v-for="(number, index) in phones" :key="index"
                            ><template v-if="index > 0">&nbsp;/ </template
                            ><span class="whitespace-nowrap">{{
                                number
                            }}</span></template
                        >
                    </p>
                </div>
            </header>

            <h1 class="my-5 text-center text-lg font-bold underline">
                REQUEST FOR QUOTATION
            </h1>

            <div class="rfq-parties">
                <section aria-label="Supplier">
                    <h2 class="rfq-label">To</h2>
                    <p class="font-semibold">{{ rfq.supplier.name }}</p>
                    <p v-if="rfq.supplier.contact">
                        Attn: {{ rfq.supplier.contact }}
                    </p>
                    <p v-if="rfq.supplier.phone">
                        Tel: {{ rfq.supplier.phone }}
                    </p>
                    <p v-if="rfq.supplier.email">
                        Email: {{ rfq.supplier.email }}
                    </p>
                </section>
                <dl class="rfq-facts">
                    <div>
                        <dt>RFQ No</dt>
                        <dd class="whitespace-nowrap">{{ rfq.number }}</dd>
                    </div>
                    <div>
                        <dt>Date</dt>
                        <dd>{{ rfq.date }}</dd>
                    </div>
                    <div>
                        <dt>Deliver to</dt>
                        <dd>
                            {{ rfq.deliverTo.branch }} ·
                            {{ rfq.deliverTo.location }}
                        </dd>
                    </div>
                </dl>
            </div>

            <p class="rfq-quote-by" data-testid="rfq-quote-by">
                Please quote by {{ rfq.quoteBy }}.
            </p>
            <p class="mb-3">
                Please give your price per pack and how many units are in one
                pack for each item, your lead time in days and how long your
                quote is valid. Say if you cannot supply an item.
            </p>

            <table class="rfq-table" aria-label="Items to quote">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Item</th>
                        <th scope="col" class="text-right">Quantity</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="line in rfq.lines" :key="line.number">
                        <td class="tabular-nums">{{ line.number }}</td>
                        <td>
                            <span class="font-medium">{{ line.item }}</span>
                            <span class="block text-xs"
                                >SKU {{ line.skuCode }}</span
                            >
                        </td>
                        <td class="text-right tabular-nums">
                            {{ trimQuantity(line.quantity) }}
                            {{ line.stockUnit }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="mt-4 text-xs">Printed {{ rfq.printedAt }}</p>
            <p v-if="letterhead.footerText" class="rfq-footer">
                {{ letterhead.footerText }}
            </p>
        </article>
    </div>
</template>

<style>
@page {
    size: A4;
    margin: 15mm;
    @bottom-right {
        content: 'Page ' counter(page) ' of ' counter(pages);
        font-size: 8pt;
    }
}
/* The sheet stays white with black text on screen and on paper, in every theme (PRINT-1). */
.rfq-sheet {
    min-width: 0;
    border-radius: 0.5rem;
    background: #fff;
    color: #000;
    padding: 2rem;
    font-size: 0.875rem;
    line-height: 1.45;
    overflow-wrap: anywhere;
    box-shadow: 0 1px 3px rgb(0 0 0 / 0.25);
}
@media screen and (max-width: 640px) {
    .rfq-sheet {
        padding: 1rem;
    }
}
.rfq-letterhead {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    border-bottom: 1px solid #555;
    padding-bottom: 1rem;
}
.rfq-parties {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
    gap: 1rem 2rem;
    margin-bottom: 1rem;
}
.rfq-label {
    font-weight: 600;
}
.rfq-facts {
    display: grid;
    gap: 0.25rem;
}
.rfq-facts div {
    display: flex;
    gap: 0.5rem;
}
.rfq-facts dt {
    min-width: 5.5rem;
    font-weight: 600;
}
.rfq-facts dt::after {
    content: ':';
}
.rfq-quote-by {
    margin: 0.5rem 0;
    font-weight: 700;
}
.rfq-table {
    width: 100%;
    border-collapse: collapse;
}
.rfq-table th,
.rfq-table td {
    overflow-wrap: normal;
    word-break: normal;
    border-bottom: 1px solid #555;
    padding: 0.35rem 0.5rem;
    text-align: left;
    vertical-align: top;
}
.rfq-table th.text-right,
.rfq-table td.text-right {
    text-align: right;
}
.rfq-table thead {
    display: table-header-group;
}
.rfq-table tr {
    break-inside: avoid;
}
.rfq-footer {
    margin-top: 2rem;
    border-top: 1px solid #555;
    padding-top: 0.75rem;
    text-align: center;
    font-size: 0.75rem;
    font-style: italic;
    white-space: pre-wrap;
    break-inside: avoid;
}
@media print {
    .rfq-sheet {
        border-radius: 0;
        box-shadow: none;
        padding: 0;
    }
}
</style>
