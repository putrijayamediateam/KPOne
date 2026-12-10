<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import CatalogueAddMenu from '@/components/catalogue/CatalogueAddMenu.vue';
import CatalogueFormSectionHeading from '@/components/catalogue/CatalogueFormSectionHeading.vue';
import CatalogueOptionPicker from '@/components/catalogue/CatalogueOptionPicker.vue';
import ConsultationTariffPanel from '@/components/catalogue/ConsultationTariffPanel.vue';
import PanelPricesReadOnly from '@/components/catalogue/PanelPricesReadOnly.vue';
import type { PanelPriceLine } from '@/components/catalogue/PanelPricesReadOnly.vue';
import PanelPriceValue from '@/components/catalogue/PanelPriceValue.vue';
import InputError from '@/components/InputError.vue';
import InventoryHubLinks from '@/components/inventory/InventoryHubLinks.vue';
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
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import { openRow } from '@/composables/useRowLink';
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
    { value: '', label: 'All statuses' },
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
    dialogOpen.value = true;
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
const toggleDescription = computed(() => {
    const row = pendingToggle.row;

    if (!row) {
        return '';
    }

    return row.isActive
        ? `${row.displayName} will no longer be available to order on a Treatment Plan.`
        : `${row.displayName} will become available to order on a Treatment Plan again.`;
});
</script>

<template>
    <PageFrame width="wide">
        <PageHeader
            class="text-base"
            title="Catalogue"
            description="Create and manage clinical services available for ordering on a Treatment Plan."
        >
            <template #actions>
                <InventoryHubLinks current="catalogue" />
                <CatalogueAddMenu current="service" @add="openCreate" />
            </template>
        </PageHeader>
        <InventoryHubTabs hub="catalogue" current="service" />

        <section
            class="flex flex-wrap gap-2 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-3 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Summary"
            data-testid="service-strip"
        >
            <span
                class="inline-flex items-baseline gap-2 rounded-xl bg-gradient-to-r from-[#007aff] to-[#0a84ff] px-4 py-2.5 text-sm text-white"
                ><span class="text-lg font-semibold tabular-nums">{{
                    counts.all
                }}</span
                >services</span
            >
            <span
                class="inline-flex items-baseline gap-2 rounded-xl bg-card/70 px-4 py-2.5 text-sm"
                ><span class="text-lg font-semibold tabular-nums">{{
                    counts.active
                }}</span
                >active</span
            >
            <span
                class="inline-flex items-baseline gap-2 rounded-xl bg-card/70 px-4 py-2.5 text-sm"
                ><span class="text-lg font-semibold tabular-nums">{{
                    counts.inactive
                }}</span
                >inactive</span
            >
        </section>

        <div
            class="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,1fr)_340px] xl:items-start"
        >
            <div class="grid min-w-0 gap-4">
                <form
                    class="grid gap-3 sm:flex sm:flex-wrap sm:items-end"
                    @submit.prevent="visit()"
                >
                    <div class="grid w-full gap-2 sm:max-w-xs">
                        <Label for="service-search">Search</Label>
                        <Input
                            id="service-search"
                            v-model="search"
                            placeholder="Code or name"
                            autocomplete="off"
                        />
                    </div>
                    <div class="grid w-full gap-2 sm:max-w-44">
                        <Label id="service-status-label" for="service-status"
                            >Status</Label
                        >
                        <OperationalSelect
                            id="service-status"
                            v-model="status"
                            label="Status"
                            labelledby="service-status-label"
                            :options="statusOptions"
                        />
                    </div>
                    <Button
                        size="sm"
                        variant="outline"
                        type="submit"
                        class="min-h-11 sm:min-h-8"
                        >Apply</Button
                    >
                </form>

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

                <div class="hidden min-w-0 lg:block">
                    <OperationalTable
                        label="Clinical service catalogue"
                        variant="catalogue"
                        :columns="setup.canManagePrices ? 6 : 5"
                        min-width="560px"
                        :empty="services.data.length === 0"
                        empty-message="No clinical services match this filter."
                    >
                        <template #head>
                            <tr>
                                <th class="min-w-32">Code</th>
                                <th class="min-w-56">Name</th>
                                <th>Order unit</th>
                                <th v-if="setup.canManagePrices">Prices</th>
                                <th>Status</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="row in services.data"
                                :key="row.publicId"
                                class="cursor-pointer hover:bg-muted/40"
                                @click="
                                    openRow(
                                        $event,
                                        () => (selectedId = row.publicId),
                                    )
                                "
                                :class="
                                    selected?.publicId === row.publicId
                                        ? 'row-chosen'
                                        : ''
                                "
                            >
                                <td class="font-medium tabular-nums">
                                    {{ row.code }}
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        class="text-left hover:underline"
                                        :class="
                                            selected?.publicId === row.publicId
                                                ? 'font-semibold'
                                                : 'font-medium'
                                        "
                                        :aria-pressed="
                                            selected?.publicId === row.publicId
                                        "
                                        @click="selectedId = row.publicId"
                                    >
                                        {{ row.displayName }}
                                    </button>
                                </td>
                                <td>{{ row.orderUnit }}</td>
                                <td
                                    v-if="setup.canManagePrices"
                                    class="min-w-44"
                                >
                                    <div class="grid gap-1">
                                        <div
                                            class="flex items-center justify-between gap-3"
                                        >
                                            <span class="text-muted-foreground"
                                                >Self-pay</span
                                            >
                                            <span
                                                class="font-medium whitespace-nowrap tabular-nums"
                                            >
                                                {{
                                                    row.selfPayAmountRm
                                                        ? `RM ${row.selfPayAmountRm}`
                                                        : '—'
                                                }}
                                            </span>
                                        </div>
                                        <div
                                            class="flex items-center justify-between gap-3"
                                        >
                                            <span class="text-muted-foreground"
                                                >Default Panel</span
                                            >
                                            <span
                                                class="font-medium whitespace-nowrap tabular-nums"
                                            >
                                                {{
                                                    row.panelDefaultAmountRm
                                                        ? `RM ${row.panelDefaultAmountRm}`
                                                        : '—'
                                                }}
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap">
                                    <StatusBadge
                                        :status="
                                            row.isActive ? 'active' : 'inactive'
                                        "
                                        :tone="
                                            row.isActive ? 'success' : 'neutral'
                                        "
                                    />
                                </td>
                                <td class="text-right">
                                    <div
                                        class="flex items-center justify-end gap-1"
                                    >
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            :aria-label="`Edit ${row.displayName}`"
                                            @click="openEdit(row)"
                                            >Edit</Button
                                        >
                                        <Button
                                            size="sm"
                                            :variant="
                                                row.isActive
                                                    ? 'ghost'
                                                    : 'secondary'
                                            "
                                            :aria-label="`${row.isActive ? 'Deactivate' : 'Activate'} ${row.displayName}`"
                                            @click="requestToggle(row)"
                                        >
                                            {{
                                                row.isActive
                                                    ? 'Deactivate'
                                                    : 'Activate'
                                            }}
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </div>

                <CompactPagination
                    v-if="services.lastPage > 1"
                    :current-page="services.currentPage"
                    :last-page="services.lastPage"
                    :total="services.total"
                    @change="(page) => visit({ page })"
                />
            </div>
            <aside
                class="grid min-w-0 gap-4"
                aria-label="Selected service and consultation tariff"
            >
                <section
                    v-if="selected"
                    class="grid gap-4 rounded-[14px] bg-card p-4 shadow-card max-xl:hidden"
                    data-testid="service-panel"
                >
                    <div
                        class="-mx-4 -mt-4 rounded-t-[14px] bg-gradient-to-br from-[#007aff] to-[#0a84ff] p-4 text-white [&_p]:text-white/90"
                    >
                        <p class="text-xs text-muted-foreground">
                            Selected · {{ selected.code }}
                        </p>
                        <h2 class="text-lg font-semibold break-words">
                            {{ selected.displayName }}
                        </h2>
                        <p
                            class="text-[12.5px] break-words text-muted-foreground"
                        >
                            {{
                                [selected.category, selected.orderUnit]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </p>
                    </div>
                    <dl v-if="setup.canManagePrices" class="grid gap-1 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-muted-foreground">Self-pay</dt>
                            <dd class="font-medium tabular-nums">
                                {{
                                    selected.selfPayAmountRm
                                        ? `RM ${selected.selfPayAmountRm}`
                                        : '—'
                                }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-muted-foreground">Default Panel</dt>
                            <dd class="font-medium tabular-nums">
                                {{
                                    selected.panelDefaultAmountRm
                                        ? `RM ${selected.panelDefaultAmountRm}`
                                        : '—'
                                }}
                            </dd>
                        </div>
                    </dl>
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11"
                        :aria-label="`Edit ${selected.displayName}`"
                        @click="openEdit(selected)"
                        >Edit service</Button
                    >
                </section>
                <ConsultationTariffPanel
                    :tariff="consultationTariff"
                    :can-manage-prices="setup.canManagePrices"
                    :can-publish-prices="setup.canPublishPrices"
                    :active-branch-id="setup.activeBranchId"
                    :branches="setup.branches"
                    :panels="setup.panels"
                />
            </aside>
        </div>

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
                                Catalogue code
                                <Input
                                    v-model="form.code"
                                    autocomplete="off"
                                    maxlength="64"
                                />
                                <InputError :message="form.errors.code" />
                            </label>
                            <label class="grid gap-1 text-xs">
                                Display name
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
                    ? 'Deactivate clinical service'
                    : 'Activate clinical service'
            "
            :description="toggleDescription"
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
