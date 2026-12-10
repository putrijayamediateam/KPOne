<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Info, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InventoryHubLinks from '@/components/inventory/InventoryHubLinks.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalTabs } from '@/components/ui/tabs';
import { quantityWithUnit } from '@/lib/inventory-words';
import { formatDate } from '@/lib/presentation';

type Row = {
    id: number;
    public_id: string;
    sku_code: string;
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
                skus: {
                    public_id: string;
                    sku_code: string;
                    item_name: string;
                }[];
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
// Page 51 (owner pick C, 9 Dec 2026): the three tiles in the blue card choose which list shows.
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
const tiles = computed(() => [
    {
        view: 'skus' as View,
        value: props.readiness.total,
        label: props.readiness.total === 1 ? 'SKU' : 'SKUs',
        done: counts.value.units === 0,
        status:
            counts.value.units === 0
                ? 'Units verified'
                : `${counts.value.units} ${counts.value.units === 1 ? 'unit' : 'units'} to verify`,
    },
    {
        view: 'openings' as View,
        value: counts.value.openings,
        label: 'Openings to sign',
        done: counts.value.openings === 0,
        status:
            counts.value.openings === 0
                ? 'All signed off'
                : 'Waiting for a second person',
    },
    {
        view: 'barcodes' as View,
        value: counts.value.barcodes,
        label: 'Shared barcodes',
        done: counts.value.barcodes === 0,
        status:
            counts.value.barcodes === 0
                ? 'Each barcode on one SKU'
                : 'Scanning refuses these',
    },
]);
// Page 51 (owner pick B): the three checks are pill tabs with their counts.
const viewTabs = computed(() =>
    tiles.value.map((tile) => ({
        value: tile.view,
        label:
            tile.view === 'skus'
                ? 'SKUs'
                : tile.view === 'openings'
                  ? 'Openings to sign'
                  : 'Shared barcodes',
        count: tile.value,
    })),
);
const firstLower = (text: string) =>
    text.charAt(0).toLowerCase() + text.slice(1);
const rowReady = (row: Row) =>
    !!row.unit_verification_id &&
    row.mapped &&
    !row.ambiguous &&
    row.signed_count === row.opening_count;
const checksDone = computed(
    () => tiles.value.filter((tile) => tile.done).length,
);
const aboutOpen = ref(false);
const pageNote =
    'Check each SKU and sign off openings. Importing opening stock is a separate page. No balance correction or pilot go-live approval.';
const dispensingNote =
    'Dispensing uses a different unit. Conversion is unsupported; review the references before dispensing.';
const skuOf = (opening: Opening) =>
    props.readiness.rows.find((r) => r.id === opening.inventory_sku_id);
const busy = ref(false);
// STK-9: per-SKU barcode drafts for fixing codes shared by more than one SKU.
const barcodeDrafts = ref<Record<string, string>>({});
function barcodeDraft(skuPublicId: string, code: string): string {
    return barcodeDrafts.value[skuPublicId] ?? code;
}
const savedSku = ref<string | null>(null);
function saveBarcode(skuPublicId: string, value: string) {
    savedSku.value = skuPublicId;
    busy.value = true;
    router.post(
        `/inventory/readiness/barcode/${skuPublicId}`,
        { barcode: value },
        {
            preserveScroll: true,
            preserveState: true,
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
    },
);
</script>
<template>
    <Head title="Inventory pilot readiness" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <!-- Page 51 (owner pick C, 9 Dec 2026): a tab of the Stock hub; the blue card's tiles choose the list. -->
        <PageHeader
            class="text-base"
            title="Stock"
            :description="readiness.branchName"
        >
            <template #actions>
                <InventoryHubLinks current="stock" />
            </template>
        </PageHeader>
        <InventoryHubTabs hub="stock" current="readiness" />

        <!-- Page 51 (owner pick B, 9 Dec 2026): one slim blue card with the overall answer, Import opening stock, the
             pill tabs that choose the list, the search and About; one line a row below. -->
        <section
            class="flex flex-col gap-2 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-2.5 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            :aria-label="`Readiness checks: ${checksDone} of ${tiles.length} done`"
            data-testid="readiness-hero"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-1"
            >
                <p class="text-[13px]" data-testid="readiness-summary">
                    <span
                        class="font-semibold"
                        :class="
                            checksDone === tiles.length
                                ? 'text-success'
                                : 'text-warning-strong'
                        "
                        ><span aria-hidden="true">{{
                            checksDone === tiles.length ? '✓' : '!'
                        }}</span>
                        {{ checksDone }} of {{ tiles.length }} checks done</span
                    ><span class="text-muted-foreground">
                        ·
                        {{
                            tiles
                                .map((tile) => firstLower(tile.status))
                                .join(' · ')
                        }}</span
                    >
                </p>
                <ActionLink
                    v-if="readiness.canImportOpening"
                    href="/inventory/opening-import"
                    variant="default"
                    class="min-h-11 w-full sm:w-fit lg:min-h-8"
                    >Import opening stock</ActionLink
                >
            </div>
            <p
                v-if="readiness.packConversionsWaiting?.length"
                class="flex flex-wrap items-center gap-x-2 px-1 text-[13px]"
                data-testid="pack-conversions-waiting"
            >
                <span
                    class="size-2 rounded-full bg-warning"
                    aria-hidden="true"
                ></span>
                {{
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
                waiting for a check:
                <ActionLink
                    v-for="code in readiness.packConversionsWaiting"
                    :key="code"
                    :href="`/inventory/skus?q=${encodeURIComponent(code)}`"
                    variant="link"
                    class="min-h-11 px-0 lg:min-h-9"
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
            <form
                class="flex flex-wrap items-center gap-2"
                role="search"
                @submit.prevent="run()"
            >
                <OperationalTabs
                    v-model="view"
                    :tabs="viewTabs"
                    label="Readiness checks"
                    variant="pill"
                    wrap
                    data-testid="readiness-tabs"
                />
                <div
                    class="relative min-w-[14rem] flex-1 rounded-full bg-background"
                >
                    <label for="readiness-search" class="sr-only"
                        >Search SKU</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="readiness-search"
                        v-model="search"
                        type="search"
                        maxlength="100"
                        placeholder="Search SKU"
                        class="h-11 rounded-full pl-10 lg:h-9"
                    />
                </div>
                <button type="submit" class="sr-only">Search</button>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-[12.5px] whitespace-nowrap text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                    :aria-expanded="aboutOpen"
                    aria-controls="readiness-about"
                    @click="aboutOpen = !aboutOpen"
                >
                    <Info class="size-4" aria-hidden="true" />
                    {{ aboutOpen ? 'Hide' : 'About this page' }}
                </button>
            </form>
            <div
                v-show="aboutOpen"
                id="readiness-about"
                class="grid gap-3 rounded-xl bg-card/70 px-4 py-3 text-[12.5px] text-muted-foreground lg:grid-cols-2"
            >
                <div class="space-y-2">
                    <p>{{ pageNote }}</p>
                    <p>
                        {{ readiness.total }} SKUs · 25 per page. Search
                        includes items beyond this page. Mapping problems are
                        flagged, never automatically repaired.
                    </p>
                    <p>
                        Each SKU has one base stock unit, with up to 3 decimals.
                        Other units and conversions are refused.
                    </p>
                    <p>
                        Someone other than the person who recorded an opening
                        must sign it off. This page never changes a count. Open
                        questions (responsible clinician, FEFO, regulated items)
                        are in the pharmacist review pack that goes with the
                        pilot papers, not in KPOne.
                    </p>
                </div>
                <div class="space-y-2">
                    <h2 class="text-[13px] font-semibold text-foreground">
                        Why this matters
                    </h2>
                    <p>
                        One verified base unit per SKU keeps every quantity
                        exact. A box and a tablet are never mixed in one count.
                    </p>
                    <p>
                        Opening stock is the start of every later count and
                        report. A second person checks it on the shelf before
                        the pilot starts.
                    </p>
                    <p>
                        One barcode belongs to one SKU in the organisation. A
                        shared code could find the wrong medicine.
                    </p>
                </div>
            </div>
        </section>

        <p
            v-for="(error, key) in page.props.errors"
            :key="key"
            role="alert"
            class="rounded-xl border border-destructive/25 bg-destructive/10 p-3 text-sm text-destructive"
        >
            {{ error }}
        </p>

        <section
            v-show="view === 'skus'"
            class="flex min-w-0 flex-col gap-1 rounded-2xl bg-card px-3.5 pt-3 pb-2.5 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="SKUs"
            data-testid="readiness-skus"
        >
            <article
                v-for="row in readiness.rows"
                :key="row.id"
                class="flex min-w-0 flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-border/60 px-2 py-2 last:border-b-0 lg:min-h-11"
                data-testid="readiness-sku-line"
            >
                <p
                    class="min-w-0 flex-1 basis-60 text-[13px] text-muted-foreground"
                >
                    <span class="text-sm font-semibold text-foreground">{{
                        row.sku_code
                    }}</span>
                    · {{ row.stock_unit || 'base unit not defined'
                    }}<template v-if="row.stock_unit !== row.dispensing_unit">
                        ·
                        <span
                            class="font-medium text-warning-strong"
                            :title="dispensingNote"
                            ><span class="sr-only">{{ dispensingNote }} </span
                            >dispensed in
                            {{ row.dispensing_unit || 'another unit' }}</span
                        ></template
                    >
                    ·
                    <span
                        :class="
                            row.unit_verification_id
                                ? ''
                                : 'font-medium text-warning-strong'
                        "
                        >{{
                            row.unit_verification_id
                                ? 'unit verified'
                                : 'unit not verified'
                        }}</span
                    >
                    ·
                    <span
                        :class="
                            row.ambiguous
                                ? 'font-medium text-destructive'
                                : row.mapped
                                  ? ''
                                  : 'font-medium text-warning-strong'
                        "
                        >{{
                            row.ambiguous
                                ? 'mapping ambiguous, refused'
                                : row.mapped
                                  ? 'mapped'
                                  : 'not mapped'
                        }}</span
                    >
                    ·
                    <span
                        class="tabular-nums"
                        :class="
                            row.signed_count < row.opening_count
                                ? 'font-medium text-warning-strong'
                                : ''
                        "
                        >{{ row.signed_count }} of {{ row.opening_count }}
                        {{ row.opening_count === 1 ? 'opening' : 'openings' }}
                        signed off</span
                    >
                </p>
                <button
                    v-if="readiness.canVerifyUnits && !row.unit_verification_id"
                    type="button"
                    :disabled="busy"
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-50 lg:min-h-8"
                    @click="verify('unit', row.public_id, row.stock_unit)"
                >
                    Verify base unit: {{ row.stock_unit }}
                </button>
                <span
                    v-else-if="rowReady(row)"
                    class="font-semibold text-success"
                    ><span aria-hidden="true">✓</span
                    ><span class="sr-only">Ready</span></span
                >
            </article>
            <p
                v-if="readiness.rows.length === 0"
                class="px-2 py-4 text-muted-foreground"
            >
                No SKUs match this review.
            </p>
            <nav
                v-if="readiness.lastPage > 1"
                aria-label="Readiness pages"
                class="flex flex-wrap items-center gap-3 px-2 pt-2"
            >
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    :disabled="readiness.page <= 1"
                    @click="run(readiness.page - 1)"
                >
                    Previous</button
                ><span class="text-sm"
                    >{{ readiness.page }} / {{ readiness.lastPage }}</span
                ><button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    :disabled="readiness.page >= readiness.lastPage"
                    @click="run(readiness.page + 1)"
                >
                    Next
                </button>
            </nav>
        </section>

        <section
            v-show="view === 'openings'"
            class="flex min-w-0 flex-col gap-1 rounded-2xl bg-card px-3.5 pt-4 pb-2.5 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="openings-heading"
            data-testid="readiness-openings"
        >
            <div
                class="mx-1.5 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1"
            >
                <h2 id="openings-heading" class="text-[15px] font-semibold">
                    Opening counts awaiting independent check
                </h2>
                <p class="text-[13px] text-muted-foreground">
                    For the SKUs on this page. Check batch, location and count
                    on the shelf. You cannot sign your own.
                </p>
            </div>
            <p v-if="readiness.pendingLimited" class="mx-1.5 text-[13px]">
                Results are limited to 25 pending openings per page. Use the
                opening pages to review more.
            </p>
            <article
                v-for="opening in readiness.pending"
                :key="opening.public_id"
                class="flex min-w-0 flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-border/60 px-2 py-2 last:border-b-0 lg:min-h-11"
                data-testid="readiness-opening-line"
            >
                <p
                    class="min-w-0 flex-1 basis-60 text-[13px] text-muted-foreground"
                >
                    <span class="text-sm font-semibold text-foreground">{{
                        skuOf(opening)?.sku_code
                    }}</span>
                    · {{ opening.location_code }} · batch
                    {{ opening.batch_number }} · expires
                    {{ formatDate(opening.expiry_date) }} ·
                    <span class="font-medium text-foreground tabular-nums">{{
                        quantityWithUnit(
                            opening.quantity,
                            skuOf(opening)?.stock_unit,
                        )
                    }}</span>
                </p>
                <button
                    v-if="opening.canVerify"
                    :disabled="busy"
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-50 lg:min-h-8"
                    @click="verify('opening', opening.public_id)"
                >
                    Sign off opening</button
                ><span
                    v-else
                    class="text-xs whitespace-nowrap text-muted-foreground"
                    >Independent authorised checker required</span
                >
            </article>
            <p
                v-if="readiness.pending.length === 0"
                class="mx-1.5 py-3 text-muted-foreground"
            >
                No pending openings on this page.
            </p>
            <nav
                v-if="readiness.openingLastPage > 1"
                aria-label="Opening verification pages"
                class="flex flex-wrap items-center gap-3 px-2 pt-2"
            >
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    :disabled="readiness.openingPage <= 1"
                    @click="openingPage(readiness.openingPage - 1)"
                >
                    Previous openings
                </button>
                <span class="text-sm"
                    >{{ readiness.openingPage }} /
                    {{ readiness.openingLastPage }}</span
                >
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    :disabled="
                        readiness.openingPage >= readiness.openingLastPage
                    "
                    @click="openingPage(readiness.openingPage + 1)"
                >
                    Next openings
                </button>
            </nav>
        </section>

        <section
            v-show="view === 'barcodes'"
            class="flex min-w-0 flex-col gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-labelledby="shared-barcodes-heading"
            data-testid="readiness-barcodes"
        >
            <div
                class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1"
            >
                <h2
                    id="shared-barcodes-heading"
                    class="text-[15px] font-semibold"
                >
                    Barcodes shared by more than one SKU
                </h2>
                <p class="text-[13px] text-muted-foreground">
                    Scanning refuses these codes until each is on one SKU only.
                    <span v-if="!readiness.canFixBarcodes"
                        >A Director, CA Supervisor or Administrator can change
                        barcodes here.</span
                    >
                </p>
            </div>
            <p
                v-if="readiness.sharedBarcodes.rows.length === 0"
                class="text-muted-foreground"
            >
                No shared barcodes.
            </p>
            <article
                v-for="shared in readiness.sharedBarcodes.rows"
                :key="shared.code"
                class="space-y-2 rounded-xl bg-muted/50 p-3"
            >
                <p class="font-mono text-sm break-all">{{ shared.code }}</p>
                <div
                    v-for="sku in shared.skus"
                    :key="sku.public_id"
                    class="flex flex-wrap items-end gap-2"
                >
                    <p class="w-full min-w-0 text-sm break-words">
                        <span class="font-medium">{{ sku.sku_code }}</span>
                        · {{ sku.item_name }}
                    </p>
                    <template v-if="readiness.canFixBarcodes">
                        <label
                            :for="`barcode-${sku.public_id}`"
                            class="min-w-0 flex-1 basis-56 text-sm"
                            >Barcode for {{ sku.sku_code }}
                            <Input
                                :id="`barcode-${sku.public_id}`"
                                :model-value="
                                    barcodeDraft(sku.public_id, shared.code)
                                "
                                maxlength="100"
                                autocomplete="off"
                                :aria-invalid="
                                    savedSku === sku.public_id &&
                                    !!page.props.errors?.barcode
                                "
                                :aria-describedby="
                                    savedSku === sku.public_id &&
                                    page.props.errors?.barcode
                                        ? `barcode-${sku.public_id}-error`
                                        : undefined
                                "
                                class="mt-1 min-h-11"
                                @update:model-value="
                                    barcodeDrafts[sku.public_id] =
                                        String($event)
                                "
                        /></label>
                        <div
                            class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                class="min-h-11"
                                :disabled="busy"
                                :aria-label="`Save barcode for ${sku.sku_code}`"
                                @click="
                                    saveBarcode(
                                        sku.public_id,
                                        barcodeDraft(
                                            sku.public_id,
                                            shared.code,
                                        ),
                                    )
                                "
                            >
                                Save
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                class="min-h-11"
                                :disabled="busy"
                                :aria-label="`Clear barcode for ${sku.sku_code}`"
                                @click="saveBarcode(sku.public_id, '')"
                            >
                                Clear
                            </Button>
                        </div>
                        <p
                            v-if="
                                savedSku === sku.public_id &&
                                page.props.errors?.barcode
                            "
                            :id="`barcode-${sku.public_id}-error`"
                            role="alert"
                            class="w-full text-sm break-words text-destructive"
                        >
                            {{ page.props.errors.barcode }}
                        </p>
                    </template>
                </div>
            </article>
            <p
                v-if="readiness.sharedBarcodes.more"
                class="text-[13px] text-muted-foreground"
            >
                Only the first 50 shared codes are shown. Fix these first.
            </p>
        </section>
    </main>
</template>
