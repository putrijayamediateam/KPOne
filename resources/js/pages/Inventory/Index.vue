<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, Info } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import DifferenceRowMenu from '@/components/inventory/DifferenceRowMenu.vue';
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

// STK-24: the controlled-drug register link shows only for its viewers (the server checks too).
const page = usePage();
const canViewControlledRegister = computed(() =>
    page.props.auth.permissions.includes(
        'inventory.controlled_register.view.branch',
    ),
);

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
// STK-44: the phone "Reports and checks" count includes the two links only their holders see.
const reportsCount = computed(
    () =>
        3 +
        (props.referenceData.canViewStockValue ? 1 : 0) +
        (props.referenceData.canFillCosts ? 1 : 0) +
        (props.referenceData.canViewMedicineSales ? 1 : 0),
);
// CL3 (demo layout): one row of group pills picks which row of task links shows; "Inventory" shows this page's own views.
type TaskGroup = 'views' | 'count' | 'orders' | 'reports';
const taskGroup = ref<TaskGroup>('views');
const taskGroups = computed<
    { key: TaskGroup; label: string; count?: number }[]
>(() => [
    { key: 'views', label: 'Inventory' },
    {
        key: 'count',
        label: 'Count and adjust',
        count: canViewControlledRegister.value ? 6 : 5,
    },
    { key: 'orders', label: 'Orders and suppliers', count: 7 },
    { key: 'reports', label: 'Reports and checks', count: reportsCount.value },
]);
const taskLinkClass =
    'min-h-9 rounded-full border-transparent px-3 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground max-lg:min-h-11';
// CL3: the side panel of helpful information can be hidden, as in the demo; it is open by default. From xl the page is
// two columns: everything in the first, the panel in the second beside the summary, filters and table.
const helpOpen = ref(true);
// Port to the demo (header actions): each pill opens a flow that already exists in KPOne.
const scanOpen = ref(false);
const reportHint = ref(false);
function scrollToId(id: string): void {
    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' });
}
function scanned(sku: ScannedSku): void {
    search.value = sku.sku_code;
    scanOpen.value = false;
    applyFilters();
}
async function showReportHint(): Promise<void> {
    reportHint.value = true;
    await nextTick();
    scrollToId('inventory-report-hint');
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
const pinCellMenu =
    'sticky right-0 z-10 w-[76px] min-w-[76px] bg-card text-right group-hover/row:bg-muted';
const pinCellCount =
    'sticky z-10 w-[96px] min-w-[96px] bg-card text-right shadow-[-8px_0_8px_-8px_rgba(0,0,0,0.18)] group-hover/row:bg-muted';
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
    { value: 'stock', label: 'Stock Overview' },
    { value: 'batches', label: 'Batch & Expiry' },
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
    { value: '', label: 'All statuses' },
    { value: 'active', label: 'Available' },
    { value: 'inactive', label: 'Unavailable' },
    { value: 'returns', label: 'Patient returns only' },
];
const movementOptions = [
    { value: '', label: 'All movement types' },
    { value: 'opening_balance', label: 'Opening Balance' },
    { value: 'transfer', label: 'Inventory Transfer' },
    { value: 'dispense', label: 'Dispense' },
    { value: 'purchase_receipt', label: 'Purchase Receipt' },
    { value: 'transfer_dispatch', label: 'Transfer Dispatch' },
    { value: 'transfer_receipt', label: 'Transfer Receipt' },
    { value: 'stocktake_gain', label: 'Stock Count Gain' },
    { value: 'stocktake_loss', label: 'Stock Count Loss' },
    { value: 'adjustment_in', label: 'Adjustment In' },
    { value: 'adjustment_out', label: 'Adjustment Out' },
    { value: 'supplier_return', label: 'Supplier Return' },
    { value: 'treatment_usage', label: 'Treatment Room Use' },
    { value: 'treatment_waste', label: 'Treatment Room Waste' },
    { value: 'dispensary_return', label: 'Patient Return' },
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
const currentTabLabel = computed(
    () => tabs.find((tab) => tab.value === props.inventory.tab)?.label ?? '',
);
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
    <Head title="Procurement & Inventory" />
    <main
        class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6 xl:[&>*]:col-start-1"
        :class="
            helpOpen
                ? 'xl:grid xl:grid-cols-[minmax(0,1fr)_300px] xl:gap-x-6'
                : ''
        "
    >
        <PageHeader
            title="Procurement & Inventory"
            :description="`Stock, batches and movement history for ${inventory.branch}.`"
            class="xl:col-span-2"
        >
            <template #actions>
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-9 rounded-full border-0 bg-muted px-4 hover:bg-accent max-lg:min-h-11"
                        @click="scrollToId('inventory-operations-title')"
                        >Receive delivery</Button
                    >
                    <Button
                        v-if="canReport"
                        type="button"
                        variant="secondary"
                        class="min-h-9 rounded-full border-0 bg-muted px-4 hover:bg-accent max-lg:min-h-11"
                        @click="showReportHint"
                        >Report a difference</Button
                    >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-9 rounded-full border-0 bg-muted px-4 hover:bg-accent max-lg:min-h-11"
                        :aria-expanded="scanOpen"
                        @click="scanOpen = !scanOpen"
                        >Scan barcode</Button
                    >
                    <ActionLink
                        href="/inventory/counts"
                        variant="default"
                        class="min-h-9 rounded-full px-4 max-lg:min-h-11"
                        >Stock count (governed)</ActionLink
                    >
                </div>
            </template>
        </PageHeader>
        <div
            v-if="scanOpen"
            class="rounded-xl bg-card p-4 shadow-card xl:col-span-2"
        >
            <ScanInput
                context="search"
                refocus-key="inventory-hub"
                @found="scanned"
            />
        </div>
        <p
            v-if="reportHint"
            id="inventory-report-hint"
            class="rounded-xl bg-info-wash px-4 py-2 text-[13px] text-info"
            role="status"
        >
            To report a difference, find the item below and open its row menu,
            then choose Report a difference.
        </p>

        <!-- STK-60: the store request day reminder, inside KPOne only. It goes away once the branch has sent. -->
        <div
            v-if="storeDay?.reminder"
            role="status"
            class="flex flex-wrap items-center gap-3 rounded-xl border border-info/25 bg-info-wash px-4 py-2.5 text-[13px]"
            data-testid="store-request-reminder"
        >
            <Info class="size-4 shrink-0 text-info" aria-hidden="true" />
            <span class="min-w-0 flex-1">{{ storeDay.reminder.message }}</span>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="min-h-11 lg:min-h-9"
                @click="operationsPanel?.openStoreRequest()"
                >Start a store request</Button
            >
        </div>

        <!-- CL3 (demo layout): group pills, then one row of links for the chosen group. Every link stays in the page
             (v-show), in the same order as before; the controlled register still shows only to its viewers. -->
        <nav aria-label="Inventory tasks" class="kp-control-group">
            <div class="w-full min-w-0 space-y-3">
                <div
                    role="group"
                    aria-label="Inventory task groups"
                    class="flex max-w-full flex-wrap gap-0.5 rounded-[20px] bg-muted p-0.5 sm:inline-flex sm:rounded-full"
                >
                    <button
                        v-for="group in taskGroups"
                        :key="group.key"
                        type="button"
                        :aria-pressed="taskGroup === group.key"
                        :aria-controls="`inventory-tasks-${group.key}`"
                        class="inline-flex min-h-8 shrink-0 cursor-pointer items-center gap-1.5 rounded-full px-4 text-[13.5px] whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11"
                        :class="
                            taskGroup === group.key
                                ? 'bg-card font-semibold text-foreground shadow-[inset_0_0_0_1.5px_currentColor,0_1px_2px_rgba(0,0,0,0.06),0_2px_8px_rgba(0,0,0,0.04)]'
                                : 'font-medium text-muted-foreground hover:text-foreground'
                        "
                        @click="taskGroup = group.key"
                    >
                        {{ group.label }}
                        <span
                            v-if="group.count !== undefined"
                            class="text-xs font-medium text-muted-foreground tabular-nums"
                            >{{ group.count }}</span
                        >
                    </button>
                </div>
                <div id="inventory-tasks-views" v-show="taskGroup === 'views'">
                    <div
                        role="tablist"
                        aria-label="Inventory views"
                        class="flex flex-wrap gap-x-5 border-b border-border"
                    >
                        <button
                            v-for="tab in tabs"
                            :key="tab.value"
                            type="button"
                            role="tab"
                            :aria-selected="inventory.tab === tab.value"
                            class="-mb-px min-h-11 border-b-2 px-0.5 text-[13.5px] whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10"
                            :class="
                                inventory.tab === tab.value
                                    ? 'border-foreground font-semibold text-foreground'
                                    : 'border-transparent font-medium text-muted-foreground hover:text-foreground'
                            "
                            @click="changeTab(tab.value)"
                        >
                            {{ tab.label }}
                        </button>
                    </div>
                </div>
                <div
                    id="inventory-tasks-count"
                    v-show="taskGroup === 'count'"
                    class="flex flex-wrap gap-1"
                >
                    <ActionLink
                        href="/inventory/counts"
                        variant="outline"
                        :class="taskLinkClass"
                        >Stock count (governed)</ActionLink
                    >
                    <ActionLink
                        href="/inventory/writeoffs"
                        variant="outline"
                        :class="taskLinkClass"
                        >Write-off (governed)</ActionLink
                    >
                    <ActionLink
                        href="/inventory/treatment-usage"
                        variant="outline"
                        :class="taskLinkClass"
                        >Treatment room usage</ActionLink
                    >
                    <ActionLink
                        href="/inventory/batch-holds"
                        variant="outline"
                        :class="taskLinkClass"
                        >Batch safety holds</ActionLink
                    >
                    <ActionLink
                        href="/inventory/recalls"
                        variant="outline"
                        :class="taskLinkClass"
                        >Recalls</ActionLink
                    >
                    <ActionLink
                        href="/inventory/controlled-register"
                        variant="outline"
                        v-if="canViewControlledRegister"
                        :class="taskLinkClass"
                        >Controlled register</ActionLink
                    >
                </div>
                <div
                    id="inventory-tasks-orders"
                    v-show="taskGroup === 'orders'"
                    class="flex flex-wrap gap-1"
                >
                    <ActionLink
                        href="/inventory/purchase-requests"
                        variant="outline"
                        :class="taskLinkClass"
                        >Purchase requests</ActionLink
                    >
                    <ActionLink
                        href="/inventory/reorder-suggestions"
                        variant="outline"
                        :class="taskLinkClass"
                        >Reorder suggestions</ActionLink
                    >
                    <ActionLink
                        href="/inventory/branch-replenishment"
                        variant="outline"
                        :class="taskLinkClass"
                        >Stock other branches need</ActionLink
                    >
                    <ActionLink
                        href="/inventory/supplier-invoices"
                        variant="outline"
                        :class="taskLinkClass"
                        >Supplier invoices</ActionLink
                    >
                    <ActionLink
                        href="/inventory/supplier-returns"
                        variant="outline"
                        :class="taskLinkClass"
                        >Supplier returns</ActionLink
                    >
                    <ActionLink
                        href="/inventory/supplier-terms"
                        variant="outline"
                        :class="taskLinkClass"
                        >Supplier price list</ActionLink
                    >
                    <ActionLink
                        href="/inventory/skus"
                        variant="outline"
                        :class="taskLinkClass"
                        >SKUs</ActionLink
                    >
                </div>
                <div
                    id="inventory-tasks-reports"
                    v-show="taskGroup === 'reports'"
                    class="flex flex-wrap gap-1"
                >
                    <ActionLink
                        href="/inventory/stock-review"
                        variant="outline"
                        :class="taskLinkClass"
                        >Stock review</ActionLink
                    >
                    <ActionLink
                        href="/inventory/stock-health"
                        variant="outline"
                        :class="taskLinkClass"
                        >Stock health</ActionLink
                    >
                    <ActionLink
                        href="/inventory/readiness"
                        variant="outline"
                        :class="taskLinkClass"
                        >Pilot readiness</ActionLink
                    >
                    <ActionLink
                        href="/inventory/hand-costs"
                        variant="outline"
                        v-if="referenceData.canFillCosts"
                        :class="taskLinkClass"
                        >Costs to fill in</ActionLink
                    >
                    <ActionLink
                        href="/inventory/stock-value"
                        variant="outline"
                        v-if="referenceData.canViewStockValue"
                        :class="taskLinkClass"
                        >Stock value and cost</ActionLink
                    >
                    <ActionLink
                        href="/inventory/medicine-sales"
                        variant="outline"
                        v-if="referenceData.canViewMedicineSales"
                        :class="taskLinkClass"
                        >Medicine sales</ActionLink
                    >
                </div>
            </div>
        </nav>

        <section
            class="grid grid-cols-3 gap-2 sm:gap-3"
            aria-label="Inventory summary"
        >
            <div
                class="flex min-w-0 flex-col gap-1 rounded-[14px] bg-card px-3 py-3 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)] sm:px-5 sm:py-[18px] dark:border"
            >
                <p
                    class="text-xl font-semibold tracking-[-0.02em] tabular-nums sm:text-2xl"
                >
                    {{ inventory.summary.skusWithStock }}
                </p>
                <p class="text-xs break-words text-muted-foreground">
                    SKUs with stock
                </p>
            </div>
            <div
                class="flex min-w-0 flex-col gap-1 rounded-[14px] bg-card px-3 py-3 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)] sm:px-5 sm:py-[18px] dark:border"
            >
                <p
                    class="text-xl font-semibold tracking-[-0.02em] tabular-nums sm:text-2xl"
                >
                    {{ inventory.summary.totalBatches }}
                </p>
                <p class="text-xs break-words text-muted-foreground">
                    Total batches
                </p>
            </div>
            <div
                class="flex min-w-0 flex-col gap-1 rounded-[14px] bg-card px-3 py-3 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)] sm:px-5 sm:py-[18px] dark:border"
            >
                <p
                    class="text-xl font-semibold tracking-[-0.02em] tabular-nums sm:text-2xl"
                >
                    {{ inventory.summary.expiredBatches }}
                </p>
                <p class="text-xs break-words text-muted-foreground">
                    Expired batches
                </p>
            </div>
        </section>

        <section>
            <form
                class="flex flex-wrap items-start gap-x-3 gap-y-2 [&_label]:text-[12px] [&_label]:text-muted-foreground [&>div]:min-w-[11rem] [&>div]:flex-1 [&>div]:basis-44"
                aria-label="Inventory filters"
                @submit.prevent="applyFilters"
            >
                <div class="space-y-1">
                    <label for="inventory-search" class="text-xs font-medium">
                        Search
                    </label>
                    <Input
                        id="inventory-search"
                        v-model="search"
                        maxlength="100"
                        placeholder="SKU, item or medicine"
                    />
                </div>
                <div class="space-y-1">
                    <label for="inventory-location" class="text-xs font-medium">
                        Location
                    </label>
                    <InventorySearchSelect
                        id="inventory-location"
                        v-model="location"
                        label="Inventory location"
                        :options="locationOptions"
                        kind="locations"
                        context="directory"
                        :expected-branch-id="operations.expectedBranchId"
                    />
                </div>
                <div v-if="inventory.tab !== 'movements'" class="space-y-1">
                    <label for="inventory-status" class="text-xs font-medium">
                        Status
                    </label>
                    <OperationalSelect
                        id="inventory-status"
                        v-model="status"
                        label="Inventory status"
                        :options="statusOptions"
                    />
                </div>
                <div v-else class="space-y-1">
                    <label for="movement-type" class="text-xs font-medium">
                        Movement type
                    </label>
                    <OperationalSelect
                        id="movement-type"
                        v-model="movementType"
                        label="Movement type"
                        :options="movementOptions"
                    />
                </div>
                <div v-if="inventory.tab === 'movements'" class="space-y-1">
                    <label for="movement-date-from" class="text-xs font-medium">
                        Date from
                    </label>
                    <DateField
                        id="movement-date-from"
                        v-model="dateFrom"
                        :max="dateTo || undefined"
                        :echo="false"
                    />
                </div>
                <div v-if="inventory.tab === 'movements'" class="space-y-1">
                    <label for="movement-date-to" class="text-xs font-medium">
                        Date to
                    </label>
                    <DateField
                        id="movement-date-to"
                        v-model="dateTo"
                        :min="dateFrom || undefined"
                        :echo="false"
                    />
                </div>
                <div v-if="inventory.tab !== 'stock'" class="space-y-1">
                    <label for="batch-search" class="text-xs font-medium">
                        Batch
                    </label>
                    <Input
                        id="batch-search"
                        v-model="batch"
                        maxlength="100"
                        placeholder="Batch number"
                    />
                </div>
                <div class="flex flex-[0_0_auto]! items-end gap-2 self-end">
                    <Button
                        type="submit"
                        variant="outline"
                        class="rounded-full"
                        :disabled="loading"
                        >Apply</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        class="rounded-full"
                        :disabled="loading"
                        @click="clearFilters"
                    >
                        Clear
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        class="ml-auto rounded-full text-muted-foreground"
                        :aria-expanded="helpOpen"
                        aria-controls="inventory-help"
                        @click="helpOpen = !helpOpen"
                    >
                        {{
                            helpOpen ? 'Hide helpful info' : 'Show helpful info'
                        }}
                    </Button>
                </div>
            </form>
        </section>

        <ErrorState
            v-if="filterError"
            title="Inventory filters need attention"
            :message="filterError"
        />
        <p v-if="loading" class="text-sm text-muted-foreground" role="status">
            Updating inventory…
        </p>

        <MyDifferenceReports
            v-if="
                canReport && inventory.tab === 'stock' && differences?.myReports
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
            :columns="canReport ? 10 : 9"
            min-width="0px"
            :loading="loading"
            class="max-lg:[&_table]:block max-lg:[&_tbody]:block [&_tbody_td]:px-3 [&_tbody_td]:py-3 max-lg:[&_td]:static! max-lg:[&_td]:flex max-lg:[&_td]:w-auto! max-lg:[&_td]:min-w-0! max-lg:[&_td]:basis-full max-lg:[&_td]:items-start max-lg:[&_td]:justify-between max-lg:[&_td]:gap-3 max-lg:[&_td]:px-0! max-lg:[&_td]:py-1.5! max-lg:[&_td]:text-left max-lg:[&_td]:shadow-none! max-lg:[&_td]:before:shrink-0 max-lg:[&_td]:before:text-xs max-lg:[&_td]:before:text-muted-foreground max-lg:[&_td]:before:content-[attr(data-label)] max-lg:[&_td:not([data-label])]:basis-auto! max-lg:[&_td[data-label]+td:not([data-label])]:ml-auto max-lg:[&_thead]:hidden [&_thead_th]:px-3 [&_thead_th]:py-3 [&_thead_th]:text-xs [&_thead_th]:font-medium [&_thead_th]:text-muted-foreground max-lg:[&_tr]:flex max-lg:[&_tr]:flex-wrap max-lg:[&_tr]:items-center max-lg:[&_tr]:px-4 max-lg:[&_tr]:py-2"
        >
            <template #head
                ><tr>
                    <th scope="col">SKU / Item</th>
                    <th scope="col">Location</th>
                    <th scope="col">Batch</th>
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
                                >Not mapped to Medicine</span
                            >
                        </div>
                    </td>
                    <td
                        data-label="Location"
                        class="max-w-56 break-words whitespace-normal"
                    >
                        <div class="min-w-0 max-lg:text-right">
                            <span class="block" :title="String(row.location)">{{
                                row.location
                            }}</span
                            ><span class="block text-xs text-muted-foreground"
                                >{{ row.locationType }} · {{ row.branch }}</span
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
                                class="block text-xs whitespace-nowrap text-muted-foreground"
                                >Expiry {{ row.expiryDate }}</span
                            >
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
                    <td data-label="Status">
                        <div
                            class="flex min-w-0 flex-wrap gap-1 max-lg:justify-end"
                        >
                            <StatusBadge
                                class="max-w-full whitespace-normal!"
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
                            :label="String(row.medicineName ?? row.itemName)"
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
                                >Not mapped to Medicine</span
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
                    <td data-label="Dates" class="text-xs whitespace-nowrap">
                        <div class="min-w-0 max-lg:text-right">
                            <span class="block text-muted-foreground"
                                >Received {{ row.receivedDate ?? '—' }}</span
                            ><span class="block"
                                >Expiry {{ row.expiryDate }}</span
                            >
                        </div>
                    </td>
                    <td data-label="Status">
                        <div class="min-w-0 max-lg:text-right">
                            <StatusBadge
                                :status="String(row.expiryStatus).toLowerCase()"
                                :label="String(row.expiryStatus)"
                                :tone="
                                    row.expiryStatus === 'Expired'
                                        ? 'danger'
                                        : 'success'
                                "
                            />
                            <StatusBadge
                                class="mt-1"
                                :status="String(row.batchStatus).toLowerCase()"
                                :label="
                                    row.holdReason ||
                                    row.held === true ||
                                    String(row.batchStatus).toLowerCase() ===
                                        'held'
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
                                >Not mapped to Medicine</span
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
        <aside
            v-if="helpOpen"
            id="inventory-help"
            aria-label="Helpful information"
            class="space-y-3 self-start xl:col-start-2! xl:row-span-20 xl:row-start-3"
        >
            <details
                open
                class="group rounded-[14px] bg-card shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)] dark:border"
            >
                <summary
                    class="flex min-h-11 cursor-pointer list-none items-center gap-2 px-4 text-sm font-semibold focus-visible:rounded-[14px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
                >
                    About this tab
                    <span class="text-xs font-medium text-muted-foreground">{{
                        currentTabLabel
                    }}</span>
                    <ChevronDown
                        class="ml-auto size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180"
                        aria-hidden="true"
                    />
                </summary>
                <p class="px-4 pb-4 text-[13px] text-muted-foreground">
                    Dates and times use {{ inventory.branchTimezone }}.
                    <span class="block">Movement records are read-only.</span>
                </p>
            </details>
            <!-- Port to the demo: Today at a glance (the three counts this page already has) and Related pages (existing routes). -->
            <section
                class="rounded-[14px] bg-card px-4 py-3 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)] dark:border"
                aria-labelledby="inventory-glance-heading"
                data-testid="inventory-glance"
            >
                <h2 id="inventory-glance-heading" class="text-sm font-semibold">
                    Today at a glance
                </h2>
                <dl class="mt-2 divide-y divide-border text-[13px]">
                    <div class="flex min-h-9 items-center justify-between">
                        <dt>SKUs with stock</dt>
                        <dd class="text-muted-foreground tabular-nums">
                            {{ inventory.summary.skusWithStock }}
                        </dd>
                    </div>
                    <div class="flex min-h-9 items-center justify-between">
                        <dt>Total batches</dt>
                        <dd class="text-muted-foreground tabular-nums">
                            {{ inventory.summary.totalBatches }}
                        </dd>
                    </div>
                    <div class="flex min-h-9 items-center justify-between">
                        <dt>Expired batches</dt>
                        <dd class="text-muted-foreground tabular-nums">
                            {{ inventory.summary.expiredBatches }}
                        </dd>
                    </div>
                </dl>
            </section>
            <details
                class="group rounded-[14px] bg-card shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)] dark:border"
            >
                <summary
                    class="flex min-h-11 cursor-pointer list-none items-center gap-2 px-4 text-sm font-semibold focus-visible:rounded-[14px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
                >
                    Related pages
                    <ChevronDown
                        class="ml-auto size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-180"
                        aria-hidden="true"
                    />
                </summary>
                <nav
                    class="flex flex-col gap-1 px-4 pb-3"
                    aria-label="Related pages"
                >
                    <ActionLink
                        href="/inventory/stock-health"
                        variant="secondary"
                        class="min-h-11 rounded-full border-0 bg-muted hover:bg-accent lg:min-h-10"
                        >Stock health</ActionLink
                    >
                    <ActionLink
                        href="/inventory/stock-review"
                        variant="secondary"
                        class="min-h-11 rounded-full border-0 bg-muted hover:bg-accent lg:min-h-10"
                        >Stock review</ActionLink
                    >
                    <ActionLink
                        href="/inventory/reorder-suggestions"
                        variant="secondary"
                        class="min-h-11 rounded-full border-0 bg-muted hover:bg-accent lg:min-h-10"
                        >Reorder suggestions</ActionLink
                    >
                </nav>
            </details>
        </aside>

        <ReportDifferenceSheet
            v-if="canReport && differences?.expectedBranchId"
            :target="reportTarget"
            :expected-branch-id="differences.expectedBranchId"
            return-to="inventory"
            :return-query="reportReturnQuery"
            @closed="closeReport"
        />

        <InventoryReferenceDataPanel :reference-data="referenceData" />

        <InventoryOperationsPanel
            ref="operationsPanel"
            :operations="operations"
            :receipt-memory-context="receiptMemoryContext"
            :store-day="storeDay ?? null"
            :can-view-central-store="canViewCentralStore === true"
        />
    </main>
</template>
