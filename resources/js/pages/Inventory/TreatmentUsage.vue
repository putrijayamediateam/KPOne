<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ScanBarcode, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import BackToUpdateStock from '@/components/inventory/BackToUpdateStock.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryPills from '@/components/inventory/InventoryPills.vue';
import InventoryTiles from '@/components/inventory/InventoryTiles.vue';
import ScanInput from '@/components/inventory/ScanInput.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { openRow } from '@/composables/useRowLink';
import {
    card,
    chip,
    dialog,
    field,
    row as rowLook,
    rowButton,
    rowClick,
    searchBox,
} from '@/lib/inventory-table';
import { quantityWithUnit } from '@/lib/inventory-words';
import { formatDate } from '@/lib/presentation';
import type { ScannedSku } from '@/lib/scan';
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
const scanning = ref(false);
const subject = ref({ label: '', value: '', detail: '' });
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
    scanning.value = false;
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
    subject.value = {
        label: `${row.sku_code} · batch ${row.batch_number}`,
        value: row.item_name,
        detail: `${quantityWithUnit(row.on_hand, row.stock_unit)} at ${row.location} · expires ${formatDate(row.expiry_date)}`,
    };
    operation.value = 'record';
    endpoint.value = '/inventory/treatment-usage';
    open.value = true;
}
function showReverse(row: EntryRow) {
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.usage.branchId;
    form.retry_key = crypto.randomUUID();
    subject.value = {
        label: row.usage_number,
        value: row.item_name,
        detail: `${quantityWithUnit(row.quantity, row.base_unit)} · batch ${row.batch_number} · ${row.location}`,
    };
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

// Owner, 28 Dec 2026: the Stock list look. Stock and entries are pills with one search box for the chosen view.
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
const pills = computed(() => [
    ...(props.usage.canRecord
        ? [
              {
                  value: 'stock',
                  label: 'Stock to record',
                  count: props.usage.stock.total,
              },
          ]
        : []),
    { value: 'entries', label: 'Entries', count: props.usage.entries.total },
]);
const tiles = computed(() => [
    ...(props.usage.today
        ? [
              { label: 'Used today', value: props.usage.today.used },
              {
                  label: 'Wasted today',
                  value: props.usage.today.wasted,
                  tone: props.usage.today.wasted
                      ? ('amber' as const)
                      : ('plain' as const),
              },
              { label: 'Reversed today', value: props.usage.today.reversed },
          ]
        : []),
    { label: 'Entries in total', value: props.usage.entries.total },
]);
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
const kindChip = (row: EntryRow) =>
    row.reversal_id ? chip.grey : row.kind === 'waste' ? chip.amber : chip.blue;
// Owner, 9 Dec 2026: a click anywhere on a usable stock row opens Record use or waste (shared row-link checks).
function openStock(event: MouseEvent, row: StockRow) {
    if (!row.usable) {
        return;
    }

    openRow(event, () => showRecord(row));
}
</script>

<template>
    <Head title="Treatment room use" />
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <BackToUpdateStock />
        <PageHeader title="Inventory" hide-branch />
        <InventoryHubTabs hub="stock" current="usage" />
        <InventoryTiles :tiles="tiles" data-testid="usage-today" />

        <section :class="card" aria-label="Treatment room use">
            <div class="flex flex-wrap items-center gap-2.5 px-2">
                <form
                    class="relative w-full max-w-[320px] lg:max-w-[250px]"
                    role="search"
                    @submit.prevent="search(1, 1)"
                >
                    <label for="usage-search" class="sr-only">{{
                        view === 'stock'
                            ? 'Search item, SKU or batch'
                            : 'Search item, SKU, batch or entry number'
                    }}</label>
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        id="usage-search"
                        v-model="searchText"
                        type="search"
                        maxlength="100"
                        :placeholder="
                            view === 'stock'
                                ? 'Search name, code or batch'
                                : 'Search name, code or entry'
                        "
                        :class="searchBox"
                        @search="search(1, 1)"
                    />
                </form>
                <InventoryPills
                    v-model="view"
                    :pills="pills"
                    label="Treatment room use lists"
                />
                <Button
                    v-if="usage.canRecord"
                    type="button"
                    variant="outline"
                    class="ml-auto h-11 rounded-full text-[13px] max-sm:w-full lg:h-9"
                    @click="scanning = true"
                    ><ScanBarcode class="size-4" aria-hidden="true" />Scan
                    barcode</Button
                >
            </div>

            <div
                v-if="usage.canRecord"
                v-show="view === 'stock'"
                data-testid="usage-stock"
            >
                <p
                    v-if="usage.stock.rows.length === 0"
                    class="px-2 py-6 text-[13px] text-muted-foreground"
                >
                    No stock on hand matches.
                </p>
                <table
                    v-else
                    class="mt-1.5 w-full text-[13px] max-lg:block"
                    aria-label="Stock on hand"
                >
                    <thead class="max-lg:sr-only">
                        <tr class="text-left text-muted-foreground">
                            <th class="px-2 py-2 font-medium">Product</th>
                            <th class="px-2 py-2 font-medium">Location</th>
                            <th class="px-2 py-2 text-right font-medium">
                                On hand
                            </th>
                            <th class="px-2 py-2 font-medium">Expiry</th>
                            <th class="px-2 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="max-lg:block">
                        <tr
                            v-for="row in usage.stock.rows"
                            :key="row.id"
                            :class="[rowLook, row.usable ? rowClick : '']"
                            @click="openStock($event, row)"
                        >
                            <td class="min-w-0 max-lg:w-full">
                                <span class="block font-semibold">{{
                                    row.item_name
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ row.sku_code }} · batch
                                    {{ row.batch_number }}</span
                                >
                            </td>
                            <td>{{ row.location }}</td>
                            <td
                                class="font-semibold whitespace-nowrap tabular-nums lg:text-right"
                            >
                                {{
                                    quantityWithUnit(
                                        row.on_hand,
                                        row.stock_unit,
                                    )
                                }}
                            </td>
                            <td>
                                <span class="whitespace-nowrap">{{
                                    formatDate(row.expiry_date)
                                }}</span>
                                <span
                                    v-if="!row.usable"
                                    class="ml-1.5 first-letter:uppercase"
                                    :class="chip.red"
                                    >{{
                                        ineligibleBatchLabels[
                                            row.eligibility_reason ?? ''
                                        ] ?? 'not usable'
                                    }}</span
                                >
                            </td>
                            <td class="text-right max-lg:ml-auto">
                                <button
                                    v-if="row.usable"
                                    type="button"
                                    :class="rowButton"
                                    :aria-label="`Record use or waste: ${row.item_name} batch ${row.batch_number}`"
                                    @click="showRecord(row)"
                                >
                                    Record use or waste
                                </button>
                                <a
                                    v-else
                                    href="/inventory/writeoffs"
                                    :class="rowButton"
                                    title="Expired or held stock cannot be recorded here. Write-off needs a second person to approve."
                                    >Write-off</a
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <CompactPagination
                    v-if="usage.stock.lastPage > 1"
                    class="px-2 pt-2"
                    :current-page="usage.stock.page"
                    :last-page="usage.stock.lastPage"
                    :total="usage.stock.total"
                    @change="(next) => search(usage.entries.page, next)"
                />
            </div>

            <div v-show="view === 'entries'" data-testid="usage-entries">
                <p
                    v-if="usage.entries.rows.length === 0"
                    class="px-2 py-6 text-[13px] text-muted-foreground"
                >
                    {{
                        usage.q
                            ? 'No matches. Try another name or code.'
                            : 'No treatment room usage recorded yet.'
                    }}
                </p>
                <table
                    v-else
                    class="mt-1.5 w-full text-[13px] max-lg:block"
                    aria-label="Entries"
                >
                    <thead class="max-lg:sr-only">
                        <tr class="text-left text-muted-foreground">
                            <th class="px-2 py-2 font-medium">Product</th>
                            <th class="px-2 py-2 text-right font-medium">
                                Quantity
                            </th>
                            <th class="px-2 py-2 font-medium">What happened</th>
                            <th class="px-2 py-2 font-medium">Location</th>
                            <th class="px-2 py-2 font-medium">Recorded</th>
                            <th class="px-2 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="max-lg:block">
                        <tr
                            v-for="row in usage.entries.rows"
                            :key="row.id"
                            :class="rowLook"
                        >
                            <td class="min-w-0 max-lg:w-full">
                                <span class="block font-semibold">{{
                                    row.item_name
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    data-testid="usage-entry-where"
                                    >{{ row.sku_code }} · batch
                                    {{ row.batch_number }} ·
                                    {{ row.usage_number }}</span
                                >
                            </td>
                            <td
                                class="font-semibold whitespace-nowrap tabular-nums lg:text-right"
                            >
                                {{
                                    quantityWithUnit(
                                        row.quantity,
                                        row.base_unit,
                                    )
                                }}
                            </td>
                            <td>
                                <span :class="kindChip(row)">{{
                                    row.reversal_id
                                        ? 'Reversed'
                                        : (usageKindLabels[row.kind] ??
                                          row.kind)
                                }}</span>
                                <span
                                    class="block pt-0.5 text-xs text-muted-foreground"
                                    >{{
                                        usageReasonLabels[row.reason] ??
                                        row.reason
                                    }}</span
                                >
                            </td>
                            <td>
                                {{ row.location
                                }}<span
                                    v-if="row.room"
                                    class="block text-xs text-muted-foreground"
                                    >{{ row.room }}</span
                                >
                            </td>
                            <td>
                                {{ row.recordedAt }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >by
                                    {{
                                        row.recorded_by_name ?? 'Staff member'
                                    }}</span
                                >
                                <span
                                    v-if="row.reversal_id"
                                    class="block text-xs text-muted-foreground"
                                    >Reversed {{ row.reversedAt }} by
                                    {{
                                        row.reversed_by_name ?? 'Staff member'
                                    }}:
                                    {{
                                        usageReversalLabels[
                                            row.reversal_reason ?? ''
                                        ] ?? row.reversal_reason
                                    }}. The stock was put back.</span
                                >
                            </td>
                            <td class="text-right max-lg:ml-auto">
                                <button
                                    v-if="row.canReverse"
                                    type="button"
                                    :class="rowButton"
                                    :aria-label="`Reverse ${row.usage_number}`"
                                    @click="showReverse(row)"
                                >
                                    Reverse
                                </button>
                                <span
                                    v-else-if="
                                        !row.reversal_id &&
                                        usage.canReverse &&
                                        row.recordedByYou
                                    "
                                    class="text-xs text-muted-foreground"
                                    title="You recorded this entry, so a different CA Supervisor, Finance Officer or Director must reverse it."
                                    >Someone else must reverse it</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <CompactPagination
                    v-if="usage.entries.lastPage > 1"
                    class="px-2 pt-2"
                    :current-page="usage.entries.page"
                    :last-page="usage.entries.lastPage"
                    :total="usage.entries.total"
                    @change="(next) => search(next, usage.stock.page)"
                />
            </div>
        </section>
        <Dialog v-model:open="scanning">
            <DialogContent :class="dialog">
                <DialogHeader class="text-left">
                    <DialogTitle class="text-[17px]">Scan barcode</DialogTitle>
                    <DialogDescription class="text-[13px]"
                        >Finds the stock to record.</DialogDescription
                    >
                </DialogHeader>
                <ScanInput
                    context="search"
                    refocus-key="treatment-usage"
                    @found="scanned"
                />
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="open">
            <DialogContent
                class="confirm-card form-card sm:max-w-[560px]"
                data-testid="usage-dialog"
            >
                <DialogTitle>{{
                    operation === 'record'
                        ? 'Record treatment room use or waste'
                        : 'Reverse entry'
                }}</DialogTitle>

                <ConfirmHero
                    v-bind="subject"
                    :destructive="operation === 'reverse'"
                />
                <form @submit.prevent="submit">
                    <div class="form-panel">
                        <DialogDescription>{{
                            operation === 'record'
                                ? 'Takes the stock out straight away. It creates no bill. Do not enter patient details.'
                                : 'Puts the stock back. An entry can be reversed once.'
                        }}</DialogDescription>
                        <template v-if="operation === 'record'">
                            <div
                                class="relative flex w-fit"
                                role="group"
                                aria-label="What happened?"
                            >
                                <SlidingPill />
                                <button
                                    v-for="kind in [
                                        'usage',
                                        'waste',
                                    ] as UsageKind[]"
                                    :key="kind"
                                    type="button"
                                    class="min-h-11 flex-1 rounded-full px-3 text-[13px] font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                                    :class="
                                        form.kind === kind
                                            ? 'bg-card shadow-card'
                                            : 'text-muted-foreground'
                                    "
                                    :aria-pressed="form.kind === kind"
                                    @click="form.kind = kind"
                                >
                                    {{ usageKindLabels[kind] }}
                                </button>
                            </div>
                            <InputError :message="form.errors.kind" />
                            <div class="grid gap-1.5">
                                <span class="text-[13px] font-semibold"
                                    >Reason</span
                                >
                                <div
                                    class="relative flex w-fit max-w-full flex-wrap"
                                    role="group"
                                    aria-label="Reason"
                                >
                                    <SlidingPill />
                                    <button
                                        v-for="reason in usage.reasons[
                                            form.kind
                                        ] ?? []"
                                        :key="reason"
                                        type="button"
                                        :aria-pressed="form.reason === reason"
                                        @click="form.reason = reason"
                                    >
                                        {{
                                            usageReasonLabels[reason] ?? reason
                                        }}
                                    </button>
                                </div>
                                <InputError :message="form.errors.reason" />
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label
                                    class="grid gap-1.5 text-[13px] font-semibold"
                                    ><span>Quantity ({{ form.unit }})</span
                                    ><input
                                        v-model="form.quantity"
                                        inputmode="decimal"
                                        required
                                        :class="field" /><InputError
                                        :message="
                                            form.errors.quantity ??
                                            form.errors.unit
                                        "
                                /></label>
                                <label
                                    v-if="usage.rooms.length > 0"
                                    class="grid gap-1.5 text-[13px] font-semibold"
                                    ><span>Treatment room (optional)</span
                                    ><select
                                        v-model="form.room_id"
                                        :class="field"
                                    >
                                        <option value="">Not recorded</option>
                                        <option
                                            v-for="room in usage.rooms"
                                            :key="room.id"
                                            :value="room.id"
                                        >
                                            {{ room.name }}
                                        </option></select
                                    ><InputError :message="form.errors.room_id"
                                /></label>
                            </div>
                            <InputError
                                :message="
                                    form.errors.batch_id ??
                                    form.errors.location_id
                                "
                            />
                        </template>
                        <div v-else class="grid gap-1.5">
                            <span class="text-[13px] font-semibold"
                                >Why are you reversing it?</span
                            >
                            <div
                                class="relative flex w-fit max-w-full flex-wrap"
                                role="group"
                                aria-label="Why are you reversing it?"
                            >
                                <SlidingPill />
                                <button
                                    v-for="reason in usage.reversalReasons"
                                    :key="reason"
                                    type="button"
                                    :aria-pressed="
                                        form.reversal_reason === reason
                                    "
                                    @click="form.reversal_reason = reason"
                                >
                                    {{ usageReversalLabels[reason] ?? reason }}
                                </button>
                            </div>
                            <InputError :message="errors.reason" />
                        </div>
                        <InputError
                            :message="
                                errors.state ??
                                errors.retry_key ??
                                form.errors.expected_branch_id
                            "
                        />
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :variant="
                                operation === 'reverse'
                                    ? 'destructive'
                                    : 'default'
                            "
                            :disabled="form.processing"
                            >{{
                                operation === 'record'
                                    ? 'Record and take out of stock'
                                    : 'Reverse and put stock back'
                            }}</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
