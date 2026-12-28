<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import CompliancePanel from '@/components/hr/compliance/CompliancePanel.vue';
import ComplianceRules from '@/components/hr/compliance/ComplianceRules.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import MonthCalendar from '@/components/hr/roster/MonthCalendar.vue';
import PlannerMonth from '@/components/hr/roster/PlannerMonth.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
import { useRosterPage } from '@/composables/hr/useRosterPage';
import type {
    Minimums,
    Option,
    Planner,
    PlannerMonth as PlannerMonthData,
    RosterMonth,
    Shift,
} from '@/composables/hr/useRosterPage';
import { formatDisplayDate } from '@/lib/date-field';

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
    };
}>();

// State and actions live in useRosterPage.
const {
    errors,
    skipped,
    tabs,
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
// HR-22e: a plain word beside each copy result, so "not changed" never reads as an error (Daniel).
// Shift panel (owner picked C, 9 Dec): a live preview, day pills and the person's other shifts this week.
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
const shiftPreview = computed(() => {
    const d = shiftForm.date ? new Date(`${shiftForm.date}T00:00:00`) : null;
    const breakMin = Number(shiftForm.break_minutes) || 0;
    const hours = shiftHours(
        shiftForm.start_time,
        shiftForm.end_time,
        breakMin,
    );
    const [sh, sm] = shiftForm.start_time.split(':').map(Number);
    const [eh, em] = shiftForm.end_time.split(':').map(Number);
    const chips = Number.isFinite(hours)
        ? [
              hoursWord(hours),
              breakMin > 0 ? `${breakMin} min break` : 'No break',
          ]
        : [];

    if (Number.isFinite(hours) && eh * 60 + em <= sh * 60 + sm) {
        chips.push('Ends the next day');
    }

    return {
        tile:
            d && !Number.isNaN(d.getTime())
                ? {
                      day: d.getDate(),
                      weekday: d.toLocaleDateString('en-GB', {
                          weekday: 'short',
                      }),
                  }
                : null,
        time:
            shiftForm.start_time && shiftForm.end_time
                ? `${clock(shiftForm.start_time)} to ${clock(shiftForm.end_time)}`
                : 'Choose the time',
        line: [
            planner.value?.branch.name,
            staffOptions.value.find(
                (o) => o.value === Number(shiftForm.staff_user_id),
            )?.label ?? 'Who works?',
            sessionOptions.value.find((o) => o.value === shiftForm.session_type)
                ?.label,
        ]
            .filter(Boolean)
            .join(' · '),
        chips,
    };
});
const pill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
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

// Page 76 layout C (owner, 8 Dec 2026): a blue week card, the grid, and helpful info the person can hide.
const showInfo = ref(true);
const plannerWeek = computed(
    () =>
        props.roster.tab === 'planner' &&
        !!planner.value &&
        !isPlannerMonth.value,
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
const staffOnShifts = computed(
    () => (planner.value?.rows ?? []).filter((r) => r.shifts.length > 0).length,
);
const staffOnLeave = computed(
    () =>
        (planner.value?.rows ?? []).filter(
            (r) => Object.keys(r.leaveDays).length > 0,
        ).length,
);
const heroLine = computed(() => {
    const staff = `${staffOnShifts.value} staff rostered`;
    const leave =
        staffOnLeave.value === 0
            ? 'nobody on leave'
            : `${staffOnLeave.value} on leave this week`;

    return `${staff} · ${leave}`;
});
const barTop = computed(() => Math.max(1, ...(planner.value?.totals ?? [0])));
const barHeight = (n: number) =>
    `${Math.max(6, Math.round((n / barTop.value) * 100))}%`;
const dayWord = (label: string) => label.split(' ')[0];
const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .filter((w, i, all) => i === 0 || i === all.length - 1)
        .map((w) => w[0]?.toUpperCase() ?? '')
        .join('');
// Shift chips are tinted by session, never boxed (playbook: state is a tint).
const SESSION_TINT: Record<string, string> = {
    morning: 'bg-info-wash text-info',
    afternoon:
        'bg-[#efe6ff] text-[#5b2bb5] dark:bg-[#5b2bb5]/30 dark:text-[#d9c8ff]',
    evening:
        'bg-[#ffeadb] text-[#953b00] dark:bg-[#953b00]/30 dark:text-[#ffc9a3]',
    night: 'bg-[#e4e6fb] text-[#2f3a9e] dark:bg-[#2f3a9e]/35 dark:text-[#c4caff]',
    full_day: 'bg-success-wash text-success',
    on_call: 'bg-muted text-foreground',
};
const sessionTint = (type: string) =>
    SESSION_TINT[type] ?? 'bg-muted text-foreground';
const sessionsShown = computed(() => {
    const seen = new Map<string, string>();

    for (const row of planner.value?.rows ?? []) {
        for (const shift of row.shifts) {
            seen.set(shift.sessionType, shift.sessionLabel);
        }
    }

    return [...seen].map(([type, label]) => ({ type, label }));
});
// Readable on the blue card, light and dark.
const HERO_CHIP: Record<string, string> = {
    approved: 'bg-emerald-300 text-emerald-950',
    submitted: 'bg-amber-300 text-amber-950',
    draft: 'bg-white/20 text-white',
};
</script>

<template>
    <Head title="Roster" />
    <div class="flex w-full flex-col gap-4 px-4 py-4 md:px-5">
        <PageHeader eyebrow="Human Capital" title="Roster">
            <template #title-extra>
                <HrHubTabs hub="time" current="roster" />
            </template>
            <template v-if="plannerWeek && planner?.shown" #actions>
                <Button
                    variant="ghost"
                    size="sm"
                    class="max-xl:hidden"
                    :aria-expanded="showInfo"
                    aria-controls="roster-helpful-info"
                    data-test="helpful-info-toggle"
                    @click="showInfo = !showInfo"
                    >{{
                        showInfo ? 'Hide helpful info' : 'Show helpful info'
                    }}</Button
                >
            </template>
        </PageHeader>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-3">
            <!-- Owner, 9 Dec 2026: the same grey track and sliding pill as every other HR section group. -->
            <div
                v-if="tabs.length > 1"
                role="tablist"
                aria-label="Roster sections"
                class="relative mr-auto inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
            >
                <SlidingPill remember="hr-roster-tabs" />
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    type="button"
                    role="tab"
                    :aria-selected="roster.tab === t.value"
                    :class="[
                        'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8',
                        roster.tab === t.value
                            ? 'font-semibold text-foreground'
                            : '',
                    ]"
                    @click="roster.tab !== t.value && changeTab(t.value)"
                >
                    {{ t.label }}
                </button>
            </div>

            <!-- Page 76 C: branches are sliding pills; more than four fall back to the dropdown. -->
            <template v-if="roster.tab === 'planner' && planner">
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
                        class="min-h-11 rounded-full sm:min-h-8"
                        :class="
                            b.id === planner.branch.id
                                ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
                                : 'text-muted-foreground'
                        "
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
            </template>
            <!-- HR-15f: Week or Month on My roster; the choice is in the address (Daniel: segmented, aria-pressed). -->
            <div
                v-if="roster.tab === 'my' && roster.my"
                class="inline-flex w-fit rounded-full bg-muted p-[3px]"
                role="group"
                aria-label="Show my roster by"
                data-test="roster-view-switch"
            >
                <SlidingPill />
                <Button
                    variant="ghost"
                    size="sm"
                    class="min-h-11 rounded-full sm:min-h-8"
                    :class="
                        isMonth
                            ? ''
                            : 'bg-card text-foreground shadow-card ring-1 ring-foreground/15 hover:bg-card hover:text-foreground'
                    "
                    :aria-pressed="!isMonth"
                    @click="showWeek"
                    >Week</Button
                >
                <Button
                    variant="ghost"
                    size="sm"
                    class="min-h-11 rounded-full sm:min-h-8"
                    :class="
                        isMonth
                            ? 'bg-card text-foreground shadow-card ring-1 ring-foreground/15 hover:bg-card hover:text-foreground'
                            : ''
                    "
                    :aria-pressed="isMonth"
                    @click="showMonth()"
                    >Month</Button
                >
            </div>

            <!-- HR-22e: Week or Month on the planner, the same segmented control. -->
            <div
                v-if="roster.tab === 'planner' && planner"
                class="inline-flex w-fit rounded-full bg-muted p-[3px]"
                role="group"
                aria-label="Show the planner by"
                data-test="planner-view-switch"
            >
                <SlidingPill />
                <Button
                    variant="ghost"
                    size="sm"
                    class="min-h-11 rounded-full sm:min-h-8"
                    :class="
                        isPlannerMonth
                            ? ''
                            : 'bg-card text-foreground shadow-card ring-1 ring-foreground/15 hover:bg-card hover:text-foreground'
                    "
                    :aria-pressed="!isPlannerMonth"
                    @click="showPlannerWeek()"
                    >Week</Button
                >
                <Button
                    variant="ghost"
                    size="sm"
                    class="min-h-11 rounded-full sm:min-h-8"
                    :class="
                        isPlannerMonth
                            ? 'bg-card text-foreground shadow-card ring-1 ring-foreground/15 hover:bg-card hover:text-foreground'
                            : ''
                    "
                    :aria-pressed="isPlannerMonth"
                    @click="showPlannerMonth()"
                    >Month</Button
                >
            </div>

            <div
                v-if="isMonth && roster.month"
                class="flex flex-wrap items-center gap-2"
                data-test="month-switcher"
            >
                <div
                    class="inline-flex items-center rounded-full bg-card p-[3px] shadow-card"
                >
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11 rounded-full text-primary sm:size-8"
                        aria-label="Previous month"
                        @click="showMonth(roster.month.previous)"
                        ><ChevronLeft class="size-4" aria-hidden="true"
                    /></Button>
                    <span
                        class="px-2 text-sm font-semibold whitespace-nowrap tabular-nums"
                        data-test="month-label"
                        >{{ roster.month.label }}</span
                    >
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11 rounded-full text-primary sm:size-8"
                        aria-label="Next month"
                        @click="showMonth(roster.month.next)"
                        ><ChevronRight class="size-4" aria-hidden="true"
                    /></Button>
                </div>
                <Button
                    variant="secondary"
                    size="sm"
                    class="min-h-11 rounded-full sm:min-h-8"
                    @click="showMonth(roster.month.current)"
                    >This month</Button
                >
            </div>

            <div
                v-else-if="isPlannerMonth && roster.plannerMonth"
                class="flex flex-wrap items-center gap-2"
                data-test="planner-month-switcher"
            >
                <div
                    class="inline-flex items-center rounded-full bg-card p-[3px] shadow-card"
                >
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11 rounded-full text-primary sm:size-8"
                        aria-label="Previous month"
                        @click="showPlannerMonth(roster.plannerMonth.previous)"
                        ><ChevronLeft class="size-4" aria-hidden="true"
                    /></Button>
                    <span
                        class="px-2 text-sm font-semibold whitespace-nowrap tabular-nums"
                        data-test="planner-month-label"
                        >{{ roster.plannerMonth.label }}</span
                    >
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11 rounded-full text-primary sm:size-8"
                        aria-label="Next month"
                        @click="showPlannerMonth(roster.plannerMonth.next)"
                        ><ChevronRight class="size-4" aria-hidden="true"
                    /></Button>
                </div>
                <Button
                    variant="secondary"
                    size="sm"
                    class="min-h-11 rounded-full sm:min-h-8"
                    @click="showPlannerMonth(roster.plannerMonth.current)"
                    >This month</Button
                >
            </div>

            <div
                v-else-if="roster.tab !== 'minimums'"
                class="flex flex-wrap items-center gap-2"
                data-test="week-switcher"
            >
                <div
                    class="inline-flex items-center rounded-full bg-card p-[3px] shadow-card"
                >
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11 rounded-full text-primary sm:size-8"
                        aria-label="Previous week"
                        @click="visit({ week: roster.week.previous })"
                        ><ChevronLeft class="size-4" aria-hidden="true"
                    /></Button>
                    <span
                        class="px-2 text-sm font-semibold whitespace-nowrap tabular-nums"
                        data-test="week-label"
                        >{{ roster.week.label }}</span
                    >
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11 rounded-full text-primary sm:size-8"
                        aria-label="Next week"
                        @click="visit({ week: roster.week.next })"
                        ><ChevronRight class="size-4" aria-hidden="true"
                    /></Button>
                </div>
                <Button
                    variant="secondary"
                    size="sm"
                    class="min-h-11 rounded-full sm:min-h-8"
                    @click="visit({ week: roster.week.today })"
                    >This week</Button
                >
            </div>
        </div>

        <!-- My roster -->
        <section
            v-if="roster.tab === 'my' && roster.my"
            aria-labelledby="my-shifts"
            class="flex flex-col gap-3"
        >
            <!-- HR-5a: your expiring or expired credentials, in words; inside KPJaya only. -->
            <ul
                v-if="credentialReminders?.length"
                class="flex flex-col gap-1 text-sm"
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
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 id="my-shifts" class="text-base font-semibold">
                        My shifts
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        {{
                            isMonth
                                ? 'Your approved shifts and open shift asks for this month.'
                                : 'Your approved shifts for this week.'
                        }}
                        Times are in each branch's time.
                    </p>
                </div>
                <Button
                    v-if="roster.my.canClock"
                    as-child
                    class="min-h-11 sm:min-h-9"
                >
                    <!-- One Clock in (owner, 18 Nov 2026): the press is on Me. -->
                    <Link href="/my-day" data-test="roster-clock-link"
                        >Clock in on My day
                        <ArrowRight class="size-4" aria-hidden="true"
                    /></Link>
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
            <MonthCalendar
                v-if="isMonth && roster.month"
                :month="roster.month"
            />
            <EmptyState
                v-else-if="roster.my.days.length === 0"
                title="No approved shifts this week."
                description="Your roster appears here after the Director approves it."
            />
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="day in roster.my.days"
                    :key="day.date"
                    class="grid gap-2 rounded-xl border bg-card p-4 md:grid-cols-[10rem_1fr]"
                >
                    <h3 class="text-sm font-semibold">{{ day.label }}</h3>
                    <ul class="flex flex-col gap-2">
                        <li
                            v-for="shift in day.shifts"
                            :key="shift.id"
                            class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 text-sm"
                        >
                            <span class="font-medium tabular-nums">{{
                                timeText(shift)
                            }}</span>
                            <span>{{ shift.branch }}</span>
                            <Badge variant="outline">{{
                                shift.sessionLabel
                            }}</Badge>
                            <span
                                v-if="shift.breakMinutes > 0"
                                class="text-xs text-muted-foreground"
                                >Break {{ shift.breakMinutes }} min</span
                            >
                            <span
                                v-if="shift.roomName"
                                class="text-xs text-muted-foreground"
                                >{{ shift.roomName }}</span
                            >
                            <span
                                v-if="shift.stationLabel"
                                class="text-xs text-muted-foreground"
                                data-test="my-shift-station"
                                >{{ shift.stationLabel }}</span
                            >
                        </li>
                    </ul>
                </li>
            </ul>
        </section>

        <!-- Planner -->
        <section
            v-if="roster.tab === 'planner' && planner && !isPlannerMonth"
            aria-labelledby="planner-title"
            class="grid items-start gap-4"
            :class="shown && showInfo && 'xl:grid-cols-[minmax(0,1fr)_340px]'"
        >
            <h2 id="planner-title" class="sr-only">Week planner</h2>
            <div class="flex min-w-0 flex-col gap-4">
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
                    <!-- Page 76 C: the week at a glance on the blue card (the same gradient as the HR dashboard). -->
                    <section
                        aria-labelledby="roster-week-title"
                        class="relative flex flex-col gap-5 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:gap-6 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        data-test="roster-hero"
                    >
                        <span
                            class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]"
                            aria-hidden="true"
                        />
                        <div
                            class="relative flex min-w-0 flex-1 flex-col gap-1"
                        >
                            <p
                                id="roster-week-title"
                                class="text-sm text-white/85"
                            >
                                {{ planner.branch.name }} ·
                                {{ roster.week.label }}
                            </p>
                            <div class="flex flex-wrap items-center gap-2">
                                <p
                                    class="text-[38px] leading-tight font-bold tracking-tight tabular-nums"
                                >
                                    {{ shiftCount }}
                                    {{ shiftCount === 1 ? 'shift' : 'shifts' }}
                                </p>
                                <span
                                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                    :class="
                                        HERO_CHIP[shown.status] ??
                                        HERO_CHIP.draft
                                    "
                                    data-test="version-status"
                                    >{{ statusLabel[shown.status] }} · v{{
                                        shown.number
                                    }}</span
                                >
                            </div>
                            <p class="text-sm text-white/90">{{ heroLine }}</p>
                            <p
                                class="text-xs text-white/75"
                                data-test="version-line"
                            >
                                {{ versionLine }}
                                <template
                                    v-if="
                                        shown.returnReason &&
                                        shown.status === 'draft'
                                    "
                                >
                                    · returned:
                                    {{ shown.returnReason }}</template
                                >
                            </p>

                            <div
                                v-if="
                                    planner.approvedVersion &&
                                    planner.openVersion
                                "
                                class="relative mt-2 inline-flex w-fit max-w-full flex-wrap items-center gap-0.5 rounded-full bg-white/15 p-1"
                                role="group"
                                aria-label="Version shown"
                            >
                                <SlidingPill remember="hr-roster-version" />
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap transition-colors hover:bg-transparent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8 dark:hover:bg-transparent"
                                    :class="
                                        shown.id === planner.approvedVersion.id
                                            ? 'font-semibold text-foreground'
                                            : 'text-white/85 hover:text-white'
                                    "
                                    :aria-pressed="
                                        shown.id === planner.approvedVersion.id
                                    "
                                    @click="visit({ view: 'approved' })"
                                >
                                    Approved (v{{
                                        planner.approvedVersion.number
                                    }})
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap transition-colors hover:bg-transparent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8 dark:hover:bg-transparent"
                                    :class="
                                        shown.id === planner.openVersion.id
                                            ? 'font-semibold text-foreground'
                                            : 'text-white/85 hover:text-white'
                                    "
                                    :aria-pressed="
                                        shown.id === planner.openVersion.id
                                    "
                                    @click="visit({ view: 'open' })"
                                >
                                    {{
                                        planner.openVersion.status ===
                                        'submitted'
                                            ? 'Waiting'
                                            : 'Draft'
                                    }}
                                    (v{{ planner.openVersion.number }})
                                </Button>
                            </div>

                            <div
                                class="mt-3 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center"
                                data-test="planner-actions"
                            >
                                <Button
                                    v-if="planner.can.decide"
                                    class="bg-white text-[#0062cc] hover:bg-white/90"
                                    @click="openDialog('approve')"
                                    >Approve week</Button
                                >
                                <Button
                                    v-if="planner.can.decide"
                                    class="bg-white/15 text-white hover:bg-white/25"
                                    @click="openDialog('return')"
                                    >Return to draft</Button
                                >
                                <Button
                                    v-if="planner.can.submit"
                                    class="bg-white text-[#0062cc] hover:bg-white/90"
                                    @click="openDialog('submit')"
                                    >Send for approval</Button
                                >
                                <Button
                                    v-if="planner.can.edit"
                                    class="bg-white/15 text-white hover:bg-white/25"
                                    @click="openAdd()"
                                    >Add shift</Button
                                >
                                <Button
                                    v-if="planner.can.change"
                                    class="bg-white text-[#0062cc] hover:bg-white/90"
                                    @click="openDialog('change')"
                                    >Change this week</Button
                                >
                                <Button
                                    v-if="planner.can.discard"
                                    class="bg-white/15 text-white hover:bg-white/25 max-lg:min-h-11"
                                    @click="openDialog('discard')"
                                    >Discard draft</Button
                                >
                                <span
                                    v-if="planner.shortDays.length > 0"
                                    class="inline-flex w-fit items-center rounded-full bg-white/20 px-3 py-1 text-xs font-semibold"
                                    data-test="short-days-chip"
                                    >{{ planner.shortDays.length }} of
                                    {{ planner.days.length }} days short</span
                                >
                                <p
                                    v-if="
                                        shown.status === 'submitted' &&
                                        !planner.can.decide
                                    "
                                    class="text-sm text-white/85"
                                    data-test="waiting-note"
                                >
                                    {{
                                        shown.sentByYou
                                            ? 'You sent this week, so someone else must approve it.'
                                            : 'Waiting for the Director to approve.'
                                    }}
                                </p>
                            </div>
                        </div>

                        <div class="relative shrink-0" data-test="day-bars">
                            <p class="mb-2 text-xs text-white/85">
                                On shift each day
                            </p>
                            <div
                                class="flex h-24 items-end gap-2"
                                aria-hidden="true"
                            >
                                <span
                                    v-for="(day, index) in planner.days"
                                    :key="day.date"
                                    class="w-8 rounded-t-[10px] rounded-b-md sm:w-9"
                                    :class="
                                        isShort(day.date)
                                            ? 'bg-[#ffd27a] dark:bg-[#e8b04a]'
                                            : 'bg-white/85'
                                    "
                                    :style="{
                                        height: barHeight(
                                            planner.totals[index],
                                        ),
                                    }"
                                />
                            </div>
                            <p class="sr-only">
                                The grid below gives each day's total.
                            </p>
                            <div
                                class="mt-1 flex gap-2 text-xs text-white/85"
                                aria-hidden="true"
                            >
                                <span
                                    v-for="(day, index) in planner.days"
                                    :key="day.date"
                                    class="w-8 text-center whitespace-nowrap sm:w-9"
                                    >{{ dayWord(day.label) }}
                                    {{ planner.totals[index] }}</span
                                >
                            </div>
                        </div>
                    </section>

                    <!-- Desktop grid (from 1024 px) -->
                    <div class="hidden lg:block">
                        <OperationalTable
                            :label="`Roster for ${planner.branch.name}, ${roster.week.label}`"
                            :columns="8"
                            :empty="planner.rows.length === 0"
                            empty-message="No shifts yet. Use Add shift to plan the week."
                            min-width="620px"
                        >
                            <template #head>
                                <tr>
                                    <th scope="col" class="w-44">Staff</th>
                                    <th
                                        v-for="day in planner.days"
                                        :key="day.date"
                                        scope="col"
                                        class="!px-2"
                                    >
                                        <span class="xl:hidden">{{
                                            day.label
                                                .split(' ')
                                                .slice(0, 2)
                                                .join(' ')
                                        }}</span
                                        ><span class="max-xl:hidden">{{
                                            day.label
                                        }}</span>
                                    </th>
                                </tr>
                            </template>
                            <template #body>
                                <tr
                                    v-for="row in planner.rows"
                                    :key="row.staffUserId"
                                >
                                    <th
                                        scope="row"
                                        class="align-top font-normal"
                                    >
                                        <span class="flex items-start gap-2">
                                            <span
                                                class="grid size-8 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-bold text-primary"
                                                aria-hidden="true"
                                                >{{ initials(row.name) }}</span
                                            >
                                            <span class="min-w-0">
                                                <span
                                                    class="block font-medium"
                                                    >{{ row.name }}</span
                                                >
                                                <span
                                                    class="block text-xs text-muted-foreground"
                                                    >{{ row.role }}</span
                                                >
                                            </span>
                                        </span>
                                    </th>
                                    <td
                                        v-for="day in planner.days"
                                        :key="day.date"
                                        class="!px-2 align-top"
                                    >
                                        <div class="flex flex-col gap-1">
                                            <Badge
                                                v-if="row.leaveDays[day.date]"
                                                variant="outline"
                                                class="w-fit"
                                                data-test="on-leave-chip"
                                                >{{
                                                    row.leaveDays[day.date] ===
                                                    'half'
                                                        ? 'On leave (half day)'
                                                        : 'On leave'
                                                }}</Badge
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
                                                class="min-h-11 rounded-xl px-2 py-1 text-left text-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-xl:min-h-0 max-xl:px-1.5"
                                                :class="[
                                                    sessionTint(
                                                        shift.sessionType,
                                                    ),
                                                    planner.can.edit &&
                                                        'hover:brightness-95 dark:hover:brightness-110',
                                                ]"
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
                                                <!-- Each time stays whole, never "2:00 / PM" (Daniel, HR-5b nit); the dash stays with the start time. Under 1280 px the session word and the dots go, so a cell is at most three short lines. -->
                                                <span
                                                    class="block font-medium tabular-nums"
                                                    ><span
                                                        class="whitespace-nowrap"
                                                        >{{
                                                            shift.startLabel
                                                        }}
                                                        –</span
                                                    >{{ ' '
                                                    }}<span
                                                        class="whitespace-nowrap"
                                                        >{{
                                                            shift.endLabel
                                                        }}</span
                                                    ></span
                                                >
                                                <span class="block opacity-80">
                                                    <span
                                                        class="max-xl:hidden"
                                                        >{{
                                                            shift.sessionLabel
                                                        }}</span
                                                    ><span
                                                        v-if="shift.roomName"
                                                        class="max-xl:block"
                                                        ><span
                                                            class="max-xl:hidden"
                                                        >
                                                            ·
                                                        </span>
                                                        {{
                                                            shift.roomName
                                                        }}</span
                                                    ><span
                                                        v-if="
                                                            shift.stationLabel
                                                        "
                                                        class="max-xl:block"
                                                        ><span
                                                            class="max-xl:hidden"
                                                        >
                                                            ·
                                                        </span>
                                                        {{
                                                            shift.stationLabel
                                                        }}</span
                                                    >
                                                </span>
                                            </component>
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row" class="font-medium">
                                        Total on shift
                                    </th>
                                    <td
                                        v-for="(day, index) in planner.days"
                                        :key="day.date"
                                        class="tabular-nums"
                                    >
                                        <span
                                            class="inline-flex items-center gap-2 whitespace-nowrap"
                                            data-test="day-total"
                                        >
                                            <!-- prettier-ignore -->
                                            <span>{{ planner.totals[index] }}<template v-if="planner.onCallTotals[index] > 0"> · {{ planner.onCallTotals[index] }} on call</template></span>
                                            <StatusBadge
                                                v-if="isShort(day.date)"
                                                status="roster_short"
                                                label="Short"
                                                tone="warning"
                                            />
                                        </span>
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
                            class="rounded-xl border bg-card p-4"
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
                </template>
            </div>

            <aside
                v-if="shown"
                v-show="showInfo"
                id="roster-helpful-info"
                class="flex flex-col gap-4"
                aria-label="Helpful info"
            >
                <section
                    v-if="planner.warnings.length > 0"
                    role="status"
                    class="rounded-[22px] bg-card p-4 text-sm shadow-card dark:ring-1 dark:ring-white/5"
                    data-test="roster-warnings"
                >
                    <h3 class="font-semibold">
                        {{
                            shown?.status === 'approved'
                                ? 'Short staffed'
                                : 'Check before approval'
                        }}
                    </h3>
                    <template v-if="planner.shortDays.length > 0">
                        <p class="text-[12.5px] text-muted-foreground">
                            Minimum staffing not met on
                            {{ planner.shortDays.length }}
                            {{
                                planner.shortDays.length === 1 ? 'day' : 'days'
                            }}
                        </p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <span
                                v-for="day in planner.shortDays"
                                :key="day.date"
                                class="inline-flex rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-foreground/80"
                                >{{ day.label }}</span
                            >
                        </div>
                    </template>
                    <div
                        v-for="(group, gi) in shortGroups"
                        :key="gi"
                        class="mt-2 flex flex-col gap-1 rounded-[14px] bg-muted/50 px-3 py-2 text-[13px]"
                        data-test="roster-short-group"
                    >
                        <p
                            v-if="shortGroups.length > 1"
                            class="text-xs text-muted-foreground"
                        >
                            {{ group.days.join(', ') }}
                        </p>
                        <p v-for="row in group.sessions" :key="row.session">
                            <span v-if="row.session" class="font-semibold"
                                >{{ row.session }} ·
                            </span>
                            <span>{{ row.gaps.join(' · ') }}</span>
                        </p>
                    </div>
                    <ul
                        v-if="otherWarnings.length > 0"
                        class="mt-2 flex flex-col divide-y divide-border/60"
                    >
                        <li
                            v-for="warning in otherWarnings"
                            :key="warning"
                            class="py-2 text-[13px]"
                        >
                            {{ warning }}
                        </li>
                    </ul>
                </section>

                <section
                    class="flex flex-col gap-3 rounded-[22px] bg-card p-4 text-sm shadow-card dark:ring-1 dark:ring-white/5"
                >
                    <h3 class="font-semibold">Helpful info</h3>
                    <div
                        v-if="sessionsShown.length > 0"
                        class="flex flex-wrap gap-1.5"
                        data-test="session-legend"
                    >
                        <span
                            v-for="session in sessionsShown"
                            :key="session.type"
                            class="rounded-lg px-2 py-0.5 text-xs font-semibold"
                            :class="sessionTint(session.type)"
                            >{{ session.label }}</span
                        >
                    </div>
                    <CompliancePanel
                        v-if="planner.compliance"
                        :compliance="planner.compliance"
                        :branch="planner.branch.name"
                    />
                    <p class="text-muted-foreground">
                        Weekly shifts for each branch. The Director approves
                        each week before staff see it.
                    </p>
                </section>
            </aside>
        </section>

        <!-- HR-22e: the planner's month view -->
        <section
            v-else-if="roster.tab === 'planner' && planner && isPlannerMonth"
            aria-labelledby="planner-month-title"
            class="flex min-w-0 flex-col gap-3"
        >
            <h2 id="planner-month-title" class="sr-only">Planner by month</h2>
            <div class="flex flex-wrap items-end gap-3">
                <div class="grid w-full gap-2 sm:w-56">
                    <Label for="planner-branch">Branch</Label>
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
            </div>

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

            <template v-if="isPlannerMonth && roster.plannerMonth">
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
                <p class="text-xs text-muted-foreground">
                    Shifts for {{ planner.branch.name }}, in branch time. To
                    change a shift, open its week.
                </p>
                <PlannerMonth
                    :month="roster.plannerMonth"
                    :copying="copying"
                    :copy-error="copyError"
                    @open="(week) => showPlannerWeek(week)"
                    @copy="copyToMonth"
                />
            </template>
        </section>

        <!-- Minimum staffing -->
        <section
            v-if="roster.tab === 'minimums' && roster.minimums"
            aria-labelledby="minimums-title"
            class="flex max-w-5xl flex-col gap-3"
        >
            <div>
                <h2 id="minimums-title" class="text-base font-semibold">
                    Minimum staffing
                </h2>
                <p class="text-xs text-muted-foreground">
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

        <Sheet v-model:open="sheetOpen">
            <SheetContent
                side="right"
                class="w-full gap-0 overflow-y-auto sm:max-w-lg"
                data-test="shift-sheet"
            >
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle>{{
                        editing ? 'Edit shift' : 'Add shift'
                    }}</SheetTitle>
                    <SheetDescription class="sr-only"
                        >{{ planner?.branch.name }} ·
                        {{ roster.week.label }}</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="shift-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="saveShift"
                >
                    <ErrorState v-if="errors.roster" :message="errors.roster" />
                    <!-- The shift as it will sit on the roster; it follows the form. -->
                    <div
                        class="flex items-center gap-3 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        aria-live="polite"
                        data-test="shift-preview"
                    >
                        <div
                            v-if="shiftPreview.tile"
                            class="flex min-w-12 flex-col items-center rounded-[14px] bg-white/[0.18] px-2.5 py-1.5 leading-tight"
                        >
                            <span class="text-xl font-bold tabular-nums">{{
                                shiftPreview.tile.day
                            }}</span>
                            <span class="text-xs">{{
                                shiftPreview.tile.weekday
                            }}</span>
                        </div>
                        <div class="flex min-w-0 flex-col gap-0.5">
                            <p class="text-base font-semibold tabular-nums">
                                {{ shiftPreview.time }}
                            </p>
                            <p class="truncate text-[12.5px] text-white/85">
                                {{ shiftPreview.line }}
                            </p>
                            <p class="mt-1 flex flex-wrap gap-1.5">
                                <span
                                    v-for="c in shiftPreview.chips"
                                    :key="c"
                                    class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                    >{{ c }}</span
                                >
                            </p>
                        </div>
                    </div>

                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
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
                            <InputError
                                :message="shiftForm.errors.staff_user_id"
                            />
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
                                <template v-else
                                    >No other shifts this week.</template
                                >
                            </p>
                            <p
                                v-if="otherShifts.length"
                                class="flex flex-wrap gap-1.5"
                            >
                                <span
                                    v-for="s in otherShifts"
                                    :key="s.id"
                                    class="rounded-full bg-muted px-2.5 py-0.5 text-xs text-foreground/80 tabular-nums"
                                    >{{
                                        planner?.days.find(
                                            (d) => d.date === s.date,
                                        )?.label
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
                                class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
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
                                    :aria-pressed="
                                        shiftForm.station === o.value
                                    "
                                    @click="shiftForm.station = o.value"
                                    >{{ o.label }}</Button
                                >
                            </div>
                            <p
                                id="shift-station-help"
                                class="text-xs text-muted-foreground"
                            >
                                Where this CA, CA Supervisor or Medical
                                Assistant works on this shift.
                            </p>
                            <InputError :message="shiftForm.errors.station" />
                        </div>
                    </section>

                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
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
                                        shiftForm.errors.start_time
                                            ? 'true'
                                            : undefined
                                    "
                                />
                                <InputError
                                    :message="shiftForm.errors.start_time"
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="shift-end">End time *</Label>
                                <Input
                                    id="shift-end"
                                    v-model="shiftForm.end_time"
                                    type="time"
                                    :aria-invalid="
                                        shiftForm.errors.end_time
                                            ? 'true'
                                            : undefined
                                    "
                                    aria-describedby="shift-end-help"
                                />
                                <InputError
                                    :message="shiftForm.errors.end_time"
                                />
                            </div>
                            <p
                                id="shift-end-help"
                                class="col-span-2 text-xs text-muted-foreground"
                            >
                                If the end is earlier than the start, the shift
                                ends the next day.
                            </p>
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="shift-session">Session *</Label>
                            <div
                                id="shift-session"
                                class="relative grid grid-cols-3 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap"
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
                                    :class="
                                        pill(shiftForm.session_type === o.value)
                                    "
                                    :aria-pressed="
                                        shiftForm.session_type === o.value
                                    "
                                    @click="shiftForm.session_type = o.value"
                                    >{{ o.label }}</Button
                                >
                            </div>
                            <InputError
                                :message="shiftForm.errors.session_type"
                            />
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
                                            pill(
                                                Number(
                                                    shiftForm.break_minutes,
                                                ) === m,
                                            )
                                        "
                                        :aria-pressed="
                                            Number(shiftForm.break_minutes) ===
                                            m
                                        "
                                        @click="shiftForm.break_minutes = m"
                                        >{{
                                            m === 0 ? 'No break' : `${m} min`
                                        }}</Button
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
                            <InputError
                                :message="shiftForm.errors.break_minutes"
                            />
                        </div>
                    </section>

                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <div class="grid gap-1.5">
                            <Label for="shift-room">Proposed room</Label>
                            <div
                                v-if="roomOptions.length <= 5"
                                id="shift-room"
                                class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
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
                                A plan only. The doctor still chooses their room
                                on the day.
                            </p>
                            <InputError
                                :message="shiftForm.errors.branch_room_id"
                            />
                        </div>
                    </section>
                </form>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="shift-foot"
                >
                    <Button
                        v-if="editing"
                        type="button"
                        variant="ghost"
                        class="min-h-11 px-3 text-destructive"
                        @click="
                            removeError = '';
                            removeOpen = true;
                        "
                        >Remove shift</Button
                    >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="sheetOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="shift-form"
                        class="min-h-11 flex-[2]"
                        :disabled="shiftForm.processing"
                        >{{
                            shiftForm.processing ? 'Saving…' : 'Save shift'
                        }}</Button
                    >
                </div>
            </SheetContent>
        </Sheet>

        <OperationalConfirmDialog
            v-model:open="removeOpen"
            title="Remove this shift?"
            description="The shift is taken out of this draft."
            :hero="{
                label: 'Shift',
                value: formatDisplayDate(shiftForm.date),
                detail: `${removePerson} · ${shiftPreview.time}`,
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
