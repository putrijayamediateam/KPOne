<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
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
    estimateSen?: number | null;
};

const props = defineProps<{
    suggestions: {
        branchName: string;
        canSeeCost: boolean;
        canRequest: boolean;
        lookBackDays: number;
        filters: { q: string; need: 'order' | 'all' };
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();

const q = ref(props.suggestions.filters.q);
const need = ref(props.suggestions.filters.need);
const visit = (page = 1) =>
    router.get(
        '/inventory/reorder-suggestions',
        { q: q.value || undefined, need: need.value, page },
        { preserveScroll: true },
    );

const quantity = (value: string, unit: string) =>
    `${trimQuantity(value)} ${unit}`;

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
    { value: 'order', label: 'Only rows that need ordering' },
    { value: 'all', label: 'All low-stock rows' },
];
const pickNeed = (value: 'order' | 'all') => {
    need.value = value;
    visit();
};
// Demo strip: the four counts over the rows on this page.
const strip = computed(() => {
    const rows = props.suggestions.rows;

    return [
        { value: rows.filter(needsOrder).length, label: 'need ordering' },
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
const requestThese = () => {
    if (!tickedRows.value.length || !oneLocation.value) {
        return;
    }

    router.get('/inventory/purchase-requests', {
        location: tickedRows.value[0].locationPublicId,
        // "sku:quantity" strings: a list of plain values survives the query string unchanged.
        lines: tickedRows.value.map(
            (row) =>
                `${row.skuPublicId}:${trimQuantity(row.suggestedQuantity)}`,
        ),
    });
};
</script>

<template>
    <Head title="Reorder suggestions" />
    <main
        class="mx-auto flex w-full max-w-7xl flex-col gap-4 px-4 py-6 text-sm lg:px-8"
    >
        <BackLink href="/inventory" label="Inventory" />
        <PageHeader
            title="Reorder suggestions"
            :description="`${suggestions.branchName} · Stock at or below its reorder level, with a suggested order. Nothing is ordered from this page.`"
        >
            <template v-if="suggestions.canRequest" #actions>
                <Button
                    type="button"
                    class="min-h-11 w-full rounded-full border-foreground bg-foreground text-background hover:bg-foreground/85 sm:w-auto lg:min-h-9 dark:bg-primary dark:text-primary-foreground dark:hover:bg-primary/90"
                    :disabled="!ticked.length || !oneLocation"
                    data-testid="reorder-request-these"
                    @click="requestThese"
                    >Request these<template v-if="ticked.length">
                        ({{ ticked.length }})</template
                    ></Button
                >
            </template>
        </PageHeader>

        <!-- Port (demo ReorderSuggestions): a count strip, then the list card beside a 300 px column. -->
        <div class="flex flex-wrap gap-2.5" data-testid="reorder-strip">
            <div
                v-for="chip in strip"
                :key="chip.label"
                class="flex flex-1 basis-[150px] items-baseline gap-2 rounded-[14px] border bg-card px-4 py-2.5 shadow-card"
            >
                <span class="text-lg font-semibold tabular-nums">{{
                    chip.value
                }}</span>
                <span class="text-[12.5px] text-muted-foreground">{{
                    chip.label
                }}</span>
            </div>
        </div>

        <div class="flex flex-col gap-4 lg:flex-row lg:items-start">
            <section
                class="flex min-w-0 flex-1 flex-col gap-3 rounded-[14px] border bg-card p-4 shadow-card"
                aria-label="Reorder suggestions list"
            >
                <div class="flex flex-wrap items-center gap-2.5">
                    <h2 class="text-[17px] font-semibold">
                        Reorder suggestions
                    </h2>
                    <span class="text-[12.5px] text-muted-foreground"
                        >Rule-based, from the reorder levels at
                        {{ suggestions.branchName }}. Not the AI agent.</span
                    >
                    <div
                        class="flex flex-wrap gap-1.5 sm:ml-auto"
                        role="group"
                        aria-label="Show"
                    >
                        <button
                            v-for="option in needOptions"
                            :key="option.value"
                            type="button"
                            class="min-h-11 cursor-pointer rounded-full px-3.5 text-[13px] whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                            :class="
                                need === option.value
                                    ? 'bg-card font-semibold text-foreground shadow-[inset_0_0_0_1.5px_var(--foreground)]'
                                    : 'bg-muted text-foreground'
                            "
                            :aria-pressed="need === option.value"
                            @click="pickNeed(option.value)"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                </div>
                <form
                    class="flex flex-wrap gap-2"
                    role="search"
                    @submit.prevent="visit()"
                >
                    <label class="sr-only" for="reorder-search"
                        >Search SKU, item or location</label
                    >
                    <Input
                        id="reorder-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search SKU, item or location"
                        class="h-11 min-w-0 flex-1 basis-60 rounded-[14px] border-0 bg-muted lg:h-9"
                    />
                    <Button
                        type="submit"
                        variant="secondary"
                        class="h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:h-9"
                        >Search</Button
                    >
                </form>
                <p
                    v-if="ticked.length && !oneLocation"
                    role="alert"
                    class="rounded-[14px] bg-warning-wash px-3 py-2.5 text-[12.5px] text-warning"
                >
                    A request is for one location. Tick suggestions of one
                    location only.
                </p>

                <p
                    v-if="suggestions.rows.length === 0"
                    class="rounded-xl bg-card-quiet p-6 text-center text-sm text-muted-foreground"
                >
                    {{
                        suggestions.filters.need === 'order'
                            ? 'Nothing needs ordering at this branch.'
                            : 'No stock is at or below its reorder level at this branch.'
                    }}
                </p>
                <ul v-else class="divide-y" aria-label="Reorder suggestions">
                    <li
                        v-for="row in suggestions.rows"
                        :key="row.key"
                        class="border-b last:border-b-0"
                    >
                        <div class="flex items-center gap-1.5 px-1">
                            <label
                                v-if="suggestions.canRequest && needsOrder(row)"
                                class="flex size-11 shrink-0 cursor-pointer items-center justify-center"
                            >
                                <input
                                    v-model="ticked"
                                    type="checkbox"
                                    class="size-5 lg:size-4"
                                    :value="row.key"
                                    :aria-label="`Ask for ${row.skuCode} at ${row.location}`"
                                />
                            </label>
                            <span v-else class="w-11 shrink-0"></span>
                            <button
                                type="button"
                                class="flex min-h-[52px] min-w-0 flex-1 cursor-pointer flex-wrap items-center gap-x-3 gap-y-1 py-1 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :aria-expanded="openRows[row.key] === true"
                                :aria-label="`${openRows[row.key] ? 'Hide' : 'Show'} details for ${row.skuCode} at ${row.location}`"
                                @click="toggleRow(row.key)"
                            >
                                <span
                                    class="min-w-0 flex-1 basis-full sm:basis-56"
                                >
                                    <span
                                        class="block font-medium break-words"
                                        >{{ row.itemName }}</span
                                    >
                                    <span class="text-xs text-muted-foreground"
                                        >{{ row.skuCode }} ·
                                        {{ row.location }}</span
                                    >
                                </span>
                                <span
                                    v-if="row.onHand === '0.000'"
                                    class="inline-flex shrink-0 items-center rounded-full bg-destructive/10 px-2.5 py-0.5 text-xs font-semibold text-destructive"
                                    data-testid="out-of-stock"
                                    >Out of stock</span
                                >
                                <span
                                    v-else-if="row.coveredByOrders"
                                    class="inline-flex shrink-0 rounded-full bg-info-wash px-2.5 py-0.5 text-xs font-semibold text-info"
                                    >Covered by orders</span
                                >
                                <span
                                    v-else-if="
                                        row.suggestedQuantity === '0.000'
                                    "
                                    class="inline-flex shrink-0 rounded-full bg-muted px-2.5 py-0.5 text-xs font-semibold text-muted-foreground"
                                    >At reorder level, no order needed</span
                                >
                                <span
                                    v-else
                                    class="inline-flex shrink-0 rounded-full bg-warning-wash px-2.5 py-0.5 text-xs font-semibold text-warning"
                                    >Suggested order</span
                                >
                                <span
                                    class="w-[170px] shrink-0 text-right max-sm:ml-auto max-sm:w-auto"
                                >
                                    <span
                                        class="block font-semibold tabular-nums"
                                    >
                                        <template
                                            v-if="
                                                row.coveredByOrders ||
                                                row.suggestedQuantity ===
                                                    '0.000'
                                            "
                                            >Nothing to order</template
                                        ><template v-else>{{
                                            suggestedText(row)
                                        }}</template>
                                    </span>
                                    <span class="text-xs text-muted-foreground"
                                        >Suggested order</span
                                    >
                                </span>
                                <ChevronDown
                                    class="size-4 shrink-0 text-muted-foreground transition-transform"
                                    :class="
                                        openRows[row.key] ? 'rotate-180' : ''
                                    "
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        <dl
                            v-show="openRows[row.key]"
                            class="grid gap-x-4 gap-y-2 px-3.5 pb-3.5 text-[12.5px] min-[480px]:grid-cols-2 lg:grid-cols-4 lg:pl-14"
                        >
                            <div>
                                <dt class="text-muted-foreground">
                                    On hand (usable)
                                </dt>
                                <dd class="tabular-nums">
                                    {{ quantity(row.onHand, row.stockUnit) }}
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
                                <dt class="text-muted-foreground">Maximum</dt>
                                <dd
                                    v-if="row.maxLevel !== null"
                                    class="tabular-nums"
                                >
                                    {{ quantity(row.maxLevel, row.stockUnit) }}
                                </dd>
                                <dd v-else class="text-muted-foreground">
                                    Not set
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">On order</dt>
                                <dd class="tabular-nums">
                                    {{ quantity(row.onOrder, row.stockUnit) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Incoming transfers
                                </dt>
                                <dd class="tabular-nums">
                                    {{ quantity(row.incoming, row.stockUnit) }}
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
                                            v-for="(days, index) in soldWindows"
                                            :key="days"
                                            ><template v-if="index > 0">
                                                · </template
                                            >{{ days }} days:
                                            {{ soldText(row, days) }}</template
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
                                                row.supplier.packDescription,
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
                        <p
                            v-if="!row.supplier"
                            v-show="openRows[row.key]"
                            class="px-3.5 pb-3.5 text-[12.5px] text-warning lg:pl-14"
                        >
                            No preferred supplier: set one in
                            <a
                                href="/inventory/supplier-terms"
                                class="text-link underline underline-offset-4"
                                >Supplier price list</a
                            >. The suggestion is in whole stock units with no
                            lead time.
                        </p>
                    </li>
                </ul>
                <p class="px-1 text-xs text-muted-foreground">
                    Showing {{ suggestions.rows.length }}
                    {{ suggestions.rows.length === 1 ? 'row' : 'rows' }} · page
                    {{ suggestions.page }} of {{ suggestions.lastPage }}
                </p>
                <CompactPagination
                    v-if="suggestions.total > 0"
                    :current-page="suggestions.page"
                    :last-page="suggestions.lastPage"
                    :total="suggestions.total"
                    @change="(page) => visit(page)"
                />
            </section>

            <aside
                class="flex w-full min-w-0 flex-col gap-4 lg:w-[300px] lg:shrink-0"
            >
                <section
                    class="flex flex-col gap-2.5 rounded-[14px] border bg-card p-4 shadow-card"
                    data-testid="reorder-request-bar"
                >
                    <h2 class="text-base font-semibold">Ask for these</h2>
                    <p class="text-[13px]">
                        <template v-if="!ticked.length"
                            >Tick suggestions to ask for them in a purchase
                            request.</template
                        >
                        <template v-else
                            >{{ ticked.length }} ticked<template
                                v-if="oneLocation"
                            >
                                · {{ tickedRows[0].location }}</template
                            ></template
                        >
                    </p>
                    <p
                        v-for="row in tickedRows"
                        :key="row.key"
                        class="rounded-xl bg-card-quiet px-2.5 py-2 text-[12.5px]"
                    >
                        {{ row.itemName }} · {{ suggestedText(row) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Press <strong>Request these</strong> at the top. It
                        opens a purchase request for one location; it is not
                        sent to the supplier until approved.
                    </p>
                    <Button
                        type="button"
                        variant="secondary"
                        class="h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:h-9"
                        :disabled="!ticked.length"
                        @click="ticked = []"
                        >Clear ticks</Button
                    >
                </section>
                <section
                    class="flex flex-col gap-2 rounded-[14px] border bg-card p-4 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">
                        How it is worked out
                    </h2>
                    <p
                        class="text-[12.5px] leading-relaxed"
                        data-testid="reorder-method"
                    >
                        Suggested = reorder level − on hand − on order −
                        incoming +
                        {{ suggestions.lookBackDays }}-day average use × lead
                        time, rounded up to whole packs and at least the
                        supplier's minimum order. Where a maximum is set, the
                        maximum is used instead of the reorder level.
                    </p>
                    <p
                        class="text-[12.5px] text-muted-foreground"
                        data-testid="reorder-sold-note"
                    >
                        Sold counts what was dispensed to patients from this
                        location, OTC included. Treatment-room use is not a sale
                        and is not counted. Medicine returned after dispensing
                        is not taken off. The suggested quantity still uses the
                        {{ suggestions.lookBackDays }}-day average of dispensing
                        and treatment use, as before.
                    </p>
                    <p
                        v-if="!suggestions.canSeeCost"
                        class="text-[12.5px] text-muted-foreground"
                        data-testid="price-hidden-note"
                    >
                        Estimated costs are shown only to a Director or Finance
                        Officer.
                    </p>
                    <Button
                        as-child
                        variant="secondary"
                        class="h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:h-9"
                        ><a href="/inventory/stock-health"
                            >Stock health</a
                        ></Button
                    >
                    <Button
                        as-child
                        variant="secondary"
                        class="h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:h-9"
                        ><a href="/inventory/branch-replenishment"
                            >Stock other branches need</a
                        ></Button
                    >
                </section>
            </aside>
        </div>
    </main>
</template>
