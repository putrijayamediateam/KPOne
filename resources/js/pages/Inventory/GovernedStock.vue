<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import ScanInput from '@/components/inventory/ScanInput.vue';
import { ActionLink } from '@/components/ui/action-link';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import { formatInventoryReason } from '@/lib/inventory-picker';
import { formatDate } from '@/lib/presentation';
import type { ScannedSku } from '@/lib/scan';
import { trimQuantity } from '@/lib/supplier-terms';
type Target = {
    id: number;
    /** Left out in count mode (STK-23 blind counts). */
    quantity?: string;
    lock_version: number;
    sku_code: string;
    stock_unit: string;
    batch_number: string;
    expiry_date: string;
    location: string;
};
type Action = {
    id: number;
    action: string;
    state: string;
    actor_user_id: number;
    /** Left out while a count or recount waits (STK-23 blind counts). */
    quantity?: string | null;
    lock_version: number;
    movement_id: number | null;
    created_at: string;
};
type Case = {
    id: number;
    public_id: string;
    balance_id: number;
    /** Left out while a count or recount waits (STK-23 blind counts). */
    expected_quantity?: string;
    expected_balance_version: number;
    current_balance_version: number;
    proposer_user_id: number;
    kind: string;
    reason: string;
    quantity?: string | null;
    disposal_reference: string | null;
    blind: boolean;
    state: string;
    lock_version: number;
    sku_code: string;
    stock_unit: string;
    batch_number: string;
    location: string;
    history: Action[];
    canCount: boolean;
    canApprove: boolean;
    canReverse: boolean;
    /** STK-45: difference reports on this case. The rough count and note arrive only for the approver. */
    reports?: DifferenceReportLine[];
    /** Left out while a count or recount waits (STK-23 blind counts). */
    last_quantity?: string | null;
    /** CL3: the people behind the case, by the staff-directory rule ("You", a name or "Staff member"). */
    people?: {
        proposer: string | null;
        counter: string | null;
        recounter: string | null;
        approver: string | null;
    };
};
type DifferenceReportLine = {
    reporter: string;
    observed: string;
    roughQuantity?: string | null;
    note?: string | null;
};
const observedLabels: Record<string, string> = {
    fewer: 'Fewer than KPOne shows',
    more: 'More than KPOne shows',
    damaged_or_expired: 'Some are damaged or expired',
    unsure: 'Not sure; please count it',
};
type CycleRow = {
    skuPublicId: string;
    skuCode: string;
    item: string;
    locationPublicId: string;
    location: string;
    class: 'A' | 'B' | 'C';
    lastCounted: string | null;
    dueOn: string | null;
    overdueDays: number | null;
    open: boolean;
};
type Page<T> = { rows: T[]; total: number; page: number; lastPage: number };
const props = defineProps<{
    stock: {
        branchId: number;
        branchName: string;
        mode: 'count' | 'writeoff';
        q: string;
        state: string;
        legacyLimit: string;
        canPropose: boolean;
        cases: Page<Case>;
        targets: Page<Target>;
        cycle?: Page<CycleRow> & {
            intervals: Record<'A' | 'B' | 'C', number>;
            lookBackDays: number;
        };
    };
}>();
const title =
    props.stock.mode === 'count'
        ? 'Stock count (governed)'
        : 'Write-off (governed)';
const path =
    props.stock.mode === 'count' ? '/inventory/counts' : '/inventory/writeoffs';
const states: Record<string, string> = {
    awaiting_count: 'Counter must enter the first count',
    awaiting_recount: 'A different counter must recount',
    awaiting_approval:
        'Independent CA Supervisor, Finance Officer or Director approval required',
    closed_zero: 'Closed: zero variance, no stock movement',
    posted: 'Posted: immutable movement recorded',
};
// Write-off filters (layout only): the same state values the select offered, as three pill tabs.
const writeoffTabs = [
    { label: 'Waiting', value: 'awaiting_approval' },
    { label: 'Approved', value: 'posted' },
    { label: 'All', value: '' },
];
const caseChip = (
    row: Case,
): { label: string; tone: 'warning' | 'success' | 'neutral' } =>
    row.kind === 'reversal' && row.state === 'awaiting_approval'
        ? { label: 'Reversal proposed', tone: 'neutral' }
        : row.state === 'awaiting_approval'
          ? { label: 'Waiting for approval', tone: 'warning' }
          : row.state === 'posted'
            ? { label: 'Posted', tone: 'success' }
            : { label: states[row.state] ?? row.state, tone: 'neutral' };
const q = ref(props.stock.q);
const state = ref(props.stock.state);
const open = ref(false);
const history = ref<Case | null>(null);
const label = ref('');
const endpoint = ref('');
const operation = ref('');
const form = useForm({
    expected_branch_id: props.stock.branchId,
    lock_version: 0,
    retry_key: '',
    balance_id: 0,
    balance_version: 0,
    unit: '',
    quantity: '',
    reason: 'expired',
    disposal_reference: '',
    reverses_case_id: 0,
    return_to: props.stock.mode,
});
function scanned(sku: ScannedSku) {
    q.value = sku.sku_code;
    search();
}
function search(page = 1, targets = 1, cycle = props.stock.cycle?.page ?? 1) {
    router.get(
        path,
        {
            q: q.value,
            state: state.value,
            page,
            targets_page: targets,
            ...(props.stock.mode === 'count' ? { cycle_page: cycle } : {}),
        },
        { preserveScroll: true },
    );
}
// STK-23: open STK-5 count cases for every batch of a SKU at a location.
const starting = ref<string | null>(null);
function startCount(row: CycleRow) {
    if (starting.value) {
        return;
    }

    starting.value = `${row.skuPublicId}:${row.locationPublicId}`;
    router.post(
        '/inventory/counts/cycle',
        {
            expected_branch_id: props.stock.branchId,
            retry_key: crypto.randomUUID(),
            sku_public_id: row.skuPublicId,
            location_public_id: row.locationPublicId,
        },
        { preserveScroll: true, onFinish: () => (starting.value = null) },
    );
}
const cycleError = computed(
    () => (usePage().props.errors as Record<string, string> | undefined)?.cycle,
);
// Daniel: the list shows the 10 most overdue; "See all" pages through every row.
const dueCap = 10;
const showAllDue = ref((props.stock.cycle?.page ?? 1) > 1);
const visibleCycleRows = computed(() =>
    showAllDue.value
        ? (props.stock.cycle?.rows ?? [])
        : (props.stock.cycle?.rows ?? []).slice(0, dueCap),
);
// Daniel: amber from the due date (and never counted), red only from 30 days overdue; the words always say which.
const dueTone = (row: CycleRow) =>
    row.overdueDays !== null && row.overdueDays >= 30
        ? 'font-medium text-destructive'
        : 'font-medium text-warning-strong';
const dueLabel = (row: CycleRow) =>
    row.overdueDays === null
        ? 'Never counted'
        : row.overdueDays === 0
          ? 'Due today'
          : `${row.overdueDays} ${row.overdueDays === 1 ? 'day' : 'days'} overdue`;
function showTarget(row: Target) {
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.stock.branchId;
    form.retry_key = crypto.randomUUID();
    form.balance_id = row.id;
    form.balance_version = row.lock_version;
    form.unit = row.stock_unit;
    // Blind count: no on-hand quantity in count mode.
    label.value =
        row.quantity === undefined
            ? `${row.sku_code} · ${row.batch_number} · ${row.location}`
            : `${row.sku_code} · ${row.batch_number} · ${row.location} · On hand ${row.quantity} ${row.stock_unit}`;
    operation.value = props.stock.mode;
    endpoint.value = `/inventory/governed/${props.stock.mode}`;
    open.value = true;
}
function showCase(row: Case, action: string) {
    form.reset();
    form.clearErrors();
    form.expected_branch_id = props.stock.branchId;
    form.retry_key = crypto.randomUUID();
    form.lock_version = row.lock_version;
    form.unit = row.stock_unit;
    label.value = row.blind
        ? `${row.sku_code} · ${row.batch_number} · Count what is there; the expected quantity is not shown`
        : `${row.sku_code} · ${row.batch_number} · Snapshot ${row.expected_quantity} ${row.stock_unit}`;
    operation.value = action;

    if (action === 'reversal') {
        form.lock_version = 0;
        form.balance_id = row.balance_id;
        form.balance_version = row.current_balance_version;
        form.reverses_case_id = row.id;
        endpoint.value = '/inventory/governed/reversal';
    } else {
        endpoint.value = `/inventory/governed/${row.id}/${action}`;
    }

    open.value = true;
}
function submit() {
    form.transform((data) => {
        const common = {
            expected_branch_id: data.expected_branch_id,
            lock_version: data.lock_version,
            retry_key: data.retry_key,
        };

        if (operation.value === 'count') {
            return {
                ...common,
                balance_id: data.balance_id,
                balance_version: data.balance_version,
                unit: data.unit,
            };
        }

        if (operation.value === 'writeoff') {
            return {
                ...common,
                balance_id: data.balance_id,
                balance_version: data.balance_version,
                unit: data.unit,
                quantity: data.quantity,
                reason: data.reason,
                disposal_reference: data.disposal_reference,
            };
        }

        if (operation.value === 'reversal') {
            return {
                ...common,
                balance_id: data.balance_id,
                balance_version: data.balance_version,
                unit: data.unit,
                reverses_case_id: data.reverses_case_id,
            };
        }

        if (operation.value === 'approved') {
            return { ...common, return_to: props.stock.mode };
        }

        return {
            ...common,
            quantity: data.quantity,
            unit: data.unit,
            return_to: props.stock.mode,
        };
    }).post(endpoint.value, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}
const page = usePage();
watch(
    () => page.props.branchContext?.active?.id,
    () => {
        open.value = false;
        history.value = null;
        label.value = '';
        endpoint.value = '';
        q.value = '';
        state.value = '';
        form.reset();
        form.clearErrors();
    },
);
// TIDY-4: the case type in words, not its id or stored code.
const caseKindLabel = (kind: string) =>
    ({ count: 'Stock count', writeoff: 'Write-off', reversal: 'Reversal' })[
        kind
    ] ?? kind;
// CL3: the counts-due column shows on the count page only; the write-off page uses two columns.
// Port to the demo (count sheet): the count cases on this page as one sheet with a progress strip. Everything is
// derived from the cases already loaded; counting, recounting and approval use the same actions as before.
const sheetCases = computed(() =>
    props.stock.cases.rows.filter((row) => row.kind === 'count'),
);
const sheetProgress = computed(() => {
    const rows = sheetCases.value;
    const counted = rows.filter((row) => row.state !== 'awaiting_count').length;

    return {
        total: rows.length,
        counted,
        match: rows.filter((row) => row.state === 'closed_zero').length,
        differ: rows.filter((row) =>
            ['awaiting_approval', 'posted'].includes(row.state),
        ).length,
        recount: rows.filter((row) => row.state === 'awaiting_recount').length,
    };
});
// Only the next action on the sheet is filled; the others are outlined.
const nextCaseId = computed(
    () =>
        sheetCases.value.find((row) => row.canCount || row.canApprove)?.id ??
        null,
);
const tapClass = (row: Case) =>
    row.id === nextCaseId.value
        ? 'border-2 border-foreground'
        : 'border border-input';
const resultChip = (row: Case): { text: string; tone: string } => {
    switch (row.state) {
        case 'closed_zero':
            return { text: 'Matches', tone: 'bg-success-wash text-success' };
        case 'awaiting_recount':
            return {
                text: 'Recount needed',
                tone: 'bg-info-wash text-info',
            };
        case 'awaiting_approval':
            return {
                text: 'Awaiting approval',
                tone: 'bg-warning-wash text-warning',
            };
        case 'posted':
            return { text: 'Posted', tone: 'bg-success-wash text-success' };
        default:
            return {
                text: 'Not counted',
                tone: 'bg-muted text-muted-foreground',
            };
    }
};
const hasDueColumn = computed(
    () => props.stock.mode === 'count' && Boolean(props.stock.cycle),
);
// CL3 (demo "Differences after recount"): counted cases on this page whose final count differs from the snapshot.
// Only cases whose counts are in carry quantities, so a blind count never shows here.
const differences = computed(() =>
    props.stock.cases.rows.flatMap((row) => {
        if (
            row.kind !== 'count' ||
            row.blind ||
            row.expected_quantity == null ||
            row.last_quantity == null
        ) {
            return [];
        }

        const diff =
            Math.round(
                (Number(row.last_quantity) - Number(row.expected_quantity)) *
                    1000,
            ) / 1000;

        return diff === 0 ? [] : [{ row, diff }];
    }),
);
</script>

<template>
    <Head :title="title" />
    <main
        :data-mode="stock.mode"
        class="group mx-auto w-full max-w-[1600px] space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6 data-[mode=writeoff]:[&_.rounded-xl]:rounded-[26px] data-[mode=writeoff]:[&_.rounded-xl]:ring-1 data-[mode=writeoff]:[&_.rounded-xl]:ring-foreground/[0.04]"
    >
        <BackLink href="/inventory" label="Inventory" />
        <PageHeader :title="title" :description="stock.branchName" />
        <nav aria-label="Other stock control" class="kp-control-group">
            <ActionLink
                :href="
                    stock.mode === 'count'
                        ? '/inventory/writeoffs'
                        : '/inventory/counts'
                "
                variant="outline"
                class="min-h-11"
                >{{
                    stock.mode === 'count' ? 'Write-off' : 'Stock count'
                }}</ActionLink
            >
        </nav>
        <!-- CL3 (demo Stock count and Write-off): what to pick on the left, the cases in the middle, the stock
             controls and scanning on the right; one column, controls first, below xl. -->
        <div
            class="grid grid-cols-[minmax(0,1fr)] items-start gap-4"
            :class="
                hasDueColumn
                    ? 'xl:grid-cols-[minmax(260px,300px)_minmax(0,1fr)_minmax(260px,300px)]'
                    : 'xl:grid-cols-[minmax(0,1fr)_minmax(260px,300px)]'
            "
        >
            <aside
                class="flex min-w-0 flex-col gap-3.5 max-xl:order-3 xl:col-end-[-1] xl:row-start-1"
                aria-label="Stock controls"
            >
                <div class="space-y-2 rounded-xl bg-card p-4 shadow-card">
                    <p
                        class="rounded-xl bg-warning-wash p-3 text-[13px] text-warning"
                    >
                        Stock controls: {{ stock.legacyLimit }}
                    </p>
                    <p class="text-[12.5px] text-muted-foreground">
                        One saved snapshot per SKU, batch and location. Non-zero
                        variance always needs a different recounter and an
                        independent approver. No variance threshold or
                        valuation. Disposal references do not prove disposal.
                        Held batches may be counted and written off without
                        releasing their hold.
                    </p>
                </div>
                <!-- CL3 (demo "Who does what"): the rules GovernedStockService and its permissions enforce. -->
                <section
                    class="space-y-2 rounded-xl bg-card p-4 shadow-card group-data-[mode=writeoff]:-order-1"
                    aria-labelledby="who-does-what-heading"
                    data-testid="who-does-what"
                >
                    <h2
                        id="who-does-what-heading"
                        class="text-[15px] font-semibold"
                    >
                        Who does what
                    </h2>
                    <ul class="space-y-1.5 text-[12.5px] text-muted-foreground">
                        <li v-if="stock.mode === 'count'">
                            Count and recount: a CA Supervisor or Store Admin.
                            The recount is by someone other than the first
                            counter.
                        </li>
                        <li v-else>Propose a write-off: a CA Supervisor.</li>
                        <li>
                            Approve: a CA Supervisor, Finance Officer or
                            Director who did not propose, count or recount the
                            case, or report a difference on it.
                        </li>
                    </ul>
                </section>
                <section
                    v-if="stock.cases.rows.some((row) => row.canApprove)"
                    class="space-y-2 rounded-xl bg-card p-4 shadow-card"
                    aria-labelledby="when-you-approve-heading"
                >
                    <h2
                        id="when-you-approve-heading"
                        class="text-[15px] font-semibold"
                    >
                        When you approve
                    </h2>
                    <p class="text-[12.5px] text-muted-foreground">
                        Approval posts the stock movement at once. The original
                        evidence is never edited.
                    </p>
                </section>
                <section
                    v-if="differences.length"
                    class="space-y-2 rounded-xl bg-card p-4 shadow-card"
                    aria-labelledby="differences-heading"
                    data-testid="count-differences"
                >
                    <h2
                        id="differences-heading"
                        class="text-[15px] font-semibold"
                    >
                        Differences after recount
                    </h2>
                    <ul class="space-y-1.5 text-[13px]">
                        <li
                            v-for="{ row, diff } in differences"
                            :key="row.id"
                            class="flex justify-between gap-3"
                        >
                            <span class="min-w-0 break-words"
                                >{{ row.sku_code }} ·
                                {{ row.batch_number }}</span
                            >
                            <span
                                class="shrink-0 font-semibold whitespace-nowrap tabular-nums"
                                :class="diff < 0 ? 'text-destructive' : ''"
                                >{{ trimQuantity(String(Math.abs(diff))) }}
                                {{ row.stock_unit }}
                                {{ diff < 0 ? 'short' : 'over' }}</span
                            >
                        </li>
                    </ul>
                </section>
                <div
                    class="rounded-xl bg-card p-4 shadow-card group-data-[mode=writeoff]:order-last"
                >
                    <ScanInput
                        context="search"
                        :refocus-key="`governed-${stock.mode}`"
                        @found="scanned"
                    />
                </div>
            </aside>
            <div
                v-if="hasDueColumn"
                class="flex min-w-0 flex-col gap-4 max-xl:order-1 xl:col-start-1 xl:row-start-1"
            >
                <section
                    v-if="stock.mode === 'count' && stock.cycle"
                    class="space-y-3 rounded-xl bg-card p-4 shadow-card"
                    aria-labelledby="counts-due-heading"
                    data-testid="counts-due"
                >
                    <h2
                        id="counts-due-heading"
                        class="text-[15px] font-semibold"
                    >
                        Counts due ({{ stock.cycle.total }})
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Class A is counted every
                        {{ stock.cycle.intervals.A }} days, B every
                        {{ stock.cycle.intervals.B }} and C every
                        {{ stock.cycle.intervals.C }}. A class comes from how
                        often the item was dispensed here in the last
                        {{ stock.cycle.lookBackDays }} days; controlled
                        medicines are always A.
                    </p>
                    <p
                        v-if="stock.cycle.rows.length"
                        class="text-sm text-muted-foreground"
                        data-testid="counts-due-legend"
                    >
                        Amber: due or up to 29 days overdue. Red: 30 days or
                        more.
                    </p>
                    <p
                        v-if="!stock.cycle.rows.length"
                        class="text-sm text-muted-foreground"
                    >
                        Nothing is due for counting.
                    </p>
                    <ul v-else aria-label="Counts due">
                        <li
                            v-for="(row, index) in visibleCycleRows"
                            :key="`${row.skuPublicId}:${row.locationPublicId}`"
                            class="flex min-w-0 flex-col gap-2 border-t border-border/60 py-3 first:border-0 sm:flex-row sm:items-center sm:justify-between xl:flex-col xl:items-stretch"
                        >
                            <div class="min-w-0 flex-1 space-y-1">
                                <p class="font-medium break-words">
                                    {{ row.item }}
                                </p>
                                <p
                                    class="text-sm break-words text-muted-foreground"
                                >
                                    {{ row.skuCode }} · {{ row.location }}
                                </p>
                                <p
                                    class="flex flex-wrap items-center gap-2 text-sm"
                                >
                                    <StatusBadge
                                        :status="`class-${row.class}`"
                                        :label="`Class ${row.class}`"
                                        :tone="
                                            row.class === 'A'
                                                ? 'accent'
                                                : 'neutral'
                                        "
                                    />
                                    <span
                                        :class="dueTone(row)"
                                        data-testid="due-label"
                                        >{{ dueLabel(row) }}</span
                                    >
                                    <span class="text-muted-foreground">{{
                                        row.lastCounted
                                            ? `Last counted ${row.lastCounted}`
                                            : 'No completed count'
                                    }}</span>
                                </p>
                            </div>
                            <p
                                v-if="row.open"
                                class="text-sm text-muted-foreground sm:text-right"
                            >
                                Counts open below
                            </p>
                            <button
                                v-else-if="stock.canPropose"
                                type="button"
                                class="min-h-11 w-full rounded-full px-3 text-[12.5px] font-medium disabled:opacity-40 sm:w-auto lg:min-h-[30px] xl:w-full"
                                :class="
                                    index === 0
                                        ? 'bg-primary text-primary-foreground'
                                        : 'border border-input hover:bg-accent'
                                "
                                :disabled="starting !== null"
                                :aria-busy="
                                    starting ===
                                    `${row.skuPublicId}:${row.locationPublicId}`
                                "
                                :aria-label="`Start count for ${row.skuCode} at ${row.location}`"
                                @click="startCount(row)"
                            >
                                Start count
                            </button>
                        </li>
                    </ul>
                    <p
                        v-if="!showAllDue && stock.cycle.total > dueCap"
                        class="text-sm"
                        data-testid="due-cap"
                    >
                        Showing {{ visibleCycleRows.length }} of
                        {{ stock.cycle.total }} ·
                        <button
                            type="button"
                            class="min-h-11 px-1 underline lg:min-h-9"
                            @click="showAllDue = true"
                        >
                            See all
                        </button>
                    </p>
                    <div
                        v-if="showAllDue && stock.cycle.lastPage > 1"
                        class="flex justify-between gap-2"
                    >
                        <button
                            type="button"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                            :disabled="stock.cycle.page <= 1"
                            @click="
                                search(
                                    stock.cases.page,
                                    stock.targets.page,
                                    stock.cycle.page - 1,
                                )
                            "
                        >
                            Previous counts due</button
                        ><button
                            type="button"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                            :disabled="stock.cycle.page >= stock.cycle.lastPage"
                            @click="
                                search(
                                    stock.cases.page,
                                    stock.targets.page,
                                    stock.cycle.page + 1,
                                )
                            "
                        >
                            Next counts due
                        </button>
                    </div>
                    <InputError :message="cycleError" />
                </section>
            </div>
            <div
                class="flex min-w-0 flex-col gap-4 max-xl:order-2 xl:row-start-1"
                :class="hasDueColumn ? 'xl:col-start-2' : 'xl:col-start-1'"
            >
                <form
                    v-if="stock.mode === 'writeoff'"
                    class="flex flex-wrap items-center gap-2"
                    data-test="writeoff-filters"
                    @submit.prevent="search()"
                >
                    <div
                        role="group"
                        aria-label="Status"
                        class="inline-flex gap-0.5 rounded-full bg-muted p-1"
                    >
                        <button
                            v-for="tab in writeoffTabs"
                            :key="tab.label"
                            type="button"
                            class="inline-flex min-h-11 items-center rounded-full px-4 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                            :class="
                                state === tab.value
                                    ? 'bg-card font-semibold shadow-card'
                                    : 'text-muted-foreground'
                            "
                            :aria-pressed="state === tab.value"
                            @click="
                                state = tab.value;
                                search();
                            "
                        >
                            {{ tab.label }}
                        </button>
                    </div>
                    <label class="min-w-[min(100%,14rem)] flex-1 basis-56"
                        ><span class="sr-only"
                            >Search SKU, batch or location</span
                        ><input
                            v-model="q"
                            maxlength="100"
                            type="search"
                            placeholder="Search SKU, batch or location"
                            class="min-h-11 w-full rounded-full border-0 bg-muted px-4 text-sm lg:min-h-9"
                    /></label>
                    <button
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                        type="submit"
                    >
                        Search
                    </button>
                </form>
                <form
                    v-else
                    class="flex flex-wrap items-end gap-2"
                    @submit.prevent="search()"
                >
                    <label class="min-w-[min(100%,18rem)] flex-1 basis-72"
                        >Search SKU, batch or location<input
                            v-model="q"
                            maxlength="100"
                            type="search"
                            class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3" /></label
                    ><label class="grid min-w-0 gap-1"
                        >Status<select
                            v-model="state"
                            class="min-h-11 max-w-full rounded-[10px] border border-input bg-field-fill px-2"
                        >
                            <option value="">All states</option>
                            <option
                                v-for="(value, key) in states"
                                :key="key"
                                :value="key"
                            >
                                {{ key.replaceAll('_', ' ') }}
                            </option>
                        </select></label
                    ><button
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                        type="submit"
                    >
                        Search
                    </button>
                </form>
                <section
                    class="space-y-3 rounded-xl bg-card p-4 shadow-card sm:px-5"
                >
                    <h2 class="text-[17px] font-semibold">
                        {{
                            stock.mode === 'count'
                                ? 'Count sheet'
                                : 'Cases and next action'
                        }}
                    </h2>
                    <ul
                        v-if="stock.mode === 'count'"
                        class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                        aria-label="Count progress"
                        data-testid="count-progress"
                    >
                        <li
                            class="rounded-xl bg-primary px-3 py-2 text-primary-foreground"
                        >
                            <span class="text-lg font-semibold tabular-nums"
                                >{{ sheetProgress.counted }} of
                                {{ sheetProgress.total }}</span
                            ><span class="block text-xs opacity-90"
                                >lines counted</span
                            >
                        </li>
                        <li class="rounded-xl bg-muted px-3 py-2">
                            <span class="text-lg font-semibold tabular-nums">{{
                                sheetProgress.match
                            }}</span
                            ><span class="block text-xs text-muted-foreground"
                                >match</span
                            >
                        </li>
                        <li class="rounded-xl bg-muted px-3 py-2">
                            <span class="text-lg font-semibold tabular-nums">{{
                                sheetProgress.differ
                            }}</span
                            ><span class="block text-xs text-muted-foreground"
                                >differ after recount</span
                            >
                        </li>
                        <li class="rounded-xl bg-muted px-3 py-2">
                            <span class="text-lg font-semibold tabular-nums">{{
                                sheetProgress.recount
                            }}</span
                            ><span class="block text-xs text-muted-foreground"
                                >needs recount</span
                            >
                        </li>
                    </ul>
                    <p class="text-[12.5px] text-muted-foreground">
                        {{ stock.cases.total }}
                        {{ stock.cases.total === 1 ? 'case' : 'cases' }} · Page
                        {{ stock.cases.page }} of {{ stock.cases.lastPage }} ·
                        25 per page.
                    </p>
                    <div
                        v-if="stock.mode === 'count' && sheetCases.length"
                        class="hidden grid-cols-[minmax(0,1fr)_68px_68px_112px] gap-3 px-1 text-[11.5px] font-semibold tracking-[0.04em] text-muted-foreground uppercase lg:grid"
                        aria-hidden="true"
                    >
                        <span>Item and batch</span>
                        <span class="text-right">First count</span>
                        <span class="text-right">Recount</span>
                        <span>Result</span>
                    </div>
                    <template v-if="stock.mode === 'count'">
                        <article
                            v-for="row in stock.cases.rows"
                            :key="row.id"
                            class="min-w-0 space-y-1.5 border-t border-border/60 pt-3"
                        >
                            <div
                                class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5 lg:grid-cols-[minmax(0,1fr)_68px_68px_112px]"
                            >
                                <h3 class="min-w-0 font-medium break-words">
                                    {{ row.sku_code }}
                                    <span
                                        class="block text-xs font-normal text-muted-foreground"
                                        >{{ row.batch_number }} ·
                                        {{ row.location }}</span
                                    >
                                </h3>
                                <span
                                    class="inline-flex w-fit items-center rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap lg:order-last"
                                    :class="resultChip(row).tone"
                                    >{{ resultChip(row).text }}</span
                                >
                                <span
                                    class="text-right text-sm tabular-nums max-lg:hidden"
                                >
                                    <button
                                        v-if="
                                            row.canCount &&
                                            row.state === 'awaiting_count'
                                        "
                                        type="button"
                                        class="inline-flex min-h-9 items-center justify-center rounded-full px-2.5 text-xs font-medium whitespace-nowrap hover:bg-accent"
                                        :class="tapClass(row)"
                                        @click="showCase(row, 'counted')"
                                    >
                                        Tap to enter
                                    </button>
                                    <template v-else-if="row.blind">{{
                                        row.state === 'awaiting_count'
                                            ? '—'
                                            : 'Counted'
                                    }}</template
                                    ><template v-else>{{
                                        row.last_quantity ?? '—'
                                    }}</template>
                                </span>
                                <span
                                    class="text-right text-sm text-muted-foreground tabular-nums max-lg:hidden"
                                >
                                    <button
                                        v-if="
                                            row.canCount &&
                                            row.state === 'awaiting_recount'
                                        "
                                        type="button"
                                        class="inline-flex min-h-9 items-center justify-center rounded-full px-2.5 text-xs font-medium whitespace-nowrap text-foreground hover:bg-accent"
                                        :class="tapClass(row)"
                                        @click="showCase(row, 'recounted')"
                                    >
                                        Tap to enter
                                    </button>
                                    <template v-else>{{
                                        [
                                            'awaiting_approval',
                                            'closed_zero',
                                            'posted',
                                        ].includes(row.state)
                                            ? 'Counted'
                                            : '—'
                                    }}</template>
                                </span>
                            </div>
                            <ul
                                v-if="row.reports?.length"
                                class="space-y-1 text-sm"
                                data-testid="difference-reports"
                            >
                                <li
                                    v-for="(report, index) in row.reports"
                                    :key="index"
                                    class="break-words"
                                >
                                    Reported by {{ report.reporter }}:
                                    {{
                                        observedLabels[report.observed] ??
                                        report.observed
                                    }}<span
                                        v-if="report.roughQuantity"
                                        class="text-muted-foreground"
                                    >
                                        · rough count
                                        {{ trimQuantity(report.roughQuantity) }}
                                        {{ row.stock_unit }}</span
                                    ><span
                                        v-if="report.note"
                                        class="block text-muted-foreground"
                                        >Note: {{ report.note }}</span
                                    >
                                </li>
                            </ul>
                            <p
                                v-if="row.blind"
                                class="text-xs text-muted-foreground"
                                data-testid="blind-count"
                            >
                                Blind count: the expected quantity shows to the
                                approver once the counts are in.
                            </p>
                            <p v-else class="text-xs text-muted-foreground">
                                Snapshot {{ row.expected_quantity }}
                                {{ row.stock_unit }}
                            </p>
                            <p
                                v-if="row.disposal_reference"
                                class="text-xs break-words"
                            >
                                Disposal reference:
                                {{ row.disposal_reference }} (referenced, not
                                proven)
                            </p>
                            <dl
                                v-if="row.people"
                                class="flex flex-wrap gap-x-4 gap-y-0.5 text-[12.5px]"
                                data-testid="case-people"
                            >
                                <div
                                    v-for="[label, name] in [
                                        ['Proposed by', row.people.proposer],
                                        ['Counted by', row.people.counter],
                                        ['Recounted by', row.people.recounter],
                                        ['Approved by', row.people.approver],
                                    ].filter(([, name]) => name)"
                                    :key="label ?? ''"
                                    class="flex gap-1"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ label }}
                                    </dt>
                                    <dd class="font-medium">{{ name }}</dd>
                                </div>
                            </dl>
                            <p class="text-[13px] font-semibold">
                                {{ states[row.state] }}
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-if="row.canCount"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full px-3 text-sm font-medium whitespace-nowrap lg:hidden"
                                    :class="
                                        row.id === nextCaseId
                                            ? 'bg-primary text-primary-foreground hover:bg-primary/85'
                                            : 'border border-input hover:bg-accent'
                                    "
                                    @click="
                                        showCase(
                                            row,
                                            row.state === 'awaiting_count'
                                                ? 'counted'
                                                : 'recounted',
                                        )
                                    "
                                >
                                    {{
                                        row.state === 'awaiting_count'
                                            ? 'Enter count'
                                            : 'Independent recount'
                                    }}</button
                                ><button
                                    v-if="row.canApprove"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full px-3 text-sm font-medium whitespace-nowrap lg:min-h-9"
                                    :class="
                                        row.id === nextCaseId
                                            ? 'bg-primary text-primary-foreground hover:bg-primary/85'
                                            : 'border border-input hover:bg-accent'
                                    "
                                    @click="showCase(row, 'approved')"
                                >
                                    Approve and post</button
                                ><button
                                    v-if="row.canReverse"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                                    @click="showCase(row, 'reversal')"
                                >
                                    Propose reversal</button
                                ><button
                                    type="button"
                                    class="inline-flex min-h-11 items-center px-2 underline lg:min-h-9"
                                    @click="history = row"
                                >
                                    Evidence history
                                </button>
                            </div>
                        </article>
                    </template>
                    <template v-else>
                        <article
                            v-for="row in stock.cases.rows"
                            :key="row.id"
                            class="min-w-0 space-y-1.5 border-t border-border/60 pt-3"
                        >
                            <div
                                class="flex flex-col items-start gap-1 sm:flex-row sm:justify-between sm:gap-2"
                            >
                                <h3 class="min-w-0 font-medium break-words">
                                    {{ caseKindLabel(row.kind) }} ·
                                    {{ row.sku_code }} ·
                                    {{ row.batch_number }}
                                </h3>
                                <span
                                    class="flex shrink-0 flex-wrap justify-end gap-1"
                                >
                                    <StatusBadge
                                        :status="row.state"
                                        :label="caseChip(row).label"
                                        :tone="caseChip(row).tone"
                                    />
                                    <span
                                        class="inline-flex items-center rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
                                        >{{
                                            formatInventoryReason(row.reason)
                                        }}</span
                                    >
                                </span>
                            </div>
                            <p
                                class="text-[12.5px] text-muted-foreground"
                                data-test="writeoff-summary"
                            >
                                {{ row.location
                                }}<template v-if="!row.blind">
                                    · Snapshot {{ row.expected_quantity }}
                                    {{ row.stock_unit }}</template
                                ><template v-if="row.quantity">
                                    · Requested {{ row.quantity }}
                                    {{ row.stock_unit }}</template
                                ><template v-if="row.people?.proposer">
                                    · Proposed by
                                    {{ row.people.proposer }}</template
                                >
                            </p>
                            <ul
                                v-if="row.reports?.length"
                                class="space-y-1 text-sm"
                                data-testid="difference-reports"
                            >
                                <li
                                    v-for="(report, index) in row.reports"
                                    :key="index"
                                    class="break-words"
                                >
                                    Reported by {{ report.reporter }}:
                                    {{
                                        observedLabels[report.observed] ??
                                        report.observed
                                    }}<span
                                        v-if="report.roughQuantity"
                                        class="text-muted-foreground"
                                    >
                                        · rough count
                                        {{ trimQuantity(report.roughQuantity) }}
                                        {{ row.stock_unit }}</span
                                    ><span
                                        v-if="report.note"
                                        class="block text-muted-foreground"
                                        >Note: {{ report.note }}</span
                                    >
                                </li>
                            </ul>
                            <p v-if="row.blind" data-testid="blind-count">
                                Blind count: the expected quantity shows to the
                                approver once the counts are in.
                            </p>
                            <p
                                v-if="row.disposal_reference"
                                class="break-words"
                            >
                                Disposal reference:
                                {{ row.disposal_reference }} (referenced, not
                                proven)
                            </p>
                            <dl
                                v-if="row.people"
                                class="flex flex-wrap gap-x-4 gap-y-0.5 text-[12.5px]"
                                data-testid="case-people"
                            >
                                <div
                                    v-for="[label, name] in [
                                        ['Counted by', row.people.counter],
                                        ['Recounted by', row.people.recounter],
                                        ['Approved by', row.people.approver],
                                    ].filter(([, name]) => name)"
                                    :key="label ?? ''"
                                    class="flex gap-1"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ label }}
                                    </dt>
                                    <dd class="font-medium">{{ name }}</dd>
                                </div>
                            </dl>
                            <p
                                class="rounded-[14px] bg-background px-3 py-2 text-[12.5px] text-muted-foreground"
                            >
                                {{ states[row.state] }}
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-if="row.canCount"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-3 text-sm font-medium whitespace-nowrap text-primary-foreground hover:bg-primary/85 lg:min-h-9"
                                    @click="
                                        showCase(
                                            row,
                                            row.state === 'awaiting_count'
                                                ? 'counted'
                                                : 'recounted',
                                        )
                                    "
                                >
                                    {{
                                        row.state === 'awaiting_count'
                                            ? 'Enter count'
                                            : 'Independent recount'
                                    }}</button
                                ><button
                                    v-if="row.canApprove"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-3 text-sm font-medium whitespace-nowrap text-primary-foreground hover:bg-primary/85 lg:min-h-9"
                                    @click="showCase(row, 'approved')"
                                >
                                    Approve and post</button
                                ><button
                                    v-if="row.canReverse"
                                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                                    @click="showCase(row, 'reversal')"
                                >
                                    Propose reversal</button
                                ><button
                                    type="button"
                                    class="inline-flex min-h-11 items-center rounded-full px-3 text-sm font-medium text-muted-foreground hover:bg-accent lg:min-h-9"
                                    @click="history = row"
                                >
                                    Evidence history
                                </button>
                            </div>
                        </article>
                    </template>
                    <p v-if="!stock.cases.rows.length">No matching cases.</p>
                    <div class="flex justify-between gap-2">
                        <button
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                            :disabled="stock.cases.page <= 1"
                            @click="
                                search(stock.cases.page - 1, stock.targets.page)
                            "
                        >
                            Previous cases</button
                        ><button
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                            :disabled="stock.cases.page >= stock.cases.lastPage"
                            @click="
                                search(stock.cases.page + 1, stock.targets.page)
                            "
                        >
                            Next cases
                        </button>
                    </div>
                </section>
                <section class="space-y-3 rounded-xl bg-card p-4 shadow-card">
                    <h2 class="text-[15px] font-semibold">
                        {{
                            stock.mode === 'count'
                                ? 'Snapshot targets'
                                : 'Write-off targets'
                        }}
                    </h2>
                    <p class="text-[12.5px] text-muted-foreground">
                        {{ stock.targets.total }}
                        {{ stock.targets.total === 1 ? 'target' : 'targets' }} ·
                        Page {{ stock.targets.page }} of
                        {{ stock.targets.lastPage }} · 25 per page. Search finds
                        targets beyond this page.
                    </p>
                    <article
                        v-for="row in stock.targets.rows"
                        :key="row.id"
                        class="flex min-w-0 flex-wrap justify-between gap-2 border-t border-border/60 pt-3"
                    >
                        <div class="min-w-0 flex-1 break-words">
                            <h3 class="font-medium">{{ row.sku_code }}</h3>
                            <p>{{ row.batch_number }} · {{ row.location }}</p>
                            <p>
                                <template v-if="row.quantity !== undefined"
                                    >On hand {{ row.quantity }}
                                    {{ row.stock_unit }} ·
                                </template>
                                Expiry
                                <span class="whitespace-nowrap">{{
                                    formatDate(row.expiry_date)
                                }}</span>
                            </p>
                        </div>
                        <button
                            v-if="stock.canPropose"
                            class="inline-flex min-h-11 items-center justify-center self-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                            type="button"
                            @click="showTarget(row)"
                        >
                            {{
                                stock.mode === 'count'
                                    ? 'Take snapshot'
                                    : 'Propose write-off'
                            }}
                        </button>
                    </article>
                    <p v-if="!stock.targets.rows.length">
                        No matching targets.
                    </p>
                    <div class="flex justify-between gap-2">
                        <button
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                            :disabled="stock.targets.page <= 1"
                            @click="
                                search(stock.cases.page, stock.targets.page - 1)
                            "
                        >
                            Previous targets</button
                        ><button
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:opacity-40 lg:min-h-9"
                            :disabled="
                                stock.targets.page >= stock.targets.lastPage
                            "
                            @click="
                                search(stock.cases.page, stock.targets.page + 1)
                            "
                        >
                            Next targets
                        </button>
                    </div>
                </section>
            </div>
        </div>
        <Dialog v-model:open="open"
            ><DialogContent
                :show-close-button="false"
                class="max-h-[90dvh] overflow-y-auto"
                ><DialogHeader
                    ><DialogTitle>{{
                        operation === 'approved'
                            ? 'Independent approval and posting'
                            : operation === 'count'
                              ? 'Freeze stock snapshot'
                              : operation === 'writeoff'
                                ? 'Propose write-off'
                                : operation === 'reversal'
                                  ? 'Propose reversal'
                                  : 'Record physical count'
                    }}</DialogTitle
                    ><DialogDescription
                        >Saved evidence is append-only. A changed snapshot is
                        refused. Approval posts atomically; the original
                        evidence is never edited.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="submit">
                    <p class="break-words">{{ label }}</p>
                    <label
                        v-if="
                            ['writeoff', 'counted', 'recounted'].includes(
                                operation,
                            )
                        "
                        class="block"
                        >{{
                            operation === 'writeoff'
                                ? 'Write-off quantity'
                                : 'Physical quantity counted'
                        }}<input
                            v-model="form.quantity"
                            inputmode="decimal"
                            maxlength="16"
                            class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                    /></label>
                    <template v-if="operation === 'writeoff'"
                        ><label class="block"
                            >Controlled reason<select
                                v-model="form.reason"
                                class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                            >
                                <option
                                    v-for="reason in [
                                        'expired',
                                        'damaged',
                                        'contaminated',
                                        'other_approved',
                                    ]"
                                    :key="reason"
                                    :value="reason"
                                >
                                    {{ reason.replaceAll('_', ' ') }}
                                </option>
                            </select></label
                        ><label class="block"
                            >Disposal document or log reference<input
                                v-model="form.disposal_reference"
                                maxlength="200"
                                class="mt-1 min-h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                        /></label>
                        <p class="text-sm">
                            This records the reference only. KPOne does not
                            prove physical disposal.
                        </p></template
                    >
                    <InputError
                        v-for="(message, field) in form.errors"
                        :key="field"
                        :message="message"
                    />
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                            @click="open = false"
                        >
                            Cancel</button
                        ><button
                            type="submit"
                            class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-4 text-sm font-medium whitespace-nowrap text-primary-foreground disabled:opacity-40 lg:min-h-9"
                            :disabled="form.processing"
                        >
                            {{
                                operation === 'approved'
                                    ? 'Approve and post movement'
                                    : 'Save evidence'
                            }}
                        </button>
                    </div>
                </form></DialogContent
            ></Dialog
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
                    ><DialogTitle>Immutable evidence history</DialogTitle
                    ><DialogDescription
                        >Original counts and recounts are retained. No edit or
                        delete.</DialogDescription
                    ></DialogHeader
                >
                <article
                    v-for="entry in history?.history"
                    :key="entry.id"
                    class="space-y-1 border-t py-2"
                >
                    <p>
                        {{ entry.action }} · Staff {{ entry.actor_user_id }} ·
                        Version {{ entry.lock_version }}
                    </p>
                    <p
                        v-if="
                            entry.quantity !== null &&
                            entry.quantity !== undefined
                        "
                    >
                        Quantity {{ entry.quantity }}
                    </p>
                    <p>{{ states[entry.state] }}</p>
                    <p v-if="entry.movement_id">
                        Movement {{ entry.movement_id }}
                    </p>
                </article>
                <button
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                    @click="history = null"
                >
                    Close history
                </button></DialogContent
            ></Dialog
        >
    </main>
</template>
