<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import RadarChart from '@/components/insights/charts/RadarChart.vue';
import CountNotes from '@/components/insights/CountNotes.vue';
import InsightsTabs from '@/components/insights/InsightsTabs.vue';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { OperationalTable } from '@/components/ui/table';
import { openRow } from '@/composables/useRowLink';
import { myrNoBreak } from '@/types/billing';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Business Analysis', href: '/insights/today' },
            { title: 'Overview', href: '/insights/overview' },
        ],
    },
});

// BIL-31: the Management Overview (owner item 32, P8, answers all A). The server works out every figure;
// counts and amounts only, for every active branch. No red or green anywhere.

type Progress = {
    targetSen: number | null;
    achievedSen: number;
    balanceSen: number | null;
    overSen: number | null;
    neededPerDaySen: number | null;
    daysLeft: number | null;
    percent: number | null;
    reached: boolean;
};
type BranchRow = {
    branchId: number;
    branch: string;
    code: string;
    sales: {
        todaySoFarSen: number;
        monthToYesterdaySen: number | null;
        lastMonthSameDaysSen: number | null;
        lastMonthFrom: string | null;
        lastMonthTo: string | null;
    };
    target: Progress;
    panel: {
        awaitingDecisionSen: number;
        awaitingDecisionOver90Sen: number;
        acceptedOutstandingSen: number;
        acceptedOutstandingOver90Sen: number;
        unclaimedSen: number;
        unclaimedOver90Sen: number;
    };
    yesterdayClose: string;
    waiting: Record<string, number>;
};

const props = defineProps<{
    canOverview?: boolean;
    overview: {
        month: string;
        branches: BranchRow[];
        organisationWaiting: Record<string, number>;
        canSetTargets: boolean;
    };
}>();

// Reports idea 5 (owner, 28 Dec 2026): one dashboard. Pressing a branch narrows every figure on the page to it; the
// radar always compares all of them. Organisation-wide decisions belong to no branch, so they show under All branches.
const chosen = ref<number | null>(null);
const branches = computed(() =>
    chosen.value === null
        ? props.overview.branches
        : props.overview.branches.filter(
              (row) => row.branchId === chosen.value,
          ),
);
const pills = computed(() => [
    { id: null, name: 'All branches' },
    ...props.overview.branches.map((row) => ({
        id: row.branchId,
        name: row.branch,
    })),
]);

const monthTitle = computed(() =>
    new Date(`${props.overview.month}-01T00:00:00`).toLocaleDateString(
        'en-MY',
        { month: 'long', year: 'numeric' },
    ),
);
// The eyebrow names the month only when there is one (no "Insights · Invalid Date").
const eyebrow = computed(() => {
    const date = new Date(`${props.overview.month}-01T00:00:00`);

    return Number.isNaN(date.getTime())
        ? 'Insights'
        : `Insights · ${monthTitle.value}`;
});

const shortDate = (date: string) =>
    new Date(`${date}T00:00:00`).toLocaleDateString('en-MY', {
        day: 'numeric',
        month: 'short',
    });
const signed = (sen: number) =>
    sen > 0 ? `+${myrNoBreak(sen)}` : myrNoBreak(sen);

const closeLabels: Record<string, string> = {
    approved: 'Approved and locked',
    waiting: 'Waiting for approval',
    returned: 'Returned for recount',
    not_counted: 'Not counted',
    before_start: 'Before the start date',
    open: 'Open',
};

// Daniel: every waiting row says its unit, so "3" reads as three days waiting.
const unit = (kind: string, count: number) =>
    kind === 'cash_close'
        ? `${count} ${count === 1 ? 'day' : 'days'} waiting`
        : `${count} waiting`;

// Neutral dot for "never due", amber for a close that needs work; no red.
// QA polish (handover, 1 Dec): a colour per state; the word beside the dot always says it, never colour alone.
const closeTone: Record<string, string> = {
    approved: 'bg-success',
    open: 'bg-info',
    before_start: 'bg-muted-foreground/40',
    waiting: 'bg-warning',
    returned: 'bg-destructive',
    not_counted: 'bg-destructive',
};

const panelTotal = computed(() =>
    branches.value.reduce(
        (total, row) => ({
            awaitingDecisionSen:
                total.awaitingDecisionSen + row.panel.awaitingDecisionSen,
            awaitingDecisionOver90Sen:
                total.awaitingDecisionOver90Sen +
                row.panel.awaitingDecisionOver90Sen,
            acceptedOutstandingSen:
                total.acceptedOutstandingSen + row.panel.acceptedOutstandingSen,
            acceptedOutstandingOver90Sen:
                total.acceptedOutstandingOver90Sen +
                row.panel.acceptedOutstandingOver90Sen,
            unclaimedSen: total.unclaimedSen + row.panel.unclaimedSen,
            unclaimedOver90Sen:
                total.unclaimedOver90Sen + row.panel.unclaimedOver90Sen,
        }),
        {
            awaitingDecisionSen: 0,
            awaitingDecisionOver90Sen: 0,
            acceptedOutstandingSen: 0,
            acceptedOutstandingOver90Sen: 0,
            unclaimedSen: 0,
            unclaimedOver90Sen: 0,
        },
    ),
);
const panelColumns = [
    {
        label: 'Awaiting decision',
        key: 'awaitingDecisionSen',
        over: 'awaitingDecisionOver90Sen',
    },
    {
        label: 'Accepted not paid',
        key: 'acceptedOutstandingSen',
        over: 'acceptedOutstandingOver90Sen',
    },
    {
        label: 'Not yet claimed',
        key: 'unclaimedSen',
        over: 'unclaimedOver90Sen',
    },
] as const;

const kindLabels: Record<string, { label: string; href: string }> = {
    cash_close: { label: 'Daily cash close', href: '/cash-closings' },
    refund: { label: 'Refunds', href: '/financial-work' },
    panel_or_pay_later: {
        label: 'Panel or pay later shares',
        href: '/financial-work',
    },
    panel_claim_adjustment: {
        label: 'Panel claim adjustments',
        href: '/panel-claims',
    },
    supplier_invoice: {
        label: 'Supplier invoices',
        href: '/inventory/supplier-invoices',
    },
    purchase_order: { label: 'Purchase orders', href: '/inventory' },
    panel_price_change: {
        label: 'Panel price changes',
        href: '/panel-price-changes',
    },
};

const waitingLines = computed(() => {
    const lines: {
        key: string;
        kind: string;
        label: string;
        where: string;
        count: number;
        href: string;
    }[] = [];

    for (const branch of branches.value) {
        for (const [kind, count] of Object.entries(branch.waiting)) {
            if (count > 0 && kindLabels[kind]) {
                lines.push({
                    key: `${kind}-${branch.branchId}`,
                    kind,
                    label: kindLabels[kind].label,
                    where: branch.branch,
                    count,
                    href: kindLabels[kind].href,
                });
            }
        }
    }

    for (const [kind, count] of Object.entries(
        chosen.value === null ? props.overview.organisationWaiting : {},
    )) {
        if (count > 0 && kindLabels[kind]) {
            lines.push({
                key: kind,
                kind,
                label: kindLabels[kind].label,
                where: 'All branches',
                count,
                href: kindLabels[kind].href,
            });
        }
    }

    return lines;
});

const totals = computed(() => {
    const rows = branches.value;
    const sum = (pick: (row: BranchRow) => number | null) =>
        rows.some((row) => pick(row) === null)
            ? null
            : rows.reduce((total, row) => total + (pick(row) ?? 0), 0);

    return {
        today: sum((row) => row.sales.todaySoFarSen),
        monthToYesterday: sum((row) => row.sales.monthToYesterdaySen),
        lastMonth: sum((row) => row.sales.lastMonthSameDaysSen),
    };
});
const firstRow = computed(() => props.overview.branches[0]);

// Page review (owner pick, 9 Dec 2026): the branches side by side. Each measure is drawn from 0 to 100 so they fit
// one shape: money measures against the biggest branch, the target as its own percent (stopping at 100). The words
// beside it give the real amounts; nothing is recalculated.
const panelOwed = (row: BranchRow) =>
    row.panel.awaitingDecisionSen +
    row.panel.acceptedOutstandingSen +
    row.panel.unclaimedSen;
const radar = computed(() => {
    const rows = props.overview.branches;
    const largest = (pick: (row: BranchRow) => number | null) =>
        Math.max(1, ...rows.map((row) => pick(row) ?? 0));
    const scale = (value: number | null, top: number) =>
        Math.round(((value ?? 0) / top) * 100);
    const tops = {
        today: largest((row) => row.sales.todaySoFarSen),
        month: largest((row) => row.sales.monthToYesterdaySen),
        lastMonth: largest((row) => row.sales.lastMonthSameDaysSen),
        panel: largest(panelOwed),
    };

    return {
        axes: [
            'Today so far',
            'Month to yesterday',
            'Last month, same days',
            'Target reached',
            'Panel money owed',
        ],
        series: rows.map((row) => ({
            name: row.branch,
            values: [
                scale(row.sales.todaySoFarSen, tops.today),
                scale(row.sales.monthToYesterdaySen, tops.month),
                scale(row.sales.lastMonthSameDaysSen, tops.lastMonth),
                Math.min(100, row.target.percent ?? 0),
                scale(panelOwed(row), tops.panel),
            ],
            detail: `${row.branch}: today ${myrNoBreak(row.sales.todaySoFarSen)}, month to yesterday ${row.sales.monthToYesterdaySen === null ? 'none' : myrNoBreak(row.sales.monthToYesterdaySen)}, target ${row.target.percent === null ? 'not set' : `${row.target.percent}%`}, Panel money owed ${myrNoBreak(panelOwed(row))}.`,
        })),
    };
});

const target = computed(() => {
    const rows = branches.value.filter((row) => row.target.targetSen !== null);
    const goal = rows.reduce((sum, row) => sum + row.target.targetSen!, 0);
    const achieved = rows.reduce((sum, row) => sum + row.target.achievedSen, 0);

    return {
        goal,
        percent: goal ? Math.floor((Math.max(0, achieved) / goal) * 100) : null,
    };
});
const owed = computed(() =>
    branches.value.reduce((sum, row) => sum + panelOwed(row), 0),
);
const owedOver90 = computed(
    () =>
        panelTotal.value.awaitingDecisionOver90Sen +
        panelTotal.value.acceptedOutstandingOver90Sen +
        panelTotal.value.unclaimedOver90Sen,
);
const waitingCount = computed(() =>
    waitingLines.value.reduce((sum, line) => sum + line.count, 0),
);
const amount = (sen: number | null) => (sen === null ? '—' : myrNoBreak(sen));
const difference = (now: number | null, last: number | null) =>
    now === null || last === null ? '—' : signed(now - last);
const versusLastMonth = computed(() => {
    const { monthToYesterday: now, lastMonth: last } = totals.value;

    if (now === null) {
        return 'No full day yet this month';
    }

    if (!last) {
        return 'Nothing to compare last month';
    }

    const percent = Math.round(((now - last) / last) * 1000) / 10;

    return `${percent > 0 ? '+' : ''}${percent}% on the same days last month`;
});
const tiles = computed(() => [
    {
        label: 'Today so far',
        value: amount(totals.value.today),
        note: 'Net sales',
    },
    {
        label: 'Month to yesterday',
        value: amount(totals.value.monthToYesterday),
        note: versusLastMonth.value,
    },
    {
        label: 'Target this month',
        value:
            target.value.percent === null
                ? 'No target'
                : `${target.value.percent}%`,
        percent: target.value.percent,
    },
    {
        label: 'Panel money owed',
        value: myrNoBreak(owed.value),
        note: `${myrNoBreak(owedOver90.value)} over 90 days`,
    },
]);
const notes = computed(() => {
    const sales = firstRow.value?.sales;

    return [
        {
            label: 'Sales',
            text: sales?.lastMonthFrom
                ? `Net sales. The comparison uses whole days: this month to yesterday, against ${shortDate(sales.lastMonthFrom)} – ${shortDate(sales.lastMonthTo ?? sales.lastMonthFrom)}. Today is shown on its own.`
                : 'Net sales. No full day yet this month. Today is shown on its own.',
        },
        {
            label: 'Waiting for a decision',
            text: 'Everything waiting, including what you recorded yourself. The Approvals inbox shows only what you may decide.',
        },
        {
            label: 'Panel money owed',
            text: 'All Panel bills to date. The Panel summary report covers at most 31 days.',
        },
        {
            label: 'Branches side by side',
            text: 'The outer edge is the biggest branch for each amount, and 100% for the target. Point at a branch to bring it forward.',
        },
        { text: 'Totals only. No patient list or patient-level ranking.' },
    ];
});
</script>

<template>
    <Head title="Business Analysis · Overview" />
    <main
        class="flex min-w-0 flex-1 flex-col gap-5 px-4 pt-6 pb-5 md:px-6 lg:px-8"
    >
        <PageHeader
            :eyebrow="eyebrow"
            title="Management Overview"
            description="Every branch, as it stands now. Press a branch to see it alone."
        />

        <InsightsTabs />

        <section
            class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
            aria-label="Main figures"
            data-testid="overview-figures"
        >
            <div
                v-if="overview.branches.length > 1"
                class="mb-3 flex w-fit max-w-full [scrollbar-width:none] gap-0.5 overflow-x-auto rounded-full bg-card/60 p-[3px]"
                role="group"
                aria-label="Branch"
            >
                <SlidingPill />
                <button
                    v-for="pill in pills"
                    :key="pill.name"
                    type="button"
                    :aria-pressed="chosen === pill.id"
                    class="inline-flex shrink-0 cursor-pointer items-center rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11 lg:min-h-8"
                    :class="
                        chosen === pill.id
                            ? 'bg-card text-foreground shadow-card'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="chosen = pill.id"
                >
                    {{ pill.name }}
                </button>
            </div>
            <dl class="grid grid-cols-2 gap-2 xl:grid-cols-4">
                <div
                    v-for="tile in tiles"
                    :key="tile.label"
                    class="min-w-0 rounded-xl bg-card/70 px-4 py-3 max-sm:px-3"
                >
                    <dt class="text-xs text-muted-foreground">
                        {{ tile.label }}
                    </dt>
                    <dd
                        class="mt-0.5 text-xl font-semibold tracking-tight tabular-nums max-sm:text-base"
                    >
                        {{ tile.value }}
                    </dd>
                    <dd v-if="tile.note" class="text-xs text-muted-foreground">
                        {{ tile.note }}
                    </dd>
                    <dd
                        v-else-if="tile.percent !== null"
                        class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-card"
                        aria-hidden="true"
                    >
                        <span
                            class="block h-full rounded-full bg-primary"
                            :style="{
                                width: `${Math.min(100, tile.percent ?? 0)}%`,
                            }"
                        />
                    </dd>
                </div>
            </dl>
        </section>

        <section
            class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
            aria-labelledby="overview-sales"
            data-testid="overview-sales"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="overview-sales" class="font-semibold">
                    Sales and targets this month
                </h2>
                <span class="flex gap-2">
                    <a href="/insights/sales" class="view-link"
                        >Sales<ChevronRight class="size-3.5" aria-hidden="true"
                    /></a>
                    <a
                        v-if="overview.canSetTargets"
                        href="/sales-targets"
                        class="view-link"
                        data-testid="overview-view-targets"
                        >Sales targets<ChevronRight
                            class="size-3.5"
                            aria-hidden="true"
                    /></a>
                </span>
            </div>
            <OperationalTable
                label="Sales and targets this month"
                :columns="6"
                fit
                class="mt-2 rounded-none border-0 tabular-nums shadow-none [&_thead]:bg-transparent"
                min-width="820px"
            >
                <template #head>
                    <tr class="text-xs text-muted-foreground">
                        <th class="py-2 text-left font-medium">Branch</th>
                        <th class="py-2 pl-4 text-right font-medium">
                            Today so far
                        </th>
                        <th class="py-2 pl-4 text-right font-medium">
                            Month to yesterday
                        </th>
                        <th class="py-2 pl-4 text-right font-medium">
                            Same days last month
                        </th>
                        <th class="py-2 pl-4 text-right font-medium">
                            Difference
                        </th>
                        <th class="w-[34%] py-2 pl-8 text-left font-medium">
                            Target
                        </th>
                    </tr>
                </template>
                <template #body>
                    <tr
                        v-for="row in branches"
                        :key="row.branchId"
                        :class="
                            overview.canSetTargets
                                ? 'cursor-pointer hover:bg-muted/40'
                                : ''
                        "
                        :data-testid="`overview-sales-${row.code}`"
                        @click="
                            openRow(
                                $event,
                                overview.canSetTargets
                                    ? '/sales-targets'
                                    : null,
                            )
                        "
                    >
                        <th
                            scope="row"
                            class="py-3 text-left font-medium whitespace-nowrap"
                        >
                            <a
                                v-if="overview.canSetTargets"
                                href="/sales-targets"
                                class="hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >{{ row.branch }}</a
                            >
                            <template v-else>{{ row.branch }}</template>
                        </th>
                        <td class="py-3 pl-4 text-right whitespace-nowrap">
                            {{ amount(row.sales.todaySoFarSen) }}
                        </td>
                        <td class="py-3 pl-4 text-right whitespace-nowrap">
                            {{ amount(row.sales.monthToYesterdaySen) }}
                        </td>
                        <td class="py-3 pl-4 text-right whitespace-nowrap">
                            {{ amount(row.sales.lastMonthSameDaysSen) }}
                        </td>
                        <td class="py-3 pl-4 text-right whitespace-nowrap">
                            {{
                                difference(
                                    row.sales.monthToYesterdaySen,
                                    row.sales.lastMonthSameDaysSen,
                                )
                            }}
                        </td>
                        <td class="py-2.5 pl-8">
                            <span
                                v-if="row.target.targetSen !== null"
                                class="block w-full"
                            >
                                <span
                                    class="flex flex-wrap items-baseline justify-between gap-x-3"
                                >
                                    <span class="whitespace-nowrap"
                                        ><strong class="font-semibold"
                                            >{{
                                                row.target.percent ?? 0
                                            }}%</strong
                                        >
                                        of
                                        {{
                                            myrNoBreak(row.target.targetSen)
                                        }}</span
                                    >
                                    <span
                                        class="text-xs whitespace-nowrap text-muted-foreground"
                                        >{{
                                            myrNoBreak(row.target.achievedSen)
                                        }}
                                        so far</span
                                    >
                                </span>
                                <span
                                    class="mt-1 block h-1.5 overflow-hidden rounded-full bg-muted"
                                    aria-hidden="true"
                                    ><span
                                        class="block h-full rounded-full bg-primary"
                                        :style="{
                                            width: `${Math.min(100, row.target.percent ?? 0)}%`,
                                        }"
                                /></span>
                                <span
                                    v-if="
                                        row.target.reached ||
                                        row.target.neededPerDaySen !== null
                                    "
                                    class="mt-1 block text-left text-xs text-muted-foreground"
                                    >{{
                                        row.target.reached
                                            ? `Target reached, ${myrNoBreak(row.target.overSen ?? 0)} over`
                                            : `${myrNoBreak(row.target.neededPerDaySen ?? 0)} a day · ${row.target.daysLeft} ${row.target.daysLeft === 1 ? 'day' : 'days'} left`
                                    }}</span
                                >
                            </span>
                            <span
                                v-else
                                class="flex items-center justify-between gap-3 text-muted-foreground"
                                ><span
                                    >No target ·
                                    {{ myrNoBreak(row.target.achievedSen) }} so
                                    far</span
                                ><a
                                    v-if="overview.canSetTargets"
                                    href="/sales-targets"
                                    class="view-link text-foreground"
                                    :data-testid="`overview-set-target-${row.code}`"
                                    >Set target</a
                                ></span
                            >
                        </td>
                    </tr>
                    <tr v-if="branches.length > 1" class="font-semibold">
                        <th scope="row" class="py-3 text-left">Total</th>
                        <td class="py-3 pl-4 text-right whitespace-nowrap">
                            {{ amount(totals.today) }}
                        </td>
                        <td class="py-3 pl-4 text-right whitespace-nowrap">
                            {{ amount(totals.monthToYesterday) }}
                        </td>
                        <td class="py-3 pl-4 text-right whitespace-nowrap">
                            {{ amount(totals.lastMonth) }}
                        </td>
                        <td class="py-3 pl-4 text-right whitespace-nowrap">
                            {{
                                difference(
                                    totals.monthToYesterday,
                                    totals.lastMonth,
                                )
                            }}
                        </td>
                        <td v-if="target.percent !== null" class="py-3 pl-8">
                            {{ target.percent }}% of
                            {{ myrNoBreak(target.goal) }}
                        </td>
                    </tr>
                </template>
            </OperationalTable>
        </section>

        <div
            class="grid items-stretch gap-5"
            :class="overview.branches.length > 1 ? 'xl:grid-cols-2' : ''"
        >
            <section
                class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                aria-labelledby="overview-waiting"
                data-testid="overview-waiting"
            >
                <div class="flex items-center justify-between gap-2">
                    <h2 id="overview-waiting" class="font-semibold">
                        Waiting for a decision
                    </h2>
                    <span class="text-sm text-muted-foreground"
                        >{{ waitingCount }} in all</span
                    >
                </div>
                <ul
                    v-if="waitingLines.length"
                    class="mt-2 max-h-[340px] divide-y overflow-y-auto pr-1"
                    tabindex="0"
                    aria-labelledby="overview-waiting"
                >
                    <li v-for="line in waitingLines" :key="line.key">
                        <a
                            :href="line.href"
                            class="flex min-h-10 items-center justify-between gap-3 rounded-md px-1 text-sm hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset max-lg:min-h-11"
                            :data-testid="`overview-waiting-${line.key}`"
                        >
                            <span class="min-w-0"
                                >{{ line.label }}
                                <span class="text-muted-foreground"
                                    >· {{ line.where }}</span
                                ></span
                            >
                            <span
                                class="flex shrink-0 items-center gap-1 font-medium tabular-nums"
                                >{{ unit(line.kind, line.count)
                                }}<ChevronRight
                                    class="size-4 text-muted-foreground"
                                    aria-hidden="true"
                            /></span>
                        </a>
                    </li>
                </ul>
                <p
                    v-else
                    class="mt-3 text-sm text-muted-foreground"
                    data-testid="overview-nothing-waiting"
                >
                    Nothing is waiting.
                </p>
            </section>

            <section
                v-if="overview.branches.length > 1"
                class="flex min-w-0 flex-col rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
                aria-labelledby="overview-radar"
                data-testid="overview-radar"
            >
                <h2 id="overview-radar" class="font-semibold">
                    Branches side by side
                </h2>
                <div class="my-auto">
                    <RadarChart
                        label="Branches side by side"
                        :axes="radar.axes"
                        :series="radar.series"
                    />
                </div>
            </section>
        </div>

        <section
            class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
            aria-labelledby="overview-panel"
            data-testid="overview-panel"
        >
            <div class="flex items-center justify-between gap-2">
                <h2 id="overview-panel" class="font-semibold">
                    Panel money owed and yesterday's close
                </h2>
                <a href="/panel-claims/follow-up" class="view-link"
                    >Follow-up<ChevronRight class="size-3.5" aria-hidden="true"
                /></a>
            </div>
            <OperationalTable
                label="Panel money owed and yesterday's close"
                :columns="panelColumns.length + 3"
                fit
                class="mt-2 rounded-none border-0 tabular-nums shadow-none [&_thead]:bg-transparent"
                min-width="760px"
            >
                <template #head>
                    <tr class="text-xs text-muted-foreground">
                        <th class="py-2 text-left font-medium">Branch</th>
                        <th
                            v-for="col in panelColumns"
                            :key="col.key"
                            class="py-2 pl-4 text-right font-medium"
                        >
                            {{ col.label }}
                        </th>
                        <th class="py-2 pl-4 text-right font-medium">
                            Total owed
                        </th>
                        <th class="py-2 pl-8 text-left font-medium">
                            Yesterday's daily close
                        </th>
                    </tr>
                </template>
                <template #body>
                    <tr
                        v-for="row in branches"
                        :key="row.branchId"
                        :data-testid="`overview-panel-${row.code}`"
                    >
                        <th scope="row" class="py-3 text-left font-medium">
                            {{ row.branch }}
                        </th>
                        <td
                            v-for="col in panelColumns"
                            :key="col.key"
                            class="py-3 pl-4 text-right whitespace-nowrap"
                        >
                            <span
                                >{{ myrNoBreak(row.panel[col.key])
                                }}<span
                                    v-if="row.panel[col.over] > 0"
                                    class="block text-xs text-muted-foreground"
                                    >{{ myrNoBreak(row.panel[col.over]) }} over
                                    90 days</span
                                ></span
                            >
                        </td>
                        <td
                            class="py-3 pl-4 text-right font-semibold whitespace-nowrap"
                        >
                            {{ myrNoBreak(panelOwed(row)) }}
                        </td>
                        <td class="py-3 pl-8 whitespace-nowrap">
                            <span
                                class="inline-flex items-center gap-1.5 text-muted-foreground"
                                :data-testid="`overview-close-${row.code}`"
                                ><span
                                    class="size-2 rounded-full"
                                    :class="
                                        closeTone[row.yesterdayClose] ??
                                        'bg-muted-foreground/40'
                                    "
                                    aria-hidden="true"
                                />{{
                                    closeLabels[row.yesterdayClose] ??
                                    row.yesterdayClose
                                }}</span
                            >
                        </td>
                    </tr>
                    <tr
                        v-if="branches.length > 1"
                        class="font-semibold"
                        data-testid="overview-panel-total"
                    >
                        <th scope="row" class="py-3 text-left">Total</th>
                        <td
                            v-for="col in panelColumns"
                            :key="col.key"
                            class="py-3 pl-4 text-right whitespace-nowrap"
                        >
                            <span
                                >{{ myrNoBreak(panelTotal[col.key])
                                }}<span
                                    v-if="panelTotal[col.over] > 0"
                                    class="block text-xs font-normal text-muted-foreground"
                                    >{{ myrNoBreak(panelTotal[col.over]) }} over
                                    90 days</span
                                ></span
                            >
                        </td>
                        <td class="py-3 pl-4 text-right whitespace-nowrap">
                            {{ myrNoBreak(owed) }}
                        </td>
                    </tr>
                </template>
            </OperationalTable>
        </section>

        <CountNotes :lines="notes" />
    </main>
</template>

<style scoped>
.view-link {
    display: inline-flex;
    min-height: 2.75rem;
    align-items: center;
    gap: 0.25rem;
    border-radius: 0.375rem;
    border: 1px solid var(--border);
    padding: 0 0.75rem;
    white-space: nowrap;
    font-size: 0.8125rem;
    font-weight: 500;
}
.view-link:hover {
    background: var(--muted);
}
.view-link:focus-visible {
    outline: 2px solid var(--ring);
    outline-offset: 2px;
}
@media (min-width: 1024px) {
    .view-link {
        min-height: 1.75rem;
        padding: 0 0.5rem;
    }
}
</style>
