<script setup lang="ts">
/**
 * Owner, 18 Dec 2026 (from the prototype): Reorder levels is the second Stock tab. One row per medicine, a "Keep at
 * least N days" box, and one cell per place with OK, Below or Out and "level X · has Y". A changed number of days saves
 * level = days × each location's use a day (90 days) at the person's branch, and the Central store's level as its fixed
 * days of all branches' use; each save uses the existing reorder level save, with its lock version and idempotency key.
 */
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { PageHeader } from '@/components/ui/page-header';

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
    ok: {
        label: 'OK',
        tone: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300',
    },
    below: {
        label: 'Below',
        tone: 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
    },
    out: { label: 'Out', tone: 'bg-red-500/10 text-red-700 dark:text-red-300' },
    none: { label: 'No level', tone: 'bg-muted text-muted-foreground' },
};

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
        <PageHeader title="Inventory" />
        <InventoryHubTabs hub="stock" current="reorder-levels" />

        <section
            class="flex flex-col gap-2.5 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            data-testid="reorder-levels-page"
        >
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold">Reorder levels</h2>
                    <p class="text-xs text-muted-foreground">
                        How many days of stock each product should always have
                        at a branch. The Central store keeps
                        {{ levels.centralDays }} days of all branches' use.
                        Below the level shows in Purchasing and Central store.
                    </p>
                </div>
                <span
                    class="shrink-0 font-semibold whitespace-nowrap"
                    :class="
                        levels.below
                            ? 'text-amber-800 dark:text-amber-300'
                            : 'text-emerald-700 dark:text-emerald-400'
                    "
                    >{{
                        levels.below
                            ? `${levels.below} ${levels.below === 1 ? 'product' : 'products'} below level somewhere`
                            : 'All above level'
                    }}</span
                >
            </div>
            <p
                v-if="levels.rows.length === 0"
                class="py-4 text-[13px] text-muted-foreground"
            >
                No medicine in stock yet.
            </p>
            <div v-else class="overflow-x-auto">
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
                            v-for="row in levels.rows"
                            :key="row.code"
                            class="border-t border-border align-top"
                            :data-testid="`reorder-row-${row.code}`"
                        >
                            <td class="px-2 py-2.5">
                                <span class="block font-semibold">{{
                                    row.name
                                }}</span
                                ><span
                                    class="block text-xs text-muted-foreground"
                                    >{{ row.code }}</span
                                >
                            </td>
                            <td class="px-2 py-2.5">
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
                                        class="h-11 w-[76px] rounded-[10px] border border-input bg-background px-2.5 text-center tabular-nums focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-60 lg:h-[34px]"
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
                                class="px-2 py-2.5"
                            >
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                    :class="STATE[cell.state].tone"
                                    >{{ STATE[cell.state].label }}</span
                                ><span
                                    class="mt-1 block text-xs text-muted-foreground"
                                    >{{
                                        cell.level === null
                                            ? `has ${num(cell.has)}`
                                            : `level ${num(cell.level)} · has ${num(cell.has)}`
                                    }}</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
