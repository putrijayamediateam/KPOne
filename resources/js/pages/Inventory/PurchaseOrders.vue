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
}>();
</script>

<template>
    <Head title="Purchase orders" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Inventory">
            <template v-if="canDownload" #actions>
                <CsvDownloadButton kind="purchase-orders" />
            </template>
        </PageHeader>
        <InventoryHubTabs hub="purchasing" current="reorder" sub="orders" />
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
