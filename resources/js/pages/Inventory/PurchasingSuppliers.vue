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
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { formatRinggit, ringgitToSen } from '@/lib/supplier-terms';

type Row = {
    publicId: string;
    name: string;
    active: boolean;
    lockVersion: number;
    paymentTermsDays: number | null;
    priceListItems: number;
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
const rowGrid = computed(() =>
    props.suppliers.canSeeMoney
        ? 'grid gap-x-4 gap-y-1 lg:grid-cols-[minmax(180px,1.6fr)_minmax(110px,0.8fr)_minmax(110px,0.9fr)_minmax(110px,0.9fr)_minmax(140px,1fr)_120px] lg:items-center'
        : 'grid gap-x-4 gap-y-1 lg:grid-cols-[minmax(200px,2fr)_minmax(120px,1fr)_minmax(120px,1fr)] lg:items-center',
);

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
        <PageHeader title="Inventory">
            <template #actions>
                <ActionLink
                    v-if="canManageSupplierSettings"
                    href="/inventory-services-settings/suppliers"
                    variant="outline"
                    class="min-h-11 rounded-full lg:min-h-9"
                    data-testid="suppliers-settings-link"
                    >Supplier settings</ActionLink
                >
            </template>
        </PageHeader>
        <InventoryHubTabs hub="purchasing" current="suppliers" />

        <section
            class="flex flex-col gap-2 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-2.5 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Find suppliers"
            data-testid="suppliers-hero"
        >
            <form
                class="flex flex-wrap items-center gap-2"
                role="search"
                @submit.prevent="visit()"
            >
                <div
                    class="relative inline-flex max-w-full flex-nowrap items-center gap-0.5 rounded-full bg-muted p-[3px]"
                    role="group"
                    aria-label="Show"
                >
                    <SlidingPill remember="inventory-purchasing-suppliers" />
                    <button
                        v-for="option in showOptions"
                        :key="option.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[12.5px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7"
                        :class="
                            show === option.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-pressed="show === option.value"
                        @click="pickShow(option.value)"
                    >
                        {{ option.label }}
                        <span
                            v-if="suppliers.filters.show === option.value"
                            class="rounded-full bg-primary px-1.5 text-xs leading-[18px] font-semibold text-primary-foreground tabular-nums"
                            >{{ suppliers.total }}</span
                        >
                    </button>
                </div>
                <div class="relative min-w-[14rem] flex-1">
                    <label class="sr-only" for="suppliers-search"
                        >Search supplier</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="suppliers-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search supplier"
                        class="h-11 rounded-full bg-background pl-10 lg:h-8"
                    />
                </div>
                <Button type="submit" class="sr-only">Search</Button>
            </form>
            <p
                class="px-1 text-[12.5px] text-muted-foreground"
                data-testid="suppliers-note"
            >
                <template v-if="suppliers.canSeeMoney"
                    >Spend is matched or accepted bills dated in
                    {{ suppliers.month }}. Owed is those bills not yet marked
                    paid in Bukku, held bills included, across every branch.
                    KPJaya pays nothing.</template
                >
                <template v-else
                    >Credit limits, spend and amounts owed are shown only to
                    people who may see cost.</template
                >
                Add or change a supplier on the Catalogue's Suppliers page.
            </p>
        </section>

        <section
            class="flex min-w-0 flex-col rounded-2xl bg-card p-2 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="Suppliers"
        >
            <div
                :class="rowGrid"
                class="hidden border-b px-3 py-2 text-[12px] font-medium text-muted-foreground lg:grid"
                aria-hidden="true"
            >
                <span>Supplier</span>
                <span>Payment terms</span>
                <span>Price list</span>
                <template v-if="suppliers.canSeeMoney">
                    <span>Spend this month</span>
                    <span>Owed · limit</span>
                    <span><span class="sr-only">Actions</span></span>
                </template>
            </div>
            <p
                v-if="!suppliers.rows.length"
                class="px-3 py-8 text-center text-sm text-muted-foreground"
                data-testid="suppliers-empty"
            >
                No suppliers match.
            </p>
            <article
                v-for="row in suppliers.rows"
                :key="row.publicId"
                :class="rowGrid"
                class="border-b px-3 py-3 text-[13px] last:border-b-0"
                data-testid="supplier-row"
            >
                <div class="min-w-0">
                    <p class="truncate font-semibold" :title="row.name">
                        {{ row.name }}
                    </p>
                    <p
                        v-if="!row.active"
                        class="text-[12px] text-muted-foreground"
                    >
                        Inactive
                    </p>
                </div>
                <p>
                    <span class="text-muted-foreground lg:hidden">Terms: </span
                    >{{ termsText(row.paymentTermsDays) }}
                </p>
                <p class="tabular-nums">
                    {{ row.priceListItems }}
                    {{ row.priceListItems === 1 ? 'item' : 'items' }}
                </p>
                <template v-if="suppliers.canSeeMoney">
                    <p class="tabular-nums">
                        <span class="text-muted-foreground lg:hidden"
                            >Spend this month: </span
                        >{{ rm(row.spendThisMonthSen) }}
                    </p>
                    <div class="tabular-nums" data-testid="supplier-owed">
                        <p
                            :class="
                                row.overLimit
                                    ? 'font-semibold text-destructive'
                                    : ''
                            "
                        >
                            {{ rm(row.owedSen) }}
                            <span class="font-normal text-muted-foreground"
                                >of
                                {{
                                    row.creditLimitSen === null
                                        ? 'no limit set'
                                        : rm(row.creditLimitSen)
                                }}</span
                            >
                        </p>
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
                    </div>
                    <div class="lg:text-right">
                        <Button
                            v-if="suppliers.canEditLimit"
                            type="button"
                            variant="outline"
                            class="min-h-11 rounded-full px-4 lg:min-h-8"
                            :aria-label="`Set credit limit for ${row.name}`"
                            @click="openLimit(row)"
                            >Credit limit</Button
                        >
                    </div>
                </template>
            </article>
            <CompactPagination
                v-if="suppliers.lastPage > 1"
                class="px-3 pt-3"
                :current-page="suppliers.page"
                :last-page="suppliers.lastPage"
                @change="visit"
            />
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
