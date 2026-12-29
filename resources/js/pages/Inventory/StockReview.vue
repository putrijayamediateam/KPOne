<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import InventoryPills from '@/components/inventory/InventoryPills.vue';
import InventoryTiles from '@/components/inventory/InventoryTiles.vue';
import ReportDifferenceSheet from '@/components/inventory/ReportDifferenceSheet.vue';
import type {
    DifferenceState,
    DifferenceTarget,
} from '@/components/inventory/ReportDifferenceSheet.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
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
import { openRow } from '@/composables/useRowLink';
import {
    card,
    chip,
    dialog as dialogBox,
    row as rowLook,
    rowButton,
    rowClick,
    searchBox,
} from '@/lib/inventory-table';
import { quantityWithUnit } from '@/lib/inventory-words';
import { formatDate } from '@/lib/presentation';
import { trimQuantity } from '@/lib/supplier-terms';
type Review = {
    id: number;
    version: number;
    reviewer: string;
    when: string;
    outcome: string;
    reviewBy: string | null;
    overdue: boolean;
};
type Row = {
    item_id: number;
    sku_code: string;
    item: string;
    location: string;
    stock_unit: string;
    batch: string | null;
    expiry: string | null;
    quantity: string;
    held: string;
    reorder_level: string | null;
    lock_version: number;
    latest: Review | null;
    history: Review[];
    // STK-45: on Expiring and Expired rows only, for P10 holders.
    difference?: DifferenceState;
};
type Kind = 'low_stock' | 'expiring' | 'expired';
// STK-42: the read-only "At risk in 6 months" section. Value keys arrive only for people who may see cost.
type AtRiskRow = {
    item_id: number;
    sku_code: string;
    item: string;
    location: string;
    stock_unit: string;
    batch: string | null;
    expiry: string;
    quantity: string;
    daysLeft: number;
    skuBatches: number;
    value?: string | null;
    estimate?: boolean;
    part?: boolean;
    difference?: DifferenceState;
};
type AtRisk = {
    days: number;
    sortedBy: 'value' | 'expiry';
    tooManyToValue: boolean;
    rows: AtRiskRow[];
    total: number;
    page: number;
    lastPage: number;
    banner?: string;
};
type List = { rows: Row[]; total: number; page: number; lastPage: number };
const props = defineProps<{
    review: {
        branchId: number;
        branchName: string;
        today: string;
        windowDays: number;
        canManage: boolean;
        q: string;
        lists: Record<Kind, List>;
    };
    atRisk: AtRisk;
    differences?: { canReport: boolean; expectedBranchId?: number };
}>();
// STK-45: Report a difference on batch rows (never Low stock rows).
const reportTarget = ref<DifferenceTarget | null>(null);
let reportTrigger: HTMLElement | null = null;
function openReport(row: Row | AtRiskRow, trigger: HTMLElement | null): void {
    if (!row.difference) {
        return;
    }

    reportTrigger = trigger;
    reportTarget.value = {
        medicine: `${row.sku_code} · ${row.item}`,
        batch: row.batch ?? '',
        expiry: row.expiry ? formatDate(row.expiry) : '',
        location: row.location,
        quantity: row.quantity,
        unit: row.stock_unit,
        difference: row.difference,
    };
}
async function closeReport(): Promise<void> {
    reportTarget.value = null;
    await nextTick();
    reportTrigger?.focus();
}
const headings: Record<Kind, string> = {
    low_stock: 'Low stock',
    expiring: 'Expiring soon',
    expired: 'Expired stock still on hand',
};
const kinds: Kind[] = ['low_stock', 'expiring', 'expired'];
const outcomes: Record<string, string> = {
    ordered_externally: 'Ordered outside KPJaya',
    no_action_needed: 'No action needed',
    monitoring: 'Monitoring',
    disposal_requested_external: 'Disposal asked for outside KPJaya',
};
// Owner, 28 Dec 2026: the Stock list look. The pills choose which list shows; the choice travels in the URL.
type View = Kind | 'at_risk';
const views: View[] = [...kinds, 'at_risk'];
const page = usePage();
const urlView = new URLSearchParams(page.url.split('?')[1] ?? '').get('view');
const view = ref<View>(
    views.includes(urlView as View)
        ? (urlView as View)
        : (kinds.find((k) => props.review.lists[k].total > 0) ?? 'low_stock'),
);
const tileLabels: Record<View, string> = {
    low_stock: 'Low stock',
    expiring: 'Expiring soon',
    expired: 'Expired, still on hand',
    at_risk: 'At risk in 6 months',
};
const viewTabs = computed(() =>
    views.map((v) => ({
        value: v,
        label: tileLabels[v],
        count:
            v === 'at_risk' ? props.atRisk.total : props.review.lists[v].total,
    })),
);
const tiles = computed(() => [
    {
        label: 'Low stock, at or under reorder level',
        value: props.review.lists.low_stock.total,
        tone: props.review.lists.low_stock.total
            ? ('red' as const)
            : ('green' as const),
    },
    {
        label: "Expiring soon, within each item's alert days",
        value: props.review.lists.expiring.total,
        tone: props.review.lists.expiring.total
            ? ('amber' as const)
            : ('green' as const),
    },
    {
        label: 'Expired, still on hand',
        value: props.review.lists.expired.total,
        tone: props.review.lists.expired.total
            ? ('red' as const)
            : ('green' as const),
    },
    {
        label: 'Usable, expires within 6 months',
        value: props.atRisk.total,
        tone: props.atRisk.total ? ('amber' as const) : ('green' as const),
    },
]);
// How the At risk values are worked out opens on request.
const costOpen = ref(false);
const q = ref(props.review.q);
const selected = ref<Row | null>(null);
const kind = ref<Kind>('low_stock');
const dialog = ref(false);
const form = useForm({
    expected_branch_id: props.review.branchId,
    lock_version: 0,
    retry_key: '',
    outcome: 'monitoring',
    review_by: '',
});
function search(target?: Kind | 'at_risk', page = 1) {
    const parameters: Record<string, string | number> = {
        q: q.value,
        view: view.value,
    };

    parameters.at_risk_page = target
        ? target === 'at_risk'
            ? page
            : props.atRisk.page
        : 1;

    for (const k of kinds) {
        parameters[`${k}_page`] = target
            ? target === k
                ? page
                : props.review.lists[k].page
            : 1;
    }

    router.get('/inventory/stock-review', parameters, {
        preserveScroll: true,
        preserveState: true,
    });
}
function show(k: Kind, row: Row) {
    kind.value = k;
    selected.value = row;
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.review.branchId;
    form.lock_version = row.lock_version;
    form.retry_key = crypto.randomUUID();
    dialog.value = true;
}
function submit() {
    if (!selected.value) {
        return;
    }

    form.post(
        `/inventory/stock-review/${kind.value}/${selected.value.item_id}`,
        {
            preserveScroll: true,
            // Page 46: stay on the chosen list after saving.
            preserveState: true,
            onSuccess: () => {
                dialog.value = false;
                selected.value = null;
            },
        },
    );
}
// Daniel's review: the same words as the legend, for each value's tooltip and screen-reader name.
const legend = {
    estimate: "estimate: cost taken from the purchase order's estimate",
    part: "part: only part of this item's stock at this branch has a cost, so only that part is valued",
    none: 'No cost recorded: nothing is counted',
};
const valueLabel = (row: AtRiskRow) =>
    row.value
        ? [
              `RM ${row.value}`,
              row.estimate ? legend.estimate : null,
              row.part ? legend.part : null,
          ]
              .filter(Boolean)
              .join('; ')
        : legend.none;
// Report a difference sits in the row's pop-up; Low stock rows never have it.
const canReportRow = (k: Kind, row: Row) =>
    props.differences?.canReport && k !== 'low_stock' && row.difference;
function reportFrom(row: Row, trigger: EventTarget | null): void {
    dialog.value = false;
    openReport(row, trigger as HTMLElement | null);
}
// Under 30 days is "Soon"; 0 or less is "Expired". A dot and a word, never colour alone.
const urgency = (row: AtRiskRow) =>
    row.daysLeft <= 0 ? 'Expired' : row.daysLeft < 30 ? 'Soon' : null;
watch(
    () => page.props.branchContext?.active?.id,
    () => {
        dialog.value = false;
        selected.value = null;
        q.value = '';
        form.reset();
        form.clearErrors();
    },
);
</script>

<template>
    <Head title="Low stock and expiry" />
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <PageHeader title="Inventory" hide-branch />
        <InventoryHubTabs hub="stock" current="review" />
        <InventoryTiles :tiles="tiles" />

        <section :class="card" aria-label="Low stock and expiry">
            <div class="flex flex-wrap items-center gap-2.5 px-2">
                <form
                    class="relative w-full max-w-[320px] lg:max-w-[250px]"
                    role="search"
                    @submit.prevent="search()"
                >
                    <label for="stock-review-search" class="sr-only"
                        >Search SKU, medicine, batch or location</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        id="stock-review-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search name, code or batch"
                        :class="searchBox"
                        @search="search()"
                    />
                </form>
                <InventoryPills
                    v-model="view"
                    :pills="viewTabs"
                    label="Stock review lists"
                    data-testid="stock-review-tabs"
                />
            </div>

            <div
                v-for="k in kinds"
                v-show="view === k"
                :key="k"
                :data-testid="`stock-review-${k}`"
            >
                <p
                    v-if="k === 'expired' && review.lists[k].rows.length"
                    class="px-2 pt-3 text-[13px] text-muted-foreground"
                >
                    Record any disposal through Stock count and Write-off. An
                    acknowledgement does not prove disposal.
                </p>
                <p
                    v-if="!review.lists[k].rows.length"
                    class="px-2 py-6 text-[13px] text-muted-foreground"
                >
                    {{
                        review.q
                            ? 'No matches. Try another name or code.'
                            : 'Nothing to review here.'
                    }}
                </p>
                <table
                    v-else
                    class="mt-1.5 w-full text-[13px] max-lg:block"
                    :aria-label="headings[k]"
                >
                    <thead class="max-lg:sr-only">
                        <tr class="text-left text-muted-foreground">
                            <th class="px-2 py-2 font-medium">Product</th>
                            <th class="px-2 py-2 font-medium">Location</th>
                            <th class="px-2 py-2 text-right font-medium">
                                On hand
                            </th>
                            <th
                                v-if="k === 'low_stock'"
                                class="px-2 py-2 text-right font-medium"
                            >
                                Reorder at
                            </th>
                            <th v-else class="px-2 py-2 font-medium">Expiry</th>
                            <th class="px-2 py-2 font-medium">
                                Last acknowledged
                            </th>
                            <th class="px-2 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="max-lg:block">
                        <tr
                            v-for="row in review.lists[k].rows"
                            :key="row.item_id"
                            :class="[rowLook, rowClick]"
                            data-testid="stock-review-line"
                            @click="openRow($event, () => show(k, row))"
                        >
                            <td class="min-w-0 max-lg:w-full">
                                <span class="block font-semibold">{{
                                    row.item
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ row.sku_code
                                    }}<template v-if="row.batch">
                                        · batch {{ row.batch }}</template
                                    ></span
                                >
                            </td>
                            <td>{{ row.location }}</td>
                            <td
                                class="font-semibold whitespace-nowrap tabular-nums lg:text-right"
                            >
                                <span
                                    v-if="Number(row.quantity) === 0"
                                    :class="chip.red"
                                    >No stock</span
                                ><template v-else>{{
                                    quantityWithUnit(
                                        row.quantity,
                                        row.stock_unit,
                                    )
                                }}</template
                                ><span
                                    v-if="Number(row.held) > 0"
                                    class="block text-xs font-normal text-muted-foreground"
                                    >{{ trimQuantity(row.held) }} on hold</span
                                >
                            </td>
                            <td
                                v-if="k === 'low_stock'"
                                class="tabular-nums lg:text-right"
                            >
                                <span class="text-muted-foreground lg:hidden"
                                    >Reorder at </span
                                >{{
                                    row.reorder_level
                                        ? trimQuantity(row.reorder_level)
                                        : '—'
                                }}
                            </td>
                            <td v-else>
                                <span
                                    v-if="row.expiry"
                                    :class="
                                        k === 'expired' ? chip.red : chip.amber
                                    "
                                    >{{ formatDate(row.expiry) }}</span
                                >
                                <span
                                    v-if="row.difference?.openCount"
                                    class="ml-1"
                                    :class="chip.grey"
                                    >Count open</span
                                >
                            </td>
                            <td>
                                <template v-if="row.latest"
                                    ><span
                                        :title="`${row.latest.reviewer} · ${row.latest.when}`"
                                        >{{
                                            outcomes[row.latest.outcome]
                                        }}</span
                                    ><span
                                        v-if="row.latest.overdue"
                                        class="ml-1.5"
                                        :class="chip.red"
                                        >Review overdue</span
                                    ><span
                                        v-if="row.latest.reviewBy"
                                        class="block text-xs text-muted-foreground"
                                        >follow up by
                                        {{
                                            formatDate(row.latest.reviewBy)
                                        }}</span
                                    ></template
                                ><span v-else :class="chip.amber">Not yet</span>
                            </td>
                            <td class="text-right max-lg:ml-auto">
                                <button
                                    type="button"
                                    :class="rowButton"
                                    :aria-label="`${review.canManage ? 'Acknowledge' : 'View'} ${row.sku_code} at ${row.location}`"
                                    @click="show(k, row)"
                                >
                                    {{
                                        review.canManage
                                            ? 'Acknowledge'
                                            : 'View'
                                    }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <CompactPagination
                    v-if="review.lists[k].lastPage > 1"
                    class="px-2 pt-2"
                    :current-page="review.lists[k].page"
                    :last-page="review.lists[k].lastPage"
                    :total="review.lists[k].total"
                    @change="(next) => search(k, next)"
                />
            </div>

            <div v-show="view === 'at_risk'" data-testid="at-risk">
                <p
                    v-if="atRisk.rows.length"
                    class="px-2 pt-3 text-[13px] text-muted-foreground"
                >
                    <template v-if="atRisk.sortedBy === 'value'"
                        >Sorted by value, highest first.
                        <button
                            type="button"
                            class="font-semibold text-primary hover:underline max-lg:min-h-11"
                            @click="costOpen = true"
                        >
                            How the value is worked out
                        </button></template
                    ><template v-else
                        >Sorted by expiry date, soonest first.</template
                    >
                </p>
                <p
                    v-if="atRisk.banner"
                    class="px-2 pt-1 text-xs text-muted-foreground"
                    data-testid="at-risk-banner"
                >
                    {{ atRisk.banner }}
                </p>
                <p
                    v-if="atRisk.tooManyToValue"
                    class="px-2 pt-1 text-[13px] text-muted-foreground"
                    data-testid="at-risk-too-many"
                >
                    Too many batches to sort by value. Search to narrow the
                    list, and it sorts by value again.
                </p>
                <p
                    v-if="!atRisk.rows.length"
                    class="px-2 py-6 text-[13px] text-muted-foreground"
                >
                    {{
                        review.q
                            ? 'No matches. Try another name or code.'
                            : 'Nothing at risk in this period.'
                    }}
                </p>
                <table
                    v-else
                    class="mt-1.5 w-full text-[13px] max-lg:block"
                    aria-label="At risk in 6 months"
                >
                    <thead class="max-lg:sr-only">
                        <tr class="text-left text-muted-foreground">
                            <th class="px-2 py-2 font-medium">Product</th>
                            <th class="px-2 py-2 font-medium">Location</th>
                            <th class="px-2 py-2 text-right font-medium">
                                On hand
                            </th>
                            <th class="px-2 py-2 font-medium">Expiry</th>
                            <th class="px-2 py-2 font-medium">Days left</th>
                            <th
                                v-if="atRisk.sortedBy === 'value'"
                                class="px-2 py-2 text-right font-medium"
                            >
                                Value (RM)
                            </th>
                            <th v-if="differences?.canReport" class="px-2 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="max-lg:block">
                        <tr
                            v-for="row in atRisk.rows"
                            :key="row.item_id"
                            :class="rowLook"
                        >
                            <td class="min-w-0 max-lg:w-full">
                                <span class="block font-semibold">{{
                                    row.item
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ row.sku_code
                                    }}<template v-if="row.batch">
                                        · batch {{ row.batch }}</template
                                    ><template v-if="row.skuBatches > 1">
                                        · {{ row.skuBatches }} batches in this
                                        list</template
                                    ></span
                                >
                            </td>
                            <td>{{ row.location }}</td>
                            <td
                                class="font-semibold whitespace-nowrap tabular-nums lg:text-right"
                            >
                                {{
                                    quantityWithUnit(
                                        row.quantity,
                                        row.stock_unit,
                                    )
                                }}
                            </td>
                            <td>
                                <span
                                    :class="
                                        row.daysLeft < 30
                                            ? chip.red
                                            : chip.amber
                                    "
                                    >{{ formatDate(row.expiry) }}</span
                                >
                            </td>
                            <td class="whitespace-nowrap tabular-nums">
                                {{
                                    row.daysLeft === 1
                                        ? '1 day'
                                        : `${row.daysLeft} days`
                                }}<span
                                    v-if="urgency(row)"
                                    class="ml-1.5"
                                    :class="chip.red"
                                    data-testid="at-risk-urgency"
                                    >{{ urgency(row) }}</span
                                >
                                <span
                                    v-if="row.difference?.openCount"
                                    class="ml-1"
                                    :class="chip.grey"
                                    >Count open</span
                                >
                            </td>
                            <td
                                v-if="atRisk.sortedBy === 'value'"
                                class="whitespace-nowrap tabular-nums lg:text-right"
                                data-testid="at-risk-value"
                                :title="valueLabel(row)"
                                :aria-label="`Value: ${valueLabel(row)}`"
                            >
                                <template v-if="row.value"
                                    ><span class="font-semibold"
                                        >RM {{ row.value }}</span
                                    ><span
                                        v-if="row.estimate"
                                        class="text-xs text-muted-foreground"
                                    >
                                        (estimate)</span
                                    ><span
                                        v-if="row.part"
                                        class="text-xs text-muted-foreground"
                                    >
                                        (part)</span
                                    ></template
                                ><span
                                    v-else
                                    class="text-xs text-muted-foreground"
                                    >No cost recorded</span
                                >
                            </td>
                            <td
                                v-if="differences?.canReport"
                                class="text-right max-lg:ml-auto"
                            >
                                <button
                                    v-if="
                                        differences?.canReport && row.difference
                                    "
                                    type="button"
                                    :class="rowButton"
                                    :aria-label="`Report a difference for ${row.sku_code} ${row.item}`"
                                    @click="
                                        openReport(
                                            row,
                                            $event.currentTarget as HTMLElement,
                                        )
                                    "
                                >
                                    {{
                                        row.difference.openCount
                                            ? 'Add to the open count'
                                            : 'Report a difference'
                                    }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <CompactPagination
                    v-if="atRisk.lastPage > 1"
                    class="px-2 pt-2"
                    :current-page="atRisk.page"
                    :last-page="atRisk.lastPage"
                    :total="atRisk.total"
                    @change="(next) => search('at_risk', next)"
                />
            </div>
        </section>
        <ReportDifferenceSheet
            v-if="differences?.canReport && differences.expectedBranchId"
            :target="reportTarget"
            :expected-branch-id="differences.expectedBranchId"
            return-to="stock-review"
            @closed="closeReport"
        />
        <Dialog v-model:open="costOpen">
            <DialogContent :class="dialogBox">
                <DialogHeader class="text-left">
                    <DialogTitle class="text-[17px]"
                        >How the value is worked out</DialogTitle
                    >
                    <DialogDescription class="text-[13px]"
                        >An average cost, not a statutory
                        figure.</DialogDescription
                    >
                </DialogHeader>
                <p class="text-[13px]">
                    Value is the quantity times the item's average cost at this
                    branch (or only its costed share, marked "part"): an average
                    cost, not what was paid for this batch.
                </p>
                <ul
                    class="grid gap-1.5 text-[13px] text-muted-foreground"
                    data-testid="at-risk-legend"
                >
                    <li v-for="line in legend" :key="line">{{ line }}</li>
                </ul>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="dialog">
            <DialogContent
                class="confirm-card form-card sm:max-w-[560px]"
                data-testid="stock-review-dialog"
            >
                <DialogTitle>{{
                    review.canManage
                        ? 'Acknowledge stock review'
                        : 'Stock review'
                }}</DialogTitle>

                <template v-if="selected">
                    <ConfirmHero
                        :label="`${selected.sku_code}${selected.batch ? ` · batch ${selected.batch}` : ''}`"
                        :value="selected.item"
                        :detail="`${quantityWithUnit(selected.quantity, selected.stock_unit)} at ${selected.location}${selected.expiry ? ` · ${kind === 'expired' ? 'expired' : 'expires'} ${formatDate(selected.expiry)}` : ''}`"
                    />
                    <div class="form-panel">
                        <DialogDescription
                            >Records who looked at this and when. It changes no
                            stock and sends nothing.</DialogDescription
                        >
                        <form
                            v-if="review.canManage"
                            id="stock-review-form"
                            class="grid gap-3"
                            @submit.prevent="submit"
                        >
                            <div class="grid gap-1.5">
                                <span class="text-[13px] font-semibold"
                                    >What was done?</span
                                >
                                <div
                                    class="relative flex w-fit max-w-full flex-wrap"
                                    role="group"
                                    aria-label="Outcome"
                                >
                                    <SlidingPill />
                                    <button
                                        v-for="(label, value) in outcomes"
                                        :key="value"
                                        type="button"
                                        :aria-pressed="form.outcome === value"
                                        @click="form.outcome = String(value)"
                                    >
                                        {{ label }}
                                    </button>
                                </div>
                            </div>
                            <label
                                class="grid gap-1.5 text-[13px] font-semibold"
                                ><span
                                    >Review by{{
                                        [
                                            'monitoring',
                                            'ordered_externally',
                                        ].includes(form.outcome)
                                            ? ' (within 14 days)'
                                            : ' (optional, within 14 days)'
                                    }}</span
                                ><DateField
                                    v-model="form.review_by"
                                    look="box"
                                    :min="review.today"
                            /></label>
                            <InputError
                                v-for="(message, name) in form.errors"
                                :key="name"
                                :message="message"
                            />
                        </form>
                        <section
                            v-if="selected.history.length"
                            class="text-[13px]"
                        >
                            <h3 class="pb-1.5 font-semibold">
                                Review history (last 10)
                            </h3>
                            <ul class="max-h-44 overflow-y-auto">
                                <li
                                    v-for="entry in selected.history"
                                    :key="entry.id"
                                    class="border-t border-border py-2"
                                >
                                    <span class="font-medium">{{
                                        outcomes[entry.outcome]
                                    }}</span>
                                    <span
                                        v-if="entry.overdue"
                                        class="ml-1.5"
                                        :class="chip.red"
                                        >Review overdue</span
                                    >
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ entry.reviewer }} · {{ entry.when
                                        }}<template v-if="entry.reviewBy">
                                            · follow up by
                                            {{
                                                formatDate(entry.reviewBy)
                                            }}</template
                                        ></span
                                    >
                                </li>
                            </ul>
                        </section>
                        <p
                            v-else-if="!review.canManage"
                            class="text-[13px] text-muted-foreground"
                        >
                            No acknowledgements yet.
                        </p>
                        <div
                            v-if="canReportRow(kind, selected)"
                            class="form-more"
                        >
                            <button
                                type="button"
                                @click="
                                    reportFrom(selected, $event.currentTarget)
                                "
                            >
                                {{
                                    selected.difference?.openCount
                                        ? 'Add to the open count'
                                        : 'Report a difference'
                                }}
                            </button>
                        </div>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="dialog = false"
                            >{{ review.canManage ? 'Cancel' : 'Close' }}</Button
                        >
                        <Button
                            v-if="review.canManage"
                            type="submit"
                            form="stock-review-form"
                            :disabled="form.processing"
                            >Save acknowledgement</Button
                        >
                    </div></template
                >
            </DialogContent>
        </Dialog>
    </main>
</template>
