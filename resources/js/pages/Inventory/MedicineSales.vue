<script setup lang="ts">
/**
 * STK-44: medicine sales (Director and Finance Officer; weighted average cost, REL-STK). Owner, 21 Dec 2026 (card A,
 * "Ikut prototype sebijik"): the prototype's "Product performance" report: Product, Units, Bills, Sales, Cost and Margin
 * for the chosen period, then "Medicine sales checks". Every figure comes from MedicineSalesReportService.
 */
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import CsvDownloadButton from '@/components/inventory/CsvDownloadButton.vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReportCard from '@/components/inventory/InventoryReportCard.vue';
import type { ReportPeriod } from '@/components/inventory/InventoryReportCard.vue';
import InventoryReportTable from '@/components/inventory/InventoryReportTable.vue';
import { PageHeader } from '@/components/ui/page-header';
import { count, qty, money, periodQuery } from '@/lib/inventory-report';

type Row = {
    id: number;
    medicine: string;
    units: { unit: string; quantity: string }[];
    bills: number;
    salesSen: number;
    costSen: number | null;
    marginPercent: number | null;
};
type Report = {
    banner: string;
    filters: { branch: string; from: string; to: string };
    branches: { id: string; name: string }[];
    scopeLabel: string;
    rows: Row[];
    checks: {
        belowLines: number;
        shortfallSen: number;
        aboveLimit: number;
        aboveLimitSen: number;
        freeLines: number;
    };
    refused?: string[];
};

const props = defineProps<{
    report: Report;
    period: ReportPeriod;
    canDownload?: boolean;
}>();

const options = computed(() => [
    { value: 'all', label: 'All branches' },
    ...props.report.branches.map((b) => ({ value: b.id, label: b.name })),
]);
const rows = computed(() =>
    props.report.rows.map((r) => [
        r.medicine,
        r.units.map((u) => qty(u.quantity, u.unit)).join(', ') || '0',
        count(r.bills),
        money(r.salesSen),
        r.costSen === null ? 'Not complete' : money(r.costSen),
        r.marginPercent === null ? '—' : `${Math.round(r.marginPercent)}%`,
    ]),
);
const checks = computed(() => {
    const c = props.report.checks;

    return [
        ['Sold below cost', count(c.belowLines), money(c.shortfallSen)],
        [
            "Cost above a Panel's limit",
            count(c.aboveLimit),
            money(c.aboveLimitSen),
        ],
        ['Free lines', count(c.freeLines), '—'],
    ];
});
</script>

<template>
    <Head title="Product performance" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Reports" hide-branch />
        <InventoryBranchPicker
            :options="options"
            :value="report.filters.branch"
            :keep="periodQuery(period)"
        />
        <InventoryHubTabs hub="sales" current="sales" />
        <p
            v-for="message in report.refused ?? []"
            :key="message"
            role="alert"
            class="text-sm text-destructive"
        >
            {{ message }}
        </p>
        <InventoryReportCard
            title="Product performance"
            :scope="report.scopeLabel"
            :period="period"
            :keep="{ branch: report.filters.branch }"
            :cols="[
                { h: 'Product' },
                { h: 'Units', right: true },
                { h: 'Bills', right: true },
                { h: 'Sales', right: true },
                { h: 'Cost', right: true },
                { h: 'Margin', right: true },
            ]"
            :rows="rows"
        >
            <template v-if="canDownload" #download>
                <CsvDownloadButton
                    kind="medicine-sales"
                    :query="{
                        branch: report.filters.branch,
                        from: report.filters.from,
                        to: report.filters.to,
                    }"
                />
            </template>
        </InventoryReportCard>
        <InventoryReportTable
            title="Medicine sales checks"
            note="Lines sold below cost, lines where our cost is above what a Panel pays, and free lines."
            :cols="[
                { h: 'Check' },
                { h: 'Lines', right: true },
                { h: 'Shortfall', right: true },
            ]"
            :rows="checks"
        />
        <p class="text-xs text-muted-foreground">{{ report.banner }}</p>
    </main>
</template>
