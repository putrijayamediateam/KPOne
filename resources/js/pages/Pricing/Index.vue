<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Ellipsis } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PricesTabs from '@/components/pricing/PricesTabs.vue';
import { Button } from '@/components/ui/button';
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
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import { rmToSen } from '@/lib/money';

type ChargeRow = {
    publicId: string;
    code: string;
    displayName: string;
    type: 'consultation' | 'medicine' | 'service';
    unit: string;
    isActive: boolean;
    currentPrice: {
        priceBookPublicId: string;
        // CAT-6: null when the only prices for this charge start later.
        amountSen: number | null;
        version: number;
    } | null;
    scheduledPrice?: {
        amountSen: number;
        effectiveAt: string;
        effectiveLabel: string;
    } | null;
};
type PriceBookRow = {
    publicId: string;
    name: string;
    currency: string;
    branchId: number | null;
    scopeKey: string;
    isActive: boolean;
    isPanel: boolean;
};

const props = defineProps<{
    canPublish: boolean;
    branches: Array<{ id: number; name: string }>;
    medicines: Array<{ publicId: string; displayName: string; code: string }>;
    services: Array<{ publicId: string; displayName: string; code: string }>;
    priceBooks: PriceBookRow[];
    charges: ChargeRow[];
}>();

const page = usePage<{ branchContext?: { active?: { id: number } | null } }>();
const activeBranchId = page.props.branchContext?.active?.id ?? null;

const bookOptions = () => [
    { value: '', label: 'Select a price book' },
    ...props.priceBooks
        .filter((book) => book.isActive && !book.isPanel)
        .map((book) => ({
            value: book.publicId,
            label: `${book.name} (${book.branchId === null ? 'Organisation-wide' : 'Branch'})`,
        })),
];

// Prices hub (owner, 9 Dec 2026): the two create forms open from the header buttons instead of sitting open.
const openForm = ref<'book' | 'charge' | null>(null);
const toggleForm = (form: 'book' | 'charge') => {
    openForm.value = openForm.value === form ? null : form;
};

const bookForm = useForm({ branch_id: '', name: '', currency: 'MYR' });
const submitBook = () => {
    bookForm.post('/pricing/price-books', {
        preserveScroll: true,
        onSuccess: () => {
            bookForm.reset();
            openForm.value = null;
        },
    });
};
// The domain service rejects a duplicate Price Book scope with a
// ValidationException keyed on a synthetic 'scope' field, which has no
// corresponding form input, so it is read via a loose cast rather than
// bookForm.errors (typed strictly to branch_id/name/currency).
const bookScopeError = () =>
    (bookForm.errors as Record<string, string | undefined>).scope ??
    bookForm.errors.branch_id;

const chargeTypeOptions = [
    { value: 'consultation', label: 'Consultation' },
    { value: 'medicine', label: 'Medicine' },
    { value: 'service', label: 'Clinical service' },
];
const chargeForm = useForm({
    type: 'consultation' as 'consultation' | 'medicine' | 'service',
    medicine_public_id: '',
    service_public_id: '',
    code: '',
    display_name: '',
});
const sourceOptions = () =>
    chargeForm.type === 'medicine'
        ? props.medicines.map((m) => ({
              value: m.publicId,
              label: `${m.code} · ${m.displayName}`,
          }))
        : chargeForm.type === 'service'
          ? props.services.map((s) => ({
                value: s.publicId,
                label: `${s.code} · ${s.displayName}`,
            }))
          : [];
const submitCharge = () => {
    chargeForm
        .transform(
            ({ type, medicine_public_id, service_public_id, ...rest }) => ({
                type,
                ...rest,
                ...(type === 'medicine' ? { medicine_public_id } : {}),
                ...(type === 'service' ? { service_public_id } : {}),
            }),
        )
        .post('/pricing/charges', {
            preserveScroll: true,
            onSuccess: () => {
                chargeForm.reset();
                openForm.value = null;
            },
        });
};

const publishForms = reactive<
    Record<
        string,
        { priceBook: string; amount: string; busy: boolean; error: string }
    >
>({});
const publishForm = (charge: ChargeRow) => {
    if (!publishForms[charge.publicId]) {
        publishForms[charge.publicId] = {
            // Panel prices are not published here; they change by proposal.
            priceBook: props.priceBooks.some(
                (book) =>
                    book.isPanel &&
                    book.publicId === charge.currentPrice?.priceBookPublicId,
            )
                ? ''
                : (charge.currentPrice?.priceBookPublicId ?? ''),
            amount:
                charge.currentPrice && charge.currentPrice.amountSen !== null
                    ? (charge.currentPrice.amountSen / 100).toFixed(2)
                    : '',
            busy: false,
            error: '',
        };
    }

    return publishForms[charge.publicId];
};
const emptyAmountMessage = 'Enter an amount. Type 0.00 if this is free.';
// Returns the amount in sen when the form is ready to publish, otherwise sets the message and returns null.
const readyToPublish = (charge: ChargeRow): number | null => {
    const state = publishForm(charge);

    if (!activeBranchId) {
        state.error = 'Select an active branch before publishing a price.';

        return null;
    }

    // CAT-1b: an empty box is never read as RM 0.00; a typed 0.00 is allowed.
    // The server refuses an empty amount with the same message.
    const amountSen = rmToSen(state.amount);

    if (amountSen === null) {
        state.error = emptyAmountMessage;

        return null;
    }

    if (!state.priceBook || !Number.isFinite(amountSen) || amountSen < 0) {
        state.error = 'Select a price book and enter a valid amount.';

        return null;
    }

    return amountSen;
};
// Owner decision 2026-11-29: the button stays quiet while the amount is the one already published in that price book;
// the server refuses it too (PricePublicationService::UNCHANGED_AMOUNT_MESSAGE).
const unchanged = (charge: ChargeRow) => {
    const state = publishForm(charge);
    const current = charge.currentPrice;

    return (
        current !== null &&
        current.amountSen !== null &&
        current.priceBookPublicId === state.priceBook &&
        rmToSen(state.amount) === current.amountSen
    );
};
// Owner decision 2026-11-29: ask before a price is published.
const pendingPublish = ref<ChargeRow | null>(null);
const askPublish = (charge: ChargeRow) => {
    publishForm(charge).error = '';

    if (readyToPublish(charge) !== null) {
        pendingPublish.value = charge;
    }
};
const pendingHero = computed(() => {
    const charge = pendingPublish.value;

    if (!charge) {
        return undefined;
    }

    const state = publishForm(charge);
    const book =
        props.priceBooks.find((item) => item.publicId === state.priceBook)
            ?.name ?? 'the selected price book';

    return {
        label: 'New price',
        value: `RM ${((rmToSen(state.amount) ?? 0) / 100).toFixed(2)}`,
        detail: `${charge.displayName} · ${book}`,
    };
});
const pendingText = computed(() => {
    const current = pendingPublish.value?.currentPrice;
    const now =
        pendingPublish.value &&
        current &&
        current.amountSen !== null &&
        current.priceBookPublicId ===
            publishForm(pendingPublish.value).priceBook
            ? `Current price: RM ${(current.amountSen / 100).toFixed(2)}. `
            : '';

    return `${now}This adds a new price version that billing uses from now. Earlier versions stay in the price history.`;
});
const confirmPublish = () => {
    const charge = pendingPublish.value;
    pendingPublish.value = null;

    if (charge) {
        publish(charge);
    }
};
const publish = (charge: ChargeRow) => {
    const state = publishForm(charge);
    const amountSen = readyToPublish(charge);

    if (amountSen === null) {
        return;
    }

    state.busy = true;
    state.error = '';
    router.post(
        `/pricing/charges/${charge.publicId}/publish`,
        {
            price_book_public_id: state.priceBook,
            amount_sen: amountSen,
            expected_version: charge.currentPrice?.version ?? 0,
            expected_branch_id: activeBranchId,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                state.error =
                    Object.values(errors)[0] ??
                    'The price could not be published.';
            },
            onFinish: () => {
                state.busy = false;
            },
        },
    );
};

// Prices hub layout B: search, type and the count chips narrow the list on this page only; nothing is sent.
const search = ref('');
const typeFilter = ref('');
const show = ref<'all' | 'active' | 'inactive' | 'no_price'>('all');
const showOptions = computed(() => [
    { key: 'all' as const, label: 'All', count: props.charges.length },
    {
        key: 'active' as const,
        label: 'Active',
        count: props.charges.filter((charge) => charge.isActive).length,
    },
    {
        key: 'inactive' as const,
        label: 'Inactive',
        count: props.charges.filter((charge) => !charge.isActive).length,
    },
    {
        key: 'no_price' as const,
        label: 'No price',
        count: props.charges.filter((charge) => charge.currentPrice === null)
            .length,
    },
]);
const shownCharges = computed(() => {
    const words = search.value.trim().toLowerCase();

    return props.charges.filter(
        (charge) =>
            (show.value === 'all' ||
                (show.value === 'active' && charge.isActive) ||
                (show.value === 'inactive' && !charge.isActive) ||
                (show.value === 'no_price' && charge.currentPrice === null)) &&
            (!typeFilter.value || charge.type === typeFilter.value) &&
            (!words ||
                charge.displayName.toLowerCase().includes(words) ||
                charge.code.toLowerCase().includes(words)),
    );
});
const filtered = computed(
    () => !!search.value.trim() || !!typeFilter.value || show.value !== 'all',
);
const clearFilters = () => {
    search.value = '';
    typeFilter.value = '';
    show.value = 'all';
};
const emptyMessage = computed(() =>
    filtered.value
        ? 'No charges match. Change the search, type or filter.'
        : 'No charge definitions yet. Create one with the New charge button to start pricing.',
);

// Wide screens: a selected charge drives the side panel; the price book pills above the list set its book.
const selectedChargeId = ref<string | null>(props.charges[0]?.publicId ?? null);
const selectedCharge = computed(
    () =>
        shownCharges.value.find((c) => c.publicId === selectedChargeId.value) ??
        shownCharges.value[0] ??
        null,
);
const bookScope = (book: PriceBookRow) =>
    book.isPanel
        ? book.branchId === null
            ? 'All Panels'
            : 'One Panel'
        : book.branchId === null
          ? 'All branches'
          : 'Branch book';
const pickBook = (book: PriceBookRow) => {
    if (book.isPanel || !book.isActive || !selectedCharge.value) {
        return;
    }

    publishForm(selectedCharge.value).priceBook = book.publicId;
};
const typeLabel = (type: ChargeRow['type']) =>
    chargeTypeOptions.find((option) => option.value === type)?.label ?? type;
const priceText = (charge: ChargeRow) =>
    charge.currentPrice && charge.currentPrice.amountSen !== null
        ? `RM ${(charge.currentPrice.amountSen / 100).toFixed(2)}`
        : '—';

// CAT-6 (Daniel): a price scheduled for later shows as a muted second line under "Current price".
const scheduledText = (charge: ChargeRow) => {
    const next = charge.scheduledPrice;

    if (!next) {
        return null;
    }

    // The server formats the date in the active branch's time zone.
    return `From ${next.effectiveLabel}: RM ${(next.amountSen / 100).toFixed(2)}`;
};

const toggleCharge = (charge: ChargeRow) => {
    router.post(
        `/pricing/charges/${charge.publicId}/${charge.isActive ? 'deactivate' : 'activate'}`,
        {},
        { preserveScroll: true },
    );
};
</script>

<template>
    <Head title="Pricing" />
    <PageFrame>
        <PageHeader
            title="Pricing"
            description="Charges, price books and the Self-pay prices billing uses."
        >
            <template #actions>
                <Button
                    variant="outline"
                    size="sm"
                    class="max-lg:min-h-11"
                    :aria-expanded="openForm === 'book'"
                    aria-controls="pricing-new-form"
                    data-action="new-price-book"
                    @click="toggleForm('book')"
                    >New price book</Button
                >
                <Button
                    size="sm"
                    class="max-lg:min-h-11"
                    :aria-expanded="openForm === 'charge'"
                    aria-controls="pricing-new-form"
                    data-action="new-charge"
                    @click="toggleForm('charge')"
                    >New charge</Button
                >
            </template>
        </PageHeader>

        <PricesTabs current="pricing" />

        <details
            class="group rounded-2xl bg-card px-4 py-3 text-sm shadow-card dark:ring-1 dark:ring-white/5"
            data-testid="panel-price-note"
        >
            <summary
                class="flex min-h-9 cursor-pointer items-center gap-2 font-medium marker:content-none max-lg:min-h-11"
            >
                How Panel prices change
                <span
                    aria-hidden="true"
                    class="text-muted-foreground transition-transform group-open:rotate-90"
                    >›</span
                >
            </summary>
            <p class="mt-1 text-muted-foreground">
                Current price is the Self-pay price. Panel prices are changed by
                proposal. A Panel Officer proposes them in Clinic Management,
                Panel price changes.
            </p>
        </details>

        <section
            v-if="openForm"
            id="pricing-new-form"
            class="grid min-w-0 gap-4 md:grid-cols-2"
            aria-label="New price book and charge definition"
        >
            <div
                v-if="openForm === 'book'"
                class="min-w-0 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            >
                <h2 class="text-sm font-semibold">New price book</h2>
                <form class="mt-3 grid gap-3" @submit.prevent="submitBook">
                    <div class="grid gap-2">
                        <Label id="book-scope-label" for="book-scope"
                            >Scope</Label
                        >
                        <OperationalSelect
                            id="book-scope"
                            v-model="bookForm.branch_id"
                            label="Scope"
                            labelledby="book-scope-label"
                            :invalid="!!bookScopeError()"
                            :options="[
                                { value: '', label: 'Organisation-wide' },
                                ...branches.map((b) => ({
                                    value: String(b.id),
                                    label: b.name,
                                })),
                            ]"
                        />
                        <InputError :message="bookScopeError()" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="book-name">Name *</Label>
                        <Input
                            id="book-name"
                            v-model="bookForm.name"
                            autocomplete="off"
                            maxlength="150"
                            aria-required="true"
                            :aria-invalid="!!bookForm.errors.name || undefined"
                        />
                        <InputError :message="bookForm.errors.name" />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            class="max-lg:min-h-11"
                            :disabled="bookForm.processing"
                            >Create price book</Button
                        >
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="max-lg:min-h-11"
                            @click="openForm = null"
                            >Cancel</Button
                        >
                    </div>
                </form>
            </div>

            <div
                v-if="openForm === 'charge'"
                class="min-w-0 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            >
                <h2 class="text-sm font-semibold">New charge definition</h2>
                <form class="mt-3 grid gap-3" @submit.prevent="submitCharge">
                    <div class="grid gap-2">
                        <Label id="charge-type-label" for="charge-type"
                            >Type</Label
                        >
                        <OperationalSelect
                            id="charge-type"
                            v-model="chargeForm.type"
                            label="Type"
                            labelledby="charge-type-label"
                            :invalid="!!chargeForm.errors.type"
                            :options="chargeTypeOptions"
                        />
                        <InputError :message="chargeForm.errors.type" />
                    </div>
                    <div
                        v-if="chargeForm.type === 'medicine'"
                        class="grid gap-2"
                    >
                        <Label id="charge-medicine-label" for="charge-medicine"
                            >Medicine *</Label
                        >
                        <OperationalSelect
                            id="charge-medicine"
                            v-model="chargeForm.medicine_public_id"
                            label="Medicine"
                            labelledby="charge-medicine-label"
                            :invalid="!!chargeForm.errors.medicine_public_id"
                            :options="sourceOptions()"
                        />
                        <InputError
                            :message="chargeForm.errors.medicine_public_id"
                        />
                    </div>
                    <div
                        v-else-if="chargeForm.type === 'service'"
                        class="grid gap-2"
                    >
                        <Label id="charge-service-label" for="charge-service"
                            >Clinical service *</Label
                        >
                        <OperationalSelect
                            id="charge-service"
                            v-model="chargeForm.service_public_id"
                            label="Clinical service"
                            labelledby="charge-service-label"
                            :invalid="!!chargeForm.errors.service_public_id"
                            :options="sourceOptions()"
                        />
                        <InputError
                            :message="chargeForm.errors.service_public_id"
                        />
                    </div>
                    <div class="grid gap-2">
                        <Label for="charge-code">Code *</Label>
                        <Input
                            id="charge-code"
                            v-model="chargeForm.code"
                            autocomplete="off"
                            maxlength="64"
                            aria-required="true"
                            :aria-invalid="
                                !!chargeForm.errors.code || undefined
                            "
                        />
                        <InputError :message="chargeForm.errors.code" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="charge-display-name">Display name *</Label>
                        <Input
                            id="charge-display-name"
                            v-model="chargeForm.display_name"
                            autocomplete="off"
                            maxlength="500"
                            aria-required="true"
                            :aria-invalid="
                                !!chargeForm.errors.display_name || undefined
                            "
                        />
                        <InputError :message="chargeForm.errors.display_name" />
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            class="max-lg:min-h-11"
                            :disabled="chargeForm.processing"
                            >Create charge definition</Button
                        >
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="max-lg:min-h-11"
                            @click="openForm = null"
                            >Cancel</Button
                        >
                    </div>
                </form>
            </div>
        </section>

        <section
            class="flex min-w-0 flex-wrap items-end gap-3"
            aria-label="Find a charge"
        >
            <div class="grid w-full gap-2 sm:w-64">
                <Label for="pricing-search">Search</Label>
                <Input
                    id="pricing-search"
                    v-model="search"
                    type="search"
                    placeholder="Code or name"
                    autocomplete="off"
                    maxlength="100"
                />
            </div>
            <div class="grid w-full gap-2 sm:w-48">
                <Label id="pricing-type-label" for="pricing-type">Type</Label>
                <OperationalSelect
                    id="pricing-type"
                    v-model="typeFilter"
                    label="Type"
                    labelledby="pricing-type-label"
                    :options="[
                        { value: '', label: 'All types' },
                        ...chargeTypeOptions,
                    ]"
                />
            </div>
            <div
                role="group"
                aria-label="Show"
                class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
                data-testid="pricing-strip"
            >
                <SlidingPill />
                <button
                    v-for="option in showOptions"
                    :key="option.key"
                    type="button"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11 lg:min-h-9"
                    :class="
                        show === option.key
                            ? 'bg-card text-foreground shadow-card'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="show === option.key"
                    @click="show = option.key"
                >
                    {{ option.label }}
                    <span
                        class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                        >{{ option.count }}</span
                    >
                </button>
            </div>
            <Button
                v-if="filtered"
                variant="ghost"
                size="sm"
                class="max-lg:min-h-11"
                @click="clearFilters"
                >Clear</Button
            >
        </section>
        <p class="sr-only" aria-live="polite">
            {{ shownCharges.length }} of {{ charges.length }} charges shown.
        </p>

        <section
            class="hidden min-w-0 flex-wrap items-center gap-2 xl:flex"
            aria-label="Price books"
            data-testid="price-books"
        >
            <h2 class="mr-1 text-[13px] font-semibold text-muted-foreground">
                Price books
            </h2>
            <button
                v-for="book in priceBooks"
                :key="book.publicId"
                type="button"
                class="inline-flex min-h-9 max-w-72 items-center gap-2 rounded-full px-3.5 text-left text-[13px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                :class="
                    selectedCharge &&
                    publishForm(selectedCharge).priceBook === book.publicId
                        ? 'bg-primary text-primary-foreground'
                        : 'bg-card shadow-card hover:bg-accent dark:ring-1 dark:ring-white/5'
                "
                :aria-pressed="
                    !!selectedCharge &&
                    publishForm(selectedCharge).priceBook === book.publicId
                "
                :disabled="book.isPanel || !book.isActive"
                :title="
                    book.isPanel
                        ? 'Panel prices change by proposal'
                        : !book.isActive
                          ? 'Inactive price book'
                          : undefined
                "
                @click="pickBook(book)"
            >
                <span class="truncate font-medium">{{ book.name }}</span>
                <span class="shrink-0 text-[12px] opacity-75">{{
                    book.isActive ? bookScope(book) : 'Inactive'
                }}</span>
            </button>
            <span class="text-[12.5px] text-muted-foreground"
                >Billing uses the branch book first, then the organisation
                book.</span
            >
        </section>

        <div
            class="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,1fr)_340px] xl:items-start"
        >
            <div class="grid min-w-0 gap-4">
                <section
                    class="grid gap-3 md:hidden"
                    aria-label="Charge definitions"
                >
                    <h2 class="text-sm font-semibold">Charge definitions</h2>
                    <EmptyState
                        v-if="charges.length === 0"
                        title="No charge definitions yet."
                        description="Create one with the New charge button to start pricing."
                    />
                    <EmptyState
                        v-else-if="shownCharges.length === 0"
                        title="No charges match."
                        description="Change the search, type or filter."
                    />
                    <article
                        v-for="charge in shownCharges"
                        :key="charge.publicId"
                        class="grid min-w-0 gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                        data-testid="charge-card"
                    >
                        <div
                            class="flex min-w-0 items-start justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <h3 class="font-medium break-words">
                                    {{ charge.displayName }}
                                </h3>
                                <p
                                    class="text-xs break-words text-muted-foreground"
                                >
                                    {{ charge.code }} ·
                                    {{ typeLabel(charge.type) }}
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                <StatusBadge
                                    :status="
                                        charge.isActive ? 'active' : 'inactive'
                                    "
                                    :tone="
                                        charge.isActive ? 'success' : 'neutral'
                                    "
                                />
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            class="min-h-11 min-w-11"
                                            :aria-label="`More actions for ${charge.displayName}`"
                                            data-action="charge-card-menu"
                                        >
                                            <Ellipsis
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        class="w-48"
                                    >
                                        <DropdownMenuItem
                                            class="min-h-11"
                                            @select="toggleCharge(charge)"
                                            >{{
                                                charge.isActive
                                                    ? 'Deactivate'
                                                    : 'Activate'
                                            }}</DropdownMenuItem
                                        >
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>
                        <div
                            class="flex items-start justify-between gap-3 text-sm"
                        >
                            <span class="text-muted-foreground"
                                >Current price</span
                            >
                            <span class="text-right font-medium tabular-nums"
                                ><StatusBadge
                                    v-if="charge.currentPrice === null"
                                    status="no_price"
                                    label="No price"
                                    tone="warning"
                                    class="mr-1.5"
                                />{{ priceText(charge) }}
                                <span
                                    v-if="scheduledText(charge)"
                                    class="block text-xs font-normal text-muted-foreground"
                                    data-testid="scheduled-price"
                                    >{{ scheduledText(charge) }}</span
                                ></span
                            >
                        </div>
                        <div v-if="canPublish" class="grid gap-3">
                            <div class="grid gap-2">
                                <Label :for="`m-book-${charge.publicId}`"
                                    >Price book *</Label
                                >
                                <OperationalSelect
                                    :id="`m-book-${charge.publicId}`"
                                    v-model="publishForm(charge).priceBook"
                                    :label="`Price book for ${charge.displayName}`"
                                    :options="bookOptions()"
                                    trigger-class="h-auto min-h-11 py-1.5 data-[size=default]:h-auto text-left whitespace-normal md:min-h-9 *:data-[slot=select-value]:line-clamp-2 *:data-[slot=select-value]:[overflow-wrap:anywhere]"
                                    :content-avoid-collisions="false"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label :for="`m-amount-${charge.publicId}`"
                                    >Amount (RM) *</Label
                                >
                                <Input
                                    :id="`m-amount-${charge.publicId}`"
                                    :aria-describedby="
                                        publishForm(charge).error
                                            ? `m-amount-error-${charge.publicId}`
                                            : undefined
                                    "
                                    v-model="publishForm(charge).amount"
                                    :aria-label="`Amount (RM) for ${charge.displayName}`"
                                    aria-required="true"
                                    :aria-invalid="
                                        !!publishForm(charge).error || undefined
                                    "
                                    inputmode="decimal"
                                    placeholder="e.g. 25.00"
                                />
                            </div>
                            <p
                                v-if="publishForm(charge).error"
                                :id="`m-amount-error-${charge.publicId}`"
                                class="text-xs text-destructive"
                                role="alert"
                            >
                                {{ publishForm(charge).error }}
                            </p>
                            <Button
                                class="min-h-11 w-full"
                                variant="outline"
                                :disabled="
                                    publishForm(charge).busy ||
                                    unchanged(charge)
                                "
                                @click="askPublish(charge)"
                                :title="
                                    unchanged(charge)
                                        ? 'Same as the current price'
                                        : undefined
                                "
                            >
                                {{
                                    publishForm(charge).busy
                                        ? 'Publishing…'
                                        : 'Publish price'
                                }}
                            </Button>
                        </div>
                        <Button
                            variant="ghost"
                            class="min-h-11 w-full"
                            as-child
                            data-action="price-history"
                        >
                            <Link
                                :href="`/pricing/charges/${charge.publicId}/history`"
                                :aria-label="`Price history for ${charge.displayName}`"
                                >Price history</Link
                            >
                        </Button>
                    </article>
                </section>

                <div class="hidden min-w-0 md:block">
                    <OperationalTable
                        label="Charge definitions"
                        class="xl:[&_table]:min-w-0! [&_td]:align-top"
                        :columns="canPublish ? 5 : 4"
                        :empty="shownCharges.length === 0"
                        :empty-message="emptyMessage"
                    >
                        <template #head>
                            <tr>
                                <th>Charge</th>
                                <th class="xl:hidden">Type</th>
                                <th class="text-right">Current price</th>
                                <th v-if="canPublish" class="xl:hidden">
                                    Publish price
                                </th>
                                <th class="text-right">Status</th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="charge in shownCharges"
                                :key="charge.publicId"
                                class="cursor-pointer hover:bg-muted/40"
                                :class="
                                    selectedCharge?.publicId === charge.publicId
                                        ? 'xl:row-chosen'
                                        : ''
                                "
                                @click="selectedChargeId = charge.publicId"
                            >
                                <td>
                                    <div
                                        class="font-medium"
                                        :class="
                                            selectedCharge?.publicId ===
                                            charge.publicId
                                                ? 'xl:font-semibold'
                                                : ''
                                        "
                                    >
                                        {{ charge.displayName }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ charge.code
                                        }}<span class="hidden xl:inline">
                                            · {{ typeLabel(charge.type) }}</span
                                        >
                                    </div>
                                </td>
                                <td class="xl:hidden">
                                    {{ typeLabel(charge.type) }}
                                </td>
                                <td class="text-right tabular-nums">
                                    <span class="whitespace-nowrap">{{
                                        priceText(charge)
                                    }}</span>
                                    <StatusBadge
                                        v-if="charge.currentPrice === null"
                                        status="no_price"
                                        label="No price"
                                        tone="warning"
                                        class="mt-1"
                                    />
                                    <span
                                        v-if="scheduledText(charge)"
                                        class="block min-w-32 text-xs text-muted-foreground"
                                        data-testid="scheduled-price"
                                        >{{ scheduledText(charge) }}</span
                                    >
                                </td>
                                <td v-if="canPublish" class="xl:hidden">
                                    <div class="flex flex-wrap items-end gap-2">
                                        <div class="grid min-w-48 flex-1 gap-1">
                                            <Label
                                                :for="`d-book-${charge.publicId}`"
                                                class="text-xs"
                                                >Price book *</Label
                                            >
                                            <OperationalSelect
                                                :id="`d-book-${charge.publicId}`"
                                                v-model="
                                                    publishForm(charge)
                                                        .priceBook
                                                "
                                                :label="`Price book for ${charge.displayName}`"
                                                :options="bookOptions()"
                                                trigger-class="h-auto min-h-11 py-1.5 data-[size=default]:h-auto text-left whitespace-normal md:min-h-9 *:data-[slot=select-value]:line-clamp-2 *:data-[slot=select-value]:[overflow-wrap:anywhere]"
                                                :content-avoid-collisions="
                                                    false
                                                "
                                            />
                                        </div>
                                        <div class="grid w-28 gap-1">
                                            <Label
                                                :for="`d-amount-${charge.publicId}`"
                                                class="text-xs"
                                                >Amount (RM) *</Label
                                            >
                                            <Input
                                                :id="`d-amount-${charge.publicId}`"
                                                :aria-describedby="
                                                    publishForm(charge).error
                                                        ? `d-amount-error-${charge.publicId}`
                                                        : undefined
                                                "
                                                v-model="
                                                    publishForm(charge).amount
                                                "
                                                :aria-label="`Amount (RM) for ${charge.displayName}`"
                                                aria-required="true"
                                                :aria-invalid="
                                                    !!publishForm(charge)
                                                        .error || undefined
                                                "
                                                inputmode="decimal"
                                                placeholder="e.g. 25.00"
                                            />
                                        </div>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            :disabled="
                                                publishForm(charge).busy ||
                                                unchanged(charge)
                                            "
                                            @click="askPublish(charge)"
                                            :title="
                                                unchanged(charge)
                                                    ? 'Same as the current price'
                                                    : undefined
                                            "
                                        >
                                            {{
                                                publishForm(charge).busy
                                                    ? 'Publishing…'
                                                    : 'Publish price'
                                            }}
                                        </Button>
                                    </div>
                                    <p
                                        v-if="publishForm(charge).error"
                                        :id="`d-amount-error-${charge.publicId}`"
                                        class="mt-1 text-xs text-destructive"
                                        role="alert"
                                    >
                                        {{ publishForm(charge).error }}
                                    </p>
                                </td>
                                <td class="text-right">
                                    <div
                                        class="flex items-center justify-end gap-2"
                                    >
                                        <StatusBadge
                                            :status="
                                                charge.isActive
                                                    ? 'active'
                                                    : 'inactive'
                                            "
                                            :tone="
                                                charge.isActive
                                                    ? 'success'
                                                    : 'neutral'
                                            "
                                        />
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            as-child
                                            class="xl:hidden!"
                                            data-action="price-history"
                                        >
                                            <Link
                                                :href="`/pricing/charges/${charge.publicId}/history`"
                                                :aria-label="`Price history for ${charge.displayName}`"
                                                >Price history</Link
                                            >
                                        </Button>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger as-child>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    class="size-8"
                                                    :aria-label="`More actions for ${charge.displayName}`"
                                                    data-action="charge-row-menu"
                                                >
                                                    <Ellipsis
                                                        class="size-4"
                                                        aria-hidden="true"
                                                    />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent
                                                align="end"
                                                class="w-48"
                                            >
                                                <DropdownMenuItem
                                                    as-child
                                                    class="hidden xl:flex"
                                                >
                                                    <Link
                                                        :href="`/pricing/charges/${charge.publicId}/history`"
                                                        >Price history</Link
                                                    >
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    @select="
                                                        toggleCharge(charge)
                                                    "
                                                    >{{
                                                        charge.isActive
                                                            ? 'Deactivate'
                                                            : 'Activate'
                                                    }}</DropdownMenuItem
                                                >
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </div>
            </div>
            <aside
                v-if="selectedCharge && canPublish"
                class="hidden min-w-0 overflow-hidden rounded-2xl bg-card shadow-card xl:sticky xl:top-4 xl:block dark:ring-1 dark:ring-white/5"
                aria-label="Publish a price"
                data-testid="publish-panel"
            >
                <div
                    class="bg-gradient-to-br from-[#007aff] to-[#0a84ff] p-4 text-white"
                >
                    <p class="text-[12.5px] opacity-90">Publish a price</p>
                    <h2 class="text-[19px] font-semibold break-words">
                        {{ selectedCharge.displayName }}
                    </h2>
                    <p class="text-[12.5px] opacity-90">
                        Now {{ priceText(selectedCharge)
                        }}<template v-if="selectedCharge.currentPrice">
                            · version
                            {{ selectedCharge.currentPrice.version }}</template
                        >
                    </p>
                </div>
                <div class="grid gap-3 p-4">
                    <div class="grid gap-1">
                        <Label :for="`p-book-${selectedCharge.publicId}`"
                            >Price book *</Label
                        >
                        <OperationalSelect
                            :id="`p-book-${selectedCharge.publicId}`"
                            v-model="publishForm(selectedCharge).priceBook"
                            :label="`Price book for ${selectedCharge.displayName}`"
                            :options="bookOptions()"
                            trigger-class="h-auto min-h-9 py-1.5 data-[size=default]:h-auto text-left whitespace-normal"
                            :content-avoid-collisions="false"
                        />
                    </div>
                    <div class="grid gap-1">
                        <Label :for="`p-amount-${selectedCharge.publicId}`"
                            >Amount (RM) *</Label
                        >
                        <Input
                            :id="`p-amount-${selectedCharge.publicId}`"
                            v-model="publishForm(selectedCharge).amount"
                            :aria-label="`Amount (RM) for ${selectedCharge.displayName}`"
                            aria-required="true"
                            :aria-invalid="
                                !!publishForm(selectedCharge).error || undefined
                            "
                            inputmode="decimal"
                            placeholder="e.g. 25.00"
                        />
                    </div>
                    <p
                        v-if="publishForm(selectedCharge).error"
                        :id="`p-amount-error-${selectedCharge.publicId}`"
                        class="text-xs text-destructive"
                        role="alert"
                    >
                        {{ publishForm(selectedCharge).error }}
                    </p>
                    <p class="text-[12.5px] text-muted-foreground">
                        Published prices are never changed. A new version starts
                        from now; the old one stays in the history. Visits
                        already billed keep their price.
                    </p>
                    <Button
                        class="w-full"
                        :disabled="
                            publishForm(selectedCharge).busy ||
                            unchanged(selectedCharge)
                        "
                        :title="
                            unchanged(selectedCharge)
                                ? 'Same as the current price'
                                : undefined
                        "
                        @click="askPublish(selectedCharge)"
                    >
                        {{
                            publishForm(selectedCharge).busy
                                ? 'Publishing…'
                                : 'Publish price'
                        }}
                    </Button>
                    <Link
                        :href="`/pricing/charges/${selectedCharge.publicId}/history`"
                        class="text-[13px] font-medium text-primary"
                        >Open full price history ›</Link
                    >
                </div>
            </aside>
        </div>
        <OperationalConfirmDialog
            :open="pendingPublish !== null"
            title="Publish this price?"
            :description="pendingText"
            :hero="pendingHero"
            confirm-label="Publish price"
            processing-label="Publishing…"
            @update:open="
                (open) => {
                    if (!open) pendingPublish = null;
                }
            "
            @confirm="confirmPublish"
        />
    </PageFrame>
</template>
