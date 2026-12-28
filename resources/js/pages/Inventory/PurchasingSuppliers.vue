<script setup lang="ts">
/**
 * Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): Purchasing's Suppliers section. Every supplier with its payment
 * terms and price-list size; for people with cost view also the credit limit, this month's spend and the amount owed,
 * worked out on the server from the supplier bills. Adding or changing a supplier stays on the Catalogue's Suppliers page.
 */
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ChevronRight, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { formatRinggit, ringgitToSen } from '@/lib/supplier-terms';

type Show = 'active' | 'unset' | 'inactive';
type Row = {
    publicId: string;
    name: string;
    active: boolean;
    lockVersion: number;
    paymentTermsDays: number | null;
    priceListItems: number;
    code: string;
    leadTime: string | null;
    creditLimitSen?: number | null;
    spendThisMonthSen?: number;
    owedSen?: number;
    overdueSen?: number;
    overLimit?: boolean;
};

const props = defineProps<{
    suppliers: {
        expectedBranchId: number;
        canSeeMoney: boolean;
        canEditLimit: boolean;
        canEditTerms?: boolean;
        month: string;
        filters: { q: string; show: Show };
        counts: { active: number; unset: number; inactive: number };
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();

const q = ref(props.suppliers.filters.q);
const show = ref(props.suppliers.filters.show);
const visit = (page = 1) =>
    router.get(
        '/inventory/suppliers',
        { q: q.value || undefined, show: show.value, page },
        { preserveScroll: true },
    );
// Owner, 28 Dec 2026 (upgrade 3): pills instead of a drop-down; a row opens its terms.
const showOptions = computed(() => [
    {
        key: 'active' as const,
        label: 'Active',
        count: props.suppliers.counts.active,
    },
    {
        key: 'unset' as const,
        label: 'Terms not set',
        count: props.suppliers.counts.unset,
    },
    {
        key: 'inactive' as const,
        label: 'Inactive',
        count: props.suppliers.counts.inactive,
    },
]);
const pickShow = (value: Show) => {
    show.value = value;
    visit();
};
const rm = (sen: number | null | undefined) =>
    sen === null || sen === undefined
        ? '—'
        : `RM ${Number(formatRinggit(sen)).toLocaleString('en-MY', { minimumFractionDigits: 2 })}`;
const termsText = (days: number | null) =>
    days === null
        ? 'Terms not set'
        : days === 0
          ? 'Cash on delivery'
          : `${days} days`;

// The credit limit: saved through the supplier settings update (supplier management and cost view; the server checks).
const editing = ref<Row | null>(null);
const limitForm = useForm({
    expected_branch_id: props.suppliers.expectedBranchId,
    idempotency_key: crypto.randomUUID(),
    lock_version: 0,
    from: 'purchasing',
    fields: { credit_limit_sen: null as number | null },
});
const limitText = ref('');
const limitError = ref<string | null>(null);
const openLimit = (row: Row) => {
    editing.value = row;
    limitText.value =
        row.creditLimitSen === null || row.creditLimitSen === undefined
            ? ''
            : formatRinggit(row.creditLimitSen);
    limitError.value = null;
    limitForm.clearErrors();
    limitForm.idempotency_key = crypto.randomUUID();
    limitForm.lock_version = row.lockVersion;
};
const saveLimit = () => {
    const sen = ringgitToSen(limitText.value);

    if (sen === undefined) {
        limitError.value = 'Enter an amount in ringgit, like 5000 or 5000.50.';

        return;
    }

    limitError.value = null;
    limitForm.fields.credit_limit_sen = sen;
    limitForm.patch(
        `/inventory-services-settings/suppliers/${encodeURIComponent(editing.value?.publicId ?? '')}`,
        {
            preserveScroll: true,
            onSuccess: () => (editing.value = null),
        },
    );
};
// Page 14 (24 Dec 2026): the prototype's small Edit terms pop-up, payment terms in days; price list and lead times stay on
// Pack sizes, linked from the pop-up.
const terms = ref<Row | null>(null);
const termsText2 = ref('');
const termsForm = useForm({
    expected_branch_id: props.suppliers.expectedBranchId,
    idempotency_key: crypto.randomUUID(),
    lock_version: 0,
    from: 'purchasing',
    fields: { payment_terms_days: null as number | null },
});
const openTerms = (row: Row) => {
    terms.value = row;
    termsText2.value =
        row.paymentTermsDays === null ? '' : String(row.paymentTermsDays);
    termsForm.clearErrors();
    termsForm.idempotency_key = crypto.randomUUID();
    termsForm.lock_version = row.lockVersion;
};
const saveTerms = () => {
    const text = termsText2.value.trim();
    termsForm.fields.payment_terms_days =
        text === '' ? null : Number.isInteger(Number(text)) ? Number(text) : -1;
    termsForm.patch(
        `/inventory-services-settings/suppliers/${encodeURIComponent(terms.value?.publicId ?? '')}`,
        { preserveScroll: true, onSuccess: () => (terms.value = null) },
    );
};

// Page 14: "+ Add new seller" as a small pop-up (company name and one contact); the full supplier settings page stays.
const adding = ref(false);
const addForm = useForm({
    expected_branch_id: props.suppliers.expectedBranchId,
    idempotency_key: crypto.randomUUID(),
    from: 'purchasing',
    name: '',
    contacts: [{ name: '', phone: '', country: 'MY' }],
});
const openAdd = () => {
    addForm.reset();
    addForm.clearErrors();
    addForm.idempotency_key = crypto.randomUUID();
    adding.value = true;
};
const saveAdd = () =>
    addForm.post('/inventory-services-settings/suppliers', {
        preserveScroll: true,
        onSuccess: () => (adding.value = false),
    });

const th =
    'px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground';
const tr =
    '[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10';
const pill =
    'inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold whitespace-nowrap text-[#006ae0] hover:bg-primary/10 lg:min-h-0';
const boxBase =
    'h-11 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] lg:h-[34px] dark:border-white/25';
const box = `${boxBase} w-full`;

// Owner, 19 Dec 2026 (card, recommended): Supplier settings left the Setup pills; it opens from here.
const canManageSupplierSettings = computed(() =>
    (
        (usePage().props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? []
    ).includes('catalogue.settings.manage.organisation'),
);
</script>

<template>
    <Head title="Suppliers" />
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Inventory" hide-branch />
        <InventoryHubTabs hub="purchasing" current="suppliers" />

        <!-- Page 14 (24 Dec 2026): the prototype's "Suppliers" card (terms, lead time, Edit terms pop-up) and
             "Supplier settings" card (code, credit limit, + Add new seller pop-up). Spend and owed sit beside the limit. -->
        <section
            class="flex min-w-0 flex-col gap-2 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            aria-label="Suppliers"
            data-testid="suppliers-hero"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold">Suppliers</h2>
                    <p
                        class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                        data-testid="suppliers-note"
                    >
                        Payment terms set the due date on each bill. Lead time
                        feeds the suggested order. The price list holds how the
                        supplier prints our items, so bills match.
                    </p>
                </div>
                <form
                    class="flex flex-wrap items-center gap-2"
                    role="search"
                    @submit.prevent="visit()"
                >
                    <div
                        class="relative flex flex-wrap gap-0.5 rounded-full bg-muted p-[3px]"
                        role="group"
                        aria-label="Show"
                    >
                        <SlidingPill />
                        <button
                            v-for="pill in showOptions"
                            :key="pill.key"
                            type="button"
                            :aria-pressed="show === pill.key"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3.5 text-[13px] font-semibold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                            :class="
                                show === pill.key
                                    ? 'text-foreground'
                                    : 'text-muted-foreground hover:text-foreground'
                            "
                            :data-testid="`suppliers-show-${pill.key}`"
                            @click="pickShow(pill.key)"
                        >
                            {{ pill.label }}
                            <span class="text-xs tabular-nums">{{
                                pill.count
                            }}</span>
                        </button>
                    </div>
                    <div class="relative">
                        <label class="sr-only" for="suppliers-search"
                            >Search supplier</label
                        >
                        <Search
                            class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            id="suppliers-search"
                            v-model="q"
                            type="search"
                            maxlength="100"
                            placeholder="Search supplier"
                            :class="[boxBase, 'w-52 pl-8']"
                        />
                    </div>
                    <Button type="submit" class="sr-only">Search</Button>
                </form>
            </div>
            <p
                v-if="!suppliers.rows.length"
                class="py-6 text-center text-sm text-muted-foreground"
                data-testid="suppliers-empty"
            >
                No suppliers match.
            </p>
            <div v-else class="max-w-full overflow-x-auto">
                <table class="w-full border-collapse text-[13px]">
                    <thead>
                        <tr>
                            <th :class="th">Supplier</th>
                            <th :class="th">Payment terms</th>
                            <th :class="th">Lead time</th>
                            <th :class="[th, 'hidden sm:table-cell']">
                                Price list
                            </th>
                            <th :class="th">Status</th>
                            <th :class="th">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in suppliers.rows"
                            :key="row.publicId"
                            :class="[
                                tr,
                                'cursor-pointer hover:bg-black/[0.035] dark:hover:bg-white/5',
                            ]"
                            data-testid="supplier-row"
                            @click="openTerms(row)"
                        >
                            <td
                                class="px-1.5 py-2.5 align-middle font-semibold"
                            >
                                {{ row.name }}
                            </td>
                            <td class="px-1.5 py-2.5 align-middle">
                                <span
                                    class="rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                                    :class="
                                        row.paymentTermsDays === null
                                            ? 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300'
                                            : 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/12 dark:text-emerald-300'
                                    "
                                    >{{ termsText(row.paymentTermsDays) }}</span
                                >
                            </td>
                            <td class="px-1.5 py-2.5 align-middle">
                                {{ row.leadTime ?? '—' }}
                            </td>
                            <td
                                class="hidden px-1.5 py-2.5 align-middle tabular-nums sm:table-cell"
                            >
                                {{ row.priceListItems }}
                                {{
                                    row.priceListItems === 1 ? 'item' : 'items'
                                }}
                            </td>
                            <td class="px-1.5 py-2.5 align-middle">
                                <span
                                    v-if="!row.active"
                                    class="rounded-full bg-black/5 px-[9px] py-0.5 text-xs font-semibold text-[#6e6e73] dark:bg-white/10 dark:text-muted-foreground"
                                    >Inactive</span
                                >
                            </td>
                            <td class="px-1.5 py-2.5 text-right align-middle">
                                <button
                                    type="button"
                                    class="inline-flex size-11 items-center justify-center rounded-full text-muted-foreground hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:size-8"
                                    :aria-label="`Edit terms for ${row.name}`"
                                    @click.stop="openTerms(row)"
                                >
                                    <ChevronRight
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <CompactPagination
                v-if="suppliers.lastPage > 1"
                :current-page="suppliers.page"
                :last-page="suppliers.lastPage"
                @change="visit"
            />
        </section>

        <section
            class="flex min-w-0 flex-col gap-2 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            aria-label="Supplier settings"
            data-testid="supplier-settings-card"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold">Supplier settings</h2>
                    <p
                        class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                    >
                        Add a new seller, and set each supplier's credit limit
                        and contact. Names and codes are used on POs and bills.
                        <template v-if="suppliers.canSeeMoney"
                            >Spend is matched or accepted bills dated in
                            {{ suppliers.month }}. Owed is those bills not yet
                            marked paid in Bukku, held bills included, across
                            every branch. KPJaya pays nothing.</template
                        >
                        <template v-else
                            >Credit limits, spend and amounts owed are shown
                            only to people who may see cost.</template
                        >
                    </p>
                </div>
                <div
                    v-if="canManageSupplierSettings"
                    class="flex items-center gap-2"
                >
                    <a
                        href="/inventory-services-settings/suppliers"
                        :class="pill"
                        data-testid="suppliers-settings-link"
                        >Contacts</a
                    >
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold whitespace-nowrap text-white hover:bg-[#006ae0]/90 lg:min-h-0"
                        data-testid="suppliers-add"
                        @click="openAdd"
                    >
                        + Add new seller
                    </button>
                </div>
            </div>
            <div
                v-if="suppliers.rows.length"
                class="max-w-full overflow-x-auto"
            >
                <table class="w-full border-collapse text-[13px]">
                    <thead>
                        <tr>
                            <th :class="th">Code</th>
                            <th :class="th">Supplier</th>
                            <template v-if="suppliers.canSeeMoney">
                                <th :class="th">Credit limit</th>
                                <th :class="[th, 'hidden md:table-cell']">
                                    Spend this month
                                </th>
                                <th :class="th">Owed</th>
                            </template>
                            <th :class="th">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in suppliers.rows"
                            :key="row.publicId"
                            :class="tr"
                        >
                            <td
                                class="max-w-[140px] truncate px-1.5 py-2.5 align-middle font-semibold"
                                :title="row.code"
                            >
                                {{ row.code }}
                            </td>
                            <td class="px-1.5 py-2.5 align-middle">
                                {{ row.name }}
                            </td>
                            <template v-if="suppliers.canSeeMoney">
                                <td
                                    class="px-1.5 py-2.5 align-middle tabular-nums"
                                >
                                    {{
                                        row.creditLimitSen === null
                                            ? 'No limit set'
                                            : rm(row.creditLimitSen)
                                    }}
                                </td>
                                <td
                                    class="hidden px-1.5 py-2.5 align-middle tabular-nums md:table-cell"
                                >
                                    {{ rm(row.spendThisMonthSen) }}
                                </td>
                                <td
                                    class="px-1.5 py-2.5 align-middle tabular-nums"
                                    data-testid="supplier-owed"
                                >
                                    <span
                                        :class="
                                            row.overLimit
                                                ? 'font-semibold text-[#c7141f] dark:text-red-300'
                                                : ''
                                        "
                                        >{{ rm(row.owedSen) }}</span
                                    >
                                    <p
                                        v-if="row.overLimit"
                                        class="text-[12px] text-[#c7141f] dark:text-red-300"
                                    >
                                        Over the credit limit
                                    </p>
                                    <p
                                        v-if="row.overdueSen"
                                        class="text-[12px] text-[#c7141f] dark:text-red-300"
                                    >
                                        {{ rm(row.overdueSen) }} overdue
                                    </p>
                                </td>
                            </template>
                            <td class="px-1.5 py-2.5 text-right align-middle">
                                <button
                                    v-if="suppliers.canEditLimit"
                                    type="button"
                                    :class="pill"
                                    :aria-label="`Set credit limit for ${row.name}`"
                                    @click="openLimit(row)"
                                >
                                    Credit limit
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <Dialog
            :open="terms !== null"
            @update:open="(open: boolean) => !open && (terms = null)"
        >
            <DialogContent
                :show-close-button="false"
                class="gap-3 rounded-[22px] p-5 sm:max-w-[420px]"
                data-testid="edit-terms-dialog"
            >
                <DialogHeader>
                    <DialogTitle class="text-[19px] font-bold"
                        >Edit terms</DialogTitle
                    >
                    <DialogDescription class="text-xs"
                        >{{ terms?.name }}. Payment terms set the due date on
                        each new bill. Bills already recorded keep their old
                        terms.</DialogDescription
                    >
                </DialogHeader>
                <form class="grid gap-3" @submit.prevent="saveTerms">
                    <template v-if="suppliers.canEditTerms">
                        <p
                            id="terms-days-label"
                            class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Payment terms (days)
                        </p>
                        <input
                            v-model="termsText2"
                            aria-labelledby="terms-days-label"
                            inputmode="numeric"
                            maxlength="3"
                            placeholder="e.g. 30"
                            :class="box"
                        />
                        <p
                            class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                        >
                            0 means cash on delivery. Leave it blank if not set.
                        </p>
                        <InputError
                            :message="
                                termsForm.errors['fields.payment_terms_days'] ??
                                termsForm.errors.fields ??
                                (termsForm.errors as Record<string, string>)
                                    .supplier
                            "
                        />
                    </template>
                    <p v-else class="text-sm text-muted-foreground">
                        Payment terms:
                        {{ termsText(terms?.paymentTermsDays ?? null) }}. Only
                        the Director, Finance Officer or Administrator changes
                        them.
                    </p>
                    <a
                        :href="`/inventory/supplier-terms?q=${encodeURIComponent(terms?.name ?? '')}`"
                        class="text-xs font-semibold text-[#006ae0] hover:underline"
                        >Price list, lead times and invoice names ›</a
                    >
                    <div class="flex gap-2.5">
                        <button
                            type="button"
                            class="min-h-11 flex-1 rounded-full bg-black/5 text-sm font-semibold hover:bg-black/10 lg:min-h-10 dark:bg-white/10"
                            @click="terms = null"
                        >
                            Back
                        </button>
                        <button
                            v-if="suppliers.canEditTerms"
                            type="submit"
                            class="min-h-11 flex-[2] rounded-full bg-[#006ae0] text-sm font-semibold text-white hover:bg-[#006ae0]/90 disabled:opacity-60 lg:min-h-10"
                            :disabled="termsForm.processing"
                        >
                            Save
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="adding"
            @update:open="(open: boolean) => !open && (adding = false)"
        >
            <DialogContent
                :show-close-button="false"
                class="gap-3 rounded-[22px] p-5 sm:max-w-[420px]"
                data-testid="add-seller-dialog"
            >
                <DialogHeader>
                    <DialogTitle class="text-[19px] font-bold"
                        >Add new seller</DialogTitle
                    >
                    <DialogDescription class="text-xs"
                        >KPJaya gives it the next code (SUP-001). Set payment
                        terms and the price list after.</DialogDescription
                    >
                </DialogHeader>
                <form class="grid gap-3" @submit.prevent="saveAdd">
                    <div>
                        <p
                            id="seller-name-label"
                            class="mb-1 text-xs text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Company name
                        </p>
                        <input
                            v-model="addForm.name"
                            aria-labelledby="seller-name-label"
                            maxlength="200"
                            placeholder="e.g. Apex Pharmacy Sdn Bhd"
                            :class="box"
                        />
                        <InputError :message="addForm.errors.name" />
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <p
                                id="seller-pic-label"
                                class="mb-1 text-xs text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Contact person
                            </p>
                            <input
                                v-model="addForm.contacts[0].name"
                                aria-labelledby="seller-pic-label"
                                maxlength="200"
                                :class="box"
                            />
                        </div>
                        <div>
                            <p
                                id="seller-phone-label"
                                class="mb-1 text-xs text-[#6e6e73] dark:text-muted-foreground"
                            >
                                Phone
                            </p>
                            <input
                                v-model="addForm.contacts[0].phone"
                                aria-labelledby="seller-phone-label"
                                inputmode="tel"
                                maxlength="40"
                                placeholder="03-2123 4567"
                                :class="box"
                            />
                        </div>
                    </div>
                    <InputError
                        :message="
                            (addForm.errors as Record<string, string>)[
                                'contacts.0.phone'
                            ] ?? addForm.errors.contacts
                        "
                    />
                    <div class="flex gap-2.5">
                        <button
                            type="button"
                            class="min-h-11 flex-1 rounded-full bg-black/5 text-sm font-semibold hover:bg-black/10 lg:min-h-10 dark:bg-white/10"
                            @click="adding = false"
                        >
                            Back
                        </button>
                        <button
                            type="submit"
                            class="min-h-11 flex-[2] rounded-full bg-[#006ae0] text-sm font-semibold text-white hover:bg-[#006ae0]/90 disabled:opacity-60 lg:min-h-10"
                            :disabled="addForm.processing"
                        >
                            Add seller
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
        <Dialog
            :open="editing !== null"
            @update:open="(open: boolean) => !open && (editing = null)"
        >
            <DialogContent
                :show-close-button="false"
                class="gap-3 rounded-[22px] p-5 sm:max-w-[420px]"
            >
                <DialogHeader>
                    <DialogTitle class="text-[19px] font-bold"
                        >Credit limit</DialogTitle
                    >
                    <DialogDescription class="text-xs"
                        >{{ editing?.name }}. Leave it blank for no limit. A
                        supplier over its limit is marked here; nothing is
                        blocked.</DialogDescription
                    >
                </DialogHeader>
                <form class="flex flex-col gap-3" @submit.prevent="saveLimit">
                    <p
                        id="credit-limit-label"
                        class="text-xs text-[#6e6e73] dark:text-muted-foreground"
                    >
                        Limit in RM
                    </p>
                    <input
                        id="credit-limit"
                        v-model="limitText"
                        aria-labelledby="credit-limit-label"
                        inputmode="decimal"
                        maxlength="13"
                        placeholder="e.g. 5000"
                        :class="box"
                    />
                    <InputError
                        :message="
                            limitError ??
                            limitForm.errors['fields.credit_limit_sen'] ??
                            limitForm.errors.fields ??
                            (limitForm.errors as Record<string, string>)
                                .supplier
                        "
                    />
                    <div class="flex gap-2.5">
                        <button
                            type="button"
                            class="min-h-11 flex-1 rounded-full bg-black/5 text-sm font-semibold hover:bg-black/10 lg:min-h-10 dark:bg-white/10"
                            @click="editing = null"
                        >
                            Back
                        </button>
                        <button
                            type="submit"
                            class="min-h-11 flex-[2] rounded-full bg-[#006ae0] text-sm font-semibold text-white hover:bg-[#006ae0]/90 disabled:opacity-60 lg:min-h-10"
                            :disabled="limitForm.processing"
                        >
                            Save
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
