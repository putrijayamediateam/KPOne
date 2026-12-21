<script setup lang="ts">
/**
 * STK-31: stock this branch can spare for branches below their reorder level (BranchReplenishmentService). Owner,
 * 21 Dec 2026 (card A, "Ikut prototype sebijik"): the prototype's "Other branches" report, read only. It reads live
 * stock, so it has no period filter (the prototype matches). Stock is asked for on Transfer stock, as before.
 */
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReportCard from '@/components/inventory/InventoryReportCard.vue';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { qty } from '@/lib/inventory-report';

type Row = {
    key: string;
    itemName: string;
    stockUnit: string;
    to: { branch: string };
    from: { spare: string };
};

const props = defineProps<{
    suggestions: {
        branchName: string;
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();

const rows = computed(() =>
    props.suggestions.rows.map((r) => [
        r.itemName,
        qty(r.from.spare, r.stockUnit),
        r.to.branch,
        props.suggestions.branchName,
    ]),
);
function goTo(page: number): void {
    router.get(
        '/inventory/branch-replenishment',
        { page },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Other branches" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Reports" hide-branch />
        <InventoryBranchPicker />
        <InventoryHubTabs hub="movement" current="replenishment" />
        <InventoryReportCard
            title="Other branches"
            :scope="suggestions.branchName"
            :cols="[
                { h: 'Product' },
                { h: 'Can spare', right: true },
                { h: 'Branch in need' },
                { h: 'Branch with extra' },
            ]"
            :rows="rows"
            empty-text="No other branch needs stock this branch can spare."
            :csv-name="`other-branches-${suggestions.branchName}.csv`"
        >
            <CompactPagination
                v-if="suggestions.lastPage > 1"
                :current-page="suggestions.lastPage > 1 ? suggestions.page : 1"
                :last-page="suggestions.lastPage"
                :total="suggestions.total"
                @change="goTo"
            />
        </InventoryReportCard>
    </main>
</template>
