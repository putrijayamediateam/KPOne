<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryEmpty from '@/components/inventory/InventoryEmpty.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import Recalls from '@/components/inventory/RecallsCard.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { formatInventoryReason } from '@/lib/inventory-picker';
import { formatDate } from '@/lib/presentation';

/**
 * Owner, 21 Dec 2026 (prototype): Holds & recalls is one page with two cards. "Safety holds and recalls" lists the
 * batches held at this branch, with Place safety hold (pick a batch, then a reason), Start a recall and Release.
 * "Batch holds and recalls" is the recall table. Every hold still uses the existing place and release actions, with
 * their lock version and retry key; a recall still uses the recall start and lift.
 */
type Row = {
    public_id: string;
    batch_number: string;
    expiry_date: string;
    sku_code: string;
    generic_name: string;
    strength: string | null;
    status: string;
    reason: string | null;
    lock_version: number;
    /** CL3: the latest hold actions on this batch at this branch, newest first. */
    history?: Array<{
        action: 'place' | 'release';
        reason: string;
        by: string | null;
        at: string;
    }>;
    canPlace: boolean;
    canRelease: boolean;
};
type HoldPage = {
    branchId: number;
    branchName: string;
    q: string;
    show?: 'all' | 'held';
    counts?: { all: number; held: number };
    rows: Row[];
    page: number;
    lastPage: number;
    total: number;
};
const props = defineProps<{
    holds: HoldPage;
    held?: HoldPage;
    recalls?: InstanceType<typeof Recalls>['$props']['recalls'] | null;
}>();
const query = ref(props.holds.q);
const open = ref(false);
const pickOpen = ref(false);
const selected = ref<Row | null>(null);
const action = ref<'place' | 'release'>('place');
const page = usePage();
const recallCard = ref<InstanceType<typeof Recalls> | null>(null);
const form = useForm({
    expected_branch_id: props.holds.branchId,
    lock_version: 0,
    retry_key: '',
    reason: '',
});
const placeReasons = [
    'suspected_quality_issue',
    'recall',
    'damaged',
    'other_safety',
];
const releaseReasons = [
    'cleared_by_supplier',
    'inspection_passed',
    'other_approved',
];
const heldRows = computed(
    () => (props.held ?? props.holds).rows.filter((row) => row.reason) ?? [],
);
const canPlaceAny = computed(() =>
    props.holds.rows.some((row) => row.canPlace),
);
const placeable = computed(() =>
    props.holds.rows.filter((row) => !row.reason && row.canPlace),
);
const since = (row: Row): string =>
    row.history?.find((entry) => entry.action === 'place')?.at ?? '';
const show = (row: Row, next: 'place' | 'release') => {
    selected.value = row;
    action.value = next;
    form.clearErrors();
    form.expected_branch_id = props.holds.branchId;
    form.lock_version = row.lock_version;
    form.retry_key = crypto.randomUUID();
    form.reason = '';
    pickOpen.value = false;
    open.value = true;
};
const search = (number = 1) =>
    router.get(
        '/inventory/batch-holds',
        { q: query.value, page: number },
        { preserveState: true, preserveScroll: true, only: ['holds'] },
    );
const submit = () => {
    if (!selected.value) {
        return;
    }

    form.post(
        `/inventory/batch-holds/${selected.value.public_id}/${action.value}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                selected.value = null;
            },
        },
    );
};
watch(
    () => page.props.branchContext?.active?.id,
    () => {
        open.value = false;
        pickOpen.value = false;
        selected.value = null;
        query.value = '';
        form.reset();
    },
);
</script>

<template>
    <Head title="Holds and recalls" />
    <main class="w-full space-y-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6">
        <PageHeader
            class="text-base"
            title="Inventory"
            hide-branch
            :description="holds.branchName"
        >
        </PageHeader>
        <InventoryHubTabs hub="stock" current="review" sub="holds" />

        <section
            class="flex flex-col gap-2.5 rounded-[18px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="holds-title"
            data-testid="holds-card"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 id="holds-title" class="text-base font-bold">
                        Safety holds and recalls
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        A safety hold stops one batch at one branch. A recall
                        stops a batch at every branch until it is lifted, with a
                        reason. Held stock cannot be dispensed or transferred.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-if="canPlaceAny && heldRows.length > 0"
                        type="button"
                        class="inline-flex min-h-11 items-center rounded-full bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                        data-testid="hold-place"
                        @click="pickOpen = true"
                    >
                        Place safety hold
                    </button>
                    <button
                        v-if="recalls?.can.start"
                        type="button"
                        class="inline-flex min-h-11 items-center rounded-full border border-primary/35 bg-card px-4 text-sm font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                        @click="recallCard?.openStart()"
                    >
                        Start a recall
                    </button>
                </div>
            </div>
            <InventoryEmpty
                v-if="heldRows.length === 0"
                good
                :title="`No batch is on a safety hold at ${holds.branchName}.`"
            >
                <button
                    v-if="canPlaceAny"
                    type="button"
                    class="inline-flex min-h-11 items-center rounded-full border border-primary/35 bg-card px-4 text-sm font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    data-testid="hold-place"
                    @click="pickOpen = true"
                >
                    Place safety hold
                </button>
            </InventoryEmpty>
            <div v-else class="overflow-x-auto">
                <table
                    class="w-full min-w-[680px] border-collapse text-[13px]"
                    aria-label="Batch holds"
                >
                    <thead>
                        <tr class="text-left text-muted-foreground">
                            <th class="p-2 font-medium">Product</th>
                            <th class="p-2 font-medium">Batch</th>
                            <th class="p-2 font-medium">Why</th>
                            <th class="p-2 font-medium">Status</th>
                            <th class="p-2 font-medium">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in heldRows"
                            :key="row.public_id"
                            class="border-t border-black/[0.07] align-top dark:border-white/10"
                        >
                            <td class="px-2 py-[9px]" :title="row.sku_code">
                                {{
                                    [row.generic_name, row.strength]
                                        .filter(Boolean)
                                        .join(' ')
                                }}
                            </td>
                            <td
                                class="px-2 py-[9px]"
                                :title="`Expiry ${formatDate(row.expiry_date)}`"
                            >
                                {{ row.batch_number }}
                            </td>
                            <td class="px-2 py-[9px]">
                                {{ formatInventoryReason(row.reason ?? '') }}
                            </td>
                            <td class="px-2 py-[9px]">
                                <span
                                    class="rounded-full bg-[#c7141f]/10 px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap text-[#c7141f] dark:text-red-300"
                                    :title="
                                        since(row)
                                            ? `Since ${since(row)}`
                                            : undefined
                                    "
                                    >On hold, this branch</span
                                >
                            </td>
                            <td
                                class="px-2 py-[9px] text-right whitespace-nowrap"
                            >
                                <button
                                    type="button"
                                    class="ml-1.5 inline-flex min-h-9 items-center rounded-full border border-primary/35 bg-card px-3 py-[5px] text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default disabled:opacity-50 lg:min-h-0"
                                    :disabled="!row.canRelease"
                                    :title="
                                        row.canRelease
                                            ? undefined
                                            : 'Another person releases it.'
                                    "
                                    @click="show(row, 'release')"
                                >
                                    Release
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <Recalls v-if="recalls" ref="recallCard" :recalls="recalls" embedded />

        <Dialog v-model:open="pickOpen">
            <DialogContent class="confirm-card form-card sm:max-w-[560px]">
                <DialogTitle>Place safety hold</DialogTitle>
                <ConfirmHero
                    label="Safety hold"
                    value="Pick a batch"
                    :detail="`${holds.branchName} · no stock quantity changes`"
                />
                <div class="form-body">
                    <div class="form-panel">
                        <DialogDescription class="sr-only"
                            >Pick a batch at {{ holds.branchName }}, then a
                            reason. No stock quantity will
                            change.</DialogDescription
                        >
                        <form
                            role="search"
                            class="flex items-center gap-2"
                            @submit.prevent="search()"
                        >
                            <div class="relative flex-1">
                                <label for="holds-search" class="sr-only"
                                    >Search SKU or batch</label
                                >
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <input
                                    id="holds-search"
                                    v-model="query"
                                    type="search"
                                    maxlength="100"
                                    placeholder="Search SKU or batch"
                                    class="h-11 w-full rounded-full border border-input bg-card pr-4 pl-10 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:h-9"
                                />
                            </div>
                            <button
                                class="inline-flex min-h-11 items-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent lg:min-h-9"
                                type="submit"
                            >
                                Search
                            </button>
                        </form>
                        <p
                            v-if="placeable.length === 0"
                            class="py-3 text-[13px] text-muted-foreground"
                        >
                            No batch to hold matches.
                        </p>
                        <ul v-else class="divide-y" aria-label="Batches">
                            <li
                                v-for="row in placeable"
                                :key="row.public_id"
                                class="flex items-center justify-between gap-3 py-2"
                            >
                                <span class="min-w-0">
                                    <span
                                        class="block font-medium wrap-anywhere"
                                        >{{ row.sku_code }} ·
                                        {{ row.batch_number }}</span
                                    >
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >Expiry
                                        {{ formatDate(row.expiry_date) }}</span
                                    >
                                </span>
                                <button
                                    type="button"
                                    class="inline-flex min-h-9 shrink-0 items-center rounded-full bg-primary px-3 text-xs font-semibold text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    @click="show(row, 'place')"
                                >
                                    Choose
                                </button>
                            </li>
                        </ul>
                        <nav
                            v-if="holds.lastPage > 1"
                            aria-label="Batch pages"
                            class="flex items-center gap-3 pt-2"
                        >
                            <button
                                type="button"
                                class="inline-flex min-h-11 items-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent disabled:opacity-50 lg:min-h-9"
                                :disabled="holds.page <= 1"
                                @click="search(holds.page - 1)"
                            >
                                Previous</button
                            ><span class="text-[13px] text-muted-foreground"
                                >{{ holds.page }} / {{ holds.lastPage }}</span
                            ><button
                                type="button"
                                class="inline-flex min-h-11 items-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent disabled:opacity-50 lg:min-h-9"
                                :disabled="holds.page >= holds.lastPage"
                                @click="search(holds.page + 1)"
                            >
                                Next
                            </button>
                        </nav>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="pickOpen = false"
                            >Cancel</Button
                        >
                    </div>
                </div></DialogContent
            >
        </Dialog>
        <Dialog v-model:open="open"
            ><DialogContent class="confirm-card form-card sm:max-w-[480px]"
                ><DialogTitle>{{
                    action === 'place' ? 'Place safety hold' : 'Release hold'
                }}</DialogTitle>
                <ConfirmHero
                    :label="
                        action === 'place' ? 'Batch to hold' : 'Batch on hold'
                    "
                    :value="selected?.sku_code"
                    :detail="`Batch ${selected?.batch_number} · ${holds.branchName} · no stock quantity changes`"
                />
                <form @submit.prevent="submit">
                    <div class="form-panel">
                        <DialogDescription class="sr-only"
                            >{{ selected?.sku_code }} ·
                            {{ selected?.batch_number }} ·
                            {{ holds.branchName }}. No stock quantity will
                            change.</DialogDescription
                        ><label class="grid gap-2"
                            ><span>Reason</span
                            ><select
                                v-model="form.reason"
                                required
                                class="h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                            >
                                <option value="" disabled>
                                    Choose a reason
                                </option>
                                <option
                                    v-for="reason in action === 'place'
                                        ? placeReasons
                                        : releaseReasons"
                                    :key="reason"
                                    :value="reason"
                                >
                                    {{ formatInventoryReason(reason) }}
                                </option>
                            </select></label
                        ><InputError
                            v-for="(error, key) in form.errors"
                            :key="key"
                            :message="error"
                        />
                    </div>
                    <div class="confirm-actions">
                        <Button
                            variant="outline"
                            type="button"
                            @click="open = false"
                        >
                            Cancel</Button
                        >
                        <Button :disabled="form.processing">
                            {{
                                action === 'place'
                                    ? 'Place hold'
                                    : 'Release hold'
                            }}
                        </Button>
                    </div>
                </form></DialogContent
            ></Dialog
        >
    </main>
</template>
