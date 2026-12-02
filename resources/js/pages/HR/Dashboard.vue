<script setup lang="ts">
// HR-9 /hr/dashboard: read-only aggregates for the Director and HR Manager (docs/teams/hr/HR-9-DESIGN.md).
// Today per branch, then the month. No salary, no leave type or reason, no score of a person.
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';

import { useDashboardPage } from '@/composables/hr/useDashboardPage';
import type {
    BranchCard,
    DashboardPageProps,
} from '@/composables/hr/useDashboardPage';

const props = defineProps<DashboardPageProps>();

const {
    monthLabel,
    chooseMonth,
    hours,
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
} = useDashboardPage(props);

// Pill and avatar colours of the demo (Wash backgrounds with the matching strong text).
const CHIP = {
    ok: 'bg-success-wash text-success',
    warn: 'bg-warning-wash text-warning',
    info: 'bg-info-wash text-info',
    mute: 'bg-background text-muted-foreground',
} as const;
const TINT = [
    'bg-[#e3f6f5] text-[#0b6f69] dark:bg-teal-950/70 dark:text-teal-200',
    'bg-[#f1ecfd] text-[#5a32a8] dark:bg-violet-950/70 dark:text-violet-200',
    'bg-warning-wash text-warning',
    'bg-info-wash text-info',
    'bg-[#fde7ef] dark:bg-brand/20 text-brand',
];
const chip =
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-[11.5px] font-semibold';
const card =
    'rounded-[26px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]';

// Label/value pairs of the month table, for the narrow cards. Same figures and the same "—" rules as the wide table.
const monthCells = (branch: BranchCard) => {
    const att = branch.month.attendance;
    const saved = props.dashboard.attendanceSettingsSaved;

    return [
        { label: 'Days clocked', text: String(att?.daysClocked ?? '—') },
        { label: 'Late', text: saved ? String(att?.late ?? '—') : '—' },
        {
            label: 'Left early',
            text: saved ? String(att?.leftEarly ?? '—') : '—',
        },
        {
            label: 'No clock-in / out',
            text: saved && att ? `${att.noClockIn} / ${att.noClockOut}` : '—',
        },
        {
            label: 'Approved OT',
            text: branch.month.overtime
                ? hours(branch.month.overtime.approvedMinutes)
                : '—',
        },
        {
            label: 'Leave days',
            text: branch.month.leave ? String(branch.month.leave.days) : '—',
        },
    ];
};
const staffingChip = (state: string | undefined) =>
    state === 'enough'
        ? { text: 'Enough', tone: CHIP.ok }
        : state === 'short'
          ? { text: 'Short', tone: CHIP.warn }
          : state === 'no_roster'
            ? { text: 'No shifts today', tone: CHIP.mute }
            : state === 'not_set'
              ? { text: 'Minimum staffing not set', tone: CHIP.mute }
              : { text: 'Closed', tone: CHIP.mute };
const attention = computed(() => [
    {
        href: '/hr/attendance',
        k: 'Attendance corrections waiting',
        v: '—',
        tone: CHIP.mute,
    },
    {
        href: '/hr/attendance',
        k: 'Overtime requests waiting',
        v: '—',
        tone: CHIP.mute,
    },
    {
        href: '/hr/credentials?tab=register',
        k: 'Credentials expiring in 60 days',
        v:
            props.dashboard.workPermits === null
                ? '—'
                : String(props.dashboard.workPermits),
        tone: props.dashboard.workPermits ? CHIP.warn : CHIP.mute,
    },
    {
        href: '/hr/sops',
        k: 'SOP not acknowledged yet',
        v: '—',
        tone: CHIP.mute,
    },
    {
        href: '/hr/records',
        k: 'Bank changes to confirm',
        v: '—',
        tone: CHIP.mute,
    },
]);
</script>

<template>
    <Head title="Human Capital dashboard" />
    <div
        class="flex min-w-0 flex-1 flex-col text-[14px] leading-[1.45]"
        data-test="hr-dashboard"
    >
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur"
        >
            <div class="text-[13px] text-muted-foreground">Human Capital</div>
            <span aria-hidden="true" class="text-[#c4c4cc]">/</span>
            <div class="text-[13px] font-semibold">Dashboard</div>
            <span
                class="rounded-full bg-card px-2.5 py-1 text-xs font-semibold text-muted-foreground ring-1 ring-foreground/[0.06]"
                >Read only · adds up roster, leave and attendance</span
            >
            <span class="sr-only">Read only; it changes nothing.</span>
            <div class="ml-auto flex flex-wrap items-center gap-3">
                <Label for="dashboard-month" class="sr-only">Month</Label>
                <div class="w-44">
                    <OperationalSelect
                        id="dashboard-month"
                        :model-value="dashboard.month"
                        :options="dashboard.months"
                        label="Month"
                        trigger-class="!h-[38px] rounded-full text-[14px] max-lg:!h-11"
                        @update:model-value="chooseMonth"
                    />
                </div>
                <ActionLink
                    v-if="dashboard.can.roster"
                    href="/hr/roster"
                    class="min-h-[38px] rounded-full bg-foreground px-5 text-[14px] font-semibold text-background max-lg:min-h-11 dark:bg-primary dark:text-primary-foreground"
                    >Open roster planner</ActionLink
                >
            </div>
        </header>

        <div class="flex flex-col gap-1 px-5 pt-3">
            <h1 class="sr-only">HR dashboard</h1>
            <SyntheticNote />
            <p class="text-[12.5px] text-muted-foreground" data-test="as-of">
                As of {{ dashboard.now }} (Kuala Lumpur time).
            </p>
        </div>

        <p
            v-if="dashboard.workPermits"
            class="mx-5 mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 rounded-xl border border-warning/40 bg-warning/10 px-4 py-3 text-sm"
            data-test="dashboard-work-permits"
        >
            <span class="font-medium"
                >{{ dashboard.workPermits }}
                {{
                    dashboard.workPermits === 1
                        ? 'work permit expires soon or has expired.'
                        : 'work permits expire soon or have expired.'
                }}</span
            >
            <Link
                href="/hr/credentials?tab=register"
                class="min-h-11 content-center underline underline-offset-4 lg:min-h-0"
                >Open the credentials register</Link
            >
        </p>

        <EmptyState
            v-if="dashboard.branches.length === 0"
            class="mx-5 mt-3"
            title="No active branch."
            description="Add a branch first."
        />

        <div
            class="grid items-start gap-4 px-5 pt-4 pb-5 xl:grid-cols-[300px_minmax(0,1fr)_320px]"
        >
            <!-- Left: today per branch -->
            <aside
                class="flex min-w-0 flex-col gap-3"
                aria-labelledby="h-today"
            >
                <div class="flex items-baseline justify-between px-2 pt-0.5">
                    <h2
                        id="h-today"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Today per branch
                    </h2>
                    <span class="text-xs text-[#8a8a93]">{{
                        dashboard.now
                    }}</span>
                </div>
                <section
                    v-for="branch in dashboard.branches"
                    :key="branch.id"
                    class="flex flex-col gap-2 rounded-[22px] bg-card px-4 py-3.5 shadow-card ring-1 ring-foreground/[0.04]"
                    :aria-labelledby="`branch-${branch.id}`"
                    data-test="branch-card"
                >
                    <div class="flex items-center gap-2">
                        <h3
                            :id="`branch-${branch.id}`"
                            class="flex-1 text-[15px] font-semibold"
                        >
                            {{ branch.name }}
                        </h3>
                        <template v-if="branch.today">
                            <span
                                v-if="branch.today.staffing"
                                :class="[
                                    chip,
                                    staffingChip(branch.today.staffing.state)
                                        .tone,
                                ]"
                                >{{
                                    staffingChip(branch.today.staffing.state)
                                        .text
                                }}</span
                            >
                        </template>
                    </div>
                    <div
                        v-if="branch.today"
                        class="flex flex-col gap-2"
                        data-test="today"
                    >
                        <div class="flex gap-3.5 text-[13px]">
                            <span
                                v-if="branch.today.rostered"
                                data-test="rostered"
                                ><span class="font-semibold">{{
                                    branch.today.rostered.count
                                }}</span
                                >&nbsp;<span class="text-muted-foreground"
                                    >rostered now</span
                                ></span
                            >
                            <span
                                v-if="branch.today.clockedIn"
                                data-test="clocked-in"
                                ><span class="font-semibold"
                                    >{{ branch.today.clockedIn.count }}
                                    of
                                    {{
                                        branch.today.rostered?.count ??
                                        branch.today.clockedIn.count
                                    }}</span
                                >&nbsp;<span class="text-muted-foreground"
                                    >clocked in</span
                                ></span
                            >
                        </div>
                        <div
                            v-if="branch.today.rostered?.noDoctor"
                            class="rounded-xl bg-warning-wash px-2.5 py-2 text-[12.5px] font-medium text-warning"
                        >
                            No Resident Doctor rostered now
                        </div>
                        <p
                            v-if="branch.today.staffing?.state === 'enough'"
                            class="sr-only"
                        >
                            Enough staff today
                        </p>
                        <p
                            v-else-if="branch.today.staffing?.state === 'short'"
                            class="sr-only"
                        >
                            Short of staff today
                        </p>
                        <div
                            v-for="message in branch.today.staffing?.messages ??
                            []"
                            :key="message"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            {{ message }}
                        </div>
                        <template
                            v-if="branch.today.staffing?.state === 'not_set'"
                        >
                            <p class="sr-only">Minimum staffing not set</p>
                            <ActionLink
                                v-if="dashboard.can.roster"
                                :href="`/hr/roster?tab=minimums&branch=${branch.id}`"
                                variant="outline"
                                class="h-auto max-w-full py-2 text-center whitespace-normal max-lg:min-h-11"
                                data-test="set-minimums"
                            >
                                Set minimum staffing
                            </ActionLink>
                        </template>
                        <p
                            v-if="branch.today.staffing?.state === 'no_roster'"
                            class="sr-only"
                        >
                            No shifts today
                        </p>
                        <template v-if="branch.today.rostered">
                            <p
                                v-if="branch.today.rostered.onCall.length"
                                class="text-[12.5px]"
                                data-test="on-call-now"
                            >
                                <span class="text-[#8a8a93]">On call:</span>
                                <template
                                    v-for="(p, i) in branch.today.rostered
                                        .onCall"
                                    :key="`oncall-${p.name}-${i}`"
                                    >{{ i > 0 ? ', ' : ' ' }}{{ p.name }}
                                    <span class="text-muted-foreground"
                                        >({{ p.role }}, until
                                        {{ p.until }})</span
                                    ></template
                                >
                                <template
                                    v-if="
                                        branch.today.rostered.onCallCount >
                                        branch.today.rostered.onCall.length
                                    "
                                    >, and
                                    {{
                                        branch.today.rostered.onCallCount -
                                        branch.today.rostered.onCall.length
                                    }}
                                    more</template
                                >
                            </p>
                        </template>
                        <div
                            v-if="branch.today.onLeave"
                            class="text-[12.5px]"
                            data-test="on-leave"
                        >
                            <span class="text-[#8a8a93]">On leave today:</span>
                            <template v-if="branch.today.onLeave.count === 0">
                                Nobody</template
                            >
                            <template v-else>
                                <template
                                    v-for="(p, i) in branch.today.onLeave
                                        .people"
                                    :key="`${p.name}-${i}`"
                                    >{{ i > 0 ? ', ' : ' ' }}{{ p.name }}
                                    <span class="text-muted-foreground"
                                        >({{
                                            p.half ? 'half day' : 'on leave'
                                        }})</span
                                    ></template
                                >
                                <template
                                    v-if="
                                        branch.today.onLeave.count >
                                        branch.today.onLeave.people.length
                                    "
                                    >, and
                                    {{
                                        branch.today.onLeave.count -
                                        branch.today.onLeave.people.length
                                    }}
                                    more</template
                                >
                            </template>
                        </div>
                    </div>
                    <p v-else class="text-[12.5px] text-muted-foreground">
                        Today's figures are not shown for this account.
                    </p>
                </section>
                <span class="px-2 text-xs text-[#8a8a93]" data-test="rules-note"
                    >"Enough" and "Short" are for today, by the roster planner's
                    own rule. Minimums apply to every day. Leave never shows its
                    type or reason.</span
                >
            </aside>

            <!-- Middle: strip, detail panel, month table, rostered now -->
            <main class="flex min-w-0 flex-col gap-3.5">
                <div class="flex flex-wrap gap-2.5">
                    <div
                        class="flex flex-[1_1_140px] items-baseline gap-2 rounded-[18px] bg-gradient-to-br from-[#e0457f] via-brand to-[#7a2bd1] px-4 py-2.5 text-white"
                        data-test="tile-clocked"
                    >
                        <span
                            class="flex-none text-[18px] font-semibold tracking-[-0.02em] whitespace-nowrap"
                            >{{ clockedTotal }} of {{ rosteredTotal }}</span
                        ><span class="text-[12.5px] opacity-85"
                            >clocked in now</span
                        >
                    </div>
                    <button
                        type="button"
                        class="flex flex-[1_1_140px] cursor-pointer items-baseline gap-2 rounded-[18px] bg-card px-4 py-2.5 text-left shadow-card ring-1 ring-foreground/[0.04] max-lg:min-h-11"
                        :aria-expanded="openTile === 'short'"
                        aria-controls="x-panel"
                        @click="toggleTile('short')"
                    >
                        <span
                            class="flex-none text-[18px] font-semibold tracking-[-0.02em] whitespace-nowrap"
                            >{{ shortBranches.length }}</span
                        ><span class="text-[12.5px] text-muted-foreground"
                            >branch short today</span
                        ><span
                            aria-hidden="true"
                            class="ml-auto text-muted-foreground transition-transform"
                            :class="{ 'rotate-180': openTile === 'short' }"
                            >⌄</span
                        >
                    </button>
                    <button
                        type="button"
                        class="flex flex-[1_1_140px] cursor-pointer items-baseline gap-2 rounded-[18px] bg-card px-4 py-2.5 text-left shadow-card ring-1 ring-foreground/[0.04] max-lg:min-h-11"
                        :aria-expanded="openTile === 'leave'"
                        aria-controls="x-panel"
                        @click="toggleTile('leave')"
                    >
                        <span
                            class="flex-none text-[18px] font-semibold tracking-[-0.02em] whitespace-nowrap"
                            >{{ leaveTotal }}</span
                        ><span class="text-[12.5px] text-muted-foreground"
                            >on leave today</span
                        ><span
                            aria-hidden="true"
                            class="ml-auto text-muted-foreground transition-transform"
                            :class="{ 'rotate-180': openTile === 'leave' }"
                            >⌄</span
                        >
                    </button>
                    <button
                        type="button"
                        class="flex flex-[2_1_100%] cursor-pointer items-baseline gap-2 rounded-[18px] bg-card px-4 py-2.5 text-left shadow-card ring-1 ring-foreground/[0.04] max-lg:min-h-11 sm:flex-[2_1_300px]"
                        :aria-expanded="openTile === 'overtime'"
                        data-test="tile-overtime"
                        aria-controls="x-panel"
                        @click="toggleTile('overtime')"
                    >
                        <span
                            class="flex-none text-[18px] font-semibold tracking-[-0.02em] whitespace-nowrap"
                            >{{
                                hasOvertime ? hours(overtimeMinutes) : '—'
                            }}</span
                        ><span
                            class="text-[12.5px] whitespace-nowrap text-muted-foreground"
                            >approved overtime this month</span
                        ><span
                            aria-hidden="true"
                            class="ml-auto text-muted-foreground transition-transform"
                            :class="{ 'rotate-180': openTile === 'overtime' }"
                            >⌄</span
                        >
                    </button>
                </div>

                <section
                    v-if="openTile"
                    id="x-panel"
                    class="rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]"
                    :aria-label="
                        openTile === 'short'
                            ? 'Branch short today'
                            : openTile === 'leave'
                              ? 'On leave today'
                              : `Approved overtime · ${monthLabel}`
                    "
                    data-test="detail-panel"
                >
                    <div class="flex flex-col gap-2.5 px-4 pt-4 pb-3.5">
                        <div class="flex flex-wrap items-center gap-2.5 px-1">
                            <h2
                                class="text-base font-semibold tracking-[-0.01em]"
                            >
                                {{
                                    openTile === 'short'
                                        ? 'Branch short today'
                                        : openTile === 'leave'
                                          ? 'On leave today'
                                          : `Approved overtime · ${monthLabel}`
                                }}
                            </h2>
                            <span class="text-[12.5px] text-[#8a8a93]">{{
                                openTile === 'short'
                                    ? "Against each branch's minimum staffing · approved rosters only"
                                    : openTile === 'leave'
                                      ? 'All branches · type and reason are not shown here'
                                      : 'Minutes as approved · no money worked out here'
                            }}</span>
                            <span
                                class="ml-auto flex flex-wrap items-center gap-1.5"
                            >
                                <template v-if="openTile === 'overtime'">
                                    <button
                                        v-for="b in dashboard.branches"
                                        :key="b.id"
                                        type="button"
                                        :aria-pressed="overtimeBranch === b.id"
                                        class="min-h-8 cursor-pointer rounded-full px-3 text-[12.5px] font-medium max-lg:min-h-11"
                                        :class="
                                            overtimeBranch === b.id
                                                ? 'bg-foreground text-background dark:bg-primary dark:text-primary-foreground'
                                                : 'bg-background text-muted-foreground'
                                        "
                                        @click="
                                            overtimeBranch =
                                                overtimeBranch === b.id
                                                    ? null
                                                    : b.id
                                        "
                                    >
                                        {{ b.name }}
                                    </button>
                                </template>
                                <button
                                    type="button"
                                    class="min-h-8 cursor-pointer px-2 text-[12.5px] font-semibold text-muted-foreground max-lg:min-h-11"
                                    @click="openTile = null"
                                >
                                    Hide
                                </button>
                            </span>
                        </div>
                        <div
                            role="table"
                            class="flex max-h-80 flex-col overflow-y-auto p-1"
                        >
                            <template v-if="openTile === 'short'">
                                <div
                                    role="row"
                                    class="grid grid-cols-[minmax(110px,1fr)_80px_90px_minmax(200px,2fr)_90px] gap-3 px-2.5 pb-1.5 text-[11px] font-semibold tracking-[0.04em] text-[#8a8a93] uppercase"
                                >
                                    <span role="columnheader">Branch</span
                                    ><span role="columnheader">Rostered</span
                                    ><span role="columnheader">Clocked in</span
                                    ><span role="columnheader"
                                        >What is short</span
                                    ><span role="columnheader">Status</span>
                                </div>
                                <div
                                    v-for="b in shortBranches"
                                    :key="b.id"
                                    role="row"
                                    class="grid min-h-11 grid-cols-[minmax(110px,1fr)_80px_90px_minmax(200px,2fr)_90px] items-center gap-3 border-b border-background px-2.5 text-[13.5px]"
                                >
                                    <span role="cell" class="font-medium">{{
                                        b.name
                                    }}</span
                                    ><span role="cell">{{
                                        b.today?.rostered?.count ?? '—'
                                    }}</span
                                    ><span role="cell"
                                        >{{ b.today?.clockedIn?.count ?? '—' }}
                                        of
                                        {{
                                            b.today?.rostered?.count ?? '—'
                                        }}</span
                                    ><span role="cell">{{
                                        b.today?.staffing?.messages.join(' ') ||
                                        '—'
                                    }}</span
                                    ><span role="cell"
                                        ><span :class="[chip, CHIP.warn]"
                                            >Short</span
                                        ></span
                                    >
                                </div>
                                <p
                                    v-if="shortBranches.length === 0"
                                    class="px-2.5 py-3 text-[13px] text-muted-foreground"
                                >
                                    No branch is short today.
                                </p>
                            </template>
                            <template v-else-if="openTile === 'leave'">
                                <div
                                    role="row"
                                    class="grid grid-cols-[minmax(150px,1.4fr)_minmax(100px,1fr)_150px] gap-3 px-2.5 pb-1.5 text-[11px] font-semibold tracking-[0.04em] text-[#8a8a93] uppercase"
                                >
                                    <span role="columnheader">Staff</span
                                    ><span role="columnheader">Branch</span
                                    ><span role="columnheader">Today</span>
                                </div>
                                <div
                                    v-for="(r, i) in leaveRows"
                                    :key="`${r.name}-${i}`"
                                    role="row"
                                    class="grid min-h-11 grid-cols-[minmax(150px,1.4fr)_minmax(100px,1fr)_150px] items-center gap-3 border-b border-background px-2.5 text-[13.5px]"
                                >
                                    <span role="cell" class="font-medium">{{
                                        r.name
                                    }}</span
                                    ><span role="cell">{{ r.branch }}</span
                                    ><span role="cell"
                                        ><span :class="[chip, CHIP.mute]">{{
                                            r.today
                                        }}</span></span
                                    >
                                </div>
                                <p
                                    v-if="leaveRows.length === 0"
                                    class="px-2.5 py-3 text-[13px] text-muted-foreground"
                                >
                                    Nobody is on leave today.
                                </p>
                            </template>
                            <template v-else>
                                <div
                                    role="row"
                                    class="grid grid-cols-[minmax(150px,1.6fr)_110px] gap-3 px-2.5 pb-1.5 text-[11px] font-semibold tracking-[0.04em] text-[#8a8a93] uppercase"
                                >
                                    <span role="columnheader">Branch</span
                                    ><span
                                        role="columnheader"
                                        class="text-right"
                                        >Approved</span
                                    >
                                </div>
                                <div
                                    v-for="r in overtimeRows"
                                    :key="r.id"
                                    role="row"
                                    class="grid min-h-11 grid-cols-[minmax(150px,1.6fr)_110px] items-center gap-3 border-b border-background px-2.5 text-[13.5px] tabular-nums"
                                >
                                    <span role="cell" class="font-medium">{{
                                        r.branch
                                    }}</span
                                    ><span role="cell" class="text-right">{{
                                        hours(r.minutes)
                                    }}</span>
                                </div>
                                <p
                                    v-if="overtimeRows.length === 0"
                                    class="px-2.5 py-3 text-[13px] text-muted-foreground"
                                >
                                    Overtime is not shown for this account.
                                </p>
                            </template>
                        </div>
                        <p class="px-1 text-xs text-[#8a8a93]">
                            {{
                                openTile === 'short'
                                    ? 'A shortfall is a warning; it blocks nothing.'
                                    : openTile === 'overtime'
                                      ? `Total ${hours(overtimeMinutes)}. Pay for overtime is worked out in Payroll, not here.`
                                      : ''
                            }}
                        </p>
                    </div>
                </section>

                <section
                    class="@container flex flex-none flex-col gap-0.5 rounded-[26px] bg-card px-3.5 pt-4 pb-2.5 shadow-card ring-1 ring-foreground/[0.04]"
                    aria-labelledby="h-month"
                    data-test="month"
                >
                    <div class="mx-1.5 mb-2 flex items-baseline gap-2.5">
                        <h2
                            id="h-month"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            {{ monthLabel }}
                        </h2>
                        <span class="text-[12.5px] text-[#8a8a93]"
                            >per branch, branch-local dates</span
                        >
                    </div>
                    <!-- Narrow cards (phones and the 1366 px desktop, where the centre column is narrow): label/value pairs, no sideways scroll. -->
                    <ul
                        class="flex flex-col @min-[760px]:hidden"
                        data-test="month-cards"
                        aria-label="Month figures per branch"
                    >
                        <li
                            v-for="branch in dashboard.branches"
                            :key="branch.id"
                            class="border-b border-background px-2.5 py-3 tabular-nums"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="font-medium">{{
                                    branch.name
                                }}</span>
                                <span class="text-xs text-[#8a8a93]"
                                    >Short days:
                                    <span
                                        v-if="
                                            branch.month.shortfallDays === null
                                        "
                                        >—</span
                                    ><span
                                        v-else-if="
                                            branch.month.shortfallDays === 0
                                        "
                                        class="font-semibold text-foreground"
                                        >0</span
                                    ><span v-else :class="[chip, CHIP.warn]">{{
                                        branch.month.shortfallDays
                                    }}</span></span
                                >
                            </div>
                            <dl
                                class="mt-1.5 grid grid-cols-2 gap-x-4 gap-y-1.5 text-[13px] @min-[480px]:grid-cols-3"
                            >
                                <div
                                    v-for="cell in monthCells(branch)"
                                    :key="cell.label"
                                >
                                    <dt class="text-xs text-muted-foreground">
                                        {{ cell.label }}
                                    </dt>
                                    <dd class="font-medium">{{ cell.text }}</dd>
                                </div>
                            </dl>
                            <ActionLink
                                v-if="
                                    branch.month.shortfallDays === null &&
                                    dashboard.can.roster
                                "
                                :href="`/hr/roster?tab=minimums&branch=${branch.id}`"
                                variant="outline"
                                class="mt-2 h-auto max-w-full py-1 text-center text-xs whitespace-normal max-lg:min-h-11"
                            >
                                Set minimum staffing
                            </ActionLink>
                        </li>
                    </ul>
                    <div
                        class="hidden @min-[760px]:block"
                        data-test="month-table"
                    >
                        <div>
                            <div
                                class="flex gap-2.5 px-2.5 pb-1.5 text-[11px] font-semibold tracking-[0.04em] text-[#8a8a93] uppercase"
                            >
                                <span class="flex-[1_1_110px]">Branch</span>
                                <span class="w-[74px] flex-none text-right"
                                    >Days clocked</span
                                >
                                <span class="w-[52px] flex-none text-right"
                                    >Late</span
                                >
                                <span class="w-[66px] flex-none text-right"
                                    >Left early</span
                                >
                                <span class="w-[84px] flex-none text-right"
                                    >No clock-in / out</span
                                >
                                <span class="w-[82px] flex-none text-right"
                                    >Approved OT</span
                                >
                                <span class="w-[70px] flex-none text-right"
                                    >Leave days</span
                                >
                                <span class="w-16 flex-none text-right"
                                    >Short days</span
                                >
                            </div>
                            <div
                                v-for="branch in dashboard.branches"
                                :key="branch.id"
                                class="flex min-h-11 items-center gap-2.5 border-b border-background px-2.5 py-1.5 tabular-nums"
                            >
                                <span class="flex-[1_1_110px] font-medium">{{
                                    branch.name
                                }}</span>
                                <span class="w-[74px] flex-none text-right">{{
                                    branch.month.attendance?.daysClocked ?? '—'
                                }}</span>
                                <span class="w-[52px] flex-none text-right"
                                    ><template
                                        v-if="dashboard.attendanceSettingsSaved"
                                        >{{
                                            branch.month.attendance?.late ?? '—'
                                        }}</template
                                    ><template v-else>—</template></span
                                >
                                <span class="w-[66px] flex-none text-right"
                                    ><template
                                        v-if="dashboard.attendanceSettingsSaved"
                                        >{{
                                            branch.month.attendance
                                                ?.leftEarly ?? '—'
                                        }}</template
                                    ><template v-else>—</template></span
                                >
                                <span class="w-[84px] flex-none text-right"
                                    ><template
                                        v-if="
                                            dashboard.attendanceSettingsSaved &&
                                            branch.month.attendance
                                        "
                                        >{{ branch.month.attendance.noClockIn }}
                                        /
                                        {{
                                            branch.month.attendance.noClockOut
                                        }}</template
                                    ><template v-else>—</template></span
                                >
                                <span class="w-[82px] flex-none text-right">{{
                                    branch.month.overtime
                                        ? hours(
                                              branch.month.overtime
                                                  .approvedMinutes,
                                          )
                                        : '—'
                                }}</span>
                                <span class="w-[70px] flex-none text-right">{{
                                    branch.month.leave
                                        ? branch.month.leave.days
                                        : '—'
                                }}</span>
                                <span class="w-16 flex-none text-right">
                                    <template
                                        v-if="
                                            branch.month.shortfallDays !== null
                                        "
                                    >
                                        <span
                                            v-if="
                                                branch.month.shortfallDays === 0
                                            "
                                            class="text-muted-foreground"
                                            >0</span
                                        >
                                        <span
                                            v-else
                                            :class="[chip, CHIP.warn]"
                                            >{{
                                                branch.month.shortfallDays
                                            }}</span
                                        >
                                    </template>
                                    <template v-else>
                                        <ActionLink
                                            v-if="dashboard.can.roster"
                                            :href="`/hr/roster?tab=minimums&branch=${branch.id}`"
                                            variant="outline"
                                            class="h-auto max-w-full py-1 text-center text-xs whitespace-normal max-lg:min-h-11"
                                        >
                                            Set minimum staffing
                                        </ActionLink>
                                        <template v-else>—</template>
                                    </template>
                                </span>
                            </div>
                        </div>
                    </div>
                    <span
                        class="px-2.5 pt-2 pb-0.5 text-xs text-[#8a8a93]"
                        data-test="month-note"
                        >Late and early count only after HR saved a grace
                        period. Leave days are all types added together. No
                        ranking and no score of any person.</span
                    >
                    <p
                        v-if="
                            dashboard.can.attendance &&
                            !dashboard.attendanceSettingsSaved
                        "
                        class="px-2.5 text-xs text-muted-foreground"
                    >
                        Late, left early and missing clock times stay hidden
                        until HR saves attendance settings.
                    </p>
                </section>

                <section
                    class="flex flex-col gap-0.5 rounded-[26px] bg-card px-3.5 pt-4 pb-2.5 shadow-card ring-1 ring-foreground/[0.04]"
                    aria-labelledby="h-now"
                >
                    <div
                        class="mx-1.5 mb-2 flex flex-wrap items-center gap-2.5"
                    >
                        <h2
                            id="h-now"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Rostered now
                        </h2>
                        <span class="text-[12.5px] text-[#8a8a93]"
                            >approved rosters only · all branches</span
                        >
                    </div>
                    <div
                        v-for="n in rosteredNow"
                        :key="n.key"
                        class="flex min-h-11 flex-wrap items-center gap-x-3 gap-y-1 border-b border-background px-2.5 py-1"
                    >
                        <span
                            class="flex size-8 flex-none items-center justify-center rounded-full text-[11.5px] font-semibold"
                            :class="TINT[n.tint % 5]"
                            >{{ n.initials }}</span
                        >
                        <span class="min-w-0 flex-1"
                            ><span class="block font-medium">{{ n.name }}</span
                            ><span class="text-xs text-[#8a8a93]"
                                >{{ n.role }} · until {{ n.until }}</span
                            ></span
                        >
                        <span
                            class="flex items-center gap-3 max-sm:w-full max-sm:pl-11"
                            ><span
                                class="text-xs whitespace-nowrap text-muted-foreground"
                                >{{ n.branch }}</span
                            ><span :class="[chip, CHIP[n.tone]]">{{
                                n.state
                            }}</span></span
                        >
                    </div>
                    <p
                        v-if="rosteredNow.length === 0"
                        class="px-2.5 py-3 text-[13px] text-muted-foreground"
                    >
                        Nobody is on a shift right now.
                    </p>
                </section>
            </main>

            <!-- Right: staff cost and needs attention -->
            <aside class="flex min-w-0 flex-col gap-3.5">
                <section
                    v-if="dashboard.staffCost"
                    :class="[card, 'flex flex-col gap-2.5']"
                    aria-labelledby="staff-cost-title"
                    data-test="staff-cost"
                >
                    <div class="flex items-center gap-2">
                        <h2
                            id="staff-cost-title"
                            class="flex-1 text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Staff cost · {{ monthLabel }}
                        </h2>
                        <span
                            class="rounded-full bg-warning-wash px-[9px] py-0.5 text-[11.5px] font-semibold text-warning"
                            data-test="staff-cost-estimate"
                            >Estimate</span
                        >
                    </div>
                    <p
                        v-if="dashboard.staffCost.runs === 0"
                        class="text-sm"
                        data-test="staff-cost-none"
                    >
                        No approved pay run for this month yet.
                    </p>
                    <template v-else>
                        <div
                            class="text-[30px] font-semibold tracking-[-0.02em] tabular-nums"
                            data-test="staff-cost-total"
                        >
                            {{ dashboard.staffCost.totalText }}
                        </div>
                        <span class="text-[12.5px] text-muted-foreground"
                            >Gross pay plus the clinic's statutory
                            contributions, from approved pay runs only. Unpaid
                            leave taken off.</span
                        >
                        <div
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-[#f1f1f4] text-[13px]"
                        >
                            <span class="text-muted-foreground"
                                >Pay after unpaid leave</span
                            ><span class="text-right font-medium">{{
                                dashboard.staffCost.earningsText
                            }}</span>
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-[#f1f1f4] text-[13px]"
                        >
                            <span class="text-muted-foreground"
                                >Employer contributions</span
                            ><span class="text-right font-medium">{{
                                dashboard.staffCost.employerText
                            }}</span>
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-[#f1f1f4] text-[13px]"
                        >
                            <span class="text-muted-foreground"
                                >People paid through KPOne</span
                            ><span class="text-right font-medium">{{
                                dashboard.staffCost.people
                            }}</span>
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-[#f1f1f4] text-[13px]"
                        >
                            <span class="text-muted-foreground"
                                >Runs counted</span
                            ><span class="text-right font-medium"
                                >{{ dashboard.staffCost.runs }} approved</span
                            >
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-[#f1f1f4] text-[13px]"
                        >
                            <span class="text-muted-foreground"
                                >Not counted</span
                            ><span class="text-right font-medium">{{
                                dashboard.staffCost.waiting > 0
                                    ? `${dashboard.staffCost.waiting} ${dashboard.staffCost.waiting === 1 ? 'run' : 'runs'} waiting for approval`
                                    : 'None'
                            }}</span>
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-[#f1f1f4] text-[13px]"
                        >
                            <span class="text-muted-foreground"
                                >Corrections</span
                            ><span class="text-right font-medium"
                                >Includes corrections approved later</span
                            >
                        </div>
                    </template>
                    <p
                        v-if="dashboard.staffCost.waiting > 0"
                        class="text-[13px] text-muted-foreground"
                        data-test="staff-cost-waiting"
                    >
                        {{ dashboard.staffCost.waiting }}
                        {{
                            dashboard.staffCost.waiting === 1
                                ? 'pay run is'
                                : 'pay runs are'
                        }}
                        not approved yet and not counted.
                    </p>
                    <p
                        v-if="dashboard.staffCost.unreadable > 0"
                        class="text-[13px] font-medium text-warning-strong"
                        role="status"
                        data-test="staff-cost-unreadable"
                    >
                        {{ dashboard.staffCost.unreadable }}
                        {{
                            dashboard.staffCost.unreadable === 1
                                ? 'amount in an approved pay run'
                                : 'amounts in approved pay runs'
                        }}
                        could not be read, so this figure is incomplete.
                    </p>
                    <div
                        class="rounded-[14px] bg-warning-wash px-3 py-2.5 text-[12.5px] text-warning"
                    >
                        To confirm with the clinic's accountant before real use.
                        Synthetic data only. An estimate until the pay rules are
                        checked against current law.
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <Link
                            href="/hr/payroll"
                            class="inline-flex min-h-9 items-center rounded-full bg-[#f0f0f3] px-3 text-[12.5px] font-semibold max-lg:min-h-11 dark:bg-muted"
                            >Payroll runs</Link
                        >
                        <Link
                            href="/hr/locum-pay"
                            class="inline-flex min-h-9 items-center rounded-full bg-[#f0f0f3] px-3 text-[12.5px] font-semibold max-lg:min-h-11 dark:bg-muted"
                            >Locum pay</Link
                        >
                    </div>
                    <span class="text-xs text-[#8a8a93]"
                        >One clinic-wide figure. Not split by person or branch.
                        The Director's and HR Manager's own pay and locums are
                        paid outside KPOne, so they are not in it.</span
                    >
                </section>
                <section
                    v-else
                    :class="[card, 'flex flex-col gap-1.5']"
                    data-test="staff-cost-hidden"
                >
                    <h2 class="text-[15px] font-semibold">Staff cost</h2>
                    <span class="text-[13px] text-muted-foreground"
                        >Shown to the Director only. The rest of the dashboard
                        is the same for you.</span
                    >
                </section>

                <section
                    :class="[card, 'flex flex-col gap-1 !px-4']"
                    aria-labelledby="h-att"
                >
                    <div class="flex items-center gap-2 pb-1">
                        <h2 id="h-att" class="flex-1 text-[15px] font-semibold">
                            Needs attention
                        </h2>
                    </div>
                    <Link
                        v-for="a in attention"
                        :key="a.k"
                        :href="a.href"
                        class="flex min-h-11 items-center gap-2.5 rounded-xl px-2"
                        ><span class="flex-1">{{ a.k }}</span
                        ><span :class="[chip, a.tone]">{{ a.v }}</span
                        ><span aria-hidden="true" class="text-[#b4b4bc]"
                            >›</span
                        ></Link
                    >
                    <span class="px-2 pt-1 text-xs text-[#8a8a93]"
                        >Counts linking to their own HR pages. A dash means this
                        dashboard does not carry that count yet.</span
                    >
                </section>
            </aside>
        </div>
    </div>
</template>
