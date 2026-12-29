<script setup lang="ts">
/**
 * Owner, 22 Dec 2026 ("fix bagi sama mcm prototype"): every Stock out reason and Transfer now save inside the pop-up,
 * like the prototype: the product, its SKU (batch), the branch, the quantity and a note, with "At X: N now, M after".
 * Used or wasted in the treatment room, returned to supplier and a transfer between this branch's places post to their
 * own server actions (which check everything again) and the person stays on the page. Stock in from a delivery still
 * goes to receiving (a delivery is counted against its PO), and a patient's return still opens their Dispensary case.
 *
 * Run test (owner, 21 Dec 2026, "yes buat 1,2,3,4"): the prototype's one Stock adjustment pop-up. Stock in, Stock out
 * or Transfer, a reason, the product, its batch (SKU) and branch, the quantity and a reference. A write-off (Stock out ›
 * Expired, Lost or damaged, Other) is saved from here and waits for a second person; every other reason carries the
 * product to the page that records it, because those need their own steps (a PO receipt with photos, a patient's
 * treatment usage, a supplier return, a blind count or a store request). The server checks everything again.
 */
import type { FormDataConvertible } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { requestJson } from '@/lib/json-client';
import { trimQuantity } from '@/lib/supplier-terms';

type Batch = {
    balanceId: number;
    balanceVersion: number;
    quantity: string;
    unit: string;
    batch: string;
    expiry: string;
    location: string;
    place: string;
    batchId: number;
    batchPublicId: string;
    skuPublicId: string;
    locationId: number;
    locationPublicId: string;
    central: boolean;
};
type Place = { publicId: string; name: string; central: boolean };
type ReturnCase = {
    publicId: string;
    patientName: string;
    patientNumber: string;
    visitNumber: string;
    completedOn: string | null;
    medicineCount: number;
    caseUrl: string;
};
type Options = {
    branchId: number;
    branchName: string;
    can: Record<
        | 'recordUsage'
        | 'writeOff'
        | 'count'
        | 'receive'
        | 'receiveOrders'
        | 'returns'
        | 'recordReturn'
        | 'transfer'
        | 'move',
        boolean
    >;
    batches: Batch[];
    returnLots: Record<string, number>;
    locations: Place[];
    cases: ReturnCase[];
};
type Kind = 'in' | 'out' | 'transfer';
type Reason = {
    label: string;
    kind: Kind;
    allowed: (can: Options['can']) => boolean;
    // A write-off reason saved here; otherwise the page that records it.
    writeoff?: 'expired' | 'damaged' | 'other_approved';
    // Saved here through the treatment-room record or a supplier return request.
    usage?: 'usage' | 'waste';
    supplierReturn?: boolean;
    href?: string;
};

const REASONS: Reason[] = [
    {
        label: 'Delivery or other',
        kind: 'in',
        allowed: (c) => c.receiveOrders,
        href: '/inventory/purchase-orders',
    },
    {
        // A patient's return never goes back on the shelf: it is recorded on the Dispensary case and checked there.
        label: 'Returned by patient',
        kind: 'in',
        allowed: (c) => c.recordReturn,
        href: '/dispensary',
    },
    {
        label: 'Expired',
        kind: 'out',
        allowed: (c) => c.writeOff,
        writeoff: 'expired',
    },
    {
        label: 'Lost or damaged',
        kind: 'out',
        allowed: (c) => c.writeOff,
        writeoff: 'damaged',
    },
    {
        label: 'Returned to supplier',
        kind: 'out',
        allowed: (c) => c.returns,
        supplierReturn: true,
    },
    {
        label: 'Treatment room use',
        kind: 'out',
        allowed: (c) => c.recordUsage,
        usage: 'usage',
    },
    {
        label: 'Treatment room wastage',
        kind: 'out',
        allowed: (c) => c.recordUsage,
        usage: 'waste',
    },
    {
        label: 'Other',
        kind: 'out',
        allowed: (c) => c.writeOff,
        writeoff: 'other_approved',
    },
    {
        label: 'Move stock',
        kind: 'transfer',
        allowed: (c) => c.transfer,
    },
];
const USAGE_REASONS: Record<'usage' | 'waste', Record<string, string>> = {
    usage: {
        procedure: 'Procedure',
        wound_care: 'Wound care',
        nebulisation: 'Nebulisation',
        injection: 'Injection',
        other_clinical_use: 'Other clinical use',
    },
    waste: {
        opened_not_used: 'Opened, not used',
        spilled_or_broken: 'Spilled or broken',
        contaminated: 'Contaminated',
        other_waste: 'Other waste',
    },
};
const RETURN_REASONS: Record<string, string> = {
    damaged: 'Damaged',
    short_expiry: 'Short expiry',
    quality_issue: 'Quality issue',
    recall: 'Recall',
    wrong_item: 'Wrong item',
    overstock_agreed: 'Overstock (agreed)',
    other_agreed: 'Other (agreed)',
};
const TYPES: { key: Kind; label: string }[] = [
    { key: 'in', label: 'Stock in' },
    { key: 'out', label: 'Stock out' },
    { key: 'transfer', label: 'Transfer' },
];

const open = defineModel<boolean>('open', { default: false });
const props = defineProps<{
    expectedBranchId: number;
    sku?: { publicId: string; label: string } | null;
}>();

const options = ref<Options | null>(null);
const loadError = ref('');
const type = ref<Kind>('in');
const reasonLabel = ref('');
const skuId = ref<string | number>('');
const skuLabel = ref('');
const skuCode = ref('');
const place = ref('');
const balanceId = ref<number | ''>('');
const quantity = ref('');
const reference = ref('');
const subReason = ref('');
const destination = ref('');
const errors = ref<string[]>([]);
const saving = ref(false);
// Returned by patient (owner pick A): find the patient's completed case here and open it to record the return.
const patientQuery = ref('');
const cases = ref<ReturnCase[]>([]);
const casesSearched = ref(false);
const chosenCase = ref<ReturnCase | null>(null);

const allowed = computed(() =>
    options.value
        ? REASONS.filter((reason) => reason.allowed(options.value!.can))
        : [],
);
const types = computed(() =>
    TYPES.filter((t) => allowed.value.some((reason) => reason.kind === t.key)),
);
const reasons = computed(() =>
    allowed.value.filter((reason) => reason.kind === type.value),
);
const reason = computed(
    () => reasons.value.find((r) => r.label === reasonLabel.value) ?? null,
);
// Owner picks, 24 Dec 2026: Reason is one tap. Treatment-room reasons show their purpose or cause as chips under the
// reason's name; other reasons are plain chips.
const usageReasons = computed(() => reasons.value.filter((r) => r.usage));
const plainReasons = computed(() => reasons.value.filter((r) => !r.usage));
function pickUsage(label: string, value: string): void {
    reasonLabel.value = label;
    subReason.value = value;
}
function step(by: number): void {
    quantity.value = trimQuantity(
        String(Math.max(0, quantityNumber.value + by)),
    );
}
const batches = computed(() => options.value?.batches ?? []);
const places = computed(() => {
    const names = [...new Set(batches.value.map((b) => b.place))];

    return names.length ? names : [options.value?.branchName ?? ''];
});
const placeBatches = computed(() =>
    batches.value.filter((b) => b.place === place.value),
);
const batch = computed(
    () => batches.value.find((b) => b.balanceId === balanceId.value) ?? null,
);
const skuOptions = computed(() =>
    skuId.value === '' ? [] : [{ value: skuId.value, label: skuLabel.value }],
);
const isWriteoff = computed(() => reason.value?.writeoff !== undefined);
const isPatientReturn = computed(
    () => reason.value?.label === 'Returned by patient',
);
const isTransfer = computed(() => type.value === 'transfer');
// Only a person who may move stock directly saves a transfer here; a store request or a transfer DO has its own page.
const movesHere = computed(() => isTransfer.value && !!options.value?.can.move);
// Saved inside the pop-up: a write-off, a treatment-room record, a supplier return or a move.
const savesHere = computed(
    () =>
        isWriteoff.value ||
        reason.value?.usage !== undefined ||
        reason.value?.supplierReturn === true ||
        movesHere.value,
);
const subReasons = computed<Record<string, string>>(() =>
    reason.value?.usage
        ? USAGE_REASONS[reason.value.usage]
        : reason.value?.supplierReturn
          ? RETURN_REASONS
          : {},
);
const destinations = computed(() =>
    (options.value?.locations ?? []).filter(
        (l) => l.publicId !== batch.value?.locationPublicId,
    ),
);
const unit = computed(() => batch.value?.unit ?? 'unit');
const quantityNumber = computed(() => Number(quantity.value) || 0);
const balanceLine = computed(() => {
    if (!batch.value) {
        return '';
    }

    const have = Number(batch.value.quantity);
    const after =
        type.value === 'in'
            ? have + quantityNumber.value
            : have - quantityNumber.value;

    return `At ${place.value}: ${trimQuantity(batch.value.quantity)} now${
        quantityNumber.value
            ? `, ${trimQuantity(String(Math.max(after, 0)))} after`
            : ''
    }.`;
});
const noteLabel = computed(() =>
    isWriteoff.value
        ? 'Disposal document or log reference'
        : reason.value?.supplierReturn
          ? "Supplier's reference (optional)"
          : isTransfer.value
            ? 'Transfer note'
            : type.value === 'in'
              ? 'PO or delivery order number'
              : 'Note',
);
const notePlaceholder = computed(() =>
    isWriteoff.value
        ? 'e.g. DISP-2612-01'
        : reason.value?.supplierReturn
          ? 'e.g. credit note CN-114'
          : type.value === 'in'
            ? 'e.g. PO-2612-021 · DO 88412'
            : '',
);
const preview = computed(() => {
    const kind = TYPES.find((t) => t.key === type.value)?.label ?? '';

    if (isPatientReturn.value) {
        return `Stock in (returned by patient) · ${chosenCase.value ? chosenCase.value.patientName : 'pick the patient'}`;
    }

    const label =
        type.value === 'out' && reason.value
            ? `Stock out (${reason.value.label.toLowerCase()}${reason.value.usage && subReasons.value[subReason.value] ? ` · ${subReasons.value[subReason.value].toLowerCase()}` : ''})`
            : kind;
    const to = destinations.value.find((l) => l.publicId === destination.value);
    const where = `${batch.value?.location ?? place.value}${isTransfer.value && to ? ` → ${to.name}` : ''}`;

    return quantityNumber.value && savesHere.value
        ? `${label}: ${type.value === 'in' ? '+' : isTransfer.value ? '' : '−'}${trimQuantity(quantity.value)} ${unit.value} of ${batch.value?.batch ?? skuCode.value} · ${where}`
        : `${label} · ${where}${savesHere.value ? ' · enter a quantity' : ''}`;
});
const saveLabel = computed(() =>
    isPatientReturn.value
        ? 'Open case to record return'
        : savesHere.value && quantityNumber.value
          ? `Save · ${trimQuantity(quantity.value)} ${unit.value}${quantityNumber.value === 1 ? '' : 's'} ${type.value === 'in' ? 'in' : type.value === 'out' ? 'out' : 'moved'}`
          : isWriteoff.value
            ? 'Save stock out'
            : savesHere.value
              ? `Save ${(TYPES.find((t) => t.key === type.value)?.label ?? '').toLowerCase()}`
              : isTransfer.value
                ? 'Continue to transfers'
                : 'Continue to receiving',
);

async function load(sku: string | number, initial = false): Promise<void> {
    loadError.value = '';

    try {
        options.value = await requestJson<Options>(
            `/inventory/stock-adjustment${sku === '' ? '' : `?sku=${encodeURIComponent(String(sku))}`}`,
        );
    } catch {
        loadError.value = 'Stock adjustment could not load. Try again.';

        return;
    }

    // Prototype: a stock keeper starts on Stock in; a treatment-room recorder (CA) on Stock out.
    if (initial) {
        type.value = options.value.can.receiveOrders ? 'in' : 'out';
        reasonLabel.value = '';
    }

    if (!types.value.some((t) => t.key === type.value)) {
        type.value = types.value[0]?.key ?? 'out';
    }

    if (!reasons.value.some((r) => r.label === reasonLabel.value)) {
        reasonLabel.value = reasons.value[0]?.label ?? '';
    }

    if (!places.value.includes(place.value)) {
        place.value = places.value[0] ?? '';
    }

    balanceId.value = placeBatches.value[0]?.balanceId ?? '';
    subReason.value = Object.keys(subReasons.value)[0] ?? '';
    destination.value = destinations.value[0]?.publicId ?? '';
}

watch(open, (now) => {
    if (!now) {
        return;
    }

    errors.value = [];
    patientQuery.value = '';
    cases.value = [];
    casesSearched.value = false;
    chosenCase.value = null;
    quantity.value = '';
    reference.value = '';
    skuId.value = props.sku?.publicId ?? '';
    skuLabel.value = props.sku?.label ?? '';
    skuCode.value = props.sku?.label.split(' · ')[0] ?? '';
    void load(skuId.value, true);
});
watch(reasonLabel, () => {
    if (!(subReason.value in subReasons.value)) {
        subReason.value = Object.keys(subReasons.value)[0] ?? '';
    }
});
watch(
    () => batch.value?.locationPublicId,
    () => {
        if (!destinations.value.some((l) => l.publicId === destination.value)) {
            destination.value = destinations.value[0]?.publicId ?? '';
        }
    },
);
watch(place, () => {
    if (!placeBatches.value.some((b) => b.balanceId === balanceId.value)) {
        balanceId.value = placeBatches.value[0]?.balanceId ?? '';
    }
});

async function searchCases(): Promise<void> {
    const term = patientQuery.value.trim();
    chosenCase.value = null;

    if (term.length < 2) {
        errors.value = [
            'Type at least 2 letters of the name or the KP number.',
        ];

        return;
    }

    errors.value = [];

    try {
        cases.value = (
            await requestJson<Options>(
                `/inventory/stock-adjustment?patient=${encodeURIComponent(term)}`,
            )
        ).cases;
        casesSearched.value = true;
    } catch {
        errors.value = ['The search could not load. Try again.'];
    }
}

function pickType(next: Kind): void {
    type.value = next;
    reasonLabel.value = reasons.value[0]?.label ?? '';
}
function pickSku(option: { value: string | number; label: string }): void {
    skuLabel.value = option.label;
    skuCode.value = option.label.split(' · ')[0] ?? '';
}
function chooseSku(value: string | number): void {
    skuId.value = value;
    void load(value);
}

function post(url: string, data: Record<string, FormDataConvertible>): void {
    saving.value = true;
    router.post(url, data, {
        preserveScroll: true,
        onError: (bag) => (errors.value = Object.values(bag)),
        onSuccess: () => (open.value = false),
        onFinish: () => (saving.value = false),
    });
}

function save(): void {
    errors.value = [];
    const chosen = reason.value;

    if (!chosen && !isTransfer.value) {
        return;
    }

    if (isPatientReturn.value) {
        if (!chosenCase.value) {
            errors.value = ['Search the patient, then pick the visit.'];

            return;
        }

        open.value = false;
        router.visit(chosenCase.value.caseUrl);

        return;
    }

    if (!savesHere.value) {
        // Stock in from a delivery: counted against its purchase order on the receiving page.
        const query = new URLSearchParams();
        const term = reference.value.trim() || skuCode.value;

        if (term) {
            query.set('q', term);
        }

        open.value = false;
        router.visit(
            isTransfer.value
                ? '/inventory/transfers'
                : `${chosen?.href ?? '/inventory/purchase-orders'}${query.size ? `?${query.toString()}` : ''}`,
        );

        return;
    }

    const b = batch.value;

    if (!b) {
        errors.value = ['Pick a product with stock here, then its SKU.'];

        return;
    }

    if (quantityNumber.value <= 0) {
        errors.value = ['Enter a quantity of 1 or more.'];

        return;
    }

    if (
        !isTransfer.value &&
        type.value === 'out' &&
        quantityNumber.value > Number(b.quantity)
    ) {
        errors.value = [
            `Only ${trimQuantity(b.quantity)} at ${place.value}. You cannot take out more than the balance.`,
        ];

        return;
    }

    const base = {
        expected_branch_id: props.expectedBranchId,
        from: 'adjustment',
    };

    if (isTransfer.value) {
        if (!destination.value) {
            errors.value = ['Choose where the stock goes.'];

            return;
        }

        post('/inventory/transfers', {
            ...base,
            source_location_public_id: b.locationPublicId,
            destination_location_public_id: destination.value,
            sku_public_id: b.skuPublicId,
            batch_public_id: b.batchPublicId,
            quantity: quantity.value.trim(),
        });

        return;
    }

    if (chosen?.usage) {
        post('/inventory/treatment-usage', {
            ...base,
            retry_key: crypto.randomUUID(),
            location_id: b.locationId,
            batch_id: b.batchId,
            unit: b.unit,
            quantity: quantity.value.trim(),
            kind: chosen.usage,
            reason: subReason.value,
        });

        return;
    }

    if (chosen?.supplierReturn) {
        const lot = options.value?.returnLots[String(b.batchId)];

        if (!lot) {
            errors.value = [
                'This batch did not come in on a purchase order at this branch, so it cannot be returned to the supplier.',
            ];

            return;
        }

        post('/inventory/supplier-returns', {
            ...base,
            retry_key: crypto.randomUUID(),
            receipt_lot_id: lot,
            unit: b.unit,
            quantity: quantity.value.trim(),
            reason: subReason.value,
            supplier_reference: reference.value.trim() || null,
        });

        return;
    }

    if (!reference.value.trim()) {
        errors.value = ['Enter the disposal reference.'];

        return;
    }

    post('/inventory/governed/writeoff', {
        expected_branch_id: props.expectedBranchId,
        lock_version: 0,
        retry_key: crypto.randomUUID(),
        balance_id: b.balanceId,
        balance_version: b.balanceVersion,
        unit: b.unit,
        quantity: quantity.value.trim(),
        reason: chosen?.writeoff,
        disposal_reference: reference.value.trim(),
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="confirm-card form-card sm:max-w-[760px]"
            data-testid="stock-adjustment-dialog"
        >
            <DialogTitle>Stock adjustment</DialogTitle>
            <ConfirmHero
                label="What will be saved"
                :value="preview.split(' · ')[0]"
                :detail="preview.split(' · ').slice(1).join(' · ')"
            />
            <div
                v-if="loadError || (options && types.length === 0)"
                class="form-panel"
            >
                <p v-if="loadError" class="text-destructive" role="alert">
                    {{ loadError }}
                </p>
                <p v-else>
                    Your role cannot record stock changes at this branch.
                </p>
            </div>
            <form v-else-if="options" @submit.prevent="save">
                <div class="form-panel">
                    <DialogDescription
                        >Stock in, stock out or transfer.</DialogDescription
                    >

                    <div class="grid gap-3">
                        <div
                            class="relative flex w-fit"
                            role="group"
                            aria-label="Type"
                        >
                            <SlidingPill />
                            <button
                                v-for="t in types"
                                :key="t.key"
                                type="button"
                                class="flex-1 rounded-full px-3 py-2 text-sm font-semibold"
                                :class="
                                    type === t.key
                                        ? 'bg-card shadow-card'
                                        : 'text-muted-foreground'
                                "
                                :aria-pressed="type === t.key"
                                @click="pickType(t.key)"
                            >
                                {{ t.label }}
                            </button>
                        </div>
                        <div
                            v-if="!isTransfer"
                            class="grid gap-1.5"
                            role="group"
                            aria-label="Reason"
                            data-testid="adjustment-reason"
                        >
                            <span class="text-xs text-muted-foreground"
                                >Reason</span
                            >
                            <div
                                v-for="r in usageReasons"
                                :key="r.label"
                                class="grid gap-1.5"
                            >
                                <span class="text-xs font-bold"
                                    >{{ r.label }}
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >·
                                        {{
                                            r.usage === 'usage'
                                                ? 'Purpose'
                                                : 'Cause'
                                        }}</span
                                    ></span
                                >
                                <div
                                    class="relative flex w-fit max-w-full flex-wrap"
                                >
                                    <SlidingPill />
                                    <button
                                        v-for="(label, value) in USAGE_REASONS[
                                            r.usage!
                                        ]"
                                        :key="value"
                                        type="button"
                                        :aria-pressed="
                                            reasonLabel === r.label &&
                                            subReason === value
                                        "
                                        @click="
                                            pickUsage(r.label, String(value))
                                        "
                                    >
                                        {{ label }}
                                    </button>
                                </div>
                            </div>
                            <span
                                v-if="
                                    usageReasons.length && plainReasons.length
                                "
                                class="text-xs font-bold"
                                >Other reasons</span
                            >
                            <div
                                v-if="plainReasons.length"
                                class="relative flex w-fit max-w-full flex-wrap"
                            >
                                <SlidingPill />
                                <button
                                    v-for="r in plainReasons"
                                    :key="r.label"
                                    type="button"
                                    :aria-pressed="reasonLabel === r.label"
                                    @click="reasonLabel = r.label"
                                >
                                    {{ r.label }}
                                </button>
                            </div>
                        </div>
                        <div
                            v-if="isPatientReturn"
                            class="grid gap-2 rounded-[18px] bg-muted/60 p-3.5"
                            data-testid="patient-return-search"
                        >
                            <form
                                class="flex items-end gap-2"
                                @submit.prevent="searchCases"
                            >
                                <label
                                    class="grid flex-1 gap-1 text-[13px] text-muted-foreground"
                                    ><span>Patient</span
                                    ><Input
                                        v-model="patientQuery"
                                        maxlength="80"
                                        placeholder="Name, KP number or visit number"
                                /></label>
                                <Button type="submit" variant="outline"
                                    >Search</Button
                                >
                            </form>
                            <p
                                v-if="casesSearched && cases.length === 0"
                                class="px-1 text-[13px] text-muted-foreground"
                            >
                                No completed visit in the last 90 days matches.
                            </p>
                            <div
                                v-if="cases.length"
                                class="grid gap-1.5"
                                role="group"
                                aria-label="Visits"
                            >
                                <button
                                    v-for="c in cases"
                                    :key="c.publicId"
                                    type="button"
                                    class="flex items-center justify-between gap-3 rounded-2xl border bg-card px-3.5 py-2.5 text-left text-sm"
                                    :class="
                                        chosenCase?.publicId === c.publicId
                                            ? 'border-primary/40 ring-2 ring-primary/30'
                                            : 'border-transparent'
                                    "
                                    :aria-pressed="
                                        chosenCase?.publicId === c.publicId
                                    "
                                    @click="chosenCase = c"
                                >
                                    <span class="grid"
                                        ><span class="font-semibold">{{
                                            c.patientName
                                        }}</span
                                        ><span
                                            class="text-xs text-muted-foreground"
                                            >{{ c.patientNumber }} ·
                                            {{ c.visitNumber }}</span
                                        ></span
                                    >
                                    <span
                                        class="shrink-0 text-right text-xs text-muted-foreground"
                                        >{{ c.completedOn }}<br />{{
                                            c.medicineCount
                                        }}
                                        medicine{{
                                            c.medicineCount === 1 ? '' : 's'
                                        }}</span
                                    >
                                </button>
                            </div>
                            <p class="px-1 text-xs text-muted-foreground">
                                Next: the visit's dispensary case opens; press
                                Record return there. A returned medicine never
                                goes back into stock; a CA Supervisor checks it
                                there.
                            </p>
                        </div>
                        <template v-else>
                            <div
                                class="grid min-w-0 gap-2 rounded-[18px] bg-muted/60 p-3.5"
                            >
                                <InventorySearchSelect
                                    :model-value="skuId"
                                    label="Product"
                                    :options="skuOptions"
                                    kind="skus"
                                    context="operations"
                                    :expected-branch-id="expectedBranchId"
                                    @picked="pickSku"
                                    @update:model-value="chooseSku"
                                />
                                <div
                                    v-if="savesHere"
                                    class="grid gap-1"
                                    role="group"
                                    aria-label="Batch"
                                    data-testid="adjustment-batches"
                                >
                                    <span class="text-xs text-muted-foreground"
                                        >Batch</span
                                    >
                                    <p
                                        v-if="placeBatches.length === 0"
                                        class="text-[13px] text-muted-foreground"
                                    >
                                        {{
                                            skuId === ''
                                                ? 'Pick a product first'
                                                : 'No stock here'
                                        }}
                                    </p>
                                    <div v-else class="grid grid-cols-2 gap-2">
                                        <button
                                            v-for="b in placeBatches"
                                            :key="b.balanceId"
                                            type="button"
                                            class="rounded-[12px] border bg-card px-2.5 py-1.5 text-left"
                                            :class="
                                                balanceId === b.balanceId
                                                    ? 'border-2 border-[#006ae0] bg-[#f5f9ff] dark:bg-primary/10'
                                                    : 'border-black/10 dark:border-white/15'
                                            "
                                            :aria-pressed="
                                                balanceId === b.balanceId
                                            "
                                            @click="balanceId = b.balanceId"
                                        >
                                            <span
                                                class="block text-[13px] font-semibold"
                                                >{{ b.batch }}</span
                                            >
                                            <span
                                                class="block text-xs text-muted-foreground"
                                                >exp {{ b.expiry }} ·
                                                {{ trimQuantity(b.quantity) }}
                                                here<template
                                                    v-if="places.length > 1"
                                                >
                                                    · {{ b.location }}</template
                                                ></span
                                            >
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div
                                class="grid min-w-0 gap-2 rounded-[18px] bg-muted/60 p-3.5"
                            >
                                <div class="flex flex-wrap gap-2.5">
                                    <label
                                        class="grid flex-[1_1_150px] gap-1 text-[13px] text-muted-foreground"
                                        ><span>{{
                                            isTransfer ? 'From' : 'Branch'
                                        }}</span
                                        ><select
                                            v-model="place"
                                            class="min-h-10 rounded-full border border-input bg-field-fill px-3.5 text-[15px] text-foreground disabled:opacity-70"
                                            :disabled="places.length < 2"
                                        >
                                            <option
                                                v-for="p in places"
                                                :key="p"
                                                :value="p"
                                            >
                                                {{ p }}
                                            </option>
                                        </select></label
                                    >
                                    <label
                                        v-if="isTransfer"
                                        class="grid flex-[1_1_150px] gap-1 text-[13px] text-muted-foreground"
                                        ><span>To</span
                                        ><select
                                            v-model="destination"
                                            class="min-h-10 rounded-full border border-input bg-field-fill px-3.5 text-[15px] text-foreground"
                                            :disabled="
                                                destinations.length === 0
                                            "
                                        >
                                            <option
                                                v-if="destinations.length === 0"
                                                value=""
                                            >
                                                No other place
                                            </option>
                                            <option
                                                v-for="l in destinations"
                                                :key="l.publicId"
                                                :value="l.publicId"
                                            >
                                                {{ l.name }}
                                            </option>
                                        </select></label
                                    >
                                    <label
                                        v-if="savesHere"
                                        class="grid flex-[1_1_110px] gap-1 text-[13px] text-muted-foreground"
                                        ><span>Quantity ({{ unit }}s)</span
                                        ><span
                                            class="inline-flex w-fit items-center overflow-hidden rounded-full border border-black/15 dark:border-white/20"
                                            ><button
                                                type="button"
                                                class="min-h-11 px-3 text-foreground lg:min-h-[34px]"
                                                aria-label="Less"
                                                @click="step(-1)"
                                            >
                                                −</button
                                            ><input
                                                v-model="quantity"
                                                inputmode="decimal"
                                                maxlength="16"
                                                class="h-11 w-16 border-x border-black/10 bg-transparent text-center text-[13px] font-semibold text-foreground lg:h-[34px] dark:border-white/15"
                                            /><button
                                                type="button"
                                                class="min-h-11 px-3 text-foreground lg:min-h-[34px]"
                                                aria-label="More"
                                                @click="step(1)"
                                            >
                                                +
                                            </button></span
                                        ></label
                                    >
                                </div>
                                <p
                                    v-if="savesHere && batch"
                                    class="text-xs text-muted-foreground"
                                    data-testid="adjustment-balance"
                                >
                                    {{ balanceLine }}
                                    <template v-if="isWriteoff">
                                        Stock leaves only after another person
                                        approves.</template
                                    >
                                    <template
                                        v-else-if="reason?.supplierReturn"
                                    >
                                        Another person approves; stock leaves
                                        when it is sent.</template
                                    >
                                </p>
                                <label
                                    v-if="reason?.supplierReturn"
                                    class="grid gap-1 text-[13px] text-muted-foreground"
                                    ><span>{{ 'Cause' }}</span
                                    ><select
                                        v-model="subReason"
                                        class="min-h-10 rounded-full border border-input bg-field-fill px-3.5 text-[15px] text-foreground"
                                    >
                                        <option
                                            v-for="(label, value) in subReasons"
                                            :key="value"
                                            :value="value"
                                        >
                                            {{ label }}
                                        </option>
                                    </select></label
                                >
                                <label
                                    v-if="!reason?.usage"
                                    class="grid gap-1 text-[13px] text-muted-foreground"
                                    ><span>{{ noteLabel }}</span
                                    ><Input
                                        v-model="reference"
                                        maxlength="100"
                                        :placeholder="notePlaceholder"
                                /></label>
                            </div>
                            <p
                                v-if="isTransfer && !savesHere"
                                class="px-1 text-xs text-muted-foreground"
                            >
                                Next: the transfers page, where stock is
                                requested or sent on a transfer DO and counted
                                on arrival.
                            </p>
                            <p
                                v-else-if="!savesHere"
                                class="px-1 text-xs text-muted-foreground"
                            >
                                Next: the delivery is counted against its
                                purchase order on the receiving page, with this
                                number carried over.
                            </p>
                        </template>
                        <ul
                            v-if="errors.length"
                            class="rounded-xl bg-destructive/10 px-3 py-2 text-[13px] font-medium text-destructive"
                            role="alert"
                        >
                            <li v-for="message in errors" :key="message">
                                {{ message }}
                            </li>
                        </ul>
                    </div>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="saving || !reason">{{
                        saveLabel
                    }}</Button>
                </div>
            </form></DialogContent
        >
    </Dialog>
</template>
