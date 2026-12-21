<script setup lang="ts">
/**
 * Run test (owner, 21 Dec 2026, "yes buat 1,2,3,4"): the prototype's one Stock adjustment pop-up. Stock in, Stock out
 * or Transfer, a reason, the product, its batch (SKU) and branch, the quantity and a reference. A write-off (Stock out ›
 * Expired, Lost or damaged, Other) is saved from here and waits for a second person; every other reason carries the
 * product to the page that records it, because those need their own steps (a PO receipt with photos, a patient's
 * treatment usage, a supplier return, a blind count or a store request). The server checks everything again.
 */
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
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
};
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
        | 'transfer',
        boolean
    >;
    batches: Batch[];
    cases: ReturnCase[];
};
type Kind = 'in' | 'out' | 'transfer';
type Reason = {
    label: string;
    kind: Kind;
    allowed: (can: Options['can']) => boolean;
    // A write-off reason saved here; otherwise the page that records it.
    writeoff?: 'expired' | 'damaged' | 'other_approved';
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
        label: 'Received from the Central store',
        kind: 'in',
        allowed: (c) => c.receive,
        href: '/inventory/transfers',
    },
    {
        label: 'Shelf has more',
        kind: 'in',
        allowed: (c) => c.count,
        href: '/inventory/counts',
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
        href: '/inventory/supplier-returns',
    },
    {
        label: 'Used in treatment room',
        kind: 'out',
        allowed: (c) => c.recordUsage,
        href: '/inventory/treatment-usage',
    },
    {
        label: 'Wasted in treatment room',
        kind: 'out',
        allowed: (c) => c.recordUsage,
        href: '/inventory/treatment-usage',
    },
    {
        label: 'Other',
        kind: 'out',
        allowed: (c) => c.writeOff,
        writeoff: 'other_approved',
    },
    {
        label: 'Send or request stock',
        kind: 'transfer',
        allowed: (c) => c.transfer,
        href: '/inventory/transfers',
    },
];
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
const type = ref<Kind>('out');
const reasonLabel = ref('');
const skuId = ref<string | number>('');
const skuLabel = ref('');
const skuCode = ref('');
const place = ref('');
const balanceId = ref<number | ''>('');
const quantity = ref('');
const reference = ref('');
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
const preview = computed(() => {
    const kind = TYPES.find((t) => t.key === type.value)?.label ?? '';
    const what = reason.value ? ` · ${reason.value.label}` : '';
    const where = isPatientReturn.value
        ? chosenCase.value
            ? ` · ${chosenCase.value.patientName}`
            : ' · pick the patient'
        : place.value
          ? ` · ${place.value}`
          : '';
    const qty =
        isWriteoff.value && quantity.value
            ? ` · ${quantity.value} ${batch.value?.unit ?? ''}`
            : isWriteoff.value
              ? ' · enter a quantity'
              : '';

    return `${kind}${what}${where}${qty}`;
});
const saveLabel = computed(() =>
    isPatientReturn.value
        ? 'Open case to record return'
        : isWriteoff.value
          ? 'Save write-off'
          : reason.value
            ? `Continue to ${reason.value.label === 'Delivery or other' ? 'receiving' : 'the next step'}`
            : 'Save',
);

async function load(sku: string | number): Promise<void> {
    loadError.value = '';

    try {
        options.value = await requestJson<Options>(
            `/inventory/stock-adjustment${sku === '' ? '' : `?sku=${encodeURIComponent(String(sku))}`}`,
        );
    } catch {
        loadError.value = 'Stock adjustment could not load. Try again.';

        return;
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
    void load(skuId.value);
});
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

function save(): void {
    errors.value = [];
    const chosen = reason.value;

    if (!chosen) {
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

    if (!chosen.writeoff) {
        const query = new URLSearchParams();

        if (chosen.href === '/inventory/treatment-usage') {
            query.set('view', 'stock');

            if (chosen.label.startsWith('Wasted')) {
                query.set('kind', 'waste');
            }

            if (skuCode.value) {
                query.set('stock_q', skuCode.value);
            }
        } else if (skuCode.value) {
            query.set('q', skuCode.value);
        }

        open.value = false;
        router.visit(
            `${chosen.href}${query.size ? `?${query.toString()}` : ''}`,
        );

        return;
    }

    if (!batch.value) {
        errors.value = ['Pick a product with stock here, then its SKU.'];

        return;
    }

    if (!quantity.value.trim() || !reference.value.trim()) {
        errors.value = ['Enter the quantity and the disposal reference.'];

        return;
    }

    saving.value = true;
    router.post(
        '/inventory/governed/writeoff',
        {
            expected_branch_id: props.expectedBranchId,
            lock_version: 0,
            retry_key: crypto.randomUUID(),
            balance_id: batch.value.balanceId,
            balance_version: batch.value.balanceVersion,
            unit: batch.value.unit,
            quantity: quantity.value.trim(),
            reason: chosen.writeoff,
            disposal_reference: reference.value.trim(),
        },
        {
            preserveScroll: true,
            onError: (bag) => (errors.value = Object.values(bag)),
            onSuccess: () => (open.value = false),
            onFinish: () => (saving.value = false),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="max-h-[calc(100dvh-1rem)] overflow-y-auto p-0 sm:max-w-[600px]"
            data-testid="stock-adjustment-dialog"
        >
            <DialogHeader class="px-5 pt-5">
                <DialogTitle>Stock adjustment</DialogTitle>
                <DialogDescription class="sr-only"
                    >Stock in, stock out or transfer.</DialogDescription
                >
            </DialogHeader>
            <p
                v-if="loadError"
                class="px-5 text-sm text-destructive"
                role="alert"
            >
                {{ loadError }}
            </p>
            <p
                v-else-if="options && types.length === 0"
                class="px-5 pb-5 text-sm text-muted-foreground"
            >
                Your role cannot record stock changes at this branch.
            </p>
            <form
                v-else-if="options"
                class="grid gap-2.5"
                @submit.prevent="save"
            >
                <div
                    class="mx-5 rounded-2xl bg-gradient-to-br from-primary/15 to-primary/5 px-3.5 py-3"
                    data-testid="adjustment-preview"
                >
                    <p class="text-xs font-semibold text-primary">
                        What will be saved
                    </p>
                    <p class="font-semibold">{{ preview }}</p>
                </div>
                <div class="grid gap-2.5 px-5">
                    <div
                        class="relative flex gap-0.5 rounded-full bg-muted p-1"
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
                        class="flex flex-wrap items-center gap-1.5"
                        role="group"
                        aria-label="Reason"
                    >
                        <span class="mr-1 text-[13px] text-muted-foreground"
                            >Reason</span
                        >
                        <button
                            v-for="r in reasons"
                            :key="r.label"
                            type="button"
                            class="rounded-full border px-3 py-1.5 text-[13px] font-medium"
                            :class="
                                reasonLabel === r.label
                                    ? 'border-primary/40 bg-primary/10 text-primary'
                                    : 'border-input'
                            "
                            :aria-pressed="reasonLabel === r.label"
                            @click="reasonLabel = r.label"
                        >
                            {{ r.label }}
                        </button>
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
                                    ><span class="text-xs text-muted-foreground"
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
                    </div>
                    <div
                        v-else
                        class="grid gap-2 rounded-[18px] bg-muted/60 p-3.5"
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
                        <label
                            v-if="isWriteoff"
                            class="grid gap-1 text-[13px] text-muted-foreground"
                            ><span>SKU</span
                            ><select
                                v-model="balanceId"
                                class="min-h-10 rounded-full border border-input bg-field-fill px-3.5 text-[15px] text-foreground"
                                :disabled="placeBatches.length === 0"
                            >
                                <option
                                    v-if="placeBatches.length === 0"
                                    value=""
                                >
                                    {{
                                        skuId === ''
                                            ? 'Pick a product first'
                                            : 'No stock here'
                                    }}
                                </option>
                                <option
                                    v-for="b in placeBatches"
                                    :key="b.balanceId"
                                    :value="b.balanceId"
                                >
                                    {{ b.batch }} · exp {{ b.expiry }} ·
                                    {{ trimQuantity(b.quantity) }} here ·
                                    {{ b.location }}
                                </option>
                            </select></label
                        >
                    </div>
                    <div
                        v-if="isWriteoff"
                        class="grid gap-2 rounded-[18px] bg-muted/60 p-3.5"
                    >
                        <div class="flex flex-wrap gap-2.5">
                            <label
                                class="grid flex-[1_1_170px] gap-1 text-[13px] text-muted-foreground"
                                ><span>Branch</span
                                ><select
                                    v-model="place"
                                    class="min-h-10 rounded-full border border-input bg-field-fill px-3.5 text-[15px] text-foreground"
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
                                class="grid flex-[1_1_110px] gap-1 text-[13px] text-muted-foreground"
                                ><span
                                    >Quantity ({{
                                        batch?.unit ?? 'units'
                                    }})</span
                                ><Input
                                    v-model="quantity"
                                    inputmode="decimal"
                                    maxlength="16"
                            /></label>
                        </div>
                        <p v-if="batch" class="text-xs text-muted-foreground">
                            At {{ place }}: {{ trimQuantity(batch.quantity) }}
                            {{ batch.unit }} now. Stock leaves only after
                            another person approves.
                        </p>
                        <label
                            class="grid gap-1 text-[13px] text-muted-foreground"
                            ><span>Disposal document or log reference</span
                            ><Input
                                v-model="reference"
                                maxlength="200"
                                placeholder="e.g. DISP-2612-01"
                        /></label>
                    </div>
                    <p
                        v-else-if="reason?.label === 'Returned by patient'"
                        class="px-1 text-xs text-muted-foreground"
                    >
                        Next: the visit's dispensary case opens; press Record
                        return there. A returned medicine never goes back into
                        stock; a CA Supervisor checks it there.
                    </p>
                    <p
                        v-else-if="reason"
                        class="px-1 text-xs text-muted-foreground"
                    >
                        Next: the page that records this, with the product
                        carried over.
                    </p>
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
                <div
                    class="sticky bottom-0 flex gap-2.5 border-t bg-card px-5 py-3"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="flex-1 rounded-full"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        class="flex-[2] rounded-full"
                        :disabled="saving || !reason"
                        >{{ saveLabel }}</Button
                    >
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
