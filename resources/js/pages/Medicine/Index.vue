<script setup lang="ts">
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Ellipsis } from '@lucide/vue';
import { computed, onMounted, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import CatalogueAddMenu from '@/components/catalogue/CatalogueAddMenu.vue';
import CatalogueFormSectionHeading from '@/components/catalogue/CatalogueFormSectionHeading.vue';
import CatalogueOptionPicker from '@/components/catalogue/CatalogueOptionPicker.vue';
import InventorySkuPicker from '@/components/catalogue/InventorySkuPicker.vue';
import LocationPicker from '@/components/catalogue/LocationPicker.vue';
import PanelPricesReadOnly from '@/components/catalogue/PanelPricesReadOnly.vue';
import type { PanelPriceLine } from '@/components/catalogue/PanelPricesReadOnly.vue';
import PanelPriceValue from '@/components/catalogue/PanelPriceValue.vue';
import PrescribingOptionsCard from '@/components/catalogue/PrescribingOptionsCard.vue';
import type { PrescribingOptionList } from '@/components/catalogue/PrescribingOptionsCard.vue';
import SupplierPicker from '@/components/catalogue/SupplierPicker.vue';
import InputError from '@/components/InputError.vue';
import BarcodeLabelDialog from '@/components/inventory/BarcodeLabelDialog.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import StockMovementDialog from '@/components/inventory/StockMovementDialog.vue';
import type { MovementTarget } from '@/components/inventory/StockMovementDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { JsonRequestError, requestJson } from '@/lib/json-client';
import { rmToSen } from '@/lib/money';
import { trimQuantity } from '@/lib/supplier-terms';

type MedicineRow = {
    publicId: string;
    code: string;
    displayName: string;
    strengthText: string | null;
    dosageForm: string | null;
    orderUnit: string;
    isActive: boolean;
    isControlled: boolean;
    allergyGroups: string[];
    allergyAliases: string[];
    genericName?: string | null;
    category?: string | null;
    groupName?: string | null;
    defaultDosageAmount?: string | null;
    defaultDosageUnit?: string | null;
    defaultInstruction?: string | null;
    defaultPrecaution?: string | null;
    defaultFrequency?: string | null;
    defaultDuration?: string | null;
    defaultIndication?: string | null;
    usualQuantity?: string | null;
    selfPayAmountRm: string | null;
    panelDefaultAmountRm: string | null;
    stock?: {
        skuCode: string;
        unit: string;
        pack?: string | null;
        batches: {
            batch: string;
            expiry: string;
            held: boolean;
            quantity: number;
        }[];
        averageCostMilliSen?: number | null;
    } | null;
};

type SetupOptions = {
    canManageInventory: boolean;
    canManageSupplier: boolean;
    canPublishPrices: boolean;
    canManagePrices: boolean;
    canReceiveStock: boolean;
    activeBranchId: number | null;
    branches: { id: number; name: string }[];
    locations: {
        publicId: string;
        name: string;
        branchId: number | null;
        type: string;
    }[];
    suppliers: { publicId: string; code: string; name: string }[];
    panels: { id: number; name: string }[];
};

const props = defineProps<{
    prescribingOptions?: PrescribingOptionList[] | null;
    counts: {
        all: number;
        active: number;
        inactive: number;
        controlled: number;
    };
    medicines: {
        data: MedicineRow[];
        total: number;
        currentPage: number;
        lastPage: number;
    };
    filters: { search: string; status: string };
    setup: SetupOptions;
}>();

// Owner, 21 Dec 2026 (card A): the Masterlist lives on the medicine's SKU card (Barcode label, Edit SKU), and Movement
// opens the same pop-up as the Stock list, for this branch.
const shared = usePage();
const heldPermissions = computed<string[]>(
    () =>
        (shared.props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? [],
);
const activeBranch = computed(
    () =>
        (
            shared.props.branchContext as {
                active?: { id: number; name: string } | null;
            } | null
        )?.active ?? null,
);
const movement = ref<MovementTarget | null>(null);
// Prototype parity (24 Dec 2026): expiry as a month chip; red within 3 months, amber within 6, else green.
const expiryMonth = (iso: string) =>
    new Date(`${iso}T00:00:00`).toLocaleDateString('en-GB', {
        month: 'short',
        year: 'numeric',
    });
const expiryChip = (iso: string) => {
    const days =
        (new Date(`${iso}T00:00:00`).getTime() - Date.now()) / 86400000;

    return days <= 90
        ? 'bg-[#fdecec] text-[#c7141f] dark:bg-red-500/15 dark:text-red-300'
        : days <= 180
          ? 'bg-[#fff4dc] text-[#8a5a00] dark:bg-[#8a5a00]/30 dark:text-[#ffc46b]'
          : 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300';
};
const labelFor = ref<{ skuCode: string; name: string } | null>(null);

const search = ref(props.filters.search);
const status = ref(props.filters.status);
const statusOptions = [
    { value: '', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
];

const onHand = (row: MedicineRow) =>
    (row.stock?.batches ?? []).reduce((sum, batch) => sum + batch.quantity, 0);
// Run test (owner, 21 Dec 2026): the prototype's "Average cost per tablet" and "Margin on Self-pay" tiles (cost viewers only).
const averageCostRm = (row: MedicineRow) => {
    const milli = row.stock?.averageCostMilliSen;

    return milli === null || milli === undefined
        ? null
        : (milli / 100000).toFixed(milli < 1000 ? 4 : 2);
};
const marginPercent = (row: MedicineRow) => {
    const milli = row.stock?.averageCostMilliSen;
    const price = Number(row.selfPayAmountRm ?? 0);

    return milli === null || milli === undefined || !(price > 0)
        ? null
        : Math.round(((price - milli / 100000) / price) * 100);
};
const trimQty = (value: number) =>
    Number.isInteger(value) ? String(value) : value.toFixed(2);
// The prototype's second line: SKU count for a medicine; here its SKU's batches, else the Self-pay price.
const listLine = (row: MedicineRow) =>
    row.stock
        ? `${row.stock.batches.length} ${row.stock.batches.length === 1 ? 'batch' : 'batches'}`
        : row.selfPayAmountRm
          ? `RM ${row.selfPayAmountRm}`
          : (row.strengthText ?? row.orderUnit);
const facts = (row: MedicineRow) =>
    [
        { k: 'Generic name', v: row.genericName },
        { k: 'Strength', v: row.strengthText },
        { k: 'Dosage form', v: row.dosageForm },
        { k: 'Order unit', v: row.orderUnit },
        { k: 'Group', v: row.groupName },
        { k: 'Indication', v: row.defaultIndication },
        {
            k: 'Usual dose',
            v: [
                row.defaultDosageAmount
                    ? trimQuantity(row.defaultDosageAmount)
                    : null,
                row.defaultDosageUnit,
            ]
                .filter(Boolean)
                .join(' '),
        },
        { k: 'Frequency', v: row.defaultFrequency },
        { k: 'Duration', v: row.defaultDuration },
        {
            k: 'Usual quantity',
            v: row.usualQuantity ? trimQuantity(row.usualQuantity) : null,
        },
        { k: 'Instruction', v: row.defaultInstruction },
        { k: 'Precaution', v: row.defaultPrecaution },
    ].map((fact) => ({ k: fact.k, v: fact.v || '—' }));

const visit = (overrides: Record<string, string | number> = {}) => {
    router.get(
        '/medicines',
        {
            search: search.value || undefined,
            status: status.value || undefined,
            ...overrides,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

// Clean Look: choosing a row shows it in the side panel (wide screens); edits still use the existing dialogs.
const selectedId = ref<string | null>(
    typeof window === 'undefined'
        ? null
        : new URLSearchParams(window.location.search).get('selected'),
);
const selected = computed(
    () =>
        props.medicines.data.find((row) => row.publicId === selectedId.value) ??
        props.medicines.data[0] ??
        null,
);
const dialogOpen = ref(false);
// Arriving from the other tab's Add menu (`?add=1`): open the add dialog once and take the marker out of the address.
onMounted(() => {
    const url = new URL(window.location.href);

    if (url.searchParams.get('add') === '1') {
        url.searchParams.delete('add');
        window.history.replaceState(window.history.state, '', url.toString());
        openCreate();
    }
});
const editing = ref<MedicineRow | null>(null);
const editingSkuLabel = ref('');
const editLoading = ref(false);
const editLoadError = ref('');
const form = useForm({
    code: '',
    display_name: '',
    strength_text: '',
    dosage_form: '',
    order_unit: '',
    generic_name: '',
    category: '',
    group_name: '',
    default_dosage_amount: '',
    default_dosage_unit: '',
    default_instruction: '',
    default_precaution: '',
    default_frequency: '',
    default_duration: '',
    default_indication: '',
    usual_quantity: '',
    route: '',
    manufacturer: '',
    mal_number: '',
    inventory_sku_public_id: '',
    expected_branch_id: props.setup.activeBranchId
        ? String(props.setup.activeBranchId)
        : '',
    sku: {
        sku_code: '',
        barcode: '',
        pack_size: '1',
        purchase_unit: '',
        stock_unit: '',
        dispensing_unit: '',
        unit_conversion: '1',
        storage_type: 'ambient',
        batch_tracking_required: true,
        expiry_tracking_required: true,
    },
    prices: {
        self_pay_rm: '',
        panel_default_rm: '',
        panel_overrides: [] as { panel_id: string; amount_rm: string }[],
    },
    batch: { batch_number: '', expiry_date: '' },
    supplier_public_id: '',
    opening_stock: [] as {
        branch_id: string;
        location_public_id: string;
        quantity: string;
        unit_cost_rm: string;
    }[],
});

// Panel prices of the item being edited: read-only, loaded with its setup details (owner decision 27).
const panelPriceLines = ref<PanelPriceLine[]>([]);
const openCreate = () => {
    panelPriceLines.value = [];
    editing.value = null;
    editingSkuLabel.value = '';
    editLoadError.value = '';
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.setup.activeBranchId
        ? String(props.setup.activeBranchId)
        : '';
    form.sku.stock_unit = 'tablet';
    form.sku.purchase_unit = 'box';
    form.sku.pack_size = '100';
    newOpen.value = true;
};
// Run test (owner, 21 Dec 2026): adding is the prototype's short "New product or service" pop-up. The long form stays
// for Edit. The SKU takes the product code and units from the top part; batches, stock and controlled come after.
const newOpen = ref(false);
const optionList = (values: string[]) =>
    values.map((value) => ({ value, label: value }));
const dosageForms = optionList([
    'Tablet',
    'Capsule',
    'Syrup',
    'Gel',
    'Cream',
    'Injection',
    'Drops',
    'Inhaler',
]);
const stockUnits = optionList([
    'tablet',
    'capsule',
    'bottle',
    'tube',
    'vial',
    'sachet',
    'piece',
]);
const packUnits = optionList(['box', 'bottle', 'tube', 'pack']);
const routes = optionList([
    'Oral',
    'Topical',
    'Inhalation',
    'Injection',
    'Eye',
    'Ear',
    'Nasal',
    'Rectal',
]);
const dispensingUnits = optionList([
    'tablet',
    'capsule',
    'bottle',
    'tube',
    'vial',
    'sachet',
    'piece',
    'ml',
]);
const newErrors = computed(() =>
    Object.values(form.errors as Record<string, string>).filter(Boolean),
);
// The pop-up opens on the name box, not the Service pill.
const focusNewName = (event: Event) => {
    event.preventDefault();
    document.getElementById('new-name')?.focus();
};
const submitNew = () => {
    form.code = form.code.trim().toUpperCase();
    form.order_unit = form.sku.stock_unit;
    form.sku.sku_code = form.code;
    form.sku.dispensing_unit ||= form.sku.stock_unit;
    form.sku.unit_conversion = '1';
    submit();
};

const usualQuantityHelp = computed(
    () =>
        `Prefilled when a doctor orders this medicine, and counted in the order unit${form.order_unit ? ` (${form.order_unit})` : ''}. Up to 3 decimals. Leave empty for no prefill.`,
);
const openEdit = async (row: MedicineRow) => {
    editLoading.value = true;
    editLoadError.value = '';
    dialogOpen.value = true;
    editing.value = row;
    form.reset();
    form.clearErrors();

    try {
        const details = await requestJson<{
            medicine: Record<string, string>;
            sku: null | {
                public_id: string;
                sku_code: string;
                barcode: string;
                pack_size: string;
                purchase_unit: string;
                stock_unit: string;
                dispensing_unit: string;
                unit_conversion: string;
                storage_type: string;
                minimum_temperature: string | null;
                maximum_temperature: string | null;
                cold_chain_required: boolean;
                do_not_freeze: boolean;
                protect_from_light: boolean;
                batch_tracking_required: boolean;
                expiry_tracking_required: boolean;
                route: string;
                manufacturer: string;
                mal_number: string;
                generic_name: string;
            };
            panel_prices: PanelPriceLine[];
            prices: {
                self_pay_rm: string | null;
                panel_default_rm: string | null;
                panel_overrides: {
                    panel_id: string;
                    panel_name: string;
                    amount_rm: string;
                    version: number;
                }[];
            };
        }>(`/medicines/${row.publicId}/setup`);
        Object.assign(form, details.medicine);
        form.prices.self_pay_rm = details.prices.self_pay_rm ?? '';
        form.prices.panel_default_rm = details.prices.panel_default_rm ?? '';
        panelPriceLines.value = details.panel_prices ?? [];
        form.prices.panel_overrides = details.prices.panel_overrides.map(
            ({ panel_id, amount_rm }) => ({ panel_id, amount_rm }),
        );

        if (details.sku) {
            Object.assign(form.sku, details.sku);
            form.inventory_sku_public_id = details.sku.public_id;
            form.route = details.sku.route;
            form.manufacturer = details.sku.manufacturer;
            form.mal_number = details.sku.mal_number;
            editingSkuLabel.value = `${details.sku.sku_code} · ${details.sku.generic_name}`;
        } else {
            editingSkuLabel.value = '';
        }

        form.expected_branch_id = props.setup.activeBranchId
            ? String(props.setup.activeBranchId)
            : '';
    } catch (error) {
        editLoadError.value =
            error instanceof JsonRequestError
                ? 'Medicine setup details could not be loaded. Refresh the page and try again.'
                : 'Medicine setup details could not be loaded. Check your connection and try again.';
    } finally {
        editLoading.value = false;
    }
};
const formError = (key: string) => form.errors[key as keyof typeof form.errors];
const addStockLocation = () => {
    const branchId = props.setup.activeBranchId;

    if (!branchId) {
        return;
    }

    const defaultLocation = props.setup.locations.find(
        (option) => option.branchId === branchId,
    );
    const location =
        defaultLocation &&
        form.opening_stock.some(
            (row) => row.location_public_id === defaultLocation.publicId,
        )
            ? undefined
            : defaultLocation;
    form.opening_stock.push({
        branch_id: String(branchId),
        location_public_id: location?.publicId ?? '',
        quantity: '',
        unit_cost_rm: '',
    });
};
const removeStockLocation = (index: number) => {
    form.opening_stock.splice(index, 1);

    if (form.opening_stock.length === 0) {
        form.batch = { batch_number: '', expiry_date: '' };
        form.supplier_public_id = '';
    }
};
const submit = () => {
    form.transform((data) => ({
        ...data,
        expected_branch_id: data.expected_branch_id || null,
        ...(props.setup.canManageInventory ? { sku: data.sku } : {}),
        ...(props.setup.canPublishPrices
            ? {
                  prices: {
                      self_pay_sen: rmToSen(data.prices.self_pay_rm),
                  },
              }
            : {}),
        ...(props.setup.canReceiveStock
            ? {
                  opening_stock: data.opening_stock.map((row) => ({
                      branch_id: row.branch_id,
                      location_public_id: row.location_public_id,
                      quantity: row.quantity,
                      unit_cost_sen: rmToSen(row.unit_cost_rm),
                  })),
              }
            : {}),
    }));

    if (editing.value) {
        form.patch(`/medicines/${editing.value.publicId}`, {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
                form.transform((data) => data);
            },
        });
    } else {
        form.post('/medicines', {
            preserveScroll: true,
            onSuccess: () => {
                const code = form.code;
                dialogOpen.value = false;
                newOpen.value = false;
                form.transform((data) => data);
                // Like the prototype: the list opens on the medicine just added.
                const created = (
                    shared as unknown as {
                        flash?: { selectedMedicine?: string };
                    }
                ).flash?.selectedMedicine;

                if (created) {
                    selectedId.value = created;
                    search.value = code;
                    visit({ search: code, page: 1 });
                }
            },
        });
    }
};

const pendingToggle = reactive<{ row: MedicineRow | null }>({ row: null });
const toggleBusy = ref(false);
const requestToggle = (row: MedicineRow) => {
    pendingToggle.row = row;
};
const confirmToggle = () => {
    const row = pendingToggle.row;

    if (!row) {
        return;
    }

    toggleBusy.value = true;
    router.post(
        `/medicines/${row.publicId}/${row.isActive ? 'deactivate' : 'activate'}`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                toggleBusy.value = false;
                pendingToggle.row = null;
            },
        },
    );
};
// DSP-3: the controlled-medicine flag, printed as a marker on the drug label.
const pendingControlled = reactive<{ row: MedicineRow | null }>({ row: null });
const controlledBusy = ref(false);
const confirmControlled = () => {
    const row = pendingControlled.row;

    if (!row) {
        return;
    }

    controlledBusy.value = true;
    router.post(
        `/medicines/${row.publicId}/controlled`,
        {
            is_controlled: !row.isControlled,
            expected_is_controlled: row.isControlled,
        },
        {
            preserveScroll: true,
            // A refusal (for example someone else changed it first) must be visible, not silent.
            onError: (errors: Record<string, string>) => {
                toast.error(
                    errors.is_controlled ??
                        'Could not change the controlled medicine mark. Reload and try again.',
                );
            },
            onFinish: () => {
                controlledBusy.value = false;
                pendingControlled.row = null;
            },
        },
    );
};
const controlledDescription = computed(() => {
    const row = pendingControlled.row;

    if (!row) {
        return '';
    }

    return row.isControlled
        ? 'Drug labels, including reprints, will no longer show "Ubat Terkawal/Controlled Medicine". The change is recorded.'
        : 'New drug labels will show "Ubat Terkawal/Controlled Medicine" below the label. The change is recorded.';
});
// DSP-1b: drug groups the Dispensary allergy warning matches against (one per line).
const groupsRow = ref<MedicineRow | null>(null);
const groupsText = ref('');
const groupsBusy = ref(false);
const groupsError = ref('');
const openGroups = (row: MedicineRow) => {
    groupsRow.value = row;
    groupsText.value = row.allergyGroups.join('\n');
    groupsError.value = '';
};
const saveGroups = () => {
    const row = groupsRow.value;

    if (!row) {
        return;
    }

    groupsBusy.value = true;
    router.post(
        `/medicines/${row.publicId}/allergy-groups`,
        {
            allergy_groups: groupsText.value
                .split('\n')
                .map((group) => group.trim())
                .filter((group) => group !== ''),
            expected_allergy_groups: row.allergyGroups,
        },
        {
            preserveScroll: true,
            onSuccess: () => (groupsRow.value = null),
            onError: (errors: Record<string, string>) => {
                const message =
                    errors.allergy_groups ??
                    'Could not save the drug groups. Reload and try again.';

                // DD-37: a list changed meanwhile closes, so the next attempt starts from the reloaded list.
                if (message.startsWith('This medicine changed.')) {
                    groupsRow.value = null;
                    toast.error(message);

                    return;
                }

                // Anything else (too short, too many): keep the dialog and what was typed.
                groupsError.value = message;
            },
            onFinish: () => (groupsBusy.value = false),
        },
    );
};
// DSP-1c: other names (brand names, common misspellings) the Dispensary allergy warning matches against.
const aliasesRow = ref<MedicineRow | null>(null);
const aliasesText = ref('');
const aliasesBusy = ref(false);
const aliasesError = ref('');
const openAliases = (row: MedicineRow) => {
    aliasesRow.value = row;
    aliasesText.value = row.allergyAliases.join('\n');
    aliasesError.value = '';
};
const saveAliases = () => {
    const row = aliasesRow.value;

    if (!row) {
        return;
    }

    aliasesBusy.value = true;
    router.post(
        `/medicines/${row.publicId}/allergy-aliases`,
        {
            allergy_aliases: aliasesText.value
                .split('\n')
                .map((alias) => alias.trim())
                .filter((alias) => alias !== ''),
            expected_allergy_aliases: row.allergyAliases,
        },
        {
            preserveScroll: true,
            onSuccess: () => (aliasesRow.value = null),
            onError: (errors: Record<string, string>) => {
                const message =
                    errors.allergy_aliases ??
                    'Could not save the other names. Reload and try again.';

                // A list changed meanwhile: close, so the next attempt starts from the reloaded list.
                if (message.startsWith('This medicine changed.')) {
                    aliasesRow.value = null;
                    toast.error(message);

                    return;
                }

                // Anything else (too short, too many): keep the dialog and what was typed.
                aliasesError.value = message;
            },
            onFinish: () => (aliasesBusy.value = false),
        },
    );
};
</script>

<template>
    <PageFrame width="wide">
        <PageHeader class="text-base" title="Product & service" hide-branch>
        </PageHeader>

        <!-- Owner, 18 Dec 2026 (prototype parity): Product & service is the prototype's list on the left and the chosen
             product on the right (product card, its SKU's batches, details). -->
        <!-- Owner, 28 Dec 2026 (card A): from 1024px the page itself does not scroll; the list scrolls inside its card. -->
        <div
            class="grid min-w-0 gap-4 lg:h-[calc(100dvh-7.375rem)] lg:min-h-[480px] lg:grid-cols-[340px_minmax(0,1fr)] lg:grid-rows-[minmax(0,1fr)]"
        >
            <section
                class="grid min-w-0 content-start gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04] lg:flex lg:min-h-0 lg:flex-col"
                aria-label="Medicines"
                data-testid="medicine-list"
            >
                <form class="grid gap-1" @submit.prevent="visit()">
                    <Label for="medicine-search" class="sr-only">Search</Label>
                    <Input
                        id="medicine-search"
                        v-model="search"
                        placeholder="Search name or code"
                        autocomplete="off"
                    />
                </form>
                <!-- Owner, 21 Dec 2026: Medicine and Service are tabs inside the list, where the prototype has them. -->
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <InventoryHubTabs hub="setup" current="medicine" />
                    <div
                        class="relative flex w-fit rounded-full bg-muted p-[3px]"
                        role="group"
                        aria-label="Status"
                    >
                        <SlidingPill />
                        <button
                            v-for="option in statusOptions"
                            :key="option.value"
                            type="button"
                            class="relative z-10 rounded-full px-3 py-1 text-xs font-semibold"
                            :class="
                                status === option.value
                                    ? 'text-foreground'
                                    : 'text-muted-foreground'
                            "
                            :aria-pressed="status === option.value"
                            @click="
                                status = option.value;
                                visit();
                            "
                        >
                            {{ option.label }}
                        </button>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs text-muted-foreground tabular-nums">
                        {{ medicines.total }} of {{ counts.all }} medicines ·
                        {{ counts.controlled }} controlled
                    </p>
                    <CatalogueAddMenu current="medicine" @add="openCreate" />
                </div>

                <section
                    class="grid gap-3 lg:hidden"
                    aria-label="Medicine catalogue"
                >
                    <EmptyState
                        v-if="medicines.data.length === 0"
                        title="No medicines match this filter."
                        description="Change the search or status, or add a medicine."
                    />
                    <article
                        v-for="row in medicines.data"
                        :key="row.publicId"
                        class="grid min-w-0 gap-3 rounded-[14px] bg-card p-4 shadow-card"
                        data-testid="medicine-card"
                    >
                        <div
                            class="flex min-w-0 items-start justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <h2 class="text-sm font-medium break-words">
                                    {{ row.displayName }}
                                </h2>
                                <p
                                    class="text-xs break-words text-muted-foreground tabular-nums"
                                >
                                    {{ row.code }}
                                </p>
                            </div>
                            <div
                                class="flex shrink-0 flex-wrap justify-end gap-1"
                            >
                                <StatusBadge
                                    :status="
                                        row.isActive ? 'active' : 'inactive'
                                    "
                                    :tone="row.isActive ? 'success' : 'neutral'"
                                />
                                <Badge
                                    v-if="row.isControlled"
                                    variant="outline"
                                    class="border-border bg-card text-foreground"
                                    >Controlled</Badge
                                >
                            </div>
                        </div>
                        <p class="text-xs break-words text-muted-foreground">
                            {{
                                [
                                    row.strengthText,
                                    row.dosageForm,
                                    row.orderUnit,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </p>
                        <p
                            v-if="row.allergyGroups.length"
                            data-testid="allergy-groups"
                            class="text-xs break-words text-muted-foreground"
                        >
                            Drug groups:
                            {{ row.allergyGroups.slice(0, 3).join(', ')
                            }}<template v-if="row.allergyGroups.length > 3">
                                +{{
                                    row.allergyGroups.length - 3
                                }}
                                more</template
                            >
                        </p>
                        <p
                            v-if="row.allergyAliases.length"
                            data-testid="allergy-aliases"
                            class="text-xs break-words text-muted-foreground"
                        >
                            Other names:
                            {{ row.allergyAliases.slice(0, 3).join(', ')
                            }}<span
                                v-if="row.allergyAliases.length > 3"
                                class="whitespace-nowrap"
                            >
                                +{{ row.allergyAliases.length - 3 }} more</span
                            >
                        </p>
                        <dl
                            v-if="setup.canManagePrices"
                            class="grid grid-cols-2 gap-3 text-sm"
                        >
                            <div class="grid gap-0.5">
                                <dt class="text-muted-foreground">Self-pay</dt>
                                <dd class="font-medium tabular-nums">
                                    {{
                                        row.selfPayAmountRm
                                            ? `RM ${row.selfPayAmountRm}`
                                            : '—'
                                    }}
                                </dd>
                            </div>
                            <div class="grid gap-0.5">
                                <dt class="text-muted-foreground">
                                    Default Panel
                                </dt>
                                <dd class="font-medium tabular-nums">
                                    {{
                                        row.panelDefaultAmountRm
                                            ? `RM ${row.panelDefaultAmountRm}`
                                            : '—'
                                    }}
                                </dd>
                            </div>
                        </dl>
                        <StatusBadge
                            v-if="
                                setup.canManagePrices &&
                                !row.selfPayAmountRm &&
                                !row.panelDefaultAmountRm
                            "
                            status="no_price"
                            label="No price"
                            tone="warning"
                            class="justify-self-start"
                        />
                        <div class="flex items-center gap-2">
                            <Button
                                variant="outline"
                                class="min-h-11 flex-1"
                                :aria-label="`Edit ${row.displayName}`"
                                @click="openEdit(row)"
                                >Edit</Button
                            >
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        class="min-h-11 min-w-11"
                                        :aria-label="`More actions for ${row.displayName}`"
                                        data-action="medicine-row-menu"
                                    >
                                        <Ellipsis
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" class="w-56">
                                    <DropdownMenuItem
                                        class="min-h-11"
                                        @select="requestToggle(row)"
                                        >{{
                                            row.isActive
                                                ? 'Deactivate'
                                                : 'Activate'
                                        }}</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        class="min-h-11"
                                        :aria-label="`Drug groups for ${row.displayName}`"
                                        @select="openGroups(row)"
                                        >Drug groups</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        class="min-h-11"
                                        :aria-label="`Other names for ${row.displayName}`"
                                        @select="openAliases(row)"
                                        >Other names</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        class="min-h-11"
                                        @select="pendingControlled.row = row"
                                        >{{
                                            row.isControlled
                                                ? 'Unmark controlled'
                                                : 'Mark controlled'
                                        }}</DropdownMenuItem
                                    >
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </article>
                </section>

                <div
                    class="lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:overscroll-contain"
                >
                    <div class="hidden min-w-0 gap-0.5 lg:grid">
                        <EmptyState
                            v-if="medicines.data.length === 0"
                            title="No medicines match this filter."
                            description="Change the search or status, or add a medicine."
                        />
                        <button
                            v-for="row in medicines.data"
                            :key="row.publicId"
                            type="button"
                            class="flex min-w-0 items-center gap-2.5 rounded-[10px] px-2 py-2 text-left"
                            :class="
                                selected?.publicId === row.publicId
                                    ? 'bg-primary/[0.08]'
                                    : 'hover:bg-muted/50'
                            "
                            :aria-pressed="selected?.publicId === row.publicId"
                            data-testid="medicine-row"
                            @click="selectedId = row.publicId"
                        >
                            <span
                                class="w-[3px] self-stretch rounded-full"
                                :class="
                                    selected?.publicId === row.publicId
                                        ? 'bg-primary'
                                        : 'bg-transparent'
                                "
                                aria-hidden="true"
                            />
                            <span class="grid min-w-0 flex-1">
                                <span
                                    class="truncate text-[13.5px]"
                                    :class="
                                        selected?.publicId === row.publicId
                                            ? 'font-semibold'
                                            : ''
                                    "
                                    >{{ row.displayName }}</span
                                >
                                <span
                                    class="truncate text-xs text-muted-foreground tabular-nums"
                                    >{{ row.code }} · {{ listLine(row) }}</span
                                >
                            </span>
                            <span
                                v-if="!row.isActive"
                                class="rounded-full bg-muted px-2 py-0.5 text-xs font-semibold text-muted-foreground"
                                >Inactive</span
                            >
                            <span
                                v-else
                                class="rounded-full bg-[#e8f0fe] px-2 py-0.5 text-xs font-semibold text-[#1a4fa0] dark:bg-[#1a4fa0]/30 dark:text-[#9fc2ff]"
                                >Medicine</span
                            >
                        </button>
                    </div>
                </div>

                <CompactPagination
                    v-if="medicines.lastPage > 1"
                    :current-page="medicines.currentPage"
                    :last-page="medicines.lastPage"
                    :total="medicines.total"
                    @change="(page) => visit({ page })"
                />
            </section>

            <aside
                v-if="selected"
                class="grid min-w-0 gap-3 max-lg:hidden lg:content-start lg:overflow-y-auto lg:overscroll-contain xl:grid-cols-2"
                aria-label="Selected medicine"
                data-testid="medicine-panel"
            >
                <section
                    class="flex flex-wrap items-center gap-3 rounded-[18px] bg-info-wash p-3.5 shadow-card ring-1 ring-foreground/[0.04] xl:col-span-2"
                    data-testid="medicine-hero"
                >
                    <div class="grid min-w-[200px] flex-1 gap-0.5">
                        <p
                            class="flex flex-wrap items-center gap-1.5 text-xs font-semibold text-primary"
                        >
                            {{
                                [selected.category, selected.dosageForm]
                                    .filter(Boolean)
                                    .join(' · ') || 'Medicine'
                            }}
                            <Badge
                                v-if="selected.isControlled"
                                variant="outline"
                                class="border-border bg-card text-foreground"
                                data-testid="controlled-badge"
                                >Controlled</Badge
                            >
                            <StatusBadge
                                v-if="!selected.isActive"
                                status="inactive"
                                tone="neutral"
                            />
                        </p>
                        <h2 class="text-[22px] font-bold break-words">
                            {{ selected.displayName }}
                        </h2>
                        <p class="text-[13px] text-muted-foreground">
                            Code {{ selected.code }} ·
                            {{
                                selected.stock?.pack ??
                                `stock unit ${selected.orderUnit}`
                            }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            data-action="toggle-controlled"
                            :aria-label="`${selected.isControlled ? 'Unmark' : 'Mark'} ${selected.displayName} as a controlled medicine`"
                            @click="pendingControlled.row = selected"
                            >{{
                                selected.isControlled
                                    ? 'Unmark controlled'
                                    : 'Mark controlled'
                            }}</Button
                        >
                        <Button
                            type="button"
                            size="sm"
                            :aria-label="`Edit ${selected.displayName}`"
                            @click="openEdit(selected)"
                            >Edit</Button
                        >
                    </div>
                    <div class="flex w-full flex-wrap gap-2 xl:flex-nowrap">
                        <div
                            v-if="setup.canManagePrices"
                            class="rounded-[14px] bg-card/80 px-2.5 py-2"
                        >
                            <p class="text-lg font-bold tabular-nums">
                                {{
                                    selected.selfPayAmountRm
                                        ? `RM ${selected.selfPayAmountRm}`
                                        : 'No price'
                                }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Self-pay ·
                                {{
                                    selected.panelDefaultAmountRm
                                        ? `Default Panel RM ${selected.panelDefaultAmountRm}`
                                        : 'no Panel price'
                                }}
                            </p>
                        </div>
                        <!-- Run test (owner, 21 Dec 2026): one stock tile, so the card has the prototype's four tiles. -->
                        <div
                            v-if="selected.stock"
                            class="rounded-[14px] bg-card/80 px-2.5 py-2"
                        >
                            <p class="text-lg font-bold tabular-nums">
                                {{ trimQty(onHand(selected)) }}
                                {{ selected.stock.unit }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                On hand here ·
                                {{ selected.stock.batches.length }}
                                {{
                                    selected.stock.batches.length === 1
                                        ? 'batch'
                                        : 'batches'
                                }}
                            </p>
                        </div>
                        <div
                            v-if="averageCostRm(selected) !== null"
                            class="rounded-[14px] bg-card/80 px-2.5 py-2"
                            data-testid="medicine-average-cost"
                        >
                            <p class="text-lg font-bold tabular-nums">
                                RM {{ averageCostRm(selected) }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Average cost per {{ selected.stock?.unit }}
                            </p>
                        </div>
                        <div
                            v-if="marginPercent(selected) !== null"
                            class="rounded-[14px] bg-card/80 px-2.5 py-2"
                            data-testid="medicine-margin"
                        >
                            <p class="text-lg font-bold tabular-nums">
                                {{ marginPercent(selected) }}%
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Margin on Self-pay
                            </p>
                        </div>
                    </div>
                </section>

                <div class="grid min-w-0 grid-cols-1 content-start gap-3">
                    <section
                        v-if="selected.stock"
                        class="grid content-start gap-2 rounded-[18px] bg-card p-3.5 shadow-card ring-1 ring-foreground/[0.04]"
                        aria-label="SKU and batches"
                        data-testid="medicine-skus"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h2 class="text-base font-bold">
                                    SKU {{ selected.stock.skuCode }}
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    Batches with stock at this branch, earliest
                                    expiry first.
                                </p>
                            </div>
                            <div class="flex shrink-0 gap-1.5">
                                <button
                                    type="button"
                                    class="inline-flex min-h-8 items-center rounded-full border border-primary/35 bg-card px-2 text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    data-testid="medicine-sku-label"
                                    @click="
                                        labelFor = {
                                            skuCode: selected.stock.skuCode,
                                            name: selected.displayName,
                                        }
                                    "
                                >
                                    Barcode label
                                </button>
                                <Link
                                    v-if="setup.canManageInventory"
                                    :href="`/inventory/skus?q=${encodeURIComponent(selected.stock.skuCode)}`"
                                    class="inline-flex min-h-8 items-center rounded-full border border-primary/35 bg-card px-2 text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    data-testid="medicine-sku-edit"
                                    >Edit SKU</Link
                                >
                            </div>
                        </div>
                        <div class="xl:max-h-[192px] xl:overflow-y-auto">
                            <table class="w-full text-[13px]">
                                <thead>
                                    <tr>
                                        <th
                                            class="px-1 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                        >
                                            Batch
                                        </th>
                                        <th
                                            class="px-1 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                        >
                                            Expiry
                                        </th>
                                        <th
                                            class="px-1 py-[9px] !text-right text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                        >
                                            On hand
                                        </th>
                                        <th
                                            class="px-1 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                        ></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="batch in selected.stock.batches"
                                        :key="batch.batch + batch.expiry"
                                        class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                                    >
                                        <td class="px-1 py-2 font-medium">
                                            {{ batch.batch }}
                                            <span
                                                v-if="batch.held"
                                                class="ml-1 rounded-full bg-[#fff4e5] px-2 py-0.5 text-xs font-semibold text-[#9a5b00] dark:bg-[#9a5b00]/30 dark:text-[#ffc46b]"
                                                >On hold</span
                                            >
                                        </td>
                                        <td class="px-1 py-2">
                                            <span
                                                class="rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                                                :class="
                                                    expiryChip(batch.expiry)
                                                "
                                                >{{
                                                    expiryMonth(batch.expiry)
                                                }}</span
                                            >
                                        </td>
                                        <td
                                            class="px-1 py-2 text-right tabular-nums"
                                        >
                                            {{ trimQty(batch.quantity) }}
                                            {{ selected.stock.unit }}
                                        </td>
                                        <td class="px-1 py-2 text-right">
                                            <button
                                                type="button"
                                                class="inline-flex min-h-8 items-center rounded-full border border-primary/35 bg-card px-2 text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                @click="
                                                    movement = {
                                                        code: selected.stock
                                                            .skuCode,
                                                        batch: batch.batch,
                                                    }
                                                "
                                            >
                                                Movement
                                            </button>
                                        </td>
                                    </tr>
                                    <tr
                                        v-if="
                                            selected.stock.batches.length === 0
                                        "
                                    >
                                        <td
                                            colspan="4"
                                            class="py-3 text-muted-foreground"
                                        >
                                            No stock at this branch.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                    <PrescribingOptionsCard
                        v-if="prescribingOptions"
                        :lists="prescribingOptions"
                    />
                </div>
                <div class="grid min-w-0 grid-cols-1 content-start gap-3">
                    <section
                        class="grid content-start gap-2 rounded-[18px] bg-card p-3.5 shadow-card ring-1 ring-foreground/[0.04]"
                        aria-labelledby="medicine-status-heading"
                        data-testid="medicine-status-allergy"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <h2
                                    id="medicine-status-heading"
                                    class="text-base font-bold"
                                >
                                    Status and allergy check
                                </h2>
                                <p class="text-xs text-muted-foreground">
                                    An inactive medicine cannot be put on a new
                                    treatment plan; its history stays. Drug
                                    groups and other names are used for the
                                    allergy warning at the Dispensary.
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full px-2.5 text-xs"
                                    @click="requestToggle(selected)"
                                    >{{
                                        selected.isActive
                                            ? 'Deactivate'
                                            : 'Activate'
                                    }}</Button
                                >
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full px-2.5 text-xs"
                                    data-action="edit-allergy-groups"
                                    @click="openGroups(selected)"
                                    >Drug groups</Button
                                >
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full px-2.5 text-xs"
                                    data-action="edit-allergy-aliases"
                                    @click="openAliases(selected)"
                                    >Other names</Button
                                >
                            </div>
                        </div>
                        <table class="w-full text-[13px]">
                            <thead>
                                <tr
                                    class="border-b text-left text-xs text-muted-foreground"
                                >
                                    <th class="py-2 font-medium">Status</th>
                                    <th class="py-2 font-medium">
                                        Drug groups
                                    </th>
                                    <th class="py-2 font-medium">
                                        Other names
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="py-2 font-semibold">
                                        {{
                                            selected.isActive
                                                ? 'Active'
                                                : 'Inactive'
                                        }}
                                    </td>
                                    <td class="py-2">
                                        {{
                                            selected.allergyGroups.join(', ') ||
                                            '—'
                                        }}
                                    </td>
                                    <td class="py-2">
                                        {{
                                            selected.allergyAliases.join(
                                                ', ',
                                            ) || '—'
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </section>
                    <section
                        class="grid gap-2 rounded-[18px] bg-card p-3.5 shadow-card ring-1 ring-foreground/[0.04]"
                        aria-label="Details"
                    >
                        <h2 class="text-base font-bold">Details</h2>
                        <dl class="grid gap-x-3 gap-y-2 sm:grid-cols-3">
                            <div
                                v-for="fact in facts(selected)"
                                :key="fact.k"
                                class="grid min-w-0 gap-0.5"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    {{ fact.k }}
                                </dt>
                                <dd class="text-[13.5px] break-words">
                                    {{ fact.v }}
                                </dd>
                            </div>
                        </dl>
                    </section>
                </div>
            </aside>
        </div>

        <Dialog v-model:open="dialogOpen">
            <!-- Owner, 22 Dec 2026 ("fix bagi sama mcm prototype"): the prototype's short "Edit product" pop-up: name and
                 code on top, then Form, units and stock, Medicine details, Dosage and instructions and Price, each a
                 grey card under its title. Every field the old form had is still here. -->
            <DialogContent
                class="max-h-[calc(100dvh-1rem)] gap-0 overflow-y-auto rounded-[22px] p-0 sm:max-w-[640px]"
                data-testid="medicine-edit-dialog"
            >
                <DialogHeader class="px-5 pt-4 pb-3">
                    <DialogTitle class="text-[19px] font-bold">{{
                        editing ? 'Edit product' : 'Add medicine'
                    }}</DialogTitle>
                    <DialogDescription class="text-xs">
                        {{
                            editing
                                ? editing.code
                                : 'Complete the sections below on this page. Inventory, prices and opening stock are linked to this medicine when you save.'
                        }}
                    </DialogDescription>
                </DialogHeader>
                <form
                    v-if="!editLoading"
                    class="grid min-w-0 gap-4 px-5 pb-0"
                    @submit.prevent="submit"
                >
                    <p
                        v-if="editLoadError"
                        class="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                        role="alert"
                    >
                        {{ editLoadError }}
                    </p>
                    <div
                        class="grid min-w-0 gap-3 rounded-[18px] bg-muted/60 p-3.5 md:grid-cols-[2fr_1fr]"
                    >
                        <label class="grid gap-1 text-xs">
                            <span>Name shown on bills and labels</span>
                            <Input
                                v-model="form.display_name"
                                autocomplete="off"
                                maxlength="500"
                            />
                            <InputError :message="form.errors.display_name" />
                        </label>
                        <label class="grid gap-1 text-xs">
                            <span>Code</span>
                            <Input
                                v-model="form.code"
                                autocomplete="off"
                                maxlength="64"
                            />
                            <InputError :message="form.errors.code" />
                        </label>
                    </div>

                    <section
                        v-if="setup.canManageInventory"
                        class="grid min-w-0 gap-2"
                    >
                        <h3 class="text-[15px] font-bold">
                            Form, units and stock
                        </h3>
                        <div
                            class="grid min-w-0 gap-3 rounded-[18px] bg-muted/60 p-3.5"
                        >
                            <p
                                v-if="editing && editingSkuLabel"
                                class="rounded-md bg-muted/40 p-3 text-sm text-muted-foreground"
                            >
                                Currently linked inventory SKU:
                                <span class="font-medium text-foreground">{{
                                    editingSkuLabel
                                }}</span
                                >. Existing stock history stays unchanged.
                            </p>
                            <InventorySkuPicker
                                v-if="!editing || !editingSkuLabel"
                                v-model="form.inventory_sku_public_id"
                                :error="form.errors.inventory_sku_public_id"
                            />
                            <div
                                v-if="editing || !form.inventory_sku_public_id"
                                class="grid gap-3 md:grid-cols-2"
                            >
                                <label class="grid gap-1 text-xs"
                                    ><span>SKU code</span
                                    ><Input
                                        v-model="form.sku.sku_code"
                                        placeholder="Defaults to catalogue code"
                                        maxlength="64" /><InputError
                                        :message="form.errors['sku.sku_code']"
                                /></label>
                                <label class="grid gap-1 text-xs"
                                    ><span>Barcode</span
                                    ><Input
                                        v-model="form.sku.barcode"
                                        maxlength="100" /><InputError
                                        :message="form.errors['sku.barcode']"
                                /></label>
                                <label class="grid gap-1 text-xs"
                                    ><span>Pack size</span
                                    ><Input
                                        v-model="form.sku.pack_size"
                                        type="number"
                                        min="0.001"
                                        step="0.001" /><InputError
                                        :message="form.errors['sku.pack_size']"
                                /></label>
                                <CatalogueOptionPicker
                                    v-model="form.sku.purchase_unit"
                                    type="order_unit"
                                    label="Purchase unit"
                                    :error="form.errors['sku.purchase_unit']"
                                />
                                <CatalogueOptionPicker
                                    v-model="form.sku.stock_unit"
                                    type="order_unit"
                                    label="Stock unit"
                                    :error="form.errors['sku.stock_unit']"
                                />
                                <CatalogueOptionPicker
                                    v-model="form.sku.dispensing_unit"
                                    type="order_unit"
                                    label="Dispensing unit"
                                    :error="form.errors['sku.dispensing_unit']"
                                />
                                <label class="grid gap-1 text-xs"
                                    ><span>Unit conversion</span
                                    ><Input
                                        v-model="form.sku.unit_conversion"
                                        type="number"
                                        min="0.001"
                                        step="0.001" /><InputError
                                        :message="
                                            form.errors['sku.unit_conversion']
                                        "
                                /></label>
                            </div>
                        </div>
                    </section>

                    <section class="grid min-w-0 gap-2">
                        <h3 class="text-[15px] font-bold">Medicine details</h3>
                        <div
                            class="grid min-w-0 gap-3 rounded-[18px] bg-muted/60 p-3.5"
                        >
                            <div class="grid gap-3 md:grid-cols-2">
                                <label class="grid gap-1 text-xs">
                                    <span>Generic name</span>
                                    <Input
                                        v-model="form.generic_name"
                                        autocomplete="off"
                                        maxlength="200"
                                    />
                                    <InputError
                                        :message="form.errors.generic_name"
                                    />
                                </label>
                                <CatalogueOptionPicker
                                    v-model="form.category"
                                    type="medicine_category"
                                    label="Category"
                                    :error="form.errors.category"
                                />
                                <CatalogueOptionPicker
                                    v-model="form.group_name"
                                    type="medicine_group"
                                    label="Group"
                                    :error="form.errors.group_name"
                                />
                                <label class="grid gap-1 text-xs">
                                    <span>Strength</span>
                                    <Input
                                        v-model="form.strength_text"
                                        autocomplete="off"
                                        maxlength="100"
                                    />
                                    <InputError
                                        :message="form.errors.strength_text"
                                    />
                                </label>
                                <CatalogueOptionPicker
                                    v-model="form.dosage_form"
                                    type="dosage_form"
                                    label="Dosage form"
                                    :error="form.errors.dosage_form"
                                />
                                <CatalogueOptionPicker
                                    v-model="form.order_unit"
                                    type="order_unit"
                                    label="Order / dispensing unit"
                                    :error="form.errors.order_unit"
                                />
                                <CatalogueOptionPicker
                                    v-model="form.route"
                                    type="route"
                                    label="Route"
                                    :error="form.errors.route"
                                />
                                <CatalogueOptionPicker
                                    v-model="form.manufacturer"
                                    type="manufacturer"
                                    label="Manufacturer"
                                    :error="form.errors.manufacturer"
                                />
                                <label class="grid gap-1 text-xs">
                                    <span>MAL number</span>
                                    <Input
                                        v-model="form.mal_number"
                                        autocomplete="off"
                                        maxlength="100"
                                    />
                                    <InputError
                                        :message="form.errors.mal_number"
                                    />
                                </label>
                            </div>
                        </div>
                    </section>

                    <section class="grid min-w-0 gap-2">
                        <h3 class="text-[15px] font-bold">
                            Dosage and instructions
                        </h3>
                        <div
                            class="grid min-w-0 gap-3 rounded-[18px] bg-muted/60 p-3.5"
                        >
                            <div class="grid gap-3 md:grid-cols-2">
                                <label class="grid gap-1 text-xs"
                                    ><span>Default dose amount</span
                                    ><Input
                                        v-model="form.default_dosage_amount"
                                        type="number"
                                        min="0"
                                        step="0.001" /><InputError
                                        :message="
                                            form.errors.default_dosage_amount
                                        "
                                /></label>
                                <CatalogueOptionPicker
                                    v-model="form.default_dosage_unit"
                                    type="dosage_unit"
                                    label="Dose unit"
                                    :error="form.errors.default_dosage_unit"
                                />
                                <CatalogueOptionPicker
                                    v-model="form.default_instruction"
                                    type="instruction"
                                    label="Instruction"
                                    :error="form.errors.default_instruction"
                                />
                                <CatalogueOptionPicker
                                    v-model="form.default_precaution"
                                    type="precaution"
                                    label="Precaution"
                                    :error="form.errors.default_precaution"
                                />
                                <CatalogueOptionPicker
                                    v-model="form.default_frequency"
                                    type="frequency"
                                    label="Frequency"
                                    :error="form.errors.default_frequency"
                                />
                                <CatalogueOptionPicker
                                    v-model="form.default_duration"
                                    type="duration"
                                    label="Duration"
                                    :error="form.errors.default_duration"
                                />
                                <CatalogueOptionPicker
                                    v-model="form.default_indication"
                                    type="indication"
                                    label="Indication"
                                    hint="Prints on drug labels: up to 72 characters."
                                    :error="form.errors.default_indication"
                                />
                                <label class="grid gap-1 text-xs"
                                    ><span>Usual quantity</span
                                    ><Input
                                        v-model="form.usual_quantity"
                                        type="number"
                                        step="any"
                                        inputmode="decimal"
                                        class="[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                                        aria-describedby="usual-quantity-help" /><span
                                        id="usual-quantity-help"
                                        class="text-[12px] text-muted-foreground"
                                        >{{ usualQuantityHelp }}</span
                                    ><InputError
                                        :message="form.errors.usual_quantity"
                                /></label>
                            </div>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            These fill the doctor's treatment plan and print on
                            the drug label. The doctor can still change them for
                            each patient.
                        </p>
                    </section>

                    <section
                        v-if="setup.canManagePrices"
                        class="grid min-w-0 gap-2"
                    >
                        <h3 class="text-[15px] font-bold">Price</h3>
                        <div
                            class="grid min-w-0 gap-3 rounded-[18px] bg-muted/60 p-3.5"
                        >
                            <template v-if="setup.canPublishPrices">
                                <div class="grid gap-2">
                                    <div>
                                        <h4 class="text-sm font-medium">
                                            Default pricing
                                        </h4>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            The Self-pay price is typed here.
                                            Panel prices are shown below.
                                        </p>
                                    </div>
                                    <div
                                        class="overflow-hidden rounded-lg border"
                                    >
                                        <div
                                            class="hidden grid-cols-[minmax(8rem,0.8fr)_minmax(12rem,1.5fr)_minmax(10rem,1fr)] gap-3 bg-card-quiet px-3 py-2 text-[13px] font-semibold text-muted-foreground sm:grid"
                                        >
                                            <span>Price tier</span>
                                            <span>Coverage</span>
                                            <span>Default price (RM)</span>
                                        </div>
                                        <div
                                            class="grid gap-2 border-t p-3 sm:grid-cols-[minmax(8rem,0.8fr)_minmax(12rem,1.5fr)_minmax(10rem,1fr)] sm:items-center"
                                        >
                                            <span class="font-medium"
                                                >Self-pay</span
                                            >
                                            <span
                                                class="text-xs text-muted-foreground"
                                                >Patients paying directly</span
                                            >
                                            <div class="grid gap-1">
                                                <Input
                                                    v-model="
                                                        form.prices.self_pay_rm
                                                    "
                                                    aria-label="Self-pay default price in RM"
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                />
                                                <InputError
                                                    :message="
                                                        formError(
                                                            'prices.self_pay_sen',
                                                        )
                                                    "
                                                />
                                            </div>
                                        </div>
                                        <div
                                            class="grid gap-2 border-t p-3 sm:grid-cols-[minmax(8rem,0.8fr)_minmax(12rem,1.5fr)_minmax(10rem,1fr)] sm:items-center"
                                        >
                                            <span class="font-medium"
                                                >Panel</span
                                            >
                                            <span
                                                class="text-xs text-muted-foreground"
                                                >Default for Panels without a
                                                custom rate</span
                                            >
                                            <PanelPriceValue
                                                :line="
                                                    panelPriceLines.find(
                                                        (line) =>
                                                            line.isDefault,
                                                    )
                                                "
                                            />
                                        </div>
                                    </div>
                                </div>
                                <div class="grid gap-2">
                                    <h4 class="text-sm font-medium">
                                        Panel prices
                                    </h4>
                                    <PanelPricesReadOnly
                                        :lines="panelPriceLines"
                                    />
                                </div>
                                <label class="grid gap-1 text-xs">
                                    <span id="medicine-publication-branch-label"
                                        >Branch used for price publication</span
                                    >
                                    <OperationalSelect
                                        id="medicine-publication-branch"
                                        v-model="form.expected_branch_id"
                                        label="Branch used for price publication"
                                        labelledby="medicine-publication-branch-label"
                                        :options="
                                            setup.branches.map((branch) => ({
                                                value: String(branch.id),
                                                label: branch.name,
                                            }))
                                        "
                                    />
                                    <InputError
                                        :message="
                                            form.errors.expected_branch_id
                                        "
                                    />
                                </label>
                            </template>
                            <p v-else class="text-xs text-muted-foreground">
                                Your account can manage catalogue references but
                                cannot publish prices. An authorised pricing
                                user can publish these prices later.
                            </p>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Panel prices change by proposal. Published prices
                            are kept as versioned records, separate from
                            purchase cost.
                        </p>
                    </section>
                    <section
                        v-if="setup.canReceiveStock"
                        class="grid gap-4 rounded-lg border bg-background p-4 shadow-sm sm:p-5"
                    >
                        <CatalogueFormSectionHeading
                            number="05"
                            title="Stock details"
                            :description="
                                editing
                                    ? 'Add a new opening-stock movement if needed. Existing stock movements and purchase costs are historical records and will not be changed.'
                                    : 'Optional. Enter an initial quantity, its branch and location, and the batch details. Purchase cost is tracked separately from the selling prices above.'
                            "
                        />
                        <div
                            v-for="(stock, index) in form.opening_stock"
                            :key="index"
                            class="grid gap-3 rounded-md bg-muted/40 p-3 md:grid-cols-2"
                        >
                            <label class="grid gap-1 text-xs"
                                >Branch<OperationalSelect
                                    v-model="stock.branch_id"
                                    label="Stock branch"
                                    :options="
                                        setup.branches.map((branch) => ({
                                            value: String(branch.id),
                                            label: branch.name,
                                        }))
                                    " /><InputError
                                    :message="
                                        form.errors[
                                            `opening_stock.${index}.branch_id`
                                        ]
                                    "
                            /></label>
                            <div class="grid gap-1 text-xs">
                                <span>Location</span>
                                <LocationPicker
                                    v-model="stock.location_public_id"
                                    :branch-id="stock.branch_id"
                                    :locations="setup.locations"
                                    :can-create="setup.canManageInventory"
                                />
                                <InputError
                                    :message="
                                        form.errors[
                                            `opening_stock.${index}.location_public_id`
                                        ]
                                    "
                                />
                            </div>
                            <label class="grid gap-1 text-xs"
                                ><span>Quantity</span
                                ><Input
                                    v-model="stock.quantity"
                                    type="number"
                                    min="0"
                                    step="0.001" /><InputError
                                    :message="
                                        form.errors[
                                            `opening_stock.${index}.quantity`
                                        ]
                                    "
                            /></label>
                            <label class="grid gap-1 text-xs"
                                ><span>Purchase unit cost (RM)</span
                                ><Input
                                    v-model="stock.unit_cost_rm"
                                    type="number"
                                    min="0"
                                    step="0.01" /><InputError
                                    :message="
                                        formError(
                                            `opening_stock.${index}.unit_cost_sen`,
                                        )
                                    "
                            /></label>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="w-fit md:col-span-2"
                                @click="removeStockLocation(index)"
                            >
                                Remove opening stock row
                            </Button>
                        </div>
                        <div
                            v-if="form.opening_stock.length"
                            class="grid max-w-md gap-1 text-xs"
                        >
                            <span>Supplier</span>
                            <SupplierPicker
                                v-model="form.supplier_public_id"
                                :suppliers="setup.suppliers"
                                :can-create="setup.canManageSupplier"
                            />
                            <InputError
                                :message="form.errors.supplier_public_id"
                            />
                        </div>
                        <div
                            v-if="form.opening_stock.length"
                            class="grid gap-3 md:grid-cols-2"
                        >
                            <label class="grid gap-1 text-xs"
                                ><span>Batch number</span
                                ><Input
                                    v-model="form.batch.batch_number"
                                    maxlength="100" /><InputError
                                    :message="
                                        form.errors['batch.batch_number']
                                    "
                            /></label>
                            <label class="grid gap-1 text-xs"
                                ><span>Expiry date</span
                                ><DateField
                                    v-model="
                                        form.batch.expiry_date
                                    " /><InputError
                                    :message="form.errors['batch.expiry_date']"
                            /></label>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="addStockLocation"
                                >{{
                                    form.opening_stock.length
                                        ? 'Add another stock location'
                                        : 'Add opening stock'
                                }}</Button
                            >
                        </div>
                        <InputError :message="form.errors.batch" />
                    </section>
                    <DialogFooter
                        class="sticky bottom-0 z-10 -mx-5 mt-1 flex-row gap-2.5 border-t bg-popover px-5 py-3"
                    >
                        <Button
                            type="button"
                            variant="secondary"
                            class="min-h-11 flex-1 rounded-full font-semibold lg:min-h-10"
                            :disabled="form.processing || editLoading"
                            @click="dialogOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            class="min-h-11 flex-[2] rounded-full font-semibold lg:min-h-10"
                            :disabled="
                                form.processing ||
                                editLoading ||
                                !!editLoadError
                            "
                        >
                            {{ editing ? 'Save changes' : 'Add medicine' }}
                        </Button>
                    </DialogFooter>
                </form>
                <p
                    v-else
                    class="py-10 text-center text-sm text-muted-foreground"
                >
                    Loading the saved Medicine, inventory and tariff details…
                </p>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="newOpen">
            <DialogContent
                class="max-h-[calc(100dvh-1rem)] overflow-y-auto p-4 sm:max-w-3xl sm:p-6"
                data-testid="new-product-dialog"
                @open-auto-focus="focusNewName"
            >
                <DialogHeader>
                    <DialogTitle>New product or service</DialogTitle>
                    <DialogDescription
                        >Medicines get batches after saving. Services have no
                        stock.</DialogDescription
                    >
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="submitNew">
                    <div
                        class="relative inline-flex w-fit rounded-full bg-muted p-1 text-sm"
                        role="group"
                        aria-label="Kind"
                    >
                        <SlidingPill />
                        <span
                            class="rounded-full bg-background px-4 py-1.5 font-semibold shadow-sm"
                            aria-current="true"
                            >Medicine</span
                        >
                        <Link
                            href="/clinical-services?add=1"
                            class="rounded-full px-4 py-1.5 text-muted-foreground hover:text-foreground"
                            >Service</Link
                        >
                    </div>
                    <ul
                        v-if="newErrors.length"
                        class="rounded-xl bg-destructive/10 px-3 py-2 text-[13px] text-destructive"
                        role="alert"
                    >
                        <li v-for="message in newErrors" :key="message">
                            {{ message }}
                        </li>
                    </ul>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="grid gap-1 text-xs"
                            ><span>Name</span
                            ><Input
                                id="new-name"
                                v-model="form.display_name"
                                maxlength="500"
                                placeholder="e.g. Paracetamol 500mg tablet"
                        /></label>
                        <label class="grid gap-1 text-xs"
                            ><span>Code</span
                            ><Input
                                v-model="form.code"
                                maxlength="64"
                                autocomplete="off"
                                placeholder="e.g. PARACPCM5002"
                        /></label>
                        <label
                            v-if="setup.canPublishPrices"
                            class="grid gap-1 text-xs"
                            >Self-pay price per
                            {{ form.sku.stock_unit || 'unit' }} (RM)<Input
                                v-model="form.prices.self_pay_rm"
                                inputmode="decimal"
                                placeholder="0.00"
                        /></label>
                        <label class="grid gap-1 text-xs"
                            ><span>Strength</span
                            ><Input
                                v-model="form.strength_text"
                                maxlength="100"
                                placeholder="e.g. 500 mg"
                        /></label>
                        <div class="grid gap-1 text-xs">
                            <label for="new-form">Form</label>
                            <OperationalSelect
                                id="new-form"
                                v-model="form.dosage_form"
                                label="Form"
                                placeholder="Choose"
                                :options="dosageForms"
                            />
                        </div>
                        <div class="grid gap-1 text-xs">
                            <label for="new-unit">Stock unit</label>
                            <OperationalSelect
                                id="new-unit"
                                v-model="form.sku.stock_unit"
                                label="Stock unit"
                                :options="stockUnits"
                            />
                        </div>
                        <div class="grid gap-1 text-xs">
                            <label for="new-pack">Pack unit</label>
                            <OperationalSelect
                                id="new-pack"
                                v-model="form.sku.purchase_unit"
                                label="Pack unit"
                                :options="packUnits"
                            />
                        </div>
                        <label class="grid gap-1 text-xs"
                            >{{ form.sku.stock_unit || 'unit' }}s in one
                            {{ form.sku.purchase_unit || 'pack'
                            }}<Input
                                v-model="form.sku.pack_size"
                                inputmode="numeric"
                        /></label>
                    </div>
                    <section class="grid gap-3 rounded-[18px] bg-muted/50 p-4">
                        <h3 class="text-sm font-bold">Medicine details</h3>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <label class="grid gap-1 text-xs sm:col-span-2"
                                ><span>Generic name</span
                                ><Input
                                    v-model="form.generic_name"
                                    maxlength="300"
                                    placeholder="e.g. Paracetamol"
                            /></label>
                            <label class="grid gap-1 text-xs"
                                ><span>Category</span
                                ><Input
                                    v-model="form.category"
                                    maxlength="120"
                                    placeholder="e.g. Analgesic"
                            /></label>
                            <label class="grid gap-1 text-xs"
                                ><span>Drug group (allergy check)</span
                                ><Input
                                    v-model="form.group_name"
                                    maxlength="120"
                                    placeholder="e.g. Penicillins"
                            /></label>
                            <div class="grid gap-1 text-xs">
                                <label for="new-route">Route</label>
                                <OperationalSelect
                                    id="new-route"
                                    v-model="form.route"
                                    label="Route"
                                    placeholder="Choose"
                                    :options="routes"
                                />
                            </div>
                            <label class="grid gap-1 text-xs"
                                ><span>MAL number</span
                                ><Input
                                    v-model="form.mal_number"
                                    maxlength="100"
                                    placeholder="MAL..."
                            /></label>
                            <label class="grid gap-1 text-xs sm:col-span-3"
                                ><span>Manufacturer</span
                                ><Input
                                    v-model="form.manufacturer"
                                    maxlength="200"
                                    placeholder="Company name"
                            /></label>
                        </div>
                    </section>
                    <section class="grid gap-3 rounded-[18px] bg-muted/50 p-4">
                        <h3 class="text-sm font-bold">
                            Dosage and instructions
                        </h3>
                        <p class="text-xs text-muted-foreground">
                            These fill the doctor's treatment plan and print on
                            the drug label. The doctor can still change them for
                            each patient.
                        </p>
                        <div class="grid gap-3 sm:grid-cols-4">
                            <label class="grid gap-1 text-xs"
                                ><span>Dose amount</span
                                ><Input
                                    v-model="form.default_dosage_amount"
                                    inputmode="decimal"
                                    placeholder="e.g. 2"
                            /></label>
                            <label class="grid gap-1 text-xs"
                                ><span>Dose unit</span
                                ><Input
                                    v-model="form.default_dosage_unit"
                                    maxlength="100"
                                    placeholder="e.g. tablet"
                            /></label>
                            <label class="grid gap-1 text-xs"
                                ><span>Frequency</span
                                ><Input
                                    v-model="form.default_frequency"
                                    maxlength="200"
                                    placeholder="e.g. 3 times a day"
                            /></label>
                            <label class="grid gap-1 text-xs"
                                ><span>Duration</span
                                ><Input
                                    v-model="form.default_duration"
                                    maxlength="100"
                                    placeholder="e.g. 3 days"
                            /></label>
                            <label class="grid gap-1 text-xs sm:col-span-2"
                                ><span>Instruction</span
                                ><Input
                                    v-model="form.default_instruction"
                                    maxlength="72"
                                    placeholder="e.g. Take after food"
                                /><span class="text-muted-foreground"
                                    >{{ form.default_instruction.length }} of 72
                                    characters (prints on the drug label)</span
                                ></label
                            >
                            <label class="grid gap-1 text-xs sm:col-span-2"
                                ><span>Precaution</span
                                ><Input
                                    v-model="form.default_precaution"
                                    maxlength="500"
                                    placeholder="e.g. May cause drowsiness"
                            /></label>
                            <label class="grid gap-1 text-xs sm:col-span-2"
                                ><span>Indication</span
                                ><Input
                                    v-model="form.default_indication"
                                    maxlength="300"
                                    placeholder="e.g. Fever or pain"
                            /></label>
                            <label class="grid gap-1 text-xs"
                                ><span>Usual quantity</span
                                ><Input
                                    v-model="form.usual_quantity"
                                    inputmode="decimal"
                                    placeholder="e.g. 20"
                            /></label>
                            <div class="grid gap-1 text-xs">
                                <label for="new-disp">Dispensing unit</label>
                                <OperationalSelect
                                    id="new-disp"
                                    v-model="form.sku.dispensing_unit"
                                    label="Dispensing unit"
                                    placeholder="Same as stock unit"
                                    :options="dispensingUnits"
                                />
                            </div>
                        </div>
                    </section>
                    <section class="grid gap-1 rounded-[18px] bg-muted/50 p-4">
                        <h3 class="text-sm font-bold">Panel price</h3>
                        <p class="text-xs text-muted-foreground">
                            Each Panel's own price comes from its approved Panel
                            price list.
                        </p>
                    </section>
                    <p class="text-xs text-muted-foreground">
                        Cost is taken from purchase orders and cannot be entered
                        here.
                    </p>
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="rounded-full"
                            :disabled="form.processing"
                            @click="newOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="rounded-full"
                            :disabled="form.processing"
                            >Add to the list</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <OperationalConfirmDialog
            :open="pendingToggle.row !== null"
            :title="
                pendingToggle.row?.isActive
                    ? 'Deactivate this medicine?'
                    : 'Activate this medicine?'
            "
            :description="
                pendingToggle.row?.isActive
                    ? 'It will no longer be available to order on a Treatment Plan.'
                    : 'It will become available to order on a Treatment Plan again.'
            "
            :hero="{
                label: 'Medicine',
                value: pendingToggle.row?.displayName,
                detail: pendingToggle.row?.isActive
                    ? 'Now active'
                    : 'Now inactive',
            }"
            :confirm-label="
                pendingToggle.row?.isActive ? 'Deactivate' : 'Activate'
            "
            :destructive="pendingToggle.row?.isActive ?? false"
            :processing="toggleBusy"
            @update:open="
                (open) => {
                    if (!open) pendingToggle.row = null;
                }
            "
            @confirm="confirmToggle"
        />

        <Dialog
            :open="groupsRow !== null"
            @update:open="(open) => !open && (groupsRow = null)"
        >
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Drug groups</DialogTitle>
                    <DialogDescription>
                        {{ groupsRow?.displayName }}: the drug groups this
                        medicine belongs to, one per line (for example
                        Penicillins, NSAIDs). The Dispensary allergy warning
                        checks a patient's recorded allergies against these as
                        well as the medicine's names. KPJaya does not decide the
                        groups; check them against a reliable reference. Use
                        drug-class names, not dosage forms or broad words such
                        as Tablets.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-1 text-sm">
                    <label for="medicine-allergy-groups"
                        >Drug groups (up to 10, 3 to 60 characters each)</label
                    >
                    <textarea
                        id="medicine-allergy-groups"
                        v-model="groupsText"
                        rows="5"
                        maxlength="700"
                        class="w-full rounded-md border bg-background p-2 text-sm aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40"
                        :aria-invalid="groupsError ? 'true' : undefined"
                        aria-describedby="medicine-allergy-groups-error"
                        data-field="allergy-groups"
                    ></textarea>
                    <InputError
                        id="medicine-allergy-groups-error"
                        :message="groupsError"
                    />
                </div>
                <DialogFooter>
                    <Button
                        variant="outline"
                        :disabled="groupsBusy"
                        @click="groupsRow = null"
                        >Cancel</Button
                    >
                    <Button
                        :disabled="groupsBusy"
                        data-action="save-allergy-groups"
                        @click="saveGroups"
                        >Save</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="aliasesRow !== null"
            @update:open="(open) => !open && (aliasesRow = null)"
        >
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Other names</DialogTitle>
                    <DialogDescription>
                        {{ aliasesRow?.displayName }}: brand names and common
                        misspellings, one per line (for example Augmentin,
                        amoxycillin). These are used only to match a patient's
                        recorded allergies at Dispensary. They are never printed
                        on drug labels and do not change the medicine name.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-1 text-sm">
                    <label for="medicine-allergy-aliases"
                        >Other names (up to 10, 3 to 60 characters each)</label
                    >
                    <textarea
                        id="medicine-allergy-aliases"
                        v-model="aliasesText"
                        rows="5"
                        maxlength="700"
                        :placeholder="'Augmentin\namoxycillin'"
                        class="w-full rounded-md border bg-background p-2 text-sm aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40"
                        :aria-invalid="aliasesError ? 'true' : undefined"
                        aria-describedby="medicine-allergy-aliases-error"
                        data-field="allergy-aliases"
                    ></textarea>
                    <InputError
                        id="medicine-allergy-aliases-error"
                        :message="aliasesError"
                    />
                </div>
                <DialogFooter>
                    <Button
                        variant="outline"
                        :disabled="aliasesBusy"
                        @click="aliasesRow = null"
                        >Cancel</Button
                    >
                    <Button
                        :disabled="aliasesBusy"
                        data-action="save-allergy-aliases"
                        @click="saveAliases"
                        >Save</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <OperationalConfirmDialog
            :open="pendingControlled.row !== null"
            :title="
                pendingControlled.row?.isControlled
                    ? 'Remove the controlled mark?'
                    : 'Mark as controlled medicine?'
            "
            :description="controlledDescription"
            :hero="{
                label: 'Controlled medicine',
                value: pendingControlled.row?.displayName,
                detail: pendingControlled.row?.code,
            }"
            :confirm-label="
                pendingControlled.row?.isControlled ? 'Remove mark' : 'Mark'
            "
            :destructive="pendingControlled.row?.isControlled ?? false"
            :processing="controlledBusy"
            @update:open="
                (open) => {
                    if (!open) pendingControlled.row = null;
                }
            "
            @confirm="confirmControlled"
        />
        <StockMovementDialog
            v-if="activeBranch"
            :target="movement"
            :branch="`b${activeBranch.id}`"
            :places="[
                { value: `b${activeBranch.id}`, label: activeBranch.name },
            ]"
            locked
            :can-adjust="false"
            :can-download="
                heldPermissions.includes('inventory.activity.export.branch')
            "
            @close="movement = null"
        />
        <BarcodeLabelDialog :sku="labelFor" @close="labelFor = null" />
    </PageFrame>
</template>
