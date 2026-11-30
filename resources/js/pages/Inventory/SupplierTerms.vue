<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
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
            },
            onFinish: () => {
                create.idempotency_key = crypto.randomUUID();
            },
        });
};

const editing = ref<string | null>(null);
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
            editing.value = null;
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
        class="mx-auto flex w-full max-w-[1600px] flex-col gap-4 px-4 py-6 text-sm lg:px-8"
    >
        <BackLink href="/inventory" label="Inventory" />
        <PageHeader
            title="Supplier price list"
            :description="`${terms.branchName} · Pack sizes, prices and lead times for each supplier and SKU.`"
        >
            <template v-if="terms.canManage" #actions>
                <Button
                    type="submit"
                    form="terms-form"
                    class="min-h-11 w-full rounded-full sm:w-auto lg:min-h-9"
                    :disabled="f.processing"
                    data-testid="terms-save"
                    >{{ editingRow ? 'Save changes' : 'Add row' }}</Button
                >
            </template>
        </PageHeader>

        <!-- Port (demo SupplierPriceList): the list card beside a 320 px form column. -->
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start">
            <section
                class="flex min-w-0 flex-1 flex-col gap-3 rounded-[14px] border bg-card p-4 shadow-card"
                aria-label="Price list"
            >
                <div class="flex flex-wrap items-center gap-2.5">
                    <h2 class="text-[17px] font-semibold">
                        Supplier price list
                    </h2>
                    <span class="text-[12.5px] text-muted-foreground"
                        >Pack sizes, prices and lead times per supplier and
                        SKU</span
                    >
                    <div
                        class="flex flex-wrap gap-1.5 sm:ml-auto"
                        role="group"
                        aria-label="Show"
                    >
                        <button
                            v-for="option in statusOptions"
                            :key="option.value"
                            type="button"
                            class="min-h-11 cursor-pointer rounded-full px-3.5 text-[13px] whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                            :class="
                                status === option.value
                                    ? 'bg-card font-semibold text-foreground shadow-[inset_0_0_0_1.5px_var(--foreground)]'
                                    : 'bg-muted text-foreground'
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
                    class="text-[12.5px] text-muted-foreground"
                    data-testid="price-hidden-note"
                >
                    Prices are shown only to a Director or Finance Officer.
                    Reorder suggestions use the preferred supplier's pack, lead
                    time and minimum order.
                </p>
                <p v-else class="text-[12.5px] text-muted-foreground">
                    Reorder suggestions use the preferred supplier's pack, lead
                    time and minimum order.
                </p>
                <form
                    class="flex flex-wrap gap-2"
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
                        class="h-11 min-w-0 flex-1 basis-60 rounded-[14px] border-0 bg-muted lg:h-9"
                    />
                    <Button
                        type="submit"
                        variant="secondary"
                        class="h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:h-9"
                        >Search</Button
                    >
                </form>

                <p
                    v-if="terms.rows.length === 0"
                    class="rounded-xl bg-card-quiet p-6 text-center text-sm text-muted-foreground"
                >
                    No price list rows yet.
                </p>
                <ul v-else class="divide-y" aria-label="Price list rows">
                    <li
                        class="hidden px-2.5 pb-1.5 text-[11px] font-semibold text-muted-foreground uppercase sm:grid"
                        :class="rowGrid"
                        aria-hidden="true"
                    >
                        <span>SKU</span><span>Supplier</span><span>Pack</span
                        ><span class="text-right">Price for one pack</span
                        ><span class="text-right">Lead time</span
                        ><span class="text-right">Minimum order</span
                        ><span></span>
                    </li>
                    <li
                        v-for="row in terms.rows"
                        :key="row.publicId"
                        class="min-h-[52px] gap-y-1 px-2.5 py-2"
                        :class="[
                            rowGrid,
                            editing === row.publicId ? 'bg-card-quiet' : '',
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
                                >RM
                                {{ formatRinggit(row.packPriceSen) }}</template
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
                                variant="secondary"
                                class="h-11 rounded-full border-0 bg-muted px-4 hover:bg-muted/70 lg:h-9"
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

            <aside
                class="flex w-full min-w-0 flex-col gap-4 lg:w-[320px] lg:shrink-0"
            >
                <section
                    v-if="terms.canManage"
                    aria-labelledby="add-terms-heading"
                    class="rounded-[14px] border bg-card p-4 shadow-card"
                >
                    <form
                        id="terms-form"
                        class="flex flex-col gap-2.5"
                        @submit.prevent="submitForm"
                    >
                        <h2
                            id="add-terms-heading"
                            class="text-base font-semibold"
                        >
                            {{
                                editingRow
                                    ? 'Edit price list row'
                                    : 'Add a price list row'
                            }}
                        </h2>
                        <p
                            v-if="editingRow"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            {{ editingRow.itemName }} ({{ editingRow.skuCode }})
                            · {{ editingRow.supplier }}
                        </p>
                        <template v-else>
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
                            >Pack (required)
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
                            >Stock units in one pack (required)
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
                            >Price for one pack (RM, optional)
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
                            >Lead time in days (required)
                            <Input
                                v-model="f.lead_time_days"
                                inputmode="numeric"
                                required
                            />
                            <InputError :message="f.errors.lead_time_days" />
                        </label>
                        <label
                            class="grid min-w-0 gap-1 text-[12.5px] font-semibold"
                            >Minimum order in packs (optional)
                            <Input
                                v-model="f.minimum_order_packs"
                                inputmode="numeric"
                            />
                            <InputError
                                :message="f.errors.minimum_order_packs"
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
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="editingRow"
                                type="button"
                                variant="secondary"
                                class="h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:h-9"
                                @click="editing = null"
                                >Cancel</Button
                            >
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Press
                            <strong>{{
                                editingRow ? 'Save changes' : 'Add row'
                            }}</strong>
                            at the top to save.
                        </p>
                    </form>
                </section>
                <section
                    class="flex flex-col gap-2 rounded-[14px] border bg-card p-4 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">Related</h2>
                    <Button
                        as-child
                        variant="secondary"
                        class="h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:h-9"
                        ><a href="/inventory/reorder-suggestions"
                            >Reorder suggestions</a
                        ></Button
                    >
                    <Button
                        as-child
                        variant="secondary"
                        class="h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:h-9"
                        ><a href="/inventory/skus">SKUs</a></Button
                    >
                </section>
            </aside>
        </div>
    </main>
</template>
