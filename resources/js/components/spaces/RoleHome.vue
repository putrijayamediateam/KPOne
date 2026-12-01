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
export type RoleHomeKey =
    | 'doctor'
    | 'ma'
    | 'sup'
    | 'bm'
    | 'fin'
    | 'aa'
    | 'panel'
    | 'store'
    | 'hr'
    | 'admin'
    | 'office';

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
    clinicHome?: {
        totals: {
            waiting: number;
            withDoctor: number;
            averageWait: number | null;
            staffOnShift: number | null;
        };
        queueHref: string | null;
    } | null;
    totalsHome?: {
        month: string;
        total: string;
        branches: Array<{ name: string; text: string }>;
        href: string;
    } | null;
    panelHome?: {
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
    hrHome?: {
        roster: {
            label: string;
            status: string;
            shortDays: number;
            href: string;
        } | null;
        credentialsDue: { count: number; href: string } | null;
        awayToday: { count: number; href: string } | null;
    } | null;
    financeHome?: {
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

// ---- Shared pieces of the money, stock and Panel homes ----
// The approvals card beside the hero (HomeBM "Needs your decision", HomeFin "Waiting for you"): the desk's sources when the
// person has a desk, else the approval counts the account button shows.
const approvalsAside = (title: string): HomeCard => {
    const desk = c.value.desk ?? null;
    const w = c.value.waiting ?? null;
    const total = desk?.total ?? w?.total ?? 0;
    const rows: HomeRow[] = desk
        ? desk.sources.map((src) => ({
              key: src.area + src.label,
              title: src.label,
              sub: `${src.count} waiting${src.oldest ? ` · oldest ${src.oldest}` : ''}`,
              btn: 'Review',
              href: src.href,
          }))
        : (w?.areas ?? []).map((a) => ({
              key: a.area,
              title: a.area,
              sub: `${a.count} waiting`,
              btn: 'Review',
              href: '/approvals',
          }));

    return {
        key: 'approvals',
        title,
        ring: { pct: 0, text: String(total), sub: 'waiting' },
        note: total
            ? `${total} waiting · oldest first`
            : 'Nothing is waiting for your decision.',
        rows,
        foot: 'The button opens the right desk. You never decide something you recorded yourself.',
    };
};
const figureTiles = (): HomeTile[] =>
    (c.value.panelHome?.figures?.rows ?? []).map((r) => ({
        k: r.label,
        v: r.text,
        sub: r.over90 ?? 'Panel summary',
        dot: '#5ac8fa',
        warn: !!r.over90,
        href: r.href,
    }));
const stockRows = (): HomeRow[] => {
    const m = c.value.branchMoney;
    const rows: HomeRow[] = [];

    if (m?.cash) {
        rows.push({
            key: 'cash',
            title: `Cash differences ${m.cash.month}`,
            sub: `${m.cash.text} · ${plural(m.cash.days, 'day')} with a difference`,
            tone: m.cash.direction === 'short' ? 'amber' : 'green',
            btn: 'Open',
            href: m.cash.href,
        });
    }

    if (m?.reorder) {
        rows.push({
            key: 'reorder',
            title: 'Low stock',
            sub: `${plural(m.reorder.count, 'item')} at or below reorder level`,
            tone: m.reorder.count > 0 ? 'amber' : 'green',
            btn: 'Open',
            href: m.reorder.href,
        });
    }

    if (m?.expiring) {
        rows.push({
            key: 'expiring',
            title: `Batches expiring within ${m.expiring.windowDays} days`,
            sub: `${plural(m.expiring.count, 'batch', 'batches')} · quantities only, no cost`,
            tone: m.expiring.count > 0 ? 'amber' : 'green',
            btn: 'Open',
            href: m.expiring.href,
        });
    }

    return rows;
};
const totalsCard = (): HomeCard | null => {
    const t = c.value.totalsHome;

    return t
        ? {
              key: 'totals',
              title: 'Clinic totals',
              note: `Sales ${t.month} · all branches`,
              href: t.href,
              hrefLabel: 'Sales',
              tiles: [
                  {
                      k: `Sales ${t.month}`,
                      v: t.total,
                      sub: 'invoices, incl. Panel share',
                      dot: '#007aff',
                      href: t.href,
                  },
              ],
              rows: t.branches.map((b) => ({
                  key: b.name,
                  title: b.name,
                  chip: b.text,
              })),
          }
        : null;
};

// ---- Branch manager (HomeBM) ----
const bm = computed(() => {
    const b = c.value.branchToday;
    const clinic = c.value.clinicHome;
    const unclaimed = c.value.panelHome?.figures?.rows.find(
        (r) => r.key === 'unclaimed',
    );
    const tiles: HomeTile[] = [];

    if (b?.patientsToday) {
        tiles.push({
            k: 'Patients this month',
            v: b.patientsToday.thisMonth.toLocaleString('en-MY'),
            sub: `${b.patientsToday.today} today`,
            dot: '#007aff',
            href: b.patientsToday.href,
        });
    }

    if (clinic) {
        tiles.push({
            k: 'Waiting now',
            v: clinic.totals.waiting,
            sub: `${clinic.totals.withDoctor} with a doctor`,
            dot: '#ff9f0a',
            href: clinic.queueHref,
        });
    }

    if (unclaimed) {
        tiles.push({
            k: 'Panel still to claim',
            v: unclaimed.text,
            sub: unclaimed.over90 ?? 'approved, not claimed yet',
            dot: '#5ac8fa',
            href: unclaimed.href,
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

    const watch = stockRows();
    const nr = c.value.branchWatch?.notReady;

    if (nr) {
        watch.push({
            key: 'notready',
            title: 'Not ready to call',
            sub: plural(nr.count, 'patient'),
            tone: nr.count > 0 ? 'amber' : 'green',
            btn: 'View',
            href: nr.href,
        });
    }

    const sides: HomeCard[] = [];
    const figures = figureTiles().filter((t) => t.k !== unclaimed?.label);

    if (figures.length) {
        sides.push({
            key: 'panel',
            title: 'Panel figures',
            note: 'Panel summary',
            href: c.value.panelHome?.figures?.href ?? null,
            hrefLabel: 'Report',
            tiles: figures,
        });
    }

    const totals = totalsCard();

    if (totals) {
        sides.push(totals);
    }

    return {
        place: null,
        aside: approvalsAside('Needs your decision'),
        wide: [
            {
                key: 'branch',
                title: `${place.value} this month`,
                live: true,
                note: 'From the boards and your branch reports',
                href: clinic?.queueHref ?? null,
                hrefLabel: 'Queue board',
                tiles,
            },
        ] as HomeCard[],
        mains: [
            {
                key: 'watch',
                title: 'Branch watch',
                count: watch.length,
                note: `Things to keep an eye on at ${place.value}`,
                rows: watch,
                empty: 'Nothing to watch right now.',
            },
        ] as HomeCard[],
        sides,
        forYou: c.value.forYou,
    };
});

// ---- Finance manager (HomeFin) ----
const fin = computed(() => {
    const f = c.value.financeHome;
    const wide: HomeCard[] = [];
    const sides: HomeCard[] = [];
    const mains: HomeCard[] = [];

    if (f) {
        const tiles: HomeTile[] = [
            {
                k: 'Sales so far today',
                v: f.money.salesToday.text,
                sub: 'finalised invoices',
                dot: '#34c759',
                href: f.money.salesToday.href,
            },
            {
                k: `Sales ${f.month}`,
                v: f.money.salesMonth.text,
                sub: 'this month so far',
                dot: '#007aff',
                href: f.money.salesMonth.href,
            },
            {
                k: 'Panel outstanding',
                v: f.money.panelOwed.text,
                sub: f.money.panelOwed.over90 ?? 'none over 90 days',
                dot: '#5ac8fa',
                warn: !!f.money.panelOwed.over90,
                href: f.money.panelOwed.href,
            },
            {
                k: 'Day closes to approve',
                v: f.money.daysToApprove.count,
                sub: 'cash closings waiting',
                dot: '#ff9f0a',
                warn: f.money.daysToApprove.count > 0,
                href: f.money.daysToApprove.href,
            },
        ];

        if (c.value.billsHome) {
            tiles.push({
                k: 'Supplier bills waiting',
                v: c.value.billsHome.waiting,
                sub: 'to record or approve',
                dot: '#af52de',
                href: c.value.billsHome.href,
            });
        }

        wide.push({
            key: 'money',
            title: 'Money today',
            live: true,
            note: `All branches · ${f.month} · receipt date`,
            tiles,
        });
        wide.push({
            key: 'targets',
            title: 'Branch money and targets',
            note: f.target
                ? `All branches · ${f.target.achievedText} of ${f.target.targetText} (${f.target.percent}%)`
                : `All branches · ${f.month}`,
            tiles: f.branches.map((br) => ({
                k: br.name,
                v: br.monthText,
                sub: `Today ${br.todayText} · ${br.percent === null ? 'No target set' : `${br.percent}% of ${br.targetText}`}`,
                dot: '#007aff',
            })),
        });
    }

    const panelRows: HomeRow[] = (c.value.panelHome?.figures?.rows ?? []).map(
        (r) => ({
            key: r.key,
            title: r.label,
            sub: r.over90,
            chip: r.text,
            btn: 'Open',
            href: r.href,
        }),
    );

    if (panelRows.length) {
        mains.push({
            key: 'panel',
            title: 'Panel outstanding',
            href: c.value.panelHome?.figures?.href ?? null,
            hrefLabel: 'Panel summary',
            rows: panelRows,
        });
    }

    const watch = stockRows();
    const s = c.value.storeHome;

    if (s?.orders) {
        watch.push({
            key: 'orders',
            title: 'Purchase orders waiting',
            sub: `${s.orders.count} for the Director`,
            tone: 'blue',
            href: s.orders.href,
        });
    }

    if (f?.payLater) {
        watch.push({
            key: 'later',
            title: `Pay later overdue (${f.payLater.overdueCount})`,
            sub: f.payLater.overdueText,
            tone: f.payLater.overdueCount > 0 ? 'amber' : 'green',
            href: f.payLater.href,
        });
    }

    if (watch.length) {
        sides.push({ key: 'watch', title: 'Watch', rows: watch });
    }

    const own = f?.links ?? [];
    const go = [
        ...own,
        ...c.value.shortcuts.filter((l) => !own.some((x) => x.href === l.href)),
    ];

    if (go.length) {
        sides.push({
            key: 'go',
            title: 'Go to',
            rows: go.map((l) => ({
                key: l.href,
                title: l.title,
                href: l.href,
            })),
        });
    }

    return {
        place: null,
        aside: approvalsAside('Waiting for you'),
        wide,
        mains,
        sides,
        forYou: c.value.forYou,
    };
});

// ---- Account assistant (HomeAA) ----
const aa = computed(() => {
    const bills = c.value.billsHome;
    const p = c.value.panelHome?.figures;
    const tiles: HomeTile[] = bills
        ? [
              {
                  k: 'Supplier bills waiting',
                  v: bills.waiting,
                  sub: 'to record or approve',
                  dot: '#af52de',
                  href: bills.href,
              },
          ]
        : [];
    const read: HomeRow[] = p
        ? [
              {
                  key: 'panel',
                  title: 'Panel summary',
                  sub: 'claims open and outstanding',
                  btn: 'Open',
                  href: p.href,
              },
          ]
        : [];

    return {
        place: null,
        aside: {
            key: 'record',
            title: 'To record',
            ring: {
                pct: 0,
                text: String(bills?.waiting ?? 0),
                sub: 'waiting',
            },
            note: bills?.waiting
                ? `${plural(bills.waiting, 'supplier bill')} waiting`
                : 'Nothing waiting for you to record.',
            rows: bills
                ? [
                      {
                          key: 'bills',
                          title: 'Supplier bills',
                          sub: `${bills.waiting} waiting · all branches`,
                          btn: 'Record',
                          href: bills.href,
                      },
                  ]
                : [],
            foot: 'A recorded bill goes to Finance to check. You record; you do not approve or pay.',
        } as HomeCard,
        wide: [
            {
                key: 'bills',
                title: 'Your bills and figures',
                note: 'Supplier bills and Panel figures · view only',
                tiles: [...tiles, ...figureTiles()],
            },
        ] as HomeCard[],
        mains: [
            {
                key: 'read',
                title: 'Read only',
                rows: [...read, ...stockRows()],
                empty: 'Nothing to read right now.',
            },
        ] as HomeCard[],
        sides: [] as HomeCard[],
        forYou: c.value.forYou,
    };
});

// ---- Panel officer (HomePanel) ----
const panel = computed(() => {
    const ph = c.value.panelHome;
    const w = ph?.work ?? null;
    const today: HomeRow[] = [];
    const tiles: HomeTile[] = [];

    if (w) {
        today.push(
            {
                key: 'claim',
                title: 'Create claims',
                sub: `${plural(w.toClaim.count, 'invoice')} to claim`,
                btn: 'Open',
                href: w.toClaim.href,
            },
            {
                key: 'overdue',
                title: 'Overdue claims',
                sub: plural(w.overdue.count, 'claim'),
                btn: 'Open',
                href: w.overdue.href,
            },
        );
        tiles.push(
            {
                k: 'Invoices to claim',
                v: w.toClaim.count,
                sub: 'approved, no claim yet',
                dot: '#007aff',
                href: w.toClaim.href,
            },
            {
                k: 'Overdue claims',
                v: w.overdue.count,
                sub: 'past the Panel due date',
                dot: '#ff9f0a',
                warn: w.overdue.count > 0,
                href: w.overdue.href,
            },
        );

        if (w.followUp) {
            today.push({
                key: 'follow',
                title: 'Follow up',
                sub: plural(w.followUp.count, 'claim'),
                btn: 'Open',
                href: w.followUp.href,
            });
            tiles.push({
                k: 'To follow up',
                v: w.followUp.count,
                sub: 'no reply yet',
                dot: '#5ac8fa',
                href: w.followUp.href,
            });
        }
    }

    if (ph?.priceChanges) {
        tiles.push({
            k: 'Price changes waiting',
            v: ph.priceChanges.count,
            sub: 'Panel price changes',
            dot: '#af52de',
            href: ph.priceChanges.href,
        });
    }

    const panels: HomeRow[] = ph?.priceChanges
        ? [
              {
                  key: 'price',
                  tag: 'PC',
                  tagCls: 'is-purple',
                  title: 'Price changes',
                  sub: `${ph.priceChanges.count} waiting · see Panel price changes`,
                  btn: 'Open',
                  href: ph.priceChanges.href,
              },
          ]
        : [];
    const figures = figureTiles();
    const branch = ph?.branchName ?? place.value;
    const sides: HomeCard[] = figures.length
        ? [
              {
                  key: 'figures',
                  title: 'Panel figures',
                  note: `${branch} · Panel only`,
                  href: ph?.figures?.href ?? null,
                  hrefLabel: 'Reports',
                  tiles: figures,
              },
          ]
        : [];

    return {
        place: null,
        aside: {
            key: 'today',
            title: 'Today',
            ring: {
                pct: 0,
                text: String(w?.toClaim.count ?? 0),
                sub: 'to claim',
            },
            note: w ? `${plural(w.toClaim.count, 'invoice')} to claim` : null,
            rows: today,
            empty: 'No Panel work for you today.',
            foot: 'Each one clears once the work is saved on the Panel page.',
        } as HomeCard,
        wide: [
            {
                key: 'work',
                title: `Panel work at ${branch}`,
                note: 'Panel claims and payments only',
                tiles,
            },
        ] as HomeCard[],
        mains: [
            {
                key: 'panels',
                title: 'Panels',
                count: panels.length,
                note: 'Visit limits and price changes',
                rows: panels,
                empty: 'No Panel price change is waiting.',
            },
        ] as HomeCard[],
        sides,
        forYou: c.value.forYou,
    };
});

// ---- Store admin (HomeStore) ----
const store = computed(() => {
    const s = c.value.storeHome;
    const m = c.value.branchMoney;
    const asideRows: HomeRow[] = [];
    const tiles: HomeTile[] = [];

    if (s?.requests) {
        asideRows.push({
            key: 'requests',
            title: 'Stock requests to prepare',
            sub: plural(s.requests.count, 'request'),
            btn: 'Prepare',
            href: s.requests.href,
        });
    }

    if (s?.orders) {
        asideRows.push({
            key: 'orders',
            title: 'Purchase orders waiting for the Director',
            sub: plural(s.orders.count, 'order'),
            btn: 'Open',
            href: s.orders.href,
        });
    }

    if (m?.reorder) {
        tiles.push({
            k: 'Items below reorder level',
            v: m.reorder.count,
            sub: 'not already on order',
            dot: '#ff9f0a',
            warn: m.reorder.count > 0,
            href: m.reorder.href,
        });
    }

    if (s?.orders) {
        tiles.push({
            k: 'POs waiting for the Director',
            v: s.orders.count,
            sub: 'you prepare; the Director approves',
            dot: '#007aff',
            href: s.orders.href,
        });
    }

    if (m?.expiring) {
        tiles.push({
            k: `Batches expiring within ${m.expiring.windowDays} days`,
            v: m.expiring.count,
            sub: 'quantities only',
            dot: '#ff3b30',
            warn: m.expiring.count > 0,
            href: m.expiring.href,
        });
    }

    return {
        place: null,
        aside: {
            key: 'requests',
            title: 'Requests and orders',
            ring: {
                pct: 0,
                text: String(s?.requests?.count ?? 0),
                sub: 'requests',
            },
            note: 'You prepare; the branch receives and checks.',
            rows: asideRows,
            empty: 'No request or order is waiting.',
        } as HomeCard,
        wide: [
            {
                key: 'store',
                title: 'Store now',
                note: 'Stock only · no sales money',
                href: s?.requests?.href ?? s?.orders?.href ?? null,
                hrefLabel: 'Open Inventory',
                tiles,
            },
        ] as HomeCard[],
        mains: [
            {
                key: 'purchasing',
                title: 'Purchasing',
                note: 'You prepare; the Director approves every PO',
                rows: stockRows(),
                empty: 'Nothing to buy right now.',
            },
        ] as HomeCard[],
        sides: [] as HomeCard[],
        forYou: c.value.forYou,
    };
});

// ---- Office homes (HomeHR, HomeAdm, HomeOffice) ----
// "Read today" beside the hero and "To read" below: the memos, SOPs, credentials and claims For you already lists.
const readRows = (): HomeRow[] =>
    c.value.forYou.map((f) => ({
        key: f.kind + f.title,
        tag:
            (
                {
                    read: 'ME',
                    credential: 'CR',
                    claim: 'SC',
                    mmc: 'MC',
                } as Record<string, string>
            )[f.kind] ?? 'ME',
        tagCls:
            f.tone === 'red'
                ? 'is-red'
                : f.tone === 'amber'
                  ? 'is-amber'
                  : 'is-blue',
        title: f.title,
        sub: f.detail,
        btn: 'Open',
        href: f.href,
    }));
const readAside = (): HomeCard => {
    const rows = readRows();

    return {
        key: 'read',
        title: 'Read today',
        ring: { pct: 0, text: String(rows.length), sub: 'to read' },
        note: rows.length
            ? `${rows.length} left · next: ${rows[0]?.title}`
            : 'Nothing for you to read or renew.',
        rows: rows.map((r) => ({ ...r, tag: undefined })),
    };
};
const shortcutsCard = (): HomeCard | null =>
    c.value.shortcuts.length
        ? {
              key: 'shortcuts',
              title: 'Shortcuts',
              rows: c.value.shortcuts.map((l) => ({
                  key: l.href,
                  title: l.title,
                  href: l.href,
              })),
          }
        : null;
const toReadCard = (): HomeCard => {
    const rows = readRows();

    return {
        key: 'to-read',
        title: 'To read',
        count: rows.length,
        note: 'Memos, SOPs and renewals sent to you',
        rows,
        empty: 'Nothing for you to read or renew.',
        foot: 'The button opens the right page. A row clears by itself once it is read there.',
    };
};

// HomeHR
const hr = computed(() => {
    const h = c.value.hrHome;
    const tiles: HomeTile[] = [];
    const rows: HomeRow[] = [];

    if (h?.roster) {
        tiles.push({
            k: `Roster ${h.roster.label}`,
            v: h.roster.shortDays,
            sub:
                h.roster.shortDays > 0
                    ? 'days short of staff'
                    : h.roster.status,
            dot: '#007aff',
            warn: h.roster.shortDays > 0,
            href: h.roster.href,
        });
        rows.push({
            key: 'roster',
            tag: 'RO',
            tagCls: 'is-blue',
            title: `Roster ${h.roster.label}`,
            sub: h.roster.status,
            btn: 'Open',
            href: h.roster.href,
        });
    }

    if (h?.credentialsDue) {
        tiles.push({
            k: 'Credentials due',
            v: h.credentialsDue.count,
            sub: 'renewals coming up',
            dot: '#ff9f0a',
            warn: h.credentialsDue.count > 0,
            href: h.credentialsDue.href,
        });
        rows.push({
            key: 'credentials',
            tag: 'CR',
            tagCls: 'is-amber',
            title: 'Staff credentials',
            sub: `${plural(h.credentialsDue.count, 'renewal')} due`,
            btn: 'Open',
            href: h.credentialsDue.href,
        });
    }

    if (h?.awayToday) {
        tiles.push({
            k: 'Away today',
            v: h.awayToday.count,
            sub: 'on approved leave',
            dot: '#af52de',
            href: h.awayToday.href,
        });
        rows.push({
            key: 'away',
            tag: 'LV',
            tagCls: 'is-purple',
            title: 'Leave calendar',
            sub: `${plural(h.awayToday.count, 'person', 'people')} away today`,
            btn: 'Open',
            href: h.awayToday.href,
        });
    }

    return {
        place: null,
        aside: approvalsAside('To decide'),
        wide: [
            {
                key: 'glance',
                title: 'HR at a glance',
                note: 'All branches · people figures only, no branch money',
                href: h?.roster?.href ?? null,
                hrefLabel: 'Roster planner',
                tiles,
            },
        ] as HomeCard[],
        mains: [
            {
                key: 'desk',
                title: 'HR desk',
                count: rows.length,
                note: 'Dates and renewals you set in KPOne HR',
                rows,
                empty: 'Nothing coming up.',
            },
        ] as HomeCard[],
        sides: [] as HomeCard[],
        forYou: c.value.forYou,
    };
});

// HomeAdm
const admin = computed(() => {
    const t = c.value.totalsHome;
    const m = c.value.branchMoney;
    const tiles: HomeTile[] = [];

    if (t) {
        tiles.push({
            k: `Sales ${t.month}`,
            v: t.total,
            sub: 'invoices, incl. Panel share',
            dot: '#007aff',
            href: t.href,
        });

        for (const b of t.branches) {
            tiles.push({
                k: b.name,
                v: b.text,
                sub: `sales ${t.month}`,
                dot: '#5ac8fa',
                href: t.href,
            });
        }
    }

    if (m?.reorder) {
        tiles.push({
            k: 'Items at or below reorder level',
            v: m.reorder.count,
            sub: 'dispensary and store',
            dot: '#ff9f0a',
            href: m.reorder.href,
        });
    }

    if (m?.expiring) {
        tiles.push({
            k: `Batches expiring within ${m.expiring.windowDays} days`,
            v: m.expiring.count,
            sub: 'quantities only, no cost',
            dot: '#ff3b30',
            href: m.expiring.href,
        });
    }

    const short = shortcutsCard();

    return {
        place: null,
        aside: readAside(),
        wide: tiles.length
            ? ([
                  {
                      key: 'totals',
                      title: 'Clinic totals',
                      note: 'All branches · totals only, no targets, claims, cash or cost',
                      href: t?.href ?? null,
                      hrefLabel: 'Reports',
                      tiles,
                  },
              ] as HomeCard[])
            : ([] as HomeCard[]),
        mains: [toReadCard()],
        sides: short ? [short] : ([] as HomeCard[]),
        forYou: c.value.forYou,
        hideForYou: true,
    };
});

// HomeOffice (Technical Admin, Marketing, Business Development, and any role with no home of its own)
const office = computed(() => {
    const short = shortcutsCard();

    return {
        place: null,
        aside: readAside(),
        wide: [] as HomeCard[],
        mains: [toReadCard()],
        sides: short ? [short] : ([] as HomeCard[]),
        forYou: c.value.forYou,
        hideForYou: true,
    };
});

const view = computed(() => {
    type View = {
        place: { k: string; v: string } | null;
        aside: HomeCard | null;
        wide: HomeCard[];
        mains: HomeCard[];
        sides: HomeCard[];
        forYou: Ctx['forYou'];
        hideForYou?: boolean;
    };
    const v: View = {
        doctor,
        ma,
        sup,
        bm,
        fin,
        aa,
        panel,
        store,
        hr,
        admin,
        office,
    }[props.role].value;
    const waiting = waitingCard.value;

    return waiting ? { ...v, sides: [waiting, ...v.sides] } : v;
});
const roleLabel = computed(
    () =>
        ({
            doctor: 'Resident doctor',
            ma: 'Medical assistant',
            sup: 'CA supervisor',
            bm: 'Branch manager',
            fin: 'Finance manager',
            aa: 'Account assistant',
            panel: 'Panel officer',
            store: 'Store admin',
            hr: 'HR manager',
            admin: 'Administrator',
            office: '',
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
        :hide-for-you="view.hideForYou ?? false"
        :role-label="roleLabel"
        :place="view.place"
        :aside="view.aside"
        :wide="view.wide"
        :mains="view.mains"
        :sides="view.sides"
        :data-test="`role-home-${role}`"
    />
</template>
