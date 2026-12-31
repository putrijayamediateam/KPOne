import { router } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * HR-9 /hr/dashboard page state: the month choice and the display helpers. The one request (`GET /hr/dashboard`) of
 * `pages/HR/Dashboard.vue` lives here. Read only.
 */
export type Person = {
    name: string;
    role?: string;
    until?: string;
    since?: string;
    half?: boolean;
};
export type Today = {
    date: string;
    rostered: {
        /** How many of the rostered people have clocked in; null when this viewer may not see attendance. */
        in: number | null;
        count: number;
        doctors: number;
        people: Person[];
        noDoctor: boolean;
        /** HR-20: on-call people now, on their own line; never counted as the doctor on duty. */
        onCall: Person[];
        onCallCount: number;
    } | null;
    clockedIn: { count: number; people: Person[] } | null;
    onLeave: { count: number; people: Person[] } | null;
    staffing: {
        state: 'enough' | 'short' | 'not_set' | 'no_roster' | 'closed';
        messages: string[];
    } | null;
};
export type MonthFigures = {
    attendance: {
        daysClocked: number;
        late: number;
        leftEarly: number;
        noClockIn: number;
        noClockOut: number;
    } | null;
    overtime: { approvedMinutes: number } | null;
    leave: { days: number; people: number } | null;
    shortfallDays: number | null;
};
export type StaffCost = {
    runs: number;
    waiting: number;
    people: number;
    unreadable: number;
    earnings: number;
    employer: number;
    total: number;
    earningsText: string;
    employerText: string;
    totalText: string;
};
export type BranchCard = {
    id: number;
    name: string;
    today: Today | null;
    month: MonthFigures;
};

export type PriorityAction = {
    when: 'today' | 'week' | 'soon';
    what: string;
    details: string;
    action: string;
    href: string;
};

export type DashboardPageProps = {
    dashboard: {
        can: { roster: boolean; attendance: boolean; leave: boolean };
        now: string;
        month: string;
        months: { value: string; label: string }[];
        attendanceSettingsSaved: boolean;
        staffCost: StaffCost | null;
        /** Requests this viewer may decide in Approvals. */
        toDecide: number;
        /** Owner, 28 Dec 2026: work to do, today first; each line only for someone who may open its page. */
        priorities: PriorityAction[];
        branches: BranchCard[];
    };
};

export function useDashboardPage(props: DashboardPageProps) {
    const monthLabel = computed(
        () =>
            props.dashboard.months.find(
                (m) => m.value === props.dashboard.month,
            )?.label ?? props.dashboard.month,
    );

    function chooseMonth(value: string | number) {
        router.get(
            '/hr/dashboard',
            { month: String(value) },
            { preserveScroll: true, preserveState: true },
        );
    }

    function hours(minutes: number): string {
        const h = Math.floor(minutes / 60);
        const m = minutes % 60;

        return m === 0 ? `${h} h` : `${h} h ${m} min`;
    }

    // Everything is added up from the figures the server already sends; nothing is requested or stored.
    const branches = computed(() => props.dashboard.branches);
    const clockedTotal = computed(() =>
        branches.value.reduce(
            (n, b) => n + (b.today?.clockedIn?.count ?? 0),
            0,
        ),
    );
    const leaveTotal = computed(() =>
        branches.value.reduce((n, b) => n + (b.today?.onLeave?.count ?? 0), 0),
    );
    const overtimeMinutes = computed(() =>
        branches.value.reduce(
            (n, b) => n + (b.month.overtime?.approvedMinutes ?? 0),
            0,
        ),
    );
    const hasOvertime = computed(() =>
        branches.value.some((b) => b.month.overtime),
    );

    type NowRow = {
        key: string;
        branchId: number;
        name: string;
        initials: string;
        role: string;
        until: string;
        branch: string;
        state: string;
        tone: 'ok' | 'warn' | 'mute';
        tint: number;
    };
    const rosteredNow = computed<NowRow[]>(() =>
        branches.value.flatMap((b) => {
            const clocked = new Map(
                (b.today?.clockedIn?.people ?? []).map((p) => [
                    p.name,
                    p.since ?? '',
                ]),
            );

            return (b.today?.rostered?.people ?? []).map((p, i) => {
                const since = clocked.get(p.name);

                return {
                    key: `${b.id}-${p.name}-${i}`,
                    branchId: b.id,
                    name: p.name,
                    initials: p.name
                        .replace('Dr. ', '')
                        .split(' ')
                        .map((w) => w[0])
                        .join('')
                        .slice(0, 2),
                    role: p.role ?? '',
                    until: p.until ?? '',
                    branch: b.name,
                    state:
                        since !== undefined
                            ? `Clocked in ${since}`.trim()
                            : 'Not clocked in yet',
                    tone: since !== undefined ? 'ok' : 'warn',
                    tint: i,
                };
            });
        }),
    );

    return {
        monthLabel,
        chooseMonth,
        hours,
        clockedTotal,
        leaveTotal,
        overtimeMinutes,
        hasOvertime,
        rosteredNow,
    };
}
