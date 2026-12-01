<script setup lang="ts">
import { computed } from 'vue';
import CaHome from '@/components/spaces/CaHome.vue';
import type { DoctorHome } from '@/components/spaces/DoctorCards.vue';
import type {
    HomeCard,
    HomeRow,
    HomeTile,
} from '@/components/spaces/HomeCardView.vue';
import type { NextBlock, NextThing } from '@/components/spaces/NextThings.vue';

// MYDAY-PORT (owner, 1 Dec 2026: My day must match the demo for every role): the demo's role homes (HomeDoctor, HomeMA, HomeSup,
// ...) all share the CA home's frame: the hero, one card beside it, a wide "right now" card, the work list, then My week and For
// you. This picks the role's cards from props My day already sends. Layout only: no figure is computed here beyond formatting,
// and a block the demo shows with data KPOne does not have is left out.
export type RoleHomeKey = 'doctor' | 'ma' | 'sup';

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
type Today = InstanceType<typeof CaHome>['$props'];
type Ctx = {
    next: NextBlock;
    forYou: Today['forYou'];
    heroLinks: Array<{ title: string; href: string }>;
    shortcuts: Array<{ title: string; href: string }>;
    room?: { name: string | null; href: string } | null;
    mmc?: { set: boolean; verified: boolean; href: string } | null;
    desk?: Desk;
    waiting?: {
        total: number;
        areas: Array<{ area: string; count: number }>;
    } | null;
    doctorHome?: DoctorHome | null;
    branchToday?: {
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
    branchWatch?: {
        staffOnShift: { count: number; href: string } | null;
        notReady: { count: number; href: string } | null;
    } | null;
    branchMoney?: {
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
    storeHome?: {
        branchName: string;
        requests: { count: number; href: string } | null;
        orders: { count: number; href: string } | null;
    } | null;
    billsHome?: { branchName: string; waiting: number; href: string } | null;
};

const props = defineProps<{
    role: RoleHomeKey;
    ctx: Ctx;
    greeting: string;
    date: string;
    branchName: string | null;
    ring: Today['ring'];
    week: Today['week'];
    station?: Today['station'];
    time: Today['time'];
    routine: Today['routine'];
    leaveText: string | null;
    leaveHref: string | null;
    rosterHref: string | null;
}>();

const c = computed(() => props.ctx);
const place = computed(() => props.branchName ?? '');
const plural = (n: number, one: string, many = `${one}s`) =>
    `${n} ${n === 1 ? one : many}`;
const ringgit = (sen: number) =>
    `RM ${(sen / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const waitChip = (m: number) =>
    m >= 60 ? 'is-red' : m >= 30 ? 'is-amber' : '';
const linkTo = (title: string) =>
    c.value.heroLinks.find((l) => l.title === title)?.href ?? null;

// Hero pills: the person's own quick links, then Clinic Management, so nothing the old home linked to is lost.
const links = computed(() => {
    const seen = new Set<string>();
    const out: Array<{ title: string; href: string }> = [];
    const room = c.value.room;

    for (const l of [
        ...c.value.heroLinks,
        ...(room && !room.name
            ? [{ title: 'Choose my room', href: room.href }]
            : []),
        ...c.value.shortcuts,
    ]) {
        if (!seen.has(l.href)) {
            seen.add(l.href);
            out.push(l);
        }
    }

    return out;
});

// A next-things row in the demo's tagged style; the button word follows the kind of work.
const thingRow = (t: NextThing, i: number): HomeRow => {
    const kind = t.notReady
        ? { tag: 'NR', cls: 'is-amber', btn: 'Open' }
        : ({
              call: { tag: 'Q', cls: 'is-grey', btn: 'Call in' },
              consult: { tag: 'Q', cls: 'is-red', btn: 'Call in' },
              held: { tag: 'Rx', cls: 'is-blue', btn: 'Resume' },
              dispense: { tag: 'Rx', cls: 'is-purple', btn: 'Hand over' },
              payment: { tag: 'RM', cls: 'is-green', btn: 'Collect' },
          }[t.kind] ?? { tag: 'Q', cls: 'is-grey', btn: 'Open' });

    return {
        key: `t${i}${t.href}`,
        tag: kind.tag,
        tagCls: kind.cls,
        title: t.title,
        sub: t.notReady ? `Not ready to call · ${t.notReady}` : t.detail,
        chip:
            t.minutes > 0
                ? `${t.minutes} min`
                : t.kind === 'payment'
                  ? 'Bill'
                  : null,
        chipCls:
            t.tone === 'red' ? 'is-bad' : t.tone === 'amber' ? 'is-warn' : '',
        btn: kind.btn,
        href: t.href,
    };
};

// "Waiting for my approval": the same counts the account button shows, for a role whose desk card is not on this home.
const waitingCard = computed<HomeCard | null>(() => {
    const w = c.value.waiting;

    if (!w || c.value.desk) {
        return null;
    }

    return {
        key: 'waiting',
        title: 'Waiting for me',
        count: w.total,
        href: '/approvals',
        hrefLabel: 'Approvals & tasks',
        rows: w.areas.map((a) => ({
            key: a.area,
            title: a.area,
            chip: String(a.count),
            href: '/approvals',
        })),
    };
});

// ---- Doctor (HomeDoctor) ----
const doctor = computed(() => {
    const next = c.value.next;
    const target = c.value.doctorHome?.target ?? null;
    const sales = next.sales;
    const consult = next.things
        .filter((t) => t.kind === 'consult')
        .slice()
        .sort((a, b) => b.minutes - a.minutes);
    const longest = consult[0]?.minutes ?? 0;
    const tiles: HomeTile[] = [
        {
            k: 'Waiting for me now',
            v: next.live?.myWaiting ?? 0,
            sub:
                (next.live?.myWaiting ?? 0) > 0
                    ? `longest ${longest} min`
                    : 'nobody waiting',
            dot:
                longest >= 60
                    ? '#ff3b30'
                    : longest >= 30
                      ? '#ff9f0a'
                      : '#34c759',
            pulse: true,
            warn: longest >= 30,
            href: linkTo('My queue'),
        },
    ];

    if (next.live && 'waiting' in next.live) {
        tiles.push({
            k: `Waiting at ${place.value}`,
            v: next.live.waiting,
            sub: 'all doctors',
            dot: '#ff9f0a',
        });
    }

    if (next.live && 'serving' in next.live) {
        tiles.push({
            k: 'With a doctor',
            v: next.live.serving,
            sub: 'being seen now',
            dot: '#007aff',
        });
    }

    const aside: HomeCard = {
        key: 'target',
        title: target ? `My target, ${target.month}` : 'My target',
        badge: 'Only you and your managers',
        ring: {
            pct: target?.percent ?? 0,
            text: target ? `${target.percent}%` : '–',
            sub: target ? 'of target' : undefined,
        },
        stat: {
            k: 'My sales this month',
            v: target?.doneText ?? '–',
            sub: target
                ? `of ${target.goalText} · net, after discounts`
                : 'No target set for you yet',
        },
        tiles:
            sales && sales.balanceSen !== null && !sales.reached
                ? [
                      {
                          k: 'Still to go',
                          v: ringgit(sales.balanceSen),
                          sub:
                              sales.daysLeft === null
                                  ? 'this month'
                                  : `${plural(sales.daysLeft, 'working day')} left`,
                          dot: '#007aff',
                      },
                  ]
                : [],
        foot: 'Only you and your managers see your target.',
    };
    const forYouExtra = c.value.mmc
        ? [
              {
                  kind: 'mmc',
                  title: 'My clinician credentials',
                  detail: c.value.mmc.verified
                      ? 'MMC number verified · read only'
                      : c.value.mmc.set
                        ? 'MMC not verified yet'
                        : 'MMC number not set',
                  href: c.value.mmc.href,
                  tone: c.value.mmc.verified ? 'green' : 'amber',
              },
          ]
        : [];
    const needs = next.things
        .filter(
            (t) =>
                t.kind === 'held' ||
                (t.kind === 'consult' &&
                    (t.urgent || t.triage?.zone === 'red')),
        )
        .map(thingRow);

    return {
        place: {
            k: 'My room today',
            v: c.value.room?.name ?? 'No room chosen yet',
        },
        aside,
        wide: [
            {
                key: 'patients',
                title: 'My patients right now',
                live: true,
                note: `Live · your own queue at ${place.value}, like My queue`,
                href: linkTo('My queue'),
                hrefLabel: 'Open my queue',
                tiles,
                listTitle: 'Waiting for me, longest first',
                listHint:
                    'Amber from 30 minutes, red from 60 · triage zone shown',
                rows: consult.map((t, i) => ({
                    key: `w${i}${t.href}`,
                    tag: t.title.split(' ')[0] ?? '',
                    title: t.title.split(' ').slice(1).join(' '),
                    sub: t.triage?.zone
                        ? `${t.triage.zone[0]?.toUpperCase()}${t.triage.zone.slice(1)} zone`
                        : t.notReady
                          ? `Not ready · ${t.notReady}`
                          : null,
                    chip: `Waiting ${t.minutes} min`,
                    chipCls: waitChip(t.minutes),
                    href: t.href,
                })),
                empty: 'Nobody is waiting for you right now. Your queue is on My queue.',
            },
        ] as HomeCard[],
        mains: [
            {
                key: 'needs',
                title: 'Needs me now',
                count: needs.length,
                note: 'Most urgent first · from your own queue',
                rows: needs,
                empty: 'Nothing needs you right now.',
                foot: 'The button opens My queue. A row clears by itself once the work is saved there.',
            },
        ] as HomeCard[],
        sides: [] as HomeCard[],
        forYou: [...c.value.forYou, ...forYouExtra],
    };
});

// ---- Medical assistant (HomeMA) ----
const ma = computed(() => {
    const live = c.value.next.live ?? {};
    const rows = c.value.next.things.map(thingRow);
    const tile = (
        key: string,
        k: string,
        sub: string,
        dot: string,
    ): HomeTile[] => (key in live ? [{ k, v: live[key], sub, dot }] : []);

    return {
        place: null,
        aside: null,
        wide: [
            {
                key: 'now',
                title: `Right now at ${place.value}`,
                live: true,
                note: 'Live · from the Registration and Queue boards',
                href: linkTo('Registration board'),
                hrefLabel: 'Open the board',
                tiles: [
                    ...tile('waiting', 'Waiting', 'at the branch', '#ff9f0a'),
                    ...tile(
                        'serving',
                        'With a doctor',
                        'being seen now',
                        '#007aff',
                    ),
                    ...tile(
                        'toDispense',
                        'Dispensary',
                        'medicine to prepare',
                        '#af52de',
                    ),
                    ...tile(
                        'awaitingPayment',
                        'To pay',
                        'on the Billing tab',
                        '#34c759',
                    ),
                ],
            },
        ] as HomeCard[],
        mains: [
            {
                key: 'now-list',
                title: 'Now',
                count: rows.length,
                note: `Most urgent first · from the boards at ${place.value}`,
                rows,
                empty: 'All clear for now. New work shows here as it arrives on the boards.',
                foot: 'The button opens the right board. A row clears by itself once the work is saved there.',
            },
        ] as HomeCard[],
        sides: [] as HomeCard[],
        forYou: c.value.forYou,
    };
});

// ---- CA supervisor (HomeSup) ----
const sup = computed(() => {
    const desk = c.value.desk ?? null;
    const b = c.value.branchToday;
    const w = c.value.branchWatch;
    const m = c.value.branchMoney;
    const tiles: HomeTile[] = [];

    if (b?.patientsToday) {
        tiles.push({
            k: 'Patients today',
            v: b.patientsToday.today,
            sub: `${b.patientsToday.lastWeek} at this time last week`,
            dot: '#007aff',
            href: b.patientsToday.href,
        });
    }

    if (b?.averageWait) {
        tiles.push({
            k: 'Average wait',
            v:
                b.averageWait.minutes === null
                    ? '–'
                    : `${b.averageWait.minutes} min`,
            sub: 'registration to Call In',
            dot: '#34c759',
        });
    }

    if (desk) {
        tiles.push({
            k: 'Waiting for my approval',
            v: desk.total,
            sub: 'on your desk',
            dot: '#ff9f0a',
            warn: desk.total > 0,
            href: desk.sources[0]?.href ?? null,
        });
    }

    if (b?.cashYesterday) {
        tiles.push({
            k: "Yesterday's cash closing",
            v: b.cashYesterday.text,
            sub: 'cash closing',
            dot: '#ff9f0a',
            warn: b.cashYesterday.status !== 'closed',
            href: b.cashYesterday.href,
        });
    }

    const watch: HomeRow[] = [];

    if (m?.reorder) {
        watch.push({
            key: 'reorder',
            title: 'Low stock',
            sub: `${plural(m.reorder.count, 'item')} at or below reorder level`,
            tone: m.reorder.count > 0 ? 'amber' : 'green',
            btn: 'Open',
            href: m.reorder.href,
        });
    }

    if (w?.staffOnShift) {
        watch.push({
            key: 'staff',
            title: 'Staff on shift',
            sub: plural(w.staffOnShift.count, 'person', 'people'),
            tone: 'green',
            btn: 'View',
            href: w.staffOnShift.href,
        });
    }

    if (w?.notReady) {
        watch.push({
            key: 'notready',
            title: 'Not ready to call',
            sub: plural(w.notReady.count, 'patient'),
            tone: w.notReady.count > 0 ? 'amber' : 'green',
            btn: 'View',
            href: w.notReady.href,
        });
    }

    const nextRows = c.value.next.things.map(thingRow);
    const mains: HomeCard[] = [
        {
            key: 'watch',
            title: 'Branch watch',
            count: watch.length,
            note: `Things to keep an eye on at ${place.value}`,
            rows: watch,
            empty: 'Nothing to watch right now.',
        },
    ];

    if (nextRows.length) {
        mains.push({
            key: 'next',
            title: 'Your next things',
            count: nextRows.length,
            note: `Most urgent first · from the boards at ${place.value}`,
            rows: nextRows,
        });
    }

    const moneyTiles: HomeTile[] = [];

    if (m?.cash) {
        moneyTiles.push({
            k: `Cash differences ${m.cash.month}`,
            v: m.cash.text,
            sub: `${plural(m.cash.days, 'day')} with a difference`,
            dot: '#ff9f0a',
            warn: m.cash.direction === 'short',
            href: m.cash.href,
        });
    }

    if (m?.expiring) {
        moneyTiles.push({
            k: `Batches expiring within ${m.expiring.windowDays} days`,
            v: m.expiring.count,
            sub: 'quantities only, no cost',
            dot: '#ff9f0a',
            warn: m.expiring.count > 0,
            href: m.expiring.href,
        });
    }

    const storeRows: HomeRow[] = [];
    const s = c.value.storeHome;

    if (s?.requests) {
        storeRows.push({
            key: 'requests',
            title: 'Stock requests to prepare',
            chip: String(s.requests.count),
            href: s.requests.href,
        });
    }

    if (s?.orders) {
        storeRows.push({
            key: 'orders',
            title: 'Purchase orders waiting for the Director',
            chip: String(s.orders.count),
            href: s.orders.href,
        });
    }

    if (c.value.billsHome) {
        storeRows.push({
            key: 'bills',
            title: 'Supplier bills waiting for approval',
            chip: String(c.value.billsHome.waiting),
            href: c.value.billsHome.href,
        });
    }

    const sides: HomeCard[] = [];

    if (moneyTiles.length) {
        sides.push({
            key: 'money',
            title: 'Branch money and stock',
            note: `${place.value} only`,
            tiles: moneyTiles,
            foot: 'No sales, targets or claims: this home holds no report or Panel summary permission.',
        });
    }

    if (storeRows.length) {
        sides.push({
            key: 'store',
            title: 'Store and supplier bills',
            rows: storeRows,
        });
    }

    return {
        place: null,
        aside: {
            key: 'desk',
            title: 'Approvals on your desk',
            ring: { pct: 0, text: String(desk?.total ?? 0), sub: 'waiting' },
            note: desk?.total
                ? `${desk.total} waiting · oldest first`
                : 'Nothing is waiting for your decision.',
            rows: (desk?.sources ?? []).map((src) => ({
                key: src.area + src.label,
                title: src.label,
                sub: `${src.count} waiting${src.oldest ? ` · oldest ${src.oldest}` : ''}`,
                btn: 'Review',
                href: src.href,
            })),
            foot: 'The button opens the right desk. A row clears by itself once it is decided there.',
        } as HomeCard,
        wide: [
            {
                key: 'branch',
                title: `${place.value} today`,
                live: true,
                note: 'Live · from the Registration and Queue boards',
                href: linkTo('Registration board'),
                hrefLabel: 'Open the board',
                tiles,
            },
        ] as HomeCard[],
        mains,
        sides,
        forYou: c.value.forYou,
    };
});

const view = computed(() => {
    const v = { doctor, ma, sup }[props.role].value;
    const waiting = waitingCard.value;

    return waiting ? { ...v, sides: [waiting, ...v.sides] } : v;
});
const roleLabel = computed(
    () =>
        ({
            doctor: 'Resident doctor',
            ma: 'Medical assistant',
            sup: 'CA supervisor',
        })[props.role],
);
</script>

<template>
    <CaHome
        :greeting="greeting"
        :date="date"
        :branch-name="branchName"
        :ring="ring"
        :week="week"
        :station="station"
        :time="time"
        :links="links"
        :routine="routine"
        :now="null"
        :next="ctx.next"
        :leave="null"
        :leave-text="leaveText"
        :leave-href="leaveHref"
        :roster-href="rosterHref"
        :for-you="view.forYou"
        :role-label="roleLabel"
        :place="view.place"
        :aside="view.aside"
        :wide="view.wide"
        :mains="view.mains"
        :sides="view.sides"
        :data-test="`role-home-${role}`"
    />
</template>
