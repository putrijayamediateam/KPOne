<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { getCountries, getCountryCallingCode } from 'libphonenumber-js/max';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { Switch } from '@/components/ui/switch';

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
const searching = ref(Boolean(props.q));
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

    if (window.matchMedia('(max-width: 1279px)').matches) {
        await nextTick();
        document
            .getElementById('selected-supplier-title')
            ?.scrollIntoView({ block: 'nearest' });
    }
};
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
    <PageFrame>
        <nav
            aria-label="Inventory and services settings"
            class="inline-flex max-w-full [scrollbar-width:none] items-center gap-0.5 self-start overflow-x-auto rounded-full bg-muted p-[3px] [&>*]:shrink-0 [&>*]:whitespace-nowrap"
        >
            <Link
                href="/inventory-services-settings/medicine-details"
                class="flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium text-foreground hover:bg-card/60 lg:min-h-8"
                >Prescribing Options</Link
            >
            <span
                aria-current="page"
                class="flex min-h-11 items-center rounded-full bg-card px-4 text-[13px] font-semibold text-foreground shadow-card lg:min-h-8"
                >Suppliers</span
            >
        </nav>
        <section class="min-w-0">
            <p class="mb-3 text-[13px] text-muted-foreground">
                Clinic Management <span class="mx-2">/</span> Inventory and
                services settings
            </p>
            <PageHeader title="Inventory and services settings" />
            <div class="mt-5">
                <h2 class="text-lg font-medium">Suppliers</h2>
                <p class="text-sm text-muted-foreground">
                    Manage your suppliers and their contact persons.
                </p>
            </div>
            <p
                v-if="generalError"
                role="alert"
                class="mt-4 rounded border border-destructive p-3 text-sm text-destructive"
            >
                {{ generalError }}
            </p>
            <div class="mt-6 flex items-center justify-end gap-3 border-b pb-3">
                <form
                    v-if="searching"
                    class="flex min-w-0 items-center gap-2"
                    @submit.prevent="go()"
                >
                    <label class="sr-only" for="supplier-search"
                        >Search suppliers</label
                    ><input
                        id="supplier-search"
                        v-model="search"
                        type="search"
                        placeholder="Search suppliers"
                        maxlength="200"
                        class="h-9 min-w-0 rounded-md border bg-background px-3 text-sm"
                    /><Button
                        type="submit"
                        variant="ghost"
                        size="sm"
                        aria-label="Search suppliers"
                        class="min-h-11 min-w-11 md:min-h-8 md:min-w-8"
                        ><svg
                            viewBox="0 0 24 24"
                            class="size-5"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            aria-hidden="true"
                        >
                            <circle cx="10.5" cy="10.5" r="6.5" />
                            <path d="m16 16 4 4" /></svg
                    ></Button>
                </form>
                <Button
                    v-else
                    type="button"
                    variant="ghost"
                    size="sm"
                    aria-label="Search suppliers"
                    @click="searching = true"
                    class="min-h-11 min-w-11 md:min-h-8 md:min-w-8"
                    ><svg
                        viewBox="0 0 24 24"
                        class="size-5"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        aria-hidden="true"
                    >
                        <circle cx="10.5" cy="10.5" r="6.5" />
                        <path d="m16 16 4 4" /></svg
                ></Button>
                <Button type="button" @click="open">Add new</Button>
            </div>
            <div
                class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4"
                data-testid="supplier-tiles"
            >
                <div
                    v-for="tile in tiles"
                    :key="tile.label"
                    class="flex items-baseline gap-2 rounded-[14px] bg-card px-4 py-3 shadow-card"
                >
                    <span class="text-xl font-semibold tabular-nums">{{
                        tile.value
                    }}</span>
                    <span class="text-[13px] text-muted-foreground">{{
                        tile.label
                    }}</span>
                </div>
            </div>
            <div
                class="mt-4 grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_400px]"
            >
                <div
                    class="min-w-0 rounded-[14px] bg-card p-4 shadow-card md:p-5"
                >
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr
                                    class="border-b text-xs text-muted-foreground"
                                >
                                    <th
                                        scope="col"
                                        class="px-4 py-4 text-[11.5px] font-semibold tracking-[0.04em]"
                                    >
                                        NAME
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-4 text-[11.5px] font-semibold tracking-[0.04em] max-md:hidden"
                                    >
                                        PIC
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-4 text-[11.5px] font-semibold tracking-[0.04em] max-md:hidden"
                                    >
                                        PHONE
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-4 text-[11.5px] font-semibold tracking-[0.04em]"
                                    >
                                        STATUS
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-4 text-right font-medium max-md:hidden"
                                    >
                                        ACTION
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="supplier in suppliers"
                                    :key="supplier.publicId"
                                    :class="
                                        selected?.publicId ===
                                            supplier.publicId && !adding
                                            ? 'bg-info-wash'
                                            : ''
                                    "
                                    class="border-b"
                                >
                                    <td class="px-4 py-4">
                                        <button
                                            type="button"
                                            class="min-h-11 text-left font-medium underline-offset-2 hover:underline lg:min-h-0"
                                            :aria-pressed="
                                                selected?.publicId ===
                                                supplier.publicId
                                            "
                                            @click="chooseSupplier(supplier)"
                                        >
                                            {{ supplier.name }}
                                        </button>
                                    </td>
                                    <td class="px-4 py-4 max-md:hidden">
                                        <p
                                            v-for="(
                                                contact, index
                                            ) in supplier.contacts"
                                            :key="index"
                                            class="min-h-6"
                                        >
                                            {{ contact.name || '—' }}
                                        </p>
                                        <span v-if="!supplier.contacts.length"
                                            >—</span
                                        >
                                    </td>
                                    <td
                                        class="px-4 py-4 whitespace-nowrap max-md:hidden"
                                    >
                                        <p
                                            v-for="(
                                                contact, index
                                            ) in supplier.contacts"
                                            :key="index"
                                            class="min-h-6"
                                        >
                                            {{ contact.phone || '—' }}
                                        </p>
                                        <span v-if="!supplier.contacts.length"
                                            >—</span
                                        >
                                    </td>
                                    <td class="px-4 py-4">
                                        <Switch
                                            :model-value="supplier.active"
                                            :label="`${supplier.active ? 'Archive' : 'Activate'} ${supplier.name}`"
                                            on-word="Active"
                                            off-word="Archived"
                                            :disabled="busySupplier !== null"
                                            @update:model-value="
                                                toggle(supplier)
                                            "
                                        />
                                    </td>
                                    <td
                                        class="px-4 py-4 text-right max-md:hidden"
                                    >
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            disabled
                                            :aria-label="`More actions for ${supplier.name}`"
                                            title="More actions are not available yet"
                                            >…</Button
                                        >
                                    </td>
                                </tr>
                                <tr v-if="!suppliers.length">
                                    <td
                                        colspan="5"
                                        class="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        {{
                                            q
                                                ? 'No suppliers match your search.'
                                                : 'No suppliers yet.'
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <CompactPagination
                        v-if="pagination.total > 0"
                        class="mt-4"
                        :current-page="pagination.currentPage"
                        :last-page="pagination.lastPage"
                        :total="pagination.total"
                        @change="go"
                    />
                </div>
                <aside class="space-y-4">
                    <section
                        v-if="adding"
                        class="rounded-[14px] bg-card p-4 shadow-card md:p-5"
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
                                    class="h-10 w-full rounded-md border bg-background px-3 text-sm"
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
                                            class="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                        /><InputError
                                            :message="
                                                contactError(index, 'name')
                                            "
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
                        class="overflow-hidden rounded-[14px] bg-card shadow-card"
                        aria-labelledby="selected-supplier-title"
                    >
                        <div
                            class="bg-gradient-to-br from-[#007aff] to-[#0a84ff] px-[18px] py-4 text-white"
                        >
                            <p class="text-[12.5px] opacity-90">Sold by</p>
                            <h2
                                id="selected-supplier-title"
                                class="text-[19px] font-semibold [overflow-wrap:anywhere]"
                            >
                                {{ selected.name }}
                            </h2>
                            <p class="mt-0.5 text-[12.5px] opacity-90">
                                {{ selected.active ? 'Active' : 'Archived' }} ·
                                {{ selected.contacts.length }}
                                {{
                                    selected.contacts.length === 1
                                        ? 'contact'
                                        : 'contacts'
                                }}
                            </p>
                        </div>
                        <div class="p-4 md:p-5">
                            <ul class="grid gap-2">
                                <li
                                    v-for="(
                                        contact, index
                                    ) in selected.contacts"
                                    :key="index"
                                    class="rounded-[10px] bg-card-quiet px-3 py-2 text-sm"
                                >
                                    <span
                                        class="block text-xs text-muted-foreground"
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
                            </ul>
                            <form
                                v-if="canEditTerms"
                                class="mt-4 space-y-1.5"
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
                                        v-model="
                                            termsForm.fields.payment_terms_days
                                        "
                                        type="number"
                                        inputmode="numeric"
                                        min="0"
                                        max="365"
                                        step="1"
                                        class="min-h-11 w-28 tabular-nums lg:min-h-9"
                                        aria-describedby="supplier-payment-terms-help"
                                        :aria-invalid="
                                            termsError ? 'true' : undefined
                                        "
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
                                    0 means cash on delivery. Leave blank if not
                                    set. Bills already recorded keep their old
                                    terms.
                                </p>
                                <InputError :message="termsError" />
                            </form>
                            <p
                                v-else
                                class="mt-4 text-[12.5px] text-muted-foreground"
                            >
                                Payment terms:
                                {{
                                    selected.paymentTermsDays === null
                                        ? 'not set'
                                        : selected.paymentTermsDays === 0
                                          ? 'cash on delivery'
                                          : `${selected.paymentTermsDays} days`
                                }}
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                class="mt-4 min-h-11 lg:min-h-9"
                                :disabled="busySupplier !== null"
                                @click="toggle(selected)"
                                >{{
                                    selected.active ? 'Archive' : 'Activate'
                                }}</Button
                            >
                        </div>
                    </section>
                </aside>
            </div>
        </section>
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
    </PageFrame>
</template>
