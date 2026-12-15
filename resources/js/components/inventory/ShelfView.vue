<script setup lang="ts">
/**
 * Inventory rebuild, Menu 1 (owner, 15 Dec 2026): the shelf view lays the loaded batches out by place, earliest expiry
 * first, and marks the batch to take first for each medicine at each place. Read only; it shows the same rows as Live
 * stock, so it changes nothing and needs no new data.
 */
import { computed } from 'vue';
import type { StockBatchRow } from '@/components/inventory/LiveStockTable.vue';
import { StatusBadge } from '@/components/ui/status';

const props = defineProps<{
    rows: StockBatchRow[];
    holdLabel: (row: StockBatchRow) => string;
}>();

const text = (row: StockBatchRow, key: string) => String(row[key] ?? '');
const name = (row: StockBatchRow) =>
    text(row, 'medicineName') || text(row, 'itemName');
// Dates arrive formatted ("31 Jul 2028"), so order by the parsed date.
const time = (row: StockBatchRow) => Date.parse(text(row, 'expiryDate')) || 0;
const sorted = computed(() =>
    [...props.rows].sort(
        (a, b) =>
            text(a, 'location').localeCompare(text(b, 'location')) ||
            time(a) - time(b) ||
            name(a).localeCompare(name(b)),
    ),
);
// First expiry first: the earliest usable batch of each medicine at each place is the one to take.
const takeFirst = computed(() => {
    const first = new Map<string, StockBatchRow>();

    for (const row of sorted.value) {
        const key = `${text(row, 'location')}|${text(row, 'skuCode')}`;

        if (row.available === true && !first.has(key)) {
            first.set(key, row);
        }
    }

    return new Set(first.values());
});
const places = computed(() => {
    const byPlace = new Map<string, StockBatchRow[]>();

    for (const row of sorted.value) {
        const place = text(row, 'location');
        byPlace.set(place, [...(byPlace.get(place) ?? []), row]);
    }

    return [...byPlace.entries()].map(([place, rows]) => ({ place, rows }));
});
</script>

<template>
    <section aria-label="Shelf view" data-testid="shelf-view">
        <p class="mb-2 text-[13px] text-muted-foreground">
            By place, earliest expiry first. "Take first" marks the batch to use
            first for each medicine at each place.
        </p>
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            <article
                v-for="shelf in places"
                :key="shelf.place"
                class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                data-testid="shelf-card"
            >
                <h3 class="mb-2 font-semibold">
                    {{ shelf.place }}
                    <span class="text-xs font-normal text-muted-foreground"
                        >{{ shelf.rows.length }} batches</span
                    >
                </h3>
                <ul class="grid gap-2">
                    <li
                        v-for="(row, index) in shelf.rows"
                        :key="`${text(row, 'skuCode')}-${text(row, 'batchNumber')}-${index}`"
                        class="rounded-xl bg-muted/60 px-3 py-2 text-[13px]"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <span class="min-w-0 truncate font-medium">{{
                                name(row)
                            }}</span>
                            <span
                                class="shrink-0 font-semibold whitespace-nowrap tabular-nums"
                                >{{ text(row, 'quantity') }}
                                {{ text(row, 'stockUnit') }}</span
                            >
                        </div>
                        <div
                            class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
                        >
                            <span class="font-mono">{{
                                text(row, 'batchNumber')
                            }}</span>
                            <span
                                :class="
                                    row.expired
                                        ? 'font-semibold text-destructive'
                                        : ''
                                "
                                >Expires {{ text(row, 'expiryDate') }}</span
                            >
                            <StatusBadge
                                v-if="takeFirst.has(row)"
                                status="available"
                                label="Take first"
                                tone="success"
                                dot
                            />
                            <StatusBadge
                                v-else-if="row.available !== true"
                                status="inactive"
                                :label="holdLabel(row)"
                            />
                        </div>
                    </li>
                </ul>
            </article>
        </div>
    </section>
</template>
