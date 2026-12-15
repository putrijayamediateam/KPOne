<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import ReceiptPhotoPicker from '@/components/inventory/ReceiptPhotoPicker.vue';
import ScanInput from '@/components/inventory/ScanInput.vue';
import { DateField } from '@/components/ui/date-field';
import { formatInventoryReason } from '@/lib/inventory-picker';
import { formatDate } from '@/lib/presentation';
import { boxLotHint } from '@/lib/receiving-gs1';
import type { Gs1Read, ScannedSku } from '@/lib/scan';
import type { InventoryDocument } from '@/types/inventory-operations';
const props = defineProps<{
    row: InventoryDocument;
    branchId: number;
    nonce: string;
}>();
const problemOpen = ref(false);
const lot = () => ({
    batch_number: '',
    expiry_date: '',
    quantity: '',
    outcome: 'accepted',
    reason: null as string | null,
    // STK-10B: the total paid for this lot, exactly as on the supplier invoice (RM, two decimals).
    cost_total_rm: '',
    unit: null as string | null,
});
const photos = ref<File[]>([]);
const form = useForm({
    expected_branch_id: props.branchId,
    lock_version: props.row.lockVersion,
    delivery_reference: '',
    idempotency_key: crypto.randomUUID(),
    retry_key: crypto.randomUUID(),
    receipt_session_nonce: props.nonce,
    lines: props.row.lines.map((line) => ({
        included: true,
        line_public_id: line.publicId,
        physical_quantity: '',
        short_delivery: false,
        lots: [lot()],
    })),
});
const reasons = [
    'damaged',
    'wrong_item',
    'short_expiry',
    'documentation_missing',
    'other_approved',
];
/** Exact RM to sen without floating point; null for blank, undefined for an invalid amount. */
function lotTotalSen(
    value: string | number | null | undefined,
): number | null | undefined {
    // A type="number" v-model hands back a number once typed, so read it as text first.
    const text = String(value ?? '').trim();

    if (text === '') {
        return null;
    }

    const match = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(text);

    return match
        ? Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'))
        : undefined;
}
const costError = ref<string | null>(null);
const submit = (review: boolean) => {
    costError.value = form.lines.some((line) =>
        line.lots.some(
            (entry) =>
                entry.outcome !== 'rejected' &&
                lotTotalSen(entry.cost_total_rm) === undefined,
        ),
    )
        ? 'Enter each lot total as RM with up to 2 decimal places, for example 12.34.'
        : null;

    if (costError.value) {
        return;
    }

    form.expected_branch_id = props.branchId;
    form.lock_version = props.row.lockVersion;
    form.receipt_session_nonce = props.nonce;
    form.transform((data) => ({
        ...data,
        ...(review ? {} : { photos: photos.value }),
        lines: data.lines
            .filter((line) => line.included)
            .map(({ included, ...line }) => {
                void included;

                return {
                    ...line,
                    lots: line.lots.map(({ cost_total_rm, ...lot }) => ({
                        ...lot,
                        // A rejected lot never enters stock, so it carries no cost.
                        cost_total_sen:
                            lot.outcome === 'rejected'
                                ? null
                                : (lotTotalSen(cost_total_rm) ?? null),
                        unit:
                            props.row.lines.find(
                                (source) =>
                                    source.publicId === line.line_public_id,
                            )?.stockUnit ?? null,
                    })),
                };
            }),
    })).post(
        `/inventory/purchase-orders/${props.row.publicId}/${review ? 'receiving-reviews' : 'receipts'}`,
        { preserveScroll: true },
    );
};
// STK-9: a scan only finds and highlights the order line; it never ticks, fills or saves anything.
const scannedLine = ref<string | null>(null);
// STK-26: what a GS1 box said (batch, expiry). Shown as a hint on the scanned line only; it never fills a lot.
const boxRead = ref<Gs1Read | null>(null);
const boxHint = computed(() => {
    const line = form.lines.find(
        (entry) => entry.line_public_id === scannedLine.value,
    );

    return line ? boxLotHint(boxRead.value, line.lots, formatDate) : null;
});
function lineFor(sku: ScannedSku) {
    return props.row.lines.find((line) => line.skuPublicId === sku.public_id);
}
function onOrder(sku: ScannedSku): string | null {
    if (lineFor(sku)) {
        return null;
    }

    // STK-26: a refused scan must not leave the previous box's batch on screen.
    boxRead.value = null;

    return `SKU ${sku.sku_code} · ${sku.item_name} is not on this receiving order. Nothing was changed.`;
}
async function highlight(sku: ScannedSku, gs1: Gs1Read | null = null) {
    const line = lineFor(sku);

    if (!line) {
        return;
    }

    scannedLine.value = line.publicId;
    boxRead.value = gs1;
    await nextTick();
    // Keep focus in the scan box: moving it into a quantity field would let the next scan type into it and
    // submit the receipt with its Enter.
    document
        .getElementById(`receiving-line-${line.publicId}`)
        ?.scrollIntoView({ block: 'center', behavior: 'smooth' });
}
watch(
    () => [form.delivery_reference, JSON.stringify(form.lines)],
    () => {
        form.idempotency_key = crypto.randomUUID();
        form.retry_key = crypto.randomUUID();
    },
);
watch(
    () => [props.branchId, props.row.lockVersion],
    () => {
        form.reset();
        form.clearErrors();
    },
);
</script>
<template>
    <!-- Owner, 15 Dec 2026: the second form waits behind a button, so the quick receipt is the one form seen. -->
    <button
        v-if="!problemOpen"
        type="button"
        class="inline-flex min-h-11 items-center justify-center gap-2 self-start rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2"
        data-testid="delivery-problem-open"
        @click="problemOpen = true"
    >
        Problem with this delivery?
    </button>
    <section
        v-show="problemOpen"
        class="min-w-0 rounded-[22px] bg-card-quiet p-[18px]"
        :aria-labelledby="`split-lots-${row.publicId}`"
    >
        <div class="mb-3 flex items-start justify-between gap-3">
            <div>
                <h4
                    :id="`split-lots-${row.publicId}`"
                    class="text-[15px] font-semibold"
                >
                    Split lots and exceptions
                </h4>
                <p class="text-[12.5px] text-muted-foreground">
                    For more than one batch of a medicine, or items damaged,
                    held back or sent back.
                </p>
            </div>
            <button
                type="button"
                class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2"
                @click="problemOpen = false"
            >
                Close
            </button>
        </div>
        <ul
            class="mb-3 flex flex-col gap-1 rounded-[18px] bg-card p-3 text-[13px] text-muted-foreground"
            data-testid="receiving-rules"
        >
            <li class="flex gap-2">
                <span aria-hidden="true" class="text-success">✓</span
                ><span>{{
                    'A real future expiry and delivery reference are required.'
                }}</span>
            </li>
            <li class="flex gap-2">
                <span aria-hidden="true" class="text-success">✓</span
                ><span>{{
                    'Enter SKU base stock units, never purchase packs; identity factor 1.000.'
                }}</span>
            </li>
            <li class="flex gap-2">
                <span aria-hidden="true" class="text-success">✓</span
                ><span>{{ 'Maximum 100 lots per receipt.' }}</span>
            </li>
            <li class="flex gap-2">
                <span aria-hidden="true" class="text-success">✓</span
                ><span>{{
                    'Exceptions need a different approver before posting.'
                }}</span>
            </li>
            <li class="flex gap-2">
                <span aria-hidden="true" class="text-success">✓</span
                ><span>{{
                    'Quarantine holds the whole batch at this branch, including any earlier balance.'
                }}</span>
            </li>
            <li class="flex gap-2">
                <span aria-hidden="true" class="text-success">✓</span
                ><span>{{ 'Nothing here releases a hold.' }}</span>
            </li>
        </ul>
        <ScanInput
            context="receiving"
            :refocus-key="`receiving-${row.publicId}`"
            :accept="onOrder"
            @found="highlight"
        />
        <form class="space-y-4" @submit.prevent="submit(false)">
            <label class="grid gap-2 text-[13px] font-medium"
                >Delivery note or supplier invoice reference<input
                    v-model="form.delivery_reference"
                    maxlength="120"
                    required
                    class="h-11 min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
            /></label>
            <ReceiptPhotoPicker
                v-model="photos"
                :label="`${row.number} delivery order photos`"
            />
            <h3 class="text-[15px] font-semibold">Lines on the order</h3>
            <fieldset
                v-for="(line, index) in form.lines"
                :id="`receiving-line-${line.line_public_id}`"
                :key="line.line_public_id"
                class="min-w-0 space-y-3 rounded-[18px] bg-card p-3.5 shadow-card ring-1 ring-foreground/[0.04]"
                :class="{
                    'border-2 border-primary':
                        scannedLine === line.line_public_id,
                }"
            >
                <legend class="max-w-full px-1 font-medium wrap-anywhere">
                    {{ row.lines[index].sku }}
                    <span
                        v-if="scannedLine === line.line_public_id"
                        class="ml-1 rounded-full bg-muted px-2 py-0.5 text-xs font-medium whitespace-nowrap"
                        >Scanned</span
                    >
                </legend>
                <!-- STK-26: present for the whole time the line is the scanned one, so a change of text is announced. -->
                <p
                    v-if="scannedLine === line.line_public_id"
                    class="text-sm wrap-anywhere empty:sr-only"
                    :class="
                        boxHint?.warn
                            ? 'font-medium text-warning-strong'
                            : 'text-muted-foreground'
                    "
                    role="status"
                    data-testid="receiving-box-hint"
                >
                    {{ boxHint?.message ?? '' }}
                </p>
                <label class="flex min-h-11 items-center gap-2"
                    ><input
                        v-model="line.included"
                        type="checkbox"
                        class="size-5"
                    />Include this order line</label
                >
                <template v-if="line.included">
                    <label class="grid gap-2 text-[13px] font-medium"
                        >Physical quantity counted ({{
                            row.lines[index].stockUnit
                        }})<input
                            v-model="line.physical_quantity"
                            inputmode="decimal"
                            required
                            class="h-11 min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                    /></label>
                    <label class="flex min-h-11 items-center gap-2 text-sm"
                        ><input
                            v-model="line.short_delivery"
                            type="checkbox"
                            class="size-5"
                        />Declared short delivery (requires approval)</label
                    >
                    <div
                        v-for="(entry, number) in line.lots"
                        :key="number"
                        class="grid min-w-0 gap-2.5 rounded-[18px] bg-card-quiet p-3 sm:grid-cols-2 2xl:grid-cols-3"
                    >
                        <p
                            class="text-[12.5px] font-semibold text-muted-foreground sm:col-span-2 2xl:col-span-3"
                        >
                            Lot {{ number + 1 }}
                        </p>
                        <label class="grid gap-2 text-[13px] font-medium"
                            >Batch number<input
                                v-model="entry.batch_number"
                                maxlength="100"
                                required
                                class="h-11 min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                        /></label>
                        <label class="grid gap-2 text-[13px] font-medium"
                            >Real expiry date<DateField
                                v-model="entry.expiry_date"
                                required
                        /></label>
                        <label class="grid gap-2 text-[13px] font-medium"
                            >Lot quantity<input
                                v-model="entry.quantity"
                                inputmode="decimal"
                                required
                                class="h-11 min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                        /></label>
                        <div
                            v-if="entry.outcome !== 'rejected'"
                            class="grid min-w-0 gap-1"
                        >
                            <label class="grid gap-1 text-sm"
                                >Total paid for this lot (RM, optional)<input
                                    v-model="entry.cost_total_rm"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    step="0.01"
                                    placeholder="0.00"
                                    :aria-label="`${row.lines[index].sku} lot ${number + 1} total paid RM`"
                                    :aria-describedby="`${row.publicId}-${index}-${number}-lot-cost-help`"
                                    class="h-11 min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                            /></label>
                            <p
                                :id="`${row.publicId}-${index}-${number}-lot-cost-help`"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                From the supplier invoice. Leave blank to use
                                the order's estimate.
                            </p>
                        </div>
                        <label class="grid gap-2 text-[13px] font-medium"
                            >Outcome<select
                                v-model="entry.outcome"
                                class="h-11 min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                                @change="entry.reason = null"
                            >
                                <option value="accepted">Accepted</option>
                                <option value="quarantined">Quarantined</option>
                                <option value="rejected">Rejected</option>
                            </select></label
                        >
                        <label
                            v-if="entry.outcome !== 'accepted'"
                            class="grid gap-2 text-[13px] font-medium"
                            >Controlled reason<select
                                v-model="entry.reason"
                                required
                                class="h-11 min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                            >
                                <option :value="null" disabled>
                                    Choose a reason
                                </option>
                                <option
                                    v-for="reason in reasons"
                                    :key="reason"
                                    :value="reason"
                                >
                                    {{ formatInventoryReason(reason) }}
                                </option>
                            </select></label
                        >
                        <button
                            type="button"
                            class="inline-flex min-h-11 items-center justify-center self-end rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                            :disabled="line.lots.length === 1"
                            @click="line.lots.splice(number, 1)"
                        >
                            Remove lot
                        </button>
                    </div>
                    <button
                        type="button"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-[10px] border border-dashed border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                        :disabled="line.lots.length >= 20"
                        @click="line.lots.push(lot())"
                    >
                        Add lot (maximum 20)
                    </button>
                </template>
            </fieldset>
            <p v-if="costError" class="text-sm text-destructive" role="alert">
                {{ costError }}
            </p>
            <p
                v-for="(error, key) in form.errors"
                :key="key"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ error }}
            </p>
            <div class="flex flex-wrap gap-2">
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                    :disabled="form.processing"
                >
                    Post receipt</button
                ><button
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                    :disabled="form.processing"
                    @click="submit(true)"
                >
                    Request exception approval
                </button>
            </div>
        </form>
    </section>
</template>
