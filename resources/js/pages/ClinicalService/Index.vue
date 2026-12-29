<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import CatalogueAddMenu from '@/components/catalogue/CatalogueAddMenu.vue';
import CatalogueFormSectionHeading from '@/components/catalogue/CatalogueFormSectionHeading.vue';
import CatalogueOptionPicker from '@/components/catalogue/CatalogueOptionPicker.vue';
import ItemPrices from '@/components/catalogue/ItemPrices.vue';
import type { ItemPriceBook } from '@/components/catalogue/ItemPrices.vue';
import NewItemPrices from '@/components/catalogue/NewItemPrices.vue';
import type { PrescribingOptionList } from '@/components/catalogue/PrescribingOptionsCard.vue';
import PrescribingOptionsCard from '@/components/catalogue/PrescribingOptionsCard.vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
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
    isActive: boolean;
    prices: ItemPriceBook | null;
    /** The consultation fee: always first, never switched off or renamed here. */
    fixed?: boolean;
};

type SetupOptions = {
    canManagePrices: boolean;
    canPublishPrices: boolean;
    activeBranchId: number | null;
    branches: { id: number; name: string }[];
    panels: { id: number; name: string }[];
    serviceCategories: string[];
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
    filters: { search: string; status: string; attention?: boolean };
    attention: number;
    canEditItem: boolean;
    setup: SetupOptions;
    /** The consultation fee's prices, on the first page of the list. */
    consultation: ItemPriceBook | null;
}>();

// Owner, 28 Dec 2026: the consultation fee is the first row of the Service list; only its prices change here.
const rows = computed<ServiceRow[]>(() => {
    const fee = props.consultation;

    return fee
        ? [
              {
                  publicId: 'consultation',
                  code: 'CONSULTATION',
                  displayName: fee.name,
                  orderUnit: fee.unit,
                  category: 'Consultation',
                  selfPayAmountRm:
                      fee.clinic[0].sen === null
                          ? null
                          : (fee.clinic[0].sen / 100).toFixed(2),
                  isActive: true,
                  prices: fee,
                  fixed: true,
              },
              ...props.services.data,
          ]
        : props.services.data;
});
const search = ref(props.filters.search);
const status = ref(props.filters.status);
const attention = ref(!!props.filters.attention);
const phonePrices = ref<ServiceRow | null>(null);
const phoneRow = computed(
    () =>
        rows.value.find(
            (row) => row.publicId === phonePrices.value?.publicId,
        ) ?? null,
);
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
            attention: attention.value ? '1' : undefined,
            selected: undefined,
            ...overrides,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

// Clean Look: choosing a row shows it in the side panel (wide screens); edits still use the existing dialog.
const selectedId = ref<string | null>(
    new URLSearchParams(window.location.search).get('selected'),
);
const selected = computed(
    () =>
        rows.value.find((row) => row.publicId === selectedId.value) ??
        rows.value[0] ??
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
        cost_rm: '',
        panels: {} as Record<string, string>,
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

const openCreate = () => {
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
        }>(`/clinical-services/${row.publicId}/setup`);
        Object.assign(form, details.service);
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
        // Prices are typed when an item is added; later changes are made on its Prices card.
        prices: undefined,
        ...(props.setup.canPublishPrices && !editing.value
            ? {
                  prices: {
                      self_pay_sen: rmToSen(data.prices.self_pay_rm),
                      cost_sen: rmToSen(data.prices.cost_rm),
                      panels: Object.fromEntries(
                          props.setup.panels.map((panel) => [
                              panel.id,
                              rmToSen(data.prices.panels[panel.id] ?? ''),
                          ]),
                      ),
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
                <button
                    v-if="props.attention"
                    type="button"
                    class="flex min-h-9 items-center justify-between gap-2 rounded-[12px] px-3 text-[13px] font-semibold"
                    :class="
                        attention
                            ? 'bg-warning-strong text-white dark:text-black'
                            : 'bg-warning-wash text-warning-strong'
                    "
                    :aria-pressed="attention"
                    data-testid="price-attention"
                    @click="
                        attention = !attention;
                        visit();
                    "
                >
                    <span>Prices to check</span
                    ><span class="tabular-nums">{{ props.attention }}</span>
                </button>
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs text-muted-foreground tabular-nums">
                        {{ services.total }} of {{ counts.all }} services
                    </p>
                    <CatalogueAddMenu
                        v-if="canEditItem"
                        current="service"
                        @add="openCreate"
                    />
                </div>

                <section
                    class="grid gap-3 lg:hidden"
                    aria-label="Clinical service catalogue"
                >
                    <EmptyState
                        v-if="rows.length === 0"
                        title="No clinical services match this filter."
                        description="Change the search or status, or add a clinical service."
                    />
                    <article
                        v-for="row in rows"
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
                        </dl>
                        <div class="grid grid-cols-2 gap-2">
                            <Button
                                v-if="row.prices"
                                class="min-h-11"
                                @click="phonePrices = row"
                                >Prices</Button
                            >
                            <Button
                                variant="outline"
                                class="min-h-11"
                                v-if="canEditItem && !row.fixed"
                                :aria-label="`Edit ${row.displayName}`"
                                @click="openEdit(row)"
                                >Edit</Button
                            >
                            <Button
                                class="min-h-11"
                                variant="outline"
                                v-if="canEditItem && !row.fixed"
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
                            v-if="rows.length === 0"
                            title="No services match this filter."
                            description="Change the search or status, or add a service."
                        />
                        <button
                            v-for="row in rows"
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
                                v-else-if="row.prices?.checks.length"
                                class="rounded-full bg-warning-wash px-2 py-0.5 text-xs font-semibold text-warning-strong"
                                >Check price</span
                            >
                            <span
                                v-else
                                class="rounded-full bg-[#f3e8fd] px-2 py-0.5 text-xs font-semibold text-[#7a2fb5] dark:bg-[#7a2fb5]/30 dark:text-[#d9b3ff]"
                                >{{
                                    row.fixed ? 'Consultation' : 'Service'
                                }}</span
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
                        <div
                            v-if="canEditItem && !selected.fixed"
                            class="flex flex-wrap items-center gap-2"
                        >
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
                        <div class="rounded-[14px] bg-card/80 p-3">
                            <p class="text-xl font-bold">No stock</p>
                            <p class="text-xs text-muted-foreground">
                                Not counted in Inventory
                            </p>
                        </div>
                    </div>
                </section>
                <ItemPrices
                    v-if="selected?.prices"
                    :key="selected.publicId"
                    :prices="selected.prices"
                    class="max-lg:hidden"
                />
                <section
                    v-if="selected"
                    class="rounded-[18px] bg-muted/60 p-[18px] text-[13px] text-muted-foreground max-lg:hidden"
                >
                    {{
                        selected.fixed
                            ? 'Added to the bill by itself when the doctor sees the patient. It has no SKU, batch or stock.'
                            : 'The doctor or counter picks this service on the bill the same way as a medicine. It has no SKU, batch or stock.'
                    }}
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
            </aside>
        </div>

        <Dialog v-model:open="newOpen">
            <DialogContent
                class="confirm-card form-card sm:max-w-2xl"
                data-testid="new-service-dialog"
                @open-auto-focus="focusNewName"
            >
                <DialogTitle>New product or service</DialogTitle>
                <ConfirmHero
                    label="Catalogue"
                    value="New service"
                    detail="Services have no stock"
                />
                <form @submit.prevent="submitNew">
                    <div class="form-panel">
                        <DialogDescription
                            >Medicines get batches after saving. Services have
                            no stock.</DialogDescription
                        >
                        <div
                            class="relative inline-flex w-fit items-center rounded-full bg-muted p-1 text-sm"
                            role="group"
                            aria-label="Kind"
                        >
                            <SlidingPill />
                            <Link
                                href="/medicines?add=1"
                                class="inline-flex items-center rounded-full px-4 py-1.5 text-muted-foreground hover:text-foreground"
                                >Medicine</Link
                            >
                            <span
                                class="inline-flex items-center rounded-full bg-background px-4 py-1.5 font-semibold shadow-sm"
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
                            <NewItemPrices
                                v-if="setup.canPublishPrices"
                                v-model="form.prices"
                                :panels="setup.panels"
                                :error="formError('prices.panels')"
                            />
                            <div class="grid gap-1 text-xs">
                                <label for="new-service-category"
                                    >Category</label
                                >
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
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="form.processing"
                            @click="newOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing"
                            >Add to the list</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="!!phoneRow"
            @update:open="!$event && (phonePrices = null)"
        >
            <DialogContent
                v-if="phoneRow?.prices"
                class="max-h-[92dvh] overflow-y-auto rounded-[22px] p-4"
            >
                <DialogTitle class="pr-8 text-[18px] font-bold">{{
                    phoneRow.displayName
                }}</DialogTitle>
                <DialogDescription class="sr-only"
                    >Every price of this item</DialogDescription
                >
                <ItemPrices
                    :prices="phoneRow.prices"
                    class="p-0! shadow-none! ring-0!"
                />
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="confirm-card form-card sm:max-w-2xl">
                <DialogTitle>{{
                    editing ? 'Edit clinical service' : 'Add clinical service'
                }}</DialogTitle>
                <ConfirmHero
                    :label="editing ? 'Service' : 'Catalogue'"
                    :value="editing ? editing.displayName : 'New service'"
                    :detail="
                        editing
                            ? [
                                  editing.code,
                                  editing.selfPayAmountRm &&
                                      `RM ${editing.selfPayAmountRm}`,
                              ]
                                  .filter(Boolean)
                                  .join(' · ')
                            : 'Services have no stock'
                    "
                />
                <form @submit.prevent="submit">
                    <div class="form-panel">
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

                        <section class="grid gap-4">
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
                                        Use the clinic's invoice category for
                                        this service.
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
                    </div>
                    <div class="confirm-actions">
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
                    </div>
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
