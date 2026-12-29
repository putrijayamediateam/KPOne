<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowDownUp, ScanBarcode } from '@lucide/vue';
import { computed, ref } from 'vue';
import InventoryBranchPicker from '@/components/inventory/InventoryBranchPicker.vue';
import StockAdjustmentDialog from '@/components/inventory/StockAdjustmentDialog.vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

import {
    inventoryAreaLabel,
    inventoryPlace,
    inventoryTabGroups,
} from '@/lib/inventory-hubs';
import type { InventoryHub } from '@/lib/inventory-hubs';

/**
 * Inventory build, slice 2 (owner, 18 Dec 2026, from the prototype): Inventory shows five main tabs underlined in blue
 * (Stock, Purchasing, Central store, Counts, Setup), and the pages of the chosen tab as a second row of pills. Product &
 * service and Inventory reports show their pages as one row of pills. Every page keeps its own address, data and server
 * calls, and still names its old hub and tab, which lib/inventory-hubs maps to its new place.
 */
const props = defineProps<{
    hub: InventoryHub;
    current: string;
    // STK-66: the chosen page when the page was a second-row tab of `current` (Batch holds).
    sub?: string;
    // Menu 2 (owner, 15 Dec 2026): a solid blue count on a page, e.g. stock requests waiting for this person, keyed by the
    // page's old tab key.
    counts?: Record<string, number>;
    // The page draws its own branch dropdown (the Stock list board).
    ownBranch?: boolean;
}>();

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const place = computed(() =>
    inventoryPlace(props.hub, props.sub ?? props.current),
);
const groups = computed(() =>
    place.value ? inventoryTabGroups(place.value.area, permissions.value) : [],
);
const activeGroup = computed(() =>
    groups.value.find((group) => group.key === place.value?.group),
);
// Inventory has main tabs; the other areas have one group, shown as a single row of pills.
const isReports = computed(() => place.value?.area === 'reports');
const mainTabs = computed(() =>
    groups.value.length > 1 && !isReports.value ? groups.value : [],
);
// Owner, 21 Dec 2026 (card A, prototype): Reports | Records is a pill switch, and the reports are a row of round buttons.
const reportTabs = computed(() =>
    groups.value.length > 1 && isReports.value ? groups.value : [],
);
// Owner, 21 Dec 2026 (card A): Product & service pills are Medicine, Service and Package; the Masterlist opens from the
// SKU on a medicine and Prescribing options sit in Settings › Clinic settings.
const allPages = computed(() => activeGroup.value?.pages ?? []);
// Run test (owner, 21 Dec 2026): only the prototype's pills in the row (plus the page open now); the others stay one
// small link away, so no function is lost.
const pages = computed(() =>
    allPages.value.filter(
        (item) => !item.extra || item.key === place.value?.page,
    ),
);
const extraPages = computed(() =>
    allPages.value.filter(
        (item) => item.extra && item.key !== place.value?.page,
    ),
);
// Run-test fixes (owner, 21 Dec 2026, prototype): every Inventory page gets the work numbers from the server; a page may
// still pass a fresher number of its own.
// Owner pick A (24 Dec 2026, "pill2 bawah report ... nampak serabut"): the 11 report pills sit in three groups; a row of
// underlined group tabs, then only the chosen group's pills.
const REPORT_SECTIONS: Record<string, string> = {
    dashboard: 'Sales',
    sales: 'Sales',
    service: 'Sales',
    payer: 'Sales',
    expiry: 'Stock',
    health: 'Stock',
    management: 'Stock',
    replenishment: 'Stock',
};
const sectionOf = (key: string): string =>
    REPORT_SECTIONS[key] ?? 'Cost and receiving';
const reportSections = computed(() =>
    ['Sales', 'Stock', 'Cost and receiving']
        .map((label) => ({
            label,
            first: pages.value.find((item) => sectionOf(item.key) === label),
        }))
        .filter((section) => section.first),
);
const activeSection = computed(() => sectionOf(place.value?.page ?? ''));
const sectionPages = computed(() =>
    pages.value.filter((item) => sectionOf(item.key) === activeSection.value),
);
const allCounts = computed<Record<string, number>>(() => ({
    ...((page.props.inventoryCounts as Record<string, number> | null) ?? {}),
    ...(props.counts ?? {}),
}));
// Owner, 22 Dec 2026 (prototype on every Inventory tab): Stock take and Stock adjustment beside the branch dropdown.
// The Stock list draws its own (ownBranch). The server still checks every save.
const activeBranchId = computed(
    () =>
        (page.props.branchContext as { active?: { id: number } | null } | null)
            ?.active?.id ?? null,
);
const canTake = computed(() =>
    permissions.value.includes('inventory.stocktake.branch'),
);
const canAdjust = computed(() =>
    [
        'inventory.stocktake.branch',
        'inventory.adjust.branch',
        'inventory.central_adjust.organisation',
        'inventory.usage.record.branch',
        'inventory.stock_requests.create.branch',
        'inventory.transfers.receive.branch',
    ].some((name) => permissions.value.includes(name)),
);
const adjusting = ref(false);
const count = (key: string): number => allCounts.value[key] ?? 0;
const groupCount = (key: string): number =>
    (groups.value.find((group) => group.key === key)?.pages ?? []).reduce(
        (total, item) => total + count(item.key),
        0,
    );
</script>

<template>
    <div v-if="place" class="flex min-w-0 flex-col gap-3">
        <!-- Owner, 21 Dec 2026 (prototype): the branch dropdown sits above the Inventory tabs on every Inventory page. -->
        <div
            v-if="place.area === 'inventory' && !ownBranch"
            class="flex flex-wrap items-center gap-2.5"
        >
            <InventoryBranchPicker />
            <span class="mr-auto" />
            <Link
                v-if="canTake"
                href="/inventory/counts?sheet=1"
                class="inline-flex min-h-11 items-center gap-2 rounded-full border border-primary/35 bg-card px-4 text-[14px] font-semibold text-primary hover:bg-primary/5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10"
                data-testid="hub-stock-take"
                ><ScanBarcode class="size-4" aria-hidden="true" />Stock
                take</Link
            >
            <button
                v-if="canAdjust && activeBranchId"
                type="button"
                class="inline-flex min-h-11 items-center gap-2 rounded-full bg-primary px-[18px] text-[14px] font-semibold text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10"
                data-testid="hub-stock-adjustment"
                @click="adjusting = true"
            >
                <ArrowDownUp class="size-4" aria-hidden="true" />Stock
                adjustment
            </button>
            <StockAdjustmentDialog
                v-if="canAdjust && activeBranchId"
                v-model:open="adjusting"
                :expected-branch-id="activeBranchId"
            />
        </div>
        <nav
            v-if="mainTabs.length > 0"
            :aria-label="inventoryAreaLabel(place.area)"
            class="relative flex max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto overflow-y-hidden border-b border-border"
            data-testid="inventory-main-tabs"
        >
            <Link
                v-for="group in mainTabs"
                :key="group.key"
                :href="group.href"
                prefetch
                :aria-current="
                    group.key === activeGroup?.key ? 'page' : undefined
                "
                class="-mb-px inline-flex min-h-11 shrink-0 items-center border-b-2 px-2.5 text-[14px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10"
                :class="
                    group.key === activeGroup?.key
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                :data-testid="`inventory-main-tab-${group.key}`"
                >{{ group.label
                }}<span
                    v-if="groupCount(group.key)"
                    class="ml-1.5 rounded-full bg-primary px-1.5 py-px text-[11px] font-medium text-primary-foreground tabular-nums"
                    >{{ groupCount(group.key)
                    }}<span class="sr-only"> waiting for you</span></span
                ></Link
            >
        </nav>
        <nav
            v-if="reportTabs.length > 0"
            aria-label="Inventory reports"
            class="relative flex w-fit max-w-full min-w-0 flex-nowrap gap-0.5 rounded-full bg-muted p-[3px]"
            data-testid="inventory-report-tabs"
        >
            <SlidingPill remember="inventory-report-tabs" />
            <Link
                v-for="group in reportTabs"
                :key="group.key"
                :href="group.href"
                prefetch
                :aria-current="
                    group.key === activeGroup?.key ? 'page' : undefined
                "
                class="inline-flex min-h-11 shrink-0 items-center rounded-full px-3.5 text-[13px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                :class="
                    group.key === activeGroup?.key
                        ? 'bg-card text-foreground shadow-card'
                        : 'text-muted-foreground hover:text-foreground'
                "
                >{{ group.label }}</Link
            >
        </nav>
        <nav
            v-if="isReports && activeGroup?.key === 'reports'"
            aria-label="Report groups"
            class="relative flex max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-5 overflow-x-auto border-b border-border"
            data-testid="inventory-report-sections"
        >
            <Link
                v-for="section in reportSections"
                :key="section.label"
                :href="section.first!.href"
                prefetch
                :aria-current="
                    section.label === activeSection ? 'page' : undefined
                "
                class="-mb-px inline-flex min-h-11 shrink-0 items-center border-b-2 text-[14px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10"
                :class="
                    section.label === activeSection
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                >{{ section.label }}</Link
            >
        </nav>
        <nav
            v-if="isReports && activeGroup?.key === 'reports'"
            aria-label="Reports"
            class="flex flex-wrap gap-1.5"
            data-testid="inventory-report-pills"
        >
            <Link
                v-for="item in sectionPages"
                :key="item.key"
                :href="item.href"
                prefetch
                :aria-current="item.key === place.page ? 'page' : undefined"
                class="inline-flex min-h-11 items-center rounded-full border px-3.5 text-[13px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                :class="
                    item.key === place.page
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'border-border bg-card text-foreground hover:bg-muted'
                "
                >{{ item.label }}</Link
            >
        </nav>
        <nav
            v-if="pages.length > 1 && !isReports"
            :aria-label="`${activeGroup?.label ?? ''} pages`"
            class="relative flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto overflow-y-hidden rounded-full bg-muted p-[3px]"
            :data-testid="`inventory-hub-${hub}`"
        >
            <SlidingPill :remember="`inventory-${activeGroup?.key}`" />
            <Link
                v-for="item in pages"
                :key="item.key"
                :href="item.href"
                prefetch
                :aria-current="item.key === place.page ? 'page' : undefined"
                class="inline-flex min-h-11 shrink-0 items-center rounded-full px-3.5 text-[13px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                :class="
                    item.key === place.page
                        ? 'bg-card text-foreground shadow-card'
                        : 'text-muted-foreground hover:text-foreground'
                "
                >{{ item.label
                }}<span
                    v-if="count(item.key)"
                    class="ml-1.5 rounded-full bg-primary px-1.5 py-px text-[11px] font-medium text-primary-foreground tabular-nums"
                    :data-testid="`inventory-hub-count-${item.key}`"
                    >{{ count(item.key)
                    }}<span class="sr-only"> waiting for you</span></span
                ></Link
            >
        </nav>
        <p
            v-if="extraPages.length > 0 && !isReports"
            class="-mt-1 flex flex-wrap gap-x-3 text-xs text-muted-foreground"
            data-testid="inventory-extra-pages"
        >
            Also:
            <Link
                v-for="item in extraPages"
                :key="item.key"
                :href="item.href"
                class="font-medium text-primary hover:underline"
                >{{ item.label }}</Link
            >
        </p>
        <!-- Menu 3 (owner pick C, 15 Dec 2026): the purchasing activity strip, on every Purchasing page. -->
    </div>
</template>
