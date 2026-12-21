<script setup lang="ts">
/**
 * Inventory rebuild, Menu 5: count accuracy and losses, read only. Owner, 21 Dec 2026 (card A, "Ikut prototype
 * sebijik"): the prototype's "Stock take differences" report for the chosen period (one stock take per branch and
 * day), then "Stock accuracy and losses by branch" (last 90 days). Rules live in StockControlSummaryService.
 */
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReportCard from '@/components/inventory/InventoryReportCard.vue';
import type { ReportPeriod } from '@/components/inventory/InventoryReportCard.vue';
import InventoryReportTable from '@/components/inventory/InventoryReportTable.vue';
import { PageHeader } from '@/components/ui/page-header';
import { count } from '@/lib/inventory-report';
import { formatDate } from '@/lib/presentation';

type Summary = {
    branchName: string;
    days: number;
    target: number;
    takes: {
        ref: string;
        branch: string;
        date: string;
        items: number;
        diffs: number;
        net: string;
    }[];
    branches: {
        branch: string;
        accuracy: number | null;
        differences: number;
        writeoffs: number;
    }[];
};

const props = defineProps<{ summary: Summary; period: ReportPeriod }>();

const net = (value: string): string => {
    const n = Number(value);

    return n > 0
        ? `+${count(value)}`
        : n < 0
          ? `\u2212${count(value.slice(1))}`
          : '0';
};
const rows = computed(() =>
    props.summary.takes.map((t) => [
        t.ref,
        t.branch,
        formatDate(t.date),
        String(t.items),
        String(t.diffs),
        net(t.net),
    ]),
);
const accuracy = computed(() =>
    props.summary.branches.map((b) => [
        b.branch,
        b.accuracy === null ? 'No counts yet' : `${Math.round(b.accuracy)}%`,
        String(b.differences),
        String(b.writeoffs),
    ]),
);
</script>

<template>
    <Head title="Stock take differences" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Reports" hide-branch />
        <InventoryBranchPicker />
        <InventoryHubTabs hub="control" current="management" />
        <InventoryReportCard
            title="Stock take differences"
            :scope="summary.branchName"
            :period="period"
            :cols="[
                { h: 'Stock take' },
                { h: 'Branch' },
                { h: 'Date' },
                { h: 'Items', right: true },
                { h: 'With difference', right: true },
                { h: 'Net change', right: true },
            ]"
            :rows="rows"
            :csv-name="`stock-take-differences-${period.from}-to-${period.to}.csv`"
        />
        <InventoryReportTable
            title="Stock accuracy and losses by branch"
            :note="`Share of counts that matched (${summary.target}% target) and losses by branch, last ${summary.days} days. Read only.`"
            :cols="[
                { h: 'Branch' },
                { h: 'Accuracy', right: true },
                { h: 'Count differences', right: true },
                { h: 'Write-offs', right: true },
            ]"
            :rows="accuracy"
        />
    </main>
</template>
