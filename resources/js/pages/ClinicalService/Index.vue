<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import CatalogueAddMenu from '@/components/catalogue/CatalogueAddMenu.vue';
import CatalogueFormSectionHeading from '@/components/catalogue/CatalogueFormSectionHeading.vue';
import CatalogueOptionPicker from '@/components/catalogue/CatalogueOptionPicker.vue';
import ConsultationTariffPanel from '@/components/catalogue/ConsultationTariffPanel.vue';
import PanelPricesReadOnly from '@/components/catalogue/PanelPricesReadOnly.vue';
import type { PanelPriceLine } from '@/components/catalogue/PanelPricesReadOnly.vue';
import PanelPriceValue from '@/components/catalogue/PanelPriceValue.vue';
import type { PrescribingOptionList } from '@/components/catalogue/PrescribingOptionsCard.vue';
import PrescribingOptionsCard from '@/components/catalogue/PrescribingOptionsCard.vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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

type ServiceRow = {
    publicId: string;
    code: string;
    displayName: string;
    orderUnit: string;
    category?: string | null;
    selfPayAmountRm: string | null;
    panelDefaultAmountRm: string | null;
    isActive: boolean;
};

type SetupOptions = {
    canManagePrices: boolean;
    canPublishPrices: boolean;
    activeBranchId: number | null;
    branches: { id: number; name: string }[];
    panels: { id: number; name: string }[];
    serviceCategories: string[];
};

type ConsultationTariff = {
    chargeExists: boolean;
    code: string;
    displayName: string;
    isActive: boolean;
    selfPayAmountRm: string | null;
    selfPayVersion: number;
    panelDefaultAmountRm: string | null;
    panelDefaultVersion: number;
    panelOverrides: {
        panelId: string;
        panelName: string;
        amountRm: string | null;
        version: number;
    }[];
    panelPrices: PanelPriceLine[];
};

const props = defineProps<{
    prescribingOptions?: PrescribingOptionList[] | null;
    counts: { all: number; active: number; inactive: number };
    services: {
        data: ServiceRow[];
        total: number;
        currentPage: number;
        lastPage: number;
    };
    filters: { search: string; status: string };
    setup: SetupOptions;
    consultationTariff: ConsultationTariff;
}>();

const search = ref(props.filters.search);
const status = ref(props.filters.status);
const statusOptions = [
    { value: '', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
];

const visit = (overrides: Record<string, string | number> = {}) => {
    router.get(
        '/clinical-services',
        {
            search: search.value || undefined,
            status: status.value || undefined,
            ...overrides,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

// Clean Look: choosing a row shows it in the side panel (wide screens); edits still use the existing dialog.
const selectedId = ref<string | null>(null);
const selected = computed(
    () =>
        props.services.data.find((row) => row.publicId === selectedId.value) ??
        props.services.data[0] ??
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
const editing = ref<ServiceRow | null>(null);
const editLoading = ref(false);
const editLoadError = ref('');
const form = useForm({
    code: '',
    display_name: '',
    order_unit: '',
    category: '',
    expected_branch_id: props.setup.activeBranchId
        ? String(props.setup.activeBranchId)
        : '',
    prices: {
        self_pay_rm: '',
        panel_default_rm: '',
        panel_overrides: [] as { panel_id: string; amount_rm: string }[],
    },
});
// CAT-11: a fixed list of categories. A category saved before the list stays as its own option, so editing other
// fields of an older service never changes it.
const showTariff = ref(false);
const categoryOptions = computed(() => {
    const options = [
        { value: '', label: 'No category' },
        ...props.setup.serviceCategories.map((name) => ({
            value: name,
            label: name,
        })),
    ];
    const current = form.category;

    if (current !== '' && !props.setup.serviceCategories.includes(current)) {
        options.push({
            value: current,
            label: `${current} (saved before the fixed list)`,
        });
    }

    return options;
});

// Panel prices of the item being edited: read-only, loaded with its setup details (owner decision 27).
const panelPriceLines = ref<PanelPriceLine[]>([]);
const openCreate = () => {
    panelPriceLines.value = [];
    editing.value = null;
    editLoadError.value = '';
    editLoading.value = false;
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.setup.activeBranchId
        ? String(props.setup.activeBranchId)
        : '';
    // Run test (owner, 21 Dec 2026): a new service is added in the prototype's short pop-up.
    newOpen.value = true;
};
const newOpen = ref(false);
const newErrors = computed(() =>
    Object.values(form.errors).filter(
        (message): message is string => !!message,
    ),
);
const focusNewName = (event: Event) => {
    event.preventDefault();
    document.getElementById('new-service-name')?.focus();
};
const submitNew = () => {
    form.code = form.code.trim().toUpperCase();
    submit();
};
const openEdit = async (row: ServiceRow) => {
    editing.value = row;
    editLoadError.value = '';
    editLoading.value = true;
    dialogOpen.value = true;
    form.reset();
    form.clearErrors();
    form.code = row.code;
    form.display_name = row.displayName;
    form.order_unit = row.orderUnit;
    form.category = row.category ?? '';

    try {
        const details = await requestJson<{
            service: Record<string, string>;
            panel_prices: PanelPriceLine[];
            prices: {
                self_pay_rm: string | null;
                panel_default_rm: string | null;
                panel_overrides: {
                    panel_id: string;
                    panel_name: string;
                    amount_rm: string;
                }[];
            };
        }>(`/clinical-services/${row.publicId}/setup`);
        Object.assign(form, details.service);
        form.prices.self_pay_rm = details.prices.self_pay_rm ?? '';
        form.prices.panel_default_rm = details.prices.panel_default_rm ?? '';
        panelPriceLines.value = details.panel_prices ?? [];
        form.prices.panel_overrides = details.prices.panel_overrides.map(
            ({ panel_id, amount_rm }) => ({ panel_id, amount_rm }),
        );
        form.expected_branch_id = props.setup.activeBranchId
            ? String(props.setup.activeBranchId)
            : '';
    } catch (error) {
        editLoadError.value =
            error instanceof JsonRequestError
                ? 'Clinical Service details could not be loaded. Refresh the page and try again.'
                : 'Clinical Service details could not be loaded. Check your connection and try again.';
    } finally {
        editLoading.value = false;
    }
};
const formError = (key: string) => form.errors[key as keyof typeof form.errors];
const submit = () => {
    form.transform((data) => ({
        ...data,
        expected_branch_id: data.expected_branch_id || null,
        ...(props.setup.canPublishPrices
            ? {
                  prices: {
                      self_pay_sen: rmToSen(data.prices.self_pay_rm),
                  },
              }
            : {}),
    }));

    if (editing.value) {
        form.patch(`/clinical-services/${editing.value.publicId}`, {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
                form.transform((data) => data);
            },
        });
    } else {
        form.post('/clinical-services', {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
                newOpen.value = false;
                form.transform((data) => data);
            },
        });
    }
};

const pendingToggle = reactive<{ row: ServiceRow | null }>({ row: null });
const toggleBusy = ref(false);
const requestToggle = (row: ServiceRow) => {
    pendingToggle.row = row;
};
const confirmToggle = () => {
    const row = pendingToggle.row;

    if (!row) {
        return;
    }

    toggleBusy.value = true;
    router.post(
        `/clinical-services/${row.publicId}/${row.isActive ? 'deactivate' : 'activate'}`,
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
</script>

<template>
    <PageFrame width="wide">
        <PageHeader class="text-base" title="Product & service" hide-branch>
        </PageHeader>

        <!-- Owner, 18 Dec 2026 (prototype parity): the prototype's list on the left and the chosen service on the right. -->
        <!-- Owner, 28 Dec 2026 (card A): from 1024px the page itself does not scroll; the list scrolls inside its card. -->
        <div
            class="grid min-w-0 gap-4 lg:h-[calc(100dvh-7.375rem)] lg:min-h-[480px] lg:grid-cols-[340px_minmax(0,1fr)] lg:grid-rows-[minmax(0,1fr)]"
        >
            <section
                class="grid min-w-0 content-start gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04] lg:flex lg:min-h-0 lg:flex-col"
                aria-label="Services"
                data-testid="service-list"
            >
                <form class="grid gap-1" @submit.prevent="visit()">
                    <Label for="service-search" class="sr-only">Search</Label>
                    <Input
                        id="service-search"
                        v-model="search"
                        placeholder="Search name or code"
                        autocomplete="off"
                    />
                </form>
                <!-- Owner, 21 Dec 2026: Medicine and Service are tabs inside the list, where the prototype has them. -->
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <InventoryHubTabs hub="setup" current="service" />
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
                        {{ services.total }} of {{ counts.all }} services
                    </p>
                    <CatalogueAddMenu current="service" @add="openCreate" />
                </div>

                <section
                    class="grid gap-3 lg:hidden"
                    aria-label="Clinical service catalogue"
                >
                    <EmptyState
                        v-if="services.data.length === 0"
                        title="No clinical services match this filter."
                        description="Change the search or status, or add a clinical service."
                    />
                    <article
                        v-for="row in services.data"
                        :key="row.publicId"
                        class="grid min-w-0 gap-3 rounded-[14px] bg-card p-4 shadow-card"
                        data-testid="service-card"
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
                                    {{ row.code }} · {{ row.orderUnit }}
                                </p>
                            </div>
                            <StatusBadge
                                :status="row.isActive ? 'active' : 'inactive'"
                                :tone="row.isActive ? 'success' : 'neutral'"
                            />
                        </div>
                        <dl
                            v-if="setup.canManagePrices"
                            class="grid gap-1 text-sm"
                        >
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <dt class="text-muted-foreground">Self-pay</dt>
                                <dd class="font-medium tabular-nums">
                                    {{
                                        row.selfPayAmountRm
                                            ? `RM ${row.selfPayAmountRm}`
                                            : '—'
                                    }}
                                </dd>
                            </div>
                            <div
                                class="flex items-center justify-between gap-3"
                            >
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
                        <div class="grid grid-cols-2 gap-2">
                            <Button
                                variant="outline"
                                class="min-h-11"
                                :aria-label="`Edit ${row.displayName}`"
                                @click="openEdit(row)"
                                >Edit</Button
                            >
                            <Button
                                class="min-h-11"
                                variant="outline"
                                :aria-label="`${row.isActive ? 'Deactivate' : 'Activate'} ${row.displayName}`"
                                @click="requestToggle(row)"
                            >
                                {{ row.isActive ? 'Deactivate' : 'Activate' }}
                            </Button>
                        </div>
                    </article>
                </section>

                <div
                    class="lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:overscroll-contain"
                >
                    <div class="hidden min-w-0 gap-0.5 lg:grid">
                        <EmptyState
                            v-if="services.data.length === 0"
                            title="No services match this filter."
                            description="Change the search or status, or add a service."
                        />
                        <button
                            v-for="row in services.data"
                            :key="row.publicId"
                            type="button"
                            class="flex min-w-0 items-center gap-2.5 rounded-[10px] px-2 py-2 text-left"
                            :class="
                                selected?.publicId === row.publicId
                                    ? 'bg-primary/[0.08]'
                                    : 'hover:bg-muted/50'
                            "
                            :aria-pressed="selected?.publicId === row.publicId"
                            data-testid="service-row"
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
                                    >{{ row.code }} ·
                                    {{
                                        row.selfPayAmountRm
                                            ? `RM ${row.selfPayAmountRm}`
                                            : row.orderUnit
                                    }}</span
                                >
                            </span>
                            <span
                                v-if="!row.isActive"
                                class="rounded-full bg-muted px-2 py-0.5 text-xs font-semibold text-muted-foreground"
                                >Inactive</span
                            >
                            <span
                                v-else
                                class="rounded-full bg-[#f3e8fd] px-2 py-0.5 text-xs font-semibold text-[#7a2fb5] dark:bg-[#7a2fb5]/30 dark:text-[#d9b3ff]"
                                >Service</span
                            >
                        </button>
                    </div>
                </div>

                <CompactPagination
                    v-if="services.lastPage > 1"
                    :current-page="services.currentPage"
                    :last-page="services.lastPage"
                    :total="services.total"
                    @change="(page) => visit({ page })"
                />
            </section>

            <aside
                class="grid min-w-0 gap-3 lg:content-start lg:overflow-y-auto lg:overscroll-contain"
                aria-label="Selected service and consultation tariff"
            >
                <section
                    v-if="selected"
                    data-testid="service-panel"
                    class="grid gap-4 rounded-[18px] bg-info-wash p-[18px] shadow-card ring-1 ring-foreground/[0.04] max-lg:hidden"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div class="grid min-w-0 gap-0.5">
                            <p
                                class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                {{ selected.category || 'Service' }}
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
                                Code {{ selected.code }} · per
                                {{ selected.orderUnit }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                :aria-label="`${selected.isActive ? 'Deactivate' : 'Activate'} ${selected.displayName}`"
                                @click="requestToggle(selected)"
                                >{{
                                    selected.isActive
                                        ? 'Deactivate'
                                        : 'Activate'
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
                    </div>
                    <div class="grid gap-2.5 sm:grid-cols-3">
                        <div
                            v-if="setup.canManagePrices"
                            class="rounded-[14px] bg-card/80 p-3"
                        >
                            <p class="text-xl font-bold tabular-nums">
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
                        <div class="rounded-[14px] bg-card/80 p-3">
                            <p class="text-xl font-bold">No stock</p>
                            <p class="text-xs text-muted-foreground">
                                Not counted in Inventory
                            </p>
                        </div>
                    </div>
                </section>
                <section
                    v-if="selected"
                    class="rounded-[18px] bg-muted/60 p-[18px] text-[13px] text-muted-foreground max-lg:hidden"
                >
                    The doctor or counter picks this service on the bill the
                    same way as a medicine. It has no SKU, batch or stock.
                </section>
                <!-- Prototype parity (24 Dec 2026): the service's Details card. -->
                <section
                    v-if="selected"
                    class="grid gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04] max-lg:hidden"
                    aria-label="Details"
                    data-testid="service-details"
                >
                    <h2 class="text-base font-bold">Details</h2>
                    <dl class="grid gap-3 sm:grid-cols-3">
                        <div
                            v-for="fact in [
                                {
                                    k: 'Category',
                                    v: selected.category || 'Service',
                                },
                                {
                                    k: 'Shows on the bill',
                                    v: 'Yes, as one line',
                                },
                                {
                                    k: 'Panel default price',
                                    v: selected.panelDefaultAmountRm
                                        ? `RM ${selected.panelDefaultAmountRm}`
                                        : '—',
                                },
                                { k: 'Counted in Inventory', v: 'No' },
                                { k: 'Charged per', v: selected.orderUnit },
                            ]"
                            :key="fact.k"
                            class="grid min-w-0 gap-0.5 border-b border-black/[0.07] pb-1.5 dark:border-white/10"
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
                <PrescribingOptionsCard
                    v-if="selected && prescribingOptions"
                    :lists="prescribingOptions"
                />
                <!-- Run test (owner, 21 Dec 2026): the prototype has no tariff box under every service; it shows on a
                     Consultation service and stays one click away from the others. -->
                <button
                    v-if="selected?.category !== 'Consultation' && !showTariff"
                    type="button"
                    class="self-start text-sm font-semibold text-primary hover:underline"
                    @click="showTariff = true"
                >
                    Consultation fee
                </button>
                <ConsultationTariffPanel
                    v-else
                    :tariff="consultationTariff"
                    :can-manage-prices="setup.canManagePrices"
                    :can-publish-prices="setup.canPublishPrices"
                    :active-branch-id="setup.activeBranchId"
                    :branches="setup.branches"
                    :panels="setup.panels"
                />
            </aside>
        </div>

        <Dialog v-model:open="newOpen">
            <DialogContent
                class="max-h-[calc(100dvh-1rem)] overflow-y-auto p-4 sm:max-w-2xl sm:p-6"
                data-testid="new-service-dialog"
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
                        <Link
                            href="/medicines?add=1"
                            class="rounded-full px-4 py-1.5 text-muted-foreground hover:text-foreground"
                            >Medicine</Link
                        >
                        <span
                            class="rounded-full bg-background px-4 py-1.5 font-semibold shadow-sm"
                            aria-current="true"
                            >Service</span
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
                                id="new-service-name"
                                v-model="form.display_name"
                                maxlength="500"
                                placeholder="e.g. Wound dressing"
                        /></label>
                        <label class="grid gap-1 text-xs"
                            ><span>Code</span
                            ><Input
                                v-model="form.code"
                                maxlength="100"
                                placeholder="e.g. DRESS-S"
                        /></label>
                        <label
                            v-if="setup.canPublishPrices"
                            class="grid gap-1 text-xs"
                            ><span>Self-pay price (RM)</span
                            ><Input
                                v-model="form.prices.self_pay_rm"
                                inputmode="decimal"
                                placeholder="0.00"
                        /></label>
                        <div class="grid gap-1 text-xs">
                            <label for="new-service-category">Category</label>
                            <OperationalSelect
                                id="new-service-category"
                                v-model="form.category"
                                label="Category"
                                placeholder="No category"
                                :options="categoryOptions"
                            />
                        </div>
                        <label class="grid gap-1 text-xs"
                            ><span>Charged per</span
                            ><Input
                                v-model="form.order_unit"
                                maxlength="100"
                                placeholder="e.g. session"
                        /></label>
                    </div>
                    <section class="grid gap-1 rounded-[18px] bg-muted/50 p-4">
                        <h3 class="text-sm font-bold">Panel price</h3>
                        <p class="text-xs text-muted-foreground">
                            Each Panel's own price comes from its approved Panel
                            price list.
                        </p>
                    </section>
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

        <Dialog v-model:open="dialogOpen">
            <DialogContent
                class="max-h-[calc(100dvh-1rem)] overflow-y-auto p-4 sm:max-w-6xl sm:p-6"
            >
                <DialogHeader>
                    <DialogTitle>{{
                        editing
                            ? 'Edit clinical service'
                            : 'Add clinical service'
                    }}</DialogTitle>
                    <DialogDescription>
                        {{
                            editing
                                ? 'Update this Clinical service catalogue entry.'
                                : 'Complete the sections below on this page. The service details and its default and Panel tariffs are saved together.'
                        }}
                    </DialogDescription>
                    <p
                        v-if="editLoading"
                        class="text-sm text-muted-foreground"
                        role="status"
                    >
                        Loading saved Clinical Service details…
                    </p>
                    <p
                        v-if="editLoadError"
                        class="rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive"
                        role="alert"
                    >
                        {{ editLoadError }}
                    </p>
                </DialogHeader>
                <form
                    class="grid gap-4 rounded-xl bg-muted/30 p-2 sm:p-4"
                    @submit.prevent="submit"
                >
                    <section
                        class="grid gap-4 rounded-lg border bg-background p-4 shadow-sm sm:p-5"
                    >
                        <CatalogueFormSectionHeading
                            number="01"
                            title="Service details"
                            description="Identify and classify the clinical service that staff can select when creating an order."
                        />
                        <div class="grid gap-3 md:grid-cols-2">
                            <label class="grid gap-1 text-xs">
                                <span>Catalogue code</span>
                                <Input
                                    v-model="form.code"
                                    autocomplete="off"
                                    maxlength="64"
                                />
                                <InputError :message="form.errors.code" />
                            </label>
                            <label class="grid gap-1 text-xs">
                                <span>Display name</span>
                                <Input
                                    v-model="form.display_name"
                                    autocomplete="off"
                                    maxlength="500"
                                />
                                <InputError
                                    :message="form.errors.display_name"
                                />
                            </label>
                            <div class="grid gap-1 text-xs">
                                <span id="service-category-label"
                                    >Category (optional)</span
                                >
                                <OperationalSelect
                                    id="service-category"
                                    v-model="form.category"
                                    label="Category (optional)"
                                    labelledby="service-category-label"
                                    describedby="service-category-help service-category-error"
                                    placeholder="No category"
                                    :invalid="!!form.errors.category"
                                    :options="categoryOptions"
                                />
                                <p
                                    id="service-category-help"
                                    class="text-xs text-muted-foreground"
                                >
                                    Use the clinic's invoice category for this
                                    service.
                                </p>
                                <InputError
                                    id="service-category-error"
                                    :message="form.errors.category"
                                />
                            </div>
                            <CatalogueOptionPicker
                                v-model="form.order_unit"
                                type="service_unit"
                                label="Order unit"
                                :error="form.errors.order_unit"
                            />
                        </div>
                    </section>
                    <section
                        v-if="setup.canManagePrices"
                        class="grid gap-4 rounded-lg border bg-background p-4 shadow-sm sm:p-5"
                    >
                        <CatalogueFormSectionHeading
                            number="02"
                            title="Pricing"
                            :description="
                                editing
                                    ? 'Update default self-pay and Panel tariffs. Existing published prices remain in immutable version history.'
                                    : 'Set the Self-pay price. Panel prices change by proposal. Published prices are retained as versioned records.'
                            "
                        />
                        <template v-if="setup.canPublishPrices">
                            <div class="grid gap-2">
                                <div>
                                    <h4 class="text-sm font-medium">
                                        Default pricing
                                    </h4>
                                    <p class="text-xs text-muted-foreground">
                                        The Self-pay price is typed here. Panel
                                        prices are shown below.
                                    </p>
                                </div>
                                <div class="overflow-hidden rounded-lg border">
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
                                        <span class="font-medium">Panel</span>
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >Default for Panels without a custom
                                            rate</span
                                        >
                                        <PanelPriceValue
                                            :line="
                                                panelPriceLines.find(
                                                    (line) => line.isDefault,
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
                                <PanelPricesReadOnly :lines="panelPriceLines" />
                            </div>
                            <div class="grid gap-1 text-xs">
                                <span id="service-publication-branch-label"
                                    >Branch used for price publication</span
                                >
                                <OperationalSelect
                                    id="service-publication-branch"
                                    v-model="form.expected_branch_id"
                                    label="Branch used for price publication"
                                    labelledby="service-publication-branch-label"
                                    :options="
                                        setup.branches.map((branch) => ({
                                            value: String(branch.id),
                                            label: branch.name,
                                        }))
                                    "
                                />
                                <InputError
                                    :message="form.errors.expected_branch_id"
                                />
                            </div>
                        </template>
                        <p v-else class="text-xs text-muted-foreground">
                            Your account can manage catalogue references but
                            cannot publish prices. An authorised pricing user
                            can publish them later.
                        </p>
                    </section>
                    <DialogFooter
                        class="sticky bottom-0 z-10 mt-1 border-t bg-background/95 py-3 backdrop-blur"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="form.processing"
                            @click="dialogOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="
                                form.processing ||
                                editLoading ||
                                !!editLoadError
                            "
                        >
                            {{
                                editLoading
                                    ? 'Loading…'
                                    : editing
                                      ? 'Save'
                                      : 'Add clinical service'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <OperationalConfirmDialog
            :open="pendingToggle.row !== null"
            :title="
                pendingToggle.row?.isActive
                    ? 'Deactivate this service?'
                    : 'Activate this service?'
            "
            :description="
                pendingToggle.row?.isActive
                    ? 'It will no longer be available to order on a Treatment Plan.'
                    : 'It will become available to order on a Treatment Plan again.'
            "
            :hero="{
                label: 'Clinical service',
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
    </PageFrame>
</template>
