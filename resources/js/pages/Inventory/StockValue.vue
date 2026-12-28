<script setup lang="ts">
/**
 * STK-28: stock value at cost (Director and Finance; weighted average cost). Owner, 21 Dec 2026 (card A, "Ikut prototype
 * sebijik"): the prototype's "Stock value at cost" report: Product, On hand, Cost each and Value, with the period filter,
 * then "Margin health and stock value by group". The monthly journal is its own report.
 */
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import CsvDownloadButton from '@/components/inventory/CsvDownloadButton.vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReportCard from '@/components/inventory/InventoryReportCard.vue';
import type { ReportPeriod } from '@/components/inventory/InventoryReportCard.vue';
import InventoryReportTable from '@/components/inventory/InventoryReportTable.vue';
import ReportNav from '@/components/reports/ReportNav.vue';
import { PageHeader } from '@/components/ui/page-header';
import { qty, money, perUnit, periodQuery } from '@/lib/inventory-report';

type StockRow = {
    sku: string;
    medicine: string;
    unit: string;
    quantity: string;
    averageMilliSen: number | null;
    valueSen: number;
    group: string;
    marginPercent: number | null;
};
type Report = {
    banner: string;
    filters: { branch: string; from: string; to: string };
    branches: { id: string; name: string }[];
    scopeLabel: string;
    stock: StockRow[];
    refused?: string[];
};

const props = defineProps<{
    report: Report;
    period: ReportPeriod;
    canDownload?: boolean;
}>();

// Owner, 28 Dec 2026: opened from Reports (?via=reports) the page keeps the Reports tabs, as Panel invoices does; `via`
// rides along on every filter and the server ignores it.
const inertiaPage = usePage();
const via = computed(() =>
    new URLSearchParams(inertiaPage.url.split('?')[1] ?? '').get('via') ===
    'reports'
        ? 'reports'
        : undefined,
);
const options = computed(() => [
    { value: 'all', label: 'All branches' },
    ...props.report.branches.map((b) => ({ value: b.id, label: b.name })),
]);
const rows = computed(() =>
    [...props.report.stock]
        .sort((a, b) => b.valueSen - a.valueSen)
        .map((r) => [
            r.medicine,
            qty(r.quantity, r.unit),
            perUnit(r.averageMilliSen),
            r.averageMilliSen === null ? 'No cost yet' : money(r.valueSen),
        ]),
);
// Margin health by group: medicines with a margin of 30% or more, and under 10%, from the same rows.
const groups = computed(() => {
    const by = new Map<string, { value: number; high: number; low: number }>();

    for (const r of props.report.stock) {
        const g = by.get(r.group) ?? { value: 0, high: 0, low: 0 };
        g.value += r.valueSen;
        g.high += r.marginPercent !== null && r.marginPercent >= 30 ? 1 : 0;
        g.low += r.marginPercent !== null && r.marginPercent < 10 ? 1 : 0;
        by.set(r.group, g);
    }

    return [...by.entries()]
        .sort((a, b) => b[1].value - a[1].value)
        .map(([group, g]) => [
            group,
            money(g.value),
            String(g.high),
            String(g.low),
        ]);
});
</script>

<template>
    <Head title="Stock value at cost" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Reports" hide-branch />
        <InventoryBranchPicker
            :options="options"
            :value="report.filters.branch"
            :keep="{ ...periodQuery(period), via }"
        />
        <ReportNav v-if="via" />
        <template v-else
            ><InventoryHubTabs hub="sales" current="value"
        /></template>
        <p
            v-for="message in report.refused ?? []"
            :key="message"
            role="alert"
            class="text-sm text-destructive"
        >
            {{ message }}
        </p>
        <InventoryReportCard
            title="Stock value at cost"
            :scope="report.scopeLabel"
            :period="period"
            :keep="{ branch: report.filters.branch, via }"
            :cols="[
                { h: 'Product' },
                { h: 'On hand', right: true },
                { h: 'Cost each', right: true },
                { h: 'Value', right: true },
            ]"
            :rows="rows"
            empty-text="No stock in this branch."
        >
            <template v-if="canDownload" #download>
                <CsvDownloadButton
                    kind="stock-value"
                    :query="{
                        branch: report.filters.branch,
                        from: report.filters.from,
                        to: report.filters.to,
                    }"
                />
            </template>
        </InventoryReportCard>
        <InventoryReportTable
            title="Margin health and stock value by group"
            note="How many medicines sit in each margin band, and stock value at cost by group. Choose dates for any period."
            :cols="[
                { h: 'Group' },
                { h: 'Stock value', right: true },
                { h: 'Margin 30%+', right: true },
                { h: 'Margin under 10%', right: true },
            ]"
            :rows="groups"
        />
        <p class="text-xs text-muted-foreground">{{ report.banner }}</p>
    </main>
</template>
