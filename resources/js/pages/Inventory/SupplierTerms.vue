<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import InvoiceNameChecks from '@/components/inventory/InvoiceNameChecks.vue';
import type { NameCheck } from '@/components/inventory/InvoiceNameChecks.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { formatRinggit, packLabel, ringgitToSen } from '@/lib/supplier-terms';

type Row = {
    publicId: string;
    supplier: string;
    skuCode: string;
    itemName: string;
    stockUnit: string;
    packDescription: string;
    packQuantity: string;
    packPriceSen?: number | null;
    leadTimeDays: number;
    minimumOrderPacks: number | null;
    // STK-65a: the name this supplier prints for the item on its invoices.
    supplierInvoiceName: string | null;
    preferred: boolean;
    active: boolean;
    lockVersion: number;
};

const props = defineProps<{
    terms: {
        branchName: string;
        expectedBranchId: number;
        canManage: boolean;
        canSeeCost: boolean;
        filters: { q: string; status: 'active' | 'inactive' };
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
    nameChecks: NameCheck[];
    packChanges: Array<{
        number?: string;
        skuCode: string;
        item: string;
        baseUnit: string;
        current: { packUnit: string; basePerPack: number } | null;
        waiting: {
            publicId: string;
            stop: boolean;
            proposedBy: string;
            proposedOn: string;
            canCheck: boolean;
            packUnit?: string | null;
            basePerPack?: number | null;
        };
    }>;
}>();

const q = ref(props.terms.filters.q);
const status = ref(props.terms.filters.status);
const visit = (page = 1) =>
    router.get(
        '/inventory/supplier-terms',
        { q: q.value || undefined, status: status.value, page },
        { preserveScroll: true },
    );

const blank = () => ({
    expected_branch_id: props.terms.expectedBranchId,
    idempotency_key: crypto.randomUUID(),
    supplier_public_id: '' as string | number,
    sku_public_id: '' as string | number,
    pack_description: '',
    pack_quantity: '',
    pack_price_rm: '',
    lead_time_days: '',
    minimum_order_packs: '',
    supplier_invoice_name: '',
    is_preferred: false,
});
const create = useForm(blank());
const priceError = ref('');

// RM to sen with whole-number arithmetic only (STK-10B): a pack price is kept exactly as quoted.
const payload = (
    data: ReturnType<typeof blank> & { pack_price_rm: string },
) => {
    const sen = ringgitToSen(data.pack_price_rm);
    const rest: Record<string, unknown> = { ...data };
    delete rest.pack_price_rm;

    return {
        ...rest,
        lead_time_days:
            data.lead_time_days === '' ? null : Number(data.lead_time_days),
        minimum_order_packs:
            data.minimum_order_packs === ''
                ? null
                : Number(data.minimum_order_packs),
        ...(props.terms.canSeeCost ? { pack_price_sen: sen } : {}),
    };
};
const priceIsValid = (value: string) => ringgitToSen(value) !== undefined;

const submitCreate = () => {
    priceError.value = '';

    if (props.terms.canSeeCost && !priceIsValid(create.pack_price_rm)) {
        priceError.value =
            'Enter the pack price as RM with up to 2 decimal places, for example 12.34, or leave it blank.';

        return;
    }

    create
        .transform((data) => payload(data))
        .post('/inventory/supplier-terms', {
            preserveScroll: true,
            onSuccess: () => {
                create.defaults(blank());
                create.reset();
                closeForm(false);
            },
            onFinish: () => {
                create.idempotency_key = crypto.randomUUID();
            },
        });
};

const editing = ref<string | null>(null);
// Page review 67 (owner pick 9 Dec 2026, layout B): Add and Edit open the same form in a pop-up.
const formOpen = ref(false);
const aboutOpen = ref(false);
const openAdd = () => {
    editing.value = null;
    formOpen.value = true;
};
const closeForm = (open: boolean) => {
    formOpen.value = open;

    if (!open) {
        editing.value = null;
    }
};
const statusOptions: { value: 'active' | 'inactive'; label: string }[] = [
    { value: 'active', label: 'Active rows' },
    { value: 'inactive', label: 'Inactive rows' },
];
const pickStatus = (value: 'active' | 'inactive') => {
    status.value = value;
    visit();
};
// Demo columns: SKU, supplier, pack, price, lead time, minimum order, Edit.
const rowGrid =
    'grid grid-cols-2 items-center gap-x-3 sm:grid-cols-[minmax(130px,1.5fr)_minmax(100px,1.1fr)_minmax(100px,1fr)_96px_62px_82px_72px]';
const edit = useForm({
    ...blank(),
    lock_version: 1,
    is_active: true,
});
const editPriceError = ref('');
const editingRow = computed(
    () =>
        props.terms.rows.find((row) => row.publicId === editing.value) ?? null,
);
// One form card serves both: Add a price list row, or Edit when a row's Edit was pressed.
const f = computed(() => (editingRow.value ? edit : create));
const submitForm = () => {
    if (editingRow.value) {
        submitEdit(editingRow.value);
    } else {
        submitCreate();
    }
};
const startEdit = (row: Row) => {
    editing.value = row.publicId;
    formOpen.value = true;
    editPriceError.value = '';
    edit.clearErrors();
    Object.assign(edit, {
        expected_branch_id: props.terms.expectedBranchId,
        idempotency_key: crypto.randomUUID(),
        pack_description: row.packDescription,
        pack_quantity: row.packQuantity,
        pack_price_rm: formatRinggit(row.packPriceSen ?? null),
        lead_time_days: String(row.leadTimeDays),
        minimum_order_packs:
            row.minimumOrderPacks === null ? '' : String(row.minimumOrderPacks),
        supplier_invoice_name: row.supplierInvoiceName ?? '',
        is_preferred: row.preferred,
        is_active: row.active,
        lock_version: row.lockVersion,
    });
};
const submitEdit = (row: Row) => {
    editPriceError.value = '';

    if (props.terms.canSeeCost && !priceIsValid(edit.pack_price_rm)) {
        editPriceError.value =
            'Enter the pack price as RM with up to 2 decimal places, for example 12.34, or leave it blank.';

        return;
    }

    edit.transform((data) => {
        const rest: Record<string, unknown> = payload(data);
        delete rest.supplier_public_id;
        delete rest.sku_public_id;

        return rest;
    }).put(`/inventory/supplier-terms/${row.publicId}`, {
        preserveScroll: true,
        onSuccess: () => {
            closeForm(false);
        },
        onFinish: () => {
            edit.idempotency_key = crypto.randomUUID();
        },
    });
};
</script>

<template>
    <Head title="Supplier price list" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader
            class="text-base"
            title="Inventory"
            hide-branch
            :description="terms.branchName"
        >
            <template #actions>
                <Button
                    v-if="terms.canManage"
                    type="button"
                    class="min-h-11 rounded-full bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white hover:bg-[#006ae0]/90 lg:h-auto lg:min-h-0"
                    data-testid="terms-add"
                    @click="openAdd"
                    >Add a price list row</Button
                >
            </template>
        </PageHeader>
        <InventoryHubTabs hub="purchasing" current="suppliers" sub="terms" />
        <div v-if="nameChecks.length > 0" class="flex justify-end">
            <InvoiceNameChecks
                :checks="nameChecks"
                :expected-branch-id="terms.expectedBranchId"
            />
        </div>
        <!-- UI parity (owner, 20 Dec 2026): the prototype's "Pack size changes" card. Verify opens the SKU, where the
             checker counts the pack and types the number blind. -->
        <section
            class="flex min-w-0 flex-col gap-3 rounded-[18px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
            data-testid="pack-changes"
        >
            <div>
                <h2 class="text-base font-bold">Pack size changes</h2>
                <p class="text-xs text-[#6e6e73] dark:text-muted-foreground">
                    When a supplier changes the pack, one person proposes it and
                    another (Director or Finance) verifies it. It applies to new
                    orders only.
                </p>
            </div>
            <p
                v-if="!packChanges.length"
                class="text-[13px] text-muted-foreground"
            >
                No pack size change waits for a check.
            </p>
            <!-- Page 14 (24 Dec 2026): the prototype's table, No. column, amber chip and small Verify pill. -->
            <table v-else class="w-full border-collapse text-[13px]">
                <thead>
                    <tr>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            No.
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Product
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            From
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            To
                        </th>
                        <th
                            class="hidden px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] md:table-cell dark:text-muted-foreground"
                        >
                            Proposed by
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Status
                        </th>
                        <th
                            class="px-1.5 py-[9px] text-left text-[13px] font-medium text-[#6e6e73] dark:text-muted-foreground"
                        >
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="change in packChanges"
                        :key="change.waiting.publicId"
                        class="[&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                    >
                        <td
                            class="px-1.5 py-2.5 align-middle font-semibold whitespace-nowrap"
                        >
                            {{ change.number || '—' }}
                        </td>
                        <td
                            class="px-1.5 py-2.5 align-middle"
                            :title="change.skuCode"
                        >
                            {{ change.item }}
                        </td>
                        <td class="px-1.5 py-2.5 align-middle">
                            {{
                                change.current
                                    ? `${change.current.packUnit} of ${change.current.basePerPack}`
                                    : 'Not set'
                            }}
                        </td>
                        <td class="px-1.5 py-2.5 align-middle">
                            {{
                                change.waiting.stop
                                    ? 'Stop using packs'
                                    : change.waiting.basePerPack
                                      ? `${change.waiting.packUnit} of ${change.waiting.basePerPack}`
                                      : 'Count it to check'
                            }}
                        </td>
                        <td
                            class="hidden px-1.5 py-2.5 align-middle md:table-cell"
                        >
                            {{ change.waiting.proposedBy }} ·
                            {{ change.waiting.proposedOn }}
                        </td>
                        <td class="px-1.5 py-2.5 align-middle">
                            <span
                                class="rounded-full bg-[#fff4dc] px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-200"
                                >Waiting to verify</span
                            >
                        </td>
                        <td class="px-1.5 py-2.5 text-right align-middle">
                            <a
                                :href="`/inventory/skus?q=${encodeURIComponent(change.skuCode)}`"
                                class="inline-flex min-h-11 items-center rounded-full px-3 py-[5px] text-xs font-semibold whitespace-nowrap lg:min-h-0"
                                :class="
                                    change.waiting.canCheck
                                        ? 'bg-[#006ae0] text-white hover:bg-[#006ae0]/90'
                                        : 'border border-[rgba(0,122,255,0.35)] bg-card text-[#006ae0] hover:bg-primary/10'
                                "
                                >{{
                                    change.waiting.canCheck ? 'Verify' : 'Open'
                                }}</a
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
        <section
            class="rounded-2xl bg-muted/60 p-4"
            aria-label="Find price list rows"
            data-testid="terms-hero"
        >
            <div class="flex flex-wrap items-center gap-2">
                <form
                    class="flex min-w-0 flex-1 basis-80 flex-wrap gap-2"
                    role="search"
                    @submit.prevent="visit()"
                >
                    <label class="sr-only" for="terms-search"
                        >Search SKU, item or supplier</label
                    >
                    <Input
                        id="terms-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search SKU, item or supplier"
                        class="h-11 min-w-0 flex-1 basis-60 rounded-full border-0 bg-card px-4 lg:h-9"
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        class="h-11 rounded-full lg:h-9"
                        >Search</Button
                    >
                </form>
                <div
                    class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-card/70 p-1"
                    role="group"
                    aria-label="Show"
                >
                    <SlidingPill remember="inventory-supplier-terms-status" />
                    <button
                        v-for="option in statusOptions"
                        :key="option.value"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            status === option.value
                                ? 'font-semibold text-foreground'
                                : 'text-muted-foreground'
                        "
                        :aria-pressed="status === option.value"
                        @click="pickStatus(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
            </div>
            <p
                v-if="!terms.canSeeCost"
                class="mt-2 text-[12.5px] text-muted-foreground"
                data-testid="price-hidden-note"
            >
                Prices are shown only to a Director or Finance Officer.
            </p>
            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1">
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-2 text-[13px] text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                    :aria-expanded="aboutOpen"
                    aria-controls="terms-about"
                    @click="aboutOpen = !aboutOpen"
                >
                    <Info class="size-4" aria-hidden="true" />
                    {{ aboutOpen ? 'Hide' : 'About this page' }}
                </button>
                <Button
                    as-child
                    variant="outline"
                    class="h-11 rounded-full text-[13px] lg:h-9"
                    ><a href="/inventory/skus">SKUs</a></Button
                >
            </div>
            <p
                v-show="aboutOpen"
                id="terms-about"
                class="mt-2 rounded-xl bg-card/70 px-4 py-3 text-[12.5px] text-muted-foreground"
                data-testid="hub-page-note"
            >
                Pack sizes, prices and lead times for each supplier and SKU.
                Reorder suggestions use the preferred supplier's pack, lead time
                and minimum order.
            </p>
        </section>
        <section
            class="flex min-w-0 flex-col gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="Price list"
        >
            <h2 class="text-[15px] font-semibold">
                Supplier price list
                <span
                    class="ml-1 text-[12.5px] font-normal text-muted-foreground tabular-nums"
                    >{{ terms.total }}
                    {{ terms.total === 1 ? 'row' : 'rows' }}</span
                >
            </h2>
            <p
                v-if="terms.rows.length === 0"
                class="rounded-xl bg-muted/50 p-6 text-center text-sm text-muted-foreground"
            >
                No price list rows yet.
            </p>
            <ul v-else class="divide-y" aria-label="Price list rows">
                <li
                    class="hidden px-2.5 pb-1.5 text-xs font-medium text-muted-foreground sm:grid"
                    :class="rowGrid"
                    aria-hidden="true"
                >
                    <span>SKU</span><span>Supplier</span><span>Pack</span
                    ><span class="text-right">Price for one pack</span
                    ><span class="text-right">Lead time</span
                    ><span class="text-right">Minimum order</span><span></span>
                </li>
                <li
                    v-for="row in terms.rows"
                    :key="row.publicId"
                    class="min-h-[52px] gap-y-1 px-2.5 py-2"
                    :class="[
                        rowGrid,
                        editing === row.publicId ? 'bg-muted/50' : '',
                    ]"
                >
                    <div class="min-w-0">
                        <p class="font-medium break-words">
                            {{ row.itemName }}
                        </p>
                        <p
                            class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground"
                        >
                            {{ row.skuCode }}
                            <span
                                v-if="row.preferred"
                                class="rounded-full bg-success-wash px-2 py-0.5 text-xs font-semibold text-success"
                                >Preferred</span
                            >
                            <span
                                v-if="!row.active"
                                class="rounded-full bg-muted px-2 py-0.5 text-xs font-semibold text-muted-foreground"
                                >Inactive</span
                            >
                        </p>
                    </div>
                    <p class="min-w-0 text-[13px] break-words">
                        {{ row.supplier }}
                        <span
                            v-if="row.supplierInvoiceName"
                            class="block text-xs text-muted-foreground"
                            data-testid="terms-row-invoice-name"
                            >Invoice: {{ row.supplierInvoiceName }}</span
                        >
                    </p>
                    <p class="min-w-0 text-[13px] break-words">
                        {{
                            packLabel(
                                row.packDescription,
                                row.packQuantity,
                                row.stockUnit,
                            )
                        }}
                    </p>
                    <p
                        class="text-[13px] font-semibold tabular-nums sm:text-right"
                    >
                        <template v-if="!terms.canSeeCost">—</template>
                        <template
                            v-else-if="
                                row.packPriceSen === null ||
                                row.packPriceSen === undefined
                            "
                            >Not recorded</template
                        >
                        <template v-else
                            >RM {{ formatRinggit(row.packPriceSen) }}</template
                        >
                    </p>
                    <p class="text-[13px] tabular-nums sm:text-right">
                        {{ row.leadTimeDays }}
                        {{ row.leadTimeDays === 1 ? 'day' : 'days' }}
                    </p>
                    <p class="text-[13px] tabular-nums sm:text-right">
                        {{
                            row.minimumOrderPacks === null
                                ? 'None'
                                : `${row.minimumOrderPacks} ${row.minimumOrderPacks === 1 ? 'pack' : 'packs'}`
                        }}
                    </p>
                    <div class="flex justify-end">
                        <Button
                            v-if="terms.canManage"
                            variant="outline"
                            class="h-11 rounded-full px-4 lg:h-9"
                            :aria-label="`Edit ${row.skuCode} from ${row.supplier}`"
                            @click="startEdit(row)"
                            >Edit</Button
                        >
                    </div>
                </li>
            </ul>
            <CompactPagination
                v-if="terms.total > 0"
                :current-page="terms.page"
                :last-page="terms.lastPage"
                :total="terms.total"
                @change="(page) => visit(page)"
            />
        </section>
        <Dialog
            v-if="terms.canManage"
            :open="formOpen"
            @update:open="closeForm"
        >
            <DialogContent class="confirm-card form-card sm:max-w-[512px]">
                <DialogTitle>{{
                    editingRow ? 'Edit price list row' : 'Add a price list row'
                }}</DialogTitle>
                <ConfirmHero
                    label="Price list row"
                    :value="editingRow ? editingRow.itemName : 'New row'"
                    :detail="
                        editingRow
                            ? `${editingRow.skuCode} · ${editingRow.supplier}`
                            : 'Pack, price and lead time for one supplier'
                    "
                />
                <form id="terms-form" @submit.prevent="submitForm">
                    <div class="form-panel">
                        <DialogDescription class="sr-only">{{
                            editingRow
                                ? `${editingRow.itemName} (${editingRow.skuCode}) · ${editingRow.supplier}`
                                : 'Pack, price and lead time for one supplier and SKU.'
                        }}</DialogDescription
                        ><template v-if="!editingRow">
                            <div
                                class="grid min-w-0 gap-1 text-[12.5px] font-semibold [&_button]:h-11! lg:[&_button]:h-9!"
                            >
                                <p>Supplier (required)</p>
                                <InventorySearchSelect
                                    v-model="create.supplier_public_id"
                                    :show-label="false"
                                    :options="[]"
                                    label="Supplier"
                                    kind="suppliers"
                                    :expected-branch-id="terms.expectedBranchId"
                                />
                                <InputError
                                    :message="create.errors.supplier_public_id"
                                />
                            </div>
                            <div
                                class="grid min-w-0 gap-1 text-[12.5px] font-semibold [&_button]:h-11! lg:[&_button]:h-9!"
                            >
                                <p>SKU (required)</p>
                                <InventorySearchSelect
                                    v-model="create.sku_public_id"
                                    :show-label="false"
                                    :options="[]"
                                    label="SKU"
                                    kind="skus"
                                    context="operations"
                                    :expected-branch-id="terms.expectedBranchId"
                                />
                                <InputError
                                    :message="create.errors.sku_public_id"
                                />
                            </div>
                        </template>
                        <label
                            class="grid min-w-0 gap-1 text-[12.5px] font-semibold"
                            ><span>Pack (required)</span>
                            <Input
                                v-model="f.pack_description"
                                maxlength="60"
                                placeholder="Box of 100"
                                required
                            />
                            <InputError :message="f.errors.pack_description" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[12.5px] font-semibold"
                            ><span>Stock units in one pack (required)</span>
                            <Input
                                v-model="f.pack_quantity"
                                inputmode="decimal"
                                required
                            />
                            <InputError :message="f.errors.pack_quantity" />
                        </label>
                        <label
                            v-if="terms.canSeeCost"
                            class="grid min-w-0 gap-1 text-[12.5px] font-semibold"
                            ><span>Price for one pack (RM, optional)</span>
                            <Input
                                v-model="f.pack_price_rm"
                                inputmode="decimal"
                                placeholder="0.00"
                            />
                            <InputError
                                :message="
                                    (editingRow
                                        ? editPriceError
                                        : priceError) ||
                                    (f.errors as Record<string, string>)
                                        .pack_price_sen
                                "
                            />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[12.5px] font-semibold"
                            ><span>Lead time in days (required)</span>
                            <Input
                                v-model="f.lead_time_days"
                                inputmode="numeric"
                                required
                            />
                            <InputError :message="f.errors.lead_time_days" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[12.5px] font-semibold"
                            ><span>Minimum order in packs (optional)</span>
                            <Input
                                v-model="f.minimum_order_packs"
                                inputmode="numeric"
                            />
                            <InputError
                                :message="f.errors.minimum_order_packs"
                            />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[12.5px] font-semibold"
                            ><span
                                >Name on this supplier's invoice
                                (optional)</span
                            >
                            <Input
                                v-model="f.supplier_invoice_name"
                                maxlength="120"
                                placeholder="As the supplier prints it"
                                data-testid="terms-invoice-name"
                            />
                            <span
                                class="text-[12px] font-normal text-muted-foreground"
                                >Shown when recording this supplier's
                                invoice.</span
                            >
                            <InputError
                                :message="
                                    (f.errors as Record<string, string>)
                                        .supplier_invoice_name
                                "
                            />
                        </label>
                        <label class="flex min-h-11 items-center gap-2 text-sm"
                            ><input
                                v-model="f.is_preferred"
                                type="checkbox"
                                class="size-5"
                            />Preferred supplier for this SKU</label
                        >
                        <label
                            v-if="editingRow"
                            class="flex min-h-11 items-center gap-2 text-sm"
                            ><input
                                v-model="edit.is_active"
                                type="checkbox"
                                class="size-5"
                                @change="
                                    edit.is_preferred =
                                        edit.is_active && edit.is_preferred
                                "
                            />Active</label
                        >
                        <InputError
                            v-if="editingRow"
                            :message="
                                edit.errors.is_preferred ||
                                edit.errors.lock_version
                            "
                        />
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="closeForm(false)"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="f.processing"
                            data-testid="terms-save"
                            >{{
                                editingRow ? 'Save changes' : 'Add row'
                            }}</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>
    </main>
</template>
