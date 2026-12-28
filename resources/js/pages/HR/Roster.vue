<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ChevronRight,
    Ellipsis,
    Phone,
    Plus,
    Square,
    SquareCheck,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CompliancePanel from '@/components/hr/compliance/CompliancePanel.vue';
import ComplianceRules from '@/components/hr/compliance/ComplianceRules.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import CoverDialog from '@/components/hr/roster/CoverDialog.vue';
import MonthCalendar from '@/components/hr/roster/MonthCalendar.vue';
import PeriodSwitch from '@/components/hr/roster/PeriodSwitch.vue';
import PlannerMonth from '@/components/hr/roster/PlannerMonth.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import { useRosterPage } from '@/composables/hr/useRosterPage';
import type {
    CoverDay,
    Minimums,
    Option,
    Planner,
    PlannerMonth as PlannerMonthData,
    RosterMonth,
    Shift,
} from '@/composables/hr/useRosterPage';
import {
    HR_CARD,
    HR_CHIP,
    HR_NOTE,
    HR_ROW,
    SHIFT_LEAVE,
    SHIFT_NEED,
    SOFT_BUTTON,
    SHIFT_DAY,
    SHIFT_NIGHT,
    shiftLook,
    HR_TABLE,
    hrDate,
    hrSwitch,
    tightTime,
    dots,
    timeSpan,
} from '@/lib/hr-ui';

const props = defineProps<{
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
        plannerMonth?: PlannerMonthData | null;
        counts?: { open: number; free: number } | null;
    };
}>();

// State and actions live in useRosterPage.
const {
    errors,
    skipped,
    planner,
    shown,
    statusLabel,
    visit,
    changeTab,
    showMonth,
    showWeek,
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
} = useRosterPage(props);
// HR-15f: the month calendar is My roster only.
const isMonth = computed(
    () => props.roster.tab === 'my' && props.roster.view === 'month',
);
// Shift pop-up: day pills and the person's other shifts this week.
const clock = (t: string) => {
    const [h, m] = t.split(':').map(Number);

    return Number.isFinite(h) && Number.isFinite(m)
        ? `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`
        : '';
};
const shiftHours = (start: string, end: string, breakMinutes: number) => {
    const [sh, sm] = start.split(':').map(Number);
    const [eh, em] = end.split(':').map(Number);
    let mins = eh * 60 + em - (sh * 60 + sm);

    if (mins <= 0) {
        mins += 24 * 60;
    }

    return (mins - breakMinutes) / 60;
};
const hoursWord = (h: number) =>
    `${Number(h.toFixed(2))} ${h === 1 ? 'hour' : 'hours'}`;
const breakPresets = [0, 30, 45, 60];
const otherShifts = computed(() =>
    (
        planner.value?.rows.find(
            (r) => r.staffUserId === Number(shiftForm.staff_user_id),
        )?.shifts ?? []
    ).filter((s) => s.id !== editing.value?.id),
);
// On call is availability, not clinic hours (HR-20), so it stays out of the total.
const otherHours = computed(() =>
    otherShifts.value
        .filter((s) => s.sessionType !== 'on_call')
        .reduce(
            (sum, s) =>
                sum + shiftHours(s.startTime, s.endTime, s.breakMinutes),
            0,
        ),
);
const dayWorked = (date: string) =>
    otherShifts.value.some((s) => s.date === date);
const removePerson = computed(
    () =>
        staffOptions.value.find(
            (o) => o.value === Number(shiftForm.staff_user_id),
        )?.label ?? '',
);
const shiftTime = computed(() =>
    shiftForm.start_time && shiftForm.end_time
        ? `${clock(shiftForm.start_time)} to ${clock(shiftForm.end_time)}`
        : '',
);
// The blue card says what will be saved, and follows the form (design E, owner 28 Dec 2026).
const shiftHero = computed(() => {
    const [name, role] = removePerson.value.split(' · ');
    const option = (list: { value: unknown; label: string }[], v: unknown) =>
        list.find((o) => String(o.value) === String(v))?.label;

    return {
        label: dots(planner.value?.branch.name, role ?? 'Shift'),
        value: name || 'Choose a staff member',
        detail: dots(
            shiftForm.date && hrDate(shiftForm.date),
            timeSpan(shiftForm.start_time, shiftForm.end_time),
            option(sessionOptions.value, shiftForm.session_type),
            takesStation.value &&
                shiftForm.station &&
                option(stationOptions.value, shiftForm.station),
        ),
    };
});
const pill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
// HR-22e: a plain word beside each copy result, so "not changed" never reads as an error (Daniel).
const outcomeWord = {
    created: 'Draft created',
    updated: 'Added to draft',
    skipped: 'Skipped',
} as const;
// HR-22e: the planner's month view.
const isPlannerMonth = computed(
    () =>
        props.roster.tab === 'planner' &&
        props.roster.plannerView === 'month' &&
        !!props.roster.plannerMonth,
);

// Page 77 A (owner, 9 Dec 2026): the server repeats one "Short on <day>: …" sentence per day, so days with the same gaps are
// shown once. shortcut: this reads the server's sentence; send the shortfalls as data if their wording ever changes.
const SHORT = /^Short on (.+?): (.+)\.$/;
const GAP =
    /^(Morning|Afternoon|Evening|Night|Full day|Other|On call) (\d+) (.+) \(minimum (\d+)\)$/;
const shortGroups = computed(() => {
    const groups = new Map<
        string,
        { days: string[]; sessions: Map<string, string[]> }
    >();

    for (const warning of planner.value?.warnings ?? []) {
        const m = SHORT.exec(warning);

        if (!m) {
            continue;
        }

        const group = groups.get(m[2]) ?? {
            days: [],
            sessions: new Map<string, string[]>(),
        };

        if (!groups.has(m[2])) {
            for (const gap of m[2].split('; ')) {
                const g = GAP.exec(gap);
                const [session, text] = g
                    ? [g[1], `${g[3]} ${g[2]} of ${g[4]}`]
                    : ['', gap];
                group.sessions.set(session, [
                    ...(group.sessions.get(session) ?? []),
                    text,
                ]);
            }
        }

        group.days.push(m[1]);
        groups.set(m[2], group);
    }

    return [...groups.values()].map((g) => ({
        days: g.days,
        sessions: [...g.sessions.entries()].map(([session, gaps]) => ({
            session,
            gaps,
        })),
    }));
});
const otherWarnings = computed(() =>
    (planner.value?.warnings ?? []).filter((w) => !SHORT.test(w)),
);
const shiftCount = computed(() =>
    (planner.value?.totals ?? []).reduce((sum, n) => sum + n, 0),
);

const STATUS_CHIP = {
    draft: HR_CHIP.grey,
    submitted: HR_CHIP.amber,
    approved: HR_CHIP.green,
    superseded: HR_CHIP.grey,
    discarded: HR_CHIP.grey,
};
const shortLine = computed(() => {
    const days = planner.value?.shortDays ?? [];

    return `Minimum staffing not met on ${days.length} ${days.length === 1 ? 'day' : 'days'}: ${days.map((d) => d.label).join(', ')}`;
});
// Someone may post open shifts only when the server sent them the counts of those lists.
const canPost = computed(() => !!props.roster.counts);
const postHref = (date: string, day?: CoverDay) =>
    `/hr/open-shifts?tab=open&post=1&branch=${planner.value?.branch.id}&date=${date}${
        day
            ? `&role=${day.openShiftRole}&start=${day.startTime}&end=${day.endTime}&session=${day.session}&break=${day.breakMinutes}`
            : ''
    }`;
const firstShort = computed(() =>
    (planner.value?.shortDays ?? []).find(
        (d) => d.date >= props.roster.week.today,
    ),
);
const coverOpen = ref(false);
const coverDay = ref<CoverDay | null>(null);
const openCover = (day: CoverDay) => {
    coverKey.value = crypto.randomUUID();
    coverForm.clearErrors();
    coverDay.value = day;
    coverOpen.value = true;
};
const coverOn = (date: string) =>
    (planner.value?.cover ?? []).filter((c) => c.date === date);

// The one-card week (owner pick A1 "premium", 28 Dec 2026): people by team, a shift as a soft block, extras in pop-ups.
const checksOpen = ref(false);
const checkCount = computed(
    () =>
        (planner.value?.shortDays.length ?? 0) +
        otherWarnings.value.length +
        (planner.value?.compliance?.warnings ?? []).reduce(
            (n, w) => n + (w.count ?? 1),
            0,
        ),
);
const otherVersions = computed(() =>
    [planner.value?.approvedVersion, planner.value?.openVersion].flatMap((v) =>
        v && v.id !== shown.value?.id ? [v] : [],
    ),
);
const TEAMS = [
    {
        name: 'Doctors',
        usual: 'Resident Doctor',
        has: /doctor|locum/i,
    },
    {
        name: 'Clinic Assistants',
        usual: 'CA',
        has: /^CA\b/,
    },
    {
        name: 'Medical Assistants',
        usual: 'Medical Assistant',
        has: /^Medical Assistant/,
    },
    { name: 'Other staff', usual: '', has: /./ },
];
const teams = computed(() =>
    TEAMS.map((team) => ({
        ...team,
        rows: (planner.value?.rows ?? []).filter(
            (row) => TEAMS.find((t) => t.has.test(row.role || '-')) === team,
        ),
    })).filter((team) => team.rows.length > 0),
);
const initials = (name: string) => {
    const words = name.replace(/^Dr\.?\s+/i, '').split(/\s+/);

    return `${words[0]?.[0] ?? ''}${words.length > 1 ? words[words.length - 1][0] : ''}`.toUpperCase();
};
const shiftDetail = (shift: Shift) =>
    dots(shift.sessionLabel, shift.roomName, shift.stationLabel);
const myShifts = computed(() =>
    (props.roster.my?.days ?? []).flatMap((day) =>
        day.shifts.map((shift) => ({ day, shift })),
    ),
);
</script>

<template>
    <Head :title="roster.tab === 'minimums' ? 'HR Policies' : 'Roster'" />
    <HrPolicies v-if="roster.tab === 'minimums'" section="minimums" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 pb-6 text-[14px] leading-[1.45]"
        :class="
            roster.tab === 'minimums'
                ? 'px-4 pt-4 md:px-5'
                : 'px-5 pt-5 lg:px-7'
        "
    >
        <header v-if="roster.tab !== 'minimums'" class="flex flex-col gap-2">
            <h1 class="text-[26px] font-semibold tracking-[-0.02em]">Roster</h1>
            <p class="-mt-2 text-[13px] text-muted-foreground">
                {{
                    roster.tab === 'my'
                        ? 'Your own shifts.'
                        : 'Plan the week, and post a shift when nobody can cover it.'
                }}
            </p>
            <HrHubTabs
                hub="time"
                current="roster"
                :own="roster.tab === 'my'"
                :section="roster.tab"
                :counts="roster.counts"
            />
        </header>

        <!-- My roster -->
        <section
            v-if="roster.tab === 'my' && roster.my"
            aria-labelledby="my-shifts"
            class="flex flex-col gap-4"
        >
            <div :class="HR_CARD" class="flex flex-col gap-3 p-[18px]">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2
                            id="my-shifts"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            My shifts
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{
                                isMonth
                                    ? 'Your approved shifts and open shift asks for this month.'
                                    : 'Your approved shifts for this week.'
                            }}
                            Times are in each branch's time.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <!-- HR-15f: Week or Month; the choice is in the address. -->
                        <div
                            class="flex gap-2"
                            role="group"
                            aria-label="Show my roster by"
                            data-test="roster-view-switch"
                        >
                            <Button
                                variant="ghost"
                                :class="hrSwitch(!isMonth)"
                                :aria-pressed="!isMonth"
                                @click="showWeek"
                                >Week</Button
                            >
                            <Button
                                variant="ghost"
                                :class="hrSwitch(isMonth)"
                                :aria-pressed="isMonth"
                                @click="showMonth()"
                                >Month</Button
                            >
                        </div>
                        <PeriodSwitch
                            v-if="isMonth && roster.month"
                            period="month"
                            data-test="month-switcher"
                            @previous="showMonth(roster.month.previous)"
                            @next="showMonth(roster.month.next)"
                            @current="showMonth(roster.month.current)"
                        />
                        <PeriodSwitch
                            v-else
                            period="week"
                            data-test="week-switcher"
                            @previous="visit({ week: roster.week.previous })"
                            @next="visit({ week: roster.week.next })"
                            @current="visit({ week: roster.week.today })"
                        />
                    </div>
                </div>
                <!-- HR-5a: your expiring or expired credentials, in words; inside KPJaya only. -->
                <ul
                    v-if="credentialReminders?.length"
                    class="flex flex-col gap-1 rounded-xl bg-warning-wash px-3 py-2 text-[13px] text-warning"
                    data-test="credential-reminders"
                >
                    <li v-for="r in credentialReminders" :key="r">
                        <Link
                            href="/hr/credentials"
                            class="underline underline-offset-4"
                            >{{ r }}</Link
                        >
                    </li>
                </ul>
                <div
                    v-if="roster.my.canClock || roster.my.canAskOpenShifts"
                    class="flex flex-wrap gap-2"
                >
                    <Button
                        v-if="roster.my.canClock"
                        as-child
                        variant="outline"
                        class="min-h-11 sm:min-h-9"
                    >
                        <!-- One Clock in (owner, 18 Nov 2026): the press is on Me. -->
                        <Link href="/my-day" data-test="roster-clock-link"
                            >Clock in on My day</Link
                        >
                    </Button>
                    <Button
                        v-if="roster.my.canAskOpenShifts"
                        as-child
                        variant="outline"
                        class="min-h-11 sm:min-h-9"
                    >
                        <Link
                            href="/hr/open-shifts"
                            data-test="roster-open-shifts-link"
                            >Open shifts</Link
                        >
                    </Button>
                </div>
            </div>
            <MonthCalendar
                v-if="isMonth && roster.month"
                :month="roster.month"
            />
            <section
                v-else
                :class="HR_CARD"
                class="flex flex-col gap-2 p-[18px]"
                aria-labelledby="my-week"
            >
                <h2
                    id="my-week"
                    class="text-[17px] font-semibold tracking-[-0.01em]"
                >
                    Week of {{ hrDate(roster.week.start) }}
                </h2>
                <EmptyState
                    v-if="myShifts.length === 0"
                    title="No approved shifts this week."
                    description="Your roster appears here once the week is approved."
                />
                <OperationalTable
                    v-else
                    :label="`My shifts, ${roster.week.label}`"
                    :columns="6"
                    fit
                    min-width="640px"
                    :class="HR_TABLE"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Day</th>
                            <th scope="col">Time</th>
                            <th scope="col">Branch</th>
                            <th scope="col">Session</th>
                            <th scope="col">Break</th>
                            <th scope="col">Room or station</th>
                        </tr>
                    </template>
                    <template #body>
                        <tr v-for="{ day, shift } in myShifts" :key="shift.id">
                            <th scope="row" class="font-semibold">
                                {{ day.label }}
                            </th>
                            <td class="tabular-nums">{{ timeText(shift) }}</td>
                            <td>{{ shift.branch }}</td>
                            <td>
                                <span :class="HR_CHIP.blue">{{
                                    shift.sessionLabel
                                }}</span>
                            </td>
                            <td>
                                {{
                                    shift.breakMinutes > 0
                                        ? `Break ${shift.breakMinutes} min`
                                        : 'No break'
                                }}
                            </td>
                            <td data-test="my-shift-station">
                                {{
                                    [shift.roomName, shift.stationLabel]
                                        .filter(Boolean)
                                        .join(' · ') || '–'
                                }}
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </section>
        </section>

        <!-- Planner: one card with the week, what may be done with it and everyone's shifts (owner pick A1, 28 Dec 2026) -->
        <section
            v-if="roster.tab === 'planner' && planner"
            class="overflow-hidden rounded-[24px] bg-card shadow-[0_1px_2px_rgb(16_24_40/0.04),0_12px_32px_-12px_rgb(16_24_40/0.14)] dark:shadow-none dark:ring-1 dark:ring-white/5"
            aria-labelledby="roster-week-title"
            data-test="roster-week"
        >
            <div class="flex flex-col gap-4 px-5 pt-5 pb-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2
                            id="roster-week-title"
                            class="flex flex-wrap items-center gap-2.5 text-[20px] leading-tight font-semibold tracking-[-0.02em]"
                        >
                            {{ planner.branch.name }} roster
                            <span
                                v-if="shown && !isPlannerMonth"
                                :class="STATUS_CHIP[shown.status]"
                                class="tracking-normal"
                                data-test="version-status"
                                >{{ statusLabel[shown.status] }} · v{{
                                    shown.number
                                }}</span
                            >
                        </h2>
                        <p
                            v-if="isPlannerMonth"
                            class="mt-0.5 text-[12.5px] text-muted-foreground"
                        >
                            Shifts for {{ planner.branch.name }}, in branch
                            time. To change a shift, open its week.
                        </p>
                        <p
                            v-else-if="shown"
                            class="mt-0.5 text-[12.5px] text-muted-foreground"
                            data-test="version-line"
                        >
                            {{ versionLine }}
                            <template
                                v-if="
                                    shown.returnReason &&
                                    shown.status === 'draft'
                                "
                                >· returned: {{ shown.returnReason }}</template
                            >
                        </p>
                    </div>
                    <div
                        v-if="!isPlannerMonth && shown"
                        class="flex flex-wrap items-center gap-2"
                        data-test="planner-actions"
                    >
                        <Button
                            v-if="
                                planner.warnings.length > 0 ||
                                planner.compliance
                            "
                            variant="outline"
                            :class="SOFT_BUTTON"
                            data-test="roster-checks"
                            @click="checksOpen = true"
                            >Checks
                            <span
                                v-if="checkCount > 0"
                                class="rounded-full bg-warning-wash px-1.5 text-[12px] font-semibold text-warning tabular-nums"
                                >{{ checkCount }}</span
                            ></Button
                        >
                        <Button
                            v-if="planner.can.edit"
                            variant="outline"
                            :class="SOFT_BUTTON"
                            @click="openAdd()"
                            >Add shift</Button
                        >
                        <Button
                            v-if="planner.can.decide"
                            variant="outline"
                            :class="SOFT_BUTTON"
                            @click="openDialog('return')"
                            >Return to draft</Button
                        >
                        <Button
                            v-if="planner.can.change"
                            @click="openDialog('change')"
                            >Change this week</Button
                        >
                        <Button
                            v-if="
                                planner.can.submit && !planner.can.approveDraft
                            "
                            @click="openDialog('submit')"
                            >Send for approval</Button
                        >
                        <Button
                            v-if="
                                planner.can.decide || planner.can.approveDraft
                            "
                            class="border-0 bg-[linear-gradient(180deg,#23914a,#19713a)] font-semibold text-white shadow-[inset_0_1px_0_rgb(255_255_255/0.22),0_4px_12px_-4px_rgb(25_113_58/0.55)] hover:brightness-105"
                            @click="openDialog('approve')"
                            >Approve week</Button
                        >
                        <DropdownMenu v-if="planner.openVersion">
                            <DropdownMenuTrigger as-child>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    :class="SOFT_BUTTON"
                                    aria-label="More for this week"
                                    data-test="roster-more"
                                    ><Ellipsis
                                        class="size-4"
                                        aria-hidden="true"
                                /></Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="w-56">
                                <DropdownMenuItem
                                    v-for="v in otherVersions"
                                    :key="v.id"
                                    @select="
                                        visit({
                                            view:
                                                v.status === 'approved'
                                                    ? 'approved'
                                                    : 'open',
                                        })
                                    "
                                    >Show
                                    {{
                                        v.status === 'approved'
                                            ? 'the approved week'
                                            : v.status === 'submitted'
                                              ? 'the week waiting for approval'
                                              : 'the draft'
                                    }}
                                    (v{{ v.number }})</DropdownMenuItem
                                >
                                <DropdownMenuItem
                                    v-if="planner.can.discard"
                                    variant="destructive"
                                    @select="openDialog('discard')"
                                    >Discard draft</DropdownMenuItem
                                >
                                <DropdownMenuItem
                                    v-if="
                                        otherVersions.length === 0 &&
                                        !planner.can.discard
                                    "
                                    disabled
                                    >No other version</DropdownMenuItem
                                >
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                <p
                    v-if="
                        !isPlannerMonth &&
                        shown?.status === 'submitted' &&
                        !planner.can.decide
                    "
                    class="text-[13px] text-muted-foreground"
                    data-test="waiting-note"
                >
                    {{
                        shown.ownShift
                            ? 'Your own shift is in this week, so someone else must approve it.'
                            : shown.sentByYou
                              ? 'You sent this week, so someone else must approve it.'
                              : 'Waiting for the HR Manager or the Director to approve.'
                    }}
                </p>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <!-- More than four branches fall back to the dropdown. -->
                    <div
                        v-if="planner.branches.length <= 4"
                        class="relative inline-flex w-fit max-w-full flex-wrap rounded-full bg-muted p-[3px]"
                        role="group"
                        aria-label="Branch"
                        data-test="planner-branch-pills"
                    >
                        <SlidingPill remember="hr-roster-branch" />
                        <Button
                            v-for="b in planner.branches"
                            :key="b.id"
                            variant="ghost"
                            size="sm"
                            class="min-h-11 rounded-full px-4 text-[13.5px] sm:min-h-8"
                            :class="pill(b.id === planner.branch.id)"
                            :aria-pressed="b.id === planner.branch.id"
                            @click="changeBranch(b.id)"
                            >{{ b.name }}</Button
                        >
                    </div>
                    <div v-else class="grid w-full gap-1 sm:w-56">
                        <Label for="planner-branch" class="sr-only"
                            >Branch</Label
                        >
                        <OperationalSelect
                            id="planner-branch"
                            :model-value="planner.branch.id"
                            :options="
                                planner.branches.map((b) => ({
                                    value: b.id,
                                    label: b.name,
                                }))
                            "
                            label="Branch"
                            @update:model-value="changeBranch"
                        />
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <PeriodSwitch
                            v-if="isPlannerMonth && roster.plannerMonth"
                            period="month"
                            :label="roster.plannerMonth.label"
                            data-test="planner-month-switcher"
                            @previous="
                                showPlannerMonth(roster.plannerMonth.previous)
                            "
                            @next="showPlannerMonth(roster.plannerMonth.next)"
                            @current="
                                showPlannerMonth(roster.plannerMonth.current)
                            "
                        />
                        <PeriodSwitch
                            v-else
                            period="week"
                            :at-current="
                                roster.week.start <= roster.week.today &&
                                roster.week.today <= roster.week.end
                            "
                            :label="`${hrDate(roster.week.start)} – ${hrDate(roster.week.end)}`"
                            data-test="week-switcher"
                            @previous="visit({ week: roster.week.previous })"
                            @next="visit({ week: roster.week.next })"
                            @current="visit({ week: roster.week.today })"
                        />
                        <!-- HR-22e: Week or Month, its own address key. -->
                        <div
                            class="relative inline-flex rounded-full bg-muted p-[3px]"
                            role="group"
                            aria-label="Show the planner by"
                            data-test="planner-view-switch"
                        >
                            <SlidingPill remember="hr-roster-view" />
                            <Button
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full px-4 text-[13.5px] sm:min-h-8"
                                :class="pill(!isPlannerMonth)"
                                :aria-pressed="!isPlannerMonth"
                                @click="showPlannerWeek()"
                                >Week</Button
                            >
                            <Button
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full px-4 text-[13.5px] sm:min-h-8"
                                :class="pill(isPlannerMonth)"
                                :aria-pressed="isPlannerMonth"
                                @click="showPlannerMonth()"
                                >Month</Button
                            >
                        </div>
                    </div>
                </div>
            </div>

            <template v-if="!isPlannerMonth && shown">
                <!-- Desktop grid (from 1024 px) -->
                <div class="hidden lg:block">
                    <table
                        class="w-full table-fixed border-collapse text-center"
                        :aria-label="`Roster for ${planner.branch.name}, ${roster.week.label}`"
                    >
                        <thead>
                            <tr class="border-y border-border/60 align-top">
                                <th
                                    scope="col"
                                    class="w-[21%] px-5 pt-3 pb-3 text-left align-bottom text-[12.5px] font-normal text-muted-foreground tabular-nums"
                                    data-test="week-summary"
                                >
                                    <span class="sr-only">Staff: </span
                                    >{{ planner.rows.length }} staff ·
                                    {{ shiftCount }}
                                    {{ shiftCount === 1 ? 'shift' : 'shifts' }}
                                </th>
                                <th
                                    v-for="(day, index) in planner.days"
                                    :key="day.date"
                                    scope="col"
                                    class="px-1 pt-3 pb-3 font-normal last:w-[12.4%] last:pr-4"
                                    :aria-label="day.long"
                                    :aria-current="
                                        day.date === roster.week.today
                                            ? 'date'
                                            : undefined
                                    "
                                >
                                    <span
                                        class="block text-[15px] font-semibold tabular-nums"
                                        :class="
                                            day.date === roster.week.today &&
                                            'text-primary'
                                        "
                                        >{{ day.label }}</span
                                    >
                                    <span
                                        class="block text-[12px] text-muted-foreground tabular-nums"
                                    >
                                        <!-- prettier-ignore -->
                                        <span class="inline-flex items-center gap-2 whitespace-nowrap" data-test="day-total">{{ planner.totals[index] }} on shift<template v-if="planner.onCallTotals[index] > 0"> · {{ planner.onCallTotals[index] }} on call</template></span>
                                    </span>
                                    <button
                                        v-for="c in coverOn(day.date)"
                                        :key="c.role"
                                        type="button"
                                        class="mt-1"
                                        :class="SHIFT_NEED"
                                        :aria-label="`Find cover: ${c.roleLabel}, ${c.day}`"
                                        data-test="find-cover"
                                        @click="openCover(c)"
                                    >
                                        Needs {{ c.missing }} {{ c.roleLabel }}
                                        <ChevronRight
                                            class="size-3 shrink-0"
                                            aria-hidden="true"
                                        />
                                    </button>
                                    <span
                                        v-if="
                                            isShort(day.date) &&
                                            coverOn(day.date).length === 0
                                        "
                                        class="mt-1 inline-block rounded-full bg-warning-wash px-2 text-[12px] font-semibold text-warning"
                                        >Short</span
                                    >
                                </th>
                            </tr>
                        </thead>
                        <tbody v-if="planner.rows.length === 0">
                            <tr>
                                <td
                                    colspan="8"
                                    class="px-5 py-10 text-[13.5px] text-muted-foreground"
                                >
                                    No shifts yet. Use Add shift to plan the
                                    week.
                                </td>
                            </tr>
                        </tbody>
                        <tbody v-for="team in teams" :key="team.name">
                            <tr>
                                <th
                                    scope="rowgroup"
                                    colspan="8"
                                    class="px-5 pt-4 pb-1.5 text-left text-[12px] font-semibold text-muted-foreground"
                                >
                                    {{ team.name }}
                                </th>
                            </tr>
                            <tr
                                v-for="row in team.rows"
                                :key="row.staffUserId"
                                class="group/row transition-colors hover:bg-muted/35"
                            >
                                <th
                                    scope="row"
                                    class="py-1 pr-2 pl-5 text-left font-normal"
                                >
                                    <span class="flex items-center gap-2.5">
                                        <span
                                            class="grid size-8 shrink-0 place-items-center rounded-full bg-muted text-[12px] font-semibold text-muted-foreground"
                                            aria-hidden="true"
                                            >{{ initials(row.name) }}</span
                                        >
                                        <span class="min-w-0">
                                            <span
                                                class="line-clamp-2 text-[13.5px] leading-tight font-semibold"
                                                :title="row.name"
                                                >{{ row.name }}</span
                                            >
                                            <span
                                                v-if="row.role !== team.usual"
                                                class="block text-[12px] leading-tight text-muted-foreground"
                                                >{{ row.role }}</span
                                            >
                                        </span>
                                    </span>
                                </th>
                                <td
                                    v-for="day in planner.days"
                                    :key="day.date"
                                    class="px-1 py-1 last:pr-4"
                                >
                                    <div class="flex flex-col gap-1">
                                        <span
                                            v-if="row.leaveDays[day.date]"
                                            :class="SHIFT_LEAVE"
                                            data-test="on-leave-chip"
                                            >{{
                                                row.leaveDays[day.date] ===
                                                'half'
                                                    ? 'On leave (half day)'
                                                    : 'On leave'
                                            }}</span
                                        >
                                        <component
                                            :is="
                                                planner.can.edit
                                                    ? 'button'
                                                    : 'div'
                                            "
                                            v-for="shift in shiftsOn(
                                                row,
                                                day.date,
                                            )"
                                            :key="shift.id"
                                            :type="
                                                planner.can.edit
                                                    ? 'button'
                                                    : undefined
                                            "
                                            :class="[
                                                shiftLook(shift.sessionType),
                                                planner.can.edit &&
                                                    'cursor-pointer hover:-translate-y-px hover:shadow-[0_6px_14px_-6px_rgb(16_24_40/0.35)] motion-reduce:hover:translate-y-0',
                                            ]"
                                            :title="shiftDetail(shift)"
                                            :aria-label="
                                                planner.can.edit
                                                    ? `Edit shift: ${row.name}, ${day.long}, ${shift.startLabel} to ${shift.endLabel}, ${shiftDetail(shift)}`
                                                    : undefined
                                            "
                                            @click="
                                                planner.can.edit &&
                                                openEdit(shift)
                                            "
                                        >
                                            <Phone
                                                v-if="
                                                    shift.sessionType ===
                                                    'on_call'
                                                "
                                                class="size-3.5 shrink-0 opacity-60 max-xl:hidden"
                                                aria-hidden="true"
                                            />
                                            <span
                                                class="whitespace-nowrap tabular-nums"
                                                >{{
                                                    tightTime(shift.startLabel)
                                                }}–{{
                                                    tightTime(shift.endLabel)
                                                }}</span
                                            >
                                            <span
                                                v-if="!planner.can.edit"
                                                class="sr-only"
                                                >{{ shiftDetail(shift) }}</span
                                            >
                                        </component>
                                        <button
                                            v-if="
                                                planner.can.edit &&
                                                !row.leaveDays[day.date] &&
                                                shiftsOn(row, day.date)
                                                    .length === 0
                                            "
                                            type="button"
                                            class="grid min-h-9 w-full cursor-pointer place-items-center rounded-[11px] border border-dashed border-transparent text-muted-foreground opacity-0 transition group-hover/row:border-border group-hover/row:opacity-60 hover:!border-primary hover:text-primary hover:!opacity-100 focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            :aria-label="`Add shift: ${row.name}, ${day.long}`"
                                            @click="
                                                openAdd(
                                                    day.date,
                                                    row.staffUserId,
                                                )
                                            "
                                        >
                                            <Plus
                                                class="size-3.5"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div
                        class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-1 border-t border-border/60 px-5 py-3 text-[12px] text-muted-foreground"
                    >
                        <span class="inline-flex items-center gap-1.5"
                            ><span
                                class="size-3.5 rounded-[5px]"
                                :class="SHIFT_DAY"
                                aria-hidden="true"
                            ></span
                            >Day</span
                        >
                        <span class="inline-flex items-center gap-1.5"
                            ><span
                                class="size-3.5 rounded-[5px]"
                                :class="SHIFT_NIGHT"
                                aria-hidden="true"
                            ></span
                            >Evening or night</span
                        >
                        <span class="inline-flex items-center gap-1.5"
                            ><Phone class="size-3.5" aria-hidden="true" />On
                            call</span
                        >
                        <span v-if="planner.can.edit" class="ml-auto"
                            >Click a shift to change it, or an empty day to add
                            one.</span
                        >
                    </div>
                </div>
                <div class="px-4 pb-4 lg:hidden">
                    <!-- Phone: one card per day -->
                    <ul
                        class="flex flex-col gap-3 lg:hidden"
                        data-test="planner-days"
                    >
                        <li
                            v-for="day in planner.days"
                            :key="day.date"
                            class="rounded-[14px] bg-muted/50 p-4"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <h3 class="text-sm font-semibold">
                                    {{ day.long }}
                                </h3>
                                <Button
                                    v-for="c in coverOn(day.date)"
                                    :key="c.role"
                                    variant="ghost"
                                    class="min-h-11"
                                    :class="SHIFT_NEED"
                                    :aria-label="`Find cover: ${c.roleLabel}, ${c.day}`"
                                    @click="openCover(c)"
                                    >Needs {{ c.missing }} {{ c.roleLabel }}
                                    <ChevronRight
                                        class="size-3.5"
                                        aria-hidden="true"
                                /></Button>
                                <StatusBadge
                                    v-if="
                                        isShort(day.date) &&
                                        coverOn(day.date).length === 0
                                    "
                                    status="roster_short"
                                    label="Short"
                                    tone="warning"
                                />
                            </div>
                            <p
                                v-if="onLeave(day.date).length > 0"
                                class="mt-2 text-xs text-muted-foreground"
                                data-test="on-leave-day"
                            >
                                On leave: {{ onLeave(day.date).join(', ') }}
                            </p>
                            <p
                                v-if="dayShifts(day.date).length === 0"
                                class="mt-2 text-xs text-muted-foreground"
                            >
                                No shifts.
                            </p>
                            <ul v-else class="mt-2 flex flex-col divide-y">
                                <li
                                    v-for="item in dayShifts(day.date)"
                                    :key="item.shift.id"
                                    class="flex min-w-0 items-center justify-between gap-2 py-2"
                                >
                                    <div class="min-w-0 text-sm">
                                        <p class="truncate font-medium">
                                            {{ item.row.name }}
                                            <span
                                                class="font-normal text-muted-foreground"
                                                >· {{ item.row.role }}</span
                                            >
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            <span class="tabular-nums">{{
                                                timeText(item.shift)
                                            }}</span>
                                            · {{ item.shift.sessionLabel
                                            }}<template
                                                v-if="item.shift.roomName"
                                            >
                                                ·
                                                {{
                                                    item.shift.roomName
                                                }}</template
                                            ><template
                                                v-if="item.shift.stationLabel"
                                            >
                                                ·
                                                {{
                                                    item.shift.stationLabel
                                                }}</template
                                            >
                                        </p>
                                    </div>
                                    <Button
                                        v-if="planner.can.edit"
                                        variant="outline"
                                        class="min-h-11 min-w-11"
                                        :aria-label="`Edit shift: ${item.row.name}, ${day.long}, ${item.shift.startLabel} to ${item.shift.endLabel}`"
                                        @click="openEdit(item.shift)"
                                    >
                                        Edit
                                    </Button>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </div>
            </template>
        </section>

        <section
            v-if="roster.tab === 'planner' && planner && !isPlannerMonth"
            aria-labelledby="planner-title"
            class="flex min-w-0 flex-col gap-4 empty:hidden"
        >
            <h2 id="planner-title" class="sr-only">Week planner</h2>
            <ErrorState v-if="errors.roster" :message="errors.roster" />

            <div
                v-if="skipped.length > 0"
                role="status"
                class="rounded-xl border border-l-4 border-l-warning bg-card p-4 text-sm"
            >
                <p class="font-medium">Some shifts were not copied</p>
                <ul class="mt-1 list-disc pl-5">
                    <li v-for="note in skipped" :key="note">{{ note }}</li>
                </ul>
            </div>

            <EmptyState
                v-if="!shown"
                :title="`No roster for ${planner.branch.name} this week.`"
                :description="
                    planner.can.start
                        ? 'Start a draft, or copy the last approved week.'
                        : 'Nothing has been planned for this week yet.'
                "
            >
                <template v-if="planner.can.start" #action>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <Button @click="openDialog('start')"
                            >Start draft</Button
                        >
                        <Button
                            v-if="planner.can.copy"
                            variant="outline"
                            @click="openDialog('copy')"
                            >Copy last approved week</Button
                        >
                    </div>
                </template>
            </EmptyState>

            <HrFormDialog
                v-if="shown"
                v-model:open="checksOpen"
                :title="
                    shown.status === 'approved'
                        ? 'Checks'
                        : 'Check before approval'
                "
                :hero="{
                    label: `${planner.branch.name} · Week of ${hrDate(roster.week.start)}`,
                    value:
                        planner.shortDays.length > 0
                            ? `${planner.shortDays.length} of ${planner.days.length} days short`
                            : 'No short days',
                    detail: 'Warnings only. They don\'t stop you saving or approving.',
                }"
                data-test="roster-checks-dialog"
            >
                <section
                    v-if="planner.warnings.length > 0"
                    aria-labelledby="roster-check"
                    data-test="roster-warnings"
                >
                    <h3 id="roster-check" class="pb-2 font-semibold">
                        Minimum staffing
                    </h3>
                    <p
                        v-if="planner.shortDays.length > 0"
                        class="pb-2 text-[12.5px] text-muted-foreground"
                    >
                        {{ shortLine }}
                    </p>
                    <ul class="flex flex-col text-[13.5px]">
                        <template v-for="(group, gi) in shortGroups" :key="gi">
                            <li
                                v-for="line in group.sessions"
                                :key="line.session"
                                class="border-t border-border/70 py-2.5"
                                data-test="roster-short-group"
                            >
                                {{
                                    [
                                        group.days.join(', '),
                                        line.session,
                                        line.gaps.join(' · '),
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}
                            </li>
                        </template>
                        <li
                            v-for="warning in otherWarnings"
                            :key="warning"
                            class="border-t border-border/70 py-2.5"
                        >
                            {{ warning }}
                        </li>
                    </ul>
                    <Button v-if="canPost && firstShort" as-child class="w-fit">
                        <Link
                            :href="postHref(firstShort.date)"
                            data-test="post-open-shift"
                            >Post an open shift for {{ firstShort.label }}</Link
                        >
                    </Button>
                </section>
                <section
                    v-if="planner.compliance"
                    class="flex flex-col gap-2"
                    :class="
                        planner.warnings.length > 0 &&
                        'border-t border-border/70 pt-3'
                    "
                    aria-labelledby="roster-compliance"
                >
                    <h3 id="roster-compliance" class="font-semibold">
                        Doctor cover and work hours
                    </h3>
                    <CompliancePanel
                        :compliance="planner.compliance"
                        :branch="planner.branch.name"
                    />
                    <Button
                        v-if="roster.tabs.includes('minimums')"
                        variant="link"
                        class="h-auto w-fit p-0"
                        data-test="open-minimums"
                        @click="changeTab('minimums')"
                        >Minimum staffing and rules</Button
                    >
                </section>
                <template #foot>
                    <Button
                        type="button"
                        variant="outline"
                        @click="checksOpen = false"
                        >Close</Button
                    >
                </template>
            </HrFormDialog>
        </section>

        <!-- HR-22e: the planner's month view -->
        <section
            v-else-if="roster.tab === 'planner' && planner && isPlannerMonth"
            aria-labelledby="planner-month-title"
            class="flex min-w-0 flex-col gap-4"
        >
            <h2 id="planner-month-title" class="sr-only">Planner by month</h2>
            <ErrorState v-if="errors.roster" :message="errors.roster" />

            <div
                v-if="skipped.length > 0"
                role="status"
                class="rounded-xl border border-l-4 border-l-warning bg-card p-4 text-sm"
            >
                <p class="font-medium">Some shifts were not copied</p>
                <ul class="mt-1 list-disc pl-5">
                    <li v-for="note in skipped" :key="note">{{ note }}</li>
                </ul>
            </div>

            <template v-if="roster.plannerMonth">
                <div
                    v-if="monthCopy.length > 0"
                    role="status"
                    class="rounded-xl border bg-card p-4 text-sm"
                    data-test="month-copy-result"
                >
                    <p class="font-medium">Copied to the rest of the month</p>
                    <ul class="mt-1 flex flex-col gap-1">
                        <li
                            v-for="item in monthCopy"
                            :key="item.week"
                            class="grid grid-cols-[8.5rem_minmax(0,1fr)] items-baseline gap-x-2"
                        >
                            <span
                                class="inline-flex items-center gap-1.5 font-medium"
                                :data-outcome="item.outcome"
                                ><span
                                    class="inline-block size-2 rounded-full"
                                    :class="
                                        item.outcome === 'skipped'
                                            ? 'bg-muted-foreground'
                                            : 'bg-success'
                                    "
                                    aria-hidden="true"
                                ></span
                                >{{ outcomeWord[item.outcome] }}</span
                            >
                            <span>{{ item.week }}: {{ item.note }}</span>
                        </li>
                    </ul>
                </div>
                <PlannerMonth
                    :month="roster.plannerMonth"
                    :copying="copying"
                    :copy-error="copyError"
                    @open="(week) => showPlannerWeek(week)"
                    @copy="copyToMonth"
                />
            </template>
        </section>

        <!-- Minimum staffing, a page of HR Policies -->
        <template v-if="roster.tab === 'minimums' && roster.minimums">
            <PolicyCard
                title="Minimum staffing"
                sub="Shown as a warning on the planner. It never blocks approval."
            >
                <PolicyTabs
                    :model-value="String(roster.minimums.branch.id)"
                    :options="
                        roster.minimums.branches.map((b) => ({
                            value: String(b.id),
                            label: b.name,
                        }))
                    "
                    label="Branch"
                    remember="hr-minimums-branch"
                    @update:model-value="changeBranch"
                />
                <ErrorState
                    v-if="errors.minimums && !minimumSession"
                    :message="errors.minimums"
                />
                <p v-if="minimumsEmpty" class="text-xs text-muted-foreground">
                    No minimums set for {{ roster.minimums.branch.name }}.
                </p>
                <PolicyTable
                    class="max-sm:hidden"
                    :caption="`Minimum staffing for ${roster.minimums.branch.name}`"
                    :heads="[
                        'Session',
                        ...roster.minimums.roles.map((r) => r.plural),
                        '',
                    ]"
                    :widths="[
                        'w-[24%]',
                        ...roster.minimums.roles.map(() => ''),
                        'w-16',
                    ]"
                >
                    <tr
                        v-for="session in roster.staffingSessions"
                        :key="session.value"
                    >
                        <th scope="row">{{ session.label }}</th>
                        <td
                            v-for="role in roster.minimums.roles"
                            :key="role.value"
                            class="tabular-nums"
                        >
                            {{
                                roster.minimums.values[session.value]?.[
                                    role.value
                                ] ?? 0
                            }}
                        </td>
                        <td>
                            <button
                                type="button"
                                :class="HR_ROW.blue"
                                :aria-label="`Edit ${session.label}`"
                                @click="editMinimum(session)"
                            >
                                Edit
                            </button>
                        </td>
                    </tr>
                </PolicyTable>
                <ul class="flex flex-col sm:hidden">
                    <li
                        v-for="session in roster.staffingSessions"
                        :key="session.value"
                        class="flex items-center gap-2 border-t border-border/60 py-1.5 text-[13.5px]"
                    >
                        <span class="min-w-0 flex-1"
                            ><b class="font-semibold">{{ session.label }}</b
                            ><span
                                class="block text-[12.5px] text-muted-foreground"
                                >{{
                                    dots(
                                        ...roster.minimums.roles.map(
                                            (r) =>
                                                `${r.plural} ${roster.minimums?.values[session.value]?.[r.value] ?? 0}`,
                                        ),
                                    )
                                }}</span
                            ></span
                        >
                        <button
                            type="button"
                            :class="HR_ROW.blue"
                            :aria-label="`Edit ${session.label}`"
                            @click="editMinimum(session)"
                        >
                            Edit
                        </button>
                    </li>
                </ul>
                <p :class="HR_NOTE">
                    Plan stations: Show a warning in the planner when a CA, CA
                    Supervisor or Medical Assistant shift has no station. A
                    warning only: weeks can still be sent and approved.
                </p>
                <Button
                    variant="outline"
                    class="min-h-11 w-fit sm:min-h-9"
                    role="switch"
                    :aria-checked="roster.minimums.planStations"
                    :disabled="minimumForm.processing"
                    data-test="plan-stations"
                    @click="togglePlanStations"
                >
                    <SquareCheck
                        v-if="roster.minimums.planStations"
                        class="size-4 text-primary"
                        aria-hidden="true"
                    />
                    <Square
                        v-else
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    Plan stations at {{ roster.minimums.branch.name }}
                </Button>
                <InputError :message="errors.plan_stations" />
            </PolicyCard>

            <ComplianceRules
                v-if="roster.minimums.compliance"
                :settings="roster.minimums.compliance"
                :branch="roster.minimums.branch"
                :week="roster.week.start"
            />

            <HrFormDialog
                :open="minimumSession !== null"
                title="Edit minimum staffing"
                :hero="{
                    label: 'Session',
                    value: minimumSession?.label,
                    detail: roster.minimums.branch.name,
                }"
                width="sm:max-w-[480px]"
                @update:open="(v) => !v && closeMinimum()"
            >
                <form
                    id="minimum-form"
                    class="grid gap-4 sm:grid-cols-2"
                    @submit.prevent="saveMinimums(closeMinimum)"
                >
                    <template v-if="minimumSession">
                        <div
                            v-for="role in roster.minimums.roles"
                            :key="role.value"
                            class="grid content-start gap-1.5"
                        >
                            <Label
                                :for="`min-${minimumSession.value}-${role.value}`"
                                >{{ role.plural }}</Label
                            >
                            <Input
                                :id="`min-${minimumSession.value}-${role.value}`"
                                v-model="
                                    minimumForm.values[minimumSession.value][
                                        role.value
                                    ]
                                "
                                type="number"
                                min="0"
                                max="20"
                                class="tabular-nums"
                                :aria-invalid="
                                    minimumError(
                                        minimumSession.value,
                                        role.value,
                                    )
                                        ? 'true'
                                        : undefined
                                "
                            />
                            <InputError
                                :message="
                                    minimumError(
                                        minimumSession.value,
                                        role.value,
                                    )
                                "
                            />
                        </div>
                    </template>
                </form>
                <ErrorState v-if="errors.minimums" :message="errors.minimums" />
                <template #foot>
                    <Button
                        type="button"
                        variant="outline"
                        @click="closeMinimum"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="minimum-form"
                        :disabled="minimumForm.processing"
                        >{{
                            minimumForm.processing ? 'Saving…' : 'Save minimums'
                        }}</Button
                    >
                </template>
            </HrFormDialog>
        </template>

        <OperationalConfirmDialog
            v-model:open="dialog.open"
            :title="dialogText.title"
            :description="dialogText.description"
            :hero="{
                label: 'Roster week',
                value: roster.week.label,
                detail: planner?.branch.name,
            }"
            :confirm-label="dialogText.confirm"
            :processing-label="dialogText.busy"
            :processing="dialog.processing"
            :destructive="dialog.action === 'discard'"
            :error="dialog.error"
            @confirm="confirmDialog"
        >
            <div
                v-if="dialog.action === 'return' && planner"
                class="grid gap-2"
            >
                <Label for="return-reason">Reason *</Label>
                <OperationalSelect
                    id="return-reason"
                    v-model="dialog.reason"
                    :options="planner.returnReasons"
                    label="Reason"
                />
            </div>
        </OperationalConfirmDialog>

        <CoverDialog
            v-if="coverDay && planner"
            v-model:open="coverOpen"
            :day="coverDay"
            :branch="planner.branch.name"
            :post-href="canPost ? postHref(coverDay.date, coverDay) : null"
            :processing="coverForm.processing"
            :errors="coverErrors"
            @add="
                (id) =>
                    coverDay &&
                    addCover(coverDay, id, () => (coverOpen = false))
            "
        />

        <HrFormDialog
            v-model:open="sheetOpen"
            :title="editing ? 'Edit shift' : 'Add shift'"
            :hero="shiftHero"
            data-test="shift-sheet"
        >
            <form
                id="shift-form"
                class="flex flex-col gap-3.5"
                @submit.prevent="saveShift"
            >
                <ErrorState v-if="errors.roster" :message="errors.roster" />
                <div class="grid gap-1.5">
                    <Label for="shift-staff">Staff member *</Label>
                    <OperationalSelect
                        id="shift-staff"
                        v-model="shiftForm.staff_user_id"
                        :options="staffOptions"
                        label="Staff member"
                        placeholder="Choose a staff member"
                        :invalid="!!shiftForm.errors.staff_user_id"
                    />
                    <InputError :message="shiftForm.errors.staff_user_id" />
                </div>
                <div
                    v-if="shiftForm.staff_user_id"
                    class="flex flex-col gap-1.5"
                    data-test="shift-person-week"
                >
                    <p class="text-[12.5px] text-muted-foreground">
                        <template v-if="otherShifts.length"
                            >Already this week ·
                            {{ hoursWord(otherHours) }}</template
                        >
                        <template v-else>No other shifts this week.</template>
                    </p>
                    <p v-if="otherShifts.length" class="flex flex-wrap gap-1.5">
                        <span
                            v-for="s in otherShifts"
                            :key="s.id"
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs text-foreground/80 tabular-nums"
                            >{{
                                planner?.days.find((d) => d.date === s.date)
                                    ?.label
                            }}
                            ·
                            {{
                                s.sessionType === 'on_call'
                                    ? 'On call'
                                    : `${s.startLabel} to ${s.endLabel}`
                            }}</span
                        >
                    </p>
                </div>
                <div v-if="takesStation" class="grid gap-2">
                    <Label for="shift-station">Station</Label>
                    <div
                        id="shift-station"
                        class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:flex sm:flex-wrap sm:rounded-full"
                        role="group"
                        aria-label="Station"
                        aria-describedby="shift-station-help"
                    >
                        <SlidingPill />
                        <Button
                            v-for="o in stationOptions"
                            :key="o.value"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-auto min-h-11 rounded-full whitespace-normal sm:min-h-8 sm:whitespace-nowrap"
                            :class="pill(shiftForm.station === o.value)"
                            :aria-pressed="shiftForm.station === o.value"
                            @click="shiftForm.station = o.value"
                            >{{ o.label }}</Button
                        >
                    </div>
                    <p
                        id="shift-station-help"
                        class="text-xs text-muted-foreground"
                    >
                        Where this CA, CA Supervisor or Medical Assistant works
                        on this shift.
                    </p>
                    <InputError :message="shiftForm.errors.station" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="shift-date">Day *</Label>
                    <div
                        id="shift-date"
                        class="grid grid-cols-7 gap-1"
                        role="group"
                        aria-label="Day"
                        :aria-invalid="
                            shiftForm.errors.date ? 'true' : undefined
                        "
                    >
                        <button
                            v-for="d in planner?.days ?? []"
                            :key="d.date"
                            type="button"
                            class="relative flex min-h-12 flex-col items-center justify-center rounded-[12px] text-xs leading-tight transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                shiftForm.date === d.date
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-muted text-muted-foreground hover:text-foreground'
                            "
                            :aria-pressed="shiftForm.date === d.date"
                            :aria-label="`${d.long}${dayWorked(d.date) ? ', already working' : ''}`"
                            @click="shiftForm.date = d.date"
                        >
                            {{ d.label.split(' ')[0] }}
                            <span
                                class="text-[15px] font-semibold tabular-nums"
                                :class="
                                    shiftForm.date === d.date
                                        ? ''
                                        : 'text-foreground'
                                "
                                >{{ d.label.split(' ')[1] }}</span
                            >
                            <span
                                v-if="dayWorked(d.date)"
                                class="absolute top-1.5 right-1.5 size-1.5 rounded-full"
                                :class="
                                    shiftForm.date === d.date
                                        ? 'bg-primary-foreground'
                                        : 'bg-primary'
                                "
                                aria-hidden="true"
                            ></span>
                        </button>
                    </div>
                    <InputError :message="shiftForm.errors.date" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-1.5">
                        <Label for="shift-start">Start time *</Label>
                        <Input
                            id="shift-start"
                            v-model="shiftForm.start_time"
                            type="time"
                            :aria-invalid="
                                shiftForm.errors.start_time ? 'true' : undefined
                            "
                        />
                        <InputError :message="shiftForm.errors.start_time" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="shift-end">End time *</Label>
                        <Input
                            id="shift-end"
                            v-model="shiftForm.end_time"
                            type="time"
                            :aria-invalid="
                                shiftForm.errors.end_time ? 'true' : undefined
                            "
                            aria-describedby="shift-end-help"
                        />
                        <InputError :message="shiftForm.errors.end_time" />
                    </div>
                    <p
                        id="shift-end-help"
                        class="col-span-2 text-xs text-muted-foreground"
                    >
                        If the end is earlier than the start, the shift ends the
                        next day.
                    </p>
                </div>
                <div class="grid gap-1.5">
                    <Label for="shift-session">Session *</Label>
                    <div
                        id="shift-session"
                        class="relative grid grid-cols-3 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:flex sm:flex-wrap"
                        role="group"
                        aria-label="Session"
                    >
                        <SlidingPill />
                        <Button
                            v-for="o in sessionOptions"
                            :key="o.value"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="min-h-11 rounded-full sm:min-h-8"
                            :class="pill(shiftForm.session_type === o.value)"
                            :aria-pressed="shiftForm.session_type === o.value"
                            @click="shiftForm.session_type = o.value"
                            >{{ o.label }}</Button
                        >
                    </div>
                    <InputError :message="shiftForm.errors.session_type" />
                </div>
                <div class="grid gap-1.5">
                    <Label for="shift-break">Break (minutes)</Label>
                    <div class="flex flex-wrap items-center gap-2">
                        <div
                            class="relative inline-flex flex-wrap gap-0.5 rounded-full bg-muted p-[3px]"
                            role="group"
                            aria-label="Break presets"
                        >
                            <SlidingPill />
                            <Button
                                v-for="m in breakPresets"
                                :key="m"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full sm:min-h-8"
                                :class="
                                    pill(Number(shiftForm.break_minutes) === m)
                                "
                                :aria-pressed="
                                    Number(shiftForm.break_minutes) === m
                                "
                                @click="shiftForm.break_minutes = m"
                                >{{ m === 0 ? 'No break' : `${m} min` }}</Button
                            >
                        </div>
                        <Input
                            id="shift-break"
                            v-model="shiftForm.break_minutes"
                            type="number"
                            min="0"
                            max="180"
                            class="w-24"
                            :aria-invalid="
                                shiftForm.errors.break_minutes
                                    ? 'true'
                                    : undefined
                            "
                            aria-describedby="shift-break-help"
                        />
                    </div>
                    <p
                        id="shift-break-help"
                        class="text-xs text-muted-foreground"
                    >
                        Unpaid break inside the shift.
                    </p>
                    <InputError :message="shiftForm.errors.break_minutes" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="shift-room">Proposed room</Label>
                    <div
                        v-if="roomOptions.length <= 5"
                        id="shift-room"
                        class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:flex sm:flex-wrap sm:rounded-full"
                        role="group"
                        aria-label="Proposed room"
                        aria-describedby="shift-room-help"
                    >
                        <SlidingPill />
                        <Button
                            v-for="o in roomOptions"
                            :key="o.value"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="min-h-11 rounded-full sm:min-h-8"
                            :class="
                                pill(
                                    String(shiftForm.branch_room_id) ===
                                        String(o.value),
                                )
                            "
                            :aria-pressed="
                                String(shiftForm.branch_room_id) ===
                                String(o.value)
                            "
                            @click="shiftForm.branch_room_id = o.value"
                            >{{ o.label }}</Button
                        >
                    </div>
                    <OperationalSelect
                        v-else
                        id="shift-room"
                        v-model="shiftForm.branch_room_id"
                        :options="roomOptions"
                        label="Proposed room"
                        describedby="shift-room-help"
                        :invalid="!!shiftForm.errors.branch_room_id"
                    />
                    <p
                        id="shift-room-help"
                        class="text-xs text-muted-foreground"
                    >
                        A plan only. The doctor still chooses their room on the
                        day.
                    </p>
                    <InputError :message="shiftForm.errors.branch_room_id" />
                </div>
            </form>
            <template #foot>
                <Button
                    v-if="editing"
                    type="button"
                    variant="outline"
                    class="text-destructive hover:text-destructive"
                    @click="
                        removeError = '';
                        removeOpen = true;
                    "
                    >Remove shift</Button
                >
                <Button
                    type="button"
                    variant="outline"
                    @click="sheetOpen = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="shift-form"
                    :disabled="shiftForm.processing"
                    >{{
                        shiftForm.processing ? 'Saving…' : 'Save shift'
                    }}</Button
                >
            </template>
        </HrFormDialog>

        <OperationalConfirmDialog
            v-model:open="removeOpen"
            title="Remove this shift?"
            description="The shift is taken out of this draft."
            :hero="{
                label: 'Shift',
                value: hrDate(shiftForm.date),
                detail: `${removePerson} · ${shiftTime}`,
            }"
            confirm-label="Remove shift"
            processing-label="Removing…"
            :processing="removing"
            :error="removeError"
            destructive
            @confirm="removeShift"
        />
    </div>
</template>
