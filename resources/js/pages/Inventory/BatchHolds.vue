<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Info, Search } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubLinks from '@/components/inventory/InventoryHubLinks.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { openRow } from '@/composables/useRowLink';
import { formatInventoryReason } from '@/lib/inventory-picker';
import { formatDate } from '@/lib/presentation';
type Row = {
    public_id: string;
    batch_number: string;
    expiry_date: string;
    sku_code: string;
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
const props = defineProps<{
    holds: {
        branchId: number;
        branchName: string;
        q: string;
        /** CL3: the chosen view and its counts across every page. */
        show?: 'all' | 'held';
        counts?: { all: number; held: number };
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();
const query = ref(props.holds.q);
const aboutOpen = ref(false);
const open = ref(false);
const selected = ref<Row | null>(null);
const action = ref<'place' | 'release'>('place');
const page = usePage();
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
const label = (value: string) => value.replaceAll('_', ' ');
const show = (row: Row, next: 'place' | 'release') => {
    selected.value = row;
    action.value = next;
    form.clearErrors();
    form.expected_branch_id = props.holds.branchId;
    form.lock_version = row.lock_version;
    form.retry_key = crypto.randomUUID();
    form.reason = '';
    open.value = true;
};
const search = (number = 1, view = props.holds.show ?? 'all') =>
    router.get('/inventory/batch-holds', {
        q: query.value,
        page: number,
        ...(view === 'held' ? { show: 'held' } : {}),
    });
// CL3 (demo "Selected batch"): the batch shown in the side panel, browser state only; the first held batch (or the
// first row) until another is chosen.
const focusedId = ref<string | null>(null);
const focused = computed(
    () =>
        props.holds.rows.find((row) => row.public_id === focusedId.value) ??
        props.holds.rows.find((row) => row.reason) ??
        props.holds.rows[0] ??
        null,
);
// On a phone the chosen batch's card sits below the list, so bring it into view after a tap.
const choose = (id: string) => {
    focusedId.value = id;

    if (!window.matchMedia('(min-width: 1024px)').matches) {
        nextTick(() =>
            document
                .querySelector('[data-testid="selected-batch"]')
                ?.scrollIntoView({ behavior: 'smooth', block: 'start' }),
        );
    }
};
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
        selected.value = null;
        query.value = '';
        form.reset();
    },
);
</script>

<template>
    <Head title="Batch safety holds" />
    <main class="w-full space-y-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6">
        <PageHeader
            class="text-base"
            title="Stock"
            :description="holds.branchName"
        >
            <template #actions>
                <InventoryHubLinks current="stock" />
            </template>
        </PageHeader>
        <InventoryHubTabs hub="stock" current="review" sub="holds" />

        <section
            class="flex flex-col gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Find batches"
            data-testid="holds-hero"
        >
            <div
                v-if="holds.counts"
                class="grid grid-cols-1 gap-2 sm:grid-cols-2 sm:gap-3"
                role="radiogroup"
                aria-label="Show"
                data-testid="holds-tiles"
            >
                <button
                    v-for="tile in [
                        {
                            view: 'all',
                            label: 'All batches',
                            count: holds.counts.all,
                            hint: 'Every batch at this branch',
                        },
                        {
                            view: 'held',
                            label: 'Held',
                            count: holds.counts.held,
                            hint: 'Cannot be allocated or dispensed',
                        },
                    ] as const"
                    :key="tile.view"
                    type="button"
                    role="radio"
                    :aria-checked="(holds.show ?? 'all') === tile.view"
                    class="flex w-full min-w-0 cursor-pointer flex-col gap-0.5 rounded-xl px-3 py-2.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        (holds.show ?? 'all') === tile.view
                            ? 'bg-card ring-2 ring-primary/60'
                            : 'bg-card/70 hover:bg-card'
                    "
                    @click="search(1, tile.view)"
                >
                    <span
                        class="flex items-center gap-1.5 font-semibold whitespace-nowrap"
                        >{{ tile.label
                        }}<span
                            class="rounded-full bg-primary px-1.5 text-[11px] leading-[18px] font-semibold text-primary-foreground tabular-nums"
                            >{{ tile.count }}</span
                        ></span
                    >
                    <span class="truncate text-xs text-muted-foreground">{{
                        tile.hint
                    }}</span>
                </button>
            </div>
            <form
                class="flex flex-wrap items-center gap-2"
                role="search"
                @submit.prevent="search()"
            >
                <div class="relative min-w-[14rem] flex-1">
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
                        class="h-11 w-full rounded-full border-0 bg-card pr-4 pl-10 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:h-9"
                    />
                </div>
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full bg-card px-4 text-sm font-medium whitespace-nowrap hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    type="submit"
                >
                    Search
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-[13px] whitespace-nowrap text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    :aria-expanded="aboutOpen"
                    aria-controls="holds-about"
                    @click="aboutOpen = !aboutOpen"
                >
                    <Info class="size-4" aria-hidden="true" />
                    {{ aboutOpen ? 'Hide' : 'About this page' }}
                </button>
            </form>
            <div
                v-show="aboutOpen"
                id="holds-about"
                class="space-y-1 rounded-xl bg-card/70 px-4 py-3 text-[12.5px] text-muted-foreground"
                data-testid="hub-page-note"
            >
                <p>
                    {{
                        'A hold applies to this batch at this branch only. Multi-branch recalls need one hold per branch.'
                    }}
                </p>
                <p>
                    Place: a CA Supervisor, Finance Officer or Director.
                    Release: a Finance Officer or Director, never the person who
                    placed the hold.
                </p>
                <p>
                    Held stock cannot be allocated or dispensed. Placing or
                    releasing a hold changes no quantity and creates no
                    movement. A different authorised person must release the
                    hold. No disposal, patient tracing or notifications.
                </p>
            </div>
        </section>

        <!-- Page review 55 (owner pick 9 Dec 2026, layout B): the list beside the chosen batch and its actions. -->
        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
            <section
                class="flex min-w-0 flex-col gap-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                aria-label="Batches"
            >
                <p class="text-[12.5px] text-muted-foreground">
                    {{ holds.total }}
                    {{ holds.total === 1 ? 'batch' : 'batches' }} · 25 per page.
                    Search includes batches beyond this page.
                </p>
                <p
                    v-if="holds.rows.length === 0"
                    class="rounded-xl bg-muted/50 p-6 text-center text-sm text-muted-foreground"
                >
                    No batches match.
                </p>
                <ul v-else aria-label="Batch holds" class="divide-y">
                    <li
                        v-for="row in holds.rows"
                        :key="row.public_id"
                        class="-mx-2 grid min-h-[52px] cursor-pointer grid-cols-[minmax(0,1fr)_auto] items-center gap-3 rounded-xl px-2.5 py-2.5"
                        :class="
                            focused?.public_id === row.public_id
                                ? 'row-chosen'
                                : 'hover:bg-muted/40'
                        "
                        @click="openRow($event, () => choose(row.public_id))"
                    >
                        <div class="min-w-0">
                            <h2
                                class="wrap-anywhere lg:truncate"
                                :class="
                                    focused?.public_id === row.public_id
                                        ? 'font-semibold'
                                        : 'font-medium'
                                "
                            >
                                <button
                                    type="button"
                                    class="rounded-md text-left hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    :title="`${row.sku_code} · ${row.batch_number}`"
                                    :aria-pressed="
                                        focused?.public_id === row.public_id
                                    "
                                    @click="choose(row.public_id)"
                                >
                                    {{ row.sku_code }} · {{ row.batch_number }}
                                </button>
                            </h2>
                            <p class="text-[12.5px] text-muted-foreground">
                                Expiry:
                                <span class="whitespace-nowrap">{{
                                    formatDate(row.expiry_date)
                                }}</span>
                                · Status:
                                {{ label(row.status) }}
                            </p>
                        </div>
                        <p
                            v-if="row.reason"
                            class="rounded-full bg-warning-wash px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap text-amber-800 dark:text-amber-300"
                        >
                            Held: {{ formatInventoryReason(row.reason) }}
                        </p>
                    </li>
                </ul>
                <nav
                    v-if="holds.lastPage > 1"
                    aria-label="Batch hold pages"
                    class="flex items-center gap-3 border-t border-border/60 pt-3"
                >
                    <button
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-50 lg:min-h-9"
                        :disabled="holds.page <= 1"
                        @click="search(holds.page - 1)"
                    >
                        Previous</button
                    ><span class="text-[13px] text-muted-foreground"
                        >{{ holds.page }} / {{ holds.lastPage }}</span
                    ><button
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-50 lg:min-h-9"
                        :disabled="holds.page >= holds.lastPage"
                        @click="search(holds.page + 1)"
                    >
                        Next
                    </button>
                </nav>
            </section>

            <section
                v-if="focused"
                class="flex min-w-0 flex-col gap-3 rounded-2xl bg-card p-4 shadow-card lg:sticky lg:top-4 dark:ring-1 dark:ring-white/5"
                aria-labelledby="selected-batch-heading"
                data-testid="selected-batch"
            >
                <div>
                    <p class="text-xs text-muted-foreground">Selected batch</p>
                    <h2
                        id="selected-batch-heading"
                        class="text-[15px] font-semibold wrap-anywhere"
                    >
                        {{ focused.sku_code }} · {{ focused.batch_number }}
                    </h2>
                </div>
                <p
                    v-if="focused.reason"
                    class="self-start rounded-full bg-warning-wash px-2.5 py-0.5 text-xs font-semibold text-amber-800 dark:text-amber-300"
                >
                    Held: {{ formatInventoryReason(focused.reason) }}
                </p>
                <p v-else class="text-[12.5px] text-muted-foreground">
                    No active branch hold
                </p>
                <p class="text-[12.5px] text-muted-foreground">
                    Expiry {{ formatDate(focused.expiry_date) }} ·
                    {{ label(focused.status) }}.
                    {{
                        focused.reason
                            ? 'Held stock cannot be dispensed.'
                            : 'Dispensing uses this batch normally.'
                    }}
                </p>
                <div
                    v-if="
                        focused.canPlace || focused.canRelease || focused.reason
                    "
                    class="flex flex-wrap items-center gap-2"
                    data-testid="selected-batch-actions"
                >
                    <button
                        v-if="focused.canPlace"
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-[22px] text-sm font-semibold whitespace-nowrap text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                        @click="show(focused, 'place')"
                    >
                        Place safety hold
                    </button>
                    <button
                        v-if="focused.canRelease"
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-[22px] text-sm font-semibold whitespace-nowrap text-primary-foreground hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                        @click="show(focused, 'release')"
                    >
                        Release hold
                    </button>
                    <p
                        v-else-if="focused.reason"
                        class="text-xs text-muted-foreground"
                    >
                        A different authorised checker is required for release.
                    </p>
                </div>
                <ul
                    v-if="focused.history?.length"
                    class="space-y-1.5 border-t border-border/60 pt-3 text-[12.5px]"
                    aria-label="Hold history"
                >
                    <li v-for="(entry, index) in focused.history" :key="index">
                        <span class="font-medium">{{
                            entry.action === 'place' ? 'Placed' : 'Released'
                        }}</span>
                        · {{ formatInventoryReason(entry.reason) }}
                        <span class="block text-muted-foreground"
                            >{{ entry.by }} · {{ entry.at }}</span
                        >
                    </li>
                </ul>
                <div
                    class="flex flex-wrap gap-2 border-t border-border/60 pt-3"
                >
                    <ActionLink
                        href="/inventory/recalls"
                        variant="outline"
                        class="min-h-11 rounded-full lg:min-h-9"
                        >Recalls</ActionLink
                    >
                    <ActionLink
                        href="/inventory/writeoffs"
                        variant="outline"
                        class="min-h-11 rounded-full lg:min-h-9"
                        >Write off stock</ActionLink
                    >
                </div>
            </section>
        </div>
        <Dialog v-model:open="open"
            ><DialogContent class="max-h-[90dvh] overflow-y-auto"
                ><DialogHeader
                    ><DialogTitle>{{
                        action === 'place'
                            ? 'Place safety hold'
                            : 'Release hold'
                    }}</DialogTitle
                    ><DialogDescription
                        >{{ selected?.sku_code }} ·
                        {{ selected?.batch_number }} · {{ holds.branchName }}.
                        No stock quantity will change.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="submit">
                    <label class="grid gap-2"
                        >Controlled reason<select
                            v-model="form.reason"
                            required
                            class="h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                        >
                            <option value="" disabled>Choose a reason</option>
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
                    <div class="flex flex-wrap justify-end gap-2">
                        <button
                            type="button"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                            @click="open = false"
                        >
                            Cancel</button
                        ><button
                            class="min-h-11 rounded-full bg-primary px-[22px] font-semibold text-primary-foreground lg:min-h-9"
                            :disabled="form.processing"
                        >
                            {{
                                action === 'place'
                                    ? 'Place hold'
                                    : 'Release hold'
                            }}
                        </button>
                    </div>
                </form></DialogContent
            ></Dialog
        >
    </main>
</template>
