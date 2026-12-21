<script setup lang="ts">
/**
 * Inventory rebuild, Menu 2 (owner, 15 Dec 2026): Transfer stock. The Stock page's Transfers section on its own page,
 * with the same forms and data: request, approve, send and receive with shortages. Every action returns here.
 */
import { Head } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryOperationsPanel from '@/components/inventory/InventoryOperationsPanel.vue';
import { PageHeader } from '@/components/ui/page-header';
import type {
    InventoryOperations,
    InventoryPrefill,
    InventoryReceiptMemoryContext,
    StoreRequestDay,
} from '@/types/inventory-operations';

const props = defineProps<{
    operations: InventoryOperations;
    receiptMemoryContext: InventoryReceiptMemoryContext;
    storeDay?: StoreRequestDay | null;
    canViewCentralStore?: boolean;
    // Live stock's Move: the medicine to put on the first request line.
    prefillSku?: { value: string; label: string } | null;
    // Menu 3: Reorder suggestions' "Transfer request" hands over the ticked lines and the location that needs them.
    prefill?: InventoryPrefill | null;
    // Stock requests waiting for this person (to approve, send or receive), shown on the tab.
    waiting?: number;
}>();
const panel = ref<InstanceType<typeof InventoryOperationsPanel>>();

onMounted(() => {
    if (props.prefillSku && !props.prefill) {
        panel.value?.openStoreRequest(props.prefillSku);
    }
});
</script>

<template>
    <Head title="Transfer stock" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Inventory" hide-branch> </PageHeader>
        <InventoryHubTabs
            hub="movement"
            current="transfer"
            :counts="{ transfer: waiting ?? 0 }"
        />
        <InventoryOperationsPanel
            ref="panel"
            section="transfers"
            return-to="transfers"
            transfer-table
            :prefill="prefill ?? null"
            :operations="operations"
            :receipt-memory-context="receiptMemoryContext"
            :store-day="storeDay ?? null"
            :can-view-central-store="canViewCentralStore === true"
        />
    </main>
</template>
