<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import MyRoutine from '@/components/MyRoutine.vue';
import RedZoneAlertBanner from '@/components/queue/RedZoneAlertBanner.vue';
import MeHome from '@/components/spaces/MeHome.vue';
import NextThings from '@/components/spaces/NextThings.vue';
import type { NextBlock } from '@/components/spaces/NextThings.vue';
import SpaceAsOf from '@/components/spaces/SpaceAsOf.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { greetingFor, hourFromAsOf, hourInZone } from '@/lib/greeting';

type Ring = InstanceType<typeof MeHome>['$props']['ring'];
type Week = InstanceType<typeof MeHome>['$props']['week'];
type Station = InstanceType<typeof MeHome>['$props']['station'];
type Tiles = InstanceType<typeof MeHome>['$props']['tiles'];

const props = defineProps<{
    header: { date: string; branchName: string | null };
    today: {
        ring: Ring;
        week: Week;
        station?: Station;
        stationHref?: string | null;
        tiles: Tiles;
        time: { serverNow: string; timezone: string } | null;
        credentials: {
            rows: Array<{ name: string; words: string; expired: boolean }>;
        } | null;
        branchName: string | null;
        asOf: string | null;
    };
    waiting: {
        total: number;
        areas: Array<{ area: string; count: number }>;
    } | null;
    next: NextBlock;
    routine: InstanceType<typeof MyRoutine>['$props']['routine'];
    shortcuts: Array<{ title: string; href: string }>;
}>();

const page = usePage();
// Amirul's red-zone alert (Q-16b) is shown here as it is; the home builds no alert of its own.
const redZone = computed(() => {
    const perms = (page.props.auth as { permissions: string[] }).permissions;
    const branch = (
        page.props.branchContext as { active?: { id: number } | null } | null
    )?.active;

    return branch &&
        (perms.includes('queue.call.own') ||
            perms.includes('visits.triage.record.branch'))
        ? branch.id
        : null;
});

// Clean Look greeting: the signed-in user's own first name (already a shared page prop) and the browser clock.
// Count tiles under the greeting, from numbers this page already has: approvals waiting for the person,
// their next things and credentials due. The live strip below keeps its own figures. The tiles do not link anywhere.
const dayTiles = computed(() => {
    const t: Array<{ key: string; label: string; value: number }> = [];

    if (props.waiting) {
        t.push({
            key: 'approvals',
            label: 'Waiting for my approval',
            value: props.waiting.total,
        });
    }

    if (props.next?.live) {
        t.push({
            key: 'things',
            label: 'Next things',
            value: props.next.thingsTotal,
        });
    }

    if (props.today.credentials) {
        t.push({
            key: 'credentials',
            label: 'Credentials due',
            value: props.today.credentials.rows.length,
        });
    }

    // A tile that reads 0 is left out; its card below already says there is nothing.
    return t.filter((tile) => tile.value > 0);
});

// Three quick links for the hero, from the shortcuts the page already has.
const quickLinks = computed(() => props.shortcuts.slice(0, 3));

const greetingText = computed(() =>
    greetingFor(
        page.props.auth?.user?.name,
        hourInZone(props.today.time?.timezone) ??
            hourFromAsOf(props.today.asOf),
    ),
);
</script>

<template>
    <Head title="My day" />
    <PageFrame class="space-shell" data-classic-frame>
        <div class="space-main is-day">
            <RedZoneAlertBanner v-if="redZone !== null" :branch-id="redZone" />
            <PageHeader title="My day" data-test="my-day-head" />
            <!-- The demo's hero card: greeting, live dot and date line, the clock card, the shift bar and three quick links. -->
            <section
                class="space-card day-hero shadow-card"
                aria-labelledby="day-hero-title"
            >
                <div class="space-greeting" data-test="space-greeting">
                    <p id="day-hero-title" class="space-greet">
                        {{ greetingText }}
                    </p>
                    <p class="day-dateline">
                        <span class="day-live" aria-hidden="true" />{{
                            header.date
                        }}<template v-if="header.branchName">
                            · {{ header.branchName }}</template
                        >
                    </p>
                </div>
                <MeHome
                    v-if="today.ring || today.week"
                    :greeting="null"
                    compact
                    part="top"
                    :ring="today.ring"
                    :week="today.week"
                    :station="today.station"
                    :station-href="today.stationHref"
                    :tiles="today.tiles"
                    :server-now="today.time?.serverNow ?? null"
                    :timezone="today.time?.timezone ?? null"
                />
                <p v-else class="space-muted">
                    Nothing is planned for you today.
                </p>
                <nav
                    v-if="quickLinks.length"
                    class="day-pills"
                    aria-label="Quick links"
                    data-test="day-pills"
                >
                    <Link
                        v-for="l in quickLinks"
                        :key="l.href"
                        :href="l.href"
                        class="day-pill"
                        >{{ l.title }}</Link
                    >
                </nav>
            </section>

            <MyRoutine :routine="routine" class="day-routine" />

            <ul
                v-if="dayTiles.length"
                class="space-tiles is-fill"
                data-test="space-tiles"
            >
                <li v-for="tile in dayTiles" :key="tile.key">
                    <div class="space-tile">
                        <strong>{{ tile.value }}</strong>
                        <span class="space-muted">{{ tile.label }}</span>
                    </div>
                </li>
            </ul>

            <NextThings :next="next" />

            <MeHome
                v-if="today.ring || today.week"
                class="day-rest"
                :greeting="null"
                compact
                part="rest"
                :ring="today.ring"
                :week="today.week"
                :station="today.station"
                :station-href="today.stationHref"
                :tiles="today.tiles"
                :server-now="today.time?.serverNow ?? null"
                :timezone="today.time?.timezone ?? null"
            />

            <section
                v-if="waiting"
                class="space-card shadow-card"
                aria-labelledby="day-waiting"
                data-test="my-day-waiting"
            >
                <h2 id="day-waiting">Waiting for me</h2>
                <p class="space-muted mb-4" data-test="waiting-total">
                    {{ waiting.total }} waiting for your decision
                </p>
                <ul class="space-list">
                    <li
                        v-for="a in waiting.areas"
                        :key="a.area"
                        class="space-row"
                    >
                        <span>{{ a.area }}</span>
                        <span class="font-medium tabular-nums">{{
                            a.count
                        }}</span>
                    </li>
                </ul>
                <Link
                    href="/approvals"
                    class="mt-2 inline-flex h-11 items-center justify-center rounded-md border border-input bg-background px-4 text-sm font-medium hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring lg:h-9"
                    >Open Approvals &amp; tasks</Link
                >
            </section>

            <section
                v-if="today.credentials?.rows.length"
                class="space-card shadow-card"
                aria-labelledby="day-cred"
            >
                <h2 id="day-cred">Credentials due</h2>
                <ul class="space-list">
                    <li
                        v-for="c in today.credentials.rows"
                        :key="c.name"
                        class="space-row"
                    >
                        <span class="space-row-body">
                            <span class="space-row-text">
                                <span class="space-row-main">{{ c.name }}</span>
                                <span class="space-row-sub">{{ c.words }}</span>
                            </span>
                        </span>
                    </li>
                </ul>
            </section>
            <SpaceAsOf
                v-if="today.branchName"
                :branch-name="today.branchName"
                :as-of="today.asOf"
                hide-branch
                only="today"
            />

            <section
                v-if="shortcuts.length"
                class="space-card shadow-card"
                aria-labelledby="day-shortcuts"
            >
                <h2 id="day-shortcuts">Shortcuts</h2>
                <ul class="space-list">
                    <li v-for="s in shortcuts" :key="s.href">
                        <Link :href="s.href" class="space-row">
                            <span>{{ s.title }}</span>
                            <ChevronRight
                                class="space-chevron"
                                aria-hidden="true"
                            />
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </PageFrame>
</template>
