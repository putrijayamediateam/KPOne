<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

// Clean Look HR home: the demo's "HR at a glance" tile row, drawn from blocks the page already carries (roster week, credentials due,
// away today, staff on shift), each read behind its own permission. A block the server did not send is not drawn. Counts only; nothing
// is decided or changed here. Leave, attendance and claim approvals stay in "Approvals on your desk".
export type StaffHome = { layout: string; branchName: string };

type Hr = {
    branchName: string;
    roster: {
        label: string;
        status: string;
        shortDays: number;
        href: string;
    } | null;
    credentialsDue: { count: number; href: string } | null;
    awayToday: { count: number; href: string } | null;
} | null;
type Watch = {
    staffOnShift: { count: number; href: string } | null;
    notReady: { count: number; href: string } | null;
} | null;

type ForYou = Array<{
    kind: string;
    title: string;
    detail: string;
    href: string;
}>;
type Totals = {
    month: string;
    total: string;
    branches: Array<{ name: string; text: string }>;
    href: string;
} | null;
type Money = {
    reorder: { count: number; href: string } | null;
    expiring: { count: number; windowDays: number; href: string } | null;
} | null;

const props = defineProps<{
    home: StaffHome;
    hrHome: Hr;
    branchWatch: Watch;
    forYou: ForYou;
    totalsHome: Totals;
    branchMoney: Money;
}>();

// "This week for you" (Administrator and the office roles): the memos and SOPs the page already lists in "For you", as counts.
const readTiles = computed(() =>
    props.forYou
        .filter((r) => r.kind === 'read')
        .map((r) => ({
            key: r.href + r.title,
            label: `${r.title} to read`,
            value: r.detail.match(/^\d+/)?.[0] ?? '1',
            sub: r.detail.replace(/^\d+ to read( · )?/, '') || 'open to read',
            href: r.href,
        })),
);

// Administrator "Clinic totals": the month's sales and the stock counts the page already reads, with the sales per branch as bars.
const amount = (text: string) =>
    Number.parseFloat(text.replace(/[^0-9.]/g, '')) || 0;
const branchBars = computed(() => {
    const rows = props.totalsHome?.branches ?? [];
    const top = rows.reduce((m, b) => Math.max(m, amount(b.text)), 0);

    return rows.map((b) => ({
        ...b,
        pct: top > 0 ? Math.round((amount(b.text) / top) * 100) : 0,
    }));
});
const stockTiles = computed(() => {
    const t: Array<{
        key: string;
        label: string;
        value: string;
        sub: string;
        href: string;
    }> = [];
    const m = props.branchMoney;

    if (m?.reorder) {
        t.push({
            key: 'reorder',
            label: 'Items at or below reorder level',
            value: String(m.reorder.count),
            sub: 'dispensary and store',
            href: m.reorder.href,
        });
    }

    if (m?.expiring) {
        t.push({
            key: 'expiring',
            label: `Batches expiring within ${m.expiring.windowDays} days`,
            value: String(m.expiring.count),
            sub: 'quantities only, no cost',
            href: m.expiring.href,
        });
    }

    return t;
});

const tiles = computed(() => {
    const t: Array<{
        key: string;
        label: string;
        value: string;
        sub: string;
        href: string;
        warn: boolean;
    }> = [];
    const h = props.hrHome;

    if (h?.roster) {
        t.push({
            key: 'roster',
            label: `Roster ${h.roster.label}`,
            value: h.roster.shortDays > 0 ? String(h.roster.shortDays) : '0',
            sub:
                h.roster.shortDays > 0
                    ? `${h.roster.shortDays === 1 ? 'day' : 'days'} with too few staff`
                    : h.roster.status,
            href: h.roster.href,
            warn: h.roster.shortDays > 0,
        });
    }

    if (h?.credentialsDue) {
        t.push({
            key: 'credentials',
            label: 'Credentials due',
            value: String(h.credentialsDue.count),
            sub: 'expiring or expired',
            href: h.credentialsDue.href,
            warn: h.credentialsDue.count > 0,
        });
    }

    if (h?.awayToday) {
        t.push({
            key: 'away',
            label: 'Away today',
            value: String(h.awayToday.count),
            sub: 'on approved leave',
            href: h.awayToday.href,
            warn: false,
        });
    }

    if (props.branchWatch?.staffOnShift) {
        t.push({
            key: 'shift',
            label: 'Staff on shift now',
            value: String(props.branchWatch.staffOnShift.count),
            sub: `at ${h?.branchName ?? props.home.branchName}`,
            href: props.branchWatch.staffOnShift.href,
            warn: false,
        });
    }

    return t;
});
</script>

<template>
    <div class="scrds" data-test="staff-cards">
        <section
            v-if="home.layout === 'hr' && tiles.length"
            class="space-card shadow-card"
            aria-labelledby="st-glance"
            data-test="staff-glance"
        >
            <div class="scrds-head">
                <h2 id="st-glance">HR at a glance</h2>
                <span class="space-muted"
                    >{{ home.branchName }} · people figures only, no branch
                    money</span
                >
            </div>
            <ul class="scrds-tiles">
                <li v-for="t in tiles" :key="t.key">
                    <Link
                        :href="t.href"
                        class="scrds-tile"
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
            v-if="home.layout !== 'hr' && readTiles.length"
            class="space-card shadow-card"
            aria-labelledby="st-read"
            data-test="staff-read"
        >
            <div class="scrds-head">
                <h2 id="st-read">This week for you</h2>
                <span class="space-muted">{{ home.branchName }}</span>
            </div>
            <ul class="scrds-tiles">
                <li v-for="t in readTiles" :key="t.key">
                    <Link :href="t.href" class="scrds-tile is-warn">
                        <span class="space-muted">{{ t.label }}</span>
                        <strong>{{ t.value }}</strong>
                        <span class="space-muted">{{ t.sub }}</span>
                    </Link>
                </li>
            </ul>
        </section>

        <section
            v-if="home.layout === 'admin' && totalsHome"
            class="space-card shadow-card"
            aria-labelledby="st-totals"
            data-test="staff-totals"
        >
            <div class="scrds-head">
                <h2 id="st-totals">Clinic totals</h2>
                <span class="space-muted"
                    >All branches · totals only, no targets, claims, cash or
                    cost</span
                >
            </div>
            <ul class="scrds-tiles">
                <li>
                    <Link :href="totalsHome.href" class="scrds-tile">
                        <span class="space-muted"
                            >Sales this month (invoices)</span
                        >
                        <strong>{{ totalsHome.total }}</strong>
                        <span class="space-muted">{{ totalsHome.month }}</span>
                    </Link>
                </li>
                <li v-for="t in stockTiles" :key="t.key">
                    <Link :href="t.href" class="scrds-tile">
                        <span class="space-muted">{{ t.label }}</span>
                        <strong>{{ t.value }}</strong>
                        <span class="space-muted">{{ t.sub }}</span>
                    </Link>
                </li>
            </ul>
            <h3 class="scrds-sub">Sales this month by branch</h3>
            <ul class="scrds-bars">
                <li v-for="b in branchBars" :key="b.name">
                    <div class="scrds-bar-row">
                        <span>{{ b.name }}</span>
                        <strong class="tabular-nums">{{ b.text }}</strong>
                    </div>
                    <div class="scrds-bar" aria-hidden="true">
                        <span :style="{ width: b.pct + '%' }"></span>
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>

<style>
.space-shell[data-classic-frame] .space-main.is-day > .scrds {
    grid-column: 1 / -1;
}
.scrds h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
}
.scrds-head {
    display: flex;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
}
.scrds-tiles {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 10px;
    grid-template-columns: repeat(4, minmax(0, 1fr));
}
@media (max-width: 900px) {
    .scrds-tiles {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 520px) {
    .scrds .scrds-tiles {
        grid-template-columns: minmax(0, 1fr);
    }
}
.scrds-tile {
    height: 100%;
    box-sizing: border-box;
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
.scrds-tile strong {
    font-size: clamp(26px, 7vw, 34px);
    font-weight: 700;
    letter-spacing: -0.03em;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.scrds-sub {
    margin: 14px 0 6px;
    font-size: 13px;
    font-weight: 600;
}
.scrds-bars {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 10px;
}
.scrds-bar-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    font-size: 13px;
}
.scrds-bar {
    height: 8px;
    margin-top: 4px;
    border-radius: 980px;
    background: var(--muted);
    overflow: hidden;
}
.scrds-bar > span {
    display: block;
    height: 100%;
    border-radius: 980px;
    background: var(--primary);
}
.scrds-tile.is-warn {
    background: var(--warning-wash);
}
</style>
