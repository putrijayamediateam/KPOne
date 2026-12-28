<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowDownUp,
    ChevronDown,
    List,
    Lock,
    ScanBarcode,
    Search,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import StockAdjustmentDialog from '@/components/inventory/StockAdjustmentDialog.vue';
import StockMovementDialog from '@/components/inventory/StockMovementDialog.vue';
import type { MovementTarget } from '@/components/inventory/StockMovementDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * Owner, 18 Dec 2026 (3:39pm): the Stock list as drawn in the prototype. A branch dropdown (locked to the person's branch
 * without the all-branches permission), Stock take and Stock adjustment, four tiles, and one row per medicine that opens
 * to its batches. Value at cost is sent and shown only to cost holders. Movement opens the medicine's (or batch's) pop-up, as in the prototype.
 */
export type StockListBatch = {
    batch: string;
    // Supplier of the purchase order the batch was first received on; null for opening stock.
    supplier: string | null;
    expiry: string;
    held: boolean;
    quantity: number;
    split: Array<{ place: string; quantity: number }>;
    dispenseFirst: boolean;
};
export type StockListProduct = {
    code: string;
    name: string;
    form: string;
    unit: string;
    controlled: boolean;
    onHand: number;
    perDay: number;
    daysLeft: number | null;
    firstExpiry: string | null;
    batches: StockListBatch[];
    valueSen?: number | null;
};
export type StockList = {
    branch: string;
    places: Array<{ value: string; label: string }>;
    locked: boolean;
    today: string;
    canCost: boolean;
    tiles: {
        products: number;
        under14: number;
        expiringBatches: number;
        valueSen?: number;
    };
    products: StockListProduct[];
    // Active items with nothing in the chosen place.
    noStock: Array<
        Pick<StockListProduct, 'code' | 'name' | 'controlled' | 'perDay'>
    >;
};

const props = defineProps<{
    list: StockList;
    canTake: boolean;
    canAdjust: boolean;
    // Run test (owner, 21 Dec 2026): with the branch, Stock adjustment opens the prototype's pop-up here.
    expectedBranchId?: number | null;
    canDownload?: boolean;
}>();

const movement = ref<MovementTarget | null>(null);
const adjusting = ref(false);

const open = ref<string | null>(null);
const toggle = (code: string): void => {
    open.value = open.value === code ? null : code;
};

const placeLabel = computed(
    () =>
        props.list.places.find((p) => p.value === props.list.branch)?.label ??
        '',
);
const scopeName = computed(() =>
    props.list.branch === 'all' ? 'all branches' : placeLabel.value,
);
function chooseBranch(event: Event): void {
    router.get(
        '/inventory',
        { branch: (event.target as HTMLSelectElement).value },
        { preserveScroll: true },
    );
}

const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];
function monthLabel(date: string | null): string {
    if (!date) {
        return '—';
    }

    const [year, month] = date.split('-');

    return `${MONTHS[Number(month) - 1]} ${year}`;
}
// Months from today to the expiry month, as the prototype colours it: red within 3, amber within 6, green after.
function monthsLeft(date: string): number {
    const [y, m] = date.split('-').map(Number);
    const [ty, tm] = props.list.today.split('-').map(Number);

    return (y - ty) * 12 + (m - tm);
}
function expiryTone(date: string | null): string {
    if (!date) {
        return 'bg-muted text-muted-foreground';
    }

    const left = monthsLeft(date);

    if (left <= 3) {
        return 'bg-[#c7141f]/10 text-[#c7141f] dark:text-red-300';
    }

    if (left <= 6) {
        return 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300';
    }

    return 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/12 dark:text-emerald-300';
}
function daysTone(days: number | null): string {
    if (days === null) {
        return 'text-muted-foreground';
    }

    if (days < 14) {
        return 'text-[#c7141f] dark:text-red-400';
    }

    return days < 30
        ? 'text-[#8a5a00] dark:text-amber-300'
        : 'text-[#1d7a3a] dark:text-emerald-400';
}
function daysBar(days: number | null): string {
    if (days === null) {
        return 'bg-transparent';
    }

    if (days < 14) {
        return 'bg-[#c7141f]';
    }

    return days < 30 ? 'bg-[#8a5a00]' : 'bg-[#1d7a3a]';
}
// Owner, 28 Dec 2026 (card A): search by name or code, and pills that narrow the list. Filtered in the browser: the list is already whole (up to 600 products).
const query = ref('');
const show = ref<'all' | 'none' | 'low' | 'expiring' | 'held' | 'controlled'>(
    'all',
);
const sort = ref('name');
// Same 3 months as the "Batches expiring" tile; worked out in UTC so the date does not shift with the browser's zone.
const soon = computed(() => {
    const date = new Date(`${props.list.today}T00:00:00Z`);
    date.setUTCMonth(date.getUTCMonth() + 3);

    return date.toISOString().slice(0, 10);
});
const tests = {
    all: (p: StockListProduct) => p.onHand > 0,
    none: (p: StockListProduct) => p.onHand === 0,
    low: (p: StockListProduct) =>
        p.onHand > 0 && p.daysLeft !== null && p.daysLeft < 14,
    expiring: (p: StockListProduct) =>
        p.batches.some((b) => b.expiry < soon.value),
    held: (p: StockListProduct) => p.batches.some((b) => b.held),
    controlled: (p: StockListProduct) => p.controlled,
};
const everything = computed<StockListProduct[]>(() => [
    ...props.list.products,
    ...props.list.noStock.map((p) => ({
        ...p,
        form: '',
        unit: '',
        onHand: 0,
        daysLeft: p.perDay > 0 ? 0 : null,
        firstExpiry: null,
        batches: [],
    })),
]);
const pills = computed(() =>
    (
        [
            ['all', 'All'],
            ['none', 'No stock'],
            ['low', 'Low stock'],
            ['expiring', 'Expiring soon'],
            ['held', 'On hold'],
            ['controlled', 'Controlled'],
        ] as const
    ).map(([key, label]) => ({
        key,
        label,
        count: everything.value.filter(tests[key]).length,
    })),
);
const sorts = computed(() => [
    { value: 'name', label: 'Name A–Z' },
    { value: 'days', label: 'Fewest days left' },
    { value: 'expiry', label: 'First expiry' },
    ...(props.list.canCost ? [{ value: 'value', label: 'Highest value' }] : []),
]);
const order: Record<
    string,
    (a: StockListProduct, b: StockListProduct) => number
> = {
    name: () => 0,
    days: (a, b) => (a.daysLeft ?? 1e9) - (b.daysLeft ?? 1e9),
    expiry: (a, b) =>
        (a.firstExpiry ?? '9999').localeCompare(b.firstExpiry ?? '9999'),
    value: (a, b) => (b.valueSen ?? -1) - (a.valueSen ?? -1),
};
const shown = computed(() => {
    const words = query.value.trim().toLowerCase();

    // A search on All also finds items that ran out, so they never look missing.
    return everything.value
        .filter(
            (p) =>
                (tests[show.value](p) || (show.value === 'all' && words)) &&
                `${p.name} ${p.code}`.toLowerCase().includes(words),
        )
        .sort(
            (a, b) =>
                order[sort.value](a, b) ||
                a.name.localeCompare(b.name) ||
                a.code.localeCompare(b.code),
        );
});
const num = (value: number): string =>
    value.toLocaleString('en-MY', { maximumFractionDigits: 3 });
const rm = (sen: number | null | undefined): string =>
    sen === null || sen === undefined
        ? '—'
        : `RM ${(sen / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
function unitLabel(product: StockListProduct): string {
    const unit = product.unit.toLowerCase();

    return `${num(product.onHand)} ${unit}${product.onHand === 1 || unit.endsWith('s') ? '' : 's'}`;
}
</script>

<template>
    <div class="flex min-w-0 flex-col gap-4" data-testid="stock-list-board">
        <div class="flex flex-wrap items-center gap-2.5">
            <label class="flex items-center gap-2">
                <span class="sr-only">Branch</span>
                <span class="relative inline-flex">
                    <select
                        :value="list.branch"
                        :disabled="list.locked"
                        class="h-10 min-w-[190px] cursor-pointer appearance-none rounded-full border border-primary/35 bg-card pr-10 pl-4 text-[14px] font-semibold shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,122,255,0.12)] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default disabled:border-border disabled:bg-muted disabled:shadow-none"
                        aria-label="Branch"
                        data-testid="stock-branch"
                        @change="chooseBranch"
                    >
                        <option
                            v-for="place in list.places"
                            :key="place.value"
                            :value="place.value"
                        >
                            {{ place.label }}
                        </option>
                    </select>
                    <Lock
                        v-if="list.locked"
                        class="pointer-events-none absolute top-1/2 right-3.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <ChevronDown
                        v-else
                        class="pointer-events-none absolute top-1/2 right-3.5 size-3.5 -translate-y-1/2 text-primary"
                        stroke-width="3"
                        aria-hidden="true"
                    />
                </span>
                <span v-if="list.locked" class="text-xs text-muted-foreground"
                    >Your branch only</span
                >
            </label>
            <span class="mr-auto" />
            <Link
                v-if="canTake"
                href="/inventory/counts?sheet=1"
                class="inline-flex min-h-11 items-center gap-2 rounded-full border border-primary/35 bg-card px-4 text-[14px] font-semibold text-primary hover:bg-primary/5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10"
                data-testid="stock-take"
                ><ScanBarcode class="size-4" aria-hidden="true" />Stock
                take</Link
            >
            <button
                v-if="canAdjust && expectedBranchId"
                type="button"
                class="inline-flex min-h-11 items-center gap-2 rounded-full bg-primary px-[18px] text-[14px] font-semibold text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10"
                data-testid="stock-adjustment"
                @click="adjusting = true"
            >
                <ArrowDownUp class="size-4" aria-hidden="true" />Stock
                adjustment
            </button>
            <Link
                v-else-if="canAdjust"
                href="/inventory/update-stock"
                class="inline-flex min-h-11 items-center gap-2 rounded-full bg-primary px-[18px] text-[14px] font-semibold text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10"
                data-testid="stock-adjustment"
                ><ArrowDownUp class="size-4" aria-hidden="true" />Stock
                adjustment</Link
            >
        </div>
        <slot name="tabs" />
        <slot name="waiting" />

        <div
            class="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-3"
            data-testid="stock-tiles"
        >
            <div class="rounded-[18px] bg-card px-4 py-3.5 shadow-card">
                <p class="text-2xl font-bold tabular-nums">
                    {{ list.tiles.products }}
                </p>
                <p class="text-xs text-muted-foreground">Products</p>
            </div>
            <div class="rounded-[18px] bg-card px-4 py-3.5 shadow-card">
                <p
                    class="text-2xl font-bold tabular-nums"
                    :class="
                        list.tiles.under14
                            ? 'text-[#c7141f] dark:text-red-400'
                            : 'text-[#1d7a3a] dark:text-emerald-400'
                    "
                >
                    {{ list.tiles.under14 }}
                </p>
                <p class="text-xs text-muted-foreground">
                    Under 14 days left, {{ scopeName }}
                </p>
            </div>
            <div class="rounded-[18px] bg-card px-4 py-3.5 shadow-card">
                <p
                    class="text-2xl font-bold tabular-nums"
                    :class="
                        list.tiles.expiringBatches
                            ? 'text-[#8a5a00] dark:text-amber-300'
                            : 'text-[#1d7a3a] dark:text-emerald-400'
                    "
                >
                    {{ list.tiles.expiringBatches }}
                </p>
                <p class="text-xs text-muted-foreground">
                    Batches expiring within 3 months
                </p>
            </div>
            <div
                v-if="list.canCost"
                class="rounded-[18px] bg-card px-4 py-3.5 shadow-card"
            >
                <p class="text-2xl font-bold tabular-nums">
                    {{ rm(list.tiles.valueSen) }}
                </p>
                <p class="text-xs text-muted-foreground">Stock value at cost</p>
            </div>
        </div>

        <section
            class="rounded-[18px] bg-card px-1.5 pt-1.5 pb-2.5 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="Stock list"
        >
            <div
                v-if="everything.length > 0"
                class="flex flex-wrap items-center gap-2.5 px-3 pt-2.5"
                data-testid="stock-filters"
            >
                <label class="relative w-full max-w-[320px] lg:max-w-[230px]">
                    <span class="sr-only">Search name or code</span>
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        v-model="query"
                        type="search"
                        placeholder="Search name or code"
                        class="h-10 w-full rounded-[10px] !border-[1px] border-0 border-black/15 bg-card pr-3 pl-9 text-[14px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:border-white/15"
                        data-testid="stock-search"
                    />
                </label>
                <div
                    class="relative flex flex-wrap gap-0.5 rounded-full bg-muted p-[3px]"
                    role="group"
                    aria-label="Show"
                >
                    <SlidingPill />
                    <button
                        v-for="pill in pills"
                        :key="pill.key"
                        type="button"
                        :aria-pressed="show === pill.key"
                        class="inline-flex min-h-11 items-center rounded-full px-3.5 text-[13px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            show === pill.key
                                ? 'bg-card text-foreground shadow-card'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :data-testid="`stock-show-${pill.key}`"
                        @click="show = pill.key"
                    >
                        {{ pill.label
                        }}<span
                            class="ml-1.5 rounded-full px-1.5 py-px text-xs font-medium tabular-nums"
                            :class="
                                show === pill.key
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-black/[0.06] dark:bg-white/10'
                            "
                            >{{ pill.count }}</span
                        >
                    </button>
                </div>
                <p
                    v-if="query.trim() || show !== 'all'"
                    class="text-xs text-muted-foreground"
                    aria-live="polite"
                >
                    {{ shown.length }}
                    {{ shown.length === 1 ? 'product' : 'products' }}
                </p>
                <div class="ml-auto w-[165px] max-sm:w-full">
                    <OperationalSelect
                        v-model="sort"
                        label="Sort"
                        :options="sorts"
                        trigger-class="h-10 rounded-[10px] border-0 !border-[1px] border-solid border-black/15 !bg-card px-2.5 text-[13px] font-normal shadow-none data-[size=default]:h-10 dark:border-white/15"
                    />
                </div>
            </div>
            <p
                v-if="shown.length === 0"
                class="px-4 py-6 text-[13px] text-muted-foreground"
            >
                {{
                    list.products.length === 0 && show === 'all' && !query
                        ? `No stock at ${scopeName} yet.`
                        : 'No matches. Try another name or code.'
                }}
            </p>
            <div v-else class="relative overflow-x-auto">
                <table class="w-full min-w-[820px] border-collapse text-[13px]">
                    <thead>
                        <tr class="text-left text-muted-foreground">
                            <th class="px-3.5 pt-3 pb-2 font-medium">
                                Product
                            </th>
                            <th class="px-2 pt-3 pb-2 text-right font-medium">
                                On hand
                            </th>
                            <th class="px-2 pt-3 pb-2 text-right font-medium">
                                Daily usage
                            </th>
                            <th
                                class="w-[170px] px-2 pt-3 pb-2 font-medium"
                                title="Stock ÷ average use a day, last 90 days"
                            >
                                Days left
                            </th>
                            <th class="px-2 pt-3 pb-2 font-medium">
                                First expiry
                            </th>
                            <th
                                v-if="list.canCost"
                                class="px-2 pt-3 pb-2 font-medium"
                            >
                                Value at cost
                            </th>
                            <th class="px-3 pt-3 pb-2">
                                <span class="sr-only">Movement</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="product in shown" :key="product.code">
                            <tr
                                class="cursor-pointer border-t border-border hover:bg-black/[0.035] dark:hover:bg-white/5"
                                :class="
                                    open === product.code
                                        ? 'bg-primary/[0.04]'
                                        : ''
                                "
                                :data-testid="`stock-row-${product.code}`"
                                @click="toggle(product.code)"
                            >
                                <td class="px-3.5 py-2.5">
                                    <button
                                        type="button"
                                        class="flex items-center gap-2 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        :aria-expanded="open === product.code"
                                        @click.stop="toggle(product.code)"
                                    >
                                        <span
                                            class="w-2.5 text-xs text-muted-foreground"
                                            aria-hidden="true"
                                            >{{
                                                open === product.code
                                                    ? '▾'
                                                    : '▸'
                                            }}</span
                                        ><span
                                            ><span class="block font-semibold"
                                                >{{ product.name
                                                }}<span
                                                    v-if="product.controlled"
                                                    class="ml-1.5 rounded-full border border-border px-2 py-px text-xs font-semibold text-muted-foreground"
                                                    >Controlled</span
                                                ></span
                                            ><span
                                                class="block text-xs text-muted-foreground"
                                                >{{ product.code }} ·
                                                {{ product.batches.length }}
                                                {{
                                                    product.batches.length === 1
                                                        ? 'batch'
                                                        : 'batches'
                                                }}</span
                                            ></span
                                        >
                                    </button>
                                </td>
                                <td
                                    class="px-2 py-2.5 text-right font-semibold whitespace-nowrap tabular-nums"
                                >
                                    <span
                                        v-if="product.onHand === 0"
                                        class="rounded-full bg-[#c7141f]/10 px-[9px] py-0.5 text-xs text-[#c7141f] dark:text-red-300"
                                        >No stock</span
                                    ><template v-else>{{
                                        unitLabel(product)
                                    }}</template>
                                </td>
                                <td
                                    class="px-2 py-2.5 text-right text-foreground/80 tabular-nums"
                                >
                                    {{
                                        product.perDay
                                            ? num(product.perDay)
                                            : '—'
                                    }}
                                </td>
                                <td class="px-2 py-2.5">
                                    <div class="flex items-center gap-2">
                                        <div
                                            class="h-1.5 flex-1 rounded-full bg-black/[0.07] dark:bg-white/10"
                                        >
                                            <div
                                                class="h-1.5 rounded-full"
                                                :class="
                                                    daysBar(product.daysLeft)
                                                "
                                                :style="{
                                                    width: `${Math.min(100, Math.round(((product.daysLeft ?? 0) / 90) * 100))}%`,
                                                }"
                                            />
                                        </div>
                                        <span
                                            class="min-w-14 font-semibold tabular-nums"
                                            :class="daysTone(product.daysLeft)"
                                            >{{
                                                product.daysLeft === null
                                                    ? 'No use'
                                                    : `${product.daysLeft} days`
                                            }}</span
                                        >
                                    </div>
                                </td>
                                <td class="px-2 py-2.5">
                                    <span
                                        v-if="product.firstExpiry"
                                        class="rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                                        :class="expiryTone(product.firstExpiry)"
                                        >{{
                                            monthLabel(product.firstExpiry)
                                        }}</span
                                    ><template v-else>—</template>
                                </td>
                                <td
                                    v-if="list.canCost"
                                    class="px-2 py-2.5 whitespace-nowrap tabular-nums"
                                >
                                    {{ rm(product.valueSen) }}
                                </td>
                                <td class="py-2.5 pr-3 pl-2 text-right">
                                    <button
                                        type="button"
                                        class="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-primary/35 bg-card px-3 py-[5px] text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-0"
                                        :data-testid="`stock-movement-${product.code}`"
                                        @click.stop="
                                            movement = { code: product.code }
                                        "
                                    >
                                        <List
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />Movement
                                    </button>
                                </td>
                            </tr>
                            <tr
                                v-if="open === product.code"
                                class="bg-primary/[0.04]"
                            >
                                <td
                                    :colspan="list.canCost ? 7 : 6"
                                    class="pt-0.5 pr-3.5 pb-3 pl-8"
                                >
                                    <p
                                        v-if="product.batches.length === 0"
                                        class="py-1.5 text-muted-foreground"
                                    >
                                        No batch with stock at {{ scopeName }}.
                                    </p>
                                    <div
                                        v-for="batch in product.batches"
                                        :key="`${batch.batch}-${batch.expiry}`"
                                        class="mt-1.5 flex flex-wrap items-center gap-3 rounded-xl bg-card px-3 py-2 shadow-[0_1px_2px_rgba(0,0,0,0.05)]"
                                        :data-testid="`stock-batch-${product.code}-${batch.batch}`"
                                    >
                                        <span
                                            class="min-w-0 flex-[1_1_170px] font-semibold"
                                            :title="`Batch ${batch.batch}`"
                                            >{{ product.code }}-{{
                                                batch.expiry.slice(2, 4)
                                            }}{{ batch.expiry.slice(5, 7) }}
                                            <span
                                                v-if="batch.held"
                                                class="ml-1.5 rounded-full bg-[#c7141f] px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-white"
                                                >On hold, do not dispense</span
                                            ><span
                                                v-else-if="batch.dispenseFirst"
                                                class="ml-1.5 rounded-full bg-primary px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-primary-foreground"
                                                >Dispense first</span
                                            ></span
                                        >
                                        <span
                                            class="flex-[0_1_120px] text-foreground/80"
                                            >{{ batch.supplier ?? '—' }}</span
                                        >
                                        <span
                                            class="rounded-full px-[9px] py-0.5 text-xs font-semibold"
                                            :class="expiryTone(batch.expiry)"
                                            >{{
                                                monthLabel(batch.expiry)
                                            }}</span
                                        >
                                        <span
                                            class="flex-[2_1_160px] text-xs text-muted-foreground"
                                            >{{
                                                batch.split
                                                    .map(
                                                        (part) =>
                                                            `${part.place} ${num(part.quantity)}`,
                                                    )
                                                    .join(' · ')
                                            }}</span
                                        >
                                        <span
                                            class="min-w-20 text-right font-semibold tabular-nums"
                                            >{{ num(batch.quantity) }}</span
                                        >
                                        <button
                                            type="button"
                                            class="inline-flex min-h-8 items-center rounded-full border border-primary/35 bg-card px-2.5 py-1 text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-0"
                                            @click="
                                                movement = {
                                                    code: product.code,
                                                    batch: batch.batch,
                                                }
                                            "
                                        >
                                            Movement
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>
        <StockMovementDialog
            :target="movement"
            :branch="list.branch"
            :places="list.places"
            :locked="list.locked"
            :can-adjust="canAdjust"
            :can-download="canDownload === true"
            @close="movement = null"
        />
        <StockAdjustmentDialog
            v-if="expectedBranchId"
            v-model:open="adjusting"
            :expected-branch-id="expectedBranchId"
        />
    </div>
</template>
