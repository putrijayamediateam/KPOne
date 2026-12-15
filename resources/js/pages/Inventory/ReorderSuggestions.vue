<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ChevronDown, Info, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlideToggle from '@/components/ui/slide/SlideToggle.vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { quantityWithUnit } from '@/lib/inventory-words';
import { formatRinggit, packLabel, trimQuantity } from '@/lib/supplier-terms';

type Row = {
    key: string;
    skuPublicId: string;
    locationPublicId: string;
    skuCode: string;
    itemName: string;
    location: string;
    stockUnit: string;
    reorderLevel: string;
    maxLevel: string | null;
    onHand: string;
    onOrder: string;
    incoming: string;
    averageDailyUse: string;
    // STK-43: quantity dispensed from this location in the last 7, 14 and 30 days (null when none).
    sold7: string | null;
    sold14: string | null;
    sold30: string | null;
    supplier: {
        name: string;
        leadTimeDays: number;
        packDescription: string;
        packQuantity: string;
        minimumOrderPacks: number | null;
    } | null;
    suggestedPacks: number | null;
    suggestedQuantity: string;
    coveredByOrders: boolean;
    holdingDaysAfterOrder?: number | null;
    holding?: 'within' | 'over' | 'unused' | null;
    estimateSen?: number | null;
};

const props = defineProps<{
    suggestions: {
        branchName: string;
        canSeeCost: boolean;
        canRequest: boolean;
        // Menu 3: ticked rows may also go to a quote or purchase order (PO create) or a transfer request.
        canOrder: boolean;
        canTransfer: boolean;
        keepDays: number[];
        lookBackDays: number;
        holdingDays: number;
        filters: { q: string; need: 'order' | 'all'; keep: number | null };
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();

const q = ref(props.suggestions.filters.q);
const need = ref(props.suggestions.filters.need);
// Menu 3 (owner pick C, 15 Dec 2026): "stock to keep" in days; null keeps the reorder level rule alone.
const keep = ref<number | null>(props.suggestions.filters.keep);
const visit = (page = 1) =>
    router.get(
        '/inventory/reorder-suggestions',
        {
            q: q.value || undefined,
            need: need.value,
            keep: keep.value ?? undefined,
            page,
        },
        { preserveScroll: true },
    );
const keepOptions = computed(() => [
    { value: null, label: 'Reorder level' },
    ...props.suggestions.keepDays.map((days) => ({
        value: days,
        label: `${days} days`,
    })),
]);
const pickKeep = (value: number | null) => {
    keep.value = value;
    visit();
};

// Page 48 (owner pick B): "290 tablets", not "290 tablet".
const quantity = (value: string, unit: string) => quantityWithUnit(value, unit);

// STK-43: "7 d 12 · 14 d 20 · 30 d 41 tablets"; a dash when nothing was dispensed in that window.
const soldWindows = [7, 14, 30] as const;
const soldText = (row: Row, days: (typeof soldWindows)[number]) => {
    const value = row[`sold${days}`];

    return value === null ? '—' : trimQuantity(value);
};

// STK-18: tick suggestions of one location and send them as a purchase request (checked and sent on the next page).
const needsOrder = (row: Row) =>
    !row.coveredByOrders && row.suggestedQuantity !== '0.000';
const ticked = ref<string[]>([]);
// CL3 (demo layout): one list with Item, On hand, Reorder at and Suggested; the chevron opens the rest of each row.
const openRows = ref<Record<string, boolean>>({});
// Page 48 (owner pick C): the method opens on request.
const methodOpen = ref(false);
// Kept in one string so the chip stays on one line and Prettier does not split it.
const atLevelLabel = 'At reorder level, no order needed';
const toggleRow = (key: string) => {
    openRows.value = { ...openRows.value, [key]: !openRows.value[key] };
};
const tickedRows = computed(() =>
    props.suggestions.rows.filter((row) => ticked.value.includes(row.key)),
);
const oneLocation = computed(
    () =>
        new Set(tickedRows.value.map((row) => row.locationPublicId)).size <= 1,
);
const needOptions: { value: 'order' | 'all'; label: string }[] = [
    { value: 'order', label: 'Need ordering' },
    { value: 'all', label: 'All low stock' },
];
const pickNeed = (value: 'order' | 'all') => {
    need.value = value;
    visit();
};
// Page 48 (owner pick B): the four counts over the rows on this page, as one line in the blue card.
const strip = computed(() => {
    const rows = props.suggestions.rows;

    return [
        { value: rows.filter(needsOrder).length, label: 'to order' },
        {
            value: rows.filter((row) => row.onHand === '0.000').length,
            label: 'out of stock',
        },
        {
            value: rows.filter((row) => row.coveredByOrders).length,
            label: 'covered by orders',
        },
        {
            value: rows.filter(
                (row) =>
                    !row.coveredByOrders && row.suggestedQuantity === '0.000',
            ).length,
            label: 'at reorder level',
        },
    ];
});
const suggestedText = (row: Row) =>
    row.suggestedPacks !== null
        ? `${row.suggestedPacks} ${row.suggestedPacks === 1 ? 'pack' : 'packs'} (${quantity(row.suggestedQuantity, row.stockUnit)})`
        : quantity(row.suggestedQuantity, row.stockUnit);
// Menu 3: anyone who may send ticked rows somewhere may tick (suggestions.canRequest, canOrder or canTransfer).
const canTick = computed(
    () =>
        props.suggestions.canRequest ||
        props.suggestions.canOrder ||
        props.suggestions.canTransfer,
);
// The ticked rows of one location: "sku:quantity" strings, as a list of plain values survives the query string unchanged.
const handOverQuery = () => ({
    location: tickedRows.value[0].locationPublicId,
    lines: tickedRows.value.map(
        (row) => `${row.skuPublicId}:${trimQuantity(row.suggestedQuantity)}`,
    ),
});
const canHandOver = () => tickedRows.value.length > 0 && oneLocation.value;
const handOver = (url: string) => {
    if (canHandOver()) {
        router.get(url, handOverQuery());
    }
};
const requestThese = () => {
    if (canHandOver()) {
        router.get('/inventory/purchase-requests', handOverQuery());
    }
};
// Each form opens filled in; nothing is saved until the person checks it and sends it there.
const otherWays = computed(() =>
    [
        props.suggestions.canOrder && {
            key: 'quote',
            label: 'Quote',
            url: '/inventory/rfqs',
        },
        props.suggestions.canOrder && {
            key: 'order',
            label: 'Purchase order',
            url: '/inventory/purchase-orders',
        },
        props.suggestions.canTransfer && {
            key: 'transfer',
            label: 'Transfer request',
            url: '/inventory/transfers',
        },
    ].filter((way): way is { key: string; label: string; url: string } =>
        Boolean(way),
    ),
);
</script>

<template>
    <Head title="Reorder suggestions" />
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <!-- Page 48 (owner pick C, 8 Dec 2026): a tab of the Purchasing hub; the blue card holds the counts and Request these. -->
        <PageHeader title="Purchasing" :description="suggestions.branchName">
        </PageHeader>
        <InventoryHubTabs hub="purchasing" current="reorder" />

        <!-- Page 48 (owner pick B, 9 Dec 2026): one slim blue card holds the filter pills, search, method, the counts
             line and Request these; one line a medicine below, the whole row opens its details. -->
        <section
            class="flex flex-col gap-2 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-2.5 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Reorder summary"
            data-testid="reorder-hero"
        >
            <form
                class="flex flex-wrap items-center gap-2"
                role="search"
                @submit.prevent="visit()"
            >
                <div
                    class="relative inline-flex max-w-full flex-nowrap items-center gap-0.5 rounded-full bg-muted p-[3px]"
                    role="group"
                    aria-label="Show"
                >
                    <SlidingPill remember="inventory-reorder-need" />
                    <button
                        v-for="option in needOptions"
                        :key="option.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[12.5px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7"
                        :class="
                            need === option.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-pressed="need === option.value"
                        @click="pickNeed(option.value)"
                    >
                        {{ option.label }}
                        <span
                            v-if="suggestions.filters.need === option.value"
                            class="rounded-full bg-primary px-1.5 text-[11px] leading-[18px] font-semibold text-primary-foreground tabular-nums"
                            >{{ suggestions.total }}</span
                        >
                    </button>
                </div>
                <div
                    class="relative inline-flex max-w-full flex-nowrap items-center gap-0.5 rounded-full bg-muted p-[3px]"
                    role="group"
                    aria-label="Stock to keep"
                    data-testid="reorder-keep"
                >
                    <SlidingPill remember="inventory-reorder-keep" />
                    <button
                        v-for="option in keepOptions"
                        :key="option.label"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full px-3 text-[12.5px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7"
                        :class="
                            keep === option.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-pressed="keep === option.value"
                        @click="pickKeep(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <div class="relative min-w-[14rem] flex-1">
                    <label class="sr-only" for="reorder-search"
                        >Search medicine, SKU or location</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="reorder-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search medicine, SKU or location"
                        class="h-11 rounded-full bg-background pl-10 lg:h-8"
                    />
                </div>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-[12.5px] whitespace-nowrap text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                    :aria-expanded="methodOpen"
                    aria-controls="reorder-method-panel"
                    @click="methodOpen = !methodOpen"
                >
                    <Info class="size-4" aria-hidden="true" />
                    {{ methodOpen ? 'Hide' : "How it's worked out" }}
                </button>
                <Button type="submit" class="sr-only">Search</Button>
            </form>
            <section
                v-show="methodOpen"
                id="reorder-method-panel"
                class="flex flex-col gap-2 rounded-xl bg-card/70 px-4 py-3 text-[12.5px]"
                aria-label="How it is worked out"
            >
                <p class="leading-relaxed" data-testid="reorder-method">
                    Suggested = reorder level − on hand − on order − incoming +
                    {{ suggestions.lookBackDays }}-day average use × lead time,
                    rounded up to whole packs and at least the supplier's
                    minimum order. Where a maximum is set, the maximum is used
                    instead of the reorder level. With a stock to keep of 30, 60
                    or 90 days, the target is at least that many days of the
                    {{ suggestions.lookBackDays }}-day average use; only items
                    at or below their reorder level are listed. Rule-based, from
                    the reorder levels at {{ suggestions.branchName }}; not the
                    AI agent. Nothing is ordered from this page.
                </p>
                <p class="leading-relaxed" data-testid="holding-definition">
                    Days of stock = stock ÷ the average use a day over the last
                    90 days. A branch holds at most
                    {{ suggestions.holdingDays }} days of one item; a row warns
                    when stock, orders on their way and this suggestion together
                    would hold more. The suggestion is not cut.
                </p>
                <p
                    class="text-muted-foreground"
                    data-testid="reorder-sold-note"
                >
                    Sold counts what was dispensed to patients from this
                    location, OTC included. Treatment-room use is not a sale and
                    is not counted. Medicine returned after dispensing is not
                    taken off. The suggested quantity still uses the
                    {{ suggestions.lookBackDays }}-day average of dispensing and
                    treatment use, as before.
                </p>
                <p
                    v-if="!suggestions.canSeeCost"
                    class="text-muted-foreground"
                    data-testid="price-hidden-note"
                >
                    Estimated costs are shown only to a Director or Finance
                    Officer.
                </p>
            </section>
            <div
                class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-1"
            >
                <p
                    class="text-[12.5px] text-muted-foreground tabular-nums"
                    data-testid="reorder-strip"
                >
                    <template v-if="suggestions.lastPage > 1"
                        >On this page:
                    </template>
                    <template v-for="(chip, index) in strip" :key="chip.label"
                        ><template v-if="index > 0"> · </template
                        ><span
                            :class="
                                chip.value > 0
                                    ? 'font-medium text-foreground'
                                    : ''
                            "
                            >{{ chip.value }} {{ chip.label }}</span
                        ></template
                    >
                </p>
                <div
                    v-if="canTick"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1"
                    data-testid="reorder-request-bar"
                >
                    <p class="text-xs text-muted-foreground">
                        <template v-if="!ticked.length"
                            >Tick suggestions of one location, then choose where
                            they go; each form opens filled in and nothing is
                            sent until you send it.</template
                        >
                        <template v-else
                            >{{ ticked.length }} ticked<template
                                v-if="oneLocation"
                            >
                                · {{ tickedRows[0].location }}</template
                            >
                            ·
                            <button
                                type="button"
                                class="ml-1 inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                                @click="ticked = []"
                            >
                                Clear ticks
                            </button></template
                        >
                    </p>
                    <Button
                        v-for="way in otherWays"
                        :key="way.key"
                        type="button"
                        variant="outline"
                        class="min-h-11 w-full rounded-full px-4 sm:w-auto lg:min-h-8"
                        :disabled="!ticked.length || !oneLocation"
                        :data-testid="`reorder-to-${way.key}`"
                        @click="handOver(way.url)"
                        >{{ way.label }}</Button
                    >
                    <Button
                        v-if="suggestions.canRequest"
                        type="button"
                        class="min-h-11 w-full rounded-full px-5 sm:w-auto lg:min-h-8"
                        :disabled="!ticked.length || !oneLocation"
                        data-testid="reorder-request-these"
                        @click="requestThese"
                        >Request these<template v-if="ticked.length">
                            ({{ ticked.length }})</template
                        ></Button
                    >
                </div>
            </div>
        </section>

        <section
            class="flex min-w-0 flex-col gap-2 rounded-2xl bg-card px-3.5 pt-3 pb-2.5 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="Reorder suggestions list"
        >
            <p
                v-if="ticked.length && !oneLocation"
                role="alert"
                class="mx-1 rounded-xl bg-warning-wash px-3 py-2.5 text-[12.5px] text-warning"
            >
                A request is for one location. Tick suggestions of one location
                only.
            </p>
            <p
                v-if="suggestions.rows.length === 0"
                class="mx-1 my-2 text-sm text-muted-foreground"
            >
                {{
                    suggestions.filters.need === 'order'
                        ? 'Nothing needs ordering at this branch.'
                        : 'No stock is at or below its reorder level at this branch.'
                }}
            </p>
            <template v-else>
                <ul class="text-sm" aria-label="Reorder suggestions">
                    <li
                        v-for="row in suggestions.rows"
                        :key="row.key"
                        class="border-b border-border/60 last:border-b-0"
                    >
                        <!-- The whole row opens the details; the tick box and the chevron keep their own click. -->
                        <div
                            class="flex cursor-pointer flex-wrap items-center gap-x-2 gap-y-1 px-1 py-1.5 lg:min-h-12"
                            data-testid="reorder-row"
                            @click="toggleRow(row.key)"
                        >
                            <label
                                v-if="canTick && needsOrder(row)"
                                class="flex size-11 shrink-0 cursor-pointer items-center justify-center"
                                @click.stop
                            >
                                <input
                                    v-model="ticked"
                                    type="checkbox"
                                    class="size-5 lg:size-4"
                                    :value="row.key"
                                    :aria-label="`Ask for ${row.skuCode} at ${row.location}`"
                                />
                            </label>
                            <span
                                v-else-if="canTick"
                                class="w-11 shrink-0"
                            ></span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="min-w-0 truncate max-lg:whitespace-normal"
                                    :title="`${row.itemName} · ${row.skuCode}`"
                                >
                                    <span class="font-medium">{{
                                        row.itemName
                                    }}</span>
                                    <span
                                        class="ml-1.5 text-xs text-muted-foreground"
                                        >{{ row.skuCode }}</span
                                    >
                                </p>
                                <p
                                    class="text-[13px] text-muted-foreground tabular-nums"
                                    data-testid="reorder-line"
                                >
                                    {{ row.location }} ·
                                    {{ quantity(row.onHand, row.stockUnit) }}
                                    on hand · reorder at
                                    {{ trimQuantity(row.reorderLevel) }} ·
                                    {{
                                        row.onOrder === '0.000'
                                            ? 'none on order'
                                            : `${trimQuantity(row.onOrder)} on order`
                                    }}
                                </p>
                            </div>
                            <!-- On a phone the amount and status take their own line under the name. -->
                            <div
                                class="flex shrink-0 items-center gap-2 max-sm:order-last max-sm:w-full sm:flex-col sm:items-end sm:gap-0.5 sm:text-right"
                                :class="canTick ? 'max-sm:pl-[52px]' : ''"
                            >
                                <p
                                    v-if="needsOrder(row)"
                                    class="font-semibold whitespace-nowrap tabular-nums"
                                >
                                    {{ suggestedText(row) }}
                                </p>
                                <span
                                    v-if="
                                        needsOrder(row) &&
                                        row.holding === 'over'
                                    "
                                    class="inline-flex rounded-full bg-warning-wash px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap text-warning"
                                    data-testid="holding-over"
                                    >Holds {{ row.holdingDaysAfterOrder }} days
                                    (over {{ suggestions.holdingDays }})</span
                                >
                                <span
                                    v-else-if="
                                        needsOrder(row) &&
                                        row.holding === 'unused'
                                    "
                                    class="inline-flex rounded-full bg-warning-wash px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap text-warning"
                                    data-testid="holding-unused"
                                    >No use in 90 days</span
                                >
                                <span
                                    v-if="row.onHand === '0.000'"
                                    class="inline-flex items-center rounded-full bg-destructive/10 px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap text-destructive"
                                    data-testid="out-of-stock"
                                    >Out of stock</span
                                >
                                <span
                                    v-else-if="row.coveredByOrders"
                                    class="inline-flex rounded-full bg-info-wash px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap text-info"
                                    >Covered by orders</span
                                >
                                <span
                                    v-else-if="
                                        row.suggestedQuantity === '0.000'
                                    "
                                    class="inline-flex rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap text-muted-foreground"
                                    >{{ atLevelLabel }}</span
                                >
                                <span
                                    v-else
                                    class="inline-flex rounded-full bg-warning-wash px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap text-warning"
                                    >To order</span
                                >
                            </div>
                            <button
                                type="button"
                                class="flex size-11 shrink-0 items-center justify-center rounded-full hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:size-8"
                                :aria-expanded="openRows[row.key] === true"
                                :aria-label="`${openRows[row.key] ? 'Hide' : 'Show'} details for ${row.skuCode} at ${row.location}`"
                                @click.stop="toggleRow(row.key)"
                            >
                                <ChevronDown
                                    class="size-4 text-muted-foreground transition-transform"
                                    :class="
                                        openRows[row.key] ? 'rotate-180' : ''
                                    "
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        <SlideToggle>
                            <dl
                                v-show="openRows[row.key]"
                                class="grid gap-x-4 gap-y-2 px-3.5 pb-3.5 text-[12.5px] min-[480px]:grid-cols-2 lg:grid-cols-4"
                                :class="canTick ? 'lg:pl-14' : 'pl-1'"
                            >
                                <div>
                                    <dt class="text-muted-foreground">
                                        On hand (usable)
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{
                                            quantity(row.onHand, row.stockUnit)
                                        }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground">
                                        Reorder level
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{
                                            quantity(
                                                row.reorderLevel,
                                                row.stockUnit,
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground">
                                        Maximum
                                    </dt>
                                    <dd
                                        v-if="row.maxLevel !== null"
                                        class="tabular-nums"
                                    >
                                        {{
                                            quantity(
                                                row.maxLevel,
                                                row.stockUnit,
                                            )
                                        }}
                                    </dd>
                                    <dd v-else class="text-muted-foreground">
                                        Not set
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground">
                                        On order
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{
                                            quantity(row.onOrder, row.stockUnit)
                                        }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground">
                                        Incoming transfers
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{
                                            quantity(
                                                row.incoming,
                                                row.stockUnit,
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground">
                                        Average use a day ({{
                                            suggestions.lookBackDays
                                        }}
                                        days)
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{
                                            quantity(
                                                row.averageDailyUse,
                                                row.stockUnit,
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div data-testid="reorder-sold">
                                    <dt class="text-muted-foreground">
                                        Sold (dispensed)
                                    </dt>
                                    <dd
                                        v-if="row.sold30 === null"
                                        class="text-muted-foreground"
                                    >
                                        None in the last 30 days
                                    </dd>
                                    <dd v-else class="tabular-nums">
                                        <!-- Daniel's review: days spelled out; stacked below 640 px so a figure never wraps. -->
                                        <ul
                                            class="sm:hidden"
                                            data-testid="reorder-sold-lines"
                                        >
                                            <li
                                                v-for="days in soldWindows"
                                                :key="days"
                                                class="flex gap-3"
                                            >
                                                <span
                                                    class="w-16 text-muted-foreground"
                                                    >{{ days }} days</span
                                                ><span
                                                    >{{ soldText(row, days) }}
                                                    {{ row.stockUnit }}</span
                                                >
                                            </li>
                                        </ul>
                                        <span class="hidden sm:inline"
                                            ><template
                                                v-for="(
                                                    days, index
                                                ) in soldWindows"
                                                :key="days"
                                                ><template v-if="index > 0">
                                                    · </template
                                                >{{ days }} days:
                                                {{
                                                    soldText(row, days)
                                                }}</template
                                            >
                                            {{ row.stockUnit }}</span
                                        >
                                    </dd>
                                </div>
                                <template v-if="row.supplier">
                                    <div>
                                        <dt class="text-muted-foreground">
                                            Preferred supplier
                                        </dt>
                                        <dd class="break-words">
                                            {{ row.supplier.name }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-muted-foreground">
                                            Lead time and pack
                                        </dt>
                                        <dd>
                                            {{ row.supplier.leadTimeDays }}
                                            {{
                                                row.supplier.leadTimeDays === 1
                                                    ? 'day'
                                                    : 'days'
                                            }}
                                            ·
                                            {{
                                                packLabel(
                                                    row.supplier
                                                        .packDescription,
                                                    row.supplier.packQuantity,
                                                    row.stockUnit,
                                                )
                                            }}
                                        </dd>
                                    </div>
                                </template>
                                <div
                                    v-if="
                                        suggestions.canSeeCost &&
                                        row.supplier &&
                                        row.suggestedPacks !== null
                                    "
                                >
                                    <dt class="text-muted-foreground">
                                        Estimated cost (supplier price list)
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{
                                            row.estimateSen === null ||
                                            row.estimateSen === undefined
                                                ? 'No price recorded'
                                                : `RM ${formatRinggit(row.estimateSen)}`
                                        }}
                                    </dd>
                                </div>
                            </dl>
                        </SlideToggle>
                        <SlideToggle>
                            <p
                                v-if="!row.supplier"
                                v-show="openRows[row.key]"
                                class="px-3.5 pb-3.5 text-[12.5px] text-warning"
                                :class="canTick ? 'lg:pl-14' : 'pl-1'"
                            >
                                No preferred supplier: set one in
                                <a
                                    href="/inventory/supplier-terms"
                                    class="text-link underline underline-offset-4"
                                    >Supplier price list</a
                                >. The suggestion is in whole stock units with
                                no lead time.
                            </p>
                        </SlideToggle>
                    </li>
                </ul>
            </template>
            <CompactPagination
                v-if="suggestions.lastPage > 1"
                :current-page="suggestions.page"
                :last-page="suggestions.lastPage"
                :total="suggestions.total"
                @change="(page) => visit(page)"
            />
        </section>
    </main>
</template>
