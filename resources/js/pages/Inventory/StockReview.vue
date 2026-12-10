<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Info, Search } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import DifferenceRowMenu from '@/components/inventory/DifferenceRowMenu.vue';
import InventoryHubLinks from '@/components/inventory/InventoryHubLinks.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import ReportDifferenceSheet from '@/components/inventory/ReportDifferenceSheet.vue';
import type {
    DifferenceState,
    DifferenceTarget,
} from '@/components/inventory/ReportDifferenceSheet.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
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
    ordered_externally: 'Ordered outside KPOne',
    no_action_needed: 'No action needed',
    monitoring: 'Monitoring',
    disposal_requested_external: 'Disposal asked for outside KPOne',
};
// Page 46 (owner pick C, 8 Dec 2026; tabs, pick B 9 Dec): the four tabs choose which list shows; the choice travels in the URL.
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
const chooseView = (value: string) => {
    view.value = value as View;
};
const aboutOpen = ref(false);
// Page 46 (owner pick B): how the At risk values are worked out opens on request.
const costOpen = ref(false);
// Mid-sentence outcome: only the first letter drops, so KPOne keeps its capitals.
const firstLower = (text: string) =>
    text.charAt(0).toLowerCase() + text.slice(1);
const quantity = (value: string, unit: string) =>
    `${trimQuantity(value)} ${unit}`;
const q = ref(props.review.q);
const selected = ref<Row | null>(null);
const kind = ref<Kind>('low_stock');
const dialog = ref(false);
const history = ref<Row | null>(null);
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
// Under 30 days is "Soon"; 0 or less is "Expired". A dot and a word, never colour alone.
const urgency = (row: AtRiskRow) =>
    row.daysLeft <= 0 ? 'Expired' : row.daysLeft < 30 ? 'Soon' : null;
watch(
    () => page.props.branchContext?.active?.id,
    () => {
        dialog.value = false;
        selected.value = null;
        history.value = null;
        q.value = '';
        form.reset();
        form.clearErrors();
    },
);
</script>

<template>
    <Head title="Stock review" />
    <main class="flex w-full flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6">
        <!-- Page 46 (owner pick C, 8 Dec 2026; slim tabs and one line a row, pick B 9 Dec): a tab of the Stock hub. -->
        <PageHeader
            title="Stock"
            :description="`${review.branchName} · Today, ${formatDate(review.today)}`"
        >
            <template #actions>
                <InventoryHubLinks current="stock" />
            </template>
        </PageHeader>
        <InventoryHubTabs hub="stock" current="review" />

        <section
            class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-2.5 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Stock review lists"
            data-testid="stock-review-hero"
        >
            <OperationalTabs
                :model-value="view"
                :tabs="viewTabs"
                label="Stock review lists"
                variant="pill"
                wrap
                data-testid="stock-review-tabs"
                @update:model-value="chooseView"
            />
        </section>

        <form
            class="flex flex-col gap-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            role="search"
            @submit.prevent="search()"
        >
            <div class="flex flex-wrap items-center gap-2">
                <!-- Page 46 (owner pick B): a search runs on Enter, as on Stock health. -->
                <div class="relative min-w-[14rem] flex-1">
                    <label for="stock-review-search" class="sr-only"
                        >Search SKU, medicine, batch or location</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="stock-review-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search SKU, medicine, batch or location"
                        class="h-11 rounded-full pl-10 lg:h-9"
                    />
                </div>
                <button type="submit" class="sr-only">Search</button>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-[13px] whitespace-nowrap text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    :aria-expanded="aboutOpen"
                    aria-controls="stock-review-about"
                    @click="aboutOpen = !aboutOpen"
                >
                    <Info class="size-4" aria-hidden="true" />
                    {{ aboutOpen ? 'Hide' : 'About this page' }}
                </button>
            </div>
            <div
                v-show="aboutOpen"
                id="stock-review-about"
                class="grid gap-1.5 rounded-xl bg-muted/60 px-4 py-3 text-[12.5px] text-muted-foreground"
            >
                <p>
                    Review evidence only. Acknowledgements do not change stock,
                    send messages, place orders or hide unresolved conditions.
                    Thresholds are per SKU and location. Held stock is shown
                    separately and is never eligible stock.
                </p>
                <p>
                    <strong class="text-foreground">Low stock</strong> is
                    eligible stock at or under the reorder level set for the SKU
                    and location.
                </p>
                <p>
                    <strong class="text-foreground">Expiring soon</strong> is
                    eligible positive stock expiring after today, within each
                    item's alert days ({{ review.windowDays }} days unless set
                    on the item), inclusive.
                </p>
                <p>
                    <strong class="text-foreground">At risk in 6 months</strong>
                    is usable stock expiring within {{ atRisk.days }} days of
                    today. It is read only: there is nothing to acknowledge
                    there.
                </p>
            </div>
        </form>

        <section
            v-for="k in kinds"
            v-show="view === k"
            :key="k"
            class="flex min-w-0 flex-col gap-1 rounded-2xl bg-card px-3.5 pt-3 pb-2.5 shadow-card dark:ring-1 dark:ring-white/5"
            :data-testid="`stock-review-${k}`"
            :aria-label="headings[k]"
        >
            <p
                v-if="k === 'expired'"
                class="mx-1.5 text-[12.5px] font-medium text-muted-foreground"
            >
                Always listed while stock remains, including held or unavailable
                stock. Record any disposal through Stock count and Write-off; an
                acknowledgement does not prove disposal.
            </p>
            <p
                v-if="!review.lists[k].rows.length"
                class="mx-2.5 my-2 text-sm text-muted-foreground"
            >
                Nothing to review here.
            </p>
            <ul v-else :aria-label="headings[k]" class="text-sm">
                <li
                    v-for="row in review.lists[k].rows"
                    :key="row.item_id"
                    class="flex flex-col gap-2 border-b border-border/60 px-2.5 py-2.5 last:border-0 lg:flex-row lg:items-center lg:justify-between lg:gap-4"
                >
                    <div class="min-w-0">
                        <div class="flex min-w-0 items-center gap-2">
                            <p
                                class="min-w-0 truncate max-lg:whitespace-normal"
                                :title="`${row.sku_code} · ${row.item}`"
                            >
                                <span class="font-medium">{{ row.item }}</span>
                                <span
                                    class="ml-1.5 text-xs text-muted-foreground"
                                    >{{ row.sku_code }}</span
                                >
                            </p>
                            <StatusBadge
                                v-if="row.difference?.openCount"
                                class="shrink-0"
                                status="count_open"
                                label="Count open"
                                tone="neutral"
                                dot
                            />
                            <span
                                v-if="row.latest?.overdue"
                                class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-destructive/10 px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-destructive"
                                ><span
                                    class="size-1.5 rounded-full bg-current"
                                    aria-hidden="true"
                                ></span
                                >Review overdue</span
                            >
                        </div>
                        <p
                            class="text-[13px] text-muted-foreground tabular-nums"
                            data-testid="stock-review-line"
                        >
                            {{ row.location
                            }}<template v-if="row.batch">
                                · batch {{ row.batch }}</template
                            >
                            · {{ quantity(row.quantity, row.stock_unit) }}
                            <template v-if="k === 'low_stock'"
                                >· reorder at
                                {{
                                    row.reorder_level
                                        ? trimQuantity(row.reorder_level)
                                        : '—'
                                }}</template
                            ><template v-else-if="row.expiry"
                                >·
                                <span
                                    :class="
                                        k === 'expired'
                                            ? 'font-medium text-destructive'
                                            : 'font-medium text-warning'
                                    "
                                    >{{
                                        k === 'expired' ? 'expired' : 'expires'
                                    }}
                                    {{ formatDate(row.expiry) }}</span
                                ></template
                            ><template v-if="Number(row.held) > 0">
                                · {{ trimQuantity(row.held) }} held</template
                            >
                            ·
                            <span
                                v-if="row.latest"
                                :title="`${outcomes[row.latest.outcome]} · ${row.latest.reviewer} · ${row.latest.when}`"
                                >{{ firstLower(outcomes[row.latest.outcome])
                                }}<template v-if="row.latest.reviewBy">
                                    · follow up by
                                    {{
                                        formatDate(row.latest.reviewBy)
                                    }}</template
                                ></span
                            ><span v-else>not yet acknowledged</span>
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <button
                            v-if="review.canManage"
                            type="button"
                            class="inline-flex min-h-11 items-center justify-center rounded-full bg-muted px-3.5 text-[13px] font-medium whitespace-nowrap hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                            :aria-label="`Acknowledge ${row.sku_code} at ${row.location}`"
                            @click="show(k, row)"
                        >
                            Acknowledge
                        </button>
                        <DifferenceRowMenu
                            :difference="
                                differences?.canReport &&
                                k !== 'low_stock' &&
                                row.difference
                                    ? row.difference
                                    : undefined
                            "
                            :label="`${row.sku_code} ${row.item}`"
                            @report="(trigger) => openReport(row, trigger)"
                        >
                            <DropdownMenuItem
                                class="max-lg:min-h-11"
                                @select="history = row"
                                >Review history (last 10)</DropdownMenuItem
                            >
                        </DifferenceRowMenu>
                    </div>
                </li>
            </ul>
            <div
                v-if="review.lists[k].lastPage > 1"
                class="flex flex-wrap items-center justify-between gap-2 px-1.5"
            >
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full bg-muted px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    type="button"
                    :disabled="review.lists[k].page <= 1"
                    @click="search(k, review.lists[k].page - 1)"
                >
                    Previous
                </button>
                <span class="text-[12.5px] text-muted-foreground"
                    >Page {{ review.lists[k].page }} of
                    {{ review.lists[k].lastPage }}</span
                >
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full bg-muted px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    type="button"
                    :disabled="review.lists[k].page >= review.lists[k].lastPage"
                    @click="search(k, review.lists[k].page + 1)"
                >
                    Next
                </button>
            </div>
        </section>
        <section
            v-show="view === 'at_risk'"
            class="flex min-w-0 flex-col gap-1 rounded-2xl bg-card px-3.5 pt-3 pb-2.5 shadow-card dark:ring-1 dark:ring-white/5"
            data-testid="at-risk"
            aria-label="At risk in 6 months"
        >
            <div
                class="mx-1.5 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-[12.5px] text-muted-foreground"
            >
                <p>
                    <template v-if="atRisk.sortedBy === 'value'"
                        >Sorted by value, highest first.</template
                    ><template v-else
                        >Sorted by expiry date, soonest first.</template
                    >
                </p>
                <button
                    v-if="atRisk.sortedBy === 'value'"
                    type="button"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-2 text-[12.5px] hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                    :aria-expanded="costOpen"
                    aria-controls="at-risk-cost"
                    @click="costOpen = !costOpen"
                >
                    <Info class="size-4" aria-hidden="true" />
                    {{ costOpen ? 'Hide' : 'How the value is worked out' }}
                </button>
            </div>
            <p
                v-if="atRisk.tooManyToValue"
                class="mx-1.5 text-[12.5px] text-muted-foreground"
                data-testid="at-risk-too-many"
            >
                Too many batches to sort by value. Search to narrow the list,
                and it sorts by value again.
            </p>
            <p
                v-if="atRisk.banner"
                class="mx-1.5 text-[12.5px] text-muted-foreground"
                data-testid="at-risk-banner"
            >
                {{ atRisk.banner }}
            </p>
            <div
                v-show="costOpen"
                id="at-risk-cost"
                class="mx-1.5 grid gap-1.5 rounded-xl bg-muted/60 px-4 py-3 text-[12.5px] text-muted-foreground"
            >
                <p
                    v-if="atRisk.sortedBy === 'value'"
                    class="font-medium text-foreground"
                >
                    Value (RM)
                </p>
                <p v-if="atRisk.sortedBy === 'value'">
                    Value is the quantity times the item's average cost at this
                    branch (or only its costed share, marked "part"): an average
                    cost, not what was paid for this batch.
                </p>
                <p
                    v-if="atRisk.sortedBy === 'value'"
                    data-testid="at-risk-legend"
                >
                    {{ legend.estimate }} · {{ legend.part }} ·
                    {{ legend.none }}.
                </p>
            </div>
            <p
                v-if="!atRisk.rows.length"
                class="mx-2.5 my-2 text-sm text-muted-foreground"
            >
                Nothing at risk in this period.
            </p>
            <ul v-else aria-label="At risk in 6 months" class="text-sm">
                <li
                    v-for="row in atRisk.rows"
                    :key="row.item_id"
                    class="flex flex-col gap-2 border-b border-border/60 px-2.5 py-2.5 last:border-0 lg:flex-row lg:items-center lg:justify-between lg:gap-4"
                >
                    <div class="min-w-0">
                        <div class="flex min-w-0 items-center gap-2">
                            <p
                                class="min-w-0 truncate max-lg:whitespace-normal"
                                :title="`${row.sku_code} · ${row.item}`"
                            >
                                <span class="font-medium">{{ row.item }}</span>
                                <span
                                    class="ml-1.5 text-xs text-muted-foreground"
                                    >{{ row.sku_code
                                    }}<template v-if="row.skuBatches > 1">
                                        · {{ row.skuBatches }} batches in this
                                        list</template
                                    ></span
                                >
                            </p>
                            <StatusBadge
                                v-if="row.difference?.openCount"
                                class="shrink-0"
                                status="count_open"
                                label="Count open"
                                tone="neutral"
                                dot
                            />
                        </div>
                        <p
                            class="text-[13px] text-muted-foreground tabular-nums"
                        >
                            {{ row.location
                            }}<template v-if="row.batch">
                                · batch {{ row.batch }}</template
                            >
                            · {{ trimQuantity(row.quantity) }}
                            {{ row.stock_unit }} ·
                            <span class="font-medium text-warning"
                                >expires {{ formatDate(row.expiry) }} ({{
                                    row.daysLeft === 1
                                        ? '1 day'
                                        : `${row.daysLeft} days`
                                }})</span
                            ><span
                                v-if="urgency(row)"
                                class="ml-2 inline-flex items-center gap-1 font-medium whitespace-nowrap text-warning-strong"
                                data-testid="at-risk-urgency"
                                ><span
                                    class="size-2 rounded-full bg-warning"
                                    aria-hidden="true"
                                ></span
                                >{{ urgency(row) }}</span
                            >
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <p
                            v-if="atRisk.sortedBy === 'value'"
                            class="text-sm whitespace-nowrap tabular-nums"
                            data-testid="at-risk-value"
                            :title="valueLabel(row)"
                            :aria-label="`Value: ${valueLabel(row)}`"
                        >
                            <template v-if="row.value"
                                >RM {{ row.value
                                }}<span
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
                            ><span v-else class="text-xs text-muted-foreground"
                                >No cost recorded</span
                            >
                        </p>
                        <DifferenceRowMenu
                            v-if="differences?.canReport && row.difference"
                            :difference="row.difference"
                            :label="`${row.sku_code} ${row.item}`"
                            @report="(trigger) => openReport(row, trigger)"
                        />
                    </div>
                </li>
            </ul>
            <div
                v-if="atRisk.lastPage > 1"
                class="flex flex-wrap items-center justify-between gap-2 px-1.5"
            >
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full bg-muted px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    type="button"
                    :disabled="atRisk.page <= 1"
                    @click="search('at_risk', atRisk.page - 1)"
                >
                    Previous
                </button>
                <span class="text-[12.5px] text-muted-foreground"
                    >Page {{ atRisk.page }} of {{ atRisk.lastPage }}</span
                >
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full bg-muted px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    type="button"
                    :disabled="atRisk.page >= atRisk.lastPage"
                    @click="search('at_risk', atRisk.page + 1)"
                >
                    Next
                </button>
            </div>
        </section>
        <ReportDifferenceSheet
            v-if="differences?.canReport && differences.expectedBranchId"
            :target="reportTarget"
            :expected-branch-id="differences.expectedBranchId"
            return-to="stock-review"
            @closed="closeReport"
        />
        <Dialog v-model:open="dialog"
            ><DialogContent
                :show-close-button="false"
                class="max-h-[90dvh] overflow-y-auto"
                ><DialogHeader
                    ><DialogTitle>Acknowledge stock review</DialogTitle
                    ><DialogDescription
                        >Records who reviewed this item and when. It changes no
                        stock and sends nothing.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="submit">
                    <p class="break-words">
                        {{ selected?.sku_code }} · {{ selected?.location }}
                    </p>
                    <label class="block"
                        >Outcome<select
                            v-model="form.outcome"
                            class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-2"
                        >
                            <option
                                v-for="(label, value) in outcomes"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </select></label
                    ><InputError :message="form.errors.outcome" /><label
                        class="block"
                        >Review by<DateField
                            v-model="form.review_by"
                            :min="review.today"
                    /></label>
                    <p class="text-sm">
                        Required for Monitoring and Ordered externally. Choose
                        today through 14 days ahead.
                    </p>
                    <InputError
                        v-for="(message, field) in form.errors"
                        :key="field"
                        :message="message"
                    />
                    <div class="flex flex-wrap gap-2">
                        <button
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                            type="button"
                            @click="dialog = false"
                        >
                            Cancel</button
                        ><button
                            class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-4 text-sm font-medium whitespace-nowrap text-primary-foreground disabled:opacity-40 lg:min-h-9"
                            type="submit"
                            :disabled="form.processing"
                        >
                            Save acknowledgement
                        </button>
                    </div>
                </form>
            </DialogContent></Dialog
        >
        <Dialog
            :open="history !== null"
            @update:open="
                (value) => {
                    if (!value) history = null;
                }
            "
            ><DialogContent
                :show-close-button="false"
                class="max-h-[90dvh] overflow-y-auto"
                ><DialogHeader
                    ><DialogTitle>Review history</DialogTitle
                    ><DialogDescription
                        >Last 10 acknowledgements. Earlier evidence is
                        retained.</DialogDescription
                    ></DialogHeader
                >
                <p class="break-words">
                    {{ history?.sku_code }} · {{ history?.location }}
                </p>
                <p v-if="!history?.history.length">No acknowledgements yet.</p>
                <article
                    v-for="entry in history?.history"
                    :key="entry.id"
                    class="space-y-1 border-t py-3 text-sm"
                >
                    <p>{{ outcomes[entry.outcome] }}</p>
                    <p>{{ entry.reviewer }} · {{ entry.when }}</p>
                    <p v-if="entry.reviewBy">
                        Review by {{ formatDate(entry.reviewBy) }}
                    </p>
                    <p v-if="entry.overdue" class="font-bold text-destructive">
                        Review overdue
                    </p>
                </article>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                    @click="history = null"
                >
                    Close history
                </button></DialogContent
            ></Dialog
        >
    </main>
</template>
