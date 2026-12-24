<script setup lang="ts">
/**
 * Menu 6 (owner, 15 Dec 2026): medicine sales by who pays (Director and Finance Officer). Owner, 21 Dec 2026 (card A,
 * "Ikut prototype sebijik"): the prototype's "Self-pay and Panel split" report for the chosen period, then "Six months
 * and a 3-month forecast" and the sales by Panel last month. Every figure comes from MedicineSalesReportService.
 */
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReportCard from '@/components/inventory/InventoryReportCard.vue';
import type { ReportPeriod } from '@/components/inventory/InventoryReportCard.vue';
import InventoryReportTable from '@/components/inventory/InventoryReportTable.vue';
import { PageHeader } from '@/components/ui/page-header';
import { money, periodQuery } from '@/lib/inventory-report';

type Report = {
    banner: string;
    filters: { branch: string; from: string; to: string };
    branches: { id: string; name: string }[];
    scopeLabel: string;
    rows: {
        id: number;
        medicine: string;
        selfPaySen: number;
        panelSen: number;
    }[];
    payerHistory: { label: string; self_pay: number; panel: number }[];
    forecast: { months: { label: string; self_pay: number; panel: number }[] };
    panelCompanies: {
        panel: string;
        lastSen: number;
        beforeSen: number;
        changePercent: number | null;
        sharePercent: number;
    }[];
    refused?: string[];
};

const props = defineProps<{ report: Report; period: ReportPeriod }>();

const options = computed(() => [
    { value: 'all', label: 'All branches' },
    ...props.report.branches.map((b) => ({ value: b.id, label: b.name })),
]);
// "October 2026" to "Oct 2026", as in the prototype.
const short = (label: string): string => label.replace(/^(\w{3})\w*\s/, '$1 ');
const rows = computed(() =>
    props.report.rows
        .filter((r) => r.selfPaySen + r.panelSen > 0)
        .sort((a, b) => b.selfPaySen + b.panelSen - (a.selfPaySen + a.panelSen))
        .map((r) => [
            r.medicine,
            money(r.selfPaySen),
            money(r.panelSen),
            `${Math.round((r.panelSen / (r.selfPaySen + r.panelSen)) * 100)}%`,
        ]),
);
const months = computed(() => [
    ...props.report.payerHistory.map((m) => [
        short(m.label),
        money(m.self_pay),
        money(m.panel),
        'Actual',
    ]),
    ...props.report.forecast.months.map((m) => [
        short(m.label),
        money(m.self_pay),
        money(m.panel),
        'Forecast',
    ]),
]);
const panels = computed(() =>
    props.report.panelCompanies.map((p) => [
        p.panel,
        money(p.lastSen),
        money(p.beforeSen),
        `${Math.round(p.sharePercent)}%`,
    ]),
);
</script>

<template>
    <Head title="Self-pay and Panel split" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Reports" hide-branch />
        <InventoryBranchPicker
            :options="options"
            :value="report.filters.branch"
            :keep="periodQuery(period)"
        />
        <InventoryHubTabs hub="sales" current="payer" />
        <p
            v-for="message in report.refused ?? []"
            :key="message"
            role="alert"
            class="text-sm text-destructive"
        >
            {{ message }}
        </p>
        <InventoryReportCard
            title="Self-pay and Panel split"
            :scope="report.scopeLabel"
            :period="period"
            :keep="{ branch: report.filters.branch }"
            :cols="[
                { h: 'Product' },
                { h: 'Self-pay sales', right: true },
                { h: 'Panel sales', right: true },
                { h: 'Panel share', right: true },
            ]"
            :rows="rows"
            :csv-name="`self-pay-and-panel-${report.filters.from}-to-${report.filters.to}.csv`"
        />
        <InventoryReportTable
            title="Six months and a 3-month forecast"
            note="Medicine sales by payer, and sales by Panel last month."
            :cols="[
                { h: 'Month' },
                { h: 'Self pay', right: true },
                { h: 'Panel', right: true },
                { h: 'Type' },
            ]"
            :rows="months"
        />
        <InventoryReportTable
            title="Sales by Panel last month"
            note="Panel medicine sales by Panel company, last full month and the month before."
            :cols="[
                { h: 'Panel' },
                { h: 'Last month', right: true },
                { h: 'Month before', right: true },
                { h: 'Share', right: true },
            ]"
            :rows="panels"
            empty-text="No Panel medicine sales in the last two months."
        />
        <p class="text-xs text-muted-foreground">{{ report.banner }}</p>
    </main>
</template>
