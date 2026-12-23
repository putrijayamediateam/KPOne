<script setup lang="ts">
/**
 * STK-29: the monthly stock journal (Director and Finance; a management summary, no accounting system receives it).
 * Owner, 21 Dec 2026 (card A): the prototype's "Monthly journal summary" report, for the month of the chosen period;
 * Download CSV is the journal file.
 */
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReportCard from '@/components/inventory/InventoryReportCard.vue';
import type { ReportPeriod } from '@/components/inventory/InventoryReportCard.vue';
import { PageHeader } from '@/components/ui/page-header';
import { money, periodQuery } from '@/lib/inventory-report';

const props = defineProps<{
    summary: {
        scope: string;
        scopeLabel: string;
        month: string;
        lines: Record<string, number>;
        openingMilliSen: number;
        closingMilliSen: number;
    };
    period: ReportPeriod;
    branches: { value: string; label: string }[];
}>();

const sen = (milli: number): number => Math.round(milli / 1000);
const LABELS: [string, string, 1 | -1][] = [
    ['purchases', 'Purchases received', 1],
    ['opening', 'Opening stock entered', 1],
    ['transfers_in', 'Transfers in', 1],
    ['patient_returns', 'Returned by patients', 1],
    ['count_gains', 'Count gains', 1],
    ['other_in', 'Other stock in', 1],
    ['cogs_dispensed', 'Cost of medicines dispensed (COGS)', -1],
    ['cogs_treatment', 'Used in the treatment room', -1],
    ['expiry', 'Expiry write-offs', -1],
    ['writeoff', 'Other write-offs', -1],
    ['waste', 'Treatment-room waste', -1],
    ['count_losses', 'Count losses', -1],
    ['supplier_returns', 'Returned to suppliers', -1],
    ['transfers_out', 'Transfers out', -1],
    ['other_out', 'Other stock out', -1],
];
const rows = computed(() => [
    ['Opening stock value', money(sen(props.summary.openingMilliSen))],
    ...LABELS.filter(([key]) => (props.summary.lines[key] ?? 0) !== 0).map(
        ([key, label, sign]) => [
            label,
            money(sign * sen(props.summary.lines[key] ?? 0)),
        ],
    ),
    ['Closing stock value', money(sen(props.summary.closingMilliSen))],
]);
const download = computed(
    () =>
        `/inventory/stock-value/journal?branch=${props.summary.scope}&month=${props.summary.month}`,
);
</script>

<template>
    <Head title="Monthly journal summary" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Reports" hide-branch />
        <InventoryBranchPicker
            :options="branches"
            :value="summary.scope"
            :keep="periodQuery(period)"
        />
        <InventoryHubTabs hub="sales" current="journal" />
        <InventoryReportCard
            title="Monthly journal summary"
            :scope="summary.scopeLabel"
            :period="period"
            :keep="{ branch: summary.scope }"
            :download-href="download"
            :cols="[{ h: 'Line' }, { h: 'Amount', right: true }]"
            :rows="rows"
        />
    </main>
</template>
