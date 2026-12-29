<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, Info, Search } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryReferenceDataPanel from '@/components/inventory/InventoryReferenceDataPanel.vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import LiveStockTable from '@/components/inventory/LiveStockTable.vue';
import type {
    StockGroup,
    StockPlace,
} from '@/components/inventory/LiveStockTable.vue';
import MyDifferenceReports from '@/components/inventory/MyDifferenceReports.vue';
import type { MyDifferenceReport } from '@/components/inventory/MyDifferenceReports.vue';
import ReportDifferenceSheet from '@/components/inventory/ReportDifferenceSheet.vue';
import type {
    DifferenceState,
    DifferenceTarget,
} from '@/components/inventory/ReportDifferenceSheet.vue';
import ScanInput from '@/components/inventory/ScanInput.vue';
import ShelfView from '@/components/inventory/ShelfView.vue';
import StockListBoard from '@/components/inventory/StockListBoard.vue';
import type { StockList } from '@/components/inventory/StockListBoard.vue';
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
    // Stock tab only: one entry per medicine, and the places whose stock the person may see.
    groups?: StockGroup[];
    places?: StockPlace[];
    total: number;
    currentPage: number;
    lastPage: number;
};

const props = defineProps<{
    inventory: InventoryDirectory;
    // Owner, 18 Dec 2026 (3:39pm): the prototype's Stock list, on /inventory only.
    stockList?: StockList | null;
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
        canImportOpening: boolean;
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
    // Menu 8 (owner, 15 Dec 2026): /inventory/setup shows only the setup steps.
    setupPage?: boolean;
    // CSV downloads, first batch (owner, 15 Dec 2026).
    canDownload?: { activity: boolean; stock: boolean };
    errors?: Record<string, unknown>;
}>();
const canReport = computed(() => props.differences?.canReport === true);
const board = computed(
    () =>
        props.stockList != null &&
        props.inventory.tab === 'stock' &&
        props.setupPage !== true,
);
// Stock adjustment opens the type chooser, which offers only what this person may do.
const canAdjust = computed(() =>
    [
        'count',
        'writeOff',
        'recordUsage',
        'createRequests',
        'receiveTransfers',
    ].some((key) => props.operations.permissions[key] === true),
);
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
// Owner, 8 Dec 2026 (page 44, layout C) had one row of section pills here (Stock, Batches and expiry, Movements and the
// forms stacked below the list). Each moved to its own page: Transfers to
// Stock movement (Menu 2), Receive and order to PO receiving (Menu 4), Movements to Activity (Menu 7) and Setup to the
// Setup menu (Menu 8, /inventory/setup), which shows only the setup steps of this page.
const openingHash = typeof window === 'undefined' ? '' : window.location.hash;

// An old link to a stock request on this page opens it on Transfer stock.
if (
    openingHash === '#store-request' ||
    openingHash.startsWith('#stock-request-')
) {
    router.visit(`/inventory/transfers${openingHash}`, { replace: true });
}

const onSetup = computed(() => props.setupPage === true);
const section = computed(() => (onSetup.value ? 'setup' : 'list'));
// Live stock's Move opens the stock request form (Transfers), the way staff move stock between places today.
// Shelf view (Menu 1, owner pick A): the same loaded batches as a card per place.
const stockView = ref<'list' | 'shelf'>('list');
function startMove(group: StockGroup): void {
    router.visit(
        `/inventory/transfers?medicine=${encodeURIComponent(group.skuCode)}`,
    );
}
function holdLabel(row: Record<string, unknown>): string {
    return row.holdReason ||
        row.held === true ||
        String(row.availabilityStatus).toLowerCase() === 'held'
        ? formatInventoryHoldLabel(
              formatInventoryReason(
                  row.holdReason as string | null | undefined,
              ),
          )
        : String(row.availabilityStatus);
}
function startStoreRequest(): void {
    router.visit('/inventory/transfers#store-request');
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

// Inventory rebuild, Menu 1: the stock list shows each medicine's batches inside its row, so Batches has no tab.
// Menu 7 (owner, 15 Dec 2026): Movements left the Stock page for its own menu, Activity (/inventory/activity).
const onActivity = computed(() => props.inventory.tab === 'movements');
const canDownload = computed(() => props.canDownload);
// Owner pick A (24 Dec 2026, "kemaskan balik filter"): on Records, location, batch and dates sit in one Filters pop-up,
// and the ones in use show as chips that each clear on their own.
const filtersOpen = ref(false);
const shortDate = (iso: string): string =>
    new Date(`${iso}T00:00:00`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
const recordChips = computed(() => {
    const f = props.inventory.filters;
    const chips: { key: string; label: string }[] = [];

    if (f.location) {
        chips.push({
            key: 'location',
            label:
                locationOptions.value.find((o) => o.value === f.location)
                    ?.label ?? 'One location',
        });
    }

    if (f.batch) {
        chips.push({ key: 'batch', label: `Batch ${f.batch}` });
    }

    if (f.dateFrom || f.dateTo) {
        chips.push({
            key: 'dates',
            label: `${f.dateFrom ? shortDate(f.dateFrom) : 'Any date'} to ${f.dateTo ? shortDate(f.dateTo) : 'today'}`,
        });
    }

    return chips;
});
function clearChip(key: string): void {
    if (key === 'location') {
        location.value = '';
    } else if (key === 'batch') {
        batch.value = '';
    } else {
        dateFrom.value = '';
        dateTo.value = '';
    }

    applyFilters();
}

// The download uses the filters already applied on the page, so the file matches the list on screen.
function downloadHref(kind: 'activity' | 'stock'): string {
    const filters = props.inventory.filters;
    const query = new URLSearchParams();

    for (const [key, value] of [
        ['search', filters.search],
        ['location', filters.location],
        ['status', filters.status],
        ['batch', filters.batch],
        ...(kind === 'activity'
            ? [
                  ['movement_type', filters.movementType],
                  ['date_from', filters.dateFrom],
                  ['date_to', filters.dateTo],
              ]
            : []),
    ] as const) {
        if (value) {
            query.set(key, value);
        }
    }

    const text = query.toString();

    return `/inventory/${kind}/download${text ? `?${text}` : ''}`;
}

function startDownload(kind: 'activity' | 'stock'): void {
    window.location.assign(downloadHref(kind));
}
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
    { value: '', label: 'All types' },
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
        onActivity.value ? '/inventory/activity' : '/inventory',
        {
            tab: onActivity.value ? undefined : props.inventory.tab,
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
            batch: batch.value || undefined,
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
    <Head :title="onActivity ? 'Activity' : onSetup ? 'Setup' : 'Stock'" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <!-- Menu 7 (owner pick A, 15 Dec 2026): the movements table with a By column. -->
        <template v-if="onActivity">
            <PageHeader title="Reports" :description="inventory.branch" />
            <InventoryHubTabs hub="activity" current="history" />
        </template>
        <!-- Menu 8 (owner, 15 Dec 2026): Setup, the steps to add a medicine to stock, on its own menu. -->
        <template v-else-if="onSetup">
            <PageHeader
                title="Inventory"
                hide-branch
                :description="inventory.branch"
            >
            </PageHeader>
            <InventoryHubTabs hub="setup" current="add" />
        </template>
        <!-- Owner, 18 Dec 2026 (3:39pm): the Stock list as drawn in the prototype. -->
        <template v-else-if="board && stockList">
            <PageHeader title="Inventory" hide-branch />
            <StockListBoard
                :list="stockList"
                :can-take="operations.permissions.count === true"
                :can-adjust="canAdjust"
                :can-download="canDownload?.activity === true"
                :expected-branch-id="operations.expectedBranchId"
            >
                <template #tabs>
                    <InventoryHubTabs hub="stock" current="list" own-branch />
                </template>
            </StockListBoard>
        </template>
        <template v-else>
            <PageHeader
                title="Inventory"
                hide-branch
                :description="inventory.branch"
            >
                <template v-if="canDownload?.stock" #actions>
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 w-full rounded-full sm:w-auto lg:min-h-9"
                        data-testid="stock-download"
                        @click="startDownload('stock')"
                        >Download CSV</Button
                    >
                </template>
            </PageHeader>
            <InventoryHubTabs hub="stock" current="list" />
        </template>

        <!-- Owner, 8 Dec 2026 (page 44, layout C): one blue card holds the branch's counts, the main buttons and the
             store request reminder; the list below gets the full width. -->
        <section
            v-if="!onActivity && !onSetup && !board"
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
                <ActionLink
                    href="/inventory/receiving"
                    class="min-h-11 rounded-full px-5 lg:min-h-10"
                    >Receive delivery</ActionLink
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
            <!-- STK-60: the store request day reminder, inside KPJaya only. It goes away once the branch has sent. -->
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

        <div v-show="section === 'list' && !board" class="space-y-4">
            <form
                class="relative space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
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
                    <template v-if="onActivity">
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
                        <button
                            type="button"
                            class="inline-flex min-h-11 items-center rounded-full border border-primary/35 bg-card px-3.5 text-[13px] font-semibold text-primary hover:bg-primary/5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                            :aria-expanded="filtersOpen"
                            aria-controls="records-filters"
                            data-testid="records-filters-button"
                            @click="filtersOpen = !filtersOpen"
                        >
                            Filters<span
                                v-if="recordChips.length"
                                class="ml-1.5 rounded-full bg-primary px-1.5 py-px text-[11px] font-medium text-primary-foreground tabular-nums"
                                >{{ recordChips.length }}</span
                            >
                        </button>
                        <span class="flex-1" />
                        <Button
                            v-if="canDownload?.activity"
                            type="button"
                            variant="outline"
                            class="min-h-11 rounded-full px-3.5 text-[13px] font-semibold lg:min-h-9"
                            data-testid="activity-download"
                            @click="startDownload('activity')"
                            >Download CSV</Button
                        >
                    </template>
                    <div
                        id="records-filters"
                        :class="
                            onActivity
                                ? 'absolute top-[calc(100%+6px)] right-4 z-30 flex w-[340px] max-w-[calc(100vw-2rem)] flex-col gap-3 rounded-[14px] bg-card p-3.5 shadow-[0_12px_34px_rgba(0,0,0,0.16)] ring-1 ring-foreground/[0.06]'
                                : 'contents'
                        "
                        v-show="!onActivity || filtersOpen"
                        @keydown.esc="filtersOpen = false"
                    >
                        <div class="min-w-[12rem]">
                            <label
                                for="inventory-location"
                                :class="
                                    onActivity
                                        ? 'mb-1 block text-xs font-semibold'
                                        : 'sr-only'
                                "
                                >Location</label
                            >
                            <InventorySearchSelect
                                id="inventory-location"
                                v-model="location"
                                label="Inventory location"
                                :options="locationOptions"
                                kind="locations"
                                context="directory"
                                :expected-branch-id="
                                    operations.expectedBranchId
                                "
                                :show-label="false"
                                @update:model-value="applyFilters"
                            />
                        </div>
                        <div class="min-w-[11rem]">
                            <label
                                for="batch-search"
                                :class="
                                    onActivity
                                        ? 'mb-1 block text-xs font-semibold'
                                        : 'sr-only'
                                "
                                >Batch number</label
                            >
                            <Input
                                id="batch-search"
                                v-model="batch"
                                maxlength="100"
                                class="rounded-full"
                                placeholder="Batch number"
                            />
                        </div>
                        <template v-if="inventory.tab === 'movements'">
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
                                    @update:model-value="applyFilters"
                                />
                            </div>
                            <div class="flex justify-end gap-2">
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center rounded-full border border-border px-3.5 text-[13px] font-semibold hover:bg-muted lg:min-h-9"
                                    @click="
                                        location = '';
                                        batch = '';
                                        dateFrom = '';
                                        dateTo = '';
                                        filtersOpen = false;
                                        applyFilters();
                                    "
                                >
                                    Clear
                                </button>
                                <button
                                    type="submit"
                                    class="inline-flex min-h-11 items-center rounded-full bg-primary px-4 text-[13px] font-semibold text-primary-foreground hover:bg-primary/90 lg:min-h-9"
                                    @click="filtersOpen = false"
                                >
                                    Apply
                                </button>
                            </div>
                        </template>
                    </div>
                    <OperationalTabs
                        v-if="!onActivity"
                        :model-value="status"
                        :tabs="statusOptions"
                        label="Inventory status"
                        variant="segmented"
                        @update:model-value="chooseStatus"
                    />
                    <button type="submit" class="sr-only">Search</button>
                </div>
                <div
                    v-if="onActivity"
                    class="flex flex-wrap items-center justify-between gap-3"
                >
                    <p
                        class="inline-flex items-center gap-1.5 text-[13px] text-muted-foreground"
                        role="status"
                        data-testid="records-view-only"
                    >
                        <button
                            v-for="chip in recordChips"
                            :key="chip.key"
                            type="button"
                            class="inline-flex min-h-8 items-center gap-1 rounded-full bg-[#e8f0fe] px-2.5 text-xs font-semibold text-[#1a4fa0] hover:bg-[#dbe7fd] dark:bg-[#1a4fa0]/30 dark:text-[#9cc0ff]"
                            :aria-label="`Remove filter ${chip.label}`"
                            @click="clearChip(chip.key)"
                        >
                            {{ chip.label }} <span aria-hidden="true">✕</span>
                        </button>
                        <Eye class="size-4" aria-hidden="true" />
                        <template v-if="loading">Updating…</template>
                        <template v-else
                            >View only · {{ inventory.total }}
                            {{ inventory.total === 1 ? 'line' : 'lines' }},
                            {{ inventory.branch }}. Times are Malaysia
                            time.</template
                        >
                        <button
                            v-if="filtersActive"
                            type="button"
                            class="ml-1 inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                            :disabled="loading"
                            @click="clearFilters"
                        >
                            Clear all
                        </button>
                    </p>
                </div>
                <p
                    v-else
                    class="text-[13px] text-muted-foreground"
                    role="status"
                >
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
                        class="ml-1 inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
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

            <div
                v-if="inventory.tab === 'stock' && inventory.data.length > 0"
                class="flex flex-wrap items-center gap-3"
            >
                <OperationalTabs
                    v-model="stockView"
                    :tabs="[
                        { value: 'list', label: 'List' },
                        { value: 'shelf', label: 'Shelf view' },
                    ]"
                    label="Stock view"
                    variant="segmented"
                />
            </div>

            <EmptyState
                v-if="!loading && inventory.data.length === 0"
                title="No inventory records"
                :description="`No ${inventory.tab === 'movements' ? 'movement' : 'stock'} records are available for ${inventory.branch} with these filters.`"
            />

            <ShelfView
                v-else-if="inventory.tab === 'stock' && stockView === 'shelf'"
                :rows="inventory.data"
                :hold-label="holdLabel"
            />

            <LiveStockTable
                v-else-if="inventory.tab === 'stock'"
                :groups="inventory.groups ?? []"
                :rows="inventory.data"
                :places="inventory.places ?? []"
                :can="{
                    report: canReport,
                    count: operations.permissions.count === true,
                    writeOff: operations.permissions.writeOff === true,
                    recordUsage: operations.permissions.recordUsage === true,
                    move: operations.permissions.createRequests === true,
                    edit: referenceData.canManage,
                }"
                :hold-label="holdLabel"
                @report="
                    (row, trigger) => openReport(row as InventoryRow, trigger)
                "
                @move="startMove"
                @history="
                    (group) =>
                        router.get('/inventory/activity', {
                            search: group.skuCode,
                        })
                "
            />

            <OperationalTable
                v-else
                label="Stock Movements"
                :columns="8"
                min-width="0px"
                :loading="loading"
                class="max-lg:[&_table]:block max-lg:[&_tbody]:block [&_tbody_td]:px-2.5 [&_tbody_td]:py-2.5 max-lg:[&_td]:static! max-lg:[&_td]:flex max-lg:[&_td]:w-auto! max-lg:[&_td]:min-w-0! max-lg:[&_td]:basis-full max-lg:[&_td]:items-start max-lg:[&_td]:justify-between max-lg:[&_td]:gap-3 max-lg:[&_td]:px-0! max-lg:[&_td]:py-1.5! max-lg:[&_td]:text-left max-lg:[&_td]:shadow-none! max-lg:[&_td]:before:shrink-0 max-lg:[&_td]:before:text-xs max-lg:[&_td]:before:text-muted-foreground max-lg:[&_td]:before:content-[attr(data-label)] max-lg:[&_td:not([data-label])]:basis-auto! max-lg:[&_td[data-label]+td:not([data-label])]:ml-auto max-lg:[&_thead]:hidden [&_thead_th]:px-4 [&_thead_th]:py-3 [&_thead_th]:text-xs [&_thead_th]:font-medium [&_thead_th]:text-muted-foreground max-lg:[&_tr]:flex max-lg:[&_tr]:flex-wrap max-lg:[&_tr]:items-center max-lg:[&_tr]:px-4 max-lg:[&_tr]:py-2"
            >
                <template #head
                    ><tr>
                        <th scope="col">Date &amp; time</th>
                        <th scope="col">Branch</th>
                        <th scope="col">Product / SKU</th>
                        <th scope="col">Transaction</th>
                        <th scope="col">Reference</th>
                        <th scope="col" class="text-right">Qty</th>
                        <th scope="col" class="text-right">Balance</th>
                        <th scope="col">By</th>
                    </tr></template
                >
                <template #body>
                    <tr
                        v-for="(row, index) in inventory.data"
                        :key="`${row.occurredAt}-${row.skuCode}-${row.batchNumber}-${index}`"
                    >
                        <td
                            data-label="Date & time"
                            class="text-[13px] whitespace-nowrap"
                        >
                            {{ String(row.occurredAt).replace(/ \d{4},/, ',') }}
                        </td>
                        <td data-label="Branch" class="text-[13px]">
                            {{ inventory.branch }}
                        </td>
                        <td
                            data-label="Product / SKU"
                            class="max-w-60 break-words whitespace-normal"
                        >
                            <div
                                class="min-w-0 max-lg:text-right lg:max-w-[13rem]"
                            >
                                <span
                                    class="block truncate font-medium"
                                    :title="String(row.itemName)"
                                    >{{ itemParts(row).name }}</span
                                ><span
                                    class="block truncate text-xs text-muted-foreground"
                                    >{{ row.skuCode }} ·
                                    <span class="font-mono">{{
                                        row.batchNumber
                                    }}</span></span
                                ><span
                                    v-if="row.medicineName == null"
                                    class="block text-xs text-muted-foreground"
                                    >Not linked to a medicine</span
                                >
                            </div>
                        </td>
                        <td data-label="Transaction" class="whitespace-nowrap">
                            <StatusBadge
                                :status="String(row.type)"
                                :label="String(row.typeLabel)"
                            />
                        </td>
                        <td data-label="Reference" class="max-w-48">
                            <div
                                class="min-w-0 max-lg:text-right lg:max-w-[10rem]"
                            >
                                <Link
                                    v-if="row.referenceHref"
                                    :href="String(row.referenceHref)"
                                    class="block truncate font-semibold text-primary hover:underline"
                                    >{{ row.reference }}</Link
                                ><span v-else class="block truncate">{{
                                    row.reference
                                }}</span
                                ><span
                                    class="block truncate text-xs text-muted-foreground"
                                    :title="String(row.direction)"
                                    >{{ row.direction }}</span
                                >
                            </div>
                        </td>
                        <td
                            data-label="Qty"
                            class="text-right font-semibold whitespace-nowrap tabular-nums"
                        >
                            {{ row.quantityDisplay }} {{ row.stockUnit }}
                        </td>
                        <td
                            data-label="Balance"
                            class="text-right whitespace-nowrap tabular-nums"
                        >
                            {{ row.balance ?? '—' }}
                        </td>
                        <td data-label="By" class="max-w-28 break-words">
                            <div class="min-w-0 max-lg:text-right">
                                {{ row.by }}
                            </div>
                        </td>
                    </tr>
                </template>
            </OperationalTable>
            <p
                v-if="onActivity && inventory.data.length > 0"
                class="text-[13px] text-muted-foreground"
            >
                Balance is per product, after each line.
            </p>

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
    </main>
</template>
