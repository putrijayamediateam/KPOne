<script setup lang="ts">
/**
 * Owner, 21 Dec 2026 (card A, "Ikut prototype sebijik"): the prototype's "Expiry risk" report. Stock at this branch
 * expiring within 6 months, and whether it is used up before it expires at the last 90 days' pace. It reads live
 * stock, so it has no period filter (the prototype matches).
 */
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReportCard from '@/components/inventory/InventoryReportCard.vue';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { count, qty } from '@/lib/inventory-report';

type Risk = {
    rows: {
        sku: string;
        expiry: string;
        quantity: string;
        unit: string;
        mayExpire: string | null;
    }[];
    page: number;
    lastPage: number;
    total: number;
    scopeLabel: string;
};

const props = defineProps<{ risk: Risk }>();

const rows = computed(() =>
    props.risk.rows.map((r) => [
        r.sku,
        r.expiry.replace(/^\d{1,2} /, ''),
        qty(r.quantity, r.unit),
        r.mayExpire === null
            ? 'Yes, at current usage'
            : `About ${count(r.mayExpire)} may expire`,
    ]),
);
function goTo(page: number): void {
    router.get(
        '/inventory/expiry-risk',
        { at_risk_page: page },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head title="Expiry risk" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Reports" hide-branch />
        <InventoryBranchPicker />
        <InventoryHubTabs hub="sales" current="expiry" />
        <InventoryReportCard
            title="Expiry risk"
            :scope="risk.scopeLabel"
            :cols="[
                { h: 'SKU' },
                { h: 'Expiry' },
                { h: 'On hand', right: true },
                { h: 'Used before expiry?' },
            ]"
            :rows="rows"
            empty-text="Nothing expires in the next 6 months."
            :csv-name="`expiry-risk-${risk.scopeLabel}.csv`"
        >
            <CompactPagination
                v-if="risk.lastPage > 1"
                :current-page="risk.page"
                :last-page="risk.lastPage"
                :total="risk.total"
                @change="goTo"
            />
        </InventoryReportCard>
    </main>
</template>
