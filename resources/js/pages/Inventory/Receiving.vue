<script setup lang="ts">
/**
 * Inventory rebuild, Menu 4 (owner pick C, 15 Dec 2026): PO receiving. Deliveries expected (the staff delivery check),
 * then the same receiving forms as before on the delivery tabs only (To receive, Received, Delivery problems); every
 * action returns here. Approving, printing and reorder levels stay on Purchasing > Purchase orders.
 */
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import DeliveryArrivals from '@/components/inventory/DeliveryArrivals.vue';
import type { ArrivalsData } from '@/components/inventory/DeliveryArrivals.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryOperationsPanel from '@/components/inventory/InventoryOperationsPanel.vue';
import ReceivingCounts from '@/components/inventory/ReceivingCounts.vue';
import type { ReceivingCountsData } from '@/components/inventory/ReceivingCounts.vue';
import UnorderedItems from '@/components/inventory/UnorderedItems.vue';
import type { UnorderedItemsData } from '@/components/inventory/UnorderedItems.vue';
import { PageHeader } from '@/components/ui/page-header';
import type {
    InventoryOperations,
    InventoryReceiptMemoryContext,
} from '@/types/inventory-operations';

const props = defineProps<{
    operations: InventoryOperations;
    receiptMemoryContext: InventoryReceiptMemoryContext;
    counts: ReceivingCountsData;
    arrivals: ArrivalsData;
    unorderedItems: UnorderedItemsData;
}>();

const withArrived = computed(() => ({
    ...props.counts,
    arrived: props.arrivals.orders.filter((order) => order.arrival).length,
}));
</script>

<template>
    <Head title="Supplier deliveries" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Inventory" hide-branch> </PageHeader>
        <InventoryHubTabs hub="receiving" current="deliveries" />
        <ReceivingCounts :counts="withArrived" />
        <DeliveryArrivals :arrivals="arrivals" />
        <UnorderedItems :data="unorderedItems" />
        <InventoryOperationsPanel
            section="receive"
            return-to="receiving"
            :receive-tabs-shown="['to_receive', 'received', 'problems']"
            :operations="operations"
            :receipt-memory-context="receiptMemoryContext"
        />
    </main>
</template>
