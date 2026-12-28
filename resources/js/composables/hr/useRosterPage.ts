import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import type { Compliance } from '@/components/hr/compliance/CompliancePanel.vue';
import type { ComplianceSettings } from '@/components/hr/compliance/ComplianceRules.vue';

/**
 * The Roster page's state and actions for `pages/HR/Roster.vue`: every request, lock version and idempotency key.
 */
export type Option = { value: string; label: string };
export type Shift = {
    id: string;
    staffUserId: number;
    branch: string;
    date: string;
    startTime: string;
    endTime: string;
    startLabel: string;
    endLabel: string;
    nextDay: boolean;
    breakMinutes: number;
    sessionType: string;
    sessionLabel: string;
    roomId: number | null;
    roomName: string | null;
    /** HR-22c: Registration, MA, Dispensary or Treatment; null when none. */
    station: string | null;
    stationLabel: string | null;
};
export type Version = {
    id: string;
    number: number;
    status: 'draft' | 'submitted' | 'approved' | 'superseded' | 'discarded';
    lockVersion: number;
    createdBy: string | null;
    submittedBy: string | null;
    submittedAt: string | null;
    decidedBy: string | null;
    decidedAt: string | null;
    changedAt: string | null;
};
export type Planner = {
    branches: { id: number; name: string }[];
    branch: { id: number; name: string; timezone: string };
    weekLockVersion: number | null;
    days: { date: string; label: string; long: string }[];
    approvedVersion: Version | null;
    openVersion: Version | null;
    shown:
        | (Version & {
              sentByYou: boolean;
              ownShift?: boolean;
              returnReason: string | null;
          })
        | null;
    rows: {
        staffUserId: number;
        name: string;
        role: string;
        shifts: Shift[];
        leaveDays: Record<string, 'full' | 'half'>;
    }[];
    totals: number[];
    onCallTotals: number[];
    shortDays: { date: string; label: string }[];
    warnings: string[];
    /** HR-5b: compliance warnings and fair rotation; null when no week is shown. */
    compliance: Compliance | null;
    /** Who can cover each short day, while the draft may still change. */
    cover?: CoverDay[];
    staffOptions: { id: number; label: string; takesStation: boolean }[];
    rooms: { id: number; name: string }[];
    /** HR-22c: the stations, and whether this branch plans them (warning only). */
    stations: Option[];
    planStations: boolean;
    returnReasons: Option[];
    previousWeekApproved: boolean;
    can: {
        start: boolean;
        copy: boolean;
        change: boolean;
        edit: boolean;
        submit: boolean;
        discard: boolean;
        decide: boolean;
        /** The HR Manager approves their own draft in one press. */
        approveDraft?: boolean;
    };
};
export type CoverChoice = {
    id: number;
    name: string;
    role: string;
    branch: string;
    otherBranch: boolean;
    hours: number;
    credentials: string | null;
    warning: string | null;
};
export type CoverDay = {
    date: string;
    day: string;
    role: string;
    roleLabel: string;
    openShiftRole: string;
    missing: number;
    onShift: string[];
    session: string;
    sessionLabel: string;
    startTime: string;
    endTime: string;
    breakMinutes: number;
    timeLabel: string;
    choices: CoverChoice[];
};
export type Minimums = {
    branches: { id: number; name: string }[];
    branch: { id: number; name: string };
    values: Record<string, Record<string, number>>;
    lockVersion: number;
    /** HR-22c: warn about CA, CA Supervisor and MA shifts with no station. */
    planStations: boolean;
    roles: { value: string; label: string; plural: string }[];
    /** HR-5b rules, for Director and HR Manager only. */
    compliance: ComplianceSettings | null;
};

type RosterProps = {
    /** HR-5a: your own expiring or expired credentials, in words. */
    credentialReminders?: string[];
    roster: {
        tab: 'my' | 'planner' | 'minimums';
        tabs: ('my' | 'planner' | 'minimums')[];
        week: {
            start: string;
            end: string;
            previous: string;
            next: string;
            today: string;
            label: string;
        };
        sessions: Option[];
        staffingSessions: Option[];
        my: {
            days: { date: string; label: string; shifts: Shift[] }[];
            canClock: boolean;
            canAskOpenShifts?: boolean;
        } | null;
        planner: Planner | null;
        minimums: Minimums | null;
        // HR-15f: the month calendar on My roster.
        view?: 'week' | 'month';
        month?: RosterMonth | null;
        // HR-22e: the planner's month view.
        plannerView?: 'week' | 'month';
        plannerMonth?: PlannerMonth | null;
        /** The blue numbers on the Open shifts and Free times tabs; null for a person who does not post them. */
        counts?: { open: number; free: number } | null;
    };
};

export type MonthShift = Shift & { hours: string };
export type MonthAsk = {
    id: string;
    status: 'asked' | 'confirmed';
    branch: string;
    startLabel: string;
    endLabel: string;
    nextDay: boolean;
    label: string;
    shortLabel: string;
};
export type MonthDay = {
    date: string;
    day: number;
    label: string;
    inMonth: boolean;
    today: boolean;
    shifts: MonthShift[];
    asks: MonthAsk[];
};
export type RosterMonth = {
    key: string;
    label: string;
    previous: string;
    next: string;
    current: string;
    days: MonthDay[];
    hoursLabel: string;
};

/** HR-22e: the planner's month view, one branch. */
export type PlannerMonthCell = {
    time: string;
    station: string | null;
    stationLabel: string | null;
    onCall: boolean;
};
export type PlannerMonthWeek = {
    start: string;
    label: string;
    days: { date: string; label: string; inMonth: boolean }[];
    status: 'draft' | 'submitted' | 'approved' | null;
    statusLabel: string;
    approvedToo: boolean;
    versionId: string | null;
    shiftCount: number;
    rows: {
        staffUserId: number;
        name: string;
        role: string;
        days: PlannerMonthCell[][];
    }[];
    canCopy: boolean;
};
export type PlannerMonth = {
    key: string;
    label: string;
    previous: string;
    next: string;
    current: string;
    weeks: PlannerMonthWeek[];
};
export type MonthCopyResult = {
    week: string;
    outcome: 'created' | 'updated' | 'skipped';
    note: string | null;
};

export function useRosterPage(props: RosterProps) {
    const page = usePage();
    const errors = computed(
        () => (page.props.errors ?? {}) as Record<string, string | undefined>,
    );
    const skipped = computed(
        () =>
            ((page as unknown as { flash?: { rosterSkipped?: string[] } }).flash
                ?.rosterSkipped ?? []) as string[],
    );

    const tabLabels = {
        my: 'My roster',
        planner: 'Planner',
        minimums: 'Minimum staffing',
    };
    const tabs = computed(() =>
        props.roster.tabs.map((value) => ({ value, label: tabLabels[value] })),
    );
    const planner = computed(() => props.roster.planner);
    const shown = computed(() => planner.value?.shown ?? null);

    const statusKey = (status: Version['status']) =>
        status === 'discarded' ? 'roster_superseded' : `roster_${status}`;
    const statusLabel: Record<Version['status'], string> = {
        draft: 'Draft',
        submitted: 'Waiting for approval',
        approved: 'Approved',
        superseded: 'Replaced',
        discarded: 'Discarded',
    };

    const branchId = computed(
        () =>
            planner.value?.branch.id ??
            props.roster.minimums?.branch.id ??
            null,
    );

    const visit = (params: Record<string, string | number | undefined>) =>
        router.get(
            '/hr/roster',
            {
                tab: props.roster.tab,
                week: props.roster.week.start,
                branch: branchId.value ?? undefined,
                ...params,
            },
            { preserveScroll: true },
        );

    const changeTab = (tab: string) => visit({ tab });
    // HR-15f: Week or Month on My roster; the choice is in the address, nothing is stored.
    const showMonth = (month?: string) =>
        visit({ myView: 'month', month: month ?? props.roster.month?.key });
    const showWeek = () => visit({ myView: undefined, month: undefined });
    const changeBranch = (value: string | number) => visit({ branch: value });
    // HR-22e: Week or Month on the planner; its own address key, so it never meets "view" or "myView".
    const showPlannerMonth = (month?: string) =>
        visit({
            plannerView: 'month',
            month:
                month ??
                props.roster.plannerMonth?.key ??
                props.roster.week.start.slice(0, 7),
        });
    const showPlannerWeek = (week?: string) =>
        visit({
            plannerView: undefined,
            month: undefined,
            week: week ?? props.roster.week.start,
        });
    const monthCopy = computed(
        () =>
            ((
                page as unknown as {
                    flash?: { rosterMonthCopy?: MonthCopyResult[] };
                }
            ).flash?.rosterMonthCopy ?? []) as MonthCopyResult[],
    );
    const copying = ref<string | null>(null);
    const copyError = ref('');
    const copyToMonth = (week: PlannerMonthWeek, done: () => void) => {
        if (!week.versionId || !props.roster.plannerMonth) {
            return;
        }

        copying.value = week.start;
        copyError.value = '';
        router.post(
            `/hr/roster/versions/${week.versionId}/copy-to-month`,
            {
                month: props.roster.plannerMonth.key,
                branch_id: branchId.value ?? undefined,
                idempotency_key: crypto.randomUUID(),
            },
            {
                preserveScroll: true,
                onSuccess: () => done(),
                onError: (e) => {
                    copyError.value =
                        e.roster ?? 'The week was not copied. Try again.';
                },
                onFinish: () => {
                    copying.value = null;
                },
            },
        );
    };

    const versionLine = computed(() => {
        const v = shown.value;

        if (!v) {
            return '';
        }

        if (v.status === 'approved' || v.status === 'superseded') {
            return `Version ${v.number} · approved by ${v.decidedBy ?? 'Staff member'} on ${v.decidedAt ?? ''}`;
        }

        if (v.status === 'submitted') {
            return `Version ${v.number} · sent by ${v.submittedBy ?? 'Staff member'} on ${v.submittedAt ?? ''}`;
        }

        return `Version ${v.number} draft · last changed ${v.changedAt ?? ''}`;
    });

    // One shared confirmation dialog for every week-level action.
    type WeekAction =
        | 'start'
        | 'copy'
        | 'change'
        | 'submit'
        | 'approve'
        | 'return'
        | 'discard';
    const dialog = reactive({
        open: false,
        action: 'submit' as WeekAction,
        processing: false,
        error: '',
        reason: 'needs_changes',
        key: '',
    });
    const dialogText = computed(() => {
        const p = planner.value;
        const copies = {
            start: {
                title: 'Start a draft for this week?',
                description:
                    'You can add shifts, then send the week for approval.',
                confirm: 'Start draft',
                busy: 'Starting…',
            },
            copy: {
                title: 'Copy last approved week?',
                description: `Shifts from ${props.roster.week.previous} onwards are copied into a new draft. Shifts that are no longer allowed are left out and listed.`,
                confirm: 'Copy week',
                busy: 'Copying…',
            },
            change: {
                title: 'Change this week?',
                description:
                    'A new draft is made from the approved shifts. Staff keep seeing the approved week until the new version is approved.',
                confirm: 'Make a new draft',
                busy: 'Starting…',
            },
            submit: {
                title: 'Send this week for approval?',
                description:
                    'The HR Manager or the Director checks it before staff see it. You cannot change it while it waits.',
                confirm: 'Send for approval',
                busy: 'Sending…',
            },
            approve: {
                title: 'Approve this week?',
                description:
                    'Staff will see these shifts in My roster. Any earlier approved version is replaced.',
                confirm: 'Approve week',
                busy: 'Approving…',
            },
            return: {
                title: 'Return this week to draft?',
                description:
                    'The week goes back to the person who planned it so they can change it.',
                confirm: 'Return to draft',
                busy: 'Returning…',
            },
            discard: {
                title: 'Discard this draft?',
                // Names the branch and week being discarded (owner-approved wording, 28 Nov 2026).
                description: `The draft for ${p?.branch.name ?? 'this branch'}, ${props.roster.week.label}, and its changes are removed from the plan. The approved week, if any, stays.`,
                confirm: 'Discard draft',
                busy: 'Discarding…',
            },
        } as const;

        return p ? copies[dialog.action] : copies.submit;
    });

    const openDialog = (action: WeekAction) => {
        dialog.action = action;
        dialog.error = '';
        // One key per opening, so a retried click replays instead of failing as stale.
        dialog.key = crypto.randomUUID();
        dialog.reason = 'needs_changes';
        dialog.open = true;
    };

    const confirmDialog = () => {
        const p = planner.value;

        if (!p) {
            return;
        }

        const base = {
            branch_id: p.branch.id,
            week: props.roster.week.start,
            idempotency_key: dialog.key,
        };
        const done = {
            preserveScroll: true,
            onStart: () => (dialog.processing = true),
            onFinish: () => (dialog.processing = false),
            onSuccess: () => (dialog.open = false),
            onError: (e: Record<string, string>) =>
                (dialog.error =
                    e.roster ??
                    e.reason ??
                    e.branch_id ??
                    e.week ??
                    'Try again.'),
        };
        const version = p.shown;

        if (
            dialog.action === 'start' ||
            dialog.action === 'copy' ||
            dialog.action === 'change'
        ) {
            router.post(
                '/hr/roster/drafts',
                {
                    ...base,
                    mode: dialog.action === 'start' ? 'blank' : dialog.action,
                    expected_week_lock_version: p.weekLockVersion,
                },
                done,
            );

            return;
        }

        if (!version) {
            return;
        }

        router.post(
            `/hr/roster/versions/${version.id}/${dialog.action}`,
            {
                ...base,
                expected_version_lock: version.lockVersion,
                reason: dialog.action === 'return' ? dialog.reason : undefined,
            },
            done,
        );
    };

    // Add or edit one shift in a draft.
    const sheetOpen = ref(false);
    const editing = ref<Shift | null>(null);
    const removeOpen = ref(false);
    const shiftForm = useForm({
        staff_user_id: '' as string | number,
        date: '',
        start_time: '08:00',
        end_time: '14:00',
        break_minutes: 0 as number | string,
        session_type: 'morning',
        branch_room_id: '' as string | number,
        station: '',
    });

    const shiftKey = ref('');
    const openAdd = (date?: string, staffUserId?: number) => {
        shiftKey.value = crypto.randomUUID();
        editing.value = null;
        shiftForm.reset();
        shiftForm.clearErrors();
        shiftForm.date = date ?? props.roster.week.start;
        shiftForm.staff_user_id = staffUserId ?? '';
        sheetOpen.value = true;
    };

    const openEdit = (shift: Shift) => {
        shiftKey.value = crypto.randomUUID();
        editing.value = shift;
        shiftForm.clearErrors();
        shiftForm.staff_user_id = shift.staffUserId;
        shiftForm.date = shift.date;
        shiftForm.start_time = shift.startTime;
        shiftForm.end_time = shift.endTime;
        shiftForm.break_minutes = shift.breakMinutes;
        shiftForm.session_type = shift.sessionType;
        shiftForm.branch_room_id = shift.roomId ?? '';
        shiftForm.station = shift.station ?? '';
        sheetOpen.value = true;
    };

    const saveShift = () => {
        const p = planner.value;
        const version = p?.shown;

        if (!p || !version) {
            return;
        }

        const payload = (data: Record<string, unknown>) => ({
            ...data,
            branch_room_id:
                data.branch_room_id === '' ? null : data.branch_room_id,
            station: data.station === '' ? null : data.station,
            branch_id: p.branch.id,
            week: props.roster.week.start,
            expected_version_lock: version.lockVersion,
            idempotency_key: shiftKey.value,
        });
        const options = {
            preserveScroll: true,
            onSuccess: () => (sheetOpen.value = false),
        };

        if (editing.value) {
            shiftForm
                .transform(payload)
                .put(
                    `/hr/roster/versions/${version.id}/shifts/${editing.value.id}`,
                    options,
                );
        } else {
            shiftForm
                .transform(payload)
                .post(`/hr/roster/versions/${version.id}/shifts`, options);
        }
    };

    // Find cover: a suggested person is added to the draft with the normal shift form's checks.
    const coverForm = useForm({});
    const coverErrors = computed(() =>
        Object.values(coverForm.errors as Record<string, string>),
    );
    const coverKey = ref('');
    const addCover = (day: CoverDay, staffUserId: number, done: () => void) => {
        const p = planner.value;
        const version = p?.shown;

        if (!p || !version) {
            return;
        }

        coverForm
            .transform(() => ({
                staff_user_id: staffUserId,
                date: day.date,
                start_time: day.startTime,
                end_time: day.endTime,
                break_minutes: day.breakMinutes,
                session_type: day.session,
                branch_room_id: null,
                station: null,
                branch_id: p.branch.id,
                week: props.roster.week.start,
                expected_version_lock: version.lockVersion,
                idempotency_key: coverKey.value,
            }))
            .post(`/hr/roster/versions/${version.id}/shifts`, {
                preserveScroll: true,
                onSuccess: done,
            });
    };

    const removing = ref(false);
    const removeError = ref('');
    const removeShift = () => {
        const p = planner.value;
        const version = p?.shown;

        if (!p || !version || !editing.value) {
            return;
        }

        router.delete(
            `/hr/roster/versions/${version.id}/shifts/${editing.value.id}`,
            {
                data: {
                    branch_id: p.branch.id,
                    week: props.roster.week.start,
                    expected_version_lock: version.lockVersion,
                },
                preserveScroll: true,
                onStart: () => (removing.value = true),
                onFinish: () => (removing.value = false),
                onSuccess: () => {
                    removeOpen.value = false;
                    sheetOpen.value = false;
                },
                onError: (e: Record<string, string>) =>
                    (removeError.value = e.roster ?? 'Try again.'),
            },
        );
    };

    const staffOptions = computed(() => {
        const options = (planner.value?.staffOptions ?? []).map((s) => ({
            value: s.id,
            label: s.label,
        }));
        const current = editing.value?.staffUserId;
        // Keep the person on the shift visible even if they are no longer assigned; the server re-checks on save.
        const row = planner.value?.rows.find((r) => r.staffUserId === current);

        if (current && row && !options.some((o) => o.value === current)) {
            options.unshift({
                value: current,
                label: `${row.name} · ${row.role}`,
            });
        }

        return options;
    });
    const roomOptions = computed(() => [
        { value: '', label: 'No room' },
        ...(planner.value?.rooms ?? []).map((r) => ({
            value: r.id,
            label: r.name,
        })),
    ]);
    const sessionOptions = computed(() => props.roster.sessions);
    // HR-22c: a station only for a CA, CA Supervisor or Medical Assistant, and never on call. Doctors get a room.
    const stationOptions = computed(() => [
        { value: '', label: 'No station' },
        ...(planner.value?.stations ?? []),
    ]);
    const takesStation = computed(() => {
        if (shiftForm.session_type === 'on_call') {
            return false;
        }

        const option = (planner.value?.staffOptions ?? []).find(
            (s) => s.id === Number(shiftForm.staff_user_id),
        );

        return option ? option.takesStation : !!editing.value?.station;
    });
    watch(takesStation, (can) => {
        if (!can) {
            shiftForm.station = '';
        }
    });

    const shiftsOn = (row: Planner['rows'][number], date: string) =>
        row.shifts.filter((s) => s.date === date);
    const dayShifts = (date: string) =>
        (planner.value?.rows ?? []).flatMap((row) =>
            shiftsOn(row, date).map((shift) => ({ row, shift })),
        );
    const isShort = (date: string) =>
        (planner.value?.shortDays ?? []).some((d) => d.date === date);
    const timeText = (s: Shift) =>
        `${s.startLabel} – ${s.endLabel}${s.nextDay ? ' (next day)' : ''}`;

    // Minimum staffing.
    const minimumForm = useForm({
        values: JSON.parse(
            JSON.stringify(props.roster.minimums?.values ?? {}),
        ) as Record<string, Record<string, number | string>>,
        plan_stations: props.roster.minimums?.planStations ?? false,
    });
    const saveMinimums = (done?: () => void) => {
        const m = props.roster.minimums;

        if (!m) {
            return;
        }

        minimumForm
            .transform((data) => ({
                branch_id: m.branch.id,
                week: props.roster.week.start,
                minimums: data.values,
                plan_stations: data.plan_stations,
                expected_lock_version: m.lockVersion,
            }))
            .put('/hr/roster/minimum-staffing', {
                preserveScroll: true,
                onSuccess: () => done?.(),
            });
    };
    // One session at a time in a pop-up; every opening starts from what is saved.
    const minimumSession = ref<{ value: string; label: string } | null>(null);
    const resetMinimums = () => {
        minimumForm.values = JSON.parse(
            JSON.stringify(props.roster.minimums?.values ?? {}),
        );
        minimumForm.plan_stations =
            props.roster.minimums?.planStations ?? false;
    };
    const editMinimum = (session: { value: string; label: string }) => {
        resetMinimums();
        minimumSession.value = session;
    };
    const closeMinimum = () => (minimumSession.value = null);
    const togglePlanStations = () => {
        resetMinimums();
        minimumForm.plan_stations = !minimumForm.plan_stations;
        saveMinimums();
    };
    const minimumsEmpty = computed(() =>
        Object.values(props.roster.minimums?.values ?? {}).every((roles) =>
            Object.values(roles).every((n) => n === 0),
        ),
    );
    // HR-2a: "On leave" only, never the leave type or reason.
    const onLeave = (date: string) =>
        (planner.value?.rows ?? [])
            .filter((row) => row.leaveDays[date])
            .map((row) =>
                row.leaveDays[date] === 'half'
                    ? `${row.name} (half day)`
                    : row.name,
            );
    const minimumError = (session: string, role: string) =>
        errors.value[`minimums.${session}.${role}`];

    return {
        showMonth,
        showWeek,
        page,
        errors,
        skipped,
        tabLabels,
        tabs,
        planner,
        shown,
        statusKey,
        statusLabel,
        branchId,
        visit,
        changeTab,
        changeBranch,
        showPlannerMonth,
        showPlannerWeek,
        monthCopy,
        copying,
        copyError,
        copyToMonth,
        versionLine,
        dialog,
        dialogText,
        openDialog,
        confirmDialog,
        sheetOpen,
        editing,
        removeOpen,
        shiftForm,
        shiftKey,
        openAdd,
        openEdit,
        saveShift,
        coverForm,
        coverErrors,
        coverKey,
        addCover,
        removing,
        removeError,
        removeShift,
        staffOptions,
        roomOptions,
        sessionOptions,
        stationOptions,
        takesStation,
        shiftsOn,
        dayShifts,
        isShort,
        timeText,
        minimumForm,
        saveMinimums,
        minimumsEmpty,
        minimumSession,
        editMinimum,
        closeMinimum,
        togglePlanStations,
        onLeave,
        minimumError,
    };
}
