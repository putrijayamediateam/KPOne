<script setup lang="ts">
/**
 * Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): Purchase orders under Purchasing > Order. The Stock page's
 * Receive and order section on its own page, with the same forms and data; every action returns here. Reorder
 * suggestions' "Purchase order" opens the new order with the ticked lines and the place to deliver to.
 */
import { Head } from '@inertiajs/vue3';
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
        <section
            class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="po-prints-title"
        >
            <h2 id="po-prints-title" class="text-base font-bold">Prints</h2>
            <p class="text-xs text-muted-foreground">
                PO and quotation request print pages (A4, with the clinic
                letterhead), to send or file.
            </p>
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
