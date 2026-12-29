<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { OperationalSelect } from '@/components/ui/select';
import { formatInventoryReason } from '@/lib/inventory-picker';
import { requestJson } from '@/lib/json-client';
import { formatDate } from '@/lib/presentation';

type ReferenceData = {
    canManage: boolean;
    canImportOpening: boolean;
    expectedBranchId: number;
    items: Array<{ publicId: string; code: string; genericName: string }>;
    skus: Array<{ publicId: string; skuCode: string; inventoryItemId: number }>;
    locations: Array<{ publicId: string; name: string; type: string }>;
    medicines: Array<{ publicId: string; code: string; displayName: string }>;
    branches: Array<{ id: number; name: string }>;
};

const props = defineProps<{ referenceData: ReferenceData }>();

type SectionValue =
    'opening_balance' | 'item' | 'sku' | 'location' | 'batch' | 'mapping';
// Owner pick B, 9 Dec 2026 (page 44): one step list in working order; each step keeps its own form and endpoint.
const sections: Array<{ value: SectionValue; label: string; hint: string }> = [
    {
        value: 'item',
        label: 'Item',
        hint: 'The medicine or product itself, for example Paracetamol 500 mg tablet.',
    },
    {
        value: 'sku',
        label: 'Pack size (SKU)',
        hint: 'How you stock the item: one tablet, a box of 100, a 20 g tube.',
    },
    {
        value: 'location',
        label: "Where it's kept",
        hint: 'A shelf, room or store that holds stock. Skip it if the place already exists.',
    },
    {
        value: 'batch',
        label: 'Batch and expiry',
        hint: 'The batch number and expiry date printed on the box.',
    },
    {
        value: 'mapping',
        label: "Link the doctor's medicine",
        hint: 'Connect the medicine doctors prescribe to this pack size, so Dispensary takes it from stock.',
    },
    {
        value: 'opening_balance',
        label: 'Starting quantity',
        hint: 'How many are on the shelf today, counted once when the medicine first goes into stock.',
    },
];
const activeSection = ref<SectionValue>('item');
const activeIndex = computed(() =>
    sections.findIndex((section) => section.value === activeSection.value),
);
const activeStep = computed(() => sections[activeIndex.value]);
const goToStep = (offset: number) => {
    activeSection.value =
        sections[
            Math.min(
                Math.max(activeIndex.value + offset, 0),
                sections.length - 1,
            )
        ].value;
};
// Browser-side only: ticks the steps saved during this visit and moves on to the next one.
const savedSteps = ref(new Set<SectionValue>());
const stepSaved = (section: SectionValue) => {
    savedSteps.value = new Set([...savedSteps.value, section]);

    if (activeSection.value === section) {
        goToStep(1);
    }
};

const locationOptions = computed(() => [
    { value: '', label: 'Select a location' },
    ...props.referenceData.locations.map((l) => ({
        value: l.publicId,
        label: `${l.name} (${l.type})`,
    })),
]);
const skuOptions = computed(() => [
    { value: '', label: 'Select a SKU' },
    ...props.referenceData.skus.map((s) => ({
        value: s.publicId,
        label: s.skuCode,
    })),
]);
type SkuBatch = {
    publicId: string;
    batchNumber: string;
    expiryDate: string;
    held?: boolean;
    holdReason?: string;
};
const skuBatches = ref<SkuBatch[]>([]);
const batchesLoading = ref(false);
const batchesError = ref('');
const batchSearch = ref('');
let batchesRequest = 0;
const loadSkuBatches = async (skuPublicId: string) => {
    const request = ++batchesRequest;
    skuBatches.value = [];
    batchesError.value = '';

    if (!skuPublicId) {
        batchesLoading.value = false;

        return;
    }

    batchesLoading.value = true;

    try {
        const response = await requestJson<{ data: SkuBatch[] }>(
            `/inventory-references/skus/${skuPublicId}/batches?q=${encodeURIComponent(batchSearch.value)}`,
        );

        if (request === batchesRequest) {
            skuBatches.value = response.data;
        }
    } catch {
        if (request === batchesRequest) {
            batchesError.value = 'Batches could not be loaded for this SKU.';
        }
    } finally {
        if (request === batchesRequest) {
            batchesLoading.value = false;
        }
    }
};
const openingBalanceBatchOptions = computed(() => [
    {
        value: '',
        label: !openingBalanceForm.sku_public_id
            ? 'Select a SKU first'
            : batchesLoading.value
              ? 'Loading batches...'
              : 'Select a Batch',
    },
    ...skuBatches.value.map((b) => ({
        value: b.publicId,
        label: `${b.held ? `Held: ${formatInventoryReason(b.holdReason)} · ` : ''}${b.batchNumber} (expires ${formatDate(b.expiryDate)})`,
    })),
]);
const itemOptions = computed(() => [
    { value: '', label: 'Select an Item' },
    ...props.referenceData.items.map((i) => ({
        value: i.publicId,
        label: `${i.code} · ${i.genericName}`,
    })),
]);
const medicineOptions = computed(() => [
    { value: '', label: 'Select a Medicine' },
    ...props.referenceData.medicines.map((m) => ({
        value: m.publicId,
        label: `${m.code} · ${m.displayName}`,
    })),
]);
const branchOptions = computed(() => [
    { value: '', label: 'No specific branch (shared location)' },
    ...props.referenceData.branches.map((b) => ({
        value: String(b.id),
        label: b.name,
    })),
]);

const openingBalanceForm = useForm({
    expected_branch_id: props.referenceData.branches[0]?.id ?? '',
    location_public_id: '',
    sku_public_id: '',
    batch_public_id: '',
    quantity: '',
});
const openingBalanceError = computed(
    () =>
        Object.entries(openingBalanceForm.errors).find(
            ([key]) => key === 'opening_balance',
        )?.[1],
);
watch(
    () => openingBalanceForm.sku_public_id,
    (skuPublicId) => {
        openingBalanceForm.batch_public_id = '';
        batchSearch.value = '';
        void loadSkuBatches(skuPublicId);
    },
);
watch(activeSection, (section) => {
    if (section === 'opening_balance' && openingBalanceForm.sku_public_id) {
        void loadSkuBatches(openingBalanceForm.sku_public_id);
    }
});
const submitOpeningBalance = () => {
    openingBalanceForm.post('/inventory/opening-balances', {
        preserveScroll: true,
        onSuccess: () => {
            openingBalanceForm.reset('quantity');
            stepSaved('opening_balance');
        },
    });
};

const itemForm = useForm({
    code: '',
    generic_name: '',
    brand_name: '',
});
const submitItem = () => {
    itemForm.post('/inventory-references/items', {
        preserveScroll: true,
        onSuccess: () => {
            itemForm.reset();
            stepSaved('item');
        },
    });
};

const skuForm = useForm({
    inventory_item_public_id: '',
    sku_code: '',
    pack_size: '1',
    purchase_unit: '',
    stock_unit: '',
    dispensing_unit: '',
    unit_conversion: '1',
});
const submitSku = () => {
    skuForm.post('/inventory-references/skus', {
        preserveScroll: true,
        onSuccess: () => {
            skuForm.reset();
            stepSaved('sku');
        },
    });
};

const locationForm = useForm({
    branch_id: '',
    code: '',
    name: '',
    type: 'medical_stock',
});
const locationTypeOptions = [
    { value: 'medical_stock', label: 'Medical Stock' },
    { value: 'branch_store', label: 'Branch Store' },
    { value: 'dispensary', label: 'Dispensary' },
    {
        value: 'dispensary_returns',
        label: 'Patient Returns (not for dispensing)',
    },
];
const submitLocation = () => {
    locationForm.post('/inventory-references/locations', {
        preserveScroll: true,
        onSuccess: () => {
            locationForm.reset();
            stepSaved('location');
        },
    });
};

const batchForm = useForm({
    inventory_sku_public_id: '',
    batch_number: '',
    expiry_date: '',
});
const submitBatch = () => {
    batchForm.post('/inventory-references/batches', {
        preserveScroll: true,
        onSuccess: () => {
            batchForm.reset();
            stepSaved('batch');
        },
    });
};

const mappingForm = useForm({
    medicine_public_id: '',
    inventory_sku_public_id: '',
});
const submitMapping = () => {
    mappingForm.post('/inventory-references/mappings', {
        preserveScroll: true,
        onSuccess: () => {
            mappingForm.reset();
            stepSaved('mapping');
        },
    });
};
</script>

<template>
    <section
        v-if="referenceData.canManage"
        class="grid content-start gap-x-6 rounded-[26px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04] lg:grid-cols-[260px_minmax(0,1fr)] lg:[&>form]:col-start-2"
        data-testid="setup-steps"
    >
        <nav aria-labelledby="stock-setup-title" class="min-w-0 lg:row-span-4">
            <h2
                id="stock-setup-title"
                class="text-[17px] font-semibold tracking-tight"
            >
                Add a new medicine to stock
            </h2>
            <p class="mt-1 text-[13px] text-muted-foreground">
                Go down the steps in order. Skip any that already exist.
            </p>
            <ol
                class="mt-3 flex flex-col gap-0.5 rounded-[22px] bg-card-quiet p-1.5"
            >
                <li v-for="(step, index) in sections" :key="step.value">
                    <button
                        type="button"
                        class="flex min-h-11 w-full items-center gap-2.5 rounded-[14px] px-2.5 py-2 text-left text-sm transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            activeSection === step.value ? 'row-chosen' : ''
                        "
                        :aria-current="
                            activeSection === step.value ? 'step' : undefined
                        "
                        @click="activeSection = step.value"
                    >
                        <span
                            class="inline-flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                            :class="
                                savedSteps.has(step.value)
                                    ? 'bg-primary text-primary-foreground'
                                    : activeSection === step.value
                                      ? 'bg-info-wash text-info ring-1 ring-info/40'
                                      : 'bg-muted text-muted-foreground'
                            "
                            aria-hidden="true"
                            ><Check
                                v-if="savedSteps.has(step.value)"
                                class="size-3.5"
                            /><template v-else>{{ index + 1 }}</template></span
                        >
                        <span class="min-w-0 flex-1 break-words"
                            >{{ step.label
                            }}<span
                                v-if="savedSteps.has(step.value)"
                                class="sr-only"
                                >, saved</span
                            ></span
                        >
                    </button>
                </li>
            </ol>
            <p
                v-if="referenceData.canImportOpening"
                class="mt-3 text-[13px] text-muted-foreground"
            >
                Adding many at once? The
                <a
                    href="/inventory/opening-import"
                    class="text-primary underline-offset-4 hover:underline"
                    >opening stock import</a
                >
                takes a file.
            </p>
        </nav>
        <div class="mt-4 min-w-0 border-t pt-4 lg:mt-0 lg:border-t-0 lg:pt-0">
            <h3 class="text-[15px] font-semibold">
                Step {{ activeIndex + 1 }} · {{ activeStep.label }}
            </h3>
            <p class="mt-1 text-[13px] text-muted-foreground">
                {{ activeStep.hint }}
            </p>
        </div>

        <form
            v-if="activeSection === 'opening_balance'"
            class="mt-4 grid gap-3 md:grid-cols-2"
            @submit.prevent="submitOpeningBalance"
        >
            <OperationalSelect
                v-model="openingBalanceForm.expected_branch_id"
                label="Branch"
                :options="branchOptions.filter((o) => o.value !== '')"
            />
            <InventorySearchSelect
                v-model="openingBalanceForm.location_public_id"
                label="Location"
                :options="locationOptions"
                kind="locations"
                context="references"
                :expected-branch-id="referenceData.expectedBranchId"
            />
            <InventorySearchSelect
                v-model="openingBalanceForm.sku_public_id"
                label="SKU"
                :options="skuOptions"
                kind="skus"
                context="references"
                :expected-branch-id="referenceData.expectedBranchId"
            />
            <div>
                <Input
                    v-model="batchSearch"
                    aria-label="Search opening balance batches"
                    placeholder="Search batches"
                    maxlength="100"
                    @keydown.enter.prevent="
                        loadSkuBatches(openingBalanceForm.sku_public_id)
                    "
                />
                <Button
                    type="button"
                    variant="outline"
                    :disabled="
                        !openingBalanceForm.sku_public_id || batchesLoading
                    "
                    @click="loadSkuBatches(openingBalanceForm.sku_public_id)"
                    >Search batches</Button
                >
                <p class="text-xs text-muted-foreground">
                    Up to 25 batches. Search to find more.
                </p>
                <OperationalSelect
                    v-model="openingBalanceForm.batch_public_id"
                    label="Batch"
                    :disabled="!openingBalanceForm.sku_public_id"
                    :options="openingBalanceBatchOptions"
                />
                <InputError
                    :message="
                        batchesError ||
                        openingBalanceForm.errors.batch_public_id
                    "
                />
            </div>
            <label class="grid gap-1 text-xs">
                <span>Quantity</span>
                <Input
                    v-model="openingBalanceForm.quantity"
                    inputmode="decimal"
                />
                <InputError :message="openingBalanceForm.errors.quantity" />
            </label>
            <div class="md:col-span-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="openingBalanceForm.processing"
                    >Save starting quantity</Button
                >
                <InputError :message="openingBalanceError" />
            </div>
        </form>

        <form
            v-else-if="activeSection === 'item'"
            class="mt-4 grid gap-3 md:grid-cols-2"
            @submit.prevent="submitItem"
        >
            <label class="grid gap-1 text-xs">
                <span>Code</span>
                <Input
                    v-model="itemForm.code"
                    autocomplete="off"
                    maxlength="64"
                />
                <InputError :message="itemForm.errors.code" />
            </label>
            <label class="grid gap-1 text-xs">
                <span>Generic name</span>
                <Input
                    v-model="itemForm.generic_name"
                    autocomplete="off"
                    maxlength="300"
                />
                <InputError :message="itemForm.errors.generic_name" />
            </label>
            <label class="grid gap-1 text-xs">
                <span>Brand name (optional)</span>
                <Input
                    v-model="itemForm.brand_name"
                    autocomplete="off"
                    maxlength="300"
                />
                <InputError :message="itemForm.errors.brand_name" />
            </label>
            <div class="md:col-span-2">
                <Button type="submit" size="sm" :disabled="itemForm.processing"
                    >Save item</Button
                >
            </div>
        </form>

        <form
            v-else-if="activeSection === 'sku'"
            class="mt-4 grid gap-3 md:grid-cols-2"
            @submit.prevent="submitSku"
        >
            <InventorySearchSelect
                v-model="skuForm.inventory_item_public_id"
                label="Inventory Item"
                :options="itemOptions"
                kind="items"
                context="references"
                :expected-branch-id="referenceData.expectedBranchId"
            />
            <label class="grid gap-1 text-xs">
                <span>SKU code</span>
                <Input
                    v-model="skuForm.sku_code"
                    autocomplete="off"
                    maxlength="64"
                />
                <InputError :message="skuForm.errors.sku_code" />
            </label>
            <label class="grid gap-1 text-xs">
                <span>Pack size</span>
                <Input v-model="skuForm.pack_size" inputmode="decimal" />
                <InputError :message="skuForm.errors.pack_size" />
            </label>
            <label class="grid gap-1 text-xs">
                <span>Unit conversion</span>
                <Input v-model="skuForm.unit_conversion" inputmode="decimal" />
                <InputError :message="skuForm.errors.unit_conversion" />
            </label>
            <label class="grid gap-1 text-xs">
                <span>Purchase unit</span>
                <Input
                    v-model="skuForm.purchase_unit"
                    autocomplete="off"
                    maxlength="100"
                />
                <InputError :message="skuForm.errors.purchase_unit" />
            </label>
            <label class="grid gap-1 text-xs">
                <span>Stock unit</span>
                <Input
                    v-model="skuForm.stock_unit"
                    autocomplete="off"
                    maxlength="100"
                />
                <InputError :message="skuForm.errors.stock_unit" />
            </label>
            <label class="grid gap-1 text-xs">
                <span>Dispensing unit</span>
                <Input
                    v-model="skuForm.dispensing_unit"
                    autocomplete="off"
                    maxlength="100"
                />
                <InputError :message="skuForm.errors.dispensing_unit" />
            </label>
            <div class="md:col-span-2">
                <Button type="submit" size="sm" :disabled="skuForm.processing"
                    >Save pack size</Button
                >
            </div>
        </form>

        <form
            v-else-if="activeSection === 'location'"
            class="mt-4 grid gap-3 md:grid-cols-2"
            @submit.prevent="submitLocation"
        >
            <div class="grid gap-1 text-xs">
                <label id="location-branch-label" for="location-branch"
                    >Branch</label
                >
                <OperationalSelect
                    id="location-branch"
                    v-model="locationForm.branch_id"
                    label="Branch"
                    labelledby="location-branch-label"
                    :options="branchOptions"
                />
                <InputError :message="locationForm.errors.branch_id" />
            </div>
            <div class="grid gap-1 text-xs">
                <label id="location-type-label" for="location-type"
                    >Location type</label
                >
                <OperationalSelect
                    id="location-type"
                    v-model="locationForm.type"
                    label="Location type"
                    labelledby="location-type-label"
                    :describedby="
                        locationForm.type === 'dispensary_returns'
                            ? 'location-type-help'
                            : undefined
                    "
                    :options="locationTypeOptions"
                />
                <p
                    v-if="locationForm.type === 'dispensary_returns'"
                    id="location-type-help"
                    class="text-xs text-muted-foreground"
                >
                    Medicines patients bring back go here. Stock here is never
                    dispensed. It leaves only by Stock count, Write-off, or a
                    move to another returns location.
                </p>
                <InputError :message="locationForm.errors.type" />
            </div>
            <label class="grid gap-1 text-xs">
                <span>Code</span>
                <Input
                    v-model="locationForm.code"
                    autocomplete="off"
                    maxlength="64"
                />
                <InputError :message="locationForm.errors.code" />
            </label>
            <label class="grid gap-1 text-xs">
                <span>Name</span>
                <Input
                    v-model="locationForm.name"
                    autocomplete="off"
                    maxlength="200"
                />
                <InputError :message="locationForm.errors.name" />
            </label>
            <div class="md:col-span-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="locationForm.processing"
                    >Save place</Button
                >
            </div>
        </form>

        <form
            v-else-if="activeSection === 'batch'"
            class="mt-4 grid gap-3 md:grid-cols-2"
            @submit.prevent="submitBatch"
        >
            <InventorySearchSelect
                v-model="batchForm.inventory_sku_public_id"
                label="SKU"
                :options="skuOptions"
                kind="skus"
                context="references"
                :expected-branch-id="referenceData.expectedBranchId"
            />
            <label class="grid gap-1 text-xs">
                <span>Batch number</span>
                <Input
                    v-model="batchForm.batch_number"
                    autocomplete="off"
                    maxlength="100"
                />
                <InputError :message="batchForm.errors.batch_number" />
            </label>
            <label class="grid gap-1 text-xs">
                <span>Expiry date</span>
                <DateField v-model="batchForm.expiry_date" />
                <InputError :message="batchForm.errors.expiry_date" />
            </label>
            <div class="md:col-span-2">
                <Button type="submit" size="sm" :disabled="batchForm.processing"
                    >Save batch</Button
                >
            </div>
        </form>

        <form
            v-else-if="activeSection === 'mapping'"
            class="mt-4 grid gap-3 md:grid-cols-2"
            @submit.prevent="submitMapping"
        >
            <InventorySearchSelect
                v-model="mappingForm.medicine_public_id"
                label="Medicine"
                :options="medicineOptions"
                kind="medicines"
                context="references"
                :expected-branch-id="referenceData.expectedBranchId"
            />
            <InventorySearchSelect
                v-model="mappingForm.inventory_sku_public_id"
                label="Inventory SKU"
                :options="skuOptions"
                kind="skus"
                context="references"
                :expected-branch-id="referenceData.expectedBranchId"
            />
            <div class="md:col-span-2">
                <Button
                    type="submit"
                    size="sm"
                    :disabled="mappingForm.processing"
                    >Link medicine</Button
                >
            </div>
        </form>
        <div
            class="mt-4 flex items-center justify-between gap-2 border-t pt-3 lg:col-start-2"
        >
            <Button
                v-if="activeIndex > 0"
                type="button"
                variant="ghost"
                class="min-h-11 rounded-full lg:min-h-9"
                @click="goToStep(-1)"
                >Back</Button
            ><span v-else />
            <Button
                v-if="activeIndex < sections.length - 1"
                type="button"
                variant="outline"
                class="min-h-11 rounded-full lg:min-h-9"
                @click="goToStep(1)"
                >Skip to the next step</Button
            >
        </div>
    </section>
</template>
