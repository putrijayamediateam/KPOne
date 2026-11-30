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

const props = defineProps<{
    home: StaffHome;
    hrHome: Hr;
    branchWatch: Watch;
}>();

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
                    ? `${h.roster.shortDays === 1 ? 'day' : 'days'} short · ${h.roster.status}`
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
            v-if="tiles.length"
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
.scrds-tile.is-warn {
    background: var(--warning-wash);
}
</style>
