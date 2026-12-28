<script setup lang="ts">
/**
 * Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): Purchase orders under Purchasing > Order. The Stock page's
 * Receive and order section on its own page, with the same forms and data; every action returns here. Reorder
 * suggestions' "Purchase order" opens the new order with the ticked lines and the place to deliver to.
 */
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CsvDownloadButton from '@/components/inventory/CsvDownloadButton.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryOperationsPanel from '@/components/inventory/InventoryOperationsPanel.vue';
import ReceivingReviews from '@/components/inventory/ReceivingReviews.vue';
import UnorderedItems from '@/components/inventory/UnorderedItems.vue';
import type { UnorderedItemsData } from '@/components/inventory/UnorderedItems.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { purchaseOrderActionAllowed } from '@/lib/inventory-operation-transitions';
import type {
    InventoryOperations,
    InventoryPrefill,
    InventoryReceiptMemoryContext,
} from '@/types/inventory-operations';

const props = defineProps<{
    operations: InventoryOperations;
    receiptMemoryContext: InventoryReceiptMemoryContext;
    prefill?: InventoryPrefill | null;
    canDownload?: boolean;
    unorderedItems?: UnorderedItemsData;
    receiving?: InstanceType<typeof ReceivingReviews>['$props']['data'];
}>();

// Page 5 (owner, 22 Dec 2026): "Problem with this delivery?" on the Delivery problems card. Pick the PO, then its
// receive form opens at the problem section. Only POs this person may receive are offered.
const problemRequest = ref<{ publicId: string; at: number } | null>(null);
const problemPickerOpen = ref(false);
const receivable = computed(() =>
    props.operations.purchaseOrders.filter((row) =>
        purchaseOrderActionAllowed(
            row.status,
            'receive',
            props.operations.permissions,
        ),
    ),
);
const pickProblemOrder = (publicId: string) => {
    problemPickerOpen.value = false;
    problemRequest.value = { publicId, at: Date.now() };
};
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
        >
            <template #problem-action>
                <button
                    v-if="operations.permissions.receiveGoods"
                    type="button"
                    class="inline-flex min-h-11 shrink-0 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white disabled:opacity-50 lg:min-h-0"
                    :disabled="!receivable.length"
                    :title="
                        receivable.length
                            ? 'Pick the PO the delivery came for.'
                            : 'No approved PO is waiting to be received.'
                    "
                    data-testid="po-problem-open"
                    @click="problemPickerOpen = true"
                >
                    Problem with this delivery?
                </button>
            </template>
        </ReceivingReviews>
        <Dialog v-model:open="problemPickerOpen">
            <DialogContent
                class="sm:max-w-[480px]"
                data-testid="po-problem-picker"
            >
                <DialogHeader>
                    <DialogTitle>Problem with this delivery?</DialogTitle>
                    <DialogDescription>
                        Which PO did the delivery come for? Its receive pop-up
                        opens; press "Problem?" on the medicine.
                    </DialogDescription>
                </DialogHeader>
                <ul class="flex flex-col gap-1.5">
                    <li v-for="row in receivable" :key="row.publicId">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between gap-3 rounded-[12px] border border-black/[0.07] px-3 py-2.5 text-left text-[13px] hover:bg-[#f5f9ff] dark:border-white/10 dark:bg-transparent dark:hover:bg-white/5"
                            data-testid="po-problem-pick"
                            @click="pickProblemOrder(row.publicId)"
                        >
                            <span class="min-w-0">
                                <span class="block font-semibold">{{
                                    row.number
                                }}</span>
                                <span
                                    class="block truncate text-xs text-[#6e6e73] dark:text-muted-foreground"
                                    >{{
                                        [row.supplier, row.destination]
                                            .filter(Boolean)
                                            .join(' → ')
                                    }}</span
                                >
                            </span>
                            <span
                                class="shrink-0 text-xs font-semibold text-[#006ae0]"
                                >Open</span
                            >
                        </button>
                    </li>
                </ul>
            </DialogContent>
        </Dialog>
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
            :problem-request="problemRequest"
            section="receive"
            return-to="purchase-orders"
            po-table
            :prefill="prefill ?? null"
            :operations="operations"
            :receipt-memory-context="receiptMemoryContext"
        />
    </main>
</template>
