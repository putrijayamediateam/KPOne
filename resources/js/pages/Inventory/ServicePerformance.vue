<script setup lang="ts">
/**
 * Owner, 21 Dec 2026 (card A, "Ikut prototype sebijik"): the prototype's "Service performance" report. Consultations
 * and other services sold in the chosen period, from finalised bills (ServicePerformanceReportService).
 */
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReportCard from '@/components/inventory/InventoryReportCard.vue';
import type { ReportPeriod } from '@/components/inventory/InventoryReportCard.vue';
import { PageHeader } from '@/components/ui/page-header';
import { count, money, periodQuery } from '@/lib/inventory-report';

type Report = {
    filters: { branch: string };
    branches: { id: string; name: string }[];
    scopeLabel: string;
    rows: { code: string; service: string; times: string; salesSen: number }[];
    refused?: string[];
};

const props = defineProps<{ report: Report; period: ReportPeriod }>();

const options = computed(() => [
    { value: 'all', label: 'All branches' },
    ...props.report.branches.map((b) => ({ value: b.id, label: b.name })),
]);
const rows = computed(() =>
    props.report.rows.map((r) => [
        r.service,
        count(r.times),
        money(r.salesSen),
    ]),
);
</script>

<template>
    <Head title="Service performance" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Reports" hide-branch />
        <InventoryBranchPicker
            :options="options"
            :value="report.filters.branch"
            :keep="periodQuery(period)"
        />
        <InventoryHubTabs hub="sales" current="service" />
        <p
            v-for="message in report.refused ?? []"
            :key="message"
            role="alert"
            class="text-sm text-destructive"
        >
            {{ message }}
        </p>
        <InventoryReportCard
            title="Service performance"
            :scope="report.scopeLabel"
            :period="period"
            :keep="{ branch: report.filters.branch }"
            :cols="[
                { h: 'Service' },
                { h: 'Times', right: true },
                { h: 'Sales', right: true },
            ]"
            :rows="rows"
            :csv-name="`service-performance-${period.from}-to-${period.to}.csv`"
        />
    </main>
</template>
