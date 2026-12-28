<script setup lang="ts">
/**
 * Owner, 18 Dec 2026 (from the prototype): Reorder levels is the second Stock tab. One row per medicine, a "Keep at
 * least N days" box, and one cell per place with OK, Below or Out and "level X · has Y". A changed number of days saves
 * level = days × each location's use a day (90 days) at the person's branch, and the Central store's level as its fixed
 * days of all branches' use; each save uses the existing reorder level save, with its lock version and idempotency key.
 */
import { Head, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import InventoryEmpty from '@/components/inventory/InventoryEmpty.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

type Editable = {
    locationPublicId: string;
    location: string;
    level: string | null;
    max: string | null;
    lockVersion: number | null;
    has: number;
    central: boolean;
    perDay: number;
};
type Row = {
    skuPublicId: string;
    code: string;
    name: string;
    unit: string;
    cells: Array<{
        place: string;
        level: number | null;
        has: number;
        state: 'ok' | 'below' | 'out' | 'none';
    }>;
    days: number | null;
    editable: Editable[];
};

const props = defineProps<{
    levels: {
        places: Array<{ value: string; label: string }>;
        rows: Row[];
        below: number;
        canEdit: boolean;
        centralDays: number;
        expectedBranchId: number;
    };
    errors?: Record<string, string>;
}>();

const num = (value: number): string =>
    value.toLocaleString('en-MY', { maximumFractionDigits: 3 });
const STATE: Record<string, { label: string; tone: string }> = {
    below: {
        label: 'Below',
        tone: 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300',
    },
    out: {
        label: 'Out',
        tone: 'bg-[#c7141f]/10 text-[#c7141f] dark:text-red-300',
    },
};

// Owner, 28 Dec 2026 (upgrade 2): one stock number per place, a chip only when below or out, search and pills.
const query = ref('');
const show = ref<'all' | 'below' | 'none'>('all');
const tests = {
    all: () => true,
    below: (row: Row) =>
        row.cells.some(
            (cell) => cell.state === 'below' || cell.state === 'out',
        ),
    none: (row: Row) => row.cells.every((cell) => cell.level === null),
};
const pills = computed(() =>
    (
        [
            ['all', 'All'],
            ['below', 'Below level'],
            ['none', 'No level'],
        ] as const
    ).map(([key, label]) => ({
        key,
        label,
        count: props.levels.rows.filter(tests[key]).length,
    })),
);
const shown = computed(() => {
    const words = query.value.trim().toLowerCase();

    return props.levels.rows.filter(
        (row) =>
            tests[show.value](row) &&
            `${row.name} ${row.code}`.toLowerCase().includes(words),
    );
});
const days = ref<Record<string, string>>(
    Object.fromEntries(
        props.levels.rows.map((row) => [
            row.skuPublicId,
            row.days === null ? '' : String(row.days),
        ]),
    ),
);
const saving = ref<string | null>(null);
// Enter and leaving the box both fire; the same number is sent once.
const sent: Record<string, number> = {};
const notes = ref<Record<string, string>>({});
const canSet = (row: Row) => row.editable.length > 0;
// The new level for one location: whole stock units, never below 1 while the location uses the item.
const levelFor = (place: Editable, keep: number): number =>
    Math.max(
        1,
        Math.ceil(
            (place.central ? props.levels.centralDays : keep) * place.perDay,
        ),
    );
// One save per location, one after another, so each keeps its own lock version check and audit record.
function save(row: Row): void {
    const keep = Math.floor(Number(days.value[row.skuPublicId]));

    if (
        !Number.isFinite(keep) ||
        keep < 1 ||
        keep > 365 ||
        String(keep) === String(row.days ?? '') ||
        sent[row.skuPublicId] === keep
    ) {
        return;
    }

    const queue = row.editable.filter((place) => place.perDay > 0);

    if (queue.length === 0) {
        notes.value = {
            ...notes.value,
            [row.skuPublicId]:
                'No use in the last 90 days, so a level in days cannot be worked out yet.',
        };

        return;
    }

    sent[row.skuPublicId] = keep;
    saving.value = row.skuPublicId;
    notes.value = { ...notes.value, [row.skuPublicId]: '' };
    const next = (): void => {
        const place = queue.shift();

        if (!place) {
            saving.value = null;

            return;
        }

        const level = levelFor(place, keep);
        const max =
            place.max !== null && Number(place.max) >= level ? place.max : null;
        router.put(
            '/inventory/reorder-levels',
            {
                expected_branch_id: props.levels.expectedBranchId,
                location_public_id: place.locationPublicId,
                sku_public_id: row.skuPublicId,
                reorder_level: String(level),
                max_level: max,
                expected_lock_version: place.lockVersion,
                idempotency_key: crypto.randomUUID(),
                from: 'reorder-levels',
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    const errors = page.props.errors as
                        Record<string, string> | undefined;

                    if (errors && Object.keys(errors).length > 0) {
                        saving.value = null;
                        delete sent[row.skuPublicId];
                        notes.value = {
                            ...notes.value,
                            [row.skuPublicId]: Object.values(errors)[0],
                        };

                        return;
                    }

                    next();
                },
                onError: (errors) => {
                    saving.value = null;
                    delete sent[row.skuPublicId];
                    notes.value = {
                        ...notes.value,
                        [row.skuPublicId]:
                            Object.values(errors)[0] ??
                            'The level was not saved. Try again.',
                    };
                },
            },
        );
    };
    next();
}
</script>

<template>
    <Head title="Reorder levels" />
    <main class="w-full space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Inventory" hide-branch />
        <InventoryHubTabs hub="stock" current="reorder-levels" />

        <section
            class="flex flex-col gap-2.5 rounded-[18px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            data-testid="reorder-levels-page"
        >
            <div>
                <h2 class="text-base font-bold">Reorder levels</h2>
                <p class="text-xs text-muted-foreground">
                    How many days of stock each product should always have at a
                    branch. The Central store keeps
                    {{ levels.centralDays }} days of all branches' use. Below
                    the level shows in Purchasing and Central store. Each place
                    shows stock / level.
                </p>
                <p
                    class="mt-2 text-[13px] font-semibold"
                    :class="
                        levels.below
                            ? 'text-[#8a5a00] dark:text-amber-300'
                            : 'text-[#1d7a3a] dark:text-emerald-400'
                    "
                >
                    {{
                        levels.below
                            ? `${levels.below} ${levels.below === 1 ? 'product' : 'products'} below level somewhere`
                            : 'All above level'
                    }}
                </p>
            </div>
            <p
                v-if="levels.rows.length === 0"
                class="py-4 text-[13px] text-muted-foreground"
            >
                No medicine in stock yet.
            </p>
            <div v-else class="flex flex-wrap items-center gap-2.5">
                <label class="relative w-full max-w-[320px]">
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
                        data-testid="reorder-search"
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
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3.5 text-[13px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            show === pill.key
                                ? 'text-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :data-testid="`reorder-show-${pill.key}`"
                        @click="show = pill.key"
                    >
                        {{ pill.label }}
                        <span class="text-xs tabular-nums">{{
                            pill.count
                        }}</span>
                    </button>
                </div>
            </div>
            <InventoryEmpty
                v-if="levels.rows.length > 0 && shown.length === 0"
                :good="show === 'below' && query.trim() === ''"
                :title="
                    show === 'below' && query.trim() === ''
                        ? 'All above level.'
                        : 'No matches. Try another name or code.'
                "
            />
            <div
                v-else-if="levels.rows.length > 0"
                class="relative overflow-x-auto"
            >
                <table class="w-full min-w-[760px] border-collapse text-[13px]">
                    <thead>
                        <tr class="text-left text-muted-foreground">
                            <th class="px-2 py-2 font-medium">Product</th>
                            <th class="px-2 py-2 font-medium">Keep at least</th>
                            <th
                                v-for="place in levels.places"
                                :key="place.value"
                                class="px-2 py-2 font-medium"
                            >
                                {{ place.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in shown"
                            :key="row.code"
                            class="border-t border-border align-middle"
                            :data-testid="`reorder-row-${row.code}`"
                        >
                            <td
                                class="px-2 py-[9px] font-semibold"
                                :title="row.code"
                            >
                                {{ row.name }}
                            </td>
                            <td class="px-2 py-[9px] whitespace-nowrap">
                                <label
                                    v-if="canSet(row)"
                                    class="inline-flex items-center gap-1.5 text-[13px]"
                                >
                                    <input
                                        v-model="days[row.skuPublicId]"
                                        type="number"
                                        min="1"
                                        max="365"
                                        step="1"
                                        inputmode="numeric"
                                        placeholder="14"
                                        class="h-11 w-16 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-background px-2.5 text-right tabular-nums focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-60 lg:h-[34px]"
                                        :aria-label="`Days of stock to keep of ${row.name}`"
                                        :disabled="saving === row.skuPublicId"
                                        @change="save(row)"
                                        @keydown.enter.prevent="save(row)"
                                    />days
                                </label>
                                <span
                                    v-else-if="row.days !== null"
                                    class="text-[13px] tabular-nums"
                                    >{{ row.days }} days</span
                                >
                                <span
                                    v-else
                                    class="text-xs text-muted-foreground"
                                    >{{
                                        row.editable.length
                                            ? 'No use in 90 days'
                                            : '—'
                                    }}</span
                                >
                                <span
                                    v-if="notes[row.skuPublicId]"
                                    role="alert"
                                    class="mt-1 block text-xs text-destructive"
                                    >{{ notes[row.skuPublicId] }}</span
                                >
                            </td>
                            <td
                                v-for="cell in row.cells"
                                :key="cell.place"
                                class="px-2 py-[9px]"
                            >
                                <span class="tabular-nums">{{
                                    num(cell.has)
                                }}</span>
                                <span
                                    v-if="cell.level !== null"
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    / {{ num(cell.level) }}</span
                                >
                                <span
                                    v-if="
                                        cell.state === 'below' ||
                                        cell.state === 'out'
                                    "
                                    class="ml-1.5 rounded-full px-[9px] py-0.5 text-xs font-semibold"
                                    :class="STATE[cell.state].tone"
                                    >{{ STATE[cell.state].label }}</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
