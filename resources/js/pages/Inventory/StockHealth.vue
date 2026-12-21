<script setup lang="ts">
/**
 * STK-33 / STK-63: stock health. Owner, 21 Dec 2026 (card A, "Ikut prototype sebijik"): the prototype's "Slow moving"
 * report: stock with more than 90 days of stock at the last 90 days' pace, and stock not used at all. It reads live
 * stock, so it has no period filter (the prototype matches). The rules live in StockHealthService.
 */
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReportCard from '@/components/inventory/InventoryReportCard.vue';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { count, qty } from '@/lib/inventory-report';

type Slow = {
    rows: {
        item: string;
        sku: string;
        location: string;
        onHand: string;
        unit: string;
        daily: string;
        days: number | null;
    }[];
    page: number;
    lastPage: number;
    total: number;
    scopeLabel: string;
};

const props = defineProps<{ slow: Slow }>();

const rows = computed(() =>
    props.slow.rows.map((r) => [
        r.item,
        qty(r.onHand, r.unit),
        r.daily,
        r.days === null ? 'Not used' : count(r.days),
    ]),
);
function goTo(page: number): void {
    router.get('/inventory/stock-health', { page }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Slow moving" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Reports" hide-branch />
        <InventoryBranchPicker />
        <InventoryHubTabs hub="sales" current="health" />
        <InventoryReportCard
            title="Slow moving"
            :scope="slow.scopeLabel"
            :cols="[
                { h: 'Product' },
                { h: 'On hand', right: true },
                { h: 'Daily usage', right: true },
                { h: 'Days of stock', right: true },
            ]"
            :rows="rows"
            empty-text="No stock with more than 90 days of stock."
            :csv-name="`slow-moving-${slow.scopeLabel}.csv`"
        >
            <CompactPagination
                v-if="slow.lastPage > 1"
                :current-page="slow.page"
                :last-page="slow.lastPage"
                :total="slow.total"
                @change="goTo"
            />
        </InventoryReportCard>
    </main>
</template>
