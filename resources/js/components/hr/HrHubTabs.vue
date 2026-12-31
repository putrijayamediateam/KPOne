<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * HR page hubs (owner, 28 Dec 2026, from the prototype): the side panel has three HR menus (Time and Attendance, Payroll
 * and Claims, Employee Management) and My Employment under Home. Each menu's pages are sliding pills under the page title; a pill
 * that holds several pages lists them as underlined tabs below it. A tab shows only for a person who may open that page
 * (the same permissions the routes check); each page keeps its own address, forms, data and server calls.
 */
type Hub = 'time' | 'pay' | 'conduct' | 'people' | 'notices';
type Policies = 'policies';
// `under` names the pill this page sits in, when it is not a pill of its own.
// `section` marks a tab that is one part of a page; `count` is a blue number beside it.
type Tab = {
    key: string;
    label: string;
    href: string;
    any: string[];
    under?: string;
    section?: string;
    count?: number;
};
type Pill = { key: string; label: string; tabs: Tab[] };

const props = defineProps<{
    hub: Hub | Policies;
    current: string;
    /** A manager looking at their own part of the page (My Employment). */
    own?: boolean;
    /** The part of the page that is open, for a pill whose tabs are parts of a page. */
    section?: string;
    counts?: { open: number; free: number } | null;
    /** Credentials waiting for a check. */
    waiting?: number;
}>();

const HUBS: Record<Hub, { label: string; tabs: Tab[] }> = {
    time: {
        label: 'Time and Attendance',
        tabs: [
            {
                key: 'dashboard',
                label: 'Dashboard',
                href: '/hr/dashboard',
                any: [
                    'hr.roster.manage.organisation',
                    'hr.attendance.review.organisation',
                    'hr.leave.manage.organisation',
                ],
            },
            {
                key: 'roster',
                label: 'Roster',
                href: '/hr/roster',
                any: [
                    'hr.roster.view.own',
                    'hr.roster.manage.organisation',
                    'hr.roster.approve.organisation',
                ],
            },
            {
                key: 'open-shifts',
                under: 'roster',
                label: 'Open shifts',
                href: '/hr/open-shifts',
                any: [
                    'hr.open_shifts.request.own',
                    'hr.open_shifts.manage.organisation',
                    'hr.locum_availability.propose.own',
                ],
            },
            {
                key: 'leave',
                label: 'Leave',
                href: '/hr/leave',
                any: [
                    'hr.leave.request.own',
                    'hr.leave.approve.organisation',
                    'hr.leave.manage.organisation',
                ],
            },
            {
                key: 'attendance',
                label: 'Attendance',
                href: '/hr/attendance',
                any: [
                    'hr.attendance.clock.own',
                    'hr.attendance.review.organisation',
                ],
            },
        ],
    },
    pay: {
        label: 'Payroll and Claims',
        tabs: [
            {
                key: 'payroll',
                label: 'Payroll',
                href: '/hr/payroll',
                any: [
                    'hr.payroll.prepare.organisation',
                    'hr.payroll.export.organisation',
                ],
            },
            {
                key: 'locum-pay',
                label: 'Locum pay',
                href: '/hr/locum-pay',
                any: [
                    'hr.locum_pay.view.own',
                    'hr.locum_pay.manage.organisation',
                    'hr.locum_pay.finance.organisation',
                ],
            },
            {
                key: 'labour-cost',
                label: 'Staff reports',
                href: '/hr/labour-cost',
                any: ['hr.labour_cost.view.organisation'],
            },
            {
                key: 'claims',
                label: 'Staff claims',
                href: '/hr/claims',
                any: [
                    'hr.claims.submit.own',
                    'hr.claims.approve.organisation',
                    'hr.claims.pay.organisation',
                    'hr.claims.manage.organisation',
                ],
            },
            {
                key: 'ea-forms',
                label: 'EA forms',
                href: '/hr/ea-forms',
                any: ['hr.payroll.prepare.organisation'],
            },
        ],
    },
    // People, Conduct and Notices are the Employee Management menu. Detail pages (Staff file, Letter) are not tabs.
    people: {
        label: 'People',
        tabs: [
            {
                key: 'records',
                label: 'Staff files',
                href: '/hr/records',
                any: ['hr.records.view.own', 'hr.records.view.organisation'],
            },
            {
                key: 'credentials',
                label: 'Credentials',
                href: '/hr/credentials',
                any: [
                    'hr.credentials.view.own',
                    'hr.credentials.manage.organisation',
                ],
            },
            {
                key: 'clinician-credentials',
                under: 'credentials',
                label: 'Clinician credentials',
                href: '/clinician-credentials',
                any: ['clinician_credentials.manage.organisation'],
            },
            {
                key: 'training',
                label: 'Training',
                href: '/hr/training',
                any: ['hr.records.view.own', 'hr.records.manage.organisation'],
            },
            {
                key: 'applications',
                label: 'Job applications',
                href: '/hr/applications',
                any: ['hr.applications.manage.organisation'],
            },
        ],
    },
    notices: {
        label: 'Notices',
        tabs: [
            {
                key: 'memos',
                label: 'Memos',
                href: '/hr/memos',
                any: ['hr.memos.read.own', 'hr.memos.publish.organisation'],
            },
            {
                key: 'sops',
                label: 'SOPs',
                href: '/hr/sops',
                any: ['hr.sops.acknowledge.own', 'hr.sops.manage.organisation'],
            },
            {
                key: 'letters',
                label: 'Letters',
                href: '/hr/letters',
                any: ['hr.records.view.own', 'hr.letters.issue.organisation'],
            },
            {
                key: 'messages',
                label: 'Messages',
                href: '/hr/messages',
                any: [
                    'hr.messages.receive.own',
                    'hr.messages.manage.organisation',
                ],
            },
        ],
    },
    conduct: {
        label: 'Conduct',
        tabs: [
            {
                key: 'incidents',
                label: 'Incidents',
                href: '/hr/incidents',
                any: [
                    'hr.incidents.report.own',
                    'hr.incidents.manage.organisation',
                ],
            },
            {
                key: 'discipline',
                label: 'Discipline',
                href: '/hr/discipline',
                any: ['hr.discipline.manage.organisation'],
            },
            {
                key: 'appraisals',
                label: 'Appraisals',
                href: '/hr/appraisals',
                any: [
                    'hr.appraisal.view.own',
                    'hr.appraisal.manage.organisation',
                ],
            },
        ],
    },
};

// My Employment: a person's own pages, for someone who does not manage that page. The labels are the prototype's.
const MY_CLINICIAN: Tab = {
    key: 'clinician-credentials',
    label: 'My clinician credentials',
    href: '/clinician-credentials/me',
    any: ['encounters.view.own'],
};
const MY_PAYSLIPS: Tab = {
    key: 'payslips',
    label: 'My payslips',
    href: '/hr/records?tab=payslips',
    any: ['hr.records.view.own'],
};
const READ = ['memos', 'sops'];
const MY: { key: string; label: string; keys: string[] }[] = [
    { key: 'roster', label: 'Roster', keys: ['roster'] },
    { key: 'open-shifts', label: 'Open shifts', keys: ['open-shifts'] },
    { key: 'locum-pay', label: 'My pay statement', keys: ['locum-pay'] },
    { key: 'payslips', label: 'My payslips', keys: ['payslips'] },
    { key: 'leave', label: 'Leave', keys: ['leave'] },
    { key: 'attendance', label: 'Attendance', keys: ['attendance'] },
    { key: 'claims', label: 'Claims', keys: ['claims'] },
    { key: 'read', label: 'Inbox', keys: READ },
    {
        key: 'details',
        label: 'My HR details',
        keys: [
            'records',
            'credentials',
            'clinician-credentials',
            'training',
            'letters',
            'messages',
        ],
    },
    {
        key: 'reports',
        label: 'Incidents and appraisals',
        keys: ['incidents', 'appraisals'],
    },
];

const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const holds = (names: string[]) =>
    names.some((name) => permissions.value.includes(name));
// The same rule as App\Domain\Access\ShellMenu: whoever holds an organisation permission of a page manages it.
const manages = (tab: Tab) =>
    holds(tab.any.filter((name) => name.endsWith('.organisation')));

// The Roster pill: the planner and the open shift lists are one page (owner, 28 Dec 2026). The addresses are unchanged.
const ROSTER = '/hr/roster?tab=planner';
const OPEN = '/hr/open-shifts?tab=';
const part = (
    section: string,
    label: string,
    href: string,
    any: string[],
    count?: number,
): Tab => ({ key: section, section, label, href, any, count });
const rosterTabs = computed<Tab[]>(() => {
    const post = ['hr.open_shifts.manage.organisation'];

    return [
        part('planner', 'Planner', ROSTER, [
            'hr.roster.manage.organisation',
            'hr.roster.approve.organisation',
        ]),
        part('open', 'Open shifts', `${OPEN}open`, post, props.counts?.open),
        part('closed', 'Filled or withdrawn', `${OPEN}closed`, post),
        part('free', 'Free times', `${OPEN}free`, post, props.counts?.free),
    ].filter((tab) => holds(tab.any));
});
const payrollTabs = computed<Tab[]>(() => {
    const prepare = ['hr.payroll.prepare.organisation'];
    const tabs = [
        part('runs', 'Runs', '/hr/payroll?tab=runs', prepare),
        part('profiles', 'Pay profiles', '/hr/payroll?tab=profiles', prepare),
        part('exports', 'Exports', '/hr/payroll?tab=exports', [
            'hr.payroll.export.organisation',
        ]),
    ].filter((tab) => holds(tab.any));

    // A run's files are on the run; the Exports tab is for someone who does not prepare runs.
    return tabs.length > 1 ? tabs.slice(0, 2) : tabs;
});
const PAY_LOCUMS = [
    'hr.locum_pay.manage.organisation',
    'hr.locum_pay.finance.organisation',
];
const LOCUM = '/hr/locum-pay?tab=';
const locumPayTabs = computed<Tab[]>(() => [
    part('statements', 'Statements', `${LOCUM}statements`, PAY_LOCUMS),
    part('rates', 'Rates', `${LOCUM}rates`, PAY_LOCUMS, props.waiting),
]);
const TRAINER = ['hr.records.manage.organisation'];
// Staff reports: Labour cost and one tab for each report the person may open; the chosen dates stay on while they switch.
const reportTabs = computed<Tab[]>(() => {
    const [path, query] = usePage().url.split('?');
    const chosen = new URLSearchParams(path === '/hr/reports' ? query : '');
    const dates = ['from', 'to']
        .filter((key) => chosen.get(key))
        .map((key) => `&${key}=${encodeURIComponent(chosen.get(key)!)}`)
        .join('');
    const report = (key: string, label: string, any: string[]) =>
        part(key, label, `/hr/reports?report=${key}${dates}`, any);
    const review = ['hr.attendance.review.organisation'];

    return [
        part('labour-cost', 'Labour cost', '/hr/labour-cost', [
            'hr.labour_cost.view.organisation',
        ]),
        report('attendance', 'Attendance by person', review),
        report('overtime', 'Overtime', review),
        report('leave', 'Leave taken', ['hr.leave.manage.organisation']),
        report('training', 'Training hours', TRAINER),
        report('claims', 'Claims by type', [
            'hr.claims.approve.organisation',
            'hr.claims.manage.organisation',
            'hr.claims.pay.organisation',
        ]),
    ].filter((tab) => holds(tab.any));
});
const TRAINING: Tab[] = [
    part('records', 'Training records', '/hr/training?tab=records', TRAINER),
    part('hours', 'Hours by staff', '/hr/training?tab=hours', TRAINER),
];
const HIRE = ['hr.applications.manage.organisation'];
const HIRING: Tab[] = [
    part('applications', 'Applications', '/hr/applications', HIRE),
    part('pool', 'Talent pool', '/hr/applications?tab=pool', HIRE),
    part('positions', 'Positions', '/hr/applications?tab=positions', HIRE),
];
const locumTabs = computed<Tab[]>(() => {
    const ask = ['hr.open_shifts.request.own'];

    return [
        part('available', 'Open shifts', `${OPEN}available`, ask),
        part('mine', 'My asks', `${OPEN}mine`, ask),
        part('free', 'Free times', `${OPEN}free`, [
            'hr.locum_availability.propose.own',
        ]),
    ].filter((tab) => holds(tab.any));
});

// HR Policies: the settings tab of each page, grouped as the HR menus are (owner, 28 Dec 2026). It opens
// from Settings in the side panel (App\Domain\Access\ShellMenu lists the same parts and permissions).
const POLICIES: Pill[] = (
    [
        [
            'time',
            'Time and Attendance',
            [
                ['leave', 'Leave', '/hr/leave?tab=settings', 'leave.manage'],
                [
                    'attendance',
                    'Attendance',
                    '/hr/attendance?tab=settings',
                    'attendance.review',
                ],
                [
                    'minimums',
                    'Minimum staffing',
                    '/hr/roster?tab=minimums',
                    'roster.manage',
                ],
            ],
        ],
        [
            'pay',
            'Payroll and Claims',
            [
                [
                    'payroll',
                    'Payroll',
                    '/hr/payroll?tab=settings',
                    'payroll.prepare',
                ],
                [
                    'tables',
                    'Tables',
                    '/hr/payroll?tab=tables',
                    'payroll.prepare',
                ],
                [
                    'claims',
                    'Staff claims',
                    '/hr/claims?tab=settings',
                    'claims.manage',
                ],
            ],
        ],
        [
            'people',
            'Employee Management',
            [
                [
                    'records',
                    'Staff files',
                    '/hr/records?tab=settings',
                    'records.manage',
                ],
                [
                    'credentials',
                    'Credential types',
                    '/hr/credentials?tab=settings',
                    'credentials.manage',
                ],
                [
                    'applications',
                    'Job applications',
                    '/hr/applications?tab=settings',
                    'applications.manage',
                ],
            ],
        ],
        [
            'conduct',
            'Notices and conduct',
            [
                [
                    'letters',
                    'Letter templates',
                    '/hr/letters?tab=templates',
                    'letters.issue',
                ],
                [
                    'messages',
                    'Message channels',
                    '/hr/messages?tab=settings',
                    'messages.manage',
                ],
                [
                    'incidents',
                    'Incident types',
                    '/hr/incidents?tab=types',
                    'incidents.manage',
                ],
                [
                    'appraisals',
                    'Appraisal criteria',
                    '/hr/appraisals?tab=criteria',
                    'appraisal.manage',
                ],
            ],
        ],
    ] as [string, string, [string, string, string, string][]][]
).map(([key, label, tabs]) => ({
    key,
    label,
    tabs: tabs.map(([k, l, href, permission]) => ({
        key: `policy-${k}`,
        section: k,
        label: l,
        href,
        any: [`hr.${permission}.organisation`],
    })),
}));
const policies = computed(() =>
    POLICIES.map((pill) => ({
        ...pill,
        tabs: pill.tabs.filter((tab) => holds(tab.any)),
    })).filter((pill) => pill.tabs.length > 0),
);
const own = computed(
    () =>
        props.hub !== 'policies' &&
        (props.own ||
            !manages(
                HUBS[props.hub].tabs.find((t) => t.key === props.current)!,
            )),
);
const menu = computed<{ label: string; pills: Pill[] }>(() => {
    if (props.hub === 'policies') {
        return { label: 'HR Policies', pills: policies.value };
    }

    if (own.value) {
        const mine = [
            ...Object.values(HUBS).flatMap((hub) => hub.tabs),
            MY_CLINICIAN,
            MY_PAYSLIPS,
        ]
            .filter((tab) => holds(tab.any) && !manages(tab))
            .concat(
                // A manager's own shifts, leave, clock times, claims and details: the same pages, opened on their own part.
                [...HUBS.time.tabs, ...HUBS.pay.tabs, ...HUBS.people.tabs]
                    .filter(
                        (tab) =>
                            [
                                'roster',
                                'leave',
                                'attendance',
                                'claims',
                                'records',
                                'credentials',
                                'training',
                            ].includes(tab.key) &&
                            manages(tab) &&
                            holds(
                                tab.any.filter((name) => name.endsWith('.own')),
                            ),
                    )
                    .map((tab) => ({ ...tab, href: `${tab.href}?tab=my` })),
            );

        // Memos and SOPs are opened from the Inbox (owner, 29 Dec 2026), so they are not a pill of My Employment.
        const inbox = READ.includes(props.current);

        return {
            label: inbox ? 'Inbox' : 'My Employment',
            pills: MY.filter((pill) => (pill.key === 'read') === inbox)
                .map((pill) => ({
                    key: pill.key,
                    label: pill.label,
                    tabs: (pill.key === 'open-shifts'
                        ? locumTabs.value
                        : mine.filter((tab) => pill.keys.includes(tab.key))
                    ).map((tab) =>
                        tab.key === 'records'
                            ? { ...tab, label: 'My HR details' }
                            : tab,
                    ),
                }))
                .filter((pill) => pill.tabs.length > 0),
        };
    }

    const pillsOf = (hub: Hub): Pill[] => {
        const tabs = HUBS[hub].tabs.filter(manages);

        return tabs
            .filter((tab) => !tab.under)
            .map((tab) => ({
                key: tab.key,
                label: tab.label,
                tabs:
                    tab.key === 'roster'
                        ? rosterTabs.value
                        : tab.key === 'payroll'
                          ? payrollTabs.value
                          : tab.key === 'locum-pay'
                            ? locumPayTabs.value
                            : tab.key === 'labour-cost'
                              ? reportTabs.value
                              : tab.key === 'training'
                                ? TRAINING
                                : tab.key === 'applications'
                                  ? HIRING
                                  : tabs
                                        .filter(
                                            (t) =>
                                                t.key === tab.key ||
                                                t.under === tab.key,
                                        )
                                        // Beside Clinician credentials, the pill's own page is its register.
                                        .map((t) =>
                                            t.key === 'credentials'
                                                ? {
                                                      ...t,
                                                      label: 'Register',
                                                      count: props.waiting,
                                                  }
                                                : t,
                                        ),
            }));
    };

    if (props.hub === 'time' || props.hub === 'pay') {
        return { label: HUBS[props.hub].label, pills: pillsOf(props.hub) };
    }

    return {
        label: 'Employee Management',
        pills: [
            ...pillsOf('people'),
            ...(['conduct', 'notices'] as const)
                .map((hub) => ({
                    key: hub as string,
                    label: HUBS[hub].label,
                    tabs: HUBS[hub].tabs.filter(manages),
                }))
                .filter((pill) => pill.tabs.length > 0),
        ],
    };
});
const chosen = computed(() =>
    menu.value.pills.find((pill) =>
        props.hub === 'policies'
            ? pill.tabs.some((tab) => tab.section === props.current)
            : // Both pages of the Roster pill have no pill of their own for a manager.
              !own.value && props.current === 'open-shifts'
              ? pill.key === 'roster'
              : pill.key === props.current ||
                pill.tabs.some((tab) => tab.key === props.current),
    ),
);
const isOpen = (tab: Tab) =>
    tab.section
        ? tab.section ===
          (props.hub === 'policies' ? props.current : props.section)
        : tab.key === props.current;

// One row that scrolls sideways on a phone; the right edge fades while more tabs are hidden there.
const nav = ref<HTMLElement | null>(null);
const moreRight = ref(false);
const updateFade = () => {
    const element = nav.value;

    moreRight.value =
        element !== null &&
        element.scrollWidth > element.clientWidth + 1 &&
        element.scrollLeft + element.clientWidth < element.scrollWidth - 1;
};
let resizeObserver: ResizeObserver | undefined;
onMounted(() => {
    const current = nav.value?.querySelector<HTMLElement>(
        '[aria-current="page"]',
    );

    if (nav.value && current) {
        nav.value.scrollLeft =
            current.offsetLeft -
            (nav.value.clientWidth - current.offsetWidth) / 2;
    }

    void nextTick(updateFade);
    nav.value?.addEventListener?.('scroll', updateFade, { passive: true });

    if (typeof ResizeObserver !== 'undefined' && nav.value) {
        resizeObserver = new ResizeObserver(updateFade);
        resizeObserver.observe(nav.value);
    }
});
onBeforeUnmount(() => {
    nav.value?.removeEventListener?.('scroll', updateFade);
    resizeObserver?.disconnect();
});
</script>

<template>
    <!-- w-full: under the page title on its own line, never beside it. -->
    <div class="flex w-full min-w-0 flex-col gap-2 pt-1">
        <div
            v-if="menu.pills.length > 1"
            class="flex w-full min-w-0 flex-wrap items-center gap-2"
        >
            <nav
                v-if="menu.pills.length > 1"
                ref="nav"
                :aria-label="menu.label"
                class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
                :class="
                    moreRight &&
                    '[mask-image:linear-gradient(to_right,#000_calc(100%-4rem),transparent)]'
                "
                data-testid="hr-hub-tabs"
            >
                <SlidingPill :remember="`hr-hub-${menu.label}`" />
                <Link
                    v-for="pill in menu.pills"
                    :key="pill.key"
                    :href="pill.tabs[0].href"
                    prefetch
                    :aria-current="
                        pill.key === chosen?.key ? 'page' : undefined
                    "
                    class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    :class="
                        pill.key === chosen?.key
                            ? 'bg-card text-foreground shadow-card'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    >{{ pill.label }}</Link
                >
            </nav>
        </div>
        <nav
            v-if="chosen && chosen.tabs.length > 1"
            :aria-label="chosen.label"
            class="flex w-full [scrollbar-width:none] flex-nowrap gap-5 overflow-x-auto border-b border-border"
            data-testid="hr-hub-pages"
        >
            <Link
                v-for="tab in chosen.tabs"
                :key="tab.key"
                :href="tab.href"
                prefetch
                :aria-current="isOpen(tab) ? 'page' : undefined"
                class="-mb-px inline-flex min-h-11 shrink-0 items-center border-b-2 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                :class="
                    isOpen(tab)
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                >{{ tab.label
                }}<span
                    v-if="tab.count"
                    class="ml-2 inline-flex min-w-5 items-center justify-center rounded-full bg-primary px-1.5 text-xs leading-[18px] font-bold text-primary-foreground tabular-nums"
                    >{{ tab.count }}</span
                ></Link
            >
        </nav>
    </div>
</template>
