<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

// Clean Look CA Supervisor home: the demo's layout (approvals ring, "<branch> today" tiles, Branch watch, branch money). Every figure is
// one the page already carries behind its own permission; a block the server did not send is simply not drawn.
export type SupervisorHome = { branchName: string };

type Desk = {
    total: number;
    sources: Array<{
        label: string;
        area: string;
        count: number;
        oldest: string | null;
        href: string;
    }>;
} | null;
type BranchToday = {
    branchName: string;
    patientsToday: {
        today: number;
        lastWeek: number;
        thisMonth: number;
        href: string;
    } | null;
    averageWait: { minutes: number | null; samples: number } | null;
    cashYesterday: { status: string; text: string; href: string } | null;
} | null;
type Watch = {
    staffOnShift: { count: number; href: string } | null;
    notReady: { count: number; href: string } | null;
} | null;
type Money = {
    cash: {
        month: string;
        text: string;
        direction: string;
        days: number;
        notCounted: number;
        href: string;
    } | null;
    reorder: { count: number; href: string } | null;
    expiring: { count: number; windowDays: number; href: string } | null;
} | null;

const props = defineProps<{
    home: SupervisorHome;
    desk: Desk;
    branchToday: BranchToday;
    branchWatch: Watch;
    branchMoney: Money;
}>();

const RC = 2 * Math.PI * 34;
const total = computed(() => props.desk?.total ?? 0);

const tiles = computed(() => {
    const t: Array<{
        key: string;
        label: string;
        value: string;
        sub: string;
        href: string | null;
        warn: boolean;
    }> = [];
    const b = props.branchToday;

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

    if (b?.averageWait) {
        t.push({
            key: 'wait',
            label: 'Average wait',
            value:
                b.averageWait.minutes === null
                    ? '—'
                    : `${b.averageWait.minutes} min`,
            sub: 'registration to Call In',
            href: null,
            warn: false,
        });
    }

    if (props.desk) {
        t.push({
            key: 'approval',
            label: 'Waiting for my approval',
            value: String(props.desk.total),
            sub: 'on your desk below',
            href: props.desk.sources[0]?.href ?? null,
            warn: props.desk.total > 0,
        });
    }

    if (b?.cashYesterday) {
        t.push({
            key: 'cash',
            label: "Yesterday's cash closing",
            value: b.cashYesterday.text,
            sub: 'cash closing',
            href: b.cashYesterday.href,
            warn: b.cashYesterday.status !== 'closed',
        });
    }

    return t;
});

const watch = computed(() => {
    const rows: Array<{
        key: string;
        title: string;
        sub: string;
        href: string;
        btn: string;
        tone: 'amber' | 'green';
    }> = [];

    if (props.branchMoney?.reorder) {
        const r = props.branchMoney.reorder;
        rows.push({
            key: 'stock',
            title: 'Low stock',
            sub: `${r.count} items at or below reorder level`,
            href: r.href,
            btn: 'Open',
            tone: r.count > 0 ? 'amber' : 'green',
        });
    }

    if (props.branchWatch?.staffOnShift) {
        const s = props.branchWatch.staffOnShift;
        rows.push({
            key: 'staff',
            title: 'Staff on shift',
            sub: `${s.count} on shift now`,
            href: s.href,
            btn: 'View',
            tone: 'green',
        });
    }

    if (props.branchWatch?.notReady) {
        const n = props.branchWatch.notReady;
        rows.push({
            key: 'notready',
            title: 'Not ready to call',
            sub: `${n.count} ${n.count === 1 ? 'patient' : 'patients'}`,
            href: n.href,
            btn: 'View',
            tone: n.count > 0 ? 'amber' : 'green',
        });
    }

    return rows;
});

const money = computed(() => {
    const m = props.branchMoney;
    const rows: Array<{
        key: string;
        label: string;
        value: string;
        sub: string;
        href: string;
        warn: boolean;
    }> = [];

    if (m?.cash) {
        rows.push({
            key: 'cash',
            label: `Cash differences ${m.cash.month}`,
            value: m.cash.text,
            sub: `${m.cash.days} ${m.cash.days === 1 ? 'day' : 'days'} with a difference`,
            href: m.cash.href,
            warn: m.cash.direction !== 'none',
        });
    }

    if (m?.reorder) {
        rows.push({
            key: 'reorder',
            label: 'Items below reorder level',
            value: String(m.reorder.count),
            sub: 'dispensary and store',
            href: m.reorder.href,
            warn: false,
        });
    }

    if (m?.expiring) {
        rows.push({
            key: 'expiring',
            label: `Batches expiring within ${m.expiring.windowDays} days`,
            value: String(m.expiring.count),
            sub: 'quantities only, no cost',
            href: m.expiring.href,
            warn: false,
        });
    }

    return rows;
});
</script>

<template>
    <div class="scards" data-test="supervisor-cards">
        <section
            v-if="desk"
            class="space-card scards-desk shadow-card"
            aria-labelledby="sup-desk"
            data-test="supervisor-desk"
        >
            <div class="scards-ringrow">
                <svg
                    role="img"
                    :aria-label="`${total} approvals waiting for you`"
                    viewBox="0 0 84 84"
                    class="scards-ring"
                >
                    <circle
                        cx="42"
                        cy="42"
                        r="34"
                        fill="none"
                        class="scards-track"
                        stroke-width="9"
                    />
                    <circle
                        v-if="total > 0"
                        cx="42"
                        cy="42"
                        r="34"
                        fill="none"
                        stroke="#e08a00"
                        stroke-width="9"
                        stroke-linecap="round"
                        :stroke-dasharray="`${RC} ${RC}`"
                        transform="rotate(-90 42 42)"
                    />
                    <text
                        x="42"
                        y="47"
                        text-anchor="middle"
                        font-size="16"
                        font-weight="700"
                        class="scards-svgtext"
                    >
                        {{ total }}
                    </text>
                </svg>
                <div class="scards-col">
                    <h2 id="sup-desk">Approvals on your desk</h2>
                    <p class="space-muted">
                        {{
                            total
                                ? `${total} waiting for your decision`
                                : 'Nothing waiting for your decision'
                        }}
                    </p>
                </div>
            </div>
            <ul v-if="desk.sources.length" class="scards-list">
                <li v-for="s in desk.sources" :key="s.label + s.area">
                    <div class="scards-row">
                        <span class="scards-col2">
                            <strong>{{ s.label }}</strong>
                            <span class="space-muted"
                                >{{ s.area
                                }}<template v-if="s.oldest">
                                    · oldest {{ s.oldest }}</template
                                ></span
                            >
                        </span>
                        <span class="scards-count">{{ s.count }}</span>
                        <Link :href="s.href" class="scards-btn">Open</Link>
                    </div>
                </li>
            </ul>
            <p class="space-muted scards-note">
                You never decide something you recorded yourself; KPOne sends it
                to another supervisor.
            </p>
        </section>

        <section
            v-if="tiles.length"
            class="space-card scards-today shadow-card"
            aria-labelledby="sup-today"
            data-test="supervisor-today"
        >
            <div class="scards-head">
                <h2 id="sup-today">{{ branchToday?.branchName }} today</h2>
                <span class="space-muted"
                    ><span class="scards-live" aria-hidden="true"></span>Live ·
                    from the Registration and Queue boards</span
                >
            </div>
            <ul class="scards-tiles">
                <li v-for="t in tiles" :key="t.key">
                    <component
                        :is="t.href ? Link : 'div'"
                        :href="t.href ?? undefined"
                        class="scards-tile"
                        :class="{ 'is-warn': t.warn }"
                    >
                        <span class="space-muted">{{ t.label }}</span>
                        <strong>{{ t.value }}</strong>
                        <span class="space-muted">{{ t.sub }}</span>
                    </component>
                </li>
            </ul>
        </section>

        <section
            v-if="watch.length"
            class="space-card scards-watch shadow-card"
            aria-labelledby="sup-watch"
            data-test="supervisor-watch"
        >
            <div class="scards-head">
                <h2 id="sup-watch">Branch watch</h2>
                <span class="scards-chip">{{ watch.length }}</span>
                <span class="space-muted"
                    >Things to keep an eye on at
                    {{ branchToday?.branchName ?? home.branchName }}</span
                >
            </div>
            <ul class="scards-list">
                <li v-for="w in watch" :key="w.key" class="scards-watchrow">
                    <span
                        class="scards-dot"
                        :class="w.tone === 'amber' ? 'is-amber' : 'is-green'"
                        aria-hidden="true"
                    ></span>
                    <span class="scards-col2">
                        <strong>{{ w.title }}</strong>
                        <span class="space-muted">{{ w.sub }}</span>
                    </span>
                    <Link :href="w.href" class="scards-btn">{{ w.btn }}</Link>
                </li>
            </ul>
        </section>

        <section
            v-if="money.length"
            class="space-card scards-money shadow-card"
            aria-labelledby="sup-money"
            data-test="supervisor-money"
        >
            <h2 id="sup-money">Branch money and stock</h2>
            <p class="space-muted">
                {{ branchToday?.branchName ?? home.branchName }} only
            </p>
            <ul class="scards-moneygrid">
                <li v-for="m in money" :key="m.key">
                    <Link
                        :href="m.href"
                        class="scards-tile"
                        :class="{ 'is-warn': m.warn }"
                    >
                        <span class="space-muted">{{ m.label }}</span>
                        <strong class="scards-v20">{{ m.value }}</strong>
                        <span class="space-muted">{{ m.sub }}</span>
                    </Link>
                </li>
            </ul>
            <p class="space-muted scards-note">
                No sales, targets or claims: the CA Supervisor holds no report
                or Panel summary permission.
            </p>
        </section>
    </div>
</template>

<style>
.space-shell[data-classic-frame] .space-main.is-day > .scards {
    grid-column: 1 / -1;
}
.scards {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
    align-items: start;
}
@media (min-width: 1100px) {
    .scards {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .space-shell[data-classic-frame] .space-main.is-day .scards .scards-today {
        grid-column: 1 / -1;
        order: 1;
    }
    .space-shell[data-classic-frame] .space-main.is-day .scards .scards-desk {
        order: 0;
    }
    .space-shell[data-classic-frame] .space-main.is-day .scards .scards-watch {
        grid-column: span 2;
        order: 2;
    }
    .space-shell[data-classic-frame] .space-main.is-day .scards .scards-money {
        order: 3;
    }
}
.scards h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
}
.scards-head {
    display: flex;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
}
.scards-ringrow {
    display: flex;
    align-items: center;
    gap: 14px;
}
.scards-ring {
    flex: none;
    width: 84px;
    height: 84px;
}
.scards-track {
    stroke: var(--muted);
}
.scards-svgtext {
    fill: var(--foreground);
}
.scards-col {
    min-width: 0;
}
.scards-col2 {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
}
.scards-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.scards-row {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 52px;
    border-top: 1px solid var(--border);
}
.scards-count {
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}
.scards-btn {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 36px;
    min-width: 72px;
    padding: 0 14px;
    border-radius: 980px;
    background: var(--primary);
    color: var(--primary-foreground);
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
}
.scards-watchrow {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 56px;
    padding: 8px 12px;
    border-radius: 14px;
    background: var(--card-quiet, var(--muted));
}
.scards-watchrow .scards-btn {
    background: var(--muted);
    color: var(--foreground);
}
.scards-dot {
    flex: none;
    width: 9px;
    height: 9px;
    border-radius: 50%;
}
.scards-dot.is-amber {
    background: var(--warning);
}
.scards-dot.is-green {
    background: var(--success);
}
.scards-chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 22px;
    padding: 0 7px;
    border-radius: 980px;
    background: var(--info-wash, var(--muted));
    color: var(--info, var(--foreground));
    font-size: 12px;
    font-weight: 700;
}
.scards-live {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--success);
    margin-right: 6px;
    vertical-align: 1px;
}
.scards-tiles,
.scards-moneygrid {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 10px;
    grid-template-columns: repeat(4, minmax(0, 1fr));
}
.scards-moneygrid {
    grid-template-columns: minmax(0, 1fr);
}
@media (max-width: 900px) {
    .scards-tiles {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
.scards-tile {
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
.scards-tile strong {
    font-size: clamp(26px, 7vw, 34px);
    font-weight: 700;
    letter-spacing: -0.03em;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.scards-tile strong.scards-v20 {
    font-size: 20px;
    letter-spacing: -0.02em;
}
.scards-tile.is-warn {
    background: var(--warning-wash);
}
.scards-note {
    margin: 0;
    font-size: 12px;
}
</style>
