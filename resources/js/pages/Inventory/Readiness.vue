<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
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
// CL3 (demo checklist): the three checks KPOne records, counted across every page by the server.
// When something waits for a second person's sign-off, that list is the main work: it comes before the SKU cards.
// With nothing to sign the order is unchanged.
const pendingFirst = computed(
    () => (props.readiness.checklist?.openingsToSign ?? 0) > 0,
);
const checks = computed(() => {
    const c = props.readiness.checklist;

    if (!c) {
        return [];
    }

    return [
        {
            label: 'Units verified',
            done: c.unitsToVerify === 0,
            waiting: `${c.unitsToVerify} to verify`,
        },
        {
            label: 'Openings signed off',
            done: c.openingsToSign === 0,
            waiting: `${c.openingsToSign} to sign`,
        },
        {
            label: 'Barcodes unique',
            done: c.sharedBarcodes === 0,
            waiting: `${c.sharedBarcodes} shared`,
        },
    ];
});
const checksDone = computed(
    () => checks.value.filter((check) => check.done).length,
);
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
            onFinish: () => {
                busy.value = false;
            },
        },
    );
}
const retryKeys = ref<Record<string, string>>({});
const page = usePage();
const run = (number = 1) =>
    router.get(
        '/inventory/readiness',
        { q: search.value, page: number },
        { preserveState: false },
    );
const openingPage = (number: number) =>
    router.get(
        '/inventory/readiness',
        { q: search.value, page: props.readiness.page, opening_page: number },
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
        class="mx-auto grid w-full max-w-[1600px] min-w-0 grid-cols-[minmax(0,1fr)] items-start gap-4 px-4 py-4 sm:px-6 lg:grid-cols-[minmax(0,1fr)_300px] lg:gap-x-5 lg:gap-y-0 lg:px-8 lg:py-6 lg:[&>*]:col-start-1 lg:[&>*]:mb-4 [&>a]:justify-self-start"
    >
        <BackLink href="/inventory" label="Inventory" />
        <PageHeader
            class="lg:col-span-2"
            title="Pilot readiness"
            :description="`${readiness.branchName} · Check each SKU and sign off openings. Importing opening stock is a separate page. No balance correction or pilot go-live approval.`"
        />
        <div
            v-if="readiness.canImportOpening"
            class="flex flex-wrap gap-2 lg:hidden"
            data-testid="import-opening-phone"
        >
            <ActionLink
                href="/inventory/opening-import"
                variant="outline"
                class="min-h-11"
                >Import opening stock</ActionLink
            >
        </div>
        <p
            v-if="readiness.packConversionsWaiting?.length"
            class="flex flex-wrap items-center gap-2 text-sm"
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
        <div
            v-if="readiness.checklist"
            class="flex min-w-0 flex-wrap gap-2.5"
            data-testid="readiness-strip"
        >
            <div
                class="flex min-h-12 items-center gap-2 rounded-xl bg-card px-4 shadow-card"
            >
                <span class="text-lg font-semibold tracking-tight"
                    >{{ checksDone }} of {{ checks.length }}</span
                ><span class="text-[13px] text-muted-foreground"
                    >checks done</span
                >
            </div>
            <div
                v-for="tile in [
                    {
                        value: readiness.checklist.unitsToVerify,
                        label: 'units to verify',
                    },
                    {
                        value: readiness.checklist.openingsToSign,
                        label: 'openings to sign',
                    },
                    {
                        value: readiness.checklist.sharedBarcodes,
                        label: 'duplicate barcodes',
                    },
                ]"
                :key="tile.label"
                class="flex min-h-12 items-center gap-2 rounded-xl bg-card px-4 shadow-card"
            >
                <span class="text-lg font-semibold tracking-tight">{{
                    tile.value
                }}</span
                ><span class="text-[13px] text-muted-foreground">{{
                    tile.label
                }}</span>
            </div>
        </div>
        <!-- CL3 (demo Pilot readiness): the import link and the rules in a side panel; the SKUs and openings in
             cards on the left. -->
        <aside
            class="flex min-w-0 flex-col gap-3 max-lg:order-last lg:col-start-2! lg:row-span-12 lg:row-start-3"
        >
            <div
                v-if="readiness.canImportOpening"
                class="flex flex-wrap gap-2 max-lg:hidden lg:mb-3!"
            >
                <ActionLink
                    href="/inventory/opening-import"
                    variant="outline"
                    class="min-h-11 lg:min-h-9"
                    >Import opening stock</ActionLink
                >
            </div>
            <section
                v-if="readiness.checklist"
                class="rounded-xl bg-card px-3 py-4 shadow-card"
                data-testid="readiness-checklist"
            >
                <h2
                    class="px-2 pb-1.5 text-[11px] font-semibold tracking-[0.05em] text-muted-foreground uppercase"
                >
                    Checklist · {{ readiness.branchName }}
                </h2>
                <ul>
                    <li
                        v-for="check in checks"
                        :key="check.label"
                        class="flex min-h-10 items-center gap-2.5 px-2 text-[13px]"
                    >
                        <span
                            class="flex size-[22px] flex-none items-center justify-center rounded-full text-xs font-bold"
                            :class="
                                check.done
                                    ? 'bg-success-wash text-success'
                                    : 'bg-warning-wash text-warning-strong'
                            "
                            aria-hidden="true"
                            >{{ check.done ? '✓' : '!' }}</span
                        ><span class="flex-1"
                            >{{ check.label
                            }}<span v-if="check.done" class="sr-only"
                                >: done</span
                            ></span
                        ><span
                            v-if="!check.done"
                            class="rounded-full bg-warning-wash px-2 py-0.5 text-xs font-medium whitespace-nowrap text-warning-strong"
                            ><span class="sr-only">Not done yet: </span
                            >{{ check.waiting }}</span
                        >
                    </li>
                </ul>
            </section>
            <section
                class="space-y-2 rounded-xl bg-card px-4 py-[18px] text-[12.5px] text-muted-foreground shadow-card"
            >
                <p>
                    Each SKU has one base stock unit, with up to 3 decimals.
                    Other units and conversions are refused.
                </p>
                <p>
                    Someone other than the person who recorded an opening must
                    sign it off. This page never changes a count. Open questions
                    (responsible clinician, FEFO, regulated items) are in the
                    pharmacist review pack that goes with the pilot papers, not
                    in KPOne.
                </p>
            </section>
            <section
                v-if="readiness.checklist"
                class="space-y-2 rounded-xl bg-card px-4 py-[18px] text-[12.5px] text-muted-foreground shadow-card"
            >
                <h2 class="text-[13px] font-semibold text-foreground">
                    Why this matters
                </h2>
                <p>
                    One verified base unit per SKU keeps every quantity exact. A
                    box and a tablet are never mixed in one count.
                </p>
                <p>
                    Opening stock is the start of every later count and report.
                    A second person checks it on the shelf before the pilot
                    starts.
                </p>
                <p>
                    One barcode belongs to one SKU in the organisation. A shared
                    code could find the wrong medicine.
                </p>
            </section>
        </aside>
        <p
            v-for="(error, key) in page.props.errors"
            :key="key"
            role="alert"
            class="rounded-xl border border-destructive/25 bg-destructive/10 p-3 text-sm text-destructive"
        >
            {{ error }}
        </p>
        <form
            class="flex min-w-0 flex-wrap gap-2"
            :class="pendingFirst ? 'order-2' : ''"
            @submit.prevent="run()"
        >
            <label class="grid min-w-0 flex-1 gap-1 text-sm"
                ><span class="sr-only">Search SKU</span
                ><input
                    v-model="search"
                    maxlength="100"
                    placeholder="Search SKU"
                    class="min-h-11 min-w-0 rounded-[10px] border-0 bg-muted px-3 placeholder:text-muted-foreground" /></label
            ><button
                class="inline-flex min-h-11 items-center justify-center self-end rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                type="submit"
            >
                Search
            </button>
        </form>
        <p
            class="text-sm text-muted-foreground"
            :class="pendingFirst ? 'order-2' : ''"
        >
            {{ readiness.total }} SKUs · 25 per page. Search includes items
            beyond this page. Mapping problems are flagged, never automatically
            repaired.
        </p>
        <div
            class="grid min-w-0 gap-4 lg:grid-cols-2"
            :class="pendingFirst ? 'order-2' : ''"
        >
            <article
                v-for="row in readiness.rows"
                :key="row.id"
                class="min-w-0 space-y-3 rounded-xl bg-card p-4 shadow-card"
            >
                <h2 class="font-semibold break-words">{{ row.sku_code }}</h2>
                <dl class="grid grid-cols-2 gap-2 text-sm">
                    <dt>Base stock unit</dt>
                    <dd class="break-words">
                        {{ row.stock_unit || 'Not defined' }}
                    </dd>
                    <dt>Unit verified</dt>
                    <dd>
                        {{ row.unit_verification_id ? 'Yes' : 'Not verified' }}
                    </dd>
                    <dt>Medicine mapping</dt>
                    <dd>
                        {{
                            row.ambiguous
                                ? 'Ambiguous — refused'
                                : row.mapped
                                  ? 'Unambiguous'
                                  : 'Not mapped'
                        }}
                    </dd>
                    <dt>Opening recorded</dt>
                    <dd>{{ row.opening_count }}</dd>
                    <dt>Openings signed off</dt>
                    <dd>{{ row.signed_count }} / {{ row.opening_count }}</dd>
                </dl>
                <p
                    v-if="row.stock_unit !== row.dispensing_unit"
                    class="text-sm text-warning"
                >
                    Dispensing uses a different unit. Conversion is unsupported;
                    review the references before dispensing.
                </p>
                <button
                    v-if="readiness.canVerifyUnits && !row.unit_verification_id"
                    type="button"
                    :disabled="busy"
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-50 lg:min-h-9"
                    @click="verify('unit', row.public_id, row.stock_unit)"
                >
                    Verify base unit: {{ row.stock_unit }}
                </button>
            </article>
        </div>
        <p
            v-if="readiness.rows.length === 0"
            class="rounded-xl bg-card p-5 shadow-card"
            :class="pendingFirst ? 'order-2' : ''"
        >
            No SKUs match this review.
        </p>
        <nav
            aria-label="Readiness pages"
            class="flex flex-wrap items-center gap-3"
            :class="pendingFirst ? 'order-2' : ''"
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
        <section class="space-y-3" :class="pendingFirst ? 'order-1' : ''">
            <h2 class="text-lg font-semibold">
                Opening counts awaiting independent check
            </h2>
            <p class="text-sm text-muted-foreground">
                For the SKUs on this page. Verify batch, location and the
                physical count independently before signing. Self-sign-off is
                unavailable.
            </p>
            <p v-if="readiness.pendingLimited" class="text-sm">
                Results are limited to 25 pending openings per page. Use the
                opening pages to review more.
            </p>
            <article
                v-for="opening in readiness.pending"
                :key="opening.public_id"
                class="flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-xl bg-card p-4 shadow-card"
            >
                <div class="min-w-0 text-sm">
                    <p class="break-words">
                        {{
                            readiness.rows.find(
                                (r) => r.id === opening.inventory_sku_id,
                            )?.sku_code
                        }}
                        · {{ opening.location_code }}
                    </p>
                    <p>
                        Batch {{ opening.batch_number }} · expires
                        {{ formatDate(opening.expiry_date) }} ·
                        {{ opening.quantity }}
                        {{
                            readiness.rows.find(
                                (r) => r.id === opening.inventory_sku_id,
                            )?.stock_unit
                        }}
                    </p>
                </div>
                <button
                    v-if="opening.canVerify"
                    :disabled="busy"
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-50 lg:min-h-9"
                    @click="verify('opening', opening.public_id)"
                >
                    Sign off opening</button
                ><span v-else class="text-sm text-muted-foreground"
                    >Independent authorised checker required</span
                >
            </article>
            <p v-if="readiness.pending.length === 0" class="text-sm">
                No pending openings on this page.
            </p>
            <nav
                aria-label="Opening verification pages"
                class="flex flex-wrap items-center gap-3"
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
            class="space-y-3"
            :class="pendingFirst ? 'order-3' : ''"
            aria-labelledby="shared-barcodes-heading"
        >
            <h2 id="shared-barcodes-heading" class="text-lg font-semibold">
                Barcodes shared by more than one SKU
            </h2>
            <p class="text-sm text-muted-foreground">
                Scanning refuses these codes until each is on one SKU only. Give
                each SKU its own barcode, or clear the wrong one.
                <span v-if="!readiness.canFixBarcodes"
                    >A Director, CA Supervisor or Administrator can change
                    barcodes here.</span
                >
            </p>
            <p
                v-if="readiness.sharedBarcodes.rows.length === 0"
                class="text-sm text-muted-foreground"
            >
                No shared barcodes.
            </p>
            <article
                v-for="shared in readiness.sharedBarcodes.rows"
                :key="shared.code"
                class="space-y-2 rounded-xl border bg-card-quiet p-3"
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
                class="text-sm text-muted-foreground"
            >
                Only the first 50 shared codes are shown. Fix these first.
            </p>
        </section>
    </main>
</template>
