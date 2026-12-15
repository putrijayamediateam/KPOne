<script setup lang="ts">
/**
 * Inventory rebuild, Menu 4 (owner pick C, 15 Dec 2026): the receiving log. Every goods receipt into this branch, newest
 * first: when, who, which order and supplier, the lines with batch and expiry, and the delivery-order photos for the
 * people who may open them. Read only; filter by supplier and dates.
 */
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import ReceiptPhotoLinks from '@/components/inventory/ReceiptPhotoLinks.vue';
import ReceivingCounts from '@/components/inventory/ReceivingCounts.vue';
import type { ReceivingCountsData } from '@/components/inventory/ReceivingCounts.vue';
import { DateField } from '@/components/ui/date-field';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';

type LogRow = {
    publicId: string;
    orderNumber: string;
    supplier: string;
    deliveryReference: string | null;
    receivedAt: string;
    receivedBy: string;
    lines: {
        name: string;
        sku: string;
        batch: string | null;
        expiry: string | null;
        quantity: string;
        unit: string;
    }[];
    photos: string[];
};

const props = defineProps<{
    log: {
        rows: LogRow[];
        page: number;
        lastPage: number;
        total: number;
        filters: {
            supplier: string | null;
            from: string | null;
            to: string | null;
        };
        suppliers: { value: string; label: string }[];
    };
    counts: ReceivingCountsData;
}>();

const supplier = ref(props.log.filters.supplier ?? '');
const from = ref(props.log.filters.from);
const to = ref(props.log.filters.to);
const visit = (page = 1) =>
    router.get(
        '/inventory/receiving-log',
        {
            supplier: supplier.value || undefined,
            from: from.value || undefined,
            to: to.value || undefined,
            page,
        },
        { preserveScroll: true },
    );
const clear = () => {
    supplier.value = '';
    from.value = null;
    to.value = null;
    visit();
};
</script>

<template>
    <Head title="Receiving log" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="PO receiving"> </PageHeader>
        <InventoryHubTabs hub="receiving" current="log" />
        <ReceivingCounts :counts="counts" />

        <form
            class="grid gap-3 rounded-2xl bg-card p-4 shadow-card sm:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end"
            data-testid="receiving-log-filters"
            @submit.prevent="visit()"
        >
            <label class="grid gap-1.5 text-[13px] font-medium"
                >Supplier
                <select
                    v-model="supplier"
                    class="h-9 min-w-0 rounded-full border border-input bg-field-fill px-3 text-sm text-foreground max-sm:h-11 dark:bg-field-fill/30"
                >
                    <option value="">Every supplier</option>
                    <option
                        v-for="option in log.suppliers"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </label>
            <label class="grid gap-1.5 text-[13px] font-medium"
                >From<DateField v-model="from" calendar-label="From date"
            /></label>
            <label class="grid gap-1.5 text-[13px] font-medium"
                >To<DateField v-model="to" calendar-label="To date"
            /></label>
            <div class="flex gap-2">
                <button
                    type="submit"
                    class="inline-flex min-h-9 items-center rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 max-sm:min-h-11"
                >
                    Show
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-9 items-center rounded-full px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 max-sm:min-h-11"
                    @click="clear"
                >
                    Clear
                </button>
            </div>
        </form>

        <section
            class="min-w-0 rounded-2xl bg-card p-2 shadow-card"
            aria-label="Receiving log"
        >
            <p class="px-3 pt-2 text-[13px] text-muted-foreground">
                {{ log.total }} {{ log.total === 1 ? 'receipt' : 'receipts' }}
            </p>
            <p
                v-if="log.rows.length === 0"
                class="px-3 py-6 text-center text-sm text-muted-foreground"
                data-testid="receiving-log-empty"
            >
                No deliveries received for these filters yet.
            </p>
            <article
                v-for="row in log.rows"
                :key="row.publicId"
                class="min-w-0 space-y-1.5 border-b border-border/60 px-3 py-3 last:border-0"
                data-testid="receiving-log-row"
            >
                <p class="text-[14px] font-semibold wrap-anywhere">
                    {{ row.orderNumber }} · {{ row.supplier }}
                </p>
                <p class="text-[13px] text-muted-foreground">
                    {{ row.receivedAt }} · Received by {{ row.receivedBy }}
                    <template v-if="row.deliveryReference"
                        >· Delivery note {{ row.deliveryReference }}</template
                    >
                </p>
                <ul class="grid gap-0.5 text-[13px]">
                    <li
                        v-for="(line, index) in row.lines"
                        :key="index"
                        class="wrap-anywhere"
                    >
                        {{ line.name }} ({{ line.sku }}) ·
                        <span class="tabular-nums"
                            >{{ line.quantity }} {{ line.unit }}</span
                        >
                        <span class="text-muted-foreground">
                            <template v-if="line.batch">
                                · Batch {{ line.batch }}</template
                            >
                            <template v-if="line.expiry">
                                · Expires {{ line.expiry }}</template
                            >
                        </span>
                    </li>
                </ul>
                <ReceiptPhotoLinks :photos="row.photos" />
            </article>
            <CompactPagination
                v-if="log.lastPage > 1"
                class="px-3 pt-3"
                :current-page="log.page"
                :last-page="log.lastPage"
                @change="visit"
            />
        </section>
    </main>
</template>
