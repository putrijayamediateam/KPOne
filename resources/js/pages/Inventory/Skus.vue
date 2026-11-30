<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Lock } from '@lucide/vue';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import PackConversionBlock from '@/components/inventory/PackConversionBlock.vue';
import type { PackConversion } from '@/components/inventory/PackConversionBlock.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';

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
    { value: 'active', label: 'Active SKUs' },
    { value: 'inactive', label: 'Inactive SKUs' },
    { value: 'all', label: 'All SKUs' },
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

const editing = ref<string | null>(null);
// CL3 (demo layout): from lg the page is a list of SKUs on the left and the chosen SKU's card on the right; below lg
// every card shows, as before. The first SKU is chosen until another is picked.
const chosen = ref<string | null>(null);
const chosenSku = computed(
    () =>
        props.skus.rows.find((row) => row.publicId === chosen.value)
            ?.publicId ??
        props.skus.rows[0]?.publicId ??
        null,
);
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
        class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 text-sm lg:grid lg:grid-cols-[320px_minmax(0,1fr)] lg:items-start lg:px-8 lg:[&>*]:col-span-2"
    >
        <BackLink
            class="justify-self-start"
            href="/inventory"
            label="Inventory"
        />
        <PageHeader
            title="SKUs"
            :description="`${skus.branchName} · Names, barcode, storage and active status for each stock item.`"
        />
        <p
            v-if="!skus.canManage"
            class="text-sm text-muted-foreground"
            data-testid="view-only-note"
        >
            You can view SKUs but not change them.
        </p>

        <form
            class="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4 shadow-card sm:p-5 lg:col-span-1! lg:col-start-1"
            role="search"
            @submit.prevent="visit()"
        >
            <label
                class="grid min-w-0 basis-full gap-2 text-[13px] font-medium sm:flex-1 sm:basis-auto"
                ><span class="sr-only">Search SKU code, name or barcode</span>
                <Input
                    v-model="q"
                    maxlength="100"
                    placeholder="Search SKU code, name or barcode"
                    class="border-0 bg-muted"
                />
            </label>
            <div
                class="flex flex-wrap items-center gap-1"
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
                    class="min-h-11 rounded-full px-2.5 text-[12.5px] whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    :class="
                        status === option.value
                            ? 'bg-card font-semibold text-foreground shadow-[inset_0_0_0_1.5px_currentColor]'
                            : 'bg-muted text-foreground/80 hover:bg-accent'
                    "
                    @click="chooseStatus(option.value)"
                >
                    {{ option.label }}
                </button>
            </div>
            <Button type="submit" variant="outline" class="sr-only"
                >Search</Button
            >
        </form>

        <p
            v-if="skus.rows.length === 0"
            class="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground shadow-card lg:col-span-1! lg:col-start-2"
        >
            No SKUs match.
        </p>
        <ul
            v-else
            class="divide-y overflow-hidden rounded-xl border bg-card shadow-card lg:col-span-1! lg:col-start-2 lg:row-span-3 lg:divide-y-0"
            aria-label="SKUs"
        >
            <li
                v-for="sku in skus.rows"
                :key="sku.publicId"
                class="space-y-3 p-4 sm:p-5"
                :class="chosenSku === sku.publicId ? '' : 'lg:hidden'"
            >
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-medium break-words">
                            {{ sku.skuCode }} · {{ sku.item.genericName }}
                            <span v-if="sku.item.brandName">
                                ({{ sku.item.brandName }})</span
                            >
                        </p>
                        <p class="text-sm text-muted-foreground">
                            Stock unit: {{ sku.stockUnit }}
                            <span v-if="sku.barcode">
                                · Barcode {{ sku.barcode }}</span
                            ><span
                                v-if="sku.barcodeShared"
                                class="mt-1 block w-fit rounded-lg bg-warning-wash px-2 py-0.5 text-xs font-medium text-warning-strong sm:mt-0 sm:ml-1 sm:inline"
                                >Barcode also on another SKU. Fix it on
                                <Link
                                    href="/inventory/readiness"
                                    class="text-link underline"
                                    >Pilot readiness</Link
                                >.</span
                            >
                            <span
                                v-if="!sku.active"
                                class="ml-1 rounded-lg bg-muted px-2 py-0.5 text-xs font-medium"
                                >Inactive</span
                            >
                        </p>
                    </div>
                    <Button
                        v-if="skus.canManage && editing !== sku.publicId"
                        variant="outline"
                        class="h-11 lg:h-9"
                        :aria-label="`Edit ${sku.skuCode}`"
                        @click="startEdit(sku)"
                        >Edit</Button
                    >
                </div>

                <dl
                    v-if="editing !== sku.publicId"
                    class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div>
                        <dt class="text-muted-foreground">Storage</dt>
                        <dd>{{ storageLabel(sku.storageType) }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Temperature</dt>
                        <dd>
                            {{
                                sku.minimumTemperature === null &&
                                sku.maximumTemperature === null
                                    ? 'Not set'
                                    : `${sku.minimumTemperature ?? '–'} to ${sku.maximumTemperature ?? '–'} °C`
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Handling</dt>
                        <dd>
                            {{
                                [
                                    sku.coldChainRequired && 'Cold chain',
                                    sku.doNotFreeze && 'Do not freeze',
                                    sku.protectFromLight &&
                                        'Protect from light',
                                ]
                                    .filter(Boolean)
                                    .join(', ') || 'None'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Dispensing unit</dt>
                        <dd>{{ sku.dispensingUnit }}</dd>
                    </div>
                </dl>

                <form v-else class="space-y-4" @submit.prevent="submit(sku)">
                    <fieldset class="grid gap-3 sm:grid-cols-2">
                        <legend class="mb-2 text-sm font-semibold">Item</legend>
                        <label
                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                            >Generic name (required)
                            <Input
                                class="h-11 lg:h-9"
                                v-model="form.generic_name"
                                maxlength="300"
                                required
                            />
                            <InputError :message="errorFor('generic_name')" />
                        </label>
                        <label
                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                            >Brand name (optional)
                            <Input v-model="form.brand_name" maxlength="300" />
                            <InputError :message="errorFor('brand_name')" />
                        </label>
                    </fieldset>

                    <fieldset class="grid gap-3 sm:grid-cols-2">
                        <legend class="mb-2 text-sm font-semibold">
                            Barcode and storage
                        </legend>
                        <label
                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                            >Barcode (optional)
                            <Input v-model="form.barcode" maxlength="100" />
                            <InputError :message="errorFor('barcode')" />
                        </label>
                        <label
                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                            >Storage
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
                            <InputError :message="errorFor('storage_type')" />
                        </label>
                        <label
                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                            >Minimum temperature °C (optional)
                            <Input
                                class="h-11 lg:h-9"
                                v-model="form.minimum_temperature"
                                inputmode="decimal"
                            />
                            <InputError
                                :message="errorFor('minimum_temperature')"
                            />
                        </label>
                        <label
                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                            >Maximum temperature °C (optional)
                            <Input
                                class="h-11 lg:h-9"
                                v-model="form.maximum_temperature"
                                inputmode="decimal"
                            />
                            <InputError
                                :message="errorFor('maximum_temperature')"
                            />
                        </label>
                        <div
                            class="flex flex-wrap items-center gap-x-6 sm:col-span-2"
                        >
                            <label
                                class="flex min-h-11 items-center gap-2 text-sm"
                                ><input
                                    v-model="form.cold_chain_required"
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
                                    v-model="form.protect_from_light"
                                    type="checkbox"
                                    class="size-5"
                                />Protect from light</label
                            >
                        </div>
                    </fieldset>

                    <fieldset class="grid gap-3 sm:grid-cols-2">
                        <legend class="mb-1 text-sm font-semibold">
                            Code and units
                        </legend>
                        <p
                            v-if="sku.unitsLocked"
                            class="text-sm text-muted-foreground sm:col-span-2"
                            data-testid="units-locked"
                        >
                            These cannot change because this SKU already has
                            batches, stock, a medicine link or dispensing
                            records.
                        </p>
                        <template v-if="!sku.unitsLocked">
                            <label
                                class="grid min-w-0 gap-2 text-[13px] font-medium"
                                >SKU code (required)
                                <Input
                                    class="h-11 lg:h-9"
                                    v-model="form.sku_code"
                                    maxlength="64"
                                    required
                                />
                                <InputError :message="errorFor('sku_code')" />
                            </label>
                            <label
                                class="grid min-w-0 gap-2 text-[13px] font-medium"
                                >Stock unit (required)
                                <Input
                                    class="h-11 lg:h-9"
                                    v-model="form.stock_unit"
                                    maxlength="100"
                                    required
                                />
                                <InputError :message="errorFor('stock_unit')" />
                            </label>
                            <label
                                class="grid min-w-0 gap-2 text-[13px] font-medium"
                                >Dispensing unit (required)
                                <Input
                                    class="h-11 lg:h-9"
                                    v-model="form.dispensing_unit"
                                    maxlength="100"
                                    required
                                />
                                <InputError
                                    :message="errorFor('dispensing_unit')"
                                />
                            </label>
                            <label
                                class="grid min-w-0 gap-2 text-[13px] font-medium"
                                >Unit conversion (required)
                                <Input
                                    class="h-11 lg:h-9"
                                    v-model="form.unit_conversion"
                                    inputmode="decimal"
                                    required
                                />
                                <InputError
                                    :message="errorFor('unit_conversion')"
                                />
                            </label>
                            <div
                                class="flex flex-wrap items-center gap-x-6 sm:col-span-2"
                            >
                                <label
                                    class="flex min-h-11 items-center gap-2 text-sm"
                                    ><input
                                        v-model="form.batch_tracking_required"
                                        type="checkbox"
                                        class="size-5"
                                    />Batch tracking</label
                                >
                                <label
                                    class="flex min-h-11 items-center gap-2 text-sm"
                                    ><input
                                        v-model="form.expiry_tracking_required"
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
                                v-for="[label, value] in lockedRows(sku)"
                                :key="label"
                                class="flex items-start gap-2"
                            >
                                <Lock
                                    class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <div class="min-w-0">
                                    <dt class="text-muted-foreground">
                                        {{ label }}
                                    </dt>
                                    <dd class="break-words">{{ value }}</dd>
                                </div>
                            </div>
                        </dl>
                    </fieldset>

                    <fieldset
                        v-if="tracksExpiry(sku)"
                        class="grid gap-3 sm:grid-cols-2"
                        data-testid="expiry-alert"
                    >
                        <legend class="mb-1 text-sm font-semibold">
                            Expiry alert
                        </legend>
                        <label
                            class="grid min-w-0 gap-2 text-[13px] font-medium"
                            >Alert before expiry (days) (optional)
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
                                :message="errorFor('expiry_alert_days')"
                            />
                        </label>
                        <p
                            id="expiry-alert-help"
                            class="text-sm text-muted-foreground sm:col-span-2"
                        >
                            Stock review lists a batch as expiring this many
                            days before its expiry date. Leave empty for 90
                            days.
                        </p>
                    </fieldset>

                    <fieldset class="grid gap-3 sm:grid-cols-2">
                        <legend class="mb-1 text-sm font-semibold">
                            Legacy pack fields
                        </legend>
                        <p class="text-sm text-muted-foreground sm:col-span-2">
                            Kept from before verified stock units. Supplier pack
                            sizes and prices belong on the Supplier price list.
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
                                >Pack size
                                <Input
                                    class="h-11 lg:h-9"
                                    v-model="form.pack_size"
                                    inputmode="decimal"
                                />
                                <InputError :message="errorFor('pack_size')" />
                            </label>
                            <label
                                class="grid min-w-0 gap-2 text-[13px] font-medium"
                                >Purchase unit
                                <Input
                                    class="h-11 lg:h-9"
                                    v-model="form.purchase_unit"
                                    maxlength="100"
                                />
                                <InputError
                                    :message="errorFor('purchase_unit')"
                                />
                            </label>
                        </template>
                        <dl
                            v-else
                            class="grid gap-x-6 gap-y-2 text-sm sm:col-span-2 sm:grid-cols-2"
                        >
                            <div
                                v-for="[label, value] in [
                                    ['Pack size', sku.packSize ?? ''],
                                    ['Purchase unit', sku.purchaseUnit ?? ''],
                                ]"
                                :key="label"
                                class="flex items-start gap-2"
                            >
                                <Lock
                                    class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <div class="min-w-0">
                                    <dt class="text-muted-foreground">
                                        {{ label }}
                                    </dt>
                                    <dd class="break-words">{{ value }}</dd>
                                </div>
                            </div>
                        </dl>
                    </fieldset>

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
                                An inactive SKU cannot be ordered, received or
                                dispensed. Its stock and history stay.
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
                                Item active affects every SKU of this item. Turn
                                off its SKUs first; an inactive item's SKUs
                                cannot be used.
                            </p>
                        </div>
                    </fieldset>
                    <InputError
                        :message="
                            errorFor('expected_lock_version') ||
                            errorFor('sku') ||
                            errorFor('item') ||
                            errorFor('inventory_item')
                        "
                    />

                    <div class="flex flex-wrap gap-2">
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
                <div v-if="editing === sku.publicId" class="mt-4 border-t pt-4">
                    <PackConversionBlock
                        :sku-public-id="sku.publicId"
                        :block="sku.packConversion"
                        :filters="skus.filters"
                    />
                </div>
            </li>
        </ul>
        <nav
            v-if="skus.rows.length > 0"
            aria-label="Pick a SKU"
            class="hidden overflow-hidden rounded-xl border bg-card shadow-card lg:col-span-1! lg:col-start-1 lg:block"
        >
            <ul class="divide-y">
                <li v-for="sku in skus.rows" :key="sku.publicId">
                    <button
                        type="button"
                        class="flex w-full cursor-pointer items-start gap-2 px-4 py-2.5 text-left hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
                        :class="
                            chosenSku === sku.publicId ? 'bg-primary/10' : ''
                        "
                        :aria-pressed="chosenSku === sku.publicId"
                        @click="chosen = sku.publicId"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium break-words">{{
                                sku.item.genericName
                            }}</span>
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >{{ sku.skuCode }} · {{ sku.stockUnit }}</span
                            >
                        </span>
                        <span
                            v-if="!sku.active"
                            class="shrink-0 rounded-lg bg-muted px-2 py-0.5 text-xs font-medium"
                            >Inactive</span
                        >
                        <span
                            v-if="sku.barcodeShared"
                            class="shrink-0 rounded-lg bg-warning-wash px-2 py-0.5 text-xs font-medium text-warning-strong"
                            >Barcode clash</span
                        >
                    </button>
                </li>
            </ul>
        </nav>
        <CompactPagination
            v-if="skus.total > 0"
            :current-page="skus.page"
            :last-page="skus.lastPage"
            :total="skus.total"
            @change="(page) => visit(page)"
        />
        <OperationalConfirmDialog
            :open="confirming !== null"
            title="Turn this off while it has stock?"
            :description="`${confirming?.skuCode ?? ''} still has stock on hand. Turning it off stops ordering, receiving and dispensing; the stock and its history stay. Use a governed write-off or transfer to move the stock.`"
            confirm-label="Save and turn off"
            processing-label="Saving…"
            :processing="form.processing"
            destructive
            @update:open="
                (open: boolean) => (confirming = open ? confirming : null)
            "
            @confirm="confirming && save(confirming)"
        />
    </main>
</template>
