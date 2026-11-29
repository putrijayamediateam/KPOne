<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ArrowLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import { ActionLink } from '@/components/ui/action-link';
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
const methodOpen = ref(false);
const toggleRow = (key: string) => {
    openRows.value = { ...openRows.value, [key]: !openRows.value[key] };
};
const rowGrid =
    'grid grid-cols-[76px_minmax(0,1fr)] items-center gap-x-3 sm:grid-cols-[76px_minmax(200px,2fr)_minmax(90px,0.8fr)_minmax(90px,0.8fr)_minmax(150px,1.3fr)]';
const tickedRows = computed(() =>
    props.suggestions.rows.filter((row) => ticked.value.includes(row.key)),
);
const oneLocation = computed(
    () =>
        new Set(tickedRows.value.map((row) => row.locationPublicId)).size <= 1,
);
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
        class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 text-sm lg:px-8"
    >
        <ActionLink
            href="/inventory"
            variant="ghost"
            class="-ml-3 min-h-11 self-start"
            ><ArrowLeft class="size-4" aria-hidden="true" />
            Inventory</ActionLink
        >
        <PageHeader
            title="Reorder suggestions"
            :description="`${suggestions.branchName} · Stock at or below its reorder level, with a suggested order. Nothing is ordered from this page.`"
        />
        <button
            type="button"
            class="inline-flex min-h-11 w-fit cursor-pointer items-center gap-2 rounded-full bg-muted px-4 text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
            :aria-expanded="methodOpen"
            aria-controls="reorder-method-notes"
            @click="methodOpen = !methodOpen"
        >
            <ChevronRight
                class="size-4 shrink-0 transition-transform"
                :class="methodOpen ? 'rotate-90' : ''"
                aria-hidden="true"
            />
            How it is worked out
        </button>
        <p
            v-show="methodOpen"
            id="reorder-method-notes"
            class="rounded-xl bg-card-quiet p-4 text-sm leading-relaxed"
            data-testid="reorder-method"
        >
            Suggested = reorder level − on hand − on order − incoming +
            {{ suggestions.lookBackDays }}-day average use × lead time, rounded
            up to whole packs and at least the supplier's minimum order. Where a
            maximum is set, the maximum is used instead of the reorder level.
        </p>
        <p
            v-show="methodOpen"
            class="text-sm text-muted-foreground"
            data-testid="reorder-sold-note"
        >
            Sold counts what was dispensed to patients from this location, OTC
            included. Treatment-room use is not a sale and is not counted.
            Medicine returned after dispensing is not taken off. The suggested
            quantity still uses the {{ suggestions.lookBackDays }}-day average
            of dispensing and treatment use, as before.
        </p>
        <p
            v-if="!suggestions.canSeeCost"
            class="text-sm text-muted-foreground"
            data-testid="price-hidden-note"
        >
            Estimated costs are shown only to a Director or Finance Officer.
        </p>

        <form
            class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4 shadow-card sm:p-5"
            role="search"
            @submit.prevent="visit()"
        >
            <label
                class="grid min-w-0 basis-full gap-2 text-[13px] font-medium sm:flex-1 sm:basis-auto"
                >Search SKU, item or location
                <Input v-model="q" maxlength="100" class="h-11 lg:h-9" />
            </label>
            <label class="grid gap-2 text-[13px] font-medium"
                >Show
                <select
                    v-model="need"
                    class="h-11 rounded-md border bg-background px-3 lg:h-9"
                >
                    <option value="order">Only rows that need ordering</option>
                    <option value="all">All low-stock rows</option>
                </select>
            </label>
            <Button type="submit" variant="outline" class="h-11 lg:h-9"
                >Search</Button
            >
        </form>

        <div
            v-if="suggestions.canRequest && suggestions.rows.some(needsOrder)"
            class="flex flex-wrap items-center gap-3 rounded-xl border bg-card p-4 shadow-card"
            data-testid="reorder-request-bar"
        >
            <p class="min-w-0 flex-1 text-sm">
                <template v-if="!ticked.length"
                    >Tick suggestions to ask for them in a purchase
                    request.</template
                >
                <template v-else-if="oneLocation"
                    >{{ ticked.length }}
                    {{ ticked.length === 1 ? 'suggestion' : 'suggestions' }}
                    ticked.</template
                >
                <template v-else
                    >A request is for one location. Tick suggestions of one
                    location only.</template
                >
            </p>
            <Button
                type="button"
                class="min-h-11 w-full sm:w-auto lg:min-h-9"
                :disabled="!ticked.length || !oneLocation"
                data-testid="reorder-request-these"
                @click="requestThese"
                >Request these</Button
            >
        </div>

        <p
            v-if="suggestions.rows.length === 0"
            class="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground shadow-card"
        >
            {{
                suggestions.filters.need === 'order'
                    ? 'Nothing needs ordering at this branch.'
                    : 'No stock is at or below its reorder level at this branch.'
            }}
        </p>
        <ul
            v-else
            class="divide-y overflow-hidden rounded-[14px] border bg-card shadow-card"
            aria-label="Reorder suggestions"
        >
            <li
                class="hidden border-b px-4 py-2.5 text-[11.5px] font-medium text-muted-foreground sm:grid sm:px-5"
                :class="rowGrid"
                aria-hidden="true"
            >
                <span></span><span>Item</span><span>On hand</span
                ><span>Reorder at</span><span>Suggested</span>
            </li>
            <li
                v-for="row in suggestions.rows"
                :key="row.key"
                class="min-h-[50px] gap-y-2 px-4 py-2 sm:px-5"
                :class="rowGrid"
            >
                <div class="flex items-center gap-1">
                    <label
                        v-if="suggestions.canRequest && needsOrder(row)"
                        class="-m-3 flex size-11 shrink-0 items-center justify-center lg:-m-2 lg:size-8"
                    >
                        <input
                            v-model="ticked"
                            type="checkbox"
                            class="size-5 lg:size-4"
                            :value="row.key"
                            :aria-label="`Ask for ${row.skuCode} at ${row.location}`"
                        />
                    </label>
                    <button
                        type="button"
                        class="ml-auto flex size-8 cursor-pointer items-center justify-center rounded-lg text-muted-foreground hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:size-11"
                        :aria-expanded="openRows[row.key] === true"
                        :aria-label="`${openRows[row.key] ? 'Hide' : 'Show'} details for ${row.skuCode} at ${row.location}`"
                        @click="toggleRow(row.key)"
                    >
                        <ChevronRight
                            class="size-4 transition-transform"
                            :class="openRows[row.key] ? 'rotate-90' : ''"
                            aria-hidden="true"
                        />
                    </button>
                </div>
                <div class="min-w-0">
                    <p class="font-medium break-words">
                        {{ row.skuCode }} · {{ row.itemName }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ row.location }}
                        <span
                            v-if="row.onHand === '0.000'"
                            class="ml-1 inline-flex items-center gap-1.5 rounded-lg bg-destructive/10 px-2 py-0.5 text-xs font-semibold text-destructive"
                            data-testid="out-of-stock"
                            ><span
                                class="size-1.5 rounded-full bg-current"
                                aria-hidden="true"
                            ></span
                            >Out of stock</span
                        >
                    </p>
                </div>
                <p class="hidden text-[13px] tabular-nums sm:block">
                    {{ quantity(row.onHand, row.stockUnit) }}
                </p>
                <p class="hidden text-[13px] tabular-nums sm:block">
                    {{ quantity(row.reorderLevel, row.stockUnit) }}
                </p>
                <div class="min-w-0 max-sm:col-start-2">
                    <p
                        v-if="row.coveredByOrders"
                        class="inline-flex rounded-lg bg-muted px-2 py-0.5 text-[12.5px] font-semibold"
                    >
                        Covered by orders
                    </p>
                    <p
                        v-else-if="row.suggestedQuantity === '0.000'"
                        class="inline-flex rounded-lg bg-muted px-2 py-0.5 text-[12.5px] font-semibold"
                    >
                        At reorder level, no order needed
                    </p>
                    <template v-else>
                        <p class="text-[12.5px] text-muted-foreground">
                            Suggested order
                        </p>
                        <p class="font-semibold tabular-nums">
                            <template v-if="row.suggestedPacks !== null">
                                {{ row.suggestedPacks }}
                                {{
                                    row.suggestedPacks === 1 ? 'pack' : 'packs'
                                }}
                                (=
                                {{
                                    quantity(
                                        row.suggestedQuantity,
                                        row.stockUnit,
                                    )
                                }})
                            </template>
                            <template v-else>{{
                                quantity(row.suggestedQuantity, row.stockUnit)
                            }}</template>
                        </p>
                    </template>
                </div>

                <dl
                    v-show="openRows[row.key]"
                    class="col-span-full grid gap-x-6 gap-y-1 pb-2 text-sm min-[480px]:grid-cols-2 lg:grid-cols-4"
                >
                    <div>
                        <dt class="text-muted-foreground">On hand (usable)</dt>
                        <dd class="tabular-nums">
                            {{ quantity(row.onHand, row.stockUnit) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Reorder level</dt>
                        <dd class="tabular-nums">
                            {{ quantity(row.reorderLevel, row.stockUnit) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Maximum</dt>
                        <dd v-if="row.maxLevel !== null" class="tabular-nums">
                            {{ quantity(row.maxLevel, row.stockUnit) }}
                        </dd>
                        <dd v-else class="text-muted-foreground">Not set</dd>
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
                            Average use a day ({{ suggestions.lookBackDays }}
                            days)
                        </dt>
                        <dd class="tabular-nums">
                            {{ quantity(row.averageDailyUse, row.stockUnit) }}
                        </dd>
                    </div>
                    <div data-testid="reorder-sold">
                        <dt class="text-muted-foreground">Sold (dispensed)</dt>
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
                                    <span class="w-16 text-muted-foreground"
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
                                    ><template v-if="index > 0"> · </template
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
                    class="col-span-full pb-2 text-sm text-muted-foreground"
                >
                    No preferred supplier: set one in
                    <a
                        href="/inventory/supplier-terms"
                        class="text-link underline underline-offset-4"
                        >Supplier price list</a
                    >. The suggestion is in whole stock units with no lead time.
                </p>
            </li>
        </ul>
        <CompactPagination
            v-if="suggestions.total > 0"
            :current-page="suggestions.page"
            :last-page="suggestions.lastPage"
            :total="suggestions.total"
            @change="(page) => visit(page)"
        />
    </main>
</template>
