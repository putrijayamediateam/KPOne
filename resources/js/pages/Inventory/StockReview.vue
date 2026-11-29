<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Info } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import DifferenceRowMenu from '@/components/inventory/DifferenceRowMenu.vue';
import ReportDifferenceSheet from '@/components/inventory/ReportDifferenceSheet.vue';
import type {
    DifferenceState,
    DifferenceTarget,
} from '@/components/inventory/ReportDifferenceSheet.vue';
import { ActionLink } from '@/components/ui/action-link';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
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
    ordered_externally: 'Ordered externally',
    no_action_needed: 'No action needed',
    monitoring: 'Monitoring',
    disposal_requested_external: 'Disposal requested externally',
};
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
    const parameters: Record<string, string | number> = { q: q.value };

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

    router.get('/inventory/stock-review', parameters, { preserveScroll: true });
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
const page = usePage();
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
    <main
        class="mx-auto grid w-full max-w-[1600px] grid-cols-[minmax(0,1fr)] items-start gap-4 px-4 py-4 sm:px-6 lg:grid-cols-[minmax(0,1fr)_300px] lg:gap-x-5 lg:gap-y-0 lg:px-8 lg:py-6 lg:[&>*]:col-start-1 lg:[&>*]:mb-4 [&>a]:justify-self-start"
    >
        <ActionLink
            href="/inventory"
            variant="ghost"
            class="-ml-3 min-h-11 self-start"
            ><ArrowLeft class="size-4" aria-hidden="true" />
            Inventory</ActionLink
        >
        <PageHeader class="lg:col-span-2" title="Stock review">
            <template #description>
                {{ review.branchName }} · Branch-local date:
                <span class="whitespace-nowrap">{{
                    formatDate(review.today)
                }}</span>
            </template>
        </PageHeader>
        <!-- CL3 (demo Stock "Expiring and held"): a tile per list, the lists as cards with divided rows, and this
             note in a side panel. -->
        <p
            class="rounded-xl bg-card px-4 py-[18px] text-[12.5px] text-muted-foreground shadow-card lg:col-start-2! lg:row-span-8 lg:row-start-3"
        >
            Review evidence only. Acknowledgements do not change stock, send
            messages, place orders or hide unresolved conditions. Thresholds are
            per SKU and location. Held stock is shown separately and is never
            eligible stock.
        </p>
        <ul
            class="grid grid-cols-3 gap-2 sm:gap-3"
            aria-label="Stock review summary"
        >
            <li
                v-for="k in kinds"
                :key="k"
                class="flex min-w-0 flex-col gap-1 rounded-xl bg-card px-3 py-3 shadow-card sm:px-5 sm:py-[18px]"
            >
                <p
                    class="text-xl font-semibold tracking-[-0.02em] tabular-nums sm:text-2xl"
                    :class="{
                        'text-destructive':
                            k === 'expired' && review.lists[k].total > 0,
                    }"
                >
                    {{ review.lists[k].total }}
                </p>
                <p class="text-xs break-words text-muted-foreground">
                    {{ headings[k] }}
                </p>
            </li>
        </ul>
        <form class="flex flex-wrap items-end gap-2" @submit.prevent="search()">
            <label class="min-w-0 flex-1"
                >Search SKU, item, batch or location<input
                    v-model="q"
                    maxlength="100"
                    class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                    type="search"
            /></label>
            <button
                class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                type="submit"
            >
                Search
            </button>
        </form>
        <section
            v-for="k in kinds"
            :key="k"
            class="min-w-0 space-y-3 rounded-xl bg-card p-4 shadow-card md:p-5"
        >
            <h2 class="text-[17px] font-semibold">{{ headings[k] }}</h2>
            <p v-if="k === 'expiring'" class="text-sm">
                Eligible positive stock expiring after today, within each item's
                alert days ({{ review.windowDays }} days unless set on the
                item), inclusive.
            </p>
            <p v-if="k === 'expired'" class="text-sm font-medium">
                Always listed while stock remains, including held or unavailable
                stock. Record any disposal through Stock count and Write-off; an
                acknowledgement does not prove disposal.
            </p>
            <p class="text-sm text-muted-foreground">
                {{ review.lists[k].total }} matching items · Page
                {{ review.lists[k].page }} of {{ review.lists[k].lastPage }} ·
                Up to 25 items per page. Use all pages to review unresolved
                items.
            </p>
            <p v-if="!review.lists[k].rows.length">
                No matching items on this page.
            </p>
            <article
                v-for="row in review.lists[k].rows"
                :key="row.item_id"
                class="min-w-0 space-y-3 border-t border-border/60 pt-3"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 break-words">
                        <h3 class="font-semibold">
                            {{ row.sku_code }} · {{ row.item }}
                        </h3>
                        <p>
                            {{ row.location
                            }}<span v-if="row.batch">
                                · {{ row.batch }} · Expiry
                                {{ row.expiry }}</span
                            >
                        </p>
                    </div>
                    <div class="flex items-center gap-1">
                        <button
                            v-if="review.canManage"
                            type="button"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                            @click="show(k, row)"
                        >
                            Acknowledge
                        </button>
                        <DifferenceRowMenu
                            v-if="
                                differences?.canReport &&
                                k !== 'low_stock' &&
                                row.difference
                            "
                            :difference="row.difference"
                            :label="`${row.sku_code} ${row.item}`"
                            @report="(trigger) => openReport(row, trigger)"
                        />
                    </div>
                </div>
                <StatusBadge
                    v-if="row.difference?.openCount"
                    status="count_open"
                    label="Count open"
                    tone="neutral"
                    dot
                />
                <p>
                    {{ k === 'low_stock' ? 'Eligible quantity' : 'On hand' }}:
                    {{ row.quantity }} {{ row.stock_unit
                    }}<span v-if="k === 'low_stock'">
                        · Reorder level: {{ row.reorder_level }}</span
                    >
                    · Held: {{ row.held }}
                </p>
                <div v-if="row.latest" class="space-y-1 text-sm">
                    <p
                        v-if="row.latest.overdue"
                        class="font-bold text-destructive"
                    >
                        Review overdue
                    </p>
                    <p>
                        {{ outcomes[row.latest.outcome] }} ·
                        {{ row.latest.reviewer }} · {{ row.latest.when }}
                    </p>
                    <p v-if="row.latest.reviewBy">
                        Review by {{ row.latest.reviewBy }}
                    </p>
                </div>
                <p v-else class="text-sm text-muted-foreground">
                    Not yet acknowledged
                </p>
                <button
                    type="button"
                    class="min-h-11 underline"
                    @click="history = row"
                >
                    Review history (last 10)
                </button>
            </article>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    type="button"
                    :disabled="review.lists[k].page <= 1"
                    @click="search(k, review.lists[k].page - 1)"
                >
                    Previous</button
                ><button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    type="button"
                    :disabled="review.lists[k].page >= review.lists[k].lastPage"
                    @click="search(k, review.lists[k].page + 1)"
                >
                    Next
                </button>
            </div>
        </section>
        <section
            class="min-w-0 space-y-3 rounded-xl bg-card p-4 shadow-card md:p-5"
            data-testid="at-risk"
        >
            <h2 class="text-[17px] font-semibold">At risk in 6 months</h2>
            <p class="text-sm">
                Usable stock expiring within {{ atRisk.days }} days of today.
                Read only: there is nothing to acknowledge here.
                <template v-if="atRisk.sortedBy === 'value'"
                    >Sorted by value, highest first.</template
                ><template v-else
                    >Sorted by expiry date, soonest first.</template
                >
            </p>
            <p
                v-if="atRisk.tooManyToValue"
                class="text-sm text-muted-foreground"
                data-testid="at-risk-too-many"
            >
                Too many batches to sort by value. Search to narrow the list,
                and it sorts by value again.
            </p>
            <p
                v-if="atRisk.banner"
                class="flex items-start gap-2 rounded-xl border bg-card-quiet p-3 text-sm font-medium text-foreground"
                data-testid="at-risk-banner"
            >
                <Info
                    class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <span>{{ atRisk.banner }}</span>
            </p>
            <p
                v-if="atRisk.sortedBy === 'value'"
                class="text-sm text-muted-foreground"
            >
                Value is the quantity times the item's average cost at this
                branch (or only its costed share, marked "part"): an average
                cost, not what was paid for this batch.
            </p>
            <p
                v-if="atRisk.sortedBy === 'value'"
                class="text-sm text-muted-foreground"
                data-testid="at-risk-legend"
            >
                {{ legend.estimate }} · {{ legend.part }} · {{ legend.none }}.
            </p>
            <p class="text-sm text-muted-foreground">
                {{ atRisk.total }} matching batches · Page {{ atRisk.page }} of
                {{ atRisk.lastPage }} · Up to 25 per page.
            </p>
            <p v-if="!atRisk.rows.length">No matching batches on this page.</p>
            <article
                v-for="row in atRisk.rows"
                :key="row.item_id"
                class="min-w-0 space-y-1 border-t border-border/60 pt-3"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 break-words">
                        <h3 class="font-semibold">
                            {{ row.sku_code }} · {{ row.item
                            }}<span
                                v-if="row.skuBatches > 1"
                                class="font-normal text-muted-foreground"
                            >
                                · {{ row.skuBatches }} batches in this
                                list</span
                            >
                        </h3>
                        <p>
                            {{ row.location
                            }}<span v-if="row.batch"> · {{ row.batch }}</span>
                            · Expiry
                            <span class="whitespace-nowrap">{{
                                formatDate(row.expiry)
                            }}</span>
                            ·
                            {{
                                row.daysLeft === 1
                                    ? '1 day left'
                                    : `${row.daysLeft} days left`
                            }}<span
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
                    <p
                        v-if="atRisk.sortedBy === 'value'"
                        class="text-right tabular-nums"
                        data-testid="at-risk-value"
                        :title="valueLabel(row)"
                        :aria-label="`Value: ${valueLabel(row)}`"
                    >
                        <span class="block text-sm text-muted-foreground"
                            >Value (RM)</span
                        >
                        <template v-if="row.value"
                            >{{ row.value
                            }}<span
                                v-if="row.estimate"
                                class="text-sm text-muted-foreground"
                            >
                                (estimate)</span
                            ><span
                                v-if="row.part"
                                class="text-sm text-muted-foreground"
                            >
                                (part)</span
                            ></template
                        ><span v-else class="text-sm text-muted-foreground"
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
                <p>
                    On hand: {{ trimQuantity(row.quantity) }}
                    {{ row.stock_unit }}
                </p>
                <StatusBadge
                    v-if="row.difference?.openCount"
                    status="count_open"
                    label="Count open"
                    tone="neutral"
                    dot
                />
            </article>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                    type="button"
                    :disabled="atRisk.page <= 1"
                    @click="search('at_risk', atRisk.page - 1)"
                >
                    Previous</button
                ><button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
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
                    <p v-if="entry.reviewBy">Review by {{ entry.reviewBy }}</p>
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
