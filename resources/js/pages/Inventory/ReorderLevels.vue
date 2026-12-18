<script setup lang="ts">
/**
 * Owner, 18 Dec 2026 (3:39pm, from the prototype): Reorder levels is the second Stock tab. One row per medicine, one cell
 * per place with OK, Below or Out and "level X · has Y". Change opens a centred pop-up with the levels this person may
 * save (their branch's stock locations, and the Central store's for warehouse holders); each change uses the existing
 * reorder level save, with its lock version and its own idempotency key.
 */
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';

type Editable = {
    locationPublicId: string;
    location: string;
    level: string | null;
    max: string | null;
    lockVersion: number | null;
    has: number;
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
    editable: Editable[];
};

const props = defineProps<{
    levels: {
        places: Array<{ value: string; label: string }>;
        rows: Row[];
        below: number;
        canEdit: boolean;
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

const editing = ref<Row | null>(null);
const form = reactive<Record<string, { level: string; max: string }>>({});
const saving = ref(false);
const error = ref('');
function openEdit(row: Row): void {
    editing.value = row;
    error.value = '';

    for (const key of Object.keys(form)) {
        delete form[key];
    }

    for (const place of row.editable) {
        form[place.locationPublicId] = {
            level: place.level === null ? '' : String(Number(place.level)),
            max: place.max === null ? '' : String(Number(place.max)),
        };
    }
}
const changed = computed(() =>
    (editing.value?.editable ?? []).filter((place) => {
        const value = form[place.locationPublicId];

        return (
            value &&
            value.level !== '' &&
            (value.level !==
                (place.level === null ? '' : String(Number(place.level))) ||
                value.max !==
                    (place.max === null ? '' : String(Number(place.max))))
        );
    }),
);
// One save per changed location, one after another, so each keeps its own lock version check and audit record.
function save(): void {
    const queue = [...changed.value];

    if (queue.length === 0) {
        editing.value = null;

        return;
    }

    saving.value = true;
    error.value = '';
    const next = (): void => {
        const place = queue.shift();

        if (!place) {
            saving.value = false;
            editing.value = null;

            return;
        }

        router.put(
            '/inventory/reorder-levels',
            {
                expected_branch_id: props.levels.expectedBranchId,
                location_public_id: place.locationPublicId,
                sku_public_id: editing.value?.skuPublicId ?? '',
                reorder_level: form[place.locationPublicId].level,
                max_level: form[place.locationPublicId].max || null,
                expected_lock_version: place.lockVersion,
                idempotency_key: crypto.randomUUID(),
                from: 'reorder-levels',
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const errors = page.props.errors as
                        Record<string, string> | undefined;

                    if (errors && Object.keys(errors).length > 0) {
                        saving.value = false;
                        error.value = Object.values(errors)[0];

                        return;
                    }

                    next();
                },
                onError: (errors) => {
                    saving.value = false;
                    error.value =
                        Object.values(errors)[0] ??
                        'The level was not saved. Try again.';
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
            <div class="flex flex-wrap items-baseline justify-between gap-2.5">
                <div>
                    <h2 class="text-base font-bold">Reorder levels</h2>
                    <p class="text-xs text-muted-foreground">
                        The least stock each place should keep. Below the level
                        shows in Purchasing and Central store.
                    </p>
                </div>
                <span
                    class="font-semibold"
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
                            <th
                                v-for="place in levels.places"
                                :key="place.value"
                                class="px-2 py-2 font-medium"
                            >
                                {{ place.label }}
                            </th>
                            <th v-if="levels.canEdit" class="px-2 py-2">
                                <span class="sr-only">Change</span>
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
                            <td
                                v-if="levels.canEdit"
                                class="px-2 py-2.5 text-right"
                            >
                                <Button
                                    v-if="row.editable.length > 0"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="min-h-9 rounded-full"
                                    @click="openEdit(row)"
                                    >Change</Button
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <Dialog
            :open="editing !== null"
            @update:open="(open) => (open ? null : (editing = null))"
        >
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle
                        >Reorder level · {{ editing?.name }}</DialogTitle
                    >
                    <DialogDescription
                        >Stock at or below the level shows as Below. The maximum
                        is optional: Suggested order fills up to
                        it.</DialogDescription
                    >
                </DialogHeader>
                <div class="space-y-3">
                    <div
                        v-for="place in editing?.editable ?? []"
                        :key="place.locationPublicId"
                        class="grid grid-cols-[minmax(0,1fr)_96px_96px] items-end gap-2"
                    >
                        <div class="min-w-0 pb-2 text-[13px]">
                            <span class="block font-semibold">{{
                                place.location
                            }}</span
                            ><span class="text-xs text-muted-foreground"
                                >has {{ num(place.has) }}</span
                            >
                        </div>
                        <label class="text-xs text-muted-foreground"
                            >Level<Input
                                v-model="form[place.locationPublicId].level"
                                inputmode="decimal"
                                class="mt-1 text-right"
                        /></label>
                        <label class="text-xs text-muted-foreground"
                            >Maximum<Input
                                v-model="form[place.locationPublicId].max"
                                inputmode="decimal"
                                class="mt-1 text-right"
                        /></label>
                    </div>
                    <p
                        v-if="error"
                        role="alert"
                        class="text-[13px] text-destructive"
                    >
                        {{ error }}
                    </p>
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        class="rounded-full"
                        @click="editing = null"
                        >Cancel</Button
                    >
                    <Button
                        type="button"
                        class="rounded-full"
                        :disabled="saving || changed.length === 0"
                        @click="save"
                        >Save</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </main>
</template>
