<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Info, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import BackToUpdateStock from '@/components/inventory/BackToUpdateStock.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import ScanInput from '@/components/inventory/ScanInput.vue';
import { ActionLink } from '@/components/ui/action-link';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { openRow } from '@/composables/useRowLink';
import { formatDate } from '@/lib/presentation';
import type { ScannedSku } from '@/lib/scan';
import { trimQuantity } from '@/lib/supplier-terms';
import {
    firstReason,
    ineligibleBatchLabels,
    usageKindLabels,
    usageReasonLabels,
    usageReversalLabels,
} from '@/lib/treatment-usage';
import type { UsageKind } from '@/lib/treatment-usage';

type StockRow = {
    id: number;
    location_id: number;
    location: string;
    sku_code: string;
    stock_unit: string;
    item_name: string;
    batch_id: number;
    batch_number: string;
    expiry_date: string;
    eligibility_reason: string | null;
    on_hand: string;
    usable: boolean;
};
type EntryRow = {
    id: number;
    usage_number: string;
    kind: UsageKind;
    reason: string;
    quantity: string;
    base_unit: string;
    recorder_user_id: number;
    recorded_by_name?: string | null;
    sku_code: string;
    item_name: string;
    batch_number: string;
    expiry_date: string;
    location: string;
    room: string | null;
    reversal_id: number | null;
    reversal_reason: string | null;
    reversed_by: number | null;
    reversed_by_name?: string | null;
    recordedAt: string;
    reversedAt: string | null;
    recordedByYou: boolean;
    canReverse: boolean;
};
type Page<T> = { rows: T[]; total: number; page: number; lastPage: number };
const props = defineProps<{
    usage: {
        branchId: number;
        branchName: string;
        q: string;
        stockQ: string;
        /** CL3: this branch's entries recorded on its own calendar day. */
        today?: {
            date: string;
            used: number;
            wasted: number;
            reversed: number;
        };
        canRecord: boolean;
        canReverse: boolean;
        reasons: Record<string, string[]>;
        reversalReasons: string[];
        rooms: { id: number; name: string }[];
        entries: Page<EntryRow>;
        stock: Page<StockRow>;
    };
}>();

const q = ref(props.usage.q);
const stockQ = ref(props.usage.stockQ);
const open = ref(false);
const label = ref('');
const endpoint = ref('');
const operation = ref<'record' | 'reverse'>('record');
// Stock adjustment's "Wasted in the treatment room" (prototype parity, owner 20 Dec 2026) opens the form on Wasted.
const startKind: UsageKind =
    typeof window !== 'undefined' &&
    new URLSearchParams(window.location.search).get('kind') === 'waste'
        ? 'waste'
        : 'usage';
const form = useForm({
    expected_branch_id: props.usage.branchId,
    retry_key: '',
    location_id: 0,
    batch_id: 0,
    unit: '',
    quantity: '',
    kind: 'usage' as UsageKind,
    reason: firstReason(props.usage.reasons, 'usage'),
    room_id: '' as number | '',
    reversal_reason: 'recorded_in_error',
});
// Server field names (state, retry_key) are not all form fields.
const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

watch(
    () => form.kind,
    (kind) => {
        form.reason = firstReason(props.usage.reasons, kind);
    },
);

function scanned(sku: ScannedSku) {
    view.value = 'stock';
    stockQ.value = sku.sku_code;
    search(1, 1);
}
function search(page = 1, stockPage = 1) {
    router.get(
        '/inventory/treatment-usage',
        {
            q: q.value,
            stock_q: stockQ.value,
            page,
            stock_page: stockPage,
            view: view.value,
            kind: startKind === 'waste' ? 'waste' : undefined,
        },
        { preserveScroll: true },
    );
}
function showRecord(row: StockRow) {
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.usage.branchId;
    form.retry_key = crypto.randomUUID();
    form.location_id = row.location_id;
    form.batch_id = row.batch_id;
    form.unit = row.stock_unit;
    form.kind = startKind;
    form.reason = firstReason(props.usage.reasons, form.kind);
    label.value = `${row.item_name} · ${row.sku_code} · batch ${row.batch_number} (expires ${formatDate(row.expiry_date)}) · ${row.location} · on hand ${trimQuantity(row.on_hand)} ${row.stock_unit}`;
    operation.value = 'record';
    endpoint.value = '/inventory/treatment-usage';
    open.value = true;
}
function showReverse(row: EntryRow) {
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.usage.branchId;
    form.retry_key = crypto.randomUUID();
    label.value = `${row.usage_number} · ${trimQuantity(row.quantity)} ${row.base_unit} · ${row.item_name} · batch ${row.batch_number} · ${row.location}`;
    operation.value = 'reverse';
    endpoint.value = `/inventory/treatment-usage/${row.id}/reverse`;
    open.value = true;
}
function submit() {
    form.transform((data) =>
        operation.value === 'record'
            ? {
                  expected_branch_id: data.expected_branch_id,
                  retry_key: data.retry_key,
                  location_id: data.location_id,
                  batch_id: data.batch_id,
                  unit: data.unit,
                  quantity: data.quantity,
                  kind: data.kind,
                  reason: data.reason,
                  room_id: data.room_id === '' ? null : data.room_id,
              }
            : {
                  expected_branch_id: data.expected_branch_id,
                  retry_key: data.retry_key,
                  reason: data.reversal_reason,
              },
    ).post(endpoint.value, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}
const page = usePage();
watch(
    () => page.props.branchContext?.active?.id,
    () => {
        open.value = false;
    },
);

// Page review 70 (owner pick C, 9 Dec 2026): stock and entries are views chosen from tiles in the blue hero, with one
// search box for the chosen view; the rules sit behind About this page.
type View = 'stock' | 'entries';
const urlView = new URLSearchParams(page.url.split('?')[1] ?? '').get('view');
const view = ref<View>(
    !props.usage.canRecord
        ? 'entries'
        : urlView === 'stock' || urlView === 'entries'
          ? urlView
          : props.usage.q
            ? 'entries'
            : 'stock',
);
const aboutOpen = ref(false);
// Kept in the script so the sentence stays on one line for the stk8 test.
const usageRules =
    'Record stock used in treatment (for example a dressing, a syringe or nebuliser solution) or wasted, outside dispensing. Each entry takes the stock out straight away. It is not linked to a patient and creates no bill. Do not enter patient details. If an entry is wrong, a CA Supervisor, Finance Officer or Director who did not record it can reverse it once, which puts the stock back.';
const tiles = computed(() =>
    [
        props.usage.canRecord
            ? {
                  view: 'stock' as View,
                  value: props.usage.stock.total,
                  label: 'Stock to record',
                  status: 'Used in treatment or wasted',
              }
            : null,
        {
            view: 'entries' as View,
            value: props.usage.entries.total,
            label: 'Entries',
            status: 'Recorded use and waste',
        },
    ].filter((tile) => tile !== null),
);
const searchText = computed({
    get: () => (view.value === 'stock' ? stockQ.value : q.value),
    set: (value: string) => {
        if (view.value === 'stock') {
            stockQ.value = value;
        } else {
            q.value = value;
        }
    },
});
const stockColumns =
    'lg:grid-cols-[minmax(120px,0.9fr)_minmax(110px,0.8fr)_minmax(190px,1.3fr)_104px_minmax(160px,1.1fr)_100px_180px]';
const entryColumns =
    'lg:grid-cols-[168px_minmax(170px,1.4fr)_minmax(160px,1fr)_120px_150px_minmax(210px,1.2fr)_96px]';
const kindChip = (row: EntryRow) =>
    row.reversal_id
        ? 'bg-muted text-muted-foreground'
        : row.kind === 'waste'
          ? 'bg-warning-wash text-warning-strong'
          : 'bg-primary/10 text-primary';
// Owner, 9 Dec 2026: a click anywhere on a usable stock row opens Record use or waste (shared row-link checks).
function openStock(event: MouseEvent, row: StockRow) {
    if (!row.usable) {
        return;
    }

    openRow(event, () => showRecord(row));
}
</script>

<template>
    <Head title="Treatment room usage" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <BackToUpdateStock />
        <PageHeader
            class="text-base"
            title="Inventory"
            hide-branch
            :description="usage.branchName"
        >
        </PageHeader>
        <InventoryHubTabs hub="stock" current="usage" />

        <!-- Page review 70 (layout C): the views and today's counts as tiles, search and scanning in a blue hero. -->
        <section
            class="grid gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 lg:grid-cols-[minmax(0,1fr)_320px] dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Treatment room usage views"
            data-testid="usage-hero"
        >
            <div class="flex min-w-0 flex-col gap-3">
                <ul
                    class="grid grid-cols-1 gap-2 sm:gap-3"
                    :class="
                        tiles.length === 2
                            ? 'sm:grid-cols-[1fr_1fr_1.3fr]'
                            : 'sm:grid-cols-[1fr_1.3fr]'
                    "
                    aria-label="Views"
                >
                    <li v-for="tile in tiles" :key="tile.view" class="flex">
                        <button
                            type="button"
                            class="flex w-full min-w-0 flex-col gap-0.5 rounded-xl px-3 py-2.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                view === tile.view
                                    ? 'bg-card ring-2 ring-primary/60'
                                    : 'bg-card/70 hover:bg-card'
                            "
                            :aria-pressed="view === tile.view"
                            @click="view = tile.view"
                        >
                            <span class="flex items-baseline gap-1.5">
                                <span
                                    class="text-xl font-semibold tracking-[-0.02em] tabular-nums sm:text-2xl"
                                    >{{ tile.value }}</span
                                >
                                <span
                                    class="truncate text-xs text-muted-foreground"
                                    >{{ tile.label }}</span
                                >
                            </span>
                            <span
                                class="truncate text-xs font-medium text-muted-foreground"
                                >{{ tile.status }}</span
                            >
                        </button>
                    </li>
                    <!-- CL3 (demo "Recorded today"): counts for this branch's own day, from the server. -->
                    <li
                        v-if="usage.today"
                        class="flex min-w-0 flex-col justify-center gap-0.5 rounded-xl bg-card/70 px-3 py-2.5"
                        :aria-label="`Recorded today, ${usage.today.date}`"
                        data-testid="usage-today"
                    >
                        <span class="text-xs text-muted-foreground"
                            >Recorded today</span
                        >
                        <span class="truncate text-[13px] tabular-nums"
                            ><b class="font-semibold">{{ usage.today.used }}</b>
                            used ·
                            <b class="font-semibold">{{
                                usage.today.wasted
                            }}</b>
                            wasted ·
                            <b class="font-semibold">{{
                                usage.today.reversed
                            }}</b>
                            reversed</span
                        >
                    </li>
                </ul>
                <form
                    class="flex flex-wrap items-end gap-2 text-[12.5px] font-medium"
                    role="search"
                    @submit.prevent="search(1, 1)"
                >
                    <label class="min-w-[min(100%,18rem)] flex-1 basis-72"
                        >{{
                            view === 'stock'
                                ? 'Search item, SKU or batch'
                                : 'Search item, SKU, batch or entry number'
                        }}<span class="relative mt-1 block"
                            ><Search
                                class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true" /><input
                                v-model="searchText"
                                maxlength="100"
                                type="search"
                                class="h-11 w-full rounded-full border border-input bg-card pr-4 pl-10 text-sm font-normal lg:h-9" /></span
                    ></label>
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
                        aria-controls="usage-about"
                        @click="aboutOpen = !aboutOpen"
                    >
                        <Info class="size-4" aria-hidden="true" />
                        {{ aboutOpen ? 'Hide' : 'About this page' }}
                    </button>
                </form>
            </div>
            <div v-if="usage.canRecord" class="min-w-0 rounded-xl bg-card p-3">
                <ScanInput
                    context="search"
                    refocus-key="treatment-usage"
                    @found="scanned"
                />
            </div>
            <div
                v-show="aboutOpen"
                id="usage-about"
                class="grid gap-3 rounded-xl bg-card p-4 text-[12.5px] text-muted-foreground lg:col-span-2 lg:grid-cols-2"
            >
                <p>{{ usageRules }}</p>
                <!-- CL3 (demo "Expired or held stock?"): the STK-8 waste rule (TEAM.md decision 21). -->
                <section
                    class="space-y-2"
                    aria-labelledby="usage-expired-heading"
                >
                    <h2
                        id="usage-expired-heading"
                        class="text-[13px] font-semibold text-foreground"
                    >
                        Expired or held stock?
                    </h2>
                    <p>
                        It cannot be recorded here. Use the governed Write-off,
                        which needs a second person to approve.
                    </p>
                    <ActionLink
                        href="/inventory/writeoffs"
                        variant="outline"
                        class="min-h-11 rounded-full lg:min-h-9"
                        >Write-off (governed)</ActionLink
                    >
                </section>
            </div>
        </section>

        <section
            v-if="usage.canRecord"
            v-show="view === 'stock'"
            class="rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="stock-heading"
            data-testid="usage-stock"
        >
            <h2
                id="stock-heading"
                class="flex items-baseline gap-2 px-4 pt-4 pb-2 text-[15px] font-semibold"
            >
                Stock on hand
                <span class="text-xs font-normal text-muted-foreground"
                    >{{ usage.stock.total }} batches · click a row to record use
                    or waste</span
                >
            </h2>
            <p
                v-if="usage.stock.rows.length === 0"
                class="px-4 pb-4 text-muted-foreground"
            >
                No stock on hand matches.
            </p>
            <ul v-else>
                <li
                    class="hidden gap-3 border-b px-4 pb-2 text-xs font-medium text-muted-foreground lg:grid"
                    :class="stockColumns"
                    aria-hidden="true"
                >
                    <span>Item</span><span>SKU</span><span>Batch</span
                    ><span>Expiry</span><span>Location</span
                    ><span class="text-right">On hand</span><span></span>
                </li>
                <li
                    v-for="row in usage.stock.rows"
                    :key="row.id"
                    class="grid gap-1 border-b px-4 py-3 last:border-b-0 lg:items-center lg:gap-3 lg:py-2.5"
                    :class="[
                        stockColumns,
                        row.usable ? 'cursor-pointer hover:bg-muted/40' : '',
                    ]"
                    @click="openStock($event, row)"
                >
                    <span
                        class="font-medium lg:truncate"
                        :title="row.item_name"
                        >{{ row.item_name }}</span
                    >
                    <span
                        class="text-muted-foreground tabular-nums lg:truncate"
                        :title="row.sku_code"
                        >{{ row.sku_code }}</span
                    >
                    <span
                        class="text-muted-foreground lg:truncate"
                        :title="row.batch_number"
                        ><span class="lg:sr-only">Batch </span
                        >{{ row.batch_number }}</span
                    >
                    <span class="whitespace-nowrap text-muted-foreground"
                        ><span class="lg:sr-only">Expires </span
                        >{{ formatDate(row.expiry_date) }}</span
                    >
                    <span
                        class="text-muted-foreground lg:truncate"
                        :title="row.location"
                        >{{ row.location }}</span
                    >
                    <span
                        class="font-semibold whitespace-nowrap tabular-nums lg:text-right"
                        ><span
                            class="font-normal text-muted-foreground lg:sr-only"
                            >On hand </span
                        >{{ trimQuantity(row.on_hand) }}
                        {{ row.stock_unit }}</span
                    >
                    <span class="mt-1 flex lg:mt-0 lg:justify-end">
                        <button
                            v-if="row.usable"
                            :aria-label="`Record use or waste: ${row.item_name} batch ${row.batch_number}`"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-8"
                            @click="showRecord(row)"
                        >
                            Record use or waste
                        </button>
                        <a
                            v-else
                            href="/inventory/writeoffs"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-full bg-warning-wash px-3 text-xs font-medium whitespace-nowrap text-warning-strong lg:min-h-8"
                            :title="`${ineligibleBatchLabels[row.eligibility_reason ?? ''] ?? 'Not usable'}: use the governed Write-off`"
                            ><span
                                class="size-1.5 rounded-full bg-current"
                                aria-hidden="true"
                            ></span
                            ><span class="first-letter:uppercase">{{
                                ineligibleBatchLabels[
                                    row.eligibility_reason ?? ''
                                ] ?? 'not usable'
                            }}</span>
                            · Write-off</a
                        >
                    </span>
                </li>
            </ul>
            <CompactPagination
                v-if="usage.stock.lastPage > 1"
                class="px-4 pb-4"
                :current-page="usage.stock.page"
                :last-page="usage.stock.lastPage"
                :total="usage.stock.total"
                @change="(next) => search(usage.entries.page, next)"
            />
        </section>

        <section
            v-show="view === 'entries'"
            class="rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="entries-heading"
            data-testid="usage-entries"
        >
            <h2
                id="entries-heading"
                class="flex items-baseline gap-2 px-4 pt-4 pb-2 text-[15px] font-semibold"
            >
                Entries
                <span class="text-xs font-normal text-muted-foreground"
                    >{{ usage.entries.total }} recorded</span
                >
            </h2>
            <p
                v-if="usage.entries.rows.length === 0"
                class="px-4 pb-4 text-muted-foreground"
            >
                No treatment room usage recorded yet.
            </p>
            <ul v-else>
                <li
                    class="hidden gap-3 border-b px-4 pb-2 text-xs font-medium text-muted-foreground lg:grid"
                    :class="entryColumns"
                    aria-hidden="true"
                >
                    <span>Entry</span><span>Quantity and item</span
                    ><span>Reason</span><span>Status</span><span>Recorded</span
                    ><span>By</span><span></span>
                </li>
                <li
                    v-for="row in usage.entries.rows"
                    :key="row.id"
                    class="border-b px-4 py-3 last:border-b-0 lg:py-2.5"
                >
                    <div
                        class="grid gap-1 lg:items-center lg:gap-3"
                        :class="entryColumns"
                    >
                        <span
                            class="font-mono text-[12.5px] lg:truncate"
                            :title="row.usage_number"
                            >{{ row.usage_number }}</span
                        >
                        <span
                            class="font-medium lg:truncate"
                            :title="`${trimQuantity(row.quantity)} ${row.base_unit} · ${row.item_name} · ${row.sku_code}`"
                            >{{ trimQuantity(row.quantity) }}
                            {{ row.base_unit }} · {{ row.item_name }}</span
                        >
                        <span
                            class="text-muted-foreground lg:truncate"
                            :title="usageReasonLabels[row.reason] ?? row.reason"
                            >{{
                                usageReasonLabels[row.reason] ?? row.reason
                            }}</span
                        >
                        <span
                            class="justify-self-start rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap"
                            :class="kindChip(row)"
                            >{{
                                row.reversal_id
                                    ? 'Reversed'
                                    : (usageKindLabels[row.kind] ?? row.kind)
                            }}</span
                        >
                        <span
                            class="text-[12.5px] whitespace-nowrap text-muted-foreground"
                            ><span class="lg:sr-only">Recorded </span
                            >{{ row.recordedAt }}</span
                        >
                        <span
                            class="text-[12.5px] text-muted-foreground lg:truncate"
                            :title="row.recorded_by_name ?? 'Staff member'"
                            ><span class="lg:sr-only">by </span
                            >{{ row.recorded_by_name ?? 'Staff member' }}</span
                        >
                        <span class="mt-1 flex lg:mt-0 lg:justify-end">
                            <button
                                v-if="row.canReverse"
                                class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-8"
                                @click="showReverse(row)"
                            >
                                Reverse
                            </button>
                        </span>
                    </div>
                    <p
                        class="mt-1 text-xs text-muted-foreground"
                        data-testid="usage-entry-where"
                    >
                        {{ row.sku_code }} · batch {{ row.batch_number }} ·
                        {{ row.location
                        }}<span v-if="row.room"> · {{ row.room }}</span>
                    </p>
                    <p
                        v-if="row.reversal_id"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        Reversed {{ row.reversedAt }} by
                        {{ row.reversed_by_name ?? 'Staff member' }}:
                        {{
                            usageReversalLabels[row.reversal_reason ?? ''] ??
                            row.reversal_reason
                        }}. The stock was put back.
                    </p>
                    <p
                        v-else-if="usage.canReverse && row.recordedByYou"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        You recorded this entry, so a different CA Supervisor,
                        Finance Officer or Director must reverse it.
                    </p>
                </li>
            </ul>
            <CompactPagination
                v-if="usage.entries.lastPage > 1"
                class="px-4 pb-4"
                :current-page="usage.entries.page"
                :last-page="usage.entries.lastPage"
                :total="usage.entries.total"
                @change="(next) => search(next, usage.stock.page)"
            />
        </section>
        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{{
                        operation === 'record'
                            ? 'Record treatment room use or waste'
                            : 'Reverse entry'
                    }}</DialogTitle>
                    <DialogDescription>{{ label }}</DialogDescription>
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="submit">
                    <template v-if="operation === 'record'">
                        <fieldset class="space-y-2 text-sm">
                            <legend class="mb-2">What happened?</legend>
                            <label
                                v-for="kind in [
                                    'usage',
                                    'waste',
                                ] as UsageKind[]"
                                :key="kind"
                                class="mr-2 inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-xl px-3.5 has-focus-visible:ring-2 has-focus-visible:ring-ring"
                                :class="
                                    form.kind === kind
                                        ? 'bg-muted font-semibold shadow-[inset_0_0_0_1.5px_currentColor]'
                                        : 'bg-card-quiet shadow-[inset_0_0_0_1px_var(--color-border)]'
                                "
                                ><input
                                    v-model="form.kind"
                                    type="radio"
                                    name="kind"
                                    :value="kind"
                                />{{ usageKindLabels[kind] }}</label
                            >
                        </fieldset>
                        <InputError :message="form.errors.kind" />
                        <label class="block text-sm"
                            ><span>Reason</span
                            ><select
                                v-model="form.reason"
                                class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-2"
                            >
                                <option
                                    v-for="reason in usage.reasons[form.kind] ??
                                    []"
                                    :key="reason"
                                    :value="reason"
                                >
                                    {{ usageReasonLabels[reason] ?? reason }}
                                </option>
                            </select></label
                        >
                        <InputError :message="form.errors.reason" />
                        <label class="block text-sm"
                            ><span>Quantity ({{ form.unit }})</span
                            ><input
                                v-model="form.quantity"
                                inputmode="decimal"
                                required
                                class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground"
                        /></label>
                        <InputError
                            :message="form.errors.quantity ?? form.errors.unit"
                        />
                        <label
                            v-if="usage.rooms.length > 0"
                            class="block text-sm"
                            >Treatment room (optional)<select
                                v-model="form.room_id"
                                class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-2"
                            >
                                <option value="">Not recorded</option>
                                <option
                                    v-for="room in usage.rooms"
                                    :key="room.id"
                                    :value="room.id"
                                >
                                    {{ room.name }}
                                </option>
                            </select></label
                        >
                        <InputError :message="form.errors.room_id" />
                        <InputError
                            :message="
                                form.errors.batch_id ?? form.errors.location_id
                            "
                        />
                    </template>
                    <template v-else>
                        <label class="block text-sm"
                            ><span>Why are you reversing it?</span
                            ><select
                                v-model="form.reversal_reason"
                                class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-2"
                            >
                                <option
                                    v-for="reason in usage.reversalReasons"
                                    :key="reason"
                                    :value="reason"
                                >
                                    {{ usageReversalLabels[reason] ?? reason }}
                                </option>
                            </select></label
                        >
                        <InputError :message="errors.reason" />
                    </template>
                    <InputError
                        :message="
                            errors.state ??
                            errors.retry_key ??
                            form.errors.expected_branch_id
                        "
                    />
                    <button
                        type="submit"
                        class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-4 text-sm font-medium whitespace-nowrap text-primary-foreground lg:min-h-9"
                        :disabled="form.processing"
                    >
                        {{
                            operation === 'record'
                                ? 'Record and take out of stock'
                                : 'Reverse and put stock back'
                        }}
                    </button>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
