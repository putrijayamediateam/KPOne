import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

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
        /** HR-21: work permits that expire soon or have expired (credential managers only; null otherwise). */
        workPermits: number | null;
        /** Page review 2026-12-08: "Needs attention" counts; null when this viewer may not act on that kind. */
        attention: {
            corrections: number | null;
            overtime: number | null;
            sops: number | null;
            accountsToConfirm: number | null;
        };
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

    function days(value: number): string {
        return `${value} ${value === 1 ? 'day' : 'days'}`;
    }

    // The demo's centre column: a tile strip whose three detail tiles open one table, and one flat "Rostered now" list.
    // Everything is added up from the figures the server already sends; nothing is requested or stored.
    const branches = computed(() => props.dashboard.branches);
    const rosteredTotal = computed(() =>
        branches.value.reduce((n, b) => n + (b.today?.rostered?.count ?? 0), 0),
    );
    const clockedTotal = computed(() =>
        branches.value.reduce(
            (n, b) => n + (b.today?.clockedIn?.count ?? 0),
            0,
        ),
    );
    const shortBranches = computed(() =>
        branches.value.filter((b) => b.today?.staffing?.state === 'short'),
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

    type Tile = 'short' | 'leave' | 'overtime';
    const openTile = ref<Tile | null>(null);
    const overtimeBranch = ref<number | null>(null);
    function toggleTile(tile: Tile) {
        openTile.value = openTile.value === tile ? null : tile;
        overtimeBranch.value = null;
    }

    const leaveRows = computed(() =>
        branches.value.flatMap((b) =>
            (b.today?.onLeave?.people ?? []).map((p) => ({
                name: p.name,
                branch: b.name,
                today: p.half ? 'Half day' : 'On leave',
            })),
        ),
    );
    const overtimeRows = computed(() =>
        branches.value
            .filter((b) => b.month.overtime)
            .filter(
                (b) =>
                    overtimeBranch.value === null ||
                    overtimeBranch.value === b.id,
            )
            .map((b) => ({
                id: b.id,
                branch: b.name,
                minutes: b.month.overtime?.approvedMinutes ?? 0,
            })),
    );

    type NowRow = {
        key: string;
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
        days,
        rosteredTotal,
        clockedTotal,
        shortBranches,
        leaveTotal,
        overtimeMinutes,
        hasOvertime,
        openTile,
        overtimeBranch,
        toggleTile,
        leaveRows,
        overtimeRows,
        rosteredNow,
    };
}
