<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import ReceiptPhotoLinks from '@/components/inventory/ReceiptPhotoLinks.vue';
import ReceiptPhotoPicker from '@/components/inventory/ReceiptPhotoPicker.vue';
import { formatInventoryReason } from '@/lib/inventory-picker';
import { formatDate } from '@/lib/presentation';
type Review = {
    public_id: string;
    order_public_id: string;
    order_number: string;
    kind: string;
    receiver_user_id: number;
    receiver_name?: string | null;
    order_lock_version: number;
    version: number;
    approval_id: number | null;
    consumption_id: number | null;
    canApprove: boolean;
    canPost: boolean;
    reason_codes: string[];
    payload: {
        delivery_reference?: string;
        reason?: string;
        lines?: {
            physical_quantity: string;
            lots: {
                batch_number: string;
                expiry_date: string;
                quantity: string;
                outcome: string;
                reason: string | null;
            }[];
        }[];
    };
};
type ReceiptRow = {
    public_id: string;
    delivery_reference: string;
    received_at_local: string;
    received_by_user_id: number;
    received_by_name?: string | null;
    order_public_id: string;
    order_number: string;
    order_version: number;
    canCorrect: boolean;
    correction_id: number | null;
    photos?: string[];
};
type ReviewPage = {
    branchId: number;
    timezone: string;
    receipts: {
        page: number;
        lastPage: number;
        total: number;
        rows: ReceiptRow[];
    };
    page: number;
    lastPage: number;
    total: number;
    rows: Review[];
};
const props = defineProps<{
    branchId: number;
    nonce: string;
    // Owner, 21 Dec 2026 (prototype): on Purchase orders the reviews come with the page and show as two cards,
    // "Delivery problems" and "Corrections after posting".
    variant?: 'po';
    data?: ReviewPage | null;
}>();
// TIDY-4: stored values in words.
const reviewKindLabel = (kind: string) =>
    ({ receipt: 'Receipt', correction: 'Correction' })[kind] ?? kind;
const lotOutcomeLabel = (outcome: string) =>
    ({
        accepted: 'Accepted',
        quarantined: 'Quarantined',
        rejected: 'Rejected',
    })[outcome] ?? outcome;
const page = usePage<{ receiving?: ReviewPage }>();
const loadedForBranch = ref<number | null>(null);
const reviews = computed(() =>
    props.variant === 'po'
        ? (props.data ?? null)
        : loadedForBranch.value === props.branchId &&
            page.props.receiving?.branchId === props.branchId
          ? page.props.receiving
          : null,
);
const keys = reactive<Record<string, string>>({});
const errors = ref<string[]>([]);
const correctionReasons = reactive<Record<string, string>>({});
const resetCorrectionKey = (id: string) => {
    keys['correction-' + id] = crypto.randomUUID();
};
const requestCorrection = (row: ReceiptRow) => {
    keys['correction-' + row.public_id] ??= crypto.randomUUID();
    router.post(
        `/inventory/purchase-orders/${row.order_public_id}/receiving-reviews`,
        {
            expected_branch_id: props.branchId,
            lock_version: row.order_version,
            retry_key: keys['correction-' + row.public_id],
            kind: 'correction',
            receipt_public_id: row.public_id,
            reason: correctionReasons[row.public_id] ?? '',
            receipt_session_nonce: props.nonce,
        },
        {
            preserveScroll: true,
            onError: (bag) => {
                errors.value = Object.values(bag);
            },
            onSuccess: () => load(),
        },
    );
};
const busy = ref(false);
// STK-62b: photos of the delivery order, required to post an approved delivery.
const postPhotos = reactive<Record<string, File[]>>({});
const load = (number = 1) =>
    props.variant === 'po'
        ? router.reload({
              only: ['receiving'],
              data: { receiving_page: number },
          })
        : router.get(
              '/inventory',
              {
                  ...Object.fromEntries(new URLSearchParams(location.search)),
                  receiving_page: number,
              },
              {
                  only: ['receiving'],
                  onSuccess: () => {
                      loadedForBranch.value = props.branchId;
                  },
                  preserveState: true,
                  preserveScroll: true,
              },
          );
const act = (row: Review, approve: boolean) => {
    keys[row.public_id] ??= crypto.randomUUID();
    busy.value = true;
    errors.value = [];
    const path = approve
        ? `/inventory/receiving-reviews/${row.public_id}/approve`
        : row.kind === 'correction'
          ? `/inventory/receiving-reviews/${row.public_id}/reverse`
          : `/inventory/purchase-orders/${row.order_public_id}/receipts`;
    router.post(
        path,
        {
            ...row.payload,
            expected_branch_id: props.branchId,
            lock_version: approve ? 1 : row.order_lock_version,
            review_lock_version: 2,
            review_public_id: row.public_id,
            idempotency_key: row.public_id,
            retry_key: keys[row.public_id],
            receipt_session_nonce: props.nonce,
            ...(!approve && row.kind !== 'correction'
                ? { photos: postPhotos[row.public_id] ?? [] }
                : {}),
        },
        {
            preserveScroll: true,
            onError: (bag) => {
                errors.value = Object.values(bag);
            },
            onSuccess: () => load(reviews.value?.page ?? 1),
            onFinish: () => {
                busy.value = false;
            },
        },
    );
};
// The five newest posted receipts, each with "Ask for a correction"; older ones are on the Receiving log.
const recentReceipts = computed(() =>
    (reviews.value?.receipts.rows ?? []).slice(0, 5),
);
const problemRows = computed(() =>
    (reviews.value?.rows ?? []).filter((row) => row.kind !== 'correction'),
);
const correctionRows = computed(() =>
    (reviews.value?.rows ?? []).filter((row) => row.kind === 'correction'),
);
const statusOf = (row: Review): string =>
    row.consumption_id
        ? 'Posted'
        : row.approval_id
          ? 'Approved'
          : 'Waiting for approval';
const statusTone = (row: Review): string =>
    row.consumption_id || row.approval_id
        ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300'
        : 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300';
const whatOf = (row: Review): string =>
    [
        row.payload.delivery_reference,
        row.reason_codes.map(formatInventoryReason).join(', '),
        ...(row.payload.lines ?? []).flatMap((line) =>
            line.lots.map(
                (lot) =>
                    `${lot.batch_number} × ${lot.quantity} ${lotOutcomeLabel(lot.outcome).toLowerCase()}`,
            ),
        ),
    ]
        .filter(Boolean)
        .join(' · ');
watch(
    () => props.branchId,
    () => {
        errors.value = [];
        loadedForBranch.value = null;

        for (const key of Object.keys(correctionReasons)) {
            delete correctionReasons[key];
        }

        for (const key of Object.keys(keys)) {
            delete keys[key];
        }
    },
);
</script>
<template>
    <template v-if="variant === 'po'">
        <p
            v-for="error in errors"
            :key="error"
            role="alert"
            class="text-sm text-destructive"
        >
            {{ error }}
        </p>
        <section
            class="flex min-w-0 flex-col gap-2.5 rounded-[18px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="delivery-problems-title"
            data-testid="po-delivery-problems"
        >
            <div class="flex flex-wrap items-start justify-between gap-2.5">
                <div class="min-w-0 flex-1">
                    <h2
                        id="delivery-problems-title"
                        class="text-base font-bold"
                    >
                        Delivery problems
                    </h2>
                    <p
                        class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                    >
                        When receiving, "Problem with this delivery?" records
                        damaged, short or wrong stock. Items not on the PO go to
                        Receiving reviews. Another person (Director, CA
                        Supervisor or Finance) approves the exception before the
                        receipt posts. One line can have several lots (batch +
                        expiry), up to 20.
                    </p>
                </div>
                <!-- Page 5 (owner, 22 Dec 2026): "Problem with this delivery?" on the card too. -->
                <slot name="problem-action" />
            </div>
            <p
                v-if="!problemRows.length"
                class="py-2 text-[13px] text-muted-foreground"
            >
                No delivery problem waiting.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[720px] border-collapse text-[13px]">
                    <thead>
                        <tr class="text-left text-xs text-muted-foreground">
                            <th class="px-2 py-2 font-medium">PO</th>
                            <th class="px-2 py-2 font-medium">What</th>
                            <th class="px-2 py-2 font-medium">By</th>
                            <th class="px-2 py-2 font-medium">Status</th>
                            <th class="px-2 py-2 font-medium">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in problemRows"
                            :key="row.public_id"
                            class="border-t border-border align-top"
                        >
                            <td class="px-2 py-2.5 font-semibold">
                                {{ row.order_number }}
                            </td>
                            <td class="px-2 py-2.5 wrap-anywhere">
                                {{ whatOf(row) }}
                            </td>
                            <td class="px-2 py-2.5">
                                {{ row.receiver_name ?? 'Staff member' }}
                            </td>
                            <td class="px-2 py-2.5">
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                    :class="statusTone(row)"
                                    >{{ statusOf(row) }}</span
                                >
                            </td>
                            <td class="px-2 py-2.5">
                                <div class="flex flex-col items-end gap-1.5">
                                    <button
                                        v-if="row.canApprove"
                                        type="button"
                                        class="inline-flex min-h-9 items-center rounded-full bg-primary px-3 text-xs font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                                        :disabled="busy"
                                        @click="act(row, true)"
                                    >
                                        Approve delivery exception
                                    </button>
                                    <template v-if="row.canPost">
                                        <ReceiptPhotoPicker
                                            :model-value="
                                                postPhotos[row.public_id] ?? []
                                            "
                                            :label="`${row.order_number} delivery order photos`"
                                            @update:model-value="
                                                postPhotos[row.public_id] =
                                                    $event
                                            "
                                        />
                                        <button
                                            type="button"
                                            class="inline-flex min-h-9 items-center rounded-full border border-primary/35 px-3 text-xs font-semibold text-primary hover:bg-primary/10 disabled:opacity-50"
                                            :disabled="busy"
                                            @click="act(row, false)"
                                        >
                                            Post approved delivery
                                        </button>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <section
            class="flex min-w-0 flex-col gap-2.5 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="corrections-title"
            data-testid="po-corrections"
        >
            <div>
                <h2 id="corrections-title" class="text-base font-bold">
                    Corrections after posting
                </h2>
                <p class="text-xs text-muted-foreground">
                    A posted receipt is never edited. If it was wrong, ask for a
                    reversing correction; another person approves it and the
                    stock is reversed with a record.
                </p>
            </div>
            <p
                v-if="!reviews?.receipts.rows.length && !correctionRows.length"
                class="py-2 text-[13px] text-muted-foreground"
            >
                No posted receipt yet.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full min-w-[720px] border-collapse text-[13px]">
                    <thead>
                        <tr class="text-left text-xs text-muted-foreground">
                            <th class="px-2 py-2 font-medium">Receipt</th>
                            <th class="px-2 py-2 font-medium">What</th>
                            <th class="px-2 py-2 font-medium">By</th>
                            <th class="px-2 py-2 font-medium">Status</th>
                            <th class="px-2 py-2 font-medium">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in correctionRows"
                            :key="row.public_id"
                            class="border-t border-border align-top"
                        >
                            <td class="px-2 py-2.5 font-semibold">
                                {{ row.order_number }}
                            </td>
                            <td class="px-2 py-2.5 wrap-anywhere">
                                Correction:
                                {{ formatInventoryReason(row.payload.reason) }}
                            </td>
                            <td class="px-2 py-2.5">
                                {{ row.receiver_name ?? 'Staff member' }}
                            </td>
                            <td class="px-2 py-2.5">
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                    :class="statusTone(row)"
                                    >{{
                                        row.consumption_id
                                            ? 'Reversed'
                                            : statusOf(row)
                                    }}</span
                                >
                            </td>
                            <td class="px-2 py-2.5 text-right">
                                <button
                                    v-if="row.canApprove"
                                    type="button"
                                    class="inline-flex min-h-9 items-center rounded-full bg-primary px-3 text-xs font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                                    :disabled="busy"
                                    @click="act(row, true)"
                                >
                                    Approve correction
                                </button>
                                <button
                                    v-if="row.canPost"
                                    type="button"
                                    class="inline-flex min-h-9 items-center rounded-full border border-primary/35 px-3 text-xs font-semibold text-primary hover:bg-primary/10 disabled:opacity-50"
                                    :disabled="busy"
                                    @click="act(row, false)"
                                >
                                    Post reversing correction
                                </button>
                            </td>
                        </tr>
                        <tr
                            v-for="receipt in recentReceipts"
                            :key="receipt.public_id"
                            class="border-t border-border align-top"
                        >
                            <td class="px-2 py-2.5">
                                <span class="block font-semibold">{{
                                    receipt.delivery_reference
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ receipt.order_number }}</span
                                >
                            </td>
                            <td class="px-2 py-2.5">
                                Received {{ receipt.received_at_local }}
                                <ReceiptPhotoLinks :photos="receipt.photos" />
                            </td>
                            <td class="px-2 py-2.5">
                                {{ receipt.received_by_name ?? 'Staff member' }}
                            </td>
                            <td class="px-2 py-2.5 text-xs">
                                {{
                                    receipt.correction_id
                                        ? 'Reversing correction kept'
                                        : ''
                                }}
                            </td>
                            <td class="px-2 py-2.5">
                                <div
                                    v-if="receipt.canCorrect"
                                    class="flex flex-wrap items-center justify-end gap-1.5"
                                >
                                    <select
                                        v-model="
                                            correctionReasons[receipt.public_id]
                                        "
                                        class="h-9 rounded-[10px] border border-input bg-field-fill px-2 text-xs"
                                        aria-label="Correction reason"
                                        @change="
                                            resetCorrectionKey(
                                                receipt.public_id,
                                            )
                                        "
                                    >
                                        <option value="" disabled>
                                            Choose a reason
                                        </option>
                                        <option
                                            v-for="reason in [
                                                'duplicate_delivery',
                                                'incorrect_quantity',
                                                'incorrect_batch',
                                                'other_approved',
                                            ]"
                                            :key="reason"
                                            :value="reason"
                                        >
                                            {{ formatInventoryReason(reason) }}
                                        </option>
                                    </select>
                                    <button
                                        type="button"
                                        class="inline-flex min-h-9 items-center rounded-full border border-primary/35 px-3 text-xs font-semibold text-primary hover:bg-primary/10 disabled:opacity-50"
                                        :disabled="
                                            !correctionReasons[
                                                receipt.public_id
                                            ]
                                        "
                                        @click="requestCorrection(receipt)"
                                    >
                                        Ask for a correction
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </template>
    <section
        v-else
        class="min-w-0 space-y-3 rounded-xl border bg-card p-4 shadow-card"
        aria-label="Receiving exception reviews"
    >
        <h4 class="font-semibold">Delivery exceptions and corrections</h4>
        <p class="text-sm text-muted-foreground">
            A different CA Supervisor, Finance Officer or Director must approve.
            The original receiver posts the unchanged delivery after approval.
            Quarantined stock is released separately, as a batch hold release by
            a Finance Officer or Director.
        </p>
        <button
            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
            @click="load()"
        >
            Load receiving reviews
        </button>
        <p
            v-for="error in errors"
            :key="error"
            role="alert"
            class="text-sm text-destructive"
        >
            {{ error }}
        </p>
        <template v-if="reviews">
            <h5 class="font-semibold">Posted receiving evidence</h5>
            <p class="text-sm text-muted-foreground">
                {{ reviews.receipts.total }}
                {{ reviews.receipts.total === 1 ? 'receipt' : 'receipts' }} · 25
                per page · Times use {{ reviews.timezone }}. Corrections reverse
                a whole untouched receipt; they never edit its evidence. Stock
                that has moved out requires owner review.
            </p>
            <article
                v-for="receipt in reviews.receipts.rows"
                :key="receipt.public_id"
                class="min-w-0 space-y-2 rounded-[10px] bg-card-quiet p-3"
            >
                <p class="font-medium wrap-anywhere">
                    {{ receipt.order_number }} ·
                    {{ receipt.delivery_reference }}
                </p>
                <p class="text-sm">
                    {{ receipt.received_at_local }} · Received by
                    {{ receipt.received_by_name ?? 'Staff member' }}
                    ·
                    {{
                        receipt.correction_id
                            ? 'Reversing correction retained'
                            : 'Original receipt retained'
                    }}
                </p>
                <ReceiptPhotoLinks :photos="receipt.photos" />
                <template v-if="receipt.canCorrect">
                    <label class="grid gap-2 text-[13px] font-medium"
                        ><span>Correction reason</span
                        ><select
                            v-model="correctionReasons[receipt.public_id]"
                            class="h-11 min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                            @change="resetCorrectionKey(receipt.public_id)"
                        >
                            <option value="" disabled>Choose a reason</option>
                            <option
                                v-for="reason in [
                                    'duplicate_delivery',
                                    'incorrect_quantity',
                                    'incorrect_batch',
                                    'other_approved',
                                ]"
                                :key="reason"
                                :value="reason"
                            >
                                {{ formatInventoryReason(reason) }}
                            </option>
                        </select></label
                    >
                    <button
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                        :disabled="!correctionReasons[receipt.public_id]"
                        @click="requestCorrection(receipt)"
                    >
                        Request reversing correction
                    </button>
                </template>
            </article>
            <div class="flex flex-wrap gap-3">
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                    :disabled="reviews.receipts.page <= 1"
                    @click="
                        router.get(
                            '/inventory',
                            {
                                receiving_receipts_page:
                                    reviews.receipts.page - 1,
                            },
                            {
                                only: ['receiving'],
                                preserveState: true,
                                preserveScroll: true,
                            },
                        )
                    "
                >
                    Previous receipts</button
                ><button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                    :disabled="
                        reviews.receipts.page >= reviews.receipts.lastPage
                    "
                    @click="
                        router.get(
                            '/inventory',
                            {
                                receiving_receipts_page:
                                    reviews.receipts.page + 1,
                            },
                            {
                                only: ['receiving'],
                                preserveState: true,
                                preserveScroll: true,
                            },
                        )
                    "
                >
                    Next receipts
                </button>
            </div>

            <p class="text-sm text-muted-foreground">
                {{ reviews.total }}
                {{ reviews.total === 1 ? 'review' : 'reviews' }} · Page
                {{ reviews.page }} / {{ reviews.lastPage }} · 25 per page
            </p>
            <article
                v-for="row in reviews.rows"
                :key="row.public_id"
                class="min-w-0 space-y-2 rounded-[10px] bg-card-quiet p-3"
            >
                <h5 class="font-semibold wrap-anywhere">
                    {{ row.order_number }} · {{ reviewKindLabel(row.kind) }}
                </h5>
                <p class="text-sm">
                    Received by {{ row.receiver_name ?? 'Staff member' }} ·
                    {{
                        row.consumption_id
                            ? 'Posted'
                            : row.approval_id
                              ? 'Approved'
                              : 'Awaiting independent approval'
                    }}
                </p>
                <p class="text-sm wrap-anywhere">
                    {{
                        row.payload.delivery_reference ??
                        formatInventoryReason(row.payload.reason)
                    }}
                    ·
                    {{ row.reason_codes.map(formatInventoryReason).join(', ') }}
                </p>
                <div
                    v-for="(line, index) in row.payload.lines ?? []"
                    :key="index"
                    class="space-y-1 text-sm"
                >
                    <p>Physical quantity: {{ line.physical_quantity }}</p>
                    <p
                        v-for="(lot, lotIndex) in line.lots"
                        :key="lotIndex"
                        class="wrap-anywhere"
                    >
                        {{ lot.batch_number }} · Expires
                        {{ formatDate(lot.expiry_date) }} · {{ lot.quantity }} ·
                        {{ lotOutcomeLabel(lot.outcome) }}
                        {{ formatInventoryReason(lot.reason) }}
                    </p>
                </div>
                <button
                    v-if="row.canApprove"
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                    :disabled="busy"
                    @click="act(row, true)"
                >
                    Approve delivery exception
                </button>
                <ReceiptPhotoPicker
                    v-if="row.canPost && row.kind !== 'correction'"
                    :model-value="postPhotos[row.public_id] ?? []"
                    @update:model-value="postPhotos[row.public_id] = $event"
                    :label="`${row.order_number} delivery order photos`"
                />
                <button
                    v-if="row.canPost"
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                    :disabled="busy"
                    @click="act(row, false)"
                >
                    {{
                        row.kind === 'correction'
                            ? 'Post reversing correction'
                            : 'Post approved delivery'
                    }}
                </button>
            </article>
            <div class="flex flex-wrap gap-3">
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                    :disabled="reviews.page <= 1"
                    @click="load(reviews.page - 1)"
                >
                    Previous reviews</button
                ><button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50"
                    :disabled="reviews.page >= reviews.lastPage"
                    @click="load(reviews.page + 1)"
                >
                    Next reviews
                </button>
            </div>
        </template>
    </section>
</template>
