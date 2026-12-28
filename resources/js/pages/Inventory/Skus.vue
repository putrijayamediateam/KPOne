<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Info, Lock, Search } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import BarcodeLabelDialog from '@/components/inventory/BarcodeLabelDialog.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import PackConversionBlock from '@/components/inventory/PackConversionBlock.vue';
import type { PackConversion } from '@/components/inventory/PackConversionBlock.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlideToggle from '@/components/ui/slide/SlideToggle.vue';
import { openRow } from '@/composables/useRowLink';

type Sku = {
    publicId: string;
    skuCode: string;
    barcode: string | null;
    packSize: string | null;
    purchaseUnit: string | null;
    legacyHidden: boolean;
    stockUnit: string;
    dispensingUnit: string;
    unitConversion: string;
    storageType: string;
    minimumTemperature: string | null;
    maximumTemperature: string | null;
    coldChainRequired: boolean;
    doNotFreeze: boolean;
    protectFromLight: boolean;
    batchTrackingRequired: boolean;
    expiryTrackingRequired: boolean;
    expiryAlertDays: number | null;
    active: boolean;
    lockVersion: number;
    unitsLocked: boolean;
    onHand: boolean;
    barcodeShared: boolean;
    packConversion: PackConversion;
    item: {
        publicId: string;
        code: string;
        genericName: string;
        brandName: string | null;
        active: boolean;
        lockVersion: number;
    };
};

const props = defineProps<{
    skus: {
        branchName: string;
        canManage: boolean;
        filters: { q: string; status: 'active' | 'inactive' | 'all' };
        rows: Sku[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();

const q = ref(props.skus.filters.q);
const status = ref(props.skus.filters.status);
const statusOptions = [
    {
        value: 'active',
        label: 'Active SKUs',
        hint: 'Can be ordered and dispensed',
    },
    {
        value: 'inactive',
        label: 'Inactive SKUs',
        hint: 'Stock and history kept',
    },
    { value: 'all', label: 'All SKUs', hint: 'Active and inactive' },
] as const;
const chooseStatus = (value: 'active' | 'inactive' | 'all') => {
    status.value = value;
    visit();
};
const visit = (page = 1) =>
    router.get(
        '/inventory/skus',
        { q: q.value || undefined, status: status.value, page },
        { preserveScroll: true },
    );

// STK-42: a locked SKU keeps its saved expiry tracking; otherwise the form's tick decides.
const tracksExpiry = (sku: Sku) =>
    sku.unitsLocked
        ? sku.expiryTrackingRequired
        : form.expiry_tracking_required;

const storageTypes = [
    { value: 'ambient', label: 'Room temperature' },
    { value: 'refrigerated', label: 'Refrigerated' },
    { value: 'frozen', label: 'Frozen' },
];
// A value saved before this screen keeps showing, so editing never changes it silently.
const storageOptions = (current: string) =>
    storageTypes.some((type) => type.value === current)
        ? storageTypes
        : [...storageTypes, { value: current, label: current }];
const storageLabel = (value: string) =>
    storageTypes.find((type) => type.value === value)?.label ?? value;
const storageText = (sku: Sku) =>
    sku.minimumTemperature === null && sku.maximumTemperature === null
        ? storageLabel(sku.storageType)
        : `${storageLabel(sku.storageType)} · ${sku.minimumTemperature ?? '–'} to ${sku.maximumTemperature ?? '–'} °C`;
const handlingText = (sku: Sku) =>
    [
        sku.coldChainRequired && 'Cold chain',
        sku.doNotFreeze && 'Do not freeze',
        sku.protectFromLight && 'Protect from light',
    ]
        .filter(Boolean)
        .join(', ');
const nameOf = (sku: Sku) =>
    sku.item.brandName
        ? `${sku.item.genericName} (${sku.item.brandName})`
        : sku.item.genericName;

// Page review 53 (layout C): one line per SKU from lg; the edit form opens under its row.
const skuColumns =
    'lg:grid-cols-[130px_minmax(240px,3.4fr)_84px_minmax(140px,1.2fr)_minmax(100px,0.9fr)_minmax(100px,0.9fr)_130px]';
const aboutOpen = ref(false);
// Kept in the script so the sentences stay on one line for the stk14 test however deep the template nests.
const unitsLockedHelp =
    'These cannot change because this SKU already has batches, stock, a medicine link or dispensing records.';
const itemActiveHelp =
    "Item active affects every SKU of this item. Turn off its SKUs first; an inactive item's SKUs cannot be used.";
const skuActiveHelp =
    'An inactive SKU cannot be ordered, received or dispensed. Its stock and history stay.';

const editing = ref<string | null>(null);
const form = useForm({
    generic_name: '',
    brand_name: '',
    sku_code: '',
    barcode: '',
    pack_size: '',
    purchase_unit: '',
    stock_unit: '',
    dispensing_unit: '',
    unit_conversion: '',
    storage_type: 'ambient',
    minimum_temperature: '',
    maximum_temperature: '',
    cold_chain_required: false,
    do_not_freeze: false,
    protect_from_light: false,
    batch_tracking_required: true,
    expiry_tracking_required: true,
    expiry_alert_days: '',
    sku_active: true,
    item_active: true,
    sku_lock_version: 1,
    item_lock_version: 1,
});
// Owner, 9 Dec 2026 (page review 53): a click anywhere on a SKU row opens its edit form; the Edit button stays for
// keyboard users. A row already being edited ignores the click, so typed changes are never reset.
// Slice 5 (owner, 18 Dec 2026): a printable Code 128 label of the SKU code, for every stock holder.
const labelFor = ref<{ skuCode: string; name: string } | null>(null);
const openEdit = (event: MouseEvent, sku: Sku) => {
    if (!props.skus.canManage || editing.value === sku.publicId) {
        return;
    }

    openRow(event, () => startEdit(sku));
};
const startEdit = (sku: Sku) => {
    editing.value = sku.publicId;
    form.clearErrors();
    Object.assign(form, {
        generic_name: sku.item.genericName,
        brand_name: sku.item.brandName ?? '',
        sku_code: sku.skuCode,
        barcode: sku.barcode ?? '',
        pack_size: sku.packSize ?? '',
        purchase_unit: sku.purchaseUnit ?? '',
        stock_unit: sku.stockUnit,
        dispensing_unit: sku.dispensingUnit,
        unit_conversion: sku.unitConversion,
        storage_type: sku.storageType,
        minimum_temperature: sku.minimumTemperature ?? '',
        maximum_temperature: sku.maximumTemperature ?? '',
        cold_chain_required: sku.coldChainRequired,
        do_not_freeze: sku.doNotFreeze,
        protect_from_light: sku.protectFromLight,
        batch_tracking_required: sku.batchTrackingRequired,
        expiry_tracking_required: sku.expiryTrackingRequired,
        expiry_alert_days:
            sku.expiryAlertDays === null ? '' : String(sku.expiryAlertDays),
        sku_active: sku.active,
        item_active: sku.item.active,
        sku_lock_version: sku.lockVersion,
        item_lock_version: sku.item.lockVersion,
    });
};
// Daniel's review: deactivating a SKU (or its item) that still has stock asks first, in the shared dialog.
const confirming = ref<Sku | null>(null);
const submit = (sku: Sku) => {
    const deactivates =
        (sku.active && !form.sku_active) ||
        (sku.item.active && !form.item_active);

    if (sku.onHand && deactivates && confirming.value === null) {
        confirming.value = sku;

        return;
    }

    save(sku);
};
const save = (sku: Sku) => {
    form.transform((data) => {
        const sent: Record<string, unknown> = {
            ...data,
            brand_name: data.brand_name.trim() === '' ? null : data.brand_name,
            barcode: data.barcode.trim() === '' ? null : data.barcode,
            minimum_temperature:
                data.minimum_temperature === ''
                    ? null
                    : data.minimum_temperature,
            maximum_temperature:
                data.maximum_temperature === ''
                    ? null
                    : data.maximum_temperature,
            expiry_alert_days:
                String(data.expiry_alert_days ?? '').trim() === ''
                    ? null
                    : String(data.expiry_alert_days).trim(),
        };

        // Hidden legacy fields (a pack check is waiting) are never sent either.
        if (sku.legacyHidden) {
            delete sent.pack_size;
            delete sent.purchase_unit;
        }

        // STK-42: the alert days only apply when the SKU tracks expiry.
        if (!tracksExpiry(sku)) {
            delete sent.expiry_alert_days;
        }

        // Locked unit fields are never sent, so the server never sees a change to them.
        if (sku.unitsLocked) {
            for (const field of [
                'sku_code',
                'pack_size',
                'purchase_unit',
                'stock_unit',
                'dispensing_unit',
                'unit_conversion',
                'batch_tracking_required',
                'expiry_tracking_required',
            ]) {
                delete sent[field];
            }
        }

        return sent;
    }).put(`/inventory/skus/${sku.publicId}`, {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = null;
        },
        onFinish: () => {
            confirming.value = null;
        },
    });
};
const lockedRows = (sku: Sku) => [
    ['SKU code', sku.skuCode],
    ['Stock unit', sku.stockUnit],
    ['Dispensing unit', sku.dispensingUnit],
    ['Unit conversion', sku.unitConversion],
    ['Batch tracking', sku.batchTrackingRequired ? 'Yes' : 'No'],
    ['Expiry tracking', sku.expiryTrackingRequired ? 'Yes' : 'No'],
];
const errorFor = (field: string) =>
    (form.errors as Record<string, string | undefined>)[field];
</script>

<template>
    <Head title="SKUs" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader
            class="text-base"
            title="Product & service"
            :description="skus.branchName"
        >
        </PageHeader>
        <InventoryHubTabs hub="stock" current="skus" />

        <section
            class="flex flex-col gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Find SKUs"
            data-testid="skus-hero"
        >
            <div
                class="grid grid-cols-1 gap-2 sm:grid-cols-3 sm:gap-3"
                role="radiogroup"
                aria-label="Show"
                data-testid="sku-status-tabs"
            >
                <button
                    v-for="option in statusOptions"
                    :key="option.value"
                    type="button"
                    role="radio"
                    :aria-checked="status === option.value"
                    class="flex w-full min-w-0 cursor-pointer flex-col gap-0.5 rounded-xl px-3 py-2.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        status === option.value
                            ? 'bg-card ring-2 ring-primary/60'
                            : 'bg-card/70 hover:bg-card'
                    "
                    @click="chooseStatus(option.value)"
                >
                    <span
                        class="flex items-center gap-1.5 font-semibold whitespace-nowrap"
                        >{{ option.label
                        }}<span
                            v-if="status === option.value"
                            class="rounded-full bg-primary px-1.5 text-xs leading-[18px] font-semibold text-primary-foreground tabular-nums"
                            data-testid="sku-total"
                            >{{ skus.total }}</span
                        ></span
                    >
                    <span class="truncate text-xs text-muted-foreground">{{
                        option.hint
                    }}</span>
                </button>
            </div>
            <form
                class="flex flex-wrap items-center gap-2"
                role="search"
                @submit.prevent="visit()"
            >
                <div class="relative min-w-[14rem] flex-1">
                    <label for="sku-search" class="sr-only"
                        >Search SKU code, name or barcode</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="sku-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search SKU code, name or barcode"
                        class="h-11 rounded-full bg-card pl-10 lg:h-9"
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
                    aria-controls="skus-about"
                    @click="aboutOpen = !aboutOpen"
                >
                    <Info class="size-4" aria-hidden="true" />
                    {{ aboutOpen ? 'Hide' : 'About this page' }}
                </button>
            </form>
            <div
                v-show="aboutOpen"
                id="skus-about"
                class="space-y-1 rounded-xl bg-card/70 px-4 py-3 text-[12.5px] text-muted-foreground"
            >
                <p>
                    Names, barcode, storage and active status for each stock
                    item.
                </p>
                <p>
                    Code, units and tracking lock once a SKU has batches, stock,
                    a medicine link or dispensing records.
                </p>
            </div>
            <p
                v-if="!skus.canManage"
                class="text-[13px] text-muted-foreground"
                data-testid="view-only-note"
            >
                You can view SKUs but not change them.
            </p>
        </section>

        <p
            v-if="skus.rows.length === 0"
            class="rounded-2xl bg-card p-6 text-center text-sm text-muted-foreground shadow-card dark:ring-1 dark:ring-white/5"
        >
            No SKUs match.
        </p>
        <ul
            v-else
            class="divide-y overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5 max-lg:[&>li:nth-child(2)]:border-t-0"
            aria-label="SKUs"
        >
            <li
                class="hidden gap-3 px-4 py-2 text-xs font-medium text-muted-foreground lg:grid"
                :class="skuColumns"
                aria-hidden="true"
            >
                <span>Code</span><span>Name</span><span>Unit</span
                ><span>Storage</span><span>Barcode</span><span>Handling</span
                ><span></span>
            </li>
            <li
                v-for="sku in skus.rows"
                :key="sku.publicId"
                :data-testid="`sku-row-${sku.publicId}`"
            >
                <div
                    class="grid gap-1 px-4 py-3 lg:items-center lg:gap-3 lg:py-2.5"
                    :class="[
                        skuColumns,
                        editing === sku.publicId
                            ? 'row-chosen'
                            : skus.canManage
                              ? 'cursor-pointer hover:bg-muted/40'
                              : '',
                    ]"
                    @click="openEdit($event, sku)"
                >
                    <span
                        class="font-medium tabular-nums lg:truncate"
                        :title="sku.skuCode"
                        >{{ sku.skuCode }}</span
                    >
                    <span
                        class="min-w-0 font-medium lg:truncate"
                        :class="
                            editing === sku.publicId
                                ? 'lg:font-semibold'
                                : 'lg:font-normal'
                        "
                        :title="nameOf(sku)"
                        >{{ sku.item.genericName
                        }}<span
                            v-if="sku.item.brandName"
                            class="text-muted-foreground"
                        >
                            ({{ sku.item.brandName }})</span
                        ></span
                    >
                    <span class="min-w-0 lg:truncate"
                        ><span class="text-muted-foreground lg:sr-only"
                            >Unit: </span
                        >{{ sku.stockUnit
                        }}<span
                            v-if="sku.dispensingUnit !== sku.stockUnit"
                            class="text-muted-foreground"
                        >
                            · dispensed in
                            {{ sku.dispensingUnit }}</span
                        ></span
                    >
                    <span class="min-w-0 lg:truncate" :title="storageText(sku)"
                        ><span class="text-muted-foreground lg:sr-only"
                            >Storage: </span
                        >{{ storageText(sku) }}</span
                    >
                    <span class="min-w-0 lg:truncate"
                        ><span class="text-muted-foreground lg:sr-only"
                            >Barcode: </span
                        ><span
                            v-if="sku.barcode"
                            class="tabular-nums"
                            :title="sku.barcode"
                            >{{ sku.barcode }}</span
                        ><span v-else class="text-muted-foreground">None</span
                        ><Link
                            v-if="sku.barcodeShared"
                            href="/inventory/readiness"
                            class="ml-1.5 hidden rounded-lg bg-warning-wash px-2 py-0.5 text-xs font-medium text-warning-strong hover:underline lg:inline"
                            title="Barcode also on another SKU. Fix it on Pilot readiness."
                            >Clash</Link
                        ><span
                            v-if="sku.barcodeShared"
                            class="mt-1 block w-fit rounded-lg bg-warning-wash px-2 py-0.5 text-xs font-medium text-warning-strong sm:mt-0 sm:ml-1 sm:inline lg:hidden"
                            >Barcode also on another SKU. Fix it on
                            <Link
                                href="/inventory/readiness"
                                class="text-link underline"
                                >Pilot readiness</Link
                            >.</span
                        ></span
                    >
                    <span
                        class="min-w-0 lg:truncate"
                        :title="handlingText(sku) || undefined"
                        ><span class="text-muted-foreground lg:sr-only"
                            >Handling: </span
                        >{{ handlingText(sku)
                        }}<span
                            v-if="!handlingText(sku)"
                            class="text-muted-foreground"
                            >None</span
                        ></span
                    >
                    <span
                        class="mt-1 flex items-center gap-2 lg:mt-0 lg:justify-end"
                    >
                        <span
                            v-if="!sku.active"
                            class="rounded-lg bg-muted px-2 py-0.5 text-xs font-medium"
                            >Inactive</span
                        >
                        <Button
                            variant="outline"
                            class="h-11 rounded-full lg:h-8"
                            :aria-label="`Barcode label for ${sku.skuCode}`"
                            data-testid="sku-barcode-label"
                            @click.stop="
                                labelFor = {
                                    skuCode: sku.skuCode,
                                    name: sku.item.genericName,
                                }
                            "
                            >Barcode label</Button
                        >
                        <Button
                            v-if="skus.canManage && editing !== sku.publicId"
                            variant="outline"
                            class="h-11 rounded-full lg:h-8"
                            :aria-label="`Edit ${sku.skuCode}`"
                            @click="startEdit(sku)"
                            >Edit</Button
                        >
                        <span
                            v-else-if="editing === sku.publicId"
                            class="text-xs font-medium text-primary"
                            >Editing</span
                        >
                    </span>
                </div>

                <!-- Owner, 9 Dec 2026 (page review 53): the edit form opens and closes smoothly (shared SlideToggle). -->
                <SlideToggle>
                    <div v-if="editing === sku.publicId">
                        <form
                            class="grid gap-4 border-t bg-muted/40 p-4 sm:p-5 lg:grid-cols-2"
                            data-testid="sku-edit-panel"
                            @submit.prevent="submit(sku)"
                        >
                            <div
                                class="rounded-xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                            >
                                <fieldset class="grid gap-3 sm:grid-cols-2">
                                    <legend class="mb-2 text-sm font-semibold">
                                        Item
                                    </legend>
                                    <label
                                        class="grid min-w-0 gap-2 text-[13px] font-medium"
                                        ><span>Generic name (required)</span>
                                        <Input
                                            class="h-11 lg:h-9"
                                            v-model="form.generic_name"
                                            maxlength="300"
                                            required
                                        />
                                        <InputError
                                            :message="errorFor('generic_name')"
                                        />
                                    </label>
                                    <label
                                        class="grid min-w-0 gap-2 text-[13px] font-medium"
                                        ><span>Brand name (optional)</span>
                                        <Input
                                            v-model="form.brand_name"
                                            maxlength="300"
                                        />
                                        <InputError
                                            :message="errorFor('brand_name')"
                                        />
                                    </label>
                                </fieldset>
                            </div>

                            <div
                                class="rounded-xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                            >
                                <fieldset class="grid gap-3 sm:grid-cols-2">
                                    <legend class="mb-2 text-sm font-semibold">
                                        Barcode and storage
                                    </legend>
                                    <label
                                        class="grid min-w-0 gap-2 text-[13px] font-medium"
                                        ><span>Barcode (optional)</span>
                                        <Input
                                            v-model="form.barcode"
                                            maxlength="100"
                                        />
                                        <InputError
                                            :message="errorFor('barcode')"
                                        />
                                    </label>
                                    <label
                                        class="grid min-w-0 gap-2 text-[13px] font-medium"
                                        ><span>Storage</span>
                                        <select
                                            v-model="form.storage_type"
                                            class="h-11 rounded-[10px] border border-input bg-field-fill px-3 text-foreground"
                                        >
                                            <option
                                                v-for="type in storageOptions(
                                                    sku.storageType,
                                                )"
                                                :key="type.value"
                                                :value="type.value"
                                            >
                                                {{ type.label }}
                                            </option>
                                        </select>
                                        <InputError
                                            :message="errorFor('storage_type')"
                                        />
                                    </label>
                                    <label
                                        class="grid min-w-0 gap-2 text-[13px] font-medium"
                                        ><span
                                            >Minimum temperature °C
                                            (optional)</span
                                        >
                                        <Input
                                            class="h-11 lg:h-9"
                                            v-model="form.minimum_temperature"
                                            inputmode="decimal"
                                        />
                                        <InputError
                                            :message="
                                                errorFor('minimum_temperature')
                                            "
                                        />
                                    </label>
                                    <label
                                        class="grid min-w-0 gap-2 text-[13px] font-medium"
                                        ><span
                                            >Maximum temperature °C
                                            (optional)</span
                                        >
                                        <Input
                                            class="h-11 lg:h-9"
                                            v-model="form.maximum_temperature"
                                            inputmode="decimal"
                                        />
                                        <InputError
                                            :message="
                                                errorFor('maximum_temperature')
                                            "
                                        />
                                    </label>
                                    <div
                                        class="flex flex-wrap items-center gap-x-6 sm:col-span-2"
                                    >
                                        <label
                                            class="flex min-h-11 items-center gap-2 text-sm"
                                            ><input
                                                v-model="
                                                    form.cold_chain_required
                                                "
                                                type="checkbox"
                                                class="size-5"
                                            />Cold chain</label
                                        >
                                        <label
                                            class="flex min-h-11 items-center gap-2 text-sm"
                                            ><input
                                                v-model="form.do_not_freeze"
                                                type="checkbox"
                                                class="size-5"
                                            />Do not freeze</label
                                        >
                                        <label
                                            class="flex min-h-11 items-center gap-2 text-sm"
                                            ><input
                                                v-model="
                                                    form.protect_from_light
                                                "
                                                type="checkbox"
                                                class="size-5"
                                            />Protect from light</label
                                        >
                                    </div>
                                </fieldset>
                            </div>

                            <div
                                class="rounded-xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                            >
                                <fieldset class="grid gap-3 sm:grid-cols-2">
                                    <legend class="mb-1 text-sm font-semibold">
                                        Code and units
                                    </legend>
                                    <p
                                        v-if="sku.unitsLocked"
                                        class="text-sm text-muted-foreground sm:col-span-2"
                                        data-testid="units-locked"
                                    >
                                        {{ unitsLockedHelp }}
                                    </p>
                                    <template v-if="!sku.unitsLocked">
                                        <label
                                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                                            ><span>SKU code (required)</span>
                                            <Input
                                                class="h-11 lg:h-9"
                                                v-model="form.sku_code"
                                                maxlength="64"
                                                required
                                            />
                                            <InputError
                                                :message="errorFor('sku_code')"
                                            />
                                        </label>
                                        <label
                                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                                            ><span>Stock unit (required)</span>
                                            <Input
                                                class="h-11 lg:h-9"
                                                v-model="form.stock_unit"
                                                maxlength="100"
                                                required
                                            />
                                            <InputError
                                                :message="
                                                    errorFor('stock_unit')
                                                "
                                            />
                                        </label>
                                        <label
                                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                                            ><span
                                                >Dispensing unit
                                                (required)</span
                                            >
                                            <Input
                                                class="h-11 lg:h-9"
                                                v-model="form.dispensing_unit"
                                                maxlength="100"
                                                required
                                            />
                                            <InputError
                                                :message="
                                                    errorFor('dispensing_unit')
                                                "
                                            />
                                        </label>
                                        <label
                                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                                            ><span
                                                >Unit conversion
                                                (required)</span
                                            >
                                            <Input
                                                class="h-11 lg:h-9"
                                                v-model="form.unit_conversion"
                                                inputmode="decimal"
                                                required
                                            />
                                            <InputError
                                                :message="
                                                    errorFor('unit_conversion')
                                                "
                                            />
                                        </label>
                                        <div
                                            class="flex flex-wrap items-center gap-x-6 sm:col-span-2"
                                        >
                                            <label
                                                class="flex min-h-11 items-center gap-2 text-sm"
                                                ><input
                                                    v-model="
                                                        form.batch_tracking_required
                                                    "
                                                    type="checkbox"
                                                    class="size-5"
                                                />Batch tracking</label
                                            >
                                            <label
                                                class="flex min-h-11 items-center gap-2 text-sm"
                                                ><input
                                                    v-model="
                                                        form.expiry_tracking_required
                                                    "
                                                    type="checkbox"
                                                    class="size-5"
                                                />Expiry tracking</label
                                            >
                                        </div>
                                    </template>
                                    <dl
                                        v-else
                                        class="grid gap-x-6 gap-y-2 text-sm sm:col-span-2 sm:grid-cols-2"
                                    >
                                        <div
                                            v-for="[label, value] in lockedRows(
                                                sku,
                                            )"
                                            :key="label"
                                            class="flex items-start gap-2"
                                        >
                                            <Lock
                                                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                            <div class="min-w-0">
                                                <dt
                                                    class="text-muted-foreground"
                                                >
                                                    {{ label }}
                                                </dt>
                                                <dd class="break-words">
                                                    {{ value }}
                                                </dd>
                                            </div>
                                        </div>
                                    </dl>
                                </fieldset>
                            </div>

                            <div
                                v-if="tracksExpiry(sku)"
                                class="rounded-xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                            >
                                <fieldset
                                    class="grid gap-3 sm:grid-cols-2"
                                    data-testid="expiry-alert"
                                >
                                    <legend class="mb-1 text-sm font-semibold">
                                        Expiry alert
                                    </legend>
                                    <label
                                        class="grid min-w-0 gap-2 text-[13px] font-medium"
                                        ><span
                                            >Alert before expiry (days)
                                            (optional)</span
                                        >
                                        <Input
                                            class="h-11 lg:h-9"
                                            v-model="form.expiry_alert_days"
                                            type="number"
                                            min="7"
                                            max="365"
                                            step="1"
                                            inputmode="numeric"
                                            placeholder="90"
                                            aria-describedby="expiry-alert-help"
                                        />
                                        <InputError
                                            :message="
                                                errorFor('expiry_alert_days')
                                            "
                                        />
                                    </label>
                                    <p
                                        id="expiry-alert-help"
                                        class="text-sm text-muted-foreground sm:col-span-2"
                                    >
                                        Stock review lists a batch as expiring
                                        this many days before its expiry date.
                                        Leave empty for 90 days.
                                    </p>
                                </fieldset>
                            </div>

                            <div
                                class="rounded-xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                            >
                                <fieldset class="grid gap-3 sm:grid-cols-2">
                                    <legend class="mb-1 text-sm font-semibold">
                                        Legacy pack fields
                                    </legend>
                                    <p
                                        class="text-sm text-muted-foreground sm:col-span-2"
                                    >
                                        Kept from before verified stock units.
                                        Supplier pack sizes and prices belong on
                                        the Supplier price list.
                                    </p>
                                    <p
                                        v-if="sku.legacyHidden"
                                        class="text-sm sm:col-span-2"
                                        data-testid="legacy-hidden"
                                    >
                                        Hidden while a pack check is waiting.
                                    </p>
                                    <template v-else-if="!sku.unitsLocked">
                                        <label
                                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                                            ><span>Pack size</span>
                                            <Input
                                                class="h-11 lg:h-9"
                                                v-model="form.pack_size"
                                                inputmode="decimal"
                                            />
                                            <InputError
                                                :message="errorFor('pack_size')"
                                            />
                                        </label>
                                        <label
                                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                                            ><span>Purchase unit</span>
                                            <Input
                                                class="h-11 lg:h-9"
                                                v-model="form.purchase_unit"
                                                maxlength="100"
                                            />
                                            <InputError
                                                :message="
                                                    errorFor('purchase_unit')
                                                "
                                            />
                                        </label>
                                    </template>
                                    <dl
                                        v-else
                                        class="grid gap-x-6 gap-y-2 text-sm sm:col-span-2 sm:grid-cols-2"
                                    >
                                        <div
                                            v-for="[label, value] in [
                                                [
                                                    'Pack size',
                                                    sku.packSize ?? '',
                                                ],
                                                [
                                                    'Purchase unit',
                                                    sku.purchaseUnit ?? '',
                                                ],
                                            ]"
                                            :key="label"
                                            class="flex items-start gap-2"
                                        >
                                            <Lock
                                                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                            <div class="min-w-0">
                                                <dt
                                                    class="text-muted-foreground"
                                                >
                                                    {{ label }}
                                                </dt>
                                                <dd class="break-words">
                                                    {{ value }}
                                                </dd>
                                            </div>
                                        </div>
                                    </dl>
                                </fieldset>
                            </div>

                            <div
                                class="rounded-xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                            >
                                <fieldset class="grid gap-3 sm:grid-cols-2">
                                    <legend class="mb-1 text-sm font-semibold">
                                        Status
                                    </legend>
                                    <div class="grid gap-1">
                                        <label
                                            class="flex min-h-11 items-center gap-2 text-sm"
                                            ><input
                                                v-model="form.sku_active"
                                                type="checkbox"
                                                class="size-5"
                                                aria-describedby="sku-active-help"
                                            />SKU active</label
                                        >
                                        <p
                                            id="sku-active-help"
                                            class="text-[12.5px] text-muted-foreground"
                                        >
                                            {{ skuActiveHelp }}
                                        </p>
                                    </div>
                                    <div class="grid gap-1">
                                        <label
                                            class="flex min-h-11 items-center gap-2 text-sm"
                                            ><input
                                                v-model="form.item_active"
                                                type="checkbox"
                                                class="size-5"
                                                aria-describedby="item-active-help"
                                            />Item active</label
                                        >
                                        <p
                                            id="item-active-help"
                                            class="text-[12.5px] text-muted-foreground"
                                        >
                                            {{ itemActiveHelp }}
                                        </p>
                                    </div>
                                </fieldset>
                            </div>
                            <InputError
                                class="lg:col-span-2"
                                :message="
                                    errorFor('expected_lock_version') ||
                                    errorFor('sku') ||
                                    errorFor('item') ||
                                    errorFor('inventory_item')
                                "
                            />

                            <div class="flex flex-wrap gap-2 lg:col-span-2">
                                <Button
                                    type="submit"
                                    class="h-11 lg:h-9"
                                    :disabled="form.processing"
                                    >Save changes</Button
                                >
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="h-11 lg:h-9"
                                    @click="editing = null"
                                    >Cancel</Button
                                >
                            </div>
                        </form>
                        <!-- STK-52: saves on its own (never with Save above), so it sits outside the SKU form. -->
                        <div class="bg-muted/40 px-4 pb-4 sm:px-5 sm:pb-5">
                            <div
                                class="rounded-xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                            >
                                <PackConversionBlock
                                    :sku-public-id="sku.publicId"
                                    :item-name="sku.item.genericName"
                                    :block="sku.packConversion"
                                    :filters="skus.filters"
                                />
                            </div>
                        </div>
                    </div>
                </SlideToggle>
            </li>
        </ul>
        <CompactPagination
            v-if="skus.lastPage > 1"
            :current-page="skus.page"
            :last-page="skus.lastPage"
            :total="skus.total"
            @change="(page) => visit(page)"
        />
        <OperationalConfirmDialog
            :open="confirming !== null"
            title="Turn this item off?"
            description="Turning it off stops ordering, receiving and dispensing; the stock and its history stay. Use a governed write-off or transfer to move the stock."
            :hero="{
                label: 'Still in stock',
                value: confirming?.skuCode,
                detail: confirming?.item.genericName,
            }"
            confirm-label="Save and turn off"
            processing-label="Saving…"
            :processing="form.processing"
            destructive
            @update:open="
                (open: boolean) => (confirming = open ? confirming : null)
            "
            @confirm="confirming && save(confirming)"
        />
        <BarcodeLabelDialog :sku="labelFor" @close="labelFor = null" />
    </main>
</template>
