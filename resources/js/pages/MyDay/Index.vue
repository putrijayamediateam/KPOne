<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Check, ChevronRight, Info } from '@lucide/vue';
import { computed } from 'vue';
import MyRoutine from '@/components/MyRoutine.vue';
import RedZoneAlertBanner from '@/components/queue/RedZoneAlertBanner.vue';
import CaHome from '@/components/spaces/CaHome.vue';
import type { CaNow } from '@/components/spaces/CaHome.vue';
import DirectorDashboard from '@/components/spaces/DirectorDashboard.vue';
import type { DirectorHome } from '@/components/spaces/DirectorDashboard.vue';
import DoctorCards from '@/components/spaces/DoctorCards.vue';
import type { DoctorHome } from '@/components/spaces/DoctorCards.vue';
import HomeCardView from '@/components/spaces/HomeCardView.vue';
import type { HomeCard } from '@/components/spaces/HomeCardView.vue';
import MeHome from '@/components/spaces/MeHome.vue';
import MoneyCards from '@/components/spaces/MoneyCards.vue';
import type { MoneyHome } from '@/components/spaces/MoneyCards.vue';
import NextThings from '@/components/spaces/NextThings.vue';
import type { NextBlock } from '@/components/spaces/NextThings.vue';
import RoleHome from '@/components/spaces/RoleHome.vue';
import type { RoleHomeKey } from '@/components/spaces/RoleHome.vue';
import type { StaffHome } from '@/components/spaces/StaffCards.vue';
import StaffCards from '@/components/spaces/StaffCards.vue';
import type { SupervisorHome } from '@/components/spaces/SupervisorCards.vue';
import SupervisorCards from '@/components/spaces/SupervisorCards.vue';
import SupervisorDesk from '@/components/spaces/SupervisorDesk.vue';
import type { WorkHome } from '@/components/spaces/WorkCards.vue';
import WorkCards from '@/components/spaces/WorkCards.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import { useLiveRefresh } from '@/composables/useLiveRefresh';
import { greetingFor, hourFromAsOf, hourInZone } from '@/lib/greeting';

type Ring = InstanceType<typeof MeHome>['$props']['ring'];
type Week = InstanceType<typeof MeHome>['$props']['week'];
type Station = InstanceType<typeof MeHome>['$props']['station'];
type Tiles = InstanceType<typeof MeHome>['$props']['tiles'];

const props = defineProps<{
    // CL3: the Clinic Assistant gets the demo's CA home; everyone else keeps this page.
    layout?: 'ca' | 'default';
    caNow?: CaNow | null;
    leave?:
        | { rows: Array<{ name: string; left: string }> }
        | { notSetUp: true }
        | null;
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
    room: { name: string | null; source: string | null; href: string } | null;
    mmc: { set: boolean; verified: boolean; href: string } | null;
    heroLinks: Array<{ title: string; href: string }>;
    forYou: Array<{
        kind: string;
        title: string;
        detail: string;
        href: string;
        tone?: string;
    }>;
    branchToday: {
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
    directorHome: DirectorHome | null;
    moneyHome: MoneyHome | null;
    staffHome: StaffHome | null;
    supervisorHome: SupervisorHome | null;
    workHome: WorkHome | null;
    doctorHome: DoctorHome | null;
    hrHome: {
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
    totalsHome: {
        month: string;
        total: string;
        branches: Array<{ name: string; text: string }>;
        href: string;
    } | null;
    billsHome: { branchName: string; waiting: number; href: string } | null;
    storeHome: {
        branchName: string;
        requests: { count: number; href: string } | null;
        orders: { count: number; href: string } | null;
    } | null;
    clinicHome: {
        scope: string;
        branches: Array<{
            name: string;
            waiting: number;
            withDoctor: number;
            averageWait: number | null;
            staffOnShift: number | null;
        }>;
        totals: {
            waiting: number;
            withDoctor: number;
            averageWait: number | null;
            staffOnShift: number | null;
        };
        queueHref: string | null;
        rosterHref: string | null;
    } | null;
    financeHome: {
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
    panelHome: {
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
    branchMoney: {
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
    branchWatch: {
        staffOnShift: { count: number; href: string } | null;
        notReady: { count: number; href: string } | null;
    } | null;
    desk: {
        total: number;
        sources: Array<{
            label: string;
            area: string;
            count: number;
            oldest: string | null;
            href: string;
        }>;
    } | null;
    routine: InstanceType<typeof MyRoutine>['$props']['routine'];
    // STK-60: the store request day reminder (null unless it applies today); nothing is sent outside KPJaya.
    storeReminder?: { message: string; href: string } | null;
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

    // The approvals count is shown once, in Approvals on your desk; the strip only carries it when that card is not.
    if (props.waiting && !props.desk) {
        t.push({
            key: 'approvals',
            label: 'Waiting for my approval',
            value: props.waiting.total,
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

// "<Branch> today": the tiles this person may see, each from a figure the server already computed behind its own permission.
const branchTiles = computed(() => {
    const b = props.branchToday;
    const t: Array<{
        key: string;
        label: string;
        value: string;
        note: string | null;
        href: string | null;
        word?: boolean;
    }> = [];

    if (!b) {
        return t;
    }

    if (b.patientsToday) {
        t.push({
            key: 'patients',
            label: 'Visits today',
            value: String(b.patientsToday.today),
            note: `${b.patientsToday.lastWeek} at this time last week`,
            href: b.patientsToday.href,
        });
        t.push({
            key: 'patients-month',
            label: 'Visits this month',
            value: b.patientsToday.thisMonth.toLocaleString('en-MY'),
            note: 'so far this month',
            href: b.patientsToday.href,
        });
    }

    if (b.averageWait) {
        t.push({
            key: 'wait',
            label: 'Average wait',
            value:
                b.averageWait.minutes === null
                    ? '–'
                    : `${b.averageWait.minutes} min`,
            note:
                b.averageWait.minutes === null
                    ? 'Not enough calls yet today'
                    : null,
            href: null,
        });
    }

    if (b.cashYesterday) {
        t.push({
            key: 'cash',
            label: "Yesterday's cash closing",
            value: b.cashYesterday.text,
            word: true,
            note: null,
            href: b.cashYesterday.href,
        });
    }

    return t;
});

// "Branch money and stock": this month's cash difference, items below reorder level and batches expiring soon, each a link to its page.
const moneyRows = computed(() => {
    const m = props.branchMoney;
    const rows: Array<{
        key: string;
        label: string;
        value: string;
        note: string | null;
        tone: 'plain' | 'amber';
        href: string;
    }> = [];

    if (!m) {
        return rows;
    }

    if (m.cash) {
        rows.push({
            key: 'cash',
            label: 'Cash difference this month',
            value: m.cash.text,
            note:
                [
                    m.cash.month,
                    m.cash.days > 0
                        ? `${m.cash.days} day${m.cash.days === 1 ? '' : 's'} with a difference`
                        : null,
                    m.cash.notCounted > 0
                        ? `${m.cash.notCounted} day${m.cash.notCounted === 1 ? '' : 's'} not counted`
                        : null,
                ]
                    .filter(Boolean)
                    .join(' · ') || null,
            tone: m.cash.direction === 'short' ? 'amber' : 'plain',
            href: m.cash.href,
        });
    }

    if (m.reorder) {
        rows.push({
            key: 'reorder',
            label: 'Items to order',
            value: `${m.reorder.count} item${m.reorder.count === 1 ? '' : 's'}`,
            note: 'At or below reorder level and not already on order',
            tone: m.reorder.count > 0 ? 'amber' : 'plain',
            href: m.reorder.href,
        });
    }

    if (m.expiring) {
        rows.push({
            key: 'expiring',
            label: `Batches expiring within ${m.expiring.windowDays} days`,
            value: `${m.expiring.count} batch${m.expiring.count === 1 ? '' : 'es'}`,
            note: null,
            tone: m.expiring.count > 0 ? 'amber' : 'plain',
            href: m.expiring.href,
        });
    }

    return rows;
});

// The Panel Officer's home: Panel work (counts), the Panel figures and the price changes waiting, each only when the server sent it.
const financeGo = computed(() => {
    const f = props.financeHome;

    if (!f) {
        return [];
    }

    const seen = new Set(f.links.map((l) => l.href));

    const keep = new Set(['Stock', 'Clinic Management']);

    return [
        ...f.links,
        ...props.shortcuts.filter(
            (s) => keep.has(s.title) && !seen.has(s.href),
        ),
    ];
});
const financeRows = computed(() => {
    const f = props.financeHome;

    if (!f) {
        return [];
    }

    const rows = [
        {
            key: 'today',
            label: 'Sales so far today',
            value: f.money.salesToday.text,
            sub: null as string | null,
            href: f.money.salesToday.href,
        },
        {
            key: 'month',
            label: 'Sales this month',
            value: f.money.salesMonth.text,
            sub: null,
            href: f.money.salesMonth.href,
        },
        {
            key: 'panel',
            label: 'Panel money owed',
            value: f.money.panelOwed.text,
            sub: f.money.panelOwed.over90,
            href: f.money.panelOwed.href,
        },
        {
            key: 'close',
            label: 'Day closes to approve',
            value: String(f.money.daysToApprove.count),
            sub: null,
            href: f.money.daysToApprove.href,
        },
    ];

    if (f.payLater) {
        rows.push({
            key: 'later',
            label: `Pay later overdue (${f.payLater.overdueCount})`,
            value: f.payLater.overdueText,
            sub: null,
            href: f.payLater.href,
        });
    }

    return rows;
});

const panelTiles = computed(() => {
    const w = props.panelHome?.work;

    if (!w) {
        return [];
    }

    const tiles = [
        {
            key: 'toClaim',
            label: 'To claim',
            value: w.toClaim.count,
            href: w.toClaim.href,
            amber: false,
        },
        {
            key: 'overdue',
            label: 'Overdue',
            value: w.overdue.count,
            href: w.overdue.href,
            amber: w.overdue.count > 0,
        },
    ];

    if (w.followUp) {
        tiles.push({
            key: 'followUp',
            label: 'To follow up',
            value: w.followUp.count,
            href: w.followUp.href,
            amber: false,
        });
    }

    return tiles;
});

const watchRows = computed(() => {
    const w = props.branchWatch;
    const rows: Array<{
        key: string;
        label: string;
        count: number;
        href: string;
        action: string;
    }> = [];

    if (!w) {
        return rows;
    }

    // One place per figure: the Clinic overview card already shows staff on shift.
    if (w.staffOnShift && props.clinicHome?.totals.staffOnShift == null) {
        rows.push({
            key: 'staff',
            label: 'Staff on shift',
            count: w.staffOnShift.count,
            href: w.staffOnShift.href,
            action: 'View',
        });
    }

    if (w.notReady) {
        rows.push({
            key: 'notready',
            label: 'Not ready to call',
            count: w.notReady.count,
            href: w.notReady.href,
            action: 'Open',
        });
    }

    return rows;
});

// Three quick links for the hero, from the shortcuts the page already has.
const quickLinks = computed(() =>
    props.heroLinks.length ? props.heroLinks : props.shortcuts.slice(0, 3),
);

// Live refresh about every 10 seconds, only the figures; the next-things list keeps its own poll.
const { notice: liveNotice } = useLiveRefresh([
    'today',
    'caNow',
    'next',
    'waiting',
    'branchToday',
    'branchWatch',
    'branchMoney',
    'panelHome',
    'financeHome',
    'clinicHome',
    'storeHome',
    'hrHome',
    'directorHome',
    'moneyHome',
    'staffHome',
    'supervisorHome',
    'workHome',
    'doctorHome',
    'totalsHome',
    'billsHome',
    'desk',
    'forYou',
    'room',
    'mmc',
]);

// "Monday, 23 Nov 2026" for the CA home's date line, from the server's own date.
const caDate = computed(() => {
    const d = new Date(props.header.date);

    return Number.isNaN(d.getTime())
        ? props.header.date
        : new Intl.DateTimeFormat('en-GB', {
              weekday: 'long',
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          })
              .format(d)
              .replace(/^(\w+) /, '$1, ');
});

// MYDAY-PORT: the roles whose demo home shares the CA frame, picked from the role props My day already sends.
const roleHomeKey = computed<RoleHomeKey | null>(() => {
    if (props.doctorHome) {
        return 'doctor';
    }

    if (props.supervisorHome) {
        return props.supervisorHome.approvals === false ? 'ma' : 'sup';
    }

    const work: Record<string, RoleHomeKey> = {
        branch_manager: 'bm',
        finance: 'fin',
        account_assistant: 'aa',
        panel: 'panel',
        store: 'store',
    };
    const layout = props.moneyHome?.layout ?? props.workHome?.layout;

    if (layout && layout in work) {
        return work[layout];
    }

    if (props.staffHome) {
        return props.staffHome.layout === 'hr'
            ? 'hr'
            : props.staffHome.layout === 'admin'
              ? 'admin'
              : 'office';
    }

    // A role with no home of its own (a locum, for example) gets the demo's office home; the Director keeps the dashboard.
    if (!props.directorHome) {
        return 'office';
    }

    return null;
});

// MYDAY-PORT-3: the lower half of the demo's DirectorHome ("Needs your approval", "Clinic right now", "To review"), from the
// desk, clinic and HR props the Director's My day already has.
const directorCards = computed(() => {
    if (!props.directorHome) {
        return null;
    }

    const approvals: HomeCard = {
        key: 'dir-approvals',
        title: 'Needs your approval',
        count: props.desk?.total ?? 0,
        href: '/approvals',
        hrefLabel: 'View all',
        rows: (props.desk?.sources ?? []).map((src) => ({
            key: src.area + src.label,
            tag:
                src.area === 'Money'
                    ? 'RM'
                    : src.area.slice(0, 3).toUpperCase(),
            tagCls: 'is-blue',
            title: src.label,
            sub: `${src.count} waiting${src.oldest ? ` · ${src.oldest}` : ''}`,
            btn: 'Review',
            href: src.href,
        })),
        empty: 'Nothing is waiting for your approval.',
    };
    const sides: HomeCard[] = [];
    const clinic = props.clinicHome;

    if (clinic) {
        sides.push({
            key: 'dir-clinic',
            title: 'Clinic right now',
            note: `${clinic.totals.waiting} waiting now${clinic.totals.averageWait === null ? '' : ` · ${clinic.totals.averageWait} min average wait`}`,
            href: clinic.queueHref,
            hrefLabel: 'Queue board',
            tiles: clinic.branches.map((b) => ({
                k: b.name,
                v: b.waiting,
                sub: `waiting · ${b.withDoctor} with a doctor`,
                dot: '#ff9f0a',
            })),
        });
    }

    const h = props.hrHome;
    const review = [
        h?.awayToday && {
            key: 'away',
            title: 'On leave today',
            sub: `${h.awayToday.count} away`,
            href: h.awayToday.href,
        },
        h?.credentialsDue && {
            key: 'cred',
            title: 'Credentials due',
            sub: `${h.credentialsDue.count} ${h.credentialsDue.count === 1 ? 'renewal' : 'renewals'}`,
            tone: h.credentialsDue.count > 0 ? ('amber' as const) : undefined,
            href: h.credentialsDue.href,
        },
        h?.roster && {
            key: 'roster',
            title: `Roster ${h.roster.label}`,
            sub: h.roster.status,
            href: h.roster.href,
        },
    ].filter((r) => !!r);

    if (review.length) {
        sides.push({ key: 'dir-review', title: 'To review', rows: review });
    }

    return { approvals, sides };
});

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
        <div v-if="layout === 'ca'" class="space-main is-day is-ca">
            <RedZoneAlertBanner v-if="redZone !== null" :branch-id="redZone" />
            <CaHome
                :greeting="greetingText"
                :date="caDate"
                :branch-name="header.branchName"
                :ring="today.ring"
                :week="today.week"
                :station="today.station"
                :time="today.time"
                :links="quickLinks"
                :routine="routine"
                :now="caNow ?? null"
                :next="next"
                :leave="leave ?? null"
                :leave-href="today.tiles.leave?.href ?? null"
                :roster-href="today.tiles.roster?.href ?? null"
                :for-you="forYou"
            />
        </div>
        <div v-else-if="roleHomeKey" class="space-main is-day is-ca">
            <RedZoneAlertBanner v-if="redZone !== null" :branch-id="redZone" />
            <RoleHome
                :role="roleHomeKey"
                :ctx="props"
                :greeting="greetingText"
                :date="caDate"
                :branch-name="header.branchName"
                :ring="today.ring"
                :week="today.week"
                :station="today.station"
                :time="today.time"
                :routine="routine"
                :leave-text="today.tiles.leave?.text ?? null"
                :leave-href="today.tiles.leave?.href ?? null"
                :roster-href="today.tiles.roster?.href ?? null"
            />
            <!-- STK-60: the store request day reminder, inside KPJaya only, for whoever can send a store request (the
                 CA Supervisor, whose home is here). It goes away once the branch has sent. Last in the markup so the
                 home's grid rules (first child, card order) are unchanged; order -1 shows it above the cards. -->
            <div
                v-if="storeReminder"
                role="status"
                class="flex flex-wrap items-center gap-3 rounded-xl border border-info/25 bg-info-wash px-4 py-2.5 text-[13px]"
                style="order: -1; grid-column: 1 / -1"
                data-test="my-day-store-reminder"
            >
                <Info class="size-4 shrink-0 text-info" aria-hidden="true" />
                <span class="min-w-0 flex-1">{{ storeReminder.message }}</span>
                <Link
                    :href="storeReminder.href"
                    class="inline-flex min-h-11 items-center justify-center rounded-full border border-input bg-background px-4 text-[13px] font-medium hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    >Start a store request</Link
                >
            </div>
        </div>
        <div v-else class="space-main is-day">
            <RedZoneAlertBanner v-if="redZone !== null" :branch-id="redZone" />
            <PageHeader
                v-if="!directorHome"
                title="My day"
                data-test="my-day-head"
            />
            <DirectorDashboard
                v-if="directorHome"
                :home="directorHome"
                :name="page.props.auth.user?.name ?? ''"
                :timezone="today.time?.timezone ?? null"
            />
            <div
                v-if="directorCards"
                class="kpca"
                style="grid-column: 1 / -1"
                data-test="director-lower"
            >
                <div class="kpca-grid">
                    <div class="kpca-main kpca-s2">
                        <HomeCardView
                            :card="directorCards.approvals"
                            variant="main"
                        />
                    </div>
                    <div class="kpca-side">
                        <HomeCardView
                            v-for="c in directorCards.sides"
                            :key="c.key"
                            :card="c"
                            variant="side"
                        />
                    </div>
                </div>
            </div>
            <template v-if="!directorHome">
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
                    <p v-if="room" class="day-fact" data-test="day-room">
                        <span class="space-muted">My room today</span>
                        <strong v-if="room.name">{{ room.name }}</strong>
                        <Link v-else :href="room.href" class="text-link"
                            >No room chosen yet</Link
                        >
                    </p>
                    <p v-if="mmc" class="day-fact" data-test="day-mmc">
                        <Check
                            v-if="mmc.verified"
                            class="size-4 text-success"
                            aria-hidden="true"
                        />
                        <strong v-if="mmc.verified">MMC verified</strong>
                        <Link v-else :href="mmc.href" class="text-link">{{
                            mmc.set
                                ? 'MMC not verified yet'
                                : 'MMC number not set'
                        }}</Link>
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
                            >{{ l.title
                            }}<ArrowRight
                                class="day-pill-arrow"
                                aria-hidden="true"
                        /></Link>
                    </nav>
                </section>

                <SupervisorDesk
                    v-if="
                        supervisorHome &&
                        supervisorHome.approvals !== false &&
                        desk
                    "
                    :desk="desk"
                />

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

                <SupervisorCards
                    v-if="supervisorHome"
                    :home="supervisorHome"
                    :desk="supervisorHome.approvals === false ? null : desk"
                    :branch-today="branchToday"
                    :branch-watch="branchWatch"
                    :branch-money="branchMoney"
                />

                <WorkCards
                    v-if="workHome"
                    :home="workHome"
                    :panel-home="panelHome"
                    :store-home="storeHome"
                    :branch-money="branchMoney"
                />

                <StaffCards
                    v-if="staffHome"
                    :home="staffHome"
                    :hr-home="hrHome"
                    :branch-watch="branchWatch"
                    :for-you="forYou"
                    :totals-home="totalsHome"
                    :branch-money="branchMoney"
                />

                <DoctorCards
                    v-if="doctorHome"
                    :home="doctorHome"
                    :next="next"
                />

                <NextThings :next="next" />

                <template v-if="!moneyHome && !workHome">
                    <section
                        v-if="storeHome"
                        class="space-card shadow-card"
                        aria-labelledby="day-store"
                        data-test="day-store-work"
                    >
                        <h2 id="day-store">Store requests and orders</h2>
                        <ul class="space-list">
                            <li v-if="storeHome.requests">
                                <Link
                                    :href="storeHome.requests.href"
                                    class="space-row"
                                >
                                    <span class="space-row-text"
                                        ><span class="space-row-main"
                                            >Stock requests to prepare</span
                                        ></span
                                    >
                                    <span class="font-medium tabular-nums">{{
                                        storeHome.requests.count
                                    }}</span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                            <li v-if="storeHome.orders">
                                <Link
                                    :href="storeHome.orders.href"
                                    class="space-row"
                                >
                                    <span class="space-row-text"
                                        ><span class="space-row-main"
                                            >Purchase orders waiting for the
                                            Director</span
                                        ></span
                                    >
                                    <span class="font-medium tabular-nums">{{
                                        storeHome.orders.count
                                    }}</span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </template>

                <template v-if="!moneyHome && !supervisorHome">
                    <section
                        v-if="branchTiles.length"
                        class="space-card shadow-card"
                        aria-labelledby="day-branch"
                        data-test="day-branch-today"
                    >
                        <h2 id="day-branch">
                            {{ branchToday?.branchName }} today
                        </h2>
                        <ul class="space-tiles is-fill">
                            <li v-for="t in branchTiles" :key="t.key">
                                <component
                                    :is="t.href ? Link : 'div'"
                                    :href="t.href ?? undefined"
                                    class="space-tile"
                                >
                                    <strong :class="{ 'is-word': t.word }">{{
                                        t.value
                                    }}</strong>
                                    <span class="space-muted">{{
                                        t.label
                                    }}</span>
                                    <span v-if="t.note" class="space-muted">{{
                                        t.note
                                    }}</span>
                                </component>
                            </li>
                        </ul>
                    </section>
                </template>
            </template>

            <template v-if="!supervisorHome">
                <!-- The Director sees these approvals once, as "Needs your approval" in the lower row. -->
                <section
                    v-if="desk"
                    v-show="!directorHome"
                    class="space-card shadow-card"
                    :class="{ 'day-desk-first': moneyHome }"
                    aria-labelledby="day-desk"
                    data-test="day-desk"
                >
                    <h2 id="day-desk">Approvals on your desk</h2>
                    <p class="space-muted mb-4">
                        {{ desk.total }} waiting for your decision. You never
                        decide something you recorded yourself.
                    </p>
                    <ul class="space-list">
                        <li v-for="s in desk.sources" :key="s.label">
                            <Link :href="s.href" class="space-row">
                                <span class="space-row-text">
                                    <span class="space-row-main">{{
                                        s.label
                                    }}</span>
                                    <span class="space-row-sub"
                                        >{{ s.area
                                        }}<template v-if="s.oldest">
                                            · {{ s.oldest }}</template
                                        ></span
                                    >
                                </span>
                                <span class="font-medium tabular-nums">{{
                                    s.count
                                }}</span>
                                <ChevronRight
                                    class="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    </ul>
                    <Link
                        href="/approvals"
                        class="mt-2 inline-flex h-11 items-center justify-center rounded-md border border-input bg-background px-4 text-sm font-medium hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring lg:h-9"
                        >Open Approvals &amp; tasks</Link
                    >
                </section>
            </template>

            <MoneyCards
                v-if="moneyHome"
                :home="moneyHome"
                :finance-home="financeHome"
                :branch-today="branchToday"
                :clinic-home="clinicHome"
                :branch-money="branchMoney"
                :panel-home="panelHome"
                :bills-home="billsHome"
                :store-home="storeHome"
            />

            <template v-if="!directorHome">
                <section
                    v-if="forYou.length"
                    class="space-card shadow-card"
                    aria-labelledby="day-foryou"
                    data-test="day-for-you"
                >
                    <h2 id="day-foryou">For you</h2>
                    <ul class="space-list">
                        <li v-for="f in forYou" :key="f.kind + f.title">
                            <Link :href="f.href" class="space-row">
                                <span class="space-row-text">
                                    <span class="space-row-main">{{
                                        f.title
                                    }}</span>
                                    <span class="space-row-sub">{{
                                        f.detail
                                    }}</span>
                                </span>
                                <StatusBadge
                                    v-if="f.tone"
                                    :status="f.tone"
                                    :label="
                                        f.tone === 'red'
                                            ? 'Expired'
                                            : 'Expiring'
                                    "
                                    :tone="
                                        f.tone === 'red' ? 'danger' : 'warning'
                                    "
                                />
                                <ChevronRight
                                    class="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    </ul>
                </section>

                <template v-if="!moneyHome && !workHome">
                    <section
                        v-if="panelTiles.length"
                        class="space-card shadow-card"
                        aria-labelledby="day-panel-work"
                        data-test="day-panel-work"
                    >
                        <h2 id="day-panel-work">
                            Panel work at {{ panelHome?.branchName }}
                        </h2>
                        <ul class="space-tiles is-fill is-three">
                            <li v-for="t in panelTiles" :key="t.key">
                                <Link :href="t.href" class="space-tile">
                                    <strong>{{ t.value }}</strong>
                                    <span class="space-muted">{{
                                        t.label
                                    }}</span>
                                    <span
                                        v-if="t.amber"
                                        class="text-warning-strong"
                                        >Overdue claims need action</span
                                    >
                                </Link>
                            </li>
                        </ul>
                        <ul
                            v-if="financeHome && panelHome?.priceChanges"
                            class="space-list"
                        >
                            <li>
                                <Link
                                    :href="panelHome.priceChanges.href"
                                    class="space-row"
                                >
                                    <span class="space-row-text">
                                        <span class="space-row-main"
                                            >Panel price changes waiting</span
                                        >
                                    </span>
                                    <span class="font-medium tabular-nums">{{
                                        panelHome.priceChanges.count
                                    }}</span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </template>

                <template v-if="!moneyHome && !workHome">
                    <section
                        v-if="
                            !financeHome &&
                            (panelHome?.figures || panelHome?.priceChanges)
                        "
                        class="space-card shadow-card"
                        aria-labelledby="day-panel-figures"
                        data-test="day-panel-figures"
                    >
                        <h2 id="day-panel-figures">Panel figures</h2>
                        <ul class="space-list">
                            <li
                                v-for="r in financeHome
                                    ? []
                                    : (panelHome?.figures?.rows ?? [])"
                                :key="r.key"
                            >
                                <Link :href="r.href" class="space-row">
                                    <span class="space-row-text">
                                        <span class="space-row-main">{{
                                            r.label
                                        }}</span>
                                        <span
                                            v-if="r.over90"
                                            class="space-row-sub text-warning-strong"
                                            >{{ r.over90 }}</span
                                        >
                                    </span>
                                    <span class="font-medium tabular-nums">{{
                                        r.text
                                    }}</span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                            <li v-if="panelHome?.priceChanges">
                                <Link
                                    :href="panelHome.priceChanges.href"
                                    class="space-row"
                                >
                                    <span class="space-row-text">
                                        <span class="space-row-main"
                                            >Panel price changes waiting</span
                                        >
                                    </span>
                                    <span class="font-medium tabular-nums">{{
                                        panelHome.priceChanges.count
                                    }}</span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </template>

                <template v-if="!moneyHome">
                    <section
                        v-if="
                            clinicHome &&
                            (clinicHome.scope === 'all' ||
                                clinicHome.totals.staffOnShift !== null)
                        "
                        class="space-card shadow-card"
                        aria-labelledby="day-clinic"
                        data-test="day-clinic-now"
                    >
                        <h2 id="day-clinic">
                            {{
                                clinicHome.scope === 'all'
                                    ? 'Clinic overview, all branches'
                                    : (branchToday?.branchName ?? 'Branch') +
                                      ' right now'
                            }}
                        </h2>
                        <ul class="space-list">
                            <li v-if="clinicHome.totals.staffOnShift !== null">
                                <component
                                    :is="clinicHome.rosterHref ? Link : 'div'"
                                    :href="clinicHome.rosterHref ?? undefined"
                                    class="space-row"
                                >
                                    <span class="space-row-text"
                                        ><span class="space-row-main"
                                            >Staff on shift now</span
                                        ></span
                                    >
                                    <span class="font-medium tabular-nums">{{
                                        clinicHome.totals.staffOnShift
                                    }}</span>
                                </component>
                            </li>
                            <template v-if="clinicHome.scope === 'all'">
                                <li
                                    v-for="b in clinicHome.branches"
                                    :key="b.name"
                                >
                                    <div class="space-row">
                                        <span class="space-row-text">
                                            <span class="space-row-main">{{
                                                b.name
                                            }}</span>
                                            <span class="space-row-sub"
                                                >{{ b.withDoctor }} with a
                                                doctor<template
                                                    v-if="
                                                        b.averageWait !== null
                                                    "
                                                >
                                                    · average wait
                                                    {{ b.averageWait }}
                                                    min</template
                                                ></span
                                            >
                                        </span>
                                        <span class="font-medium tabular-nums"
                                            >{{ b.waiting }} waiting</span
                                        >
                                    </div>
                                </li>
                            </template>
                        </ul>
                    </section>
                </template>

                <template v-if="!staffHome">
                    <section
                        v-if="hrHome"
                        class="space-card shadow-card"
                        aria-labelledby="day-hr"
                        data-test="day-hr-week"
                    >
                        <h2 id="day-hr">HR this week</h2>
                        <ul class="space-list">
                            <li v-if="hrHome.roster">
                                <Link
                                    :href="hrHome.roster.href"
                                    class="space-row"
                                >
                                    <span class="space-row-text"
                                        ><span class="space-row-main"
                                            >Roster,
                                            {{ hrHome.roster.label }}</span
                                        ><span class="space-row-sub">{{
                                            hrHome.roster.status
                                        }}</span></span
                                    >
                                    <span class="font-medium tabular-nums"
                                        >{{ hrHome.roster.shortDays }}
                                        {{
                                            hrHome.roster.shortDays === 1
                                                ? 'day'
                                                : 'days'
                                        }}
                                        short</span
                                    >
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                            <li v-if="hrHome.credentialsDue">
                                <Link
                                    :href="hrHome.credentialsDue.href"
                                    class="space-row"
                                >
                                    <span class="space-row-text"
                                        ><span class="space-row-main"
                                            >Credentials due soon</span
                                        ></span
                                    >
                                    <span class="font-medium tabular-nums">{{
                                        hrHome.credentialsDue.count
                                    }}</span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                            <li v-if="hrHome.awayToday">
                                <Link
                                    :href="hrHome.awayToday.href"
                                    class="space-row"
                                >
                                    <span class="space-row-text"
                                        ><span class="space-row-main"
                                            >Away today</span
                                        ></span
                                    >
                                    <span class="font-medium tabular-nums">{{
                                        hrHome.awayToday.count
                                    }}</span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </template>

                <template v-if="!moneyHome && staffHome?.layout !== 'admin'">
                    <section
                        v-if="totalsHome && !financeHome"
                        class="space-card shadow-card"
                        aria-labelledby="day-totals"
                        data-test="day-clinic-totals"
                    >
                        <h2 id="day-totals">
                            Clinic totals, {{ totalsHome.month }}
                        </h2>
                        <ul class="space-list">
                            <li>
                                <Link :href="totalsHome.href" class="space-row">
                                    <span class="space-row-text"
                                        ><span class="space-row-main"
                                            >Sales this month, all
                                            branches</span
                                        ></span
                                    >
                                    <span class="font-medium tabular-nums">{{
                                        totalsHome.total
                                    }}</span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                            <li v-for="b in totalsHome.branches" :key="b.name">
                                <div class="space-row">
                                    <span class="space-row-text"
                                        ><span class="space-row-sub">{{
                                            b.name
                                        }}</span></span
                                    >
                                    <span class="font-medium tabular-nums">{{
                                        b.text
                                    }}</span>
                                </div>
                            </li>
                        </ul>
                    </section>
                </template>

                <template v-if="!moneyHome">
                    <section
                        v-if="billsHome"
                        class="space-card shadow-card"
                        aria-labelledby="day-bills"
                        data-test="day-supplier-bills"
                    >
                        <h2 id="day-bills">Supplier bills</h2>
                        <ul class="space-list">
                            <li>
                                <Link :href="billsHome.href" class="space-row">
                                    <span class="space-row-text"
                                        ><span class="space-row-main"
                                            >Bills waiting for approval</span
                                        ><span class="space-row-sub">{{
                                            billsHome.branchName
                                        }}</span></span
                                    >
                                    <span class="font-medium tabular-nums">{{
                                        billsHome.waiting
                                    }}</span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </template>

                <template v-if="!moneyHome">
                    <section
                        v-if="financeHome"
                        class="space-card shadow-card"
                        aria-labelledby="day-fin-money"
                        data-test="day-finance-money"
                    >
                        <h2 id="day-fin-money">Money today, all branches</h2>
                        <ul class="space-list">
                            <li v-for="r in financeRows" :key="r.key">
                                <Link :href="r.href" class="space-row">
                                    <span class="space-row-text">
                                        <span class="space-row-main">{{
                                            r.label
                                        }}</span>
                                        <span
                                            v-if="r.sub"
                                            class="space-row-sub text-warning-strong"
                                            >{{ r.sub }}</span
                                        >
                                    </span>
                                    <span class="font-medium tabular-nums">{{
                                        r.value
                                    }}</span>
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </template>

                <template v-if="!moneyHome">
                    <section
                        v-if="financeHome"
                        class="space-card shadow-card"
                        aria-labelledby="day-fin-target"
                        data-test="day-finance-target"
                    >
                        <h2 id="day-fin-target">
                            Clinic target, {{ financeHome.month }}
                        </h2>
                        <template v-if="financeHome.target">
                            <p class="space-muted">
                                {{ financeHome.target.achievedText }} of
                                {{ financeHome.target.targetText }}
                                ({{ financeHome.target.percent }}%)
                            </p>
                            <div
                                class="h-2 w-full overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                aria-label="Clinic target progress"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                :aria-valuenow="financeHome.target.percent"
                            >
                                <div
                                    class="h-full rounded-full bg-primary"
                                    :style="{
                                        width: financeHome.target.percent + '%',
                                    }"
                                ></div>
                            </div>
                        </template>
                        <p v-else class="space-muted">
                            No sales target is set for this month.
                        </p>
                        <ul class="space-list">
                            <li v-for="b in financeHome.branches" :key="b.name">
                                <div class="space-row">
                                    <span class="space-row-text">
                                        <span class="space-row-main">{{
                                            b.name
                                        }}</span>
                                        <span class="space-row-sub block"
                                            >{{ b.todayText }} today</span
                                        >
                                        <span class="space-row-sub block">{{
                                            (b.targetText
                                                ? 'Target ' + b.targetText
                                                : 'No target set') +
                                            (b.percent !== null
                                                ? ' · ' +
                                                  b.percent +
                                                  '% of target'
                                                : '')
                                        }}</span>
                                    </span>
                                    <span class="font-medium tabular-nums">{{
                                        b.monthText
                                    }}</span>
                                </div>
                            </li>
                        </ul>
                    </section>
                </template>

                <template v-if="!moneyHome">
                    <section
                        v-if="financeGo.length"
                        class="space-card shadow-card max-md:order-last"
                        aria-labelledby="day-fin-go"
                        data-test="day-finance-go"
                    >
                        <h2 id="day-fin-go">Go to</h2>
                        <ul class="space-list">
                            <li v-for="l in financeGo" :key="l.href">
                                <Link :href="l.href" class="space-row">
                                    <span class="space-row-text"
                                        ><span class="space-row-main">{{
                                            l.title
                                        }}</span></span
                                    >
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </template>

                <template
                    v-if="
                        !moneyHome &&
                        !supervisorHome &&
                        !workHome &&
                        staffHome?.layout !== 'admin'
                    "
                >
                    <section
                        v-if="moneyRows.length"
                        class="space-card shadow-card"
                        aria-labelledby="day-money"
                        data-test="day-branch-money"
                    >
                        <h2 id="day-money">
                            {{ branchToday?.branchName ?? 'Branch' }} money and
                            stock
                        </h2>
                        <ul class="space-list">
                            <li v-for="r in moneyRows" :key="r.key">
                                <Link :href="r.href" class="space-row">
                                    <span class="space-row-text">
                                        <span class="space-row-main">{{
                                            r.label
                                        }}</span>
                                        <span
                                            v-if="r.note"
                                            class="space-row-sub"
                                            >{{ r.note }}</span
                                        >
                                    </span>
                                    <span
                                        class="font-medium tabular-nums"
                                        :class="
                                            r.tone === 'amber'
                                                ? 'text-warning-strong'
                                                : ''
                                        "
                                        >{{ r.value }}</span
                                    >
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </section>
                </template>

                <template v-if="!moneyHome && !supervisorHome && !staffHome">
                    <section
                        v-if="watchRows.length"
                        class="space-card shadow-card"
                        aria-labelledby="day-watch"
                        data-test="day-branch-watch"
                    >
                        <h2 id="day-watch">Branch watch</h2>
                        <ul class="space-list">
                            <li v-for="r in watchRows" :key="r.key">
                                <Link :href="r.href" class="space-row">
                                    <span>{{ r.label }}</span>
                                    <span class="flex items-center gap-3">
                                        <span
                                            class="font-medium tabular-nums"
                                            >{{ r.count }}</span
                                        >
                                        <span class="text-sm text-link">{{
                                            r.action
                                        }}</span>
                                    </span>
                                </Link>
                            </li>
                        </ul>
                    </section>
                </template>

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
            </template>

            <section
                v-if="waiting && !desk"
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
            <p
                v-if="today.branchName"
                class="space-muted space-asof"
                data-test="day-live-asof"
            >
                <span
                    >As of {{ today.asOf
                    }}<template v-if="!liveNotice">
                        · updates about every 10 seconds</template
                    ></span
                >
                <span v-if="liveNotice" role="status"> · {{ liveNotice }}</span>
            </p>

            <section
                v-if="shortcuts.length && !financeHome"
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
