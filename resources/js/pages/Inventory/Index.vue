<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Info, Search } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import DifferenceRowMenu from '@/components/inventory/DifferenceRowMenu.vue';
import InventoryHubLinks from '@/components/inventory/InventoryHubLinks.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryOperationsPanel from '@/components/inventory/InventoryOperationsPanel.vue';
import InventoryReferenceDataPanel from '@/components/inventory/InventoryReferenceDataPanel.vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import MyDifferenceReports from '@/components/inventory/MyDifferenceReports.vue';
import type { MyDifferenceReport } from '@/components/inventory/MyDifferenceReports.vue';
import ReportDifferenceSheet from '@/components/inventory/ReportDifferenceSheet.vue';
import type {
    DifferenceState,
    DifferenceTarget,
} from '@/components/inventory/ReportDifferenceSheet.vue';
import ScanInput from '@/components/inventory/ScanInput.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import { OperationalTabs } from '@/components/ui/tabs';
import {
    formatInventoryHoldLabel,
    formatInventoryReason,
} from '@/lib/inventory-picker';
import type { ScannedSku } from '@/lib/scan';
import { inventoryFilterError } from '@/types/inventory-operations';
import type {
    InventoryOperations,
    InventoryReceiptMemoryContext,
    StoreRequestDay,
} from '@/types/inventory-operations';

type InventoryRow = Record<
    string,
    string | boolean | null | undefined | DifferenceState
> & {
    held?: boolean;
    holdReason?: string | null;
    // STK-45: present only for P10 holders, on balances that can be reported.
    difference?: DifferenceState;
};
type InventoryDirectory = {
    tab: 'stock' | 'batches' | 'movements';
    branch: string;
    branchTimezone: string;
    filters: {
        search: string;
        location: string;
        status: string;
        movementType: string;
        dateFrom: string;
        dateTo: string;
        batch: string;
    };
    locations: Array<{ publicId: string; name: string; type: string }>;
    summary: {
        skusWithStock: number;
        totalBatches: number;
        expiredBatches: number;
    };
    data: InventoryRow[];
    total: number;
    currentPage: number;
    lastPage: number;
};

const props = defineProps<{
    inventory: InventoryDirectory;
    operations: InventoryOperations;
    receiptMemoryContext: InventoryReceiptMemoryContext;
    referenceData: {
        canManage: boolean;
        expectedBranchId: number;
        items: Array<{ publicId: string; code: string; genericName: string }>;
        skus: Array<{
            publicId: string;
            skuCode: string;
            inventoryItemId: number;
        }>;
        locations: Array<{ publicId: string; name: string; type: string }>;
        medicines: Array<{
            publicId: string;
            code: string;
            displayName: string;
        }>;
        branches: Array<{ id: number; name: string }>;
        canViewStockValue?: boolean;
        canFillCosts?: boolean;
        canViewMedicineSales?: boolean;
    };
    // STK-45: Report a difference and "My reports", for P10 holders only.
    differences?: {
        canReport: boolean;
        expectedBranchId?: number;
        myReports?: { rows: MyDifferenceReport[]; total: number };
    };
    // STK-60: the store's request day and the reminder (null without a store or the request permission).
    storeDay?: StoreRequestDay | null;
    // STK-47: the Central store link, for warehouse holders only.
    canViewCentralStore?: boolean;
    errors?: Record<string, unknown>;
}>();
const canReport = computed(() => props.differences?.canReport === true);
// STK-60: the reminder's button opens the stock request form in the panel below.
const operationsPanel = ref<InstanceType<
    typeof InventoryOperationsPanel
> | null>(null);
const reportTarget = ref<DifferenceTarget | null>(null);
let reportTrigger: HTMLElement | null = null;
const reportReturnQuery = computed(() => {
    const query: Record<string, string | number> = {
        tab: props.inventory.tab,
        page: props.inventory.currentPage,
    };
    const filters = props.inventory.filters;

    for (const [key, value] of [
        ['search', filters.search],
        ['location', filters.location],
        ['status', filters.status],
        ['batch', filters.batch],
    ] as const) {
        if (value) {
            query[key] = value;
        }
    }

    return query;
});
function openReport(row: InventoryRow, trigger: HTMLElement | null): void {
    if (!row.difference) {
        return;
    }

    reportTrigger = trigger;
    reportTarget.value = {
        medicine: String(row.medicineName ?? row.itemName),
        batch: String(row.batchNumber),
        expiry: String(row.expiryDate),
        location: String(row.location),
        quantity: String(row.quantity),
        unit: String(row.stockUnit),
        difference: row.difference,
    };
}
async function closeReport(): Promise<void> {
    reportTarget.value = null;
    await nextTick();
    reportTrigger?.focus();
}
const search = ref(props.inventory.filters.search);
const location = ref(props.inventory.filters.location);
const status = ref(props.inventory.filters.status);
const movementType = ref(props.inventory.filters.movementType);
const dateFrom = ref(props.inventory.filters.dateFrom);
const dateTo = ref(props.inventory.filters.dateTo);
const batch = ref(props.inventory.filters.batch);
const loading = ref(false);
// Owner, 8 Dec 2026 (page 44, layout C): one row of section pills. Stock, Batches and expiry and Movements are the
// server's list tabs; Receive and order, Transfers and Setup show the forms that were stacked below the list (v-show, so
// a half-filled form keeps its values).
type Section = 'list' | 'receive' | 'transfers' | 'setup';
const listTabs = ['stock', 'batches', 'movements'];
const openingHash = typeof window === 'undefined' ? '' : window.location.hash;
const section = ref<Section>(
    openingHash === '#store-request' ||
        openingHash.startsWith('#stock-request-')
        ? 'transfers'
        : 'list',
);
const sectionTabs = computed(() => [
    ...tabs,
    { value: 'receive', label: 'Receive and order' },
    { value: 'transfers', label: 'Transfers' },
    ...(props.referenceData.canManage
        ? [{ value: 'setup', label: 'Setup' }]
        : []),
]);
const sectionValue = computed(() =>
    section.value === 'list' ? props.inventory.tab : section.value,
);
function openSection(value: Section): void {
    section.value = value;
    void nextTick(() =>
        document
            .getElementById('stock-sections')
            ?.scrollIntoView({ behavior: 'smooth', block: 'start' }),
    );
}
function chooseSection(value: string): void {
    if (listTabs.includes(value)) {
        section.value = 'list';

        if (value !== props.inventory.tab) {
            changeTab(value);
        }

        return;
    }

    section.value = value as Section;
}
function startStoreRequest(): void {
    section.value = 'transfers';
    void nextTick(() => operationsPanel.value?.openStoreRequest());
}
const scanOpen = ref(false);
const filtersActive = computed(() =>
    [
        props.inventory.filters.search,
        props.inventory.filters.location,
        props.inventory.filters.status,
        props.inventory.filters.movementType,
        props.inventory.filters.dateFrom,
        props.inventory.filters.dateTo,
        props.inventory.filters.batch,
    ].some(Boolean),
);
function chooseStatus(value: string): void {
    status.value = value;
    applyFilters();
}
function scanned(sku: ScannedSku): void {
    search.value = sku.sku_code;
    scanOpen.value = false;
    applyFilters();
}
// Pinned right-hand cells (Count and the row menu): opaque so scrolled text never shows through, a soft left edge, and
// the row's hover colour kept so the pinned cells match their row.
// The item cell shows the name once and the SKU, strength and form on one small line. The stored item text reads
// "generic · name · strength · form"; anything that does not fit that shape is shown as stored.
function itemParts(row: InventoryRow): { name: string; detail: string } {
    const parts = String(row.itemName ?? '').split(' · ');
    const sku = String(row.skuCode ?? '');

    if (parts.length >= 4) {
        return {
            name: String(row.medicineName ?? parts[1]),
            detail: [sku, parts[2], parts[3]].filter(Boolean).join(' · '),
        };
    }

    return {
        name: String(row.medicineName ?? row.itemName ?? ''),
        detail: sku,
    };
}
const pinHeadMenu = 'sticky right-0 z-10 w-[76px] min-w-[76px] bg-card-quiet';
const pinHeadCount =
    'sticky z-10 w-[96px] min-w-[96px] bg-card-quiet shadow-[-8px_0_8px_-8px_rgba(0,0,0,0.18)]';
// Owner, 9 Dec 2026 (page 44): on hover the pinned cells match the row. --muted is see-through in light mode, so laid
// over the opaque card it gives the row's exact shade instead of a double grey.
const pinCellMenu =
    'sticky right-0 z-10 w-[76px] min-w-[76px] bg-card text-right group-hover/row:bg-[linear-gradient(var(--muted),var(--muted))]';
const pinCellCount =
    'sticky z-10 w-[96px] min-w-[96px] bg-card text-right shadow-[-8px_0_8px_-8px_rgba(0,0,0,0.18)] group-hover/row:bg-[linear-gradient(var(--muted),var(--muted))]';
const filterError = computed(() => inventoryFilterError(props.errors ?? {}));

watch(
    () => props.inventory.filters,
    (filters) => {
        search.value = filters.search;
        location.value = filters.location;
        status.value = filters.status;
        movementType.value = filters.movementType;
        dateFrom.value = filters.dateFrom;
        dateTo.value = filters.dateTo;
        batch.value = filters.batch;
    },
);

const tabs = [
    { value: 'stock', label: 'Stock' },
    { value: 'batches', label: 'Batches and expiry' },
    { value: 'movements', label: 'Movements' },
];
const locationOptions = computed(() => [
    { value: '', label: 'All branch locations' },
    ...props.inventory.locations.map((item) => ({
        value: item.publicId,
        label: `${item.name} · ${item.type}`,
    })),
]);
const statusOptions = [
    { value: '', label: 'All' },
    { value: 'active', label: 'Available' },
    { value: 'inactive', label: 'Unavailable' },
    { value: 'returns', label: 'Patient returns' },
];
const movementOptions = [
    { value: '', label: 'All movement types' },
    { value: 'opening_balance', label: 'Opening balance' },
    { value: 'transfer', label: 'Inventory transfer' },
    { value: 'dispense', label: 'Dispense' },
    { value: 'purchase_receipt', label: 'Purchase receipt' },
    { value: 'transfer_dispatch', label: 'Transfer dispatch' },
    { value: 'transfer_receipt', label: 'Transfer receipt' },
    { value: 'stocktake_gain', label: 'Stock count gain' },
    { value: 'stocktake_loss', label: 'Stock count loss' },
    { value: 'adjustment_in', label: 'Adjustment in' },
    { value: 'adjustment_out', label: 'Adjustment out' },
    { value: 'supplier_return', label: 'Supplier return' },
    { value: 'treatment_usage', label: 'Treatment room use' },
    { value: 'treatment_waste', label: 'Treatment room waste' },
    { value: 'dispensary_return', label: 'Patient return' },
];

const visit = (overrides: Record<string, string | number> = {}) => {
    router.get(
        '/inventory',
        {
            tab: props.inventory.tab,
            search: search.value || undefined,
            location: location.value || undefined,
            status:
                props.inventory.tab === 'movements'
                    ? undefined
                    : status.value || undefined,
            movement_type:
                props.inventory.tab === 'movements'
                    ? movementType.value || undefined
                    : undefined,
            date_from:
                props.inventory.tab === 'movements'
                    ? dateFrom.value || undefined
                    : undefined,
            date_to:
                props.inventory.tab === 'movements'
                    ? dateTo.value || undefined
                    : undefined,
            batch:
                props.inventory.tab === 'stock'
                    ? undefined
                    : batch.value || undefined,
            ...overrides,
        },
        {
            preserveState: true,
            replace: true,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        },
    );
};
const changeTab = (tab: string) => visit({ tab, page: 1 });
const applyFilters = () => visit({ page: 1 });
const clearFilters = () => {
    search.value = '';
    location.value = '';
    status.value = '';
    movementType.value = '';
    dateFrom.value = '';
    dateTo.value = '';
    batch.value = '';
    visit({ page: 1 });
};
</script>

<template>
    <Head title="Stock" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Stock" :description="inventory.branch">
            <template #actions>
                <InventoryHubLinks current="stock" />
            </template>
        </PageHeader>
        <InventoryHubTabs hub="stock" current="list" />

        <!-- Owner, 8 Dec 2026 (page 44, layout C): one blue card holds the branch's counts, the main buttons and the
             store request reminder; the list below gets the full width. -->
        <section
            class="grid gap-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Stock summary"
            data-testid="stock-hero"
        >
            <div class="grid grid-cols-3 gap-2 sm:gap-3">
                <div class="rounded-xl bg-card/70 px-3 py-2.5">
                    <p class="text-xl font-semibold tabular-nums sm:text-2xl">
                        {{ inventory.summary.skusWithStock }}
                    </p>
                    <p class="text-xs text-muted-foreground">SKUs with stock</p>
                </div>
                <div class="rounded-xl bg-card/70 px-3 py-2.5">
                    <p class="text-xl font-semibold tabular-nums sm:text-2xl">
                        {{ inventory.summary.totalBatches }}
                    </p>
                    <p class="text-xs text-muted-foreground">Batches</p>
                </div>
                <div
                    class="rounded-xl px-3 py-2.5"
                    :class="
                        inventory.summary.expiredBatches > 0
                            ? 'bg-amber-500/15'
                            : 'bg-card/70'
                    "
                >
                    <p class="text-xl font-semibold tabular-nums sm:text-2xl">
                        {{ inventory.summary.expiredBatches }}
                    </p>
                    <p class="text-xs text-muted-foreground">Expired batches</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 lg:justify-end">
                <Button
                    type="button"
                    class="min-h-11 rounded-full px-5 lg:min-h-10"
                    @click="openSection('receive')"
                    >Receive delivery</Button
                >
                <Button
                    type="button"
                    variant="secondary"
                    class="min-h-11 rounded-full border-0 bg-card/70 px-4 hover:bg-card lg:min-h-10"
                    :aria-expanded="scanOpen"
                    @click="scanOpen = !scanOpen"
                    >Scan barcode</Button
                >
                <ActionLink
                    href="/inventory/counts"
                    variant="secondary"
                    class="min-h-11 rounded-full border-0 bg-card/70 px-4 hover:bg-card lg:min-h-10"
                    >Count stock</ActionLink
                >
            </div>
            <!-- STK-60: the store request day reminder, inside KPOne only. It goes away once the branch has sent. -->
            <div
                v-if="storeDay?.reminder"
                role="status"
                class="flex flex-wrap items-center gap-3 rounded-xl bg-card/70 px-3 py-2 text-[13px] lg:col-span-2"
                data-testid="store-request-reminder"
            >
                <Info class="size-4 shrink-0 text-info" aria-hidden="true" />
                <span class="min-w-0 flex-1">{{
                    storeDay.reminder.message
                }}</span>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="min-h-11 rounded-full lg:min-h-9"
                    @click="startStoreRequest"
                    >Start a store request</Button
                >
            </div>
        </section>
        <div
            v-if="scanOpen"
            class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
        >
            <ScanInput
                context="search"
                refocus-key="inventory-hub"
                @found="scanned"
            />
        </div>

        <OperationalTabs
            id="stock-sections"
            :model-value="sectionValue"
            :tabs="sectionTabs"
            label="Stock sections"
            variant="pill"
            @update:model-value="chooseSection"
        />

        <div v-show="section === 'list'" class="space-y-4">
            <form
                class="space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                aria-label="Inventory filters"
                @submit.prevent="applyFilters"
            >
                <div class="flex flex-wrap items-end gap-3">
                    <div class="relative min-w-[14rem] flex-1">
                        <label for="inventory-search" class="sr-only"
                            >Search</label
                        >
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            id="inventory-search"
                            v-model="search"
                            type="search"
                            maxlength="100"
                            class="rounded-full pl-10"
                            placeholder="Search medicine or SKU"
                        />
                    </div>
                    <div class="min-w-[12rem]">
                        <label for="inventory-location" class="sr-only"
                            >Location</label
                        >
                        <InventorySearchSelect
                            id="inventory-location"
                            v-model="location"
                            label="Inventory location"
                            :options="locationOptions"
                            kind="locations"
                            context="directory"
                            :expected-branch-id="operations.expectedBranchId"
                            :show-label="false"
                            @update:model-value="applyFilters"
                        />
                    </div>
                    <div v-if="inventory.tab !== 'stock'" class="min-w-[11rem]">
                        <label for="batch-search" class="sr-only">Batch</label>
                        <Input
                            id="batch-search"
                            v-model="batch"
                            maxlength="100"
                            class="rounded-full"
                            placeholder="Batch number"
                        />
                    </div>
                    <template v-if="inventory.tab === 'movements'">
                        <div class="min-w-[12rem]">
                            <label for="movement-type" class="sr-only"
                                >Movement type</label
                            >
                            <OperationalSelect
                                id="movement-type"
                                v-model="movementType"
                                label="Movement type"
                                :options="movementOptions"
                                @update:model-value="applyFilters"
                            />
                        </div>
                        <div class="space-y-1">
                            <label
                                for="movement-date-from"
                                class="text-xs text-muted-foreground"
                                >From</label
                            >
                            <DateField
                                id="movement-date-from"
                                v-model="dateFrom"
                                :max="dateTo || undefined"
                                :echo="false"
                                @update:model-value="applyFilters"
                            />
                        </div>
                        <div class="space-y-1">
                            <label
                                for="movement-date-to"
                                class="text-xs text-muted-foreground"
                                >To</label
                            >
                            <DateField
                                id="movement-date-to"
                                v-model="dateTo"
                                :min="dateFrom || undefined"
                                :echo="false"
                                @update:model-value="applyFilters"
                            />
                        </div>
                    </template>
                    <OperationalTabs
                        v-else
                        :model-value="status"
                        :tabs="statusOptions"
                        label="Inventory status"
                        variant="segmented"
                        @update:model-value="chooseStatus"
                    />
                    <button type="submit" class="sr-only">Search</button>
                </div>
                <p class="text-[13px] text-muted-foreground" role="status">
                    <template v-if="loading">Updating…</template>
                    <template v-else>
                        Showing {{ inventory.total }}
                        {{ inventory.total === 1 ? 'record' : 'records' }} at
                        {{ inventory.branch }}.
                        <span class="block sm:inline"
                            >Times are Malaysia time.</span
                        >
                        <span
                            v-if="inventory.tab === 'movements'"
                            class="block sm:inline"
                            >Movement records are read-only.</span
                        >
                    </template>
                    <button
                        v-if="filtersActive"
                        type="button"
                        class="ml-1 font-medium text-primary hover:underline"
                        :disabled="loading"
                        @click="clearFilters"
                    >
                        Clear all
                    </button>
                </p>
            </form>
            <ErrorState
                v-if="filterError"
                title="Inventory filters need attention"
                :message="filterError"
            />

            <MyDifferenceReports
                v-if="
                    canReport &&
                    inventory.tab === 'stock' &&
                    differences?.myReports
                "
                :reports="differences.myReports"
            />

            <EmptyState
                v-if="!loading && inventory.data.length === 0"
                title="No inventory records"
                :description="`No ${inventory.tab === 'movements' ? 'movement' : 'stock'} records are available for ${inventory.branch} with these filters.`"
            />

            <OperationalTable
                v-else-if="inventory.tab === 'stock'"
                label="Stock Overview"
                :columns="canReport ? 8 : 7"
                min-width="0px"
                :loading="loading"
                class="max-lg:[&_table]:block max-lg:[&_tbody]:block [&_tbody_td]:px-3 [&_tbody_td]:py-3 max-lg:[&_td]:static! max-lg:[&_td]:flex max-lg:[&_td]:w-auto! max-lg:[&_td]:min-w-0! max-lg:[&_td]:basis-full max-lg:[&_td]:items-start max-lg:[&_td]:justify-between max-lg:[&_td]:gap-3 max-lg:[&_td]:px-0! max-lg:[&_td]:py-1.5! max-lg:[&_td]:text-left max-lg:[&_td]:shadow-none! max-lg:[&_td]:before:shrink-0 max-lg:[&_td]:before:text-xs max-lg:[&_td]:before:text-muted-foreground max-lg:[&_td]:before:content-[attr(data-label)] max-lg:[&_td:not([data-label])]:basis-auto! max-lg:[&_td[data-label]+td:not([data-label])]:ml-auto max-lg:[&_thead]:hidden [&_thead_th]:px-3 [&_thead_th]:py-3 [&_thead_th]:text-xs [&_thead_th]:font-medium [&_thead_th]:text-muted-foreground max-lg:[&_tr]:flex max-lg:[&_tr]:flex-wrap max-lg:[&_tr]:items-center max-lg:[&_tr]:px-4 max-lg:[&_tr]:py-2"
            >
                <template #head
                    ><tr>
                        <th scope="col" class="w-[30%]">Medicine</th>
                        <th scope="col" class="w-[20%]">Location</th>
                        <th scope="col" class="w-[16%]">Batch</th>
                        <th scope="col">Expiry</th>
                        <th scope="col" class="text-right">Quantity</th>
                        <th scope="col">Status</th>
                        <th
                            scope="col"
                            :class="[
                                pinHeadCount,
                                canReport ? 'right-[76px]' : 'right-0',
                            ]"
                        >
                            <span class="sr-only">Count</span>
                        </th>
                        <th v-if="canReport" scope="col" :class="pinHeadMenu">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr></template
                >
                <template #body>
                    <tr
                        v-for="(row, index) in inventory.data"
                        class="group/row"
                        :key="`${row.skuCode}-${row.location}-${row.batchNumber}-${index}`"
                    >
                        <!-- Owner, 8 Dec 2026 (page 44): at most two short lines a row on a desktop; long words end in "…"
                         with the full text on hover. -->
                        <td
                            data-label="Medicine"
                            class="max-w-0 max-lg:max-w-none"
                        >
                            <div class="min-w-0 max-lg:text-right">
                                <span
                                    class="block truncate font-medium max-lg:whitespace-normal"
                                    :title="String(row.itemName)"
                                    >{{ itemParts(row).name }}</span
                                ><span
                                    class="block truncate text-xs text-muted-foreground max-lg:whitespace-normal"
                                    >{{ itemParts(row).detail
                                    }}{{
                                        row.medicineName == null
                                            ? ' · Not linked to a medicine'
                                            : ''
                                    }}</span
                                >
                            </div>
                        </td>
                        <td
                            data-label="Location"
                            class="max-w-0 max-lg:max-w-none"
                        >
                            <span
                                class="block truncate max-lg:text-right max-lg:whitespace-normal"
                                :title="`${row.location} · ${row.locationType}`"
                                >{{ row.location }}</span
                            >
                        </td>
                        <td
                            data-label="Batch"
                            class="max-w-0 font-mono text-xs max-lg:max-w-none"
                        >
                            <span
                                class="block truncate max-lg:text-right max-lg:whitespace-normal"
                                :title="String(row.batchNumber)"
                                >{{ row.batchNumber }}</span
                            >
                        </td>
                        <td
                            data-label="Expiry"
                            class="text-[13px] whitespace-nowrap"
                        >
                            {{ row.expiryDate }}
                        </td>
                        <td
                            data-label="Quantity"
                            class="text-right font-semibold whitespace-nowrap tabular-nums"
                        >
                            <div class="min-w-0 max-lg:text-right">
                                {{ row.quantity }} {{ row.stockUnit }}
                            </div>
                        </td>
                        <td data-label="Status">
                            <div
                                class="flex min-w-0 flex-wrap gap-1 max-lg:justify-end"
                            >
                                <StatusBadge
                                    class="max-w-full whitespace-nowrap! max-lg:whitespace-normal!"
                                    :status="
                                        row.available ? 'available' : 'inactive'
                                    "
                                    :label="
                                        row.holdReason ||
                                        row.held === true ||
                                        String(
                                            row.availabilityStatus,
                                        ).toLowerCase() === 'held'
                                            ? formatInventoryHoldLabel(
                                                  formatInventoryReason(
                                                      row.holdReason,
                                                  ),
                                              )
                                            : String(row.availabilityStatus)
                                    "
                                />
                                <StatusBadge
                                    v-if="row.difference?.openCount"
                                    status="count_open"
                                    label="Count open"
                                    tone="neutral"
                                    dot
                                />
                            </div>
                        </td>
                        <td
                            :class="[
                                pinCellCount,
                                canReport ? 'right-[76px]' : 'right-0',
                            ]"
                        >
                            <ActionLink
                                :href="`/inventory/counts?q=${encodeURIComponent(String(row.skuCode))}`"
                                variant="secondary"
                                class="min-h-9 rounded-full border-0 bg-muted px-3 hover:bg-accent max-lg:min-h-11"
                                :aria-label="`Count ${row.itemName}`"
                                >Count</ActionLink
                            >
                        </td>
                        <td v-if="canReport" :class="pinCellMenu">
                            <DifferenceRowMenu
                                v-if="row.difference"
                                :difference="row.difference"
                                :label="
                                    String(row.medicineName ?? row.itemName)
                                "
                                @report="(trigger) => openReport(row, trigger)"
                            />
                        </td>
                    </tr>
                </template>
            </OperationalTable>

            <OperationalTable
                v-else-if="inventory.tab === 'batches'"
                label="Batch & Expiry"
                :columns="5"
                min-width="0px"
                :loading="loading"
                class="max-lg:[&_table]:block max-lg:[&_tbody]:block [&_tbody_td]:px-4 [&_tbody_td]:py-3 max-lg:[&_td]:static! max-lg:[&_td]:flex max-lg:[&_td]:w-auto! max-lg:[&_td]:min-w-0! max-lg:[&_td]:basis-full max-lg:[&_td]:items-start max-lg:[&_td]:justify-between max-lg:[&_td]:gap-3 max-lg:[&_td]:px-0! max-lg:[&_td]:py-1.5! max-lg:[&_td]:text-left max-lg:[&_td]:shadow-none! max-lg:[&_td]:before:shrink-0 max-lg:[&_td]:before:text-xs max-lg:[&_td]:before:text-muted-foreground max-lg:[&_td]:before:content-[attr(data-label)] max-lg:[&_td:not([data-label])]:basis-auto! max-lg:[&_td[data-label]+td:not([data-label])]:ml-auto max-lg:[&_thead]:hidden [&_thead_th]:px-4 [&_thead_th]:py-3 [&_thead_th]:text-xs [&_thead_th]:font-medium [&_thead_th]:text-muted-foreground max-lg:[&_tr]:flex max-lg:[&_tr]:flex-wrap max-lg:[&_tr]:items-center max-lg:[&_tr]:px-4 max-lg:[&_tr]:py-2"
            >
                <template #head
                    ><tr>
                        <th scope="col">SKU / Item</th>
                        <th scope="col">Batch</th>
                        <th scope="col">Dates</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-right">Quantity</th>
                    </tr></template
                >
                <template #body>
                    <tr
                        v-for="(row, index) in inventory.data"
                        :key="`${row.skuCode}-${row.location}-${row.batchNumber}-${index}`"
                    >
                        <td
                            data-label="SKU / Item"
                            class="max-w-64 break-words whitespace-normal"
                        >
                            <div class="min-w-0 max-lg:text-right">
                                <span
                                    class="block font-medium"
                                    :title="String(row.itemName)"
                                    >{{ itemParts(row).name }}</span
                                ><span
                                    class="block text-xs text-muted-foreground"
                                    >{{ itemParts(row).detail }}</span
                                ><span
                                    v-if="row.medicineName == null"
                                    class="block text-xs text-muted-foreground"
                                    >Not linked to a medicine</span
                                >
                            </div>
                        </td>
                        <td
                            data-label="Batch"
                            class="max-w-56 break-words whitespace-normal"
                            :title="String(row.batchNumber)"
                        >
                            <div class="min-w-0 max-lg:text-right">
                                <span class="block font-mono text-xs">{{
                                    row.batchNumber
                                }}</span
                                ><span
                                    class="block text-xs text-muted-foreground"
                                    :title="String(row.location)"
                                    >{{ row.location }}</span
                                >
                            </div>
                        </td>
                        <td
                            data-label="Dates"
                            class="text-xs whitespace-nowrap"
                        >
                            <div class="min-w-0 max-lg:text-right">
                                <span class="block text-muted-foreground"
                                    >Received
                                    {{ row.receivedDate ?? '—' }}</span
                                ><span class="block"
                                    >Expiry {{ row.expiryDate }}</span
                                >
                            </div>
                        </td>
                        <td data-label="Status">
                            <div class="min-w-0 max-lg:text-right">
                                <StatusBadge
                                    :status="
                                        String(row.expiryStatus).toLowerCase()
                                    "
                                    :label="String(row.expiryStatus)"
                                    :tone="
                                        row.expiryStatus === 'Expired'
                                            ? 'danger'
                                            : 'success'
                                    "
                                />
                                <StatusBadge
                                    class="mt-1"
                                    :status="
                                        String(row.batchStatus).toLowerCase()
                                    "
                                    :label="
                                        row.holdReason ||
                                        row.held === true ||
                                        String(
                                            row.batchStatus,
                                        ).toLowerCase() === 'held'
                                            ? formatInventoryHoldLabel(
                                                  formatInventoryReason(
                                                      row.holdReason,
                                                  ),
                                              )
                                            : String(row.batchStatus)
                                    "
                                />
                            </div>
                        </td>
                        <td
                            data-label="Quantity"
                            class="text-right font-semibold whitespace-nowrap tabular-nums"
                        >
                            <div class="min-w-0 max-lg:text-right">
                                {{ row.quantity }} {{ row.stockUnit }}
                            </div>
                        </td>
                    </tr>
                </template>
            </OperationalTable>

            <OperationalTable
                v-else
                label="Stock Movements"
                :columns="5"
                min-width="0px"
                :loading="loading"
                class="max-lg:[&_table]:block max-lg:[&_tbody]:block [&_tbody_td]:px-4 [&_tbody_td]:py-3 max-lg:[&_td]:static! max-lg:[&_td]:flex max-lg:[&_td]:w-auto! max-lg:[&_td]:min-w-0! max-lg:[&_td]:basis-full max-lg:[&_td]:items-start max-lg:[&_td]:justify-between max-lg:[&_td]:gap-3 max-lg:[&_td]:px-0! max-lg:[&_td]:py-1.5! max-lg:[&_td]:text-left max-lg:[&_td]:shadow-none! max-lg:[&_td]:before:shrink-0 max-lg:[&_td]:before:text-xs max-lg:[&_td]:before:text-muted-foreground max-lg:[&_td]:before:content-[attr(data-label)] max-lg:[&_td:not([data-label])]:basis-auto! max-lg:[&_td[data-label]+td:not([data-label])]:ml-auto max-lg:[&_thead]:hidden [&_thead_th]:px-4 [&_thead_th]:py-3 [&_thead_th]:text-xs [&_thead_th]:font-medium [&_thead_th]:text-muted-foreground max-lg:[&_tr]:flex max-lg:[&_tr]:flex-wrap max-lg:[&_tr]:items-center max-lg:[&_tr]:px-4 max-lg:[&_tr]:py-2"
            >
                <template #head
                    ><tr>
                        <th scope="col">Date / Time</th>
                        <th scope="col">SKU / Item</th>
                        <th scope="col">Batch</th>
                        <th scope="col" class="text-right">Quantity</th>
                        <th scope="col">Reference</th>
                    </tr></template
                >
                <template #body>
                    <tr
                        v-for="(row, index) in inventory.data"
                        :key="`${row.occurredAt}-${row.skuCode}-${row.batchNumber}-${index}`"
                    >
                        <td
                            data-label="Date / Time"
                            class="text-xs whitespace-nowrap"
                        >
                            <div class="min-w-0 max-lg:text-right">
                                <span class="block text-[13px]">{{
                                    row.occurredAt
                                }}</span>
                                <StatusBadge
                                    class="mt-1"
                                    :status="String(row.type)"
                                    :label="String(row.typeLabel)"
                                />
                            </div>
                        </td>
                        <td
                            data-label="SKU / Item"
                            class="max-w-64 break-words whitespace-normal"
                        >
                            <div class="min-w-0 max-lg:text-right">
                                <span
                                    class="block font-medium"
                                    :title="String(row.itemName)"
                                    >{{ itemParts(row).name }}</span
                                ><span
                                    class="block text-xs text-muted-foreground"
                                    >{{ itemParts(row).detail }}</span
                                ><span
                                    v-if="row.medicineName == null"
                                    class="block text-xs text-muted-foreground"
                                    >Not linked to a medicine</span
                                >
                            </div>
                        </td>
                        <td
                            data-label="Batch"
                            class="max-w-44 break-words whitespace-normal"
                            :title="String(row.batchNumber)"
                        >
                            <div class="min-w-0 max-lg:text-right">
                                <span class="block font-mono text-xs">{{
                                    row.batchNumber
                                }}</span
                                ><span
                                    class="block text-xs text-muted-foreground"
                                    >{{ row.direction }}</span
                                >
                            </div>
                        </td>
                        <td
                            data-label="Quantity"
                            class="text-right font-semibold whitespace-nowrap tabular-nums"
                        >
                            <div class="min-w-0 max-lg:text-right">
                                {{ row.quantityDisplay }} {{ row.stockUnit }}
                            </div>
                        </td>
                        <td
                            data-label="Reference"
                            class="max-w-56 break-words whitespace-normal"
                        >
                            <div class="min-w-0 max-lg:text-right">
                                {{ row.reference }}
                            </div>
                        </td>
                    </tr>
                </template>
            </OperationalTable>

            <CompactPagination
                v-if="inventory.total > 0"
                :current-page="inventory.currentPage"
                :last-page="inventory.lastPage"
                :total="inventory.total"
                :disabled="loading"
                @change="(page) => visit({ page })"
            />

            <!-- CL3: beside the summary, filters and table from xl (rows 3 to 22 of the page grid); below xl it follows them. -->
        </div>

        <ReportDifferenceSheet
            v-if="canReport && differences?.expectedBranchId"
            :target="reportTarget"
            :expected-branch-id="differences.expectedBranchId"
            return-to="inventory"
            :return-query="reportReturnQuery"
            @closed="closeReport"
        />

        <div v-show="section === 'setup'">
            <InventoryReferenceDataPanel :reference-data="referenceData" />
        </div>

        <InventoryOperationsPanel
            v-show="section === 'receive' || section === 'transfers'"
            ref="operationsPanel"
            :section="section === 'transfers' ? 'transfers' : 'receive'"
            :operations="operations"
            :receipt-memory-context="receiptMemoryContext"
            :store-day="storeDay ?? null"
            :can-view-central-store="canViewCentralStore === true"
        />
    </main>
</template>
