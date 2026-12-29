<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryPills from '@/components/inventory/InventoryPills.vue';
import InventoryTiles from '@/components/inventory/InventoryTiles.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import {
    card,
    chip,
    dialog,
    field,
    fieldLabel,
    row as rowLook,
    rowButton,
    searchBox,
} from '@/lib/inventory-table';
import { quantityWithUnit } from '@/lib/inventory-words';
import { formatDate } from '@/lib/presentation';

type Row = {
    id: number;
    public_id: string;
    sku_code: string;
    item_name: string;
    stock_unit: string;
    purchase_unit: string;
    dispensing_unit: string;
    unit_verification_id: number | null;
    mapped: boolean;
    ambiguous: boolean;
    opening_count: number;
    signed_count: number;
};
type Opening = {
    public_id: string;
    inventory_sku_id: number;
    inventory_batch_id: number;
    batch_number: string;
    expiry_date: string;
    quantity: string;
    location_code: string;
    canVerify: boolean;
};
const props = defineProps<{
    readiness: {
        branchId: number;
        branchName: string;
        rows: Row[];
        checklist?: {
            skus: number;
            unitsToVerify: number;
            openingsToSign: number;
            sharedBarcodes: number;
        };
        q: string;
        page: number;
        lastPage: number;
        total: number;
        pending: Opening[];
        pendingLimited: boolean;
        openingPage: number;
        openingLastPage: number;
        canVerifyUnits: boolean;
        sharedBarcodes: {
            rows: {
                code: string;
                skus: SharedSku[];
            }[];
            more: boolean;
        };
        canFixBarcodes: boolean;
        canImportOpening?: boolean;
        packConversionsWaiting?: string[];
        packConversionsWaitingTotal?: number;
    };
}>();
const search = ref(props.readiness.q);
const page = usePage();
// Owner, 28 Dec 2026: the Stock list look. The three pills choose which list shows.
// The choice travels in the URL on searches and page changes; signing and saving keep the page state.
type View = 'skus' | 'openings' | 'barcodes';
const views: View[] = ['skus', 'openings', 'barcodes'];
const counts = computed(() => ({
    units:
        props.readiness.checklist?.unitsToVerify ??
        props.readiness.rows.filter((r) => !r.unit_verification_id).length,
    openings:
        props.readiness.checklist?.openingsToSign ??
        props.readiness.pending.length,
    barcodes:
        props.readiness.checklist?.sharedBarcodes ??
        props.readiness.sharedBarcodes.rows.length,
}));
const urlView = new URLSearchParams(page.url.split('?')[1] ?? '').get('view');
const view = ref<View>(
    views.includes(urlView as View)
        ? (urlView as View)
        : counts.value.openings > 0
          ? 'openings'
          : counts.value.units === 0 && counts.value.barcodes > 0
            ? 'barcodes'
            : 'skus',
);
const viewTabs = computed(() => [
    { value: 'skus', label: 'SKUs', count: props.readiness.total },
    {
        value: 'openings',
        label: 'Openings to sign',
        count: counts.value.openings,
    },
    {
        value: 'barcodes',
        label: 'Shared barcodes',
        count: counts.value.barcodes,
    },
]);
const left = (value: number) => ({
    value,
    tone: value === 0 ? ('green' as const) : ('amber' as const),
});
const checksDone = computed(
    () => Object.values(counts.value).filter((count) => count === 0).length,
);
const tiles = computed(() => [
    {
        label: 'Checks done',
        value: `${checksDone.value} of 3`,
        tone: checksDone.value === 3 ? ('green' as const) : ('amber' as const),
    },
    { label: 'Units to verify', ...left(counts.value.units) },
    {
        label: 'Openings waiting for a second person',
        ...left(counts.value.openings),
    },
    { label: 'Barcodes on more than one SKU', ...left(counts.value.barcodes) },
]);
const rowReady = (row: Row) =>
    !!row.unit_verification_id &&
    row.mapped &&
    !row.ambiguous &&
    row.signed_count === row.opening_count;
const dispensingNote =
    'Dispensing uses a different unit. Conversion is unsupported; review the references before dispensing.';
const skuOf = (opening: Opening) =>
    props.readiness.rows.find((r) => r.id === opening.inventory_sku_id);
const busy = ref(false);
// STK-9: one SKU at a time, for fixing a code shared by more than one SKU.
type SharedSku = { public_id: string; sku_code: string; item_name: string };
const fixing = ref<{ sku: SharedSku; code: string } | null>(null);
const barcode = ref('');
// An older error on the page never shows in a freshly opened pop-up.
const tried = ref(false);
function openFix(sku: SharedSku, code: string) {
    tried.value = false;
    barcode.value = code;
    fixing.value = { sku, code };
}
function saveBarcode(skuPublicId: string, value: string) {
    busy.value = true;
    tried.value = true;
    router.post(
        `/inventory/readiness/barcode/${skuPublicId}`,
        { barcode: value },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                fixing.value = null;
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
}
const retryKeys = ref<Record<string, string>>({});
const run = (number = 1) =>
    router.get(
        '/inventory/readiness',
        { q: search.value, page: number, view: view.value },
        { preserveState: false },
    );
const openingPage = (number: number) =>
    router.get(
        '/inventory/readiness',
        {
            q: search.value,
            page: props.readiness.page,
            opening_page: number,
            view: view.value,
        },
        { preserveState: false },
    );
const verify = (kind: 'unit' | 'opening', key: string, base?: string) => {
    busy.value = true;
    router.post(
        `/inventory/readiness/${kind}/${key}`,
        {
            expected_branch_id: props.readiness.branchId,
            lock_version: 0,
            retry_key: (retryKeys.value[`${kind}/${key}`] ??=
                crypto.randomUUID()),
            ...(base ? { base_unit: base } : {}),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                busy.value = false;
            },
        },
    );
};
watch(
    () => props.readiness.branchId,
    () => {
        search.value = '';
        retryKeys.value = {};
        busy.value = false;
        fixing.value = null;
    },
);
</script>
<template>
    <Head title="Stock readiness" />
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Inventory" hide-branch />
        <InventoryHubTabs hub="setup" current="readiness" />
        <InventoryTiles :tiles="tiles" />

        <template v-if="!fixing">
            <p
                v-for="(error, key) in page.props.errors"
                :key="key"
                role="alert"
                class="rounded-xl border border-destructive/25 bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ error }}
            </p>
        </template>

        <section :class="card" aria-label="Stock readiness">
            <div class="flex flex-wrap items-center gap-2.5 px-2">
                <form
                    class="relative w-full max-w-[320px] lg:max-w-[250px]"
                    role="search"
                    @submit.prevent="run()"
                >
                    <label for="readiness-search" class="sr-only"
                        >Search name or code</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        id="readiness-search"
                        v-model="search"
                        type="search"
                        maxlength="100"
                        placeholder="Search name or code"
                        :class="searchBox"
                        @search="run()"
                    />
                </form>
                <InventoryPills
                    v-model="view"
                    :pills="viewTabs"
                    label="Readiness checks"
                    data-testid="readiness-tabs"
                />
                <ActionLink
                    v-if="readiness.canImportOpening"
                    href="/inventory/opening-import"
                    variant="default"
                    class="ml-auto h-11 rounded-full text-[13px] max-sm:w-full lg:h-9"
                    >Import opening stock</ActionLink
                >
            </div>
            <p
                v-if="readiness.packConversionsWaiting?.length"
                class="flex flex-wrap items-center gap-x-2 px-2 pt-3 text-[13px]"
                data-testid="pack-conversions-waiting"
            >
                <span :class="chip.amber"
                    >{{
                        readiness.packConversionsWaitingTotal ??
                        readiness.packConversionsWaiting.length
                    }}
                    pack
                    {{
                        (readiness.packConversionsWaitingTotal ??
                            readiness.packConversionsWaiting.length) === 1
                            ? 'conversion'
                            : 'conversions'
                    }}
                    waiting for a check</span
                >
                <ActionLink
                    v-for="code in readiness.packConversionsWaiting"
                    :key="code"
                    :href="`/inventory/skus?q=${encodeURIComponent(code)}`"
                    variant="link"
                    class="min-h-11 px-0 text-[13px] lg:min-h-0"
                    >{{ code }}</ActionLink
                ><span
                    v-if="
                        (readiness.packConversionsWaitingTotal ?? 0) >
                        readiness.packConversionsWaiting.length
                    "
                    >and
                    {{
                        (readiness.packConversionsWaitingTotal ?? 0) -
                        readiness.packConversionsWaiting.length
                    }}
                    more</span
                >
            </p>

            <div v-show="view === 'skus'" data-testid="readiness-skus">
                <p
                    v-if="readiness.rows.length === 0"
                    class="px-2 py-6 text-[13px] text-muted-foreground"
                >
                    No SKUs match. Try another name or code.
                </p>
                <table
                    v-else
                    class="mt-1.5 w-full text-[13px] max-lg:block"
                    aria-label="SKUs"
                >
                    <thead class="max-lg:sr-only">
                        <tr class="text-left text-muted-foreground">
                            <th class="px-2 py-2 font-medium">Product</th>
                            <th class="px-2 py-2 font-medium">Stock unit</th>
                            <th
                                class="px-2 py-2 font-medium"
                                title="Linked to a medicine in Product &amp; service"
                            >
                                Linked medicine
                            </th>
                            <th class="px-2 py-2 font-medium">
                                Openings signed
                            </th>
                            <th class="px-2 py-2 text-right font-medium">
                                Ready
                            </th>
                        </tr>
                    </thead>
                    <tbody class="max-lg:block">
                        <tr
                            v-for="row in readiness.rows"
                            :key="row.id"
                            :class="rowLook"
                            data-testid="readiness-sku-line"
                        >
                            <td class="min-w-0 max-lg:w-full">
                                <span class="block font-semibold">{{
                                    row.item_name
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ row.sku_code }}</span
                                >
                            </td>
                            <td>
                                {{ row.stock_unit || 'Not defined' }}
                                <span
                                    class="ml-1"
                                    :class="
                                        row.unit_verification_id
                                            ? chip.green
                                            : chip.amber
                                    "
                                    >{{
                                        row.unit_verification_id
                                            ? 'Verified'
                                            : 'Not verified'
                                    }}</span
                                >
                                <span
                                    v-if="
                                        row.stock_unit !== row.dispensing_unit
                                    "
                                    class="block text-xs text-[#8a5a00] dark:text-amber-300"
                                    :title="dispensingNote"
                                    ><span class="sr-only"
                                        >{{ dispensingNote }} </span
                                    >dispensed in
                                    {{
                                        row.dispensing_unit || 'another unit'
                                    }}</span
                                >
                            </td>
                            <td>
                                <span
                                    :class="
                                        row.ambiguous
                                            ? chip.red
                                            : row.mapped
                                              ? chip.green
                                              : chip.amber
                                    "
                                    >{{
                                        row.ambiguous
                                            ? 'Linked more than once'
                                            : row.mapped
                                              ? 'Linked'
                                              : 'Not linked'
                                    }}</span
                                >
                            </td>
                            <td class="tabular-nums">
                                <span class="text-muted-foreground lg:hidden"
                                    >Openings signed </span
                                ><span
                                    v-if="row.opening_count === 0"
                                    class="text-muted-foreground"
                                    >None recorded</span
                                ><span
                                    v-else
                                    :class="
                                        row.signed_count < row.opening_count
                                            ? chip.amber
                                            : ''
                                    "
                                    >{{ row.signed_count }} of
                                    {{ row.opening_count }}</span
                                >
                            </td>
                            <td class="text-right max-lg:ml-auto">
                                <button
                                    v-if="
                                        readiness.canVerifyUnits &&
                                        !row.unit_verification_id
                                    "
                                    type="button"
                                    :disabled="busy"
                                    :class="rowButton"
                                    @click="
                                        verify(
                                            'unit',
                                            row.public_id,
                                            row.stock_unit,
                                        )
                                    "
                                >
                                    Verify base unit: {{ row.stock_unit }}
                                </button>
                                <span
                                    v-else
                                    :class="
                                        rowReady(row) ? chip.green : chip.grey
                                    "
                                    >{{
                                        rowReady(row) ? 'Ready' : 'Not yet'
                                    }}</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <CompactPagination
                    v-if="readiness.lastPage > 1"
                    class="px-2 pt-2"
                    :current-page="readiness.page"
                    :last-page="readiness.lastPage"
                    :total="readiness.total"
                    @change="run"
                />
            </div>

            <div v-show="view === 'openings'" data-testid="readiness-openings">
                <p class="px-2 pt-3 text-[13px] text-muted-foreground">
                    For the SKUs on this page. Check batch, location and count
                    on the shelf. You cannot sign your own. Signing never
                    changes a count.
                </p>
                <p
                    v-if="readiness.pending.length === 0"
                    class="px-2 py-6 text-[13px] text-muted-foreground"
                >
                    No pending openings on this page.
                </p>
                <table
                    v-else
                    class="mt-1.5 w-full text-[13px] max-lg:block"
                    aria-label="Openings to sign"
                >
                    <thead class="max-lg:sr-only">
                        <tr class="text-left text-muted-foreground">
                            <th class="px-2 py-2 font-medium">Product</th>
                            <th class="px-2 py-2 font-medium">Location</th>
                            <th class="px-2 py-2 text-right font-medium">
                                Counted
                            </th>
                            <th class="px-2 py-2 font-medium">Expiry</th>
                            <th class="px-2 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="max-lg:block">
                        <tr
                            v-for="opening in readiness.pending"
                            :key="opening.public_id"
                            :class="rowLook"
                            data-testid="readiness-opening-line"
                        >
                            <td class="min-w-0 max-lg:w-full">
                                <span class="block font-semibold">{{
                                    skuOf(opening)?.item_name
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ skuOf(opening)?.sku_code }} · batch
                                    {{ opening.batch_number }}</span
                                >
                            </td>
                            <td>{{ opening.location_code }}</td>
                            <td
                                class="font-semibold whitespace-nowrap tabular-nums lg:text-right"
                            >
                                {{
                                    quantityWithUnit(
                                        opening.quantity,
                                        skuOf(opening)?.stock_unit,
                                    )
                                }}
                            </td>
                            <td class="whitespace-nowrap">
                                {{ formatDate(opening.expiry_date) }}
                            </td>
                            <td class="text-right max-lg:ml-auto">
                                <button
                                    v-if="opening.canVerify"
                                    type="button"
                                    :disabled="busy"
                                    :class="rowButton"
                                    @click="
                                        verify('opening', opening.public_id)
                                    "
                                >
                                    Sign off opening
                                </button>
                                <span
                                    v-else
                                    class="text-xs text-muted-foreground"
                                    >Independent authorised checker
                                    required</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <CompactPagination
                    v-if="readiness.openingLastPage > 1"
                    class="px-2 pt-2"
                    :current-page="readiness.openingPage"
                    :last-page="readiness.openingLastPage"
                    @change="openingPage"
                />
            </div>

            <div v-show="view === 'barcodes'" data-testid="readiness-barcodes">
                <p
                    v-if="readiness.sharedBarcodes.rows.length === 0"
                    class="px-2 py-6 text-[13px] text-muted-foreground"
                >
                    No shared barcodes.
                </p>
                <template v-else>
                    <p class="px-2 pt-3 text-[13px] text-muted-foreground">
                        Scanning refuses these codes until each is on one SKU
                        only.<template v-if="!readiness.canFixBarcodes">
                            A Director, Administrator, Finance Officer or Panel
                            Officer can change a barcode.</template
                        >
                    </p>
                    <table
                        class="mt-1.5 w-full text-[13px] max-lg:block"
                        aria-label="Barcodes shared by more than one SKU"
                    >
                        <thead class="max-lg:sr-only">
                            <tr class="text-left text-muted-foreground">
                                <th class="px-2 py-2 font-medium">Product</th>
                                <th class="px-2 py-2 font-medium">Barcode</th>
                                <th class="px-2 py-2">
                                    <span class="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody
                            v-for="shared in readiness.sharedBarcodes.rows"
                            :key="shared.code"
                            class="max-lg:block"
                        >
                            <tr
                                v-for="sku in shared.skus"
                                :key="sku.public_id"
                                :class="rowLook"
                            >
                                <td class="min-w-0 max-lg:w-full">
                                    <span class="block font-semibold">{{
                                        sku.item_name
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ sku.sku_code }}</span
                                    >
                                </td>
                                <td class="break-all tabular-nums">
                                    {{ shared.code }}
                                </td>
                                <td class="text-right max-lg:ml-auto">
                                    <button
                                        v-if="readiness.canFixBarcodes"
                                        type="button"
                                        :class="rowButton"
                                        :aria-label="`Change barcode for ${sku.sku_code}`"
                                        @click="openFix(sku, shared.code)"
                                    >
                                        Change barcode
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        v-if="readiness.sharedBarcodes.more"
                        class="px-2 pt-2 text-[13px] text-muted-foreground"
                    >
                        Only the first 50 shared codes are shown. Fix these
                        first.
                    </p>
                </template>
            </div>
        </section>

        <Dialog
            :open="fixing !== null"
            @update:open="(open: boolean) => !open && (fixing = null)"
        >
            <DialogContent
                :class="dialog"
                data-testid="readiness-barcode-dialog"
            >
                <DialogHeader class="text-left">
                    <DialogTitle class="text-[17px]"
                        >Change barcode</DialogTitle
                    >
                    <DialogDescription class="text-[13px]"
                        >One barcode belongs to one SKU. A shared code could
                        find the wrong medicine.</DialogDescription
                    >
                </DialogHeader>
                <form
                    v-if="fixing"
                    class="grid gap-3.5"
                    @submit.prevent="saveBarcode(fixing.sku.public_id, barcode)"
                >
                    <ConfirmHero
                        :label="fixing.sku.sku_code"
                        :value="fixing.sku.item_name"
                        :detail="`Barcode now ${fixing.code}`"
                    />
                    <label :class="fieldLabel"
                        ><span>Barcode for this SKU</span
                        ><input
                            v-model="barcode"
                            maxlength="100"
                            autocomplete="off"
                            :aria-invalid="
                                tried && !!page.props.errors?.barcode
                            "
                            :class="field" /><InputError
                            :message="
                                tried ? page.props.errors?.barcode : undefined
                            "
                    /></label>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <button
                            type="button"
                            class="mr-auto min-h-11 text-[13px] font-semibold text-destructive hover:underline disabled:opacity-50 lg:min-h-9"
                            :disabled="busy"
                            :aria-label="`Clear barcode for ${fixing.sku.sku_code}`"
                            @click="saveBarcode(fixing.sku.public_id, '')"
                        >
                            Clear barcode
                        </button>
                        <Button
                            type="button"
                            variant="outline"
                            class="h-11 rounded-full lg:h-9"
                            @click="fixing = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="h-11 rounded-full lg:h-9"
                            :disabled="busy"
                            :aria-label="`Save barcode for ${fixing.sku.sku_code}`"
                            >Save</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
