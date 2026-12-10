<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { getCountries, getCountryCallingCode } from 'libphonenumber-js/max';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubLinks from '@/components/inventory/InventoryHubLinks.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { StatusBadge } from '@/components/ui/status';
import { Switch } from '@/components/ui/switch';
import { openRow } from '@/composables/useRowLink';

type Supplier = {
    publicId: string;
    name: string;
    contacts: { name: string | null; phone: string | null }[];
    active: boolean;
    lockVersion: number;
    // STK-49: payment terms in days, or null when not set.
    paymentTermsDays: number | null;
};
const props = defineProps<{
    branchId: number;
    q: string;
    suppliers: Supplier[];
    canEditTerms?: boolean;
    pagination: { currentPage: number; lastPage: number; total: number };
}>();
const page = usePage();
// The demo's count tiles, worked out from the suppliers on this page.
const tiles = computed(() => [
    {
        label: 'active suppliers',
        value: props.suppliers.filter((row) => row.active).length,
    },
    {
        label: 'archived',
        value: props.suppliers.filter((row) => !row.active).length,
    },
    {
        label: 'contacts',
        value: props.suppliers.reduce((n, row) => n + row.contacts.length, 0),
    },
    {
        label: 'with no phone',
        value: props.suppliers.filter(
            (row) =>
                row.contacts.length === 0 ||
                row.contacts.every((contact) => !contact.phone),
        ).length,
    },
]);
const search = ref(props.q);
watch(
    () => props.q,
    (value) => {
        search.value = value;
    },
);
// Demo layout: the Add form and the selected supplier's details sit beside the list instead of a dialog.
const adding = ref(false);
const selectedId = ref<string | null>(null);
const selected = computed(
    () =>
        props.suppliers.find(
            (supplier) => supplier.publicId === selectedId.value,
        ) ??
        props.suppliers[0] ??
        null,
);
const chooseSupplier = async (supplier: Supplier) => {
    selectedId.value = supplier.publicId;
    adding.value = false;

    if (window.matchMedia('(max-width: 1023px)').matches) {
        await nextTick();
        document
            .getElementById('selected-supplier-title')
            ?.scrollIntoView({ block: 'nearest' });
    }
};
// Page review C (owner, 9 Dec 2026): one line under each supplier name instead of PIC and PHONE columns.
const termsText = (days: number | null) =>
    days === null
        ? 'terms not set'
        : days === 0
          ? 'cash on delivery'
          : `${days} days`;
const supplierLine = (supplier: Supplier) =>
    [
        supplier.contacts.map((contact) => contact.name || '—').join(', ') ||
            'No contact',
        supplier.contacts.find((contact) => contact.phone)?.phone ?? 'no phone',
        termsText(supplier.paymentTermsDays),
    ].join(' · ');
const busySupplier = ref<string | null>(null);
const statusKeys = new Map<string, string>();
const form = useForm({
    expected_branch_id: props.branchId,
    idempotency_key: crypto.randomUUID(),
    name: '',
    contacts: [{ name: '', phone: '', country: 'MY' }],
});
const countryNames = new Intl.DisplayNames(['en'], { type: 'region' });
const countries = getCountries()
    .map((country) => ({
        code: country,
        label: `${String.fromCodePoint(...[...country].map((letter) => 127397 + letter.charCodeAt(0)))} +${getCountryCallingCode(country)} ${countryNames.of(country)}`,
    }))
    .sort((a, b) => a.label.localeCompare(b.label));
const go = (number = 1) =>
    router.get(
        '/inventory-services-settings/suppliers',
        { q: search.value || undefined, page: number > 1 ? number : undefined },
        { preserveState: true, preserveScroll: true },
    );
const open = async () => {
    form.reset();
    form.clearErrors();
    form.idempotency_key = crypto.randomUUID();
    form.expected_branch_id = props.branchId;
    adding.value = true;
    await nextTick();
    document.getElementById('supplier-name')?.focus();
};
const save = () =>
    form.post('/inventory-services-settings/suppliers', {
        preserveScroll: true,
        onSuccess: () => {
            adding.value = false;
            form.reset();
        },
    });
const applyToggle = (supplier: Supplier) => {
    if (busySupplier.value) {
        return;
    }

    busySupplier.value = supplier.publicId;
    const token = `${supplier.publicId}:${supplier.lockVersion}:${!supplier.active}`;
    const key = statusKeys.get(token) ?? crypto.randomUUID();
    statusKeys.set(token, key);
    router.patch(
        `/inventory-services-settings/suppliers/${encodeURIComponent(supplier.publicId)}/active`,
        {
            expected_branch_id: props.branchId,
            lock_version: supplier.lockVersion,
            active: !supplier.active,
            idempotency_key: key,
        },
        {
            preserveScroll: true,
            onSuccess: () => statusKeys.delete(token),
            onFinish: () => {
                busySupplier.value = null;
            },
        },
    );
};
// STK-49: payment terms for the selected supplier (holders of supplier management only; the server checks too).
const termsForm = useForm({
    expected_branch_id: props.branchId,
    idempotency_key: crypto.randomUUID(),
    lock_version: 0,
    fields: { payment_terms_days: '' as string | number },
});
watch(
    () => [selected.value?.publicId, selected.value?.lockVersion],
    () => {
        termsForm.clearErrors();
        termsForm.idempotency_key = crypto.randomUUID();
        termsForm.lock_version = selected.value?.lockVersion ?? 0;
        termsForm.fields.payment_terms_days =
            selected.value?.paymentTermsDays ?? '';
    },
    { immediate: true },
);
const termsError = computed(
    () =>
        termsForm.errors['fields.payment_terms_days' as 'fields'] ??
        termsForm.errors.fields ??
        (termsForm.errors as Record<string, string>).supplier,
);
const saveTerms = () => {
    const supplier = selected.value;

    if (!supplier) {
        return;
    }

    termsForm
        .transform((data) => ({
            ...data,
            fields: {
                payment_terms_days:
                    data.fields.payment_terms_days === ''
                        ? null
                        : Number(data.fields.payment_terms_days),
            },
        }))
        .patch(
            `/inventory-services-settings/suppliers/${encodeURIComponent(supplier.publicId)}`,
            { preserveScroll: true },
        );
};
// Owner decision 2026-11-29: archiving asks first (same pattern as Payment methods); activating does not.
const archiving = ref<Supplier | null>(null);
const toggle = (supplier: Supplier) => {
    if (supplier.active) {
        archiving.value = supplier;

        return;
    }

    applyToggle(supplier);
};
const confirmArchive = () => {
    const supplier = archiving.value;
    archiving.value = null;

    if (supplier) {
        applyToggle(supplier);
    }
};
const contactError = (index: number, field: string) =>
    (form.errors as Record<string, string>)[`contacts.${index}.${field}`];
const generalError = computed(
    () =>
        page.props.errors?.supplier ||
        page.props.errors?.expected_branch_id ||
        page.props.errors?.idempotency_key,
);
</script>

<template>
    <Head title="Suppliers — Inventory and services settings" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader class="text-base" title="Catalogue">
            <template #actions>
                <InventoryHubLinks current="catalogue" />
            </template>
        </PageHeader>
        <InventoryHubTabs hub="catalogue" current="suppliers" />

        <section
            class="flex flex-col gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Suppliers"
            data-testid="suppliers-hero"
        >
            <div class="flex flex-wrap items-center gap-2">
                <ul class="flex flex-wrap gap-2" data-testid="supplier-tiles">
                    <li
                        v-for="tile in tiles"
                        :key="tile.label"
                        class="flex items-baseline gap-1.5 rounded-xl bg-card/70 px-3 py-2"
                    >
                        <span class="text-base font-semibold tabular-nums">{{
                            tile.value
                        }}</span>
                        <span class="text-[12.5px] text-muted-foreground">{{
                            tile.label
                        }}</span>
                    </li>
                </ul>
                <form
                    class="flex min-w-0 flex-1 basis-64 items-center gap-2"
                    role="search"
                    @submit.prevent="go()"
                >
                    <label class="sr-only" for="supplier-search"
                        >Search suppliers</label
                    >
                    <div class="relative min-w-0 flex-1">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            id="supplier-search"
                            v-model="search"
                            type="search"
                            placeholder="Search suppliers"
                            maxlength="200"
                            class="h-11 w-full min-w-0 rounded-full border border-input bg-card pr-4 pl-10 text-sm lg:h-9"
                        />
                    </div>
                    <Button
                        type="submit"
                        variant="outline"
                        class="h-11 rounded-full bg-card px-4 lg:h-9"
                        >Search</Button
                    >
                </form>
                <Button
                    type="button"
                    class="h-11 rounded-full px-4 lg:h-9"
                    @click="open"
                    >Add new</Button
                >
            </div>
            <p class="text-[12.5px] text-muted-foreground">
                Suppliers and their contact persons. Counts are for the
                suppliers on this page.
            </p>
            <p
                v-if="generalError"
                role="alert"
                class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ generalError }}
            </p>
        </section>

        <div
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[minmax(0,360px)_minmax(0,1fr)]"
        >
            <section
                class="min-w-0 rounded-2xl bg-card p-2 shadow-card dark:ring-1 dark:ring-white/5"
                aria-label="Supplier list"
            >
                <ul class="grid gap-1">
                    <li
                        v-for="supplier in suppliers"
                        :key="supplier.publicId"
                        class="cursor-pointer rounded-xl px-3 py-2.5 hover:bg-muted/40"
                        :class="
                            selected?.publicId === supplier.publicId && !adding
                                ? 'row-chosen'
                                : ''
                        "
                        data-testid="supplier-row"
                        @click="openRow($event, () => chooseSupplier(supplier))"
                    >
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                class="min-w-0 flex-1 truncate text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="
                                    selected?.publicId === supplier.publicId &&
                                    !adding
                                        ? 'font-semibold'
                                        : 'font-medium'
                                "
                                :title="supplier.name"
                                :aria-pressed="
                                    selected?.publicId === supplier.publicId
                                "
                                @click="chooseSupplier(supplier)"
                            >
                                {{ supplier.name }}
                            </button>
                            <StatusBadge
                                :status="
                                    supplier.active ? 'active' : 'archived'
                                "
                                :label="supplier.active ? 'Active' : 'Archived'"
                                :tone="supplier.active ? 'success' : 'neutral'"
                            />
                        </div>
                        <p
                            class="mt-0.5 text-[12.5px] text-muted-foreground lg:truncate"
                            :title="supplierLine(supplier)"
                        >
                            {{ supplierLine(supplier) }}
                        </p>
                    </li>
                    <li
                        v-if="!suppliers.length"
                        class="px-3 py-10 text-center text-muted-foreground"
                    >
                        {{
                            q
                                ? 'No suppliers match your search.'
                                : 'No suppliers yet.'
                        }}
                    </li>
                </ul>
                <CompactPagination
                    v-if="pagination.lastPage > 1"
                    class="mt-2 px-2 pb-1"
                    :current-page="pagination.currentPage"
                    :last-page="pagination.lastPage"
                    :total="pagination.total"
                    @change="go"
                />
            </section>

            <div class="min-w-0">
                <section
                    v-if="adding"
                    class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                    aria-labelledby="add-supplier-title"
                >
                    <h2
                        id="add-supplier-title"
                        class="text-[17px] font-semibold"
                    >
                        Add new seller
                    </h2>
                    <form class="space-y-4" @submit.prevent="save">
                        <p class="font-semibold">Sold by</p>
                        <div>
                            <label
                                for="supplier-name"
                                class="mb-1 block text-sm font-medium"
                                >Company name</label
                            ><input
                                id="supplier-name"
                                v-model="form.name"
                                required
                                maxlength="200"
                                placeholder="Company name"
                                class="h-10 w-full rounded-full border bg-background px-4 text-sm"
                            /><InputError :message="form.errors.name" />
                        </div>
                        <div
                            class="max-h-[45vh] space-y-4 overflow-y-auto rounded-lg border bg-muted/30 p-4"
                        >
                            <div
                                v-for="(contact, index) in form.contacts"
                                :key="index"
                                class="grid gap-3 sm:grid-cols-2"
                            >
                                <div>
                                    <label
                                        :for="`pic-${index}`"
                                        class="mb-1 block text-sm font-medium"
                                        >PIC name</label
                                    ><input
                                        :id="`pic-${index}`"
                                        v-model="contact.name"
                                        maxlength="200"
                                        placeholder="Name"
                                        class="h-10 w-full rounded-full border bg-background px-4 text-sm"
                                    /><InputError
                                        :message="contactError(index, 'name')"
                                    />
                                </div>
                                <div>
                                    <label
                                        :for="`phone-${index}`"
                                        class="mb-1 block text-sm font-medium"
                                        >Phone number</label
                                    >
                                    <div class="flex gap-1">
                                        <select
                                            v-model="contact.country"
                                            :aria-label="`Phone country ${index + 1}`"
                                            class="h-10 w-24 min-w-0 rounded-md border bg-background px-1 text-sm"
                                        >
                                            <option
                                                v-for="country in countries"
                                                :key="country.code"
                                                :value="country.code"
                                            >
                                                {{ country.label }}
                                            </option></select
                                        ><input
                                            :id="`phone-${index}`"
                                            v-model="contact.phone"
                                            type="tel"
                                            inputmode="tel"
                                            maxlength="40"
                                            placeholder="Phone number"
                                            class="h-10 min-w-0 flex-1 rounded-md border bg-background px-2 text-sm"
                                        />
                                    </div>
                                    <InputError
                                        :message="
                                            contactError(index, 'phone') ||
                                            contactError(index, 'country')
                                        "
                                    />
                                </div>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                :disabled="
                                    form.contacts.length >= 20 ||
                                    form.processing
                                "
                                @click="
                                    form.contacts.push({
                                        name: '',
                                        phone: '',
                                        country: 'MY',
                                    })
                                "
                                >+ Add more</Button
                            ><InputError :message="form.errors.contacts" />
                        </div>
                        <InputError :message="generalError" /><DialogFooter
                            class="border-t pt-4"
                            ><Button
                                type="button"
                                variant="ghost"
                                :disabled="form.processing"
                                @click="adding = false"
                                >Cancel</Button
                            ><Button
                                type="submit"
                                :disabled="form.processing"
                                >{{
                                    form.processing ? 'Saving…' : 'Save'
                                }}</Button
                            ></DialogFooter
                        >
                    </form>
                </section>
                <section
                    v-else-if="selected"
                    class="grid min-w-0 gap-4 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                    aria-labelledby="selected-supplier-title"
                    data-testid="supplier-detail"
                >
                    <div
                        class="flex items-start gap-3 rounded-xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="text-[12.5px] text-muted-foreground">
                                Sold by
                            </p>
                            <h2
                                id="selected-supplier-title"
                                class="text-[19px] font-semibold [overflow-wrap:anywhere]"
                            >
                                {{ selected.name }}
                            </h2>
                            <p
                                class="mt-0.5 text-[12.5px] text-muted-foreground"
                            >
                                {{ selected.contacts.length }}
                                {{
                                    selected.contacts.length === 1
                                        ? 'contact'
                                        : 'contacts'
                                }}
                            </p>
                        </div>
                        <Switch
                            :model-value="selected.active"
                            :label="`${selected.active ? 'Archive' : 'Activate'} ${selected.name}`"
                            on-word="Active"
                            off-word="Archived"
                            :disabled="busySupplier !== null"
                            @update:model-value="toggle(selected)"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            disabled
                            :aria-label="`More actions for ${selected.name}`"
                            title="More actions are not available yet"
                            >…</Button
                        >
                    </div>
                    <ul class="grid gap-2 sm:grid-cols-2">
                        <li
                            v-for="(contact, index) in selected.contacts"
                            :key="index"
                            class="rounded-xl bg-card-quiet px-3 py-2 text-sm"
                        >
                            <span class="block text-xs text-muted-foreground"
                                >PIC name</span
                            >
                            {{ contact.name || '—' }}
                            <span
                                class="mt-1 block text-xs text-muted-foreground"
                                >Phone number</span
                            >
                            <span class="tabular-nums">{{
                                contact.phone || '—'
                            }}</span>
                        </li>
                        <li
                            v-if="!selected.contacts.length"
                            class="rounded-xl bg-card-quiet px-3 py-2 text-sm text-muted-foreground"
                        >
                            No contact person saved.
                        </li>
                    </ul>
                    <form
                        v-if="canEditTerms"
                        class="space-y-1.5"
                        data-testid="supplier-payment-terms"
                        @submit.prevent="saveTerms"
                    >
                        <label
                            for="supplier-payment-terms"
                            class="block text-[13px] font-medium"
                            >Payment terms (days)</label
                        >
                        <div class="flex items-center gap-2">
                            <Input
                                id="supplier-payment-terms"
                                v-model="termsForm.fields.payment_terms_days"
                                type="number"
                                inputmode="numeric"
                                min="0"
                                max="365"
                                step="1"
                                class="min-h-11 w-28 tabular-nums lg:min-h-9"
                                aria-describedby="supplier-payment-terms-help"
                                :aria-invalid="termsError ? 'true' : undefined"
                            />
                            <span class="text-sm text-muted-foreground"
                                >days</span
                            >
                            <Button
                                type="submit"
                                variant="outline"
                                class="min-h-11 rounded-full lg:min-h-9"
                                :disabled="termsForm.processing"
                                >Save terms</Button
                            >
                        </div>
                        <p
                            id="supplier-payment-terms-help"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            0 means cash on delivery. Leave blank if not set.
                            Bills already recorded keep their old terms.
                        </p>
                        <InputError :message="termsError" />
                    </form>
                    <p v-else class="text-[12.5px] text-muted-foreground">
                        Payment terms:
                        {{
                            selected.paymentTermsDays === null
                                ? 'not set'
                                : selected.paymentTermsDays === 0
                                  ? 'cash on delivery'
                                  : `${selected.paymentTermsDays} days`
                        }}
                    </p>
                </section>
            </div>
        </div>
        <OperationalConfirmDialog
            :open="archiving !== null"
            title="Archive this supplier?"
            :description="`${archiving?.name ?? ''} will show as Archived. Nothing is deleted, and you can activate the supplier again.`"
            confirm-label="Archive"
            destructive
            @update:open="
                (value) => {
                    if (!value) archiving = null;
                }
            "
            @confirm="confirmArchive"
        />
    </main>
</template>
