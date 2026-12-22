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
import { trimQuantity } from '@/lib/supplier-terms';
import type { InventoryDocument } from '@/types/inventory-operations';
const props = defineProps<{
    row: InventoryDocument;
    branchId: number;
    nonce: string;
    // Page 5 (owner, 22 Dec 2026): opened from the Delivery problems card, the problem section starts open.
    problemStart?: boolean;
}>();
const problemOpen = ref(props.problemStart === true);
// One look for every box here, the same as the house Input and the quick receipt beside it.
const field =
    'h-9 w-full min-w-0 rounded-full border border-input bg-field-fill px-3 text-sm text-foreground max-lg:h-11 dark:bg-field-fill/30';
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
        // STK-72: the quantity printed on the delivery order; blank when the paper has none.
        delivery_note_quantity: '',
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
                    delivery_note_quantity:
                        String(line.delivery_note_quantity ?? '').trim() ||
                        null,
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
watch(
    () => props.problemStart,
    (start) => {
        if (start) {
            problemOpen.value = true;
        }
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
            class="mb-3 list-disc space-y-0.5 pl-5 text-[12.5px] text-muted-foreground"
            data-testid="receiving-rules"
        >
            <li>
                Count in the stock unit (tablet, capsule), not boxes. A real
                future expiry is needed for each lot.
            </li>
            <li>
                A lot held back or sent back needs a different person to approve
                it before it is posted.
            </li>
            <li>
                Holding back a lot holds the whole batch at this branch. Only
                Batch holds releases it.
            </li>
        </ul>
        <ScanInput
            context="receiving"
            :refocus-key="`receiving-${row.publicId}`"
            :accept="onOrder"
            @found="highlight"
        />
        <form class="mt-4 space-y-4" @submit.prevent="submit(false)">
            <label class="grid min-w-0 gap-1 text-xs font-medium"
                ><span>Delivery note or supplier invoice reference</span
                ><input
                    v-model="form.delivery_reference"
                    maxlength="120"
                    required
                    :class="field"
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
                class="min-w-0 space-y-3 rounded-[18px] bg-card p-3.5 ring-1 ring-border"
                :class="{
                    'border-2 border-primary':
                        scannedLine === line.line_public_id,
                }"
            >
                <!-- float-left keeps the heading inside the card instead of on its top border -->
                <legend class="float-left mb-1 w-full min-w-0 wrap-anywhere">
                    <span class="text-sm font-semibold">{{
                        row.lines[index].item ?? row.lines[index].sku
                    }}</span>
                    <span
                        v-if="scannedLine === line.line_public_id"
                        class="ml-1 rounded-full bg-muted px-2 py-0.5 text-xs font-medium whitespace-nowrap"
                        >Scanned</span
                    >
                    <span
                        class="block text-[12.5px] font-normal text-muted-foreground"
                        ><template v-if="row.lines[index].item"
                            >{{ row.lines[index].sku }} · </template
                        >Still to come
                        {{
                            trimQuantity(
                                row.lines[index].outstandingQuantity ?? '0',
                            )
                        }}
                        {{ row.lines[index].stockUnit }}</span
                    >
                </legend>
                <div class="clear-both" aria-hidden="true" />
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
                <label
                    class="clear-both flex min-h-11 items-center gap-2 text-sm"
                    ><input
                        v-model="line.included"
                        type="checkbox"
                        class="size-5"
                    />Include this order line</label
                >
                <template v-if="line.included">
                    <label class="grid min-w-0 gap-1 text-xs font-medium"
                        ><span
                            >On the delivery order ({{
                                row.lines[index].stockUnit
                            }}, optional)</span
                        ><input
                            v-model="line.delivery_note_quantity"
                            inputmode="decimal"
                            :class="field"
                    /></label>
                    <label class="grid min-w-0 gap-1 text-xs font-medium"
                        ><span
                            >Physical quantity counted ({{
                                row.lines[index].stockUnit
                            }})</span
                        ><input
                            v-model="line.physical_quantity"
                            inputmode="decimal"
                            required
                            :class="field"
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
                        class="grid min-w-0 grid-cols-2 items-start gap-2.5 rounded-[18px] bg-card-quiet p-3 [&>div]:col-span-full"
                    >
                        <div
                            class="col-span-full flex items-center justify-between gap-2"
                        >
                            <p
                                class="text-[12.5px] font-semibold text-muted-foreground"
                            >
                                Lot {{ number + 1 }}
                            </p>
                            <button
                                v-if="line.lots.length > 1"
                                type="button"
                                class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap text-destructive hover:bg-destructive/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                                @click="line.lots.splice(number, 1)"
                            >
                                Remove lot
                            </button>
                        </div>
                        <label class="grid min-w-0 gap-1 text-xs font-medium"
                            ><span>Batch number</span
                            ><input
                                v-model="entry.batch_number"
                                maxlength="100"
                                required
                                :class="field"
                        /></label>
                        <label class="grid min-w-0 gap-1 text-xs font-medium"
                            ><span>Real expiry date</span
                            ><DateField v-model="entry.expiry_date" required
                        /></label>
                        <label class="grid min-w-0 gap-1 text-xs font-medium"
                            ><span>Lot quantity</span
                            ><input
                                v-model="entry.quantity"
                                inputmode="decimal"
                                required
                                :class="field"
                        /></label>
                        <label class="grid min-w-0 gap-1 text-xs font-medium"
                            ><span>Outcome</span
                            ><select
                                v-model="entry.outcome"
                                :class="field"
                                @change="entry.reason = null"
                            >
                                <option value="accepted">Accepted</option>
                                <option value="quarantined">Quarantined</option>
                                <option value="rejected">Rejected</option>
                            </select></label
                        >
                        <label
                            v-if="entry.outcome !== 'accepted'"
                            class="col-span-full grid min-w-0 gap-1 text-xs font-medium"
                            ><span>Reason</span
                            ><select
                                v-model="entry.reason"
                                required
                                :class="field"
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
                        <div
                            v-if="entry.outcome !== 'rejected'"
                            class="grid min-w-0 gap-1"
                        >
                            <label
                                class="grid min-w-0 gap-1 text-xs font-medium"
                                ><span
                                    >Total paid for this lot (RM,
                                    optional)</span
                                ><input
                                    v-model="entry.cost_total_rm"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    step="0.01"
                                    placeholder="0.00"
                                    :aria-label="`${row.lines[index].sku} lot ${number + 1} total paid RM`"
                                    :aria-describedby="`${row.publicId}-${index}-${number}-lot-cost-help`"
                                    :class="field"
                            /></label>
                            <p
                                :id="`${row.publicId}-${index}-${number}-lot-cost-help`"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                From the supplier invoice. Leave blank to use
                                the order's estimate.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-full border border-dashed border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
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
