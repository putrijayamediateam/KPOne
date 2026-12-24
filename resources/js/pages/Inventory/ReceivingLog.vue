<script setup lang="ts">
/**
 * Inventory rebuild, Menu 4 (owner pick C, 15 Dec 2026): the receiving log, read only. Owner, 21 Dec 2026 (card A,
 * "Ikut prototype sebijik"): the prototype's Receiving log report: Date, Supplier, PO, Lines and Note, with the period
 * filter. Each receipt's lines, batches and photos stay on its purchase order.
 */
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReportCard from '@/components/inventory/InventoryReportCard.vue';
import type { ReportPeriod } from '@/components/inventory/InventoryReportCard.vue';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';

type LogRow = {
    publicId: string;
    orderNumber: string;
    supplier: string;
    deliveryReference: string | null;
    orderNote?: string | null;
    receivedAt: string;
    receivedBy: string;
    lines: unknown[];
    photos: string[];
};

const props = defineProps<{
    log: { rows: LogRow[]; page: number; lastPage: number; total: number };
    period: ReportPeriod;
}>();

const rows = computed(() =>
    props.log.rows.map((r) => [
        r.receivedAt.replace(/ \d{4},.*$/, ''),
        r.supplier,
        r.orderNumber,
        String(r.lines.length),
        [
            r.orderNote ?? '',
            r.deliveryReference
                ? r.deliveryReference.replace(/^(?!DO)/i, 'DO ')
                : '',
            `received by ${r.receivedBy}`,
            r.photos.length
                ? `${r.photos.length} photo${r.photos.length === 1 ? '' : 's'}`
                : '',
        ]
            .filter(Boolean)
            .join(' · '),
    ]),
);
// Run test fix (21 Dec 2026): the PO number opens that order on Purchase orders.
const links = computed(() =>
    props.log.rows.map((r) => [
        null,
        null,
        `/inventory/purchase-orders?po=${encodeURIComponent(r.orderNumber)}`,
        null,
        null,
    ]),
);
const keep = computed(() => ({
    period: props.period.key,
    from: props.period.key === 'pick' ? props.period.from : undefined,
    to: props.period.key === 'pick' ? props.period.to : undefined,
}));
const visit = (page: number) =>
    router.get(
        '/inventory/receiving-log',
        { ...keep.value, page },
        { preserveScroll: true },
    );
</script>

<template>
    <Head title="Receiving log" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Reports" hide-branch />
        <InventoryBranchPicker />
        <InventoryHubTabs hub="receiving" current="log" />
        <InventoryReportCard
            title="Receiving log"
            :scope="$page.props.branchContext?.active?.name ?? ''"
            :period="period"
            :cols="[
                { h: 'Date' },
                { h: 'Supplier' },
                { h: 'PO' },
                { h: 'Lines', right: true },
                { h: 'Note' },
            ]"
            :rows="rows"
            :links="links"
            empty-text="No deliveries were received in this period."
        >
            <CompactPagination
                v-if="log.lastPage > 1"
                :current-page="log.page"
                :last-page="log.lastPage"
                @change="visit"
            />
        </InventoryReportCard>
    </main>
</template>
