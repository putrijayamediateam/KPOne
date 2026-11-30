<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

// Clean Look money homes (Finance Officer, Branch Manager, Account Assistant): the demo's tile rows and lists, drawn from blocks the page
// already carries, each read behind its own permission. A block the server did not send is not drawn. Nothing is decided or changed here.
export type MoneyHome = { layout: string; branchName: string };

type Finance = {
    month: string;
    money: {
        salesToday: { text: string; href: string };
        salesMonth: { text: string; href: string };
        panelOwed: { text: string; over90: string | null; href: string };
        daysToApprove: { count: number; href: string };
    };
    branches: Array<{
        name: string;
        todayText: string;
        monthText: string;
        percent: number | null;
        targetText: string | null;
    }>;
    target: {
        targetText: string;
        achievedText: string;
        percent: number;
        branches: number;
    } | null;
    payLater: {
        overdueCount: number;
        overdueText: string;
        href: string;
    } | null;
    links: Array<{ title: string; href: string }>;
} | null;
type BranchToday = {
    branchName: string;
    patientsToday: { today: number; lastWeek: number; href: string } | null;
    averageWait: { minutes: number | null; samples: number } | null;
    cashYesterday: { status: string; text: string; href: string } | null;
} | null;
type Clinic = {
    scope: string;
    totals: {
        waiting: number;
        withDoctor: number;
        averageWait: number | null;
        staffOnShift: number | null;
    };
    queueHref: string | null;
} | null;
type Money = {
    cash: {
        month: string;
        text: string;
        direction: string;
        days: number;
        href: string;
    } | null;
    reorder: { count: number; href: string } | null;
    expiring: { count: number; windowDays: number; href: string } | null;
} | null;
type Panel = {
    figures: {
        rows: Array<{
            key: string;
            label: string;
            text: string;
            over90: string | null;
            href: string;
        }>;
        href: string;
    } | null;
} | null;
type Bills = { branchName: string; waiting: number; href: string } | null;
type Store = {
    requests: { count: number; href: string } | null;
    orders: { count: number; href: string } | null;
} | null;

const props = defineProps<{
    home: MoneyHome;
    financeHome: Finance;
    branchToday: BranchToday;
    clinicHome: Clinic;
    branchMoney: Money;
    panelHome: Panel;
    billsHome: Bills;
    storeHome: Store;
}>();

type Tile = {
    key: string;
    label: string;
    value: string;
    sub: string;
    href: string | null;
    warn: boolean;
};

const moneyTiles = computed<Tile[]>(() => {
    const f = props.financeHome;

    if (!f) {
        return [];
    }

    return [
        {
            key: 'today',
            label: 'Sales today',
            value: f.money.salesToday.text,
            sub: 'finalised invoices',
            href: f.money.salesToday.href,
            warn: false,
        },
        {
            key: 'month',
            label: `Sales ${f.month}`,
            value: f.money.salesMonth.text,
            sub: 'this month so far',
            href: f.money.salesMonth.href,
            warn: false,
        },
        {
            key: 'panel',
            label: 'Panel outstanding',
            value: f.money.panelOwed.text,
            sub: f.money.panelOwed.over90
                ? `${f.money.panelOwed.over90} over 90 days`
                : 'none over 90 days',
            href: f.money.panelOwed.href,
            warn: !!f.money.panelOwed.over90,
        },
        {
            key: 'approve',
            label: 'Days to approve',
            value: String(f.money.daysToApprove.count),
            sub: 'cash closings waiting',
            href: f.money.daysToApprove.href,
            warn: f.money.daysToApprove.count > 0,
        },
    ];
});

const todayTiles = computed<Tile[]>(() => {
    const t: Tile[] = [];
    const b = props.branchToday;
    const c = props.clinicHome;

    if (b?.patientsToday) {
        t.push({
            key: 'visits',
            label: 'Visits today',
            value: String(b.patientsToday.today),
            sub: `${b.patientsToday.lastWeek} at this time last week`,
            href: b.patientsToday.href,
            warn: false,
        });
    }

    if (c) {
        t.push({
            key: 'waiting',
            label: 'Waiting now',
            value: String(c.totals.waiting),
            sub: `${c.totals.withDoctor} with a doctor`,
            href: c.queueHref,
            warn: false,
        });
    }

    const wait = c?.totals.averageWait ?? b?.averageWait?.minutes ?? null;

    if (c || b?.averageWait) {
        t.push({
            key: 'wait',
            label: 'Average wait',
            value: wait === null ? '—' : `${wait} min`,
            sub: 'registration to Call In',
            href: null,
            warn: false,
        });
    }

    if (b?.cashYesterday) {
        t.push({
            key: 'cash',
            label: "Yesterday's cash closing",
            value: b.cashYesterday.text,
            sub: 'cash closing',
            href: b.cashYesterday.href,
            warn: b.cashYesterday.status === 'open',
        });
    }

    return t;
});

const stockTiles = computed<Tile[]>(() => {
    const m = props.branchMoney;
    const t: Tile[] = [];

    if (m?.cash) {
        t.push({
            key: 'cashdiff',
            label: `Cash differences ${m.cash.month}`,
            value: m.cash.text,
            sub: `${m.cash.days} ${m.cash.days === 1 ? 'day' : 'days'} with a difference`,
            href: m.cash.href,
            warn: m.cash.direction !== 'none',
        });
    }

    if (m?.reorder) {
        t.push({
            key: 'reorder',
            label: 'Items below reorder level',
            value: String(m.reorder.count),
            sub: 'dispensary and store',
            href: m.reorder.href,
            warn: false,
        });
    }

    if (m?.expiring) {
        t.push({
            key: 'expiring',
            label: `Batches expiring within ${m.expiring.windowDays} days`,
            value: String(m.expiring.count),
            sub: 'quantities only, no cost',
            href: m.expiring.href,
            warn: false,
        });
    }

    if (props.billsHome) {
        t.push({
            key: 'bills',
            label: 'Supplier bills waiting',
            value: String(props.billsHome.waiting),
            sub: 'to record or approve',
            href: props.billsHome.href,
            warn: false,
        });
    }

    if (props.storeHome?.orders) {
        t.push({
            key: 'orders',
            label: 'Purchase orders waiting',
            value: String(props.storeHome.orders.count),
            sub: 'for the Director',
            href: props.storeHome.orders.href,
            warn: false,
        });
    }

    if (props.storeHome?.requests) {
        t.push({
            key: 'requests',
            label: 'Stock requests to prepare',
            value: String(props.storeHome.requests.count),
            sub: 'from the branches',
            href: props.storeHome.requests.href,
            warn: false,
        });
    }

    return t;
});

const panelRows = computed(() => props.panelHome?.figures?.rows ?? []);
</script>

<template>
    <div class="mcards" data-test="money-cards">
        <section
            v-if="moneyTiles.length"
            class="space-card mcards-full shadow-card"
            aria-labelledby="mc-money"
            data-test="money-today"
        >
            <div class="mcards-head">
                <h2 id="mc-money">Money</h2>
                <span class="space-muted"
                    >{{ financeHome?.month }} · all branches · receipt
                    date</span
                >
            </div>
            <ul class="mcards-tiles">
                <li v-for="t in moneyTiles" :key="t.key">
                    <Link
                        :href="t.href ?? '#'"
                        class="mcards-tile"
                        :class="{ 'is-warn': t.warn }"
                    >
                        <span class="space-muted">{{ t.label }}</span>
                        <strong>{{ t.value }}</strong>
                        <span class="space-muted">{{ t.sub }}</span>
                    </Link>
                </li>
            </ul>
        </section>

        <section
            v-if="todayTiles.length"
            class="space-card mcards-full shadow-card"
            aria-labelledby="mc-today"
            data-test="money-branch-today"
        >
            <div class="mcards-head">
                <h2 id="mc-today">{{ branchToday?.branchName }} today</h2>
                <span class="space-muted"
                    ><span class="mcards-live" aria-hidden="true"></span>Live ·
                    from the Registration and Queue boards</span
                >
            </div>
            <ul class="mcards-tiles">
                <li v-for="t in todayTiles" :key="t.key">
                    <component
                        :is="t.href ? Link : 'div'"
                        :href="t.href ?? undefined"
                        class="mcards-tile"
                        :class="{ 'is-warn': t.warn }"
                    >
                        <span class="space-muted">{{ t.label }}</span>
                        <strong>{{ t.value }}</strong>
                        <span class="space-muted">{{ t.sub }}</span>
                    </component>
                </li>
            </ul>
        </section>

        <div class="mcards-left">
            <section
                v-if="financeHome && financeHome.branches.length"
                class="space-card shadow-card"
                aria-labelledby="mc-branches"
                data-test="money-branches"
            >
                <div class="mcards-head">
                    <h2 id="mc-branches">Branch money and targets</h2>
                    <span class="space-muted"
                        >All branches · {{ financeHome.month }}</span
                    >
                </div>
                <ul class="mcards-list">
                    <li
                        v-for="b in financeHome.branches"
                        :key="b.name"
                        class="mcards-branch"
                    >
                        <div class="mcards-between">
                            <strong>{{ b.name }}</strong>
                            <span class="space-muted"
                                >Today {{ b.todayText }} · month
                                {{ b.monthText }}</span
                            >
                        </div>
                        <div aria-hidden="true" class="mcards-bar">
                            <span
                                class="mcards-bar-fill"
                                :style="{
                                    width: Math.min(100, b.percent ?? 0) + '%',
                                }"
                            ></span>
                        </div>
                        <span class="space-muted">{{
                            b.percent === null
                                ? 'No target set'
                                : `${b.percent}% of ${b.targetText}`
                        }}</span>
                    </li>
                </ul>
                <p v-if="financeHome.target" class="space-muted mcards-note">
                    Clinic: {{ financeHome.target.achievedText }} of
                    {{ financeHome.target.targetText }} ({{
                        financeHome.target.percent
                    }}%)
                </p>
            </section>
            <section
                v-if="panelRows.length"
                class="space-card shadow-card"
                aria-labelledby="mc-panel"
                data-test="money-panel"
            >
                <div class="mcards-head">
                    <h2 id="mc-panel">Panel outstanding</h2>
                    <Link
                        v-if="panelHome?.figures?.href"
                        :href="panelHome.figures.href"
                        class="mcards-a"
                        >Panel summary →</Link
                    >
                </div>
                <ul class="mcards-list">
                    <li v-for="r in panelRows" :key="r.key">
                        <Link :href="r.href" class="mcards-line">
                            <span>{{ r.label }}</span>
                            <strong>{{ r.text }}</strong>
                            <span v-if="r.over90" class="mcards-warn"
                                >{{ r.over90 }} over 90 days</span
                            >
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
        <div class="mcards-right">
            <section
                v-if="stockTiles.length"
                class="space-card shadow-card"
                aria-labelledby="mc-stock"
                data-test="money-stock"
            >
                <h2 id="mc-stock">Branch money and stock</h2>
                <ul class="mcards-list">
                    <li v-for="t in stockTiles" :key="t.key">
                        <Link
                            :href="t.href ?? '#'"
                            class="mcards-tile"
                            :class="{ 'is-warn': t.warn }"
                        >
                            <span class="space-muted">{{ t.label }}</span>
                            <strong class="mcards-v20">{{ t.value }}</strong>
                            <span class="space-muted">{{ t.sub }}</span>
                        </Link>
                    </li>
                </ul>
            </section>
            <section
                v-if="financeHome && financeHome.links.length"
                class="space-card shadow-card"
                aria-labelledby="mc-go"
                data-test="money-go"
            >
                <h2 id="mc-go">Go to</h2>
                <ul class="mcards-list">
                    <li v-if="financeHome.payLater">
                        <Link
                            :href="financeHome.payLater.href"
                            class="mcards-line"
                        >
                            <span>Pay later still owed</span>
                            <strong>{{
                                financeHome.payLater.overdueText
                            }}</strong>
                        </Link>
                    </li>
                    <li v-for="l in financeHome.links" :key="l.href + l.title">
                        <Link :href="l.href" class="mcards-line">
                            <span>{{ l.title }}</span>
                            <span aria-hidden="true">→</span>
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>

<style>
.space-shell[data-classic-frame] .space-main.is-day > .mcards {
    grid-column: 1 / -1;
}
.mcards {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
    align-items: start;
}
@media (min-width: 1100px) {
    .mcards {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .space-shell[data-classic-frame] .space-main.is-day .mcards .mcards-full {
        grid-column: 1 / -1;
    }
    .space-shell[data-classic-frame] .space-main.is-day .mcards .mcards-left {
        grid-column: span 2;
    }
}
.mcards-left,
.mcards-right {
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-width: 0;
}
.mcards h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
}
.mcards-head {
    display: flex;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
}
.mcards-live {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--success);
    margin-right: 6px;
    vertical-align: 1px;
}
.mcards-tiles {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 10px;
    grid-template-columns: repeat(4, minmax(0, 1fr));
}
@media (max-width: 900px) {
    .mcards-tiles {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
.mcards-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.mcards-tile {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
    padding: 14px 16px;
    border-radius: 14px;
    background: var(--card-quiet, var(--muted));
    color: inherit;
    text-decoration: none;
}
.mcards-tile strong {
    font-size: clamp(22px, 6vw, 30px);
    font-weight: 700;
    letter-spacing: -0.03em;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.mcards-tile strong.mcards-v20 {
    font-size: 20px;
    letter-spacing: -0.02em;
}
.mcards-tile.is-warn {
    background: var(--warning-wash);
}
.mcards-branch {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 12px 14px;
    border-radius: 14px;
    background: var(--card-quiet, var(--muted));
}
.mcards-between {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
}
.mcards-bar {
    height: 6px;
    border-radius: 980px;
    background: var(--muted);
    overflow: hidden;
}
.mcards-bar-fill {
    display: block;
    height: 100%;
    border-radius: 980px;
    background: var(--accent-blue, #007aff);
}
.mcards-note {
    margin: 0;
    font-size: 12px;
}
.mcards-line {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    min-height: 44px;
    padding: 8px 12px;
    border-radius: 12px;
    background: var(--card-quiet, var(--muted));
    color: inherit;
    text-decoration: none;
}
.mcards-line strong {
    font-variant-numeric: tabular-nums;
}
.mcards-warn {
    flex-basis: 100%;
    font-size: 12px;
    font-weight: 600;
    color: var(--warning);
}
.mcards-a {
    font-size: 12.5px;
    font-weight: 600;
    color: inherit;
    text-decoration: none;
}
@media (max-width: 520px) {
    .mcards .mcards-tiles {
        grid-template-columns: minmax(0, 1fr);
    }
}
/* On a phone the approvals are a money role's main job: they come directly under the hero, ahead of the shared "order: 2" cards. */
@media (max-width: 899px) {
    .space-shell[data-classic-frame]
        .space-main.is-day
        > .space-card.day-desk-first.day-desk-first.day-desk-first {
        order: 0;
    }
}
</style>
