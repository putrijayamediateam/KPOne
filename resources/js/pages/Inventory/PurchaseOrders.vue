<script setup lang="ts">
/**
 * Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): Purchase orders under Purchasing > Order. The Stock page's
 * Receive and order section on its own page, with the same forms and data; every action returns here. Reorder
 * suggestions' "Purchase order" opens the new order with the ticked lines and the place to deliver to.
 */
import { Head, Link } from '@inertiajs/vue3';
import CsvDownloadButton from '@/components/inventory/CsvDownloadButton.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryOperationsPanel from '@/components/inventory/InventoryOperationsPanel.vue';
import ReceivingReviews from '@/components/inventory/ReceivingReviews.vue';
import UnorderedItems from '@/components/inventory/UnorderedItems.vue';
import type { UnorderedItemsData } from '@/components/inventory/UnorderedItems.vue';
import { PageHeader } from '@/components/ui/page-header';
import type {
    InventoryOperations,
    InventoryPrefill,
    InventoryReceiptMemoryContext,
} from '@/types/inventory-operations';

defineProps<{
    operations: InventoryOperations;
    receiptMemoryContext: InventoryReceiptMemoryContext;
    prefill?: InventoryPrefill | null;
    canDownload?: boolean;
    unorderedItems?: UnorderedItemsData;
    receiving?: InstanceType<typeof ReceivingReviews>['$props']['data'];
}>();
</script>

<template>
    <Head title="Purchase orders" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Inventory" hide-branch>
            <template v-if="canDownload" #actions>
                <CsvDownloadButton kind="purchase-orders" />
            </template>
        </PageHeader>
        <InventoryHubTabs hub="purchasing" current="reorder" sub="orders" />
        <!-- Owner, 21 Dec 2026 (prototype): the review cards and Prints above the purchase orders. -->
        <UnorderedItems
            v-if="unorderedItems"
            :data="unorderedItems"
            variant="po"
        />
        <ReceivingReviews
            :branch-id="operations.expectedBranchId"
            :nonce="receiptMemoryContext.sessionNonce"
            variant="po"
            :data="receiving ?? null"
        />
        <!-- Page 5 (owner, 22 Dec 2026): the prototype's Prints card with its two buttons. Print PO opens the newest PO;
             each row has its own Print. Quotation requests print from the Quotations tab. -->
        <section
            class="flex flex-wrap items-center justify-between gap-2.5 rounded-[18px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="po-prints-title"
        >
            <div>
                <h2 id="po-prints-title" class="text-base font-bold">Prints</h2>
                <p class="text-xs text-[#6e6e73]">
                    PO and quotation request print pages (A4, with the clinic
                    letterhead), to send or file.
                </p>
            </div>
            <div
                v-if="
                    operations.permissions.createPurchaseOrders ||
                    operations.permissions.approvePurchaseOrders
                "
                class="flex flex-wrap gap-2"
            >
                <a
                    v-if="operations.purchaseOrders.length"
                    :href="`/inventory/purchase-orders/${operations.purchaseOrders[0].publicId}/print`"
                    class="inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] lg:min-h-0"
                    :title="`Prints ${operations.purchaseOrders[0].number}. Use Print on a row for another PO.`"
                    data-testid="po-prints-po"
                    >Print PO</a
                >
                <Link
                    v-if="operations.permissions.createPurchaseOrders"
                    href="/inventory/rfqs"
                    class="inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] lg:min-h-0"
                    title="Each quotation request prints from Quotations."
                    data-testid="po-prints-rfq"
                    >Print quotation request</Link
                >
            </div>
        </section>
        <InventoryOperationsPanel
            section="receive"
            return-to="purchase-orders"
            po-table
            :prefill="prefill ?? null"
            :operations="operations"
            :receipt-memory-context="receiptMemoryContext"
        />
    </main>
</template>
