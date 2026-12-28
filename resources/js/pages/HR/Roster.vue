<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CompliancePanel from '@/components/hr/compliance/CompliancePanel.vue';
import ComplianceRules from '@/components/hr/compliance/ComplianceRules.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import CoverDialog from '@/components/hr/roster/CoverDialog.vue';
import MonthCalendar from '@/components/hr/roster/MonthCalendar.vue';
import PeriodSwitch from '@/components/hr/roster/PeriodSwitch.vue';
import PlannerMonth from '@/components/hr/roster/PlannerMonth.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
const dayWord = (label: string) => label.split(' ')[0];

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
const onShiftText = (day: CoverDay) =>
    day.onShift.length === 0
        ? 'Nobody'
        : day.onShift.length <= 3
          ? day.onShift.join(', ')
          : `${day.onShift.length} people`;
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
const myShifts = computed(() =>
    (props.roster.my?.days ?? []).flatMap((day) =>
        day.shifts.map((shift) => ({ day, shift })),
    ),
);
</script>

<template>
    <Head title="Roster" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 px-5 pt-5 pb-6 text-[14px] leading-[1.45] lg:px-7"
    >
        <header class="flex flex-col gap-2">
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
                :section="roster.tab === 'minimums' ? 'planner' : roster.tab"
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

        <!-- Planner: the card that names the week, its version and what may be done with it -->
        <section
            v-if="roster.tab === 'planner' && planner"
            :class="HR_CARD"
            class="flex flex-col gap-3 p-[18px]"
            aria-labelledby="roster-week-title"
            data-test="roster-week"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2
                        id="roster-week-title"
                        class="flex flex-wrap items-center gap-2 text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        <template v-if="isPlannerMonth && roster.plannerMonth"
                            >{{ planner.branch.name }} ·
                            {{ roster.plannerMonth.label }}</template
                        >
                        <template v-else
                            >{{ planner.branch.name }} · Week of
                            {{ hrDate(roster.week.start) }}</template
                        >
                        <span
                            v-if="shown && !isPlannerMonth"
                            :class="STATUS_CHIP[shown.status]"
                            data-test="version-status"
                            >{{ statusLabel[shown.status] }} · v{{
                                shown.number
                            }}</span
                        >
                    </h2>
                    <p
                        v-if="isPlannerMonth"
                        class="text-[12.5px] text-muted-foreground"
                    >
                        Shifts for {{ planner.branch.name }}, in branch time. To
                        change a shift, open its week.
                    </p>
                    <p
                        v-else-if="shown"
                        class="text-[12.5px] text-muted-foreground"
                        data-test="version-line"
                    >
                        {{ versionLine }}
                        <template
                            v-if="
                                shown.returnReason && shown.status === 'draft'
                            "
                            >· returned: {{ shown.returnReason }}</template
                        >
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <!-- HR-22e: Week or Month, its own address key. -->
                    <div
                        class="flex gap-2"
                        role="group"
                        aria-label="Show the planner by"
                        data-test="planner-view-switch"
                    >
                        <Button
                            variant="ghost"
                            :class="hrSwitch(!isPlannerMonth)"
                            :aria-pressed="!isPlannerMonth"
                            @click="showPlannerWeek()"
                            >Week</Button
                        >
                        <Button
                            variant="ghost"
                            :class="hrSwitch(isPlannerMonth)"
                            :aria-pressed="isPlannerMonth"
                            @click="showPlannerMonth()"
                            >Month</Button
                        >
                    </div>
                    <PeriodSwitch
                        v-if="isPlannerMonth && roster.plannerMonth"
                        period="month"
                        data-test="planner-month-switcher"
                        @previous="
                            showPlannerMonth(roster.plannerMonth.previous)
                        "
                        @next="showPlannerMonth(roster.plannerMonth.next)"
                        @current="showPlannerMonth(roster.plannerMonth.current)"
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
                <Label for="planner-branch" class="sr-only">Branch</Label>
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

            <template v-if="!isPlannerMonth && shown">
                <div
                    class="rounded-[14px] bg-info-wash px-4 py-3 text-info"
                    data-test="week-summary"
                >
                    <p class="text-[13px] font-semibold tabular-nums">
                        On shift each day:
                        {{
                            planner.days
                                .map(
                                    (d, i) =>
                                        `${dayWord(d.label)} ${planner?.totals[i]}`,
                                )
                                .join(' · ')
                        }}
                    </p>
                    <p
                        class="text-[30px] leading-tight font-bold tracking-[-0.02em] tabular-nums"
                    >
                        {{ shiftCount }}
                        {{ shiftCount === 1 ? 'shift' : 'shifts' }}
                    </p>
                    <p class="text-[13px]" data-test="short-days-chip">
                        {{
                            planner.shortDays.length > 0
                                ? `${planner.shortDays.length} of ${planner.days.length} days short`
                                : 'No short days'
                        }}
                    </p>
                </div>
                <div
                    class="flex flex-wrap items-center gap-2"
                    data-test="planner-actions"
                >
                    <Button
                        v-if="planner.can.decide || planner.can.approveDraft"
                        class="border-[#1d7a3a] bg-[#1d7a3a] text-white hover:bg-[#1d7a3a]/90"
                        @click="openDialog('approve')"
                        >Approve week</Button
                    >
                    <Button
                        v-if="planner.can.decide"
                        variant="outline"
                        @click="openDialog('return')"
                        >Return to draft</Button
                    >
                    <Button
                        v-if="planner.can.submit && !planner.can.approveDraft"
                        @click="openDialog('submit')"
                        >Send for approval</Button
                    >
                    <Button
                        v-if="planner.can.edit"
                        variant="outline"
                        @click="openAdd()"
                        >Add shift</Button
                    >
                    <Button
                        v-if="planner.can.change"
                        @click="openDialog('change')"
                        >Change this week</Button
                    >
                    <Button
                        v-if="planner.can.discard"
                        variant="outline"
                        class="border-destructive/40 text-destructive hover:bg-destructive/10"
                        @click="openDialog('discard')"
                        >Discard draft</Button
                    >
                    <p
                        v-if="
                            shown.status === 'submitted' && !planner.can.decide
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
                </div>
            </template>
        </section>

        <section
            v-if="roster.tab === 'planner' && planner && !isPlannerMonth"
            aria-labelledby="planner-title"
            class="flex min-w-0 flex-col gap-4"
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

            <template v-else>
                <!-- Owner, 28 Dec 2026: who can cover each short day, only while the draft may still change. -->
                <section
                    v-if="planner.cover?.length"
                    :class="HR_CARD"
                    class="flex flex-col gap-2 p-[18px]"
                    aria-labelledby="short-days-title"
                    data-test="short-days"
                >
                    <div>
                        <h3
                            id="short-days-title"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Short days
                        </h3>
                        <p class="text-[12.5px] text-muted-foreground">
                            KPJaya suggests who is free, under the weekly limit
                            and with valid credentials.
                        </p>
                    </div>
                    <OperationalTable
                        label="Short days"
                        :columns="5"
                        fit
                        min-width="640px"
                        :class="HR_TABLE"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Day</th>
                                <th scope="col" class="max-sm:!hidden">
                                    On shift
                                </th>
                                <th scope="col">Needs</th>
                                <th scope="col">Best choice</th>
                                <th scope="col">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="day in planner.cover"
                                :key="`${day.date}-${day.role}`"
                            >
                                <th
                                    scope="row"
                                    class="font-semibold whitespace-nowrap"
                                >
                                    {{ day.day }}
                                </th>
                                <td class="max-sm:!hidden">
                                    {{ onShiftText(day) }}
                                </td>
                                <td>
                                    {{ day.roleLabel
                                    }}{{
                                        day.missing > 1
                                            ? ` × ${day.missing}`
                                            : ''
                                    }}
                                </td>
                                <td>
                                    <span class="block font-semibold">{{
                                        day.choices[0]?.name ?? 'Nobody is free'
                                    }}</span>
                                    <span
                                        v-if="day.choices[0]?.warning"
                                        class="block text-xs text-warning"
                                        >{{ day.choices[0].warning }}</span
                                    >
                                </td>
                                <td class="text-right">
                                    <Button
                                        size="sm"
                                        :aria-label="`Find cover: ${day.roleLabel}, ${day.day}`"
                                        @click="openCover(day)"
                                        >Find cover</Button
                                    >
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </section>

                <section
                    v-if="planner.approvedVersion && planner.openVersion"
                    :class="HR_CARD"
                    class="flex flex-col gap-3 p-[18px]"
                    aria-labelledby="version-shown"
                >
                    <h3
                        id="version-shown"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Version shown
                    </h3>
                    <div
                        class="grid grid-cols-2 gap-2.5"
                        role="group"
                        aria-label="Version shown"
                    >
                        <button
                            v-for="v in [
                                planner.approvedVersion,
                                planner.openVersion,
                            ]"
                            :key="v.id"
                            type="button"
                            class="min-h-[52px] cursor-pointer rounded-[14px] border px-3 text-[13.5px] font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                shown.id === v.id
                                    ? 'border-primary bg-info-wash'
                                    : 'border-border hover:bg-muted'
                            "
                            :aria-pressed="shown.id === v.id"
                            @click="
                                visit({
                                    view:
                                        v.status === 'approved'
                                            ? 'approved'
                                            : 'open',
                                })
                            "
                        >
                            {{
                                v.status === 'approved'
                                    ? 'Approved'
                                    : v.status === 'submitted'
                                      ? 'Waiting'
                                      : 'Draft'
                            }}
                            (v{{ v.number }})
                        </button>
                    </div>
                </section>

                <section
                    :class="HR_CARD"
                    class="flex flex-col gap-2 p-[18px]"
                    aria-labelledby="roster-grid-title"
                >
                    <div>
                        <h3
                            id="roster-grid-title"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Roster
                        </h3>
                        <p
                            v-if="planner.can.edit"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            Click a shift to edit it.
                        </p>
                    </div>
                    <!-- Desktop grid (from 1024 px) -->
                    <div class="hidden lg:block">
                        <OperationalTable
                            :label="`Roster for ${planner.branch.name}, ${roster.week.label}`"
                            :columns="8"
                            :empty="planner.rows.length === 0"
                            empty-message="No shifts yet. Use Add shift to plan the week."
                            min-width="620px"
                            :class="HR_TABLE"
                        >
                            <template #head>
                                <tr>
                                    <th scope="col" class="w-44">Staff</th>
                                    <th
                                        v-for="day in planner.days"
                                        :key="day.date"
                                        scope="col"
                                        class="w-[12%] !px-2"
                                    >
                                        {{ day.label }}
                                    </th>
                                </tr>
                            </template>
                            <template #body>
                                <tr
                                    v-for="row in planner.rows"
                                    :key="row.staffUserId"
                                >
                                    <th scope="row" class="font-normal">
                                        <span class="block font-semibold">{{
                                            row.name
                                        }}</span>
                                        <span
                                            class="block text-xs text-muted-foreground"
                                            >{{ row.role }}</span
                                        >
                                    </th>
                                    <td
                                        v-for="day in planner.days"
                                        :key="day.date"
                                        class="!px-2"
                                    >
                                        <div class="flex flex-col gap-1">
                                            <span
                                                v-if="row.leaveDays[day.date]"
                                                class="!whitespace-normal"
                                                :class="HR_CHIP.purple"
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
                                                class="group rounded-md text-left text-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                :class="
                                                    planner.can.edit &&
                                                    'cursor-pointer'
                                                "
                                                :aria-label="
                                                    planner.can.edit
                                                        ? `Edit shift: ${row.name}, ${day.long}, ${shift.startLabel} to ${shift.endLabel}`
                                                        : undefined
                                                "
                                                @click="
                                                    planner.can.edit &&
                                                    openEdit(shift)
                                                "
                                            >
                                                <span
                                                    class="block text-[13px] font-semibold whitespace-nowrap tabular-nums"
                                                    :class="
                                                        planner.can.edit &&
                                                        'text-primary underline underline-offset-[3px] group-hover:no-underline'
                                                    "
                                                    >{{
                                                        tightTime(
                                                            shift.startLabel,
                                                        )
                                                    }}–{{
                                                        tightTime(
                                                            shift.endLabel,
                                                        )
                                                    }}</span
                                                >
                                                <span
                                                    class="block text-muted-foreground"
                                                    >{{
                                                        [
                                                            shift.sessionLabel,
                                                            shift.roomName,
                                                            shift.stationLabel,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ')
                                                    }}</span
                                                >
                                            </component>
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row" class="font-semibold">
                                        Total on shift
                                    </th>
                                    <td
                                        v-for="(day, index) in planner.days"
                                        :key="day.date"
                                        class="!px-2 font-semibold tabular-nums"
                                    >
                                        <!-- prettier-ignore -->
                                        <span class="inline-flex items-center gap-2 whitespace-nowrap" data-test="day-total">{{ planner.totals[index] }}<template v-if="planner.onCallTotals[index] > 0"> · {{ planner.onCallTotals[index] }} on call</template></span>
                                        <span
                                            v-if="isShort(day.date)"
                                            class="block text-xs font-medium text-warning"
                                            >Short</span
                                        >
                                    </td>
                                </tr>
                            </template>
                        </OperationalTable>
                    </div>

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
                                class="flex items-center justify-between gap-2"
                            >
                                <h3 class="text-sm font-semibold">
                                    {{ day.long }}
                                </h3>
                                <StatusBadge
                                    v-if="isShort(day.date)"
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
                </section>

                <div class="grid items-start gap-4 lg:grid-cols-2">
                    <section
                        v-if="planner.warnings.length > 0"
                        :class="HR_CARD"
                        class="flex flex-col gap-2 p-[18px]"
                        aria-labelledby="roster-check"
                        data-test="roster-warnings"
                    >
                        <div>
                            <h3
                                id="roster-check"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                {{
                                    shown.status === 'approved'
                                        ? 'Short staffed'
                                        : 'Check before approval'
                                }}
                            </h3>
                            <p
                                v-if="planner.shortDays.length > 0"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                {{ shortLine }}
                            </p>
                        </div>
                        <ul class="flex flex-col text-[13.5px]">
                            <template
                                v-for="(group, gi) in shortGroups"
                                :key="gi"
                            >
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
                        <Button
                            v-if="canPost && firstShort"
                            as-child
                            class="w-fit"
                        >
                            <Link
                                :href="postHref(firstShort.date)"
                                data-test="post-open-shift"
                                >Post an open shift for
                                {{ firstShort.label }}</Link
                            >
                        </Button>
                    </section>
                    <section
                        v-if="planner.compliance"
                        :class="HR_CARD"
                        class="flex flex-col gap-3 p-[18px]"
                        aria-labelledby="roster-compliance"
                    >
                        <div>
                            <h3
                                id="roster-compliance"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                Compliance · {{ planner.branch.name }}
                            </h3>
                            <p class="text-[12.5px] text-muted-foreground">
                                Warnings only. They don't stop you saving or
                                sending the roster.
                            </p>
                        </div>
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
                </div>
            </template>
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

        <!-- Minimum staffing: reached from the planner until the HR Policies page is built. -->
        <section
            v-if="roster.tab === 'minimums' && roster.minimums"
            aria-labelledby="minimums-title"
            :class="HR_CARD"
            class="flex flex-col gap-3 p-[18px]"
        >
            <div>
                <h2
                    id="minimums-title"
                    class="text-[17px] font-semibold tracking-[-0.01em]"
                >
                    Minimum staffing
                </h2>
                <p class="text-[12.5px] text-muted-foreground">
                    Shown as a warning on the planner. It never blocks approval.
                </p>
            </div>
            <div class="grid w-full gap-2 sm:w-56">
                <Label for="minimum-branch">Branch</Label>
                <OperationalSelect
                    id="minimum-branch"
                    :model-value="roster.minimums.branch.id"
                    :options="
                        roster.minimums.branches.map((b) => ({
                            value: b.id,
                            label: b.name,
                        }))
                    "
                    label="Branch"
                    @update:model-value="changeBranch"
                />
            </div>
            <ErrorState v-if="errors.minimums" :message="errors.minimums" />
            <p v-if="minimumsEmpty" class="text-xs text-muted-foreground">
                No minimums set for {{ roster.minimums.branch.name }}.
            </p>

            <div class="hidden md:block">
                <OperationalTable
                    :label="`Minimum staffing for ${roster.minimums.branch.name}`"
                    :columns="4"
                    min-width="560px"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Session</th>
                            <th
                                v-for="role in roster.minimums.roles"
                                :key="role.value"
                                scope="col"
                            >
                                {{ role.plural }}
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="session in roster.staffingSessions"
                            :key="session.value"
                        >
                            <th scope="row" class="font-medium">
                                {{ session.label }}
                            </th>
                            <td
                                v-for="role in roster.minimums.roles"
                                :key="role.value"
                            >
                                <Input
                                    :id="`min-${session.value}-${role.value}`"
                                    v-model="
                                        minimumForm.values[session.value][
                                            role.value
                                        ]
                                    "
                                    type="number"
                                    min="0"
                                    max="20"
                                    class="w-24 tabular-nums"
                                    :aria-label="`Minimum ${role.plural}, ${session.label}, ${roster.minimums.branch.name}`"
                                    :aria-invalid="
                                        minimumError(session.value, role.value)
                                            ? 'true'
                                            : undefined
                                    "
                                />
                                <InputError
                                    :message="
                                        minimumError(session.value, role.value)
                                    "
                                />
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </div>
            <ul class="flex flex-col gap-3 md:hidden">
                <li
                    v-for="session in roster.staffingSessions"
                    :key="session.value"
                    class="rounded-xl border bg-card p-4"
                >
                    <h3 class="text-sm font-semibold">{{ session.label }}</h3>
                    <div class="mt-2 grid gap-3">
                        <div
                            v-for="role in roster.minimums.roles"
                            :key="role.value"
                            class="grid gap-2"
                        >
                            <Label
                                :for="`min-m-${session.value}-${role.value}`"
                                >{{ role.plural }}</Label
                            >
                            <Input
                                :id="`min-m-${session.value}-${role.value}`"
                                v-model="
                                    minimumForm.values[session.value][
                                        role.value
                                    ]
                                "
                                type="number"
                                min="0"
                                max="20"
                                class="tabular-nums"
                                :aria-invalid="
                                    minimumError(session.value, role.value)
                                        ? 'true'
                                        : undefined
                                "
                            />
                            <InputError
                                :message="
                                    minimumError(session.value, role.value)
                                "
                            />
                        </div>
                    </div>
                </li>
            </ul>
            <label
                class="flex min-h-11 cursor-pointer items-start gap-3 rounded-md border p-3 text-sm"
                data-test="plan-stations"
            >
                <input
                    v-model="minimumForm.plan_stations"
                    type="checkbox"
                    class="mt-0.5 size-4 shrink-0 accent-primary"
                />
                <span class="flex flex-col">
                    <span class="font-medium"
                        >Plan stations at
                        {{ roster.minimums.branch.name }}</span
                    >
                    <span class="text-muted-foreground"
                        >Show a warning in the planner when a CA, CA Supervisor
                        or Medical Assistant shift has no station. A warning
                        only: weeks can still be sent and approved.</span
                    >
                </span>
            </label>
            <InputError :message="errors.plan_stations" />
            <div>
                <Button
                    :disabled="minimumForm.processing"
                    @click="saveMinimums"
                >
                    {{ minimumForm.processing ? 'Saving…' : 'Save minimums' }}
                </Button>
            </div>

            <ComplianceRules
                v-if="roster.minimums.compliance"
                :settings="roster.minimums.compliance"
                :branch="roster.minimums.branch"
                :week="roster.week.start"
            />
        </section>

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
