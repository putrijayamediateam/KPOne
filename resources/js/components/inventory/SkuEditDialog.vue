<script setup lang="ts">
// Owner pick B (28 Dec 2026, "All SKUs"): the SKU edit form is a pop-up, so a person fixes a SKU without leaving the
// page. The same form serves the SKUs page and Product & service (`from="product"` brings them back where they were).
// Every field, lock and version check of the STK-14 screen is kept.
import { useForm } from '@inertiajs/vue3';
import { Lock } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import PackConversionBlock from '@/components/inventory/PackConversionBlock.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import Switch from '@/components/ui/switch/Switch.vue';
import { storageOptions } from '@/lib/sku-list';
import type { Sku, SkuListData } from '@/lib/sku-list';

const props = defineProps<{
    sku: Sku | null;
    filters?: SkuListData['filters'];
    from?: 'product';
}>();
const emit = defineEmits<{
    close: [];
    // The SKU or its pack conversion changed on the server: a caller holding its own copy reads it again.
    saved: [];
    label: [sku: Sku];
}>();
const back = () =>
    props.from
        ? { from: props.from }
        : {
              return_q: props.filters?.q ?? '',
              return_status: props.filters?.status ?? 'active',
          };
const packOpen = ref(false);
// STK-42: a locked SKU keeps its saved expiry tracking; otherwise the form's tick decides.
const tracksExpiry = (sku: Sku) =>
    sku.unitsLocked
        ? sku.expiryTrackingRequired
        : form.expiry_tracking_required;

// Kept in the script so the sentences stay on one line for the stk14 test however deep the template nests.
const unitsLockedHelp =
    'These cannot change because this SKU already has batches, stock, a medicine link or dispensing records.';
const itemActiveHelp =
    "Item active affects every SKU of this item. Turn off its SKUs first; an inactive item's SKUs cannot be used.";
const skuActiveHelp =
    'An inactive SKU cannot be ordered, received or dispensed. Its stock and history stay.';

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
    packOpen.value = sku.packConversion.waiting !== null;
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
            ...back(),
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
            emit('saved');
            emit('close');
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

// Filled once per SKU: a refresh behind the pop-up (a pack change) never overwrites what the person is typing.
watch(
    () => props.sku?.publicId,
    () => props.sku && startEdit(props.sku),
    { immediate: true },
);
const legacyRows = (sku: Sku) => [
    ['Pack size', sku.packSize ?? '—'],
    ['Purchase unit', sku.purchaseUnit ?? '—'],
];
const packText = computed(() => {
    const block = props.sku?.packConversion;

    if (!block) {
        return '';
    }

    if (block.waiting) {
        return 'A change is waiting for a check';
    }

    return block.current
        ? `1 ${block.current.packUnit} = ${block.current.basePerPack} ${block.baseUnit}`
        : 'None. Dispensary counts single units.';
});
const handling = [
    { key: 'cold_chain_required', label: 'Cold chain' },
    { key: 'do_not_freeze', label: 'Do not freeze' },
    { key: 'protect_from_light', label: 'Protect from light' },
] as const;
const box =
    'h-11 w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:h-[36px] dark:border-white/25';
const lbl = 'flex min-w-0 flex-col gap-1 text-xs text-muted-foreground';
const chip =
    'inline-flex min-h-11 items-center rounded-full border px-3 text-[13px] font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8';
</script>

<template>
    <Dialog
        :open="sku !== null"
        @update:open="(open: boolean) => !open && emit('close')"
    >
        <DialogContent
            class="flex max-h-[92vh] flex-col gap-0 overflow-hidden rounded-[22px] p-0 sm:max-w-[760px]"
            data-testid="sku-edit-dialog"
        >
            <DialogHeader class="px-5 pt-4 pb-3 text-left">
                <div class="flex flex-wrap items-center gap-2 pr-10">
                    <div class="mr-auto min-w-0">
                        <DialogTitle class="text-[17px]">Edit SKU</DialogTitle>
                        <DialogDescription
                            >{{
                                sku?.item.brandName || sku?.item.genericName
                            }}
                            · {{ sku?.skuCode }}</DialogDescription
                        >
                    </div>
                    <Button
                        v-if="sku"
                        type="button"
                        variant="outline"
                        class="h-11 rounded-full text-[13px] lg:h-8"
                        @click="emit('label', sku)"
                        >Barcode label</Button
                    >
                </div>
            </DialogHeader>
            <div
                v-if="sku"
                class="grid min-h-0 flex-1 gap-4 overflow-y-auto px-5 pb-4"
            >
                <form
                    id="sku-edit-form"
                    class="grid gap-4"
                    data-testid="sku-edit-panel"
                    @submit.prevent="submit(sku)"
                >
                    <fieldset class="grid gap-3 sm:grid-cols-3">
                        <legend class="mb-2 text-sm font-bold">
                            Name and barcode
                        </legend>
                        <label :class="lbl"
                            ><span>Generic name</span>
                            <input
                                v-model="form.generic_name"
                                :class="box"
                                maxlength="300"
                                required
                            />
                            <InputError :message="errorFor('generic_name')" />
                        </label>
                        <label :class="lbl"
                            ><span>Brand name (optional)</span>
                            <input
                                v-model="form.brand_name"
                                :class="box"
                                maxlength="300"
                            />
                            <InputError :message="errorFor('brand_name')" />
                        </label>
                        <label :class="lbl"
                            ><span>Barcode (optional)</span>
                            <input
                                v-model="form.barcode"
                                :class="box"
                                maxlength="100"
                            />
                            <InputError :message="errorFor('barcode')" />
                        </label>
                    </fieldset>
                    <fieldset class="grid gap-3 sm:grid-cols-3">
                        <legend class="mb-2 text-sm font-bold">Storage</legend>
                        <div :class="lbl">
                            <span>Storage</span>
                            <OperationalSelect
                                v-model="form.storage_type"
                                label="Storage"
                                :options="storageOptions(sku.storageType)"
                                trigger-class="h-11 w-full rounded-[10px] border-0 !border-[1px] border-solid border-[#8a8a93] !bg-card px-2.5 text-[13px] font-normal text-foreground shadow-none data-[size=default]:h-11 lg:h-[36px] lg:data-[size=default]:h-[36px] dark:border-white/25"
                            />
                            <InputError :message="errorFor('storage_type')" />
                        </div>
                        <label :class="lbl"
                            ><span>Lowest °C (optional)</span>
                            <input
                                v-model="form.minimum_temperature"
                                :class="box"
                                inputmode="decimal"
                            />
                            <InputError
                                :message="errorFor('minimum_temperature')"
                            />
                        </label>
                        <label :class="lbl"
                            ><span>Highest °C (optional)</span>
                            <input
                                v-model="form.maximum_temperature"
                                :class="box"
                                inputmode="decimal"
                            />
                            <InputError
                                :message="errorFor('maximum_temperature')"
                            />
                        </label>
                        <div class="flex flex-wrap gap-2 sm:col-span-3">
                            <button
                                v-for="item in handling"
                                :key="item.key"
                                type="button"
                                :aria-pressed="form[item.key]"
                                :class="[
                                    chip,
                                    form[item.key]
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card text-foreground hover:bg-muted',
                                ]"
                                @click="form[item.key] = !form[item.key]"
                            >
                                {{ form[item.key] ? '✓ ' : '' }}{{ item.label }}
                            </button>
                        </div>
                    </fieldset>
                    <fieldset
                        v-if="tracksExpiry(sku)"
                        class="grid gap-3 sm:grid-cols-3"
                        data-testid="expiry-alert"
                    >
                        <legend class="mb-2 text-sm font-bold">
                            Expiry alert
                        </legend>
                        <label :class="lbl"
                            ><span>Alert before expiry (days)</span>
                            <input
                                v-model="form.expiry_alert_days"
                                type="number"
                                min="7"
                                max="365"
                                step="1"
                                inputmode="numeric"
                                placeholder="90"
                                :class="box"
                                aria-describedby="expiry-alert-help"
                            />
                            <InputError
                                :message="errorFor('expiry_alert_days')"
                            />
                        </label>
                        <p
                            id="expiry-alert-help"
                            class="self-end pb-2 text-xs text-muted-foreground sm:col-span-2"
                        >
                            Low stock and expiry lists a batch this many days
                            before its expiry date. Leave empty for 90 days.
                        </p>
                    </fieldset>
                    <fieldset>
                        <legend class="mb-2 text-sm font-bold">
                            Code and units
                        </legend>
                        <p
                            v-if="sku.unitsLocked"
                            class="-mt-1 mb-2 text-xs text-muted-foreground"
                            data-testid="units-locked"
                        >
                            {{ unitsLockedHelp }}
                        </p>
                        <template v-if="!sku.unitsLocked">
                            <div class="grid gap-3 sm:grid-cols-4">
                                <label :class="lbl"
                                    ><span>SKU code</span>
                                    <input
                                        v-model="form.sku_code"
                                        :class="box"
                                        maxlength="64"
                                        required
                                    />
                                    <InputError
                                        :message="errorFor('sku_code')"
                                    />
                                </label>
                                <label :class="lbl"
                                    ><span>Stock unit</span>
                                    <input
                                        v-model="form.stock_unit"
                                        :class="box"
                                        maxlength="100"
                                        required
                                    />
                                    <InputError
                                        :message="errorFor('stock_unit')"
                                    />
                                </label>
                                <label :class="lbl"
                                    ><span>Dispensing unit</span>
                                    <input
                                        v-model="form.dispensing_unit"
                                        :class="box"
                                        maxlength="100"
                                        required
                                    />
                                    <InputError
                                        :message="errorFor('dispensing_unit')"
                                    />
                                </label>
                                <label :class="lbl"
                                    ><span>Unit conversion</span>
                                    <input
                                        v-model="form.unit_conversion"
                                        :class="box"
                                        inputmode="decimal"
                                        required
                                    />
                                    <InputError
                                        :message="errorFor('unit_conversion')"
                                    />
                                </label>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-x-6">
                                <label
                                    class="flex min-h-11 items-center gap-2 text-[13px]"
                                    ><input
                                        v-model="form.batch_tracking_required"
                                        type="checkbox"
                                        class="size-5"
                                    />Batch tracking</label
                                >
                                <label
                                    class="flex min-h-11 items-center gap-2 text-[13px]"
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
                            class="grid grid-cols-2 gap-2 sm:grid-cols-3"
                        >
                            <div
                                v-for="[label, value] in lockedRows(sku)"
                                :key="label"
                                class="min-w-0 rounded-xl bg-muted px-3 py-2"
                            >
                                <dt
                                    class="flex items-center gap-1 text-xs text-muted-foreground"
                                >
                                    <Lock
                                        class="size-3 shrink-0"
                                        aria-hidden="true"
                                    />{{ label }}
                                </dt>
                                <dd
                                    class="text-[13px] font-semibold break-words"
                                >
                                    {{ value }}
                                </dd>
                            </div>
                        </dl>
                    </fieldset>
                    <fieldset>
                        <legend class="mb-1 text-sm font-bold">
                            Legacy pack fields
                        </legend>
                        <p class="mb-2 text-xs text-muted-foreground">
                            Kept from before verified stock units. Supplier pack
                            sizes and prices belong on Pack sizes.
                        </p>
                        <p
                            v-if="sku.legacyHidden"
                            class="text-[13px]"
                            data-testid="legacy-hidden"
                        >
                            Hidden while a pack check is waiting.
                        </p>
                        <div
                            v-else-if="!sku.unitsLocked"
                            class="grid gap-3 sm:grid-cols-4"
                        >
                            <label :class="lbl"
                                ><span>Pack size</span>
                                <input
                                    v-model="form.pack_size"
                                    :class="box"
                                    inputmode="decimal"
                                />
                                <InputError :message="errorFor('pack_size')" />
                            </label>
                            <label :class="lbl"
                                ><span>Purchase unit</span>
                                <input
                                    v-model="form.purchase_unit"
                                    :class="box"
                                    maxlength="100"
                                />
                                <InputError
                                    :message="errorFor('purchase_unit')"
                                />
                            </label>
                        </div>
                        <dl
                            v-else
                            class="grid grid-cols-2 gap-2 sm:grid-cols-3"
                        >
                            <div
                                v-for="[label, value] in legacyRows(sku)"
                                :key="label"
                                class="min-w-0 rounded-xl bg-muted px-3 py-2"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    {{ label }}
                                </dt>
                                <dd
                                    class="text-[13px] font-semibold break-words"
                                >
                                    {{ value }}
                                </dd>
                            </div>
                        </dl>
                    </fieldset>
                    <fieldset class="grid gap-3 sm:grid-cols-2">
                        <legend class="mb-2 text-sm font-bold">Status</legend>
                        <div class="flex items-start gap-2.5">
                            <Switch
                                v-model="form.sku_active"
                                label="SKU active"
                                hide-word
                            />
                            <p class="text-xs text-muted-foreground">
                                <b class="block text-[13px] text-foreground"
                                    >SKU active</b
                                >{{ skuActiveHelp }}
                            </p>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <Switch
                                v-model="form.item_active"
                                label="Item active"
                                hide-word
                            />
                            <p class="text-xs text-muted-foreground">
                                <b class="block text-[13px] text-foreground"
                                    >Item active</b
                                >{{ itemActiveHelp }}
                            </p>
                        </div>
                        <InputError
                            class="sm:col-span-2"
                            :message="
                                errorFor('sku_active') ||
                                errorFor('item_active')
                            "
                        />
                    </fieldset>
                </form>
                <!-- STK-52: saves on its own (never with Save), so it sits outside the SKU form. -->
                <div class="rounded-xl border border-border p-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="mr-auto text-[13px]">
                            <b>Pack conversion</b
                            ><span class="ml-1 text-muted-foreground"
                                >· {{ packText }}</span
                            >
                        </p>
                        <button
                            type="button"
                            :class="[
                                chip,
                                'border-primary/35 bg-card text-primary hover:bg-primary/10',
                            ]"
                            :aria-expanded="packOpen"
                            data-testid="sku-pack-toggle"
                            @click="packOpen = !packOpen"
                        >
                            {{
                                packOpen
                                    ? 'Hide'
                                    : sku.packConversion.waiting
                                      ? 'See'
                                      : 'Change'
                            }}
                        </button>
                    </div>
                    <div
                        v-if="packOpen"
                        class="mt-3 border-t border-border pt-3"
                    >
                        <PackConversionBlock
                            :sku-public-id="sku.publicId"
                            :item-name="sku.item.genericName"
                            :block="sku.packConversion"
                            :filters="filters"
                            :from="from"
                            @changed="emit('saved')"
                        />
                    </div>
                </div>
            </div>
            <div v-if="sku" class="border-t border-border px-5 py-3">
                <InputError
                    class="mb-2"
                    :message="
                        errorFor('expected_lock_version') ||
                        errorFor('sku') ||
                        errorFor('item') ||
                        errorFor('inventory_item')
                    "
                />
                <div class="flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="h-11 rounded-full px-8 lg:h-10"
                        @click="emit('close')"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="sku-edit-form"
                        class="h-11 flex-1 rounded-full lg:h-10"
                        :disabled="form.processing"
                        >{{
                            form.processing ? 'Saving…' : 'Save changes'
                        }}</Button
                    >
                </div>
            </div>
        </DialogContent>
    </Dialog>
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
</template>
