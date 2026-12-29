<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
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
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { rmToSen } from '@/lib/money';

// PKG-1 (owner, 14 Dec 2026; docs/teams/catalogue-settings/PACKAGE-DESIGN.md): packages, their contents and the rules
// that decide when the doctor is shown one. PKG-2: one Self-pay package price, published like every price.
type ItemType = 'service' | 'medicine';
type Option = {
    type: ItemType;
    publicId: string;
    code: string;
    name: string;
    unit: string;
};
// PKG-4a: a medicine's default directions, agreed with a doctor; empty means the medicine's own catalogue default.
type Directions = {
    dosageAmount: string | null;
    dosageUnit: string | null;
    frequency: string | null;
    duration: string | null;
    instruction: string | null;
};
type PackageItem = Option & { quantity: string } & Directions;
type FormItem = {
    type: ItemType;
    public_id: string;
    quantity: string;
    dosage_amount: string;
    dosage_unit: string;
    frequency: string;
    duration: string;
    instruction: string;
};
const blankDirections = {
    dosage_amount: '',
    dosage_unit: '',
    frequency: '',
    duration: '',
    instruction: '',
};
const directionsText = (item: Directions) =>
    [
        item.dosageAmount &&
            `${item.dosageAmount} ${item.dosageUnit ?? ''}`.trim(),
        item.frequency,
        item.duration,
        item.instruction,
    ]
        .filter(Boolean)
        .join(' · ');
type PriceCell = {
    current: { amountSen: number; version: number } | null;
    version: number;
    itemsTotalSen: number | null;
    missing: string[];
};
type PackageRow = {
    publicId: string;
    code: string;
    name: string;
    doctorNote: string | null;
    isActive: boolean;
    lockVersion: number;
    rules: {
        minAge: number | null;
        maxAge: number | null;
        sex: 'female' | 'male' | null;
        minBmi: number | null;
        maxBmi: number | null;
        diagnoses: Array<{ id: number; name: string }>;
    };
    items: PackageItem[];
    chargePublicId: string | null;
    prices: Record<string, PriceCell>;
};

const props = defineProps<{
    packages: PackageRow[];
    canManage: boolean;
    canPublish: boolean;
    priceBooks: Array<{
        publicId: string;
        name: string;
        branchId: number | null;
    }>;
    options: {
        services: Option[];
        medicines: Option[];
        diagnoses: Array<{ id: number; name: string }>;
    };
}>();

const selectedId = ref<string | null>(props.packages[0]?.publicId ?? null);
const selected = computed(
    () =>
        props.packages.find((row) => row.publicId === selectedId.value) ??
        props.packages[0] ??
        null,
);
// PKG-2 prices. A branch's own Self-pay book comes before the clinic-wide one, the order billing reads them in.
const activeBranchId = usePage().props.branchContext?.active?.id ?? null;
const books = computed(() =>
    props.priceBooks
        .filter(
            (book) =>
                book.branchId === null || book.branchId === activeBranchId,
        )
        .sort(
            (a, b) =>
                (b.branchId === null ? 0 : 1) - (a.branchId === null ? 0 : 1),
        ),
);
const bookId = ref(books.value[0]?.publicId ?? '');
const book = computed(
    () =>
        books.value.find((candidate) => candidate.publicId === bookId.value) ??
        books.value[0] ??
        null,
);
const bookOptions = computed(() =>
    books.value.map((candidate) => ({
        value: candidate.publicId,
        label: candidate.name,
    })),
);
const rm = (sen: number) => `RM ${(sen / 100).toFixed(2)}`;
const cell = computed<PriceCell | null>(() =>
    selected.value && book.value
        ? (selected.value.prices[book.value.publicId] ?? null)
        : null,
);
const saving = computed(() =>
    cell.value?.current && cell.value.itemsTotalSen !== null
        ? cell.value.itemsTotalSen - cell.value.current.amountSen
        : null,
);
// The price at this branch for the list: the branch's own book, else the clinic-wide book.
// UI parity: what the items cost one by one, from the first price book that has the package priced.
const separatePrice = (row: PackageRow): string => {
    for (const candidate of books.value) {
        const total = row.prices[candidate.publicId]?.itemsTotalSen;

        if (total !== null && total !== undefined) {
            return rm(total);
        }
    }

    return '—';
};
const listPrice = (row: PackageRow): string => {
    for (const candidate of books.value) {
        const current = row.prices[candidate.publicId]?.current;

        if (current) {
            return rm(current.amountSen);
        }
    }

    return 'Not priced';
};

const priceAmount = ref('');
const priceError = ref('');
const priceBusy = ref(false);
const pendingPrice = ref<{
    amountSen: number;
    confirmNotLower: boolean;
    message: string;
} | null>(null);
watch([() => selected.value?.publicId, bookId], () => {
    priceAmount.value = '';
    priceError.value = '';
});
const startPublish = () => {
    priceError.value = '';
    const amount = priceAmount.value.trim();

    if (!/^\d{1,9}(\.\d{1,2})?$/.test(amount)) {
        priceError.value = 'Enter an amount in ringgit, for example 120.00.';

        return;
    }

    const amountSen = rmToSen(amount) as number;

    if (!selected.value || !book.value) {
        return;
    }

    pendingPrice.value = {
        amountSen,
        confirmNotLower: false,
        message:
            'This adds a new price version that billing uses from now. Earlier versions stay in the price history.',
    };
};
const sendPublish = () => {
    const pending = pendingPrice.value;
    const row = selected.value;

    if (!pending || !row || !book.value || !cell.value) {
        return;
    }

    priceBusy.value = true;
    router.post(
        `/catalogue/packages/${row.publicId}/price`,
        {
            price_book_public_id: book.value.publicId,
            amount_sen: pending.amountSen,
            expected_version: cell.value.version,
            expected_branch_id: activeBranchId,
            confirm_not_lower: pending.confirmNotLower,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                pendingPrice.value = null;
                priceAmount.value = '';
            },
            onError: (errors) => {
                // Owner, 14 Dec 2026: a price that is not lower than the items is allowed after a warning.
                if (errors.confirm_not_lower) {
                    pendingPrice.value = {
                        ...pending,
                        confirmNotLower: true,
                        message: errors.confirm_not_lower,
                    };

                    return;
                }

                pendingPrice.value = null;
                priceError.value =
                    Object.values(errors)[0] ?? 'The price was not published.';
            },
            onFinish: () => {
                priceBusy.value = false;
            },
        },
    );
};

const activeCount = computed(
    () => props.packages.filter((row) => row.isActive).length,
);
// Owner, 21 Dec 2026: Package looks like the Medicine and Service tabs: search, status and the list on the left, the
// chosen package on the right. The list is short, so it filters in the browser.
const search = ref('');
const status = ref<'all' | 'active' | 'inactive'>('all');
const statusOptions = [
    { value: 'all' as const, label: 'All' },
    { value: 'active' as const, label: 'Active' },
    { value: 'inactive' as const, label: 'Inactive' },
];
const shown = computed(() => {
    const needle = search.value.trim().toLowerCase();

    return props.packages.filter(
        (row) =>
            (status.value === 'all' ||
                row.isActive === (status.value === 'active')) &&
            (needle === '' ||
                row.name.toLowerCase().includes(needle) ||
                row.code.toLowerCase().includes(needle)),
    );
});

const ruleText = (row: PackageRow): string => {
    const parts: string[] = [];

    if (row.rules.diagnoses.length) {
        parts.push(
            `Diagnosis: ${row.rules.diagnoses.map((d) => d.name).join(' or ')}`,
        );
    }

    if (row.rules.sex) {
        parts.push(row.rules.sex === 'female' ? 'Female' : 'Male');
    }

    if (row.rules.minAge !== null && row.rules.maxAge !== null) {
        parts.push(`Age ${row.rules.minAge} to ${row.rules.maxAge}`);
    } else if (row.rules.minAge !== null) {
        parts.push(`Age ${row.rules.minAge}+`);
    } else if (row.rules.maxAge !== null) {
        parts.push(`Age up to ${row.rules.maxAge}`);
    }

    if (row.rules.minBmi !== null && row.rules.maxBmi !== null) {
        parts.push(`BMI ${row.rules.minBmi} to ${row.rules.maxBmi}`);
    } else if (row.rules.minBmi !== null) {
        parts.push(`BMI ${row.rules.minBmi}+`);
    } else if (row.rules.maxBmi !== null) {
        parts.push(`BMI up to ${row.rules.maxBmi}`);
    }

    return parts.length
        ? parts.join(' · ')
        : 'No rules: never suggested automatically';
};
const contentsText = (row: PackageRow): string =>
    row.items
        .map((item) =>
            item.quantity === '1'
                ? item.name
                : `${item.name} × ${item.quantity}`,
        )
        .join(' · ');

// Create and edit share one dialog.
const editing = ref<PackageRow | null>(null);
const dialogOpen = ref(false);
const form = useForm({
    idempotency_key: '',
    lock_version: 0,
    code: '',
    display_name: '',
    doctor_note: '',
    rule_min_age: '' as string | number,
    rule_max_age: '' as string | number,
    rule_sex: '',
    rule_min_bmi: '' as string | number,
    rule_max_bmi: '' as string | number,
    items: [] as FormItem[],
    diagnosis_ids: [] as number[],
});
const openForm = (row: PackageRow | null) => {
    editing.value = row;
    form.clearErrors();
    form.idempotency_key = crypto.randomUUID();
    form.lock_version = row?.lockVersion ?? 0;
    form.code = row?.code ?? '';
    form.display_name = row?.name ?? '';
    form.doctor_note = row?.doctorNote ?? '';
    form.rule_min_age = row?.rules.minAge ?? '';
    form.rule_max_age = row?.rules.maxAge ?? '';
    form.rule_sex = row?.rules.sex ?? '';
    form.rule_min_bmi = row?.rules.minBmi ?? '';
    form.rule_max_bmi = row?.rules.maxBmi ?? '';
    form.items = (row?.items ?? []).map((item) => ({
        type: item.type,
        public_id: item.publicId,
        quantity: item.quantity,
        dosage_amount: item.dosageAmount ?? '',
        dosage_unit: item.dosageUnit ?? '',
        frequency: item.frequency ?? '',
        duration: item.duration ?? '',
        instruction: item.instruction ?? '',
    }));
    form.diagnosis_ids = row?.rules.diagnoses.map((d) => d.id) ?? [];
    dialogOpen.value = true;
};

const allOptions = computed(() => [
    ...props.options.services,
    ...props.options.medicines,
]);
const optionFor = (type: ItemType, publicId: string) =>
    allOptions.value.find(
        (option) => option.type === type && option.publicId === publicId,
    );
const addChoice = ref('');
const addChoices = computed(() => [
    { value: '', label: 'Choose a service or medicine' },
    ...allOptions.value
        .filter(
            (option) =>
                !form.items.some(
                    (item) =>
                        item.type === option.type &&
                        item.public_id === option.publicId,
                ),
        )
        .map((option) => ({
            value: `${option.type}:${option.publicId}`,
            label: `${option.type === 'service' ? 'Service' : 'Medicine'} · ${option.name} (${option.code})`,
        })),
]);
const addItem = (value: string | number) => {
    const [type, publicId] = String(value).split(':') as [ItemType, string];

    if (publicId) {
        form.items.push({
            type,
            public_id: publicId,
            quantity: '1',
            ...blankDirections,
        });
    }

    addChoice.value = '';
};
const sexOptions = [
    { value: '', label: 'Any' },
    { value: 'female', label: 'Female' },
    { value: 'male', label: 'Male' },
];
const toggleDiagnosis = (id: number, checked: boolean) => {
    form.diagnosis_ids = checked
        ? [...form.diagnosis_ids, id]
        : form.diagnosis_ids.filter((value) => value !== id);
};
const itemError = (index: number): string | undefined => {
    const errors = form.errors as Record<string, string>;

    return [
        'public_id',
        'quantity',
        'dosage_amount',
        'dosage_unit',
        'frequency',
        'duration',
        'instruction',
    ]
        .map((key) => errors[`items.${index}.${key}`])
        .find(Boolean);
};

const submit = () => {
    const blankToNull = (value: string | number) =>
        value === '' ? null : value;
    form.transform((data) => ({
        ...data,
        lock_version: editing.value ? data.lock_version : undefined,
        rule_min_age: blankToNull(data.rule_min_age),
        rule_max_age: blankToNull(data.rule_max_age),
        rule_sex: data.rule_sex || null,
        rule_min_bmi: blankToNull(data.rule_min_bmi),
        rule_max_bmi: blankToNull(data.rule_max_bmi),
    }));
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    };

    if (editing.value) {
        form.patch(`/catalogue/packages/${editing.value.publicId}`, options);
    } else {
        form.post('/catalogue/packages', options);
    }
};

// Archive and make active again, each confirmed.
const pendingToggle = ref<PackageRow | null>(null);
const toggleBusy = ref(false);
const toggleError = ref('');
const confirmToggle = () => {
    const row = pendingToggle.value;

    if (!row) {
        return;
    }

    toggleBusy.value = true;
    toggleError.value = '';
    router.post(
        `/catalogue/packages/${row.publicId}/${row.isActive ? 'archive' : 'activate'}`,
        { lock_version: row.lockVersion, idempotency_key: crypto.randomUUID() },
        {
            preserveScroll: true,
            onSuccess: () => {
                pendingToggle.value = null;
            },
            onError: (errors) => {
                toggleError.value =
                    Object.values(errors)[0] ?? 'The package was not changed.';
            },
            onFinish: () => {
                toggleBusy.value = false;
            },
        },
    );
};
</script>

<template>
    <PageFrame width="wide">
        <PageHeader class="text-base" title="Product & service" hide-branch />

        <!-- Owner, 21 Dec 2026: the same page as Medicine and Service, only another tab: the list on the left (search,
             tabs, status, + New) and the chosen package on the right. -->
        <!-- Owner, 28 Dec 2026 (card A): from 1024px the page itself does not scroll; the list scrolls inside its card. -->
        <div
            class="grid min-w-0 gap-4 lg:h-[calc(100dvh-7.375rem)] lg:min-h-[480px] lg:grid-cols-[340px_minmax(0,1fr)] lg:grid-rows-[minmax(0,1fr)]"
        >
            <section
                class="grid min-w-0 content-start gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04] lg:flex lg:min-h-0 lg:flex-col"
                aria-label="Packages"
                data-testid="package-list"
            >
                <Label for="package-search" class="sr-only">Search</Label>
                <Input
                    id="package-search"
                    v-model="search"
                    placeholder="Search name or code"
                    autocomplete="off"
                />
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <InventoryHubTabs hub="setup" current="packages" />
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
                            @click="status = option.value"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs text-muted-foreground tabular-nums">
                        {{ shown.length }} of {{ packages.length }} packages ·
                        {{ activeCount }} active
                    </p>
                    <button
                        v-if="canManage"
                        data-testid="package-new"
                        type="button"
                        class="inline-flex min-h-9 items-center gap-1 rounded-md px-1 text-[13px] font-semibold text-primary hover:text-primary/80 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        @click="openForm(null)"
                    >
                        + New
                    </button>
                </div>
                <EmptyState
                    v-if="packages.length === 0"
                    title="Set up the first package"
                    description="Bundle services and medicines, and choose when doctors are shown it. Then publish its one Self-pay price."
                />
                <EmptyState
                    v-else-if="shown.length === 0"
                    title="No packages match this filter."
                    description="Change the search or status."
                />
                <div
                    v-else
                    class="grid min-w-0 gap-0.5 lg:min-h-0 lg:flex-1 lg:content-start lg:overflow-y-auto lg:overscroll-contain"
                >
                    <button
                        v-for="row in shown"
                        :key="row.publicId"
                        type="button"
                        class="flex min-w-0 items-center gap-2.5 rounded-[10px] px-2 py-2 text-left"
                        :class="
                            row.publicId === selected?.publicId
                                ? 'bg-primary/[0.08]'
                                : 'hover:bg-muted/50'
                        "
                        :aria-pressed="row.publicId === selected?.publicId"
                        :data-testid="`package-row-${row.code}`"
                        @click="selectedId = row.publicId"
                    >
                        <span
                            class="w-[3px] self-stretch rounded-full"
                            :class="
                                row.publicId === selected?.publicId
                                    ? 'bg-primary'
                                    : 'bg-transparent'
                            "
                            aria-hidden="true"
                        />
                        <span class="grid min-w-0 flex-1">
                            <span
                                class="truncate text-[13.5px]"
                                :class="
                                    row.publicId === selected?.publicId
                                        ? 'font-semibold'
                                        : ''
                                "
                                >{{ row.name }}</span
                            >
                            <span
                                class="truncate text-xs text-muted-foreground tabular-nums"
                                >{{ row.code }} · {{ row.items.length }}
                                {{ row.items.length === 1 ? 'item' : 'items' }}
                                · {{ listPrice(row) }}</span
                            >
                        </span>
                        <span
                            v-if="!row.isActive"
                            class="rounded-full bg-muted px-2 py-0.5 text-xs font-semibold text-muted-foreground"
                            >Inactive</span
                        >
                        <span
                            v-else
                            class="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary"
                            >Package</span
                        >
                    </button>
                </div>
            </section>

            <div
                v-if="selected"
                class="grid min-w-0 gap-4 lg:content-start lg:overflow-y-auto lg:overscroll-contain"
            >
                <section
                    class="grid gap-3 rounded-[18px] bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-[18px] dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
                    aria-label="Selected package"
                    data-testid="package-detail"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <div class="text-xs font-semibold text-primary">
                                Package · {{ selected.items.length }}
                                {{
                                    selected.items.length === 1
                                        ? 'item'
                                        : 'items'
                                }}
                                · Self-pay only · no extra discount
                            </div>
                            <h2 class="text-xl font-bold">
                                {{ selected.name }}
                            </h2>
                            <div class="text-xs text-muted-foreground">
                                Code {{ selected.code }} ·
                                {{ contentsText(selected) }}
                            </div>
                        </div>
                        <StatusBadge
                            :status="selected.isActive ? 'active' : 'archived'"
                            :tone="selected.isActive ? 'success' : 'neutral'"
                        />
                    </div>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <div class="rounded-xl bg-card px-3 py-2.5">
                            <div class="text-lg font-bold tabular-nums">
                                {{ listPrice(selected) }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Package price
                            </div>
                        </div>
                        <div class="rounded-xl bg-card px-3 py-2.5">
                            <div class="text-lg font-bold tabular-nums">
                                {{ separatePrice(selected) }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Price if bought separately
                            </div>
                        </div>
                        <div class="rounded-xl bg-card px-3 py-2.5">
                            <div class="text-lg font-bold tabular-nums">
                                {{ selected.items.length }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                Items in the package
                            </div>
                        </div>
                    </div>
                </section>
                <section
                    class="rounded-[18px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
                    aria-label="Package details"
                    data-testid="package-rules"
                >
                    <div class="grid gap-3 p-[18px] text-sm">
                        <div>
                            <div class="text-[15px] font-semibold">
                                Contents
                            </div>
                            <table class="mt-1 w-full table-fixed text-[13px]">
                                <thead>
                                    <tr>
                                        <th
                                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                        >
                                            Item
                                        </th>
                                        <th
                                            class="w-24 px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                        >
                                            Type
                                        </th>
                                        <th
                                            class="w-16 px-1.5 py-[9px] !text-right text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                                        >
                                            Qty
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="item in selected.items"
                                        :key="`${item.type}:${item.publicId}`"
                                        class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                                    >
                                        <td
                                            class="px-1.5 py-[9px] align-middle font-medium"
                                        >
                                            {{ item.name }}
                                            <span
                                                v-if="
                                                    item.type === 'medicine' &&
                                                    directionsText(item)
                                                "
                                                class="block text-xs font-normal text-muted-foreground"
                                                >{{
                                                    directionsText(item)
                                                }}</span
                                            >
                                        </td>
                                        <td
                                            class="px-1.5 py-[9px] align-middle"
                                        >
                                            <span
                                                class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                                :class="
                                                    item.type === 'service'
                                                        ? 'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-[#1a4fa0]/30 dark:text-[#9cc0ff]'
                                                        : 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-[#1d7a3a]/30 dark:text-[#7fe0a0]'
                                                "
                                                >{{
                                                    item.type === 'service'
                                                        ? 'Service'
                                                        : 'Medicine'
                                                }}</span
                                            >
                                        </td>
                                        <td
                                            class="px-1.5 py-[9px] text-right align-middle tabular-nums"
                                        >
                                            × {{ item.quantity }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="grid gap-1.5" data-testid="package-price">
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <div
                                    class="flex items-center gap-2 text-[15px] font-semibold"
                                >
                                    Self-pay price
                                    <span
                                        v-if="cell"
                                        class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                        :class="
                                            cell.current
                                                ? 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-[#1d7a3a]/30 dark:text-[#7fe0a0]'
                                                : 'bg-[#fff4dc] text-[#8a5a00] dark:bg-[#8a5a00]/30 dark:text-[#ffc46b]'
                                        "
                                        >{{
                                            cell.current
                                                ? 'Published'
                                                : 'Not priced yet'
                                        }}</span
                                    >
                                </div>
                                <div v-if="books.length > 1" class="w-44">
                                    <OperationalSelect
                                        id="package-price-book"
                                        v-model="bookId"
                                        label="Price book"
                                        :options="bookOptions"
                                    />
                                </div>
                            </div>
                            <template v-if="cell">
                                <div class="flex justify-between gap-2">
                                    <span>Package price</span>
                                    <span class="font-semibold tabular-nums">{{
                                        cell.current
                                            ? rm(cell.current.amountSen)
                                            : 'Not priced yet'
                                    }}</span>
                                </div>
                                <div
                                    class="flex justify-between gap-2 text-muted-foreground"
                                >
                                    <span>Items bought one by one</span>
                                    <span class="tabular-nums">{{
                                        cell.itemsTotalSen !== null
                                            ? rm(cell.itemsTotalSen)
                                            : '—'
                                    }}</span>
                                </div>
                                <div
                                    v-if="saving !== null"
                                    class="text-xs font-medium"
                                    :class="
                                        saving > 0
                                            ? 'text-success'
                                            : 'text-destructive'
                                    "
                                >
                                    {{
                                        saving > 0
                                            ? `The patient saves ${rm(saving)}`
                                            : 'Not lower than the items bought one by one'
                                    }}
                                </div>
                                <p
                                    v-if="cell.missing.length"
                                    class="text-xs text-destructive"
                                >
                                    Give these items their own Self-pay price
                                    here first: {{ cell.missing.join(', ') }}.
                                </p>
                                <p
                                    v-else-if="canPublish && !selected.isActive"
                                    class="text-xs text-muted-foreground"
                                >
                                    Make the package active before pricing it.
                                </p>
                                <form
                                    v-else-if="canPublish"
                                    class="flex gap-2"
                                    @submit.prevent="startPublish"
                                >
                                    <Label
                                        for="package-price-amount"
                                        class="sr-only"
                                        >New package price in ringgit</Label
                                    >
                                    <Input
                                        id="package-price-amount"
                                        v-model="priceAmount"
                                        inputmode="decimal"
                                        placeholder="0.00"
                                        class="h-11 w-40 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] lg:h-[34px] dark:border-white/25"
                                    />
                                    <Button
                                        type="submit"
                                        size="sm"
                                        class="min-h-11 rounded-full px-3 text-xs font-semibold lg:min-h-0"
                                        data-testid="package-price-publish"
                                        >Publish price</Button
                                    >
                                </form>
                                <InputError :message="priceError" />
                            </template>
                            <p v-else class="text-xs text-muted-foreground">
                                No Self-pay price book for this branch.
                            </p>
                        </div>
                        <div>
                            <div class="text-[15px] font-semibold">
                                Suggest to doctors when
                            </div>
                            <div>{{ ruleText(selected) }}</div>
                        </div>
                        <div v-if="selected.doctorNote">
                            <div class="text-[15px] font-semibold">
                                Note for the doctor
                            </div>
                            <div>{{ selected.doctorNote }}</div>
                        </div>
                        <div v-if="canManage" class="flex gap-2">
                            <Button
                                size="sm"
                                class="min-h-11 rounded-full px-3 text-xs font-semibold lg:min-h-0"
                                variant="outline"
                                data-testid="package-edit"
                                @click="openForm(selected)"
                                >Edit package</Button
                            >
                            <Button
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full px-3 text-xs font-semibold lg:min-h-0"
                                :class="
                                    selected.isActive ? 'text-destructive' : ''
                                "
                                @click="pendingToggle = selected"
                                >{{
                                    selected.isActive
                                        ? 'Archive'
                                        : 'Make active'
                                }}</Button
                            >
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <Dialog v-model:open="dialogOpen">
            <DialogContent class="confirm-card form-card sm:max-w-[768px]">
                <DialogTitle>{{
                    editing ? `Edit ${editing.code}` : 'New package'
                }}</DialogTitle>
                <ConfirmHero
                    label="Package"
                    :value="form.display_name || 'New package'"
                    detail="Only doctors see suggestions"
                />
                <div class="form-panel">
                    <DialogDescription
                        >What is inside, and when doctors are shown it. Only
                        doctors see suggestions.</DialogDescription
                    >
                    <form
                        id="package-form"
                        class="grid gap-5"
                        @submit.prevent="submit"
                    >
                        <div class="grid gap-3 sm:grid-cols-[160px_1fr]">
                            <div class="grid gap-1.5">
                                <Label for="package-code">Code</Label>
                                <Input
                                    id="package-code"
                                    v-model="form.code"
                                    placeholder="PKG-HTN"
                                    maxlength="32"
                                />
                                <InputError :message="form.errors.code" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="package-name">Package name</Label>
                                <Input
                                    id="package-name"
                                    v-model="form.display_name"
                                    placeholder="Hypertension check package"
                                    maxlength="120"
                                />
                                <InputError
                                    :message="form.errors.display_name"
                                />
                            </div>
                        </div>

                        <fieldset class="grid gap-2">
                            <legend class="mb-1 text-sm font-semibold">
                                Contents
                            </legend>
                            <div
                                v-for="(item, index) in form.items"
                                :key="`${item.type}:${item.public_id}`"
                                class="grid gap-1"
                            >
                                <div class="flex items-center gap-2">
                                    <span
                                        class="min-w-0 flex-1 truncate text-sm"
                                        >{{
                                            optionFor(item.type, item.public_id)
                                                ?.name ?? 'No longer active'
                                        }}
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >·
                                            {{
                                                item.type === 'service'
                                                    ? 'Service'
                                                    : 'Medicine'
                                            }}</span
                                        ></span
                                    >
                                    <Label
                                        :for="`package-qty-${index}`"
                                        class="sr-only"
                                        >Quantity</Label
                                    >
                                    <Input
                                        :id="`package-qty-${index}`"
                                        v-model="item.quantity"
                                        class="w-20"
                                        inputmode="decimal"
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        :aria-label="`Remove ${optionFor(item.type, item.public_id)?.name ?? 'item'}`"
                                        @click="form.items.splice(index, 1)"
                                        >Remove</Button
                                    >
                                </div>
                                <div
                                    v-if="item.type === 'medicine'"
                                    class="grid grid-cols-2 gap-1.5 sm:grid-cols-6"
                                    :data-testid="`package-directions-${index}`"
                                >
                                    <Input
                                        v-model="item.dosage_amount"
                                        aria-label="Dose amount"
                                        placeholder="Dose"
                                        inputmode="decimal"
                                    />
                                    <Input
                                        v-model="item.dosage_unit"
                                        aria-label="Dose unit"
                                        placeholder="Unit (tablet)"
                                    />
                                    <Input
                                        v-model="item.frequency"
                                        class="sm:col-span-2"
                                        aria-label="How often"
                                        placeholder="How often"
                                    />
                                    <Input
                                        v-model="item.duration"
                                        class="sm:col-span-2"
                                        aria-label="How long"
                                        placeholder="How long"
                                    />
                                    <Input
                                        v-model="item.instruction"
                                        class="col-span-2 sm:col-span-6"
                                        aria-label="Instruction"
                                        placeholder="Instruction (empty uses the medicine's own default)"
                                    />
                                </div>
                                <InputError :message="itemError(index)" />
                            </div>
                            <OperationalSelect
                                id="package-add-item"
                                v-model="addChoice"
                                label="Add a service or medicine"
                                :options="addChoices"
                                @update:model-value="addItem"
                            />
                            <InputError :message="form.errors.items" />
                        </fieldset>

                        <fieldset class="grid gap-3">
                            <legend class="mb-1 text-sm font-semibold">
                                Suggest to doctors when
                            </legend>
                            <p class="-mt-2 text-xs text-muted-foreground">
                                Every rule you fill in must match. With no rules
                                the package is never suggested automatically.
                            </p>
                            <div class="grid gap-3 sm:grid-cols-5">
                                <div class="grid gap-1.5">
                                    <Label for="package-min-age"
                                        >Age from</Label
                                    >
                                    <Input
                                        id="package-min-age"
                                        v-model="form.rule_min_age"
                                        inputmode="numeric"
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="package-max-age">Age to</Label>
                                    <Input
                                        id="package-max-age"
                                        v-model="form.rule_max_age"
                                        inputmode="numeric"
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label id="package-sex-label">Sex</Label>
                                    <OperationalSelect
                                        id="package-sex"
                                        v-model="form.rule_sex"
                                        label="Sex"
                                        labelledby="package-sex-label"
                                        :options="sexOptions"
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="package-min-bmi"
                                        >BMI from</Label
                                    >
                                    <Input
                                        id="package-min-bmi"
                                        v-model="form.rule_min_bmi"
                                        inputmode="decimal"
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="package-max-bmi">BMI to</Label>
                                    <Input
                                        id="package-max-bmi"
                                        v-model="form.rule_max_bmi"
                                        inputmode="decimal"
                                    />
                                </div>
                            </div>
                            <InputError
                                :message="
                                    form.errors.rule_min_age ??
                                    form.errors.rule_max_age ??
                                    form.errors.rule_sex ??
                                    form.errors.rule_min_bmi ??
                                    form.errors.rule_max_bmi
                                "
                            />
                            <div class="grid gap-1.5">
                                <span class="text-sm font-medium"
                                    >Diagnoses (any one of them)</span
                                >
                                <p
                                    v-if="options.diagnoses.length === 0"
                                    class="text-xs text-muted-foreground"
                                >
                                    No approved diagnoses yet. They come from
                                    Consultation settings.
                                </p>
                                <div
                                    v-else
                                    class="flex max-h-40 flex-wrap gap-2 overflow-y-auto"
                                >
                                    <label
                                        v-for="diagnosis in options.diagnoses"
                                        :key="diagnosis.id"
                                        class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="
                                                form.diagnosis_ids.includes(
                                                    diagnosis.id,
                                                )
                                            "
                                            @change="
                                                toggleDiagnosis(
                                                    diagnosis.id,
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).checked,
                                                )
                                            "
                                        />
                                        {{ diagnosis.name }}
                                    </label>
                                </div>
                                <InputError
                                    :message="form.errors.diagnosis_ids"
                                />
                            </div>
                        </fieldset>

                        <div class="grid gap-1.5">
                            <Label for="package-note"
                                >Note for the doctor (optional)</Label
                            >
                            <Input
                                id="package-note"
                                v-model="form.doctor_note"
                                maxlength="500"
                                placeholder="Fasting 8 hours before the blood test"
                            />
                            <InputError :message="form.errors.doctor_note" />
                        </div>
                        <InputError
                            :message="
                                (form.errors as Record<string, string>)
                                    .lock_version ??
                                (form.errors as Record<string, string>).package
                            "
                        />
                    </form>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        @click="dialogOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="package-form"
                        :disabled="form.processing"
                        data-testid="package-save"
                        >{{
                            form.processing ? 'Saving…' : 'Save package'
                        }}</Button
                    >
                </div></DialogContent
            >
        </Dialog>

        <OperationalConfirmDialog
            :open="pendingPrice !== null"
            :title="
                pendingPrice?.confirmNotLower
                    ? 'Not lower than the items'
                    : 'Publish this price?'
            "
            :description="pendingPrice?.message ?? ''"
            :hero="{
                label: 'New package price',
                value: rm(pendingPrice?.amountSen ?? 0),
                detail: `${selected?.name ?? ''} · ${book?.name ?? ''}`,
            }"
            :confirm-label="
                pendingPrice?.confirmNotLower ? 'Publish anyway' : 'Publish'
            "
            :destructive="pendingPrice?.confirmNotLower ?? false"
            :processing="priceBusy"
            @update:open="
                (open) => {
                    if (!open) pendingPrice = null;
                }
            "
            @confirm="sendPublish"
        />

        <OperationalConfirmDialog
            :open="pendingToggle !== null"
            :title="
                pendingToggle?.isActive
                    ? 'Archive this package?'
                    : 'Make this package active?'
            "
            :description="
                pendingToggle?.isActive
                    ? 'It will no longer be suggested to doctors. You can make it active again later.'
                    : 'It will be suggested to doctors again when its rules match.'
            "
            :hero="{
                label: 'Package',
                value: pendingToggle?.name,
                detail: pendingToggle?.isActive
                    ? 'Now suggested to doctors'
                    : 'Now archived',
            }"
            :confirm-label="pendingToggle?.isActive ? 'Archive' : 'Make active'"
            :destructive="pendingToggle?.isActive ?? false"
            :processing="toggleBusy"
            :error="toggleError"
            @update:open="
                (open) => {
                    if (!open) pendingToggle = null;
                }
            "
            @confirm="confirmToggle"
        />
    </PageFrame>
</template>
