<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

// Clean Look work homes (Panel Officer, Store Admin): the demo's full-width tile row and figures card, drawn from blocks the page already
// carries, each read behind its own permission. A block the server did not send is not drawn. Nothing is decided or changed here.
export type WorkHome = { layout: string; branchName: string };

type Panel = {
    branchName: string;
    work: {
        toClaim: { count: number; href: string };
        overdue: { count: number; href: string };
        followUp: { count: number; href: string } | null;
    } | null;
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
    priceChanges: { count: number; href: string } | null;
} | null;
type Store = {
    branchName: string;
    requests: { count: number; href: string } | null;
    orders: { count: number; href: string } | null;
} | null;
type Money = {
    reorder: { count: number; href: string } | null;
    expiring: { count: number; windowDays: number; href: string } | null;
} | null;

const props = defineProps<{
    home: WorkHome;
    panelHome: Panel;
    storeHome: Store;
    branchMoney: Money;
}>();

type Tile = {
    key: string;
    label: string;
    value: string;
    sub: string;
    href: string;
    warn: boolean;
};

const tiles = computed<Tile[]>(() => {
    const t: Tile[] = [];

    if (props.home.layout === 'panel') {
        const w = props.panelHome?.work;

        if (w) {
            t.push({
                key: 'claim',
                label: 'Invoices to claim',
                value: String(w.toClaim.count),
                sub: 'approved, no claim yet',
                href: w.toClaim.href,
                warn: false,
            });
            t.push({
                key: 'overdue',
                label: 'Overdue claims',
                value: String(w.overdue.count),
                sub: w.overdue.count > 0 ? 'need action' : 'nothing overdue',
                href: w.overdue.href,
                warn: w.overdue.count > 0,
            });

            if (w.followUp) {
                t.push({
                    key: 'follow',
                    label: 'Claims to follow up',
                    value: String(w.followUp.count),
                    sub: 'queries and replies',
                    href: w.followUp.href,
                    warn: false,
                });
            }
        }

        if (props.panelHome?.priceChanges) {
            t.push({
                key: 'price',
                label: 'Price change waiting',
                value: String(props.panelHome.priceChanges.count),
                sub: 'Panel price changes',
                href: props.panelHome.priceChanges.href,
                warn: false,
            });
        }
    } else {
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

        if (props.storeHome?.orders) {
            t.push({
                key: 'orders',
                label: 'POs waiting for the Director',
                value: String(props.storeHome.orders.count),
                sub: 'you prepare, Director approves',
                href: props.storeHome.orders.href,
                warn: false,
            });
        }

        if (props.branchMoney?.reorder) {
            t.push({
                key: 'reorder',
                label: 'Items below reorder level',
                value: String(props.branchMoney.reorder.count),
                sub: 'at or below, not on order',
                href: props.branchMoney.reorder.href,
                warn: props.branchMoney.reorder.count > 0,
            });
        }

        if (props.branchMoney?.expiring) {
            t.push({
                key: 'expiring',
                label: `Batches expiring within ${props.branchMoney.expiring.windowDays} days`,
                value: String(props.branchMoney.expiring.count),
                sub: 'quantities only',
                href: props.branchMoney.expiring.href,
                warn: false,
            });
        }
    }

    return t;
});

const title = computed(() =>
    props.home.layout === 'panel'
        ? `Panel work at ${props.home.branchName}`
        : 'Central store now',
);
const note = computed(() =>
    props.home.layout === 'panel'
        ? 'Panel claims and payments only'
        : 'Stock only · no sales money',
);
const rows = computed(() => props.panelHome?.figures?.rows ?? []);
</script>

<template>
    <div class="wcards" data-test="work-cards">
        <section
            v-if="tiles.length"
            class="space-card wcards-full shadow-card"
            aria-labelledby="wc-work"
            data-test="work-tiles"
        >
            <div class="wcards-head">
                <h2 id="wc-work">{{ title }}</h2>
                <span class="space-muted"
                    ><span class="wcards-live" aria-hidden="true"></span
                    >{{ note }}</span
                >
            </div>
            <ul class="wcards-tiles">
                <li v-for="t in tiles" :key="t.key">
                    <Link
                        :href="t.href"
                        class="wcards-tile"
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
            v-if="home.layout === 'panel' && rows.length"
            class="space-card wcards-full shadow-card"
            aria-labelledby="wc-figures"
            data-test="work-figures"
        >
            <div class="wcards-head">
                <h2 id="wc-figures">Panel figures</h2>
                <Link
                    v-if="panelHome?.figures?.href"
                    :href="panelHome.figures.href"
                    class="wcards-a"
                    >Panel summary →</Link
                >
            </div>
            <ul class="wcards-list">
                <li v-for="r in rows" :key="r.key">
                    <Link
                        :href="r.href"
                        class="wcards-tile"
                        :class="{ 'is-warn': !!r.over90 }"
                    >
                        <span class="space-muted">{{ r.label }}</span>
                        <strong class="wcards-v20">{{ r.text }}</strong>
                        <span v-if="r.over90" class="wcards-warn"
                            >{{ r.over90 }} over 90 days</span
                        >
                    </Link>
                </li>
            </ul>
            <p class="space-muted wcards-note">
                Panel figures only (Panel summary permission). No sales, cash or
                stock.
            </p>
        </section>
    </div>
</template>

<style>
.space-shell[data-classic-frame] .space-main.is-day > .wcards {
    grid-column: 1 / -1;
}
.wcards {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
    align-items: start;
}
@media (min-width: 1100px) {
    .wcards {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .space-shell[data-classic-frame] .space-main.is-day .wcards .wcards-full {
        grid-column: 1 / -1;
    }
}
.wcards h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
}
.wcards-head {
    display: flex;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
}
.wcards-live {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--success);
    margin-right: 6px;
    vertical-align: 1px;
}
.wcards-tiles,
.wcards-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 10px;
    grid-template-columns: repeat(4, minmax(0, 1fr));
}
.wcards-list {
    grid-template-columns: minmax(0, 1fr);
}
@media (min-width: 900px) {
    .wcards-list {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 900px) {
    .wcards-tiles {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
.wcards-tile {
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
.wcards-tile strong {
    font-size: clamp(26px, 7vw, 34px);
    font-weight: 700;
    letter-spacing: -0.03em;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.wcards-tile strong.wcards-v20 {
    font-size: 22px;
    letter-spacing: -0.02em;
}
.wcards-tile.is-warn {
    background: var(--warning-wash);
}
.wcards-warn {
    font-size: 12px;
    font-weight: 600;
    color: var(--warning);
}
.wcards-note {
    margin: 0;
    font-size: 12px;
}
.wcards-a {
    margin-left: auto;
    font-size: 12.5px;
    font-weight: 600;
    color: inherit;
    text-decoration: none;
}
@media (max-width: 520px) {
    .wcards .wcards-tiles {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
