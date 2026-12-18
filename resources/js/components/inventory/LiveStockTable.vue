<script setup lang="ts">
/**
 * Inventory rebuild, Menu 1 (owner, 15 Dec 2026): Live stock lists one row per medicine (STK-66b pick C) with its
 * batches inside, stock by location (a CA, CA Supervisor and Branch Manager see only their own branch; the server
 * decides), and the prototype's row buttons: Update stock, Move, History and Edit. Each button shows only to people
 * who may use it; the server still checks every action.
 */
import { ChevronDown, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import DifferenceRowMenu from '@/components/inventory/DifferenceRowMenu.vue';
import type { DifferenceState } from '@/components/inventory/ReportDifferenceSheet.vue';
import { ActionLink } from '@/components/ui/action-link';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { StatusBadge } from '@/components/ui/status';

export type StockPlace = { key: string; label: string; own: boolean };
export type StockGroup = {
    skuCode: string;
    skuPublicId?: string;
    itemName: string;
    medicineName: string | null;
    stockUnit: string;
    quantity: string;
    batchCount: number;
    earliestExpiry: string | null;
    expired: boolean;
    byPlace?: Record<
        string,
        { quantity: string; state: PlaceState; daysLeft?: number | null }
    >;
};
/** Risk at one place, from its reorder and maximum levels (worked out on the server). */
export type PlaceState = 'out' | 'low' | 'soon' | 'ok' | 'over' | 'none';
export type StockBatchRow = Record<
    string,
    string | boolean | null | undefined | DifferenceState
> & { difference?: DifferenceState; holdReason?: string | null };

const props = defineProps<{
    groups: StockGroup[];
    rows: StockBatchRow[];
    places: StockPlace[];
    can: {
        report: boolean;
        count: boolean;
        writeOff: boolean;
        recordUsage: boolean;
        move: boolean;
        edit: boolean;
    };
    holdLabel: (row: StockBatchRow) => string;
}>();
const emit = defineEmits<{
    report: [row: StockBatchRow, trigger: HTMLElement | null];
    move: [group: StockGroup];
    history: [group: StockGroup];
}>();

const open = ref<Set<string>>(new Set());
function toggle(sku: string): void {
    const next = new Set(open.value);

    if (next.has(sku)) {
        next.delete(sku);
    } else {
        next.add(sku);
    }

    open.value = next;
}
const batchesOf = (sku: string) =>
    props.rows.filter((row) => row.skuCode === sku);
// Owner, 15 Dec 2026 (option B): every place by its full name, coloured by how much stock is left there, with its
// days of stock in the chip (owner pick A).
const STATES: Record<PlaceState, { label: string; chip: string; dot: string }> =
    {
        out: {
            label: 'Out of stock',
            dot: 'bg-red-500',
            chip: 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300',
        },
        low: {
            label: 'Low: at or below the reorder level',
            dot: 'bg-orange-500',
            chip: 'bg-orange-100 text-orange-800 dark:bg-orange-500/15 dark:text-orange-300',
        },
        soon: {
            label: 'Reorder soon',
            dot: 'bg-yellow-400',
            chip: 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-300',
        },
        ok: {
            label: 'Enough stock',
            dot: 'bg-emerald-500',
            chip: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300',
        },
        over: {
            label: 'Too much: above the maximum level',
            dot: 'bg-violet-500',
            chip: 'bg-violet-100 text-violet-800 dark:bg-violet-500/15 dark:text-violet-300',
        },
        none: {
            label: 'No reorder level set',
            dot: 'bg-muted-foreground/50',
            chip: 'bg-muted text-foreground',
        },
    };
const legend = (['out', 'low', 'soon', 'ok', 'over', 'none'] as const).map(
    (state) => ({ state, ...STATES[state] }),
);
const at = (group: StockGroup, key: string) =>
    group.byPlace?.[key] ?? { quantity: '0', state: 'out' as PlaceState };
// Days of stock: on hand over the last 90 days' average daily use; none when nothing was used.
const daysText = (left?: number | null) =>
    left === null || left === undefined
        ? 'No use in 90 days'
        : left === 1
          ? '1 day'
          : `${left.toLocaleString('en-MY')} days`;
const hasUpdate = computed(
    () => props.can.count || props.can.writeOff || props.can.recordUsage,
);
const q = (group: StockGroup) => encodeURIComponent(group.skuCode);
const name = (group: StockGroup) => group.medicineName ?? group.itemName;
function detail(group: StockGroup): string {
    const parts = group.itemName.split(' · ');

    return [group.skuCode, parts[2], parts[3]].filter(Boolean).join(' · ');
}
const columns = 6;
</script>
<template>
    <div>
        <ul
            class="mb-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground"
            aria-label="Stock level colours"
        >
            <li
                v-for="item in legend"
                :key="item.state"
                class="inline-flex items-center gap-1.5"
            >
                <span class="size-2.5 rounded-full" :class="item.dot" />{{
                    item.label
                }}
            </li>
        </ul>
        <div
            class="overflow-x-auto rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
        >
            <table class="w-full text-sm" aria-label="Live stock">
                <thead class="text-xs text-muted-foreground">
                    <tr class="border-b border-border/60">
                        <th scope="col" class="px-3 py-3 text-left font-medium">
                            Medicine
                        </th>
                        <th
                            scope="col"
                            class="px-3 py-3 text-right font-medium"
                        >
                            On hand
                        </th>
                        <th scope="col" class="px-3 py-3 text-left font-medium">
                            Stock by location
                        </th>
                        <th scope="col" class="px-3 py-3 text-left font-medium">
                            Earliest expiry
                        </th>
                        <th scope="col" class="px-3 py-3 text-left font-medium">
                            Batches
                        </th>
                        <th
                            scope="col"
                            class="px-3 py-3 text-right font-medium"
                        >
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="group in groups" :key="group.skuCode">
                        <tr
                            class="cursor-pointer border-b border-border/40 hover:bg-muted"
                            data-testid="live-stock-row"
                            @click="toggle(group.skuCode)"
                        >
                            <td
                                class="w-[30%] max-w-[22rem] min-w-[14rem] px-3 py-3"
                            >
                                <div class="flex min-w-0 items-start gap-2">
                                    <button
                                        type="button"
                                        class="mt-0.5 shrink-0 rounded text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        :aria-expanded="open.has(group.skuCode)"
                                        :aria-label="`${open.has(group.skuCode) ? 'Hide' : 'Show'} batches of ${name(group)}`"
                                        @click.stop="toggle(group.skuCode)"
                                    >
                                        <ChevronDown
                                            v-if="open.has(group.skuCode)"
                                            class="size-4"
                                        />
                                        <ChevronRight v-else class="size-4" />
                                    </button>
                                    <div class="min-w-0">
                                        <span
                                            class="block truncate font-medium"
                                            :title="group.itemName"
                                            >{{ name(group) }}</span
                                        >
                                        <span
                                            class="block truncate text-xs text-muted-foreground"
                                            >{{ detail(group)
                                            }}{{
                                                group.medicineName == null
                                                    ? ' · Not linked to a medicine'
                                                    : ''
                                            }}</span
                                        >
                                    </div>
                                </div>
                            </td>
                            <td
                                class="px-3 py-3 text-right font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{ group.quantity }} {{ group.stockUnit }}
                            </td>
                            <td class="px-3 py-3">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="place in places"
                                        :key="place.key"
                                        class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap tabular-nums"
                                        :class="
                                            STATES[at(group, place.key).state]
                                                .chip
                                        "
                                        :title="`${place.label}: ${at(group, place.key).quantity} ${group.stockUnit} · ${STATES[at(group, place.key).state].label} · ${daysText(at(group, place.key).daysLeft)}`"
                                        :data-state="at(group, place.key).state"
                                        ><span
                                            class="mr-1.5 inline-block size-2 rounded-full"
                                            :class="
                                                STATES[
                                                    at(group, place.key).state
                                                ].dot
                                            "
                                            aria-hidden="true"
                                        />{{ place.label }}
                                        {{ at(group, place.key).quantity
                                        }}<template
                                            v-if="
                                                at(group, place.key).daysLeft !=
                                                null
                                            "
                                            ><span class="mx-1 opacity-50"
                                                >·</span
                                            >{{
                                                at(group, place.key).daysLeft
                                            }}d</template
                                        ></span
                                    >
                                </div>
                            </td>
                            <td class="px-3 py-3 text-[13px] whitespace-nowrap">
                                <span
                                    :class="
                                        group.expired
                                            ? 'font-semibold text-destructive'
                                            : ''
                                    "
                                    >{{ group.earliestExpiry ?? '—' }}</span
                                >
                            </td>
                            <td
                                class="px-3 py-3 text-[13px] text-muted-foreground"
                            >
                                {{ group.batchCount }}
                            </td>
                            <td
                                class="px-3 py-2 text-right whitespace-nowrap"
                                @click.stop
                            >
                                <div class="inline-flex items-center gap-1">
                                    <DropdownMenu v-if="hasUpdate">
                                        <DropdownMenuTrigger as-child>
                                            <button
                                                type="button"
                                                class="min-h-9 rounded-full bg-primary px-3 text-[13px] font-medium text-primary-foreground hover:bg-primary/90 max-lg:min-h-11"
                                                :aria-label="`Stock adjustment for ${name(group)}`"
                                            >
                                                Stock adjustment
                                            </button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                v-if="can.recordUsage"
                                                as-child
                                                ><a
                                                    :href="`/inventory/treatment-usage?view=stock&stock_q=${q(group)}`"
                                                    >Treatment room use</a
                                                ></DropdownMenuItem
                                            >
                                            <DropdownMenuItem
                                                v-if="can.count"
                                                as-child
                                                ><a
                                                    :href="`/inventory/counts?q=${q(group)}`"
                                                    >Count it</a
                                                ></DropdownMenuItem
                                            >
                                            <DropdownMenuItem
                                                v-if="can.writeOff"
                                                as-child
                                                ><a
                                                    :href="`/inventory/writeoffs?q=${q(group)}`"
                                                    >Damaged or expired (write
                                                    off)</a
                                                ></DropdownMenuItem
                                            >
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                    <button
                                        v-if="can.move"
                                        type="button"
                                        class="min-h-9 rounded-full bg-muted px-3 text-[13px] font-medium hover:bg-accent max-lg:min-h-11"
                                        :aria-label="`Move ${name(group)}`"
                                        @click="emit('move', group)"
                                    >
                                        Move
                                    </button>
                                    <button
                                        type="button"
                                        class="min-h-9 rounded-full bg-muted px-3 text-[13px] font-medium hover:bg-accent max-lg:min-h-11"
                                        :aria-label="`History of ${name(group)}`"
                                        @click="emit('history', group)"
                                    >
                                        History
                                    </button>
                                    <ActionLink
                                        v-if="can.edit"
                                        :href="`/inventory/skus?q=${q(group)}`"
                                        variant="secondary"
                                        class="min-h-9 rounded-full border-0 bg-muted px-3 hover:bg-accent max-lg:min-h-11"
                                        :aria-label="`Edit ${name(group)}`"
                                        >Edit</ActionLink
                                    >
                                </div>
                            </td>
                        </tr>
                        <tr
                            v-if="open.has(group.skuCode)"
                            class="border-b border-border/40 bg-muted/40"
                        >
                            <td :colspan="columns" class="px-3 py-3">
                                <table
                                    class="w-full text-[13px]"
                                    :aria-label="`Batches of ${name(group)}`"
                                >
                                    <thead
                                        class="text-xs text-muted-foreground"
                                    >
                                        <tr>
                                            <th
                                                scope="col"
                                                class="py-1 text-left font-medium"
                                            >
                                                Location
                                            </th>
                                            <th
                                                scope="col"
                                                class="py-1 text-left font-medium"
                                            >
                                                Batch
                                            </th>
                                            <th
                                                scope="col"
                                                class="py-1 text-left font-medium"
                                            >
                                                Expiry
                                            </th>
                                            <th
                                                scope="col"
                                                class="py-1 text-right font-medium"
                                            >
                                                Quantity
                                            </th>
                                            <th
                                                scope="col"
                                                class="py-1 pl-3 text-left font-medium"
                                            >
                                                Status
                                            </th>
                                            <th
                                                v-if="can.report"
                                                scope="col"
                                                class="py-1"
                                            >
                                                <span class="sr-only"
                                                    >Actions</span
                                                >
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="(row, index) in batchesOf(
                                                group.skuCode,
                                            )"
                                            :key="`${row.location}-${row.batchNumber}-${index}`"
                                        >
                                            <td class="py-1">
                                                {{ row.location }}
                                            </td>
                                            <td class="py-1 font-mono text-xs">
                                                {{ row.batchNumber }}
                                            </td>
                                            <td
                                                class="py-1"
                                                :class="
                                                    row.expired
                                                        ? 'font-semibold text-destructive'
                                                        : ''
                                                "
                                            >
                                                {{ row.expiryDate }}
                                            </td>
                                            <td
                                                class="py-1 text-right tabular-nums"
                                            >
                                                {{ row.quantity }}
                                                {{ row.stockUnit }}
                                            </td>
                                            <td class="py-1 pl-3">
                                                <StatusBadge
                                                    :status="
                                                        row.available
                                                            ? 'available'
                                                            : 'inactive'
                                                    "
                                                    :label="holdLabel(row)"
                                                />
                                                <StatusBadge
                                                    v-if="
                                                        row.difference
                                                            ?.openCount
                                                    "
                                                    status="count_open"
                                                    label="Count open"
                                                    tone="neutral"
                                                    dot
                                                    class="ml-1"
                                                />
                                            </td>
                                            <td
                                                v-if="can.report"
                                                class="py-1 text-right"
                                            >
                                                <DifferenceRowMenu
                                                    v-if="row.difference"
                                                    :difference="row.difference"
                                                    :label="name(group)"
                                                    @report="
                                                        (trigger) =>
                                                            emit(
                                                                'report',
                                                                row,
                                                                trigger,
                                                            )
                                                    "
                                                />
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>
</template>
