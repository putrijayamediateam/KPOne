<script setup lang="ts">
/**
 * Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): Purchasing's Suppliers section. Every supplier with its payment
 * terms and price-list size; for people with cost view also the credit limit, this month's spend and the amount owed,
 * worked out on the server from the supplier bills. Adding or changing a supplier stays on the Catalogue's Suppliers page.
 */
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { formatRinggit, ringgitToSen } from '@/lib/supplier-terms';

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
        month: string;
        filters: { q: string; show: 'active' | 'all' };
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
const showOptions: { value: 'active' | 'all'; label: string }[] = [
    { value: 'active', label: 'Active' },
    { value: 'all', label: 'All' },
];
const pickShow = (value: 'active' | 'all') => {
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

        <!-- UI parity (owner, 20 Dec 2026): the prototype's "Suppliers" card (terms and lead time, Edit terms) and
             "Supplier settings" card (code, credit limit, + Add new seller). Spend and owed sit beside the credit limit. -->
        <section
            class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            aria-label="Suppliers"
            data-testid="suppliers-hero"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold">Suppliers</h2>
                    <p
                        class="text-xs text-muted-foreground"
                        data-testid="suppliers-note"
                    >
                        Payment terms set the due date on each bill. Lead time
                        feeds the suggested order. Edit terms opens the
                        supplier's price list, lead times and the names on their
                        invoices.
                    </p>
                </div>
                <form
                    class="flex flex-wrap items-center gap-2"
                    role="search"
                    @submit.prevent="visit()"
                >
                    <label for="suppliers-show" class="sr-only">Show</label>
                    <select
                        id="suppliers-show"
                        v-model="show"
                        class="h-9 rounded-full border bg-card px-3 text-[13px]"
                        @change="pickShow(show)"
                    >
                        <option
                            v-for="option in showOptions"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </select>
                    <div class="relative">
                        <label class="sr-only" for="suppliers-search"
                            >Search supplier</label
                        >
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            id="suppliers-search"
                            v-model="q"
                            type="search"
                            maxlength="100"
                            placeholder="Search supplier"
                            class="h-9 w-56 rounded-full bg-card pl-9"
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
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-2 py-2 font-medium">Supplier</th>
                            <th class="px-2 py-2 font-medium">Payment terms</th>
                            <th class="px-2 py-2 font-medium">Lead time</th>
                            <th class="px-2 py-2 font-medium">Price list</th>
                            <th class="px-2 py-2 font-medium">Status</th>
                            <th class="px-2 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in suppliers.rows"
                            :key="row.publicId"
                            class="border-b last:border-b-0"
                            data-testid="supplier-row"
                        >
                            <td class="px-2 py-2.5 font-semibold">
                                {{ row.name }}
                            </td>
                            <td class="px-2 py-2.5">
                                {{ termsText(row.paymentTermsDays) }}
                            </td>
                            <td class="px-2 py-2.5">
                                {{ row.leadTime ?? '—' }}
                            </td>
                            <td class="px-2 py-2.5 tabular-nums">
                                {{ row.priceListItems }}
                                {{
                                    row.priceListItems === 1 ? 'item' : 'items'
                                }}
                            </td>
                            <td class="px-2 py-2.5">
                                {{ row.active ? '' : 'Inactive' }}
                            </td>
                            <td class="px-2 py-2.5 text-right">
                                <ActionLink
                                    :href="`/inventory/supplier-terms?q=${encodeURIComponent(row.name)}`"
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full border-primary/40 text-primary"
                                    >Edit terms</ActionLink
                                >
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
            class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            aria-label="Supplier settings"
            data-testid="supplier-settings-card"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-bold">Supplier settings</h2>
                    <p class="text-xs text-muted-foreground">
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
                <ActionLink
                    v-if="canManageSupplierSettings"
                    href="/inventory-services-settings/suppliers"
                    variant="default"
                    class="rounded-full"
                    data-testid="suppliers-settings-link"
                    >+ Add new seller</ActionLink
                >
            </div>
            <div v-if="suppliers.rows.length" class="overflow-x-auto">
                <table class="w-full text-left text-[13px]">
                    <thead class="text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-2 py-2 font-medium">Code</th>
                            <th class="px-2 py-2 font-medium">Supplier</th>
                            <template v-if="suppliers.canSeeMoney">
                                <th class="px-2 py-2 font-medium">
                                    Credit limit
                                </th>
                                <th class="px-2 py-2 font-medium">
                                    Spend this month
                                </th>
                                <th class="px-2 py-2 font-medium">Owed</th>
                            </template>
                            <th class="px-2 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in suppliers.rows"
                            :key="row.publicId"
                            class="border-b align-top last:border-b-0"
                        >
                            <td class="px-2 py-2.5 font-semibold">
                                {{ row.code }}
                            </td>
                            <td class="px-2 py-2.5">{{ row.name }}</td>
                            <template v-if="suppliers.canSeeMoney">
                                <td class="px-2 py-2.5 tabular-nums">
                                    {{
                                        row.creditLimitSen === null
                                            ? 'No limit set'
                                            : rm(row.creditLimitSen)
                                    }}
                                </td>
                                <td class="px-2 py-2.5 tabular-nums">
                                    {{ rm(row.spendThisMonthSen) }}
                                </td>
                                <td
                                    class="px-2 py-2.5 tabular-nums"
                                    data-testid="supplier-owed"
                                >
                                    <span
                                        :class="
                                            row.overLimit
                                                ? 'font-semibold text-destructive'
                                                : ''
                                        "
                                        >{{ rm(row.owedSen) }}</span
                                    >
                                    <p
                                        v-if="row.overLimit"
                                        class="text-[12px] text-destructive"
                                    >
                                        Over the credit limit
                                    </p>
                                    <p
                                        v-if="row.overdueSen"
                                        class="text-[12px] text-destructive"
                                    >
                                        {{ rm(row.overdueSen) }} overdue
                                    </p>
                                </td>
                            </template>
                            <td class="px-2 py-2.5 text-right">
                                <Button
                                    v-if="suppliers.canEditLimit"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full"
                                    :aria-label="`Set credit limit for ${row.name}`"
                                    @click="openLimit(row)"
                                    >Credit limit</Button
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <Dialog
            :open="editing !== null"
            @update:open="(open: boolean) => !open && (editing = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Credit limit</DialogTitle>
                    <DialogDescription
                        >{{ editing?.name }}. Leave it blank for no limit. A
                        supplier over its limit is marked here; nothing is
                        blocked.</DialogDescription
                    >
                </DialogHeader>
                <form class="flex flex-col gap-3" @submit.prevent="saveLimit">
                    <label class="text-sm font-medium" for="credit-limit"
                        >Limit in RM</label
                    >
                    <Input
                        id="credit-limit"
                        v-model="limitText"
                        inputmode="decimal"
                        maxlength="13"
                        placeholder="e.g. 5000"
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
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="rounded-full"
                            @click="editing = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="rounded-full"
                            :disabled="limitForm.processing"
                            >Save</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
