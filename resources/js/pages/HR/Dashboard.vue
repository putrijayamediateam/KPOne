<script setup lang="ts">
// HR-9 /hr/dashboard: read-only aggregates for the Director and HR Manager (docs/teams/hr/HR-9-DESIGN.md).
// Today per branch, then the month. No salary, no leave type or reason, no score of a person.
// Page review 2026-12-08 (owner picked layout C): a blue "on duty now" card with the branches, month cards, the month
// table by branch, and helpful info (staff cost, needs attention, rostered now) on the right with a Show/Hide switch.
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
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
    rosteredNow,
} = useDashboardPage(props);

const showInfo = ref(true);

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
    'rounded-[24px] bg-card p-[18px] shadow-card dark:ring-1 dark:ring-white/5';
// Chips on the blue card: readable on its gradient in light and dark.
const HERO_CHIP = {
    ok: 'bg-emerald-300 text-emerald-950',
    warn: 'bg-amber-300 text-amber-950',
    mute: 'bg-white/20 text-white',
} as const;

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
        ? { text: 'Enough', tone: HERO_CHIP.ok }
        : state === 'short'
          ? { text: 'Short', tone: HERO_CHIP.warn }
          : state === 'no_roster'
            ? { text: 'No shifts today', tone: HERO_CHIP.mute }
            : state === 'not_set'
              ? { text: 'Minimum staffing not set', tone: HERO_CHIP.mute }
              : { text: 'Closed', tone: HERO_CHIP.mute };

// "1 clocked in · 0 rostered now" under each branch's number; each half only when this viewer may see it.
const branchLine = (branch: BranchCard) =>
    [
        branch.today?.clockedIn ? 'clocked in' : null,
        branch.today?.rostered
            ? `${branch.today.rostered.count} rostered now`
            : null,
    ]
        .filter(Boolean)
        .join(' · ');
const leaveWord = (p: { half?: boolean }) => (p.half ? 'half day' : 'on leave');
const initials = (name: string) =>
    name
        .replace('Dr. ', '')
        .split(' ')
        .map((w) => w[0])
        .join('')
        .slice(0, 2);
// The faces on the blue card: the people clocked in now, from every branch this viewer may see.
const clockedPeople = computed(() =>
    props.dashboard.branches.flatMap((b) => b.today?.clockedIn?.people ?? []),
);
const todayLine = computed(() => {
    const parts = [`${rosteredTotal.value} rostered now`];
    parts.push(
        leaveTotal.value === 0
            ? 'nobody on leave'
            : `${leaveTotal.value} on leave`,
    );
    parts.push(
        shortBranches.value.length === 0
            ? 'no branch short'
            : `${shortBranches.value.length} ${shortBranches.value.length === 1 ? 'branch' : 'branches'} short`,
    );

    return parts.join(' · ');
});

// Month cards: one total each with a small bar per branch (the exact figures are in the table below).
const monthCards = computed(() => {
    const b = props.dashboard.branches;
    const saved = props.dashboard.attendanceSettingsSaved;
    const sum = (xs: number[]) => xs.reduce((n, x) => n + x, 0);
    const days = b.map((x) => x.month.attendance?.daysClocked ?? 0);
    const ot = b.map((x) => x.month.overtime?.approvedMinutes ?? 0);
    const leave = b.map((x) => x.month.leave?.days ?? 0);
    const flags = b.map((x) =>
        x.month.attendance
            ? x.month.attendance.late +
              x.month.attendance.leftEarly +
              x.month.attendance.noClockIn +
              x.month.attendance.noClockOut
            : 0,
    );
    const hasAtt = b.some((x) => x.month.attendance);

    return [
        {
            key: 'days',
            label: 'Days clocked',
            value: hasAtt ? String(sum(days)) : '—',
            bars: hasAtt ? days : [],
            tone: 'bg-primary',
        },
        {
            key: 'ot',
            label: 'Approved overtime',
            value: hasOvertime.value ? hours(overtimeMinutes.value) : '—',
            bars: hasOvertime.value ? ot : [],
            tone: 'bg-violet-500',
        },
        {
            key: 'leave',
            label: 'Leave days',
            value: b.some((x) => x.month.leave) ? String(sum(leave)) : '—',
            bars: b.some((x) => x.month.leave) ? leave : [],
            tone: 'bg-teal-500',
        },
        {
            key: 'flags',
            label: 'Late, early or missed',
            value: hasAtt && saved ? String(sum(flags)) : '—',
            bars: hasAtt && saved ? flags : [],
            tone: 'bg-amber-500',
        },
    ];
});
const barHeight = (bars: number[], value: number) => {
    const max = Math.max(...bars);

    return max === 0 ? 8 : Math.max(8, Math.round((value / max) * 100));
};

// Needs attention: counts from the server, each only for someone who may act on it (null otherwise); a row without
// a count is still a link to its page.
const attention = computed(() => {
    const a = props.dashboard.attention;

    return [
        {
            href: '/hr/credentials?tab=register',
            k: 'Work permits expiring',
            icon: 'permit',
            n: props.dashboard.workPermits,
            tint: 'bg-warning-wash text-warning',
        },
        {
            href: '/hr/attendance',
            k: 'Attendance corrections waiting',
            icon: 'clock',
            n: a.corrections,
            tint: 'bg-info-wash text-info',
        },
        {
            href: '/hr/attendance',
            k: 'Overtime requests waiting',
            icon: 'plus',
            n: a.overtime,
            tint: TINT[1],
        },
        {
            href: '/hr/sops',
            k: 'SOPs not acknowledged',
            icon: 'book',
            n: a.sops,
            tint: TINT[0],
        },
        {
            href: '/hr/records',
            k: 'Bank changes to confirm',
            icon: 'bank',
            n: a.accountsToConfirm,
            tint: TINT[4],
        },
    ];
});
</script>

<template>
    <Head title="HR dashboard" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 px-5 pt-5 pb-6 text-[14px] leading-[1.45] lg:px-7"
        data-test="hr-dashboard"
    >
        <header class="flex flex-wrap items-end gap-3">
            <div class="min-w-0 flex-1">
                <p class="text-[13px] text-muted-foreground" data-test="as-of">
                    {{ dashboard.now }} (Kuala Lumpur time)
                </p>
                <h1 class="text-[26px] font-semibold tracking-[-0.02em]">
                    HR dashboard
                </h1>
                <span class="sr-only">Read only; it changes nothing.</span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    class="rounded-full max-xl:hidden"
                    :aria-expanded="showInfo ? 'true' : 'false'"
                    aria-controls="hr-dashboard-helpful-info"
                    data-test="helpful-info-toggle"
                    @click="showInfo = !showInfo"
                    >{{
                        showInfo ? 'Hide helpful info' : 'Show helpful info'
                    }}</Button
                >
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
            </div>
        </header>
        <SyntheticNote />
        <p
            v-if="dashboard.workPermits"
            class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-2xl bg-warning/10 px-4 py-3 text-sm"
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
            title="No active branch."
            description="Add a branch first."
        />
        <div
            class="grid items-start gap-4"
            :class="showInfo && 'xl:grid-cols-[minmax(0,1fr)_340px]'"
        >
            <main class="flex min-w-0 flex-col gap-4">
                <!-- The blue card: who is on duty now, then each branch today. -->
                <section
                    class="relative overflow-hidden rounded-[28px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-[0_12px_32px_rgba(0,98,204,0.28)] dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)] dark:shadow-none"
                    aria-labelledby="h-today"
                    data-test="today-card"
                >
                    <span
                        aria-hidden="true"
                        class="pointer-events-none absolute -top-20 -right-20 size-72 rounded-full bg-white/[0.07]"
                    />
                    <div
                        class="relative grid gap-5 lg:grid-cols-[230px_minmax(0,1fr)]"
                    >
                        <div class="flex flex-col">
                            <h2
                                id="h-today"
                                class="text-[13px] font-medium text-white/80"
                            >
                                On duty now
                            </h2>
                            <div
                                class="text-[52px] leading-[1.05] font-semibold tracking-[-0.03em] tabular-nums"
                                data-test="tile-clocked"
                            >
                                {{ clockedTotal }}
                            </div>
                            <p class="text-[13px] text-white/85">
                                clocked in · {{ todayLine }}
                            </p>
                            <div
                                v-if="clockedPeople.length"
                                class="mt-3 flex pl-2"
                                aria-hidden="true"
                            >
                                <span
                                    v-for="(p, i) in clockedPeople.slice(0, 5)"
                                    :key="`${p.name}-${i}`"
                                    class="-ml-2 flex size-8 items-center justify-center rounded-full border-2 border-[#0a6fe0] bg-white text-[11.5px] font-semibold text-[#0062cc] dark:border-[#073a78]"
                                    :title="p.name"
                                    >{{ initials(p.name) }}</span
                                >
                                <span
                                    v-if="clockedPeople.length > 5"
                                    class="-ml-2 flex size-8 items-center justify-center rounded-full border-2 border-[#0a6fe0] bg-white/25 text-[11.5px] font-semibold dark:border-[#073a78]"
                                    >+{{ clockedPeople.length - 5 }}</span
                                >
                            </div>
                            <ActionLink
                                v-if="dashboard.can.roster"
                                href="/hr/roster"
                                class="mt-4 min-h-[38px] w-fit rounded-full bg-white px-5 text-[14px] font-semibold text-[#0062cc] hover:bg-white/90 max-lg:min-h-11"
                                >Open roster planner</ActionLink
                            >
                        </div>

                        <div class="@container min-w-0">
                            <div
                                class="grid gap-3 @min-[380px]:grid-cols-2 @min-[540px]:grid-cols-3"
                            >
                                <section
                                    v-for="branch in dashboard.branches"
                                    :key="branch.id"
                                    class="flex flex-col gap-1.5 rounded-[18px] bg-white/[0.14] p-3.5"
                                    :aria-labelledby="`branch-${branch.id}`"
                                    data-test="branch-card"
                                >
                                    <div
                                        class="flex flex-wrap items-center gap-x-2 gap-y-1"
                                    >
                                        <h3
                                            :id="`branch-${branch.id}`"
                                            class="mr-auto text-[15px] font-semibold whitespace-nowrap"
                                        >
                                            {{ branch.name }}
                                        </h3>
                                        <span
                                            v-if="branch.today?.staffing"
                                            :class="[
                                                chip,
                                                staffingChip(
                                                    branch.today.staffing.state,
                                                ).tone,
                                            ]"
                                            >{{
                                                staffingChip(
                                                    branch.today.staffing.state,
                                                ).text
                                            }}</span
                                        >
                                    </div>
                                    <template v-if="branch.today">
                                        <div
                                            v-if="branch.today.clockedIn"
                                            class="text-[28px] leading-tight font-semibold tracking-[-0.02em] tabular-nums"
                                            data-test="clocked-in"
                                        >
                                            {{ branch.today.clockedIn.count }}
                                        </div>
                                        <p
                                            class="text-[12.5px] text-white/85"
                                            data-test="rostered"
                                        >
                                            {{ branchLine(branch) }}
                                        </p>
                                        <div
                                            v-if="
                                                branch.today.rostered?.noDoctor
                                            "
                                            class="rounded-xl bg-amber-300 px-2.5 py-1.5 text-[12.5px] font-medium text-amber-950"
                                        >
                                            No Resident Doctor rostered now
                                        </div>
                                        <p
                                            v-if="
                                                branch.today.staffing?.state ===
                                                'enough'
                                            "
                                            class="sr-only"
                                        >
                                            Enough staff today
                                        </p>
                                        <p
                                            v-else-if="
                                                branch.today.staffing?.state ===
                                                'short'
                                            "
                                            class="sr-only"
                                        >
                                            Short of staff today
                                        </p>
                                        <p
                                            v-if="
                                                branch.today.staffing?.state ===
                                                'no_roster'
                                            "
                                            class="sr-only"
                                        >
                                            No shifts today
                                        </p>
                                        <p
                                            v-for="message in branch.today
                                                .staffing?.messages ?? []"
                                            :key="message"
                                            class="text-[12.5px] text-white/85"
                                        >
                                            {{ message }}
                                        </p>
                                        <template
                                            v-if="
                                                branch.today.staffing?.state ===
                                                'not_set'
                                            "
                                        >
                                            <p class="sr-only">
                                                Minimum staffing not set
                                            </p>
                                            <ActionLink
                                                v-if="dashboard.can.roster"
                                                :href="`/hr/roster?tab=minimums&branch=${branch.id}`"
                                                class="h-auto w-fit max-w-full rounded-full bg-white/20 py-1.5 text-center text-[12.5px] whitespace-normal text-white hover:bg-white/30 max-lg:min-h-11"
                                                data-test="set-minimums"
                                            >
                                                Set minimum staffing
                                            </ActionLink>
                                        </template>
                                        <template v-if="branch.today.rostered">
                                            <!-- prettier-ignore-attribute v-if -->
                                            <p
                                                v-if="branch.today.rostered.onCall.length"
                                                class="text-[12.5px]"
                                                data-test="on-call-now"
                                            >
                                                <span class="text-white/70"
                                                    >On call:</span
                                                >
                                                <template
                                                    v-for="(p, i) in branch
                                                        .today.rostered.onCall"
                                                    :key="`oncall-${p.name}-${i}`"
                                                    >{{ i > 0 ? ', ' : ' '
                                                    }}{{ p.name }}</template
                                                >
                                                <template
                                                    v-if="
                                                        branch.today.rostered
                                                            .onCallCount >
                                                        branch.today.rostered
                                                            .onCall.length
                                                    "
                                                    >, and
                                                    {{
                                                        branch.today.rostered
                                                            .onCallCount -
                                                        branch.today.rostered
                                                            .onCall.length
                                                    }}
                                                    more</template
                                                >
                                            </p>
                                        </template>
                                        <p
                                            v-if="branch.today.onLeave"
                                            class="text-[12.5px]"
                                            data-test="on-leave"
                                        >
                                            <span class="text-white/70"
                                                >On leave:</span
                                            >
                                            <template
                                                v-if="
                                                    branch.today.onLeave
                                                        .count === 0
                                                "
                                            >
                                                nobody</template
                                            >
                                            <template v-else>
                                                <template
                                                    v-for="(p, i) in branch
                                                        .today.onLeave.people"
                                                    :key="`${p.name}-${i}`"
                                                    >{{ i > 0 ? ', ' : ' '
                                                    }}{{ p.name }}
                                                    <span class="text-white/70"
                                                        >({{
                                                            leaveWord(p)
                                                        }})</span
                                                    ></template
                                                >
                                                <template
                                                    v-if="
                                                        branch.today.onLeave
                                                            .count >
                                                        branch.today.onLeave
                                                            .people.length
                                                    "
                                                    >, and
                                                    {{
                                                        branch.today.onLeave
                                                            .count -
                                                        branch.today.onLeave
                                                            .people.length
                                                    }}
                                                    more</template
                                                >
                                            </template>
                                        </p>
                                    </template>
                                    <p
                                        v-else
                                        class="text-[12.5px] text-white/85"
                                    >
                                        Today's figures are not shown for this
                                        account.
                                    </p>
                                </section>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Month cards: the totals, with a small bar per branch. -->
                <section
                    class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                    :aria-label="`${monthLabel} totals`"
                    data-test="month-totals"
                >
                    <div
                        v-for="m in monthCards"
                        :key="m.key"
                        :class="[card, 'flex flex-col gap-1']"
                    >
                        <span class="text-[13px] text-muted-foreground">{{
                            m.label
                        }}</span>
                        <span
                            class="text-[26px] leading-tight font-semibold tracking-[-0.02em] tabular-nums"
                            >{{ m.value }}</span
                        >
                        <div
                            v-if="m.bars.length"
                            class="mt-1 flex h-9 items-end gap-1.5"
                            aria-hidden="true"
                        >
                            <span
                                v-for="(v, i) in m.bars"
                                :key="i"
                                class="flex-1 rounded-md"
                                :class="v > 0 ? m.tone : 'bg-muted'"
                                :style="{ height: `${barHeight(m.bars, v)}%` }"
                                :title="dashboard.branches[i]?.name"
                            />
                        </div>
                        <span
                            v-if="m.bars.length"
                            class="truncate text-xs text-muted-foreground"
                            >{{
                                dashboard.branches
                                    .map((b) => b.name)
                                    .join(' · ')
                            }}</span
                        >
                    </div>
                </section>

                <section
                    :class="[
                        card,
                        '@container flex flex-none flex-col gap-0.5 !px-3.5 !pb-2.5',
                    ]"
                    aria-labelledby="h-month"
                    data-test="month"
                >
                    <div
                        class="mx-1.5 mb-2 flex flex-wrap items-baseline gap-2.5"
                    >
                        <h2
                            id="h-month"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            {{ monthLabel }} by branch
                        </h2>
                        <span class="text-[12.5px] text-muted-foreground"
                            >branch-local dates</span
                        >
                    </div>
                    <!-- Narrow cards (phones and narrow columns): label/value pairs, no sideways scroll. -->
                    <ul
                        class="flex flex-col @min-[760px]:hidden"
                        data-test="month-cards"
                        aria-label="Month figures per branch"
                    >
                        <li
                            v-for="branch in dashboard.branches"
                            :key="branch.id"
                            class="border-b border-border/60 px-2.5 py-3 tabular-nums last:border-0"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="font-medium">{{
                                    branch.name
                                }}</span>
                                <span class="text-xs text-muted-foreground"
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
                        <div
                            class="flex gap-2.5 px-2.5 pb-1.5 text-[12.5px] text-muted-foreground"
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
                            class="flex min-h-11 items-center gap-2.5 border-t border-border/60 px-2.5 py-1.5 tabular-nums"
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
                                        branch.month.attendance?.leftEarly ??
                                        '—'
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
                                          branch.month.overtime.approvedMinutes,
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
                                    v-if="branch.month.shortfallDays !== null"
                                >
                                    <span
                                        v-if="branch.month.shortfallDays === 0"
                                        class="text-muted-foreground"
                                        >0</span
                                    >
                                    <span v-else :class="[chip, CHIP.warn]">{{
                                        branch.month.shortfallDays
                                    }}</span>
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
                    <p
                        v-if="
                            dashboard.can.attendance &&
                            !dashboard.attendanceSettingsSaved
                        "
                        class="px-2.5 pt-2 text-xs text-muted-foreground"
                    >
                        Late, left early and missing clock times stay hidden
                        until HR saves attendance settings.
                    </p>
                    <details class="group px-2.5 pt-2 pb-0.5">
                        <summary
                            class="min-h-11 cursor-pointer content-center text-[12.5px] font-medium text-muted-foreground hover:text-foreground lg:min-h-0"
                        >
                            How these are counted
                        </summary>
                        <div
                            class="flex flex-col gap-1 pt-1.5 text-xs text-muted-foreground"
                        >
                            <!-- prettier-ignore -->
                            <span data-test="rules-note">"Enough" and "Short" are for today, by the roster planner's own rule.
                                Minimums apply to every day. Leave never shows its type or reason.</span>
                            <!-- prettier-ignore -->
                            <span data-test="month-note">Late and early count only after HR saved a grace period.
                                Leave days are all types added together. No ranking and no score of any person.</span>
                        </div>
                    </details>
                </section>
            </main>

            <!-- Helpful info: staff cost (Director), needs attention, rostered now. -->
            <aside
                v-show="showInfo"
                id="hr-dashboard-helpful-info"
                class="flex min-w-0 flex-col gap-4"
            >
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
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-border/60 text-[13px]"
                        >
                            <span class="text-muted-foreground"
                                >Pay after unpaid leave</span
                            ><span class="text-right font-medium">{{
                                dashboard.staffCost.earningsText
                            }}</span>
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-border/60 text-[13px]"
                        >
                            <span class="text-muted-foreground"
                                >Employer contributions</span
                            ><span class="text-right font-medium">{{
                                dashboard.staffCost.employerText
                            }}</span>
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-border/60 text-[13px]"
                        >
                            <span class="text-muted-foreground"
                                >People paid through KPJaya</span
                            ><span class="text-right font-medium">{{
                                dashboard.staffCost.people
                            }}</span>
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-border/60 text-[13px]"
                        >
                            <span class="text-muted-foreground"
                                >Runs counted</span
                            ><span class="text-right font-medium"
                                >{{ dashboard.staffCost.runs }} approved</span
                            >
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-border/60 text-[13px]"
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
                            class="flex min-h-9 items-center justify-between gap-3 border-b border-border/60 text-[13px]"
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
                            class="inline-flex min-h-9 items-center rounded-full bg-muted px-3 text-[12.5px] font-semibold max-lg:min-h-11"
                            >Payroll runs</Link
                        >
                        <Link
                            href="/hr/locum-pay"
                            class="inline-flex min-h-9 items-center rounded-full bg-muted px-3 text-[12.5px] font-semibold max-lg:min-h-11"
                            >Locum pay</Link
                        >
                    </div>
                    <span class="text-xs text-muted-foreground"
                        >One clinic-wide figure. Not split by person or branch.
                        The Director's and HR Manager's own pay and locums are
                        paid outside KPJaya, so they are not in it.</span
                    >
                </section>

                <section
                    :class="[card, 'flex flex-col !px-4']"
                    aria-labelledby="h-att"
                    data-test="needs-attention"
                >
                    <h2
                        id="h-att"
                        class="px-1 pb-1.5 text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Needs attention
                    </h2>
                    <div class="divide-y divide-border/60">
                        <Link
                            v-for="a in attention"
                            :key="a.k"
                            :href="a.href"
                            class="flex min-h-12 items-center gap-3 px-1 text-[13.5px] hover:bg-muted/50"
                        >
                            <span
                                class="flex size-9 flex-none items-center justify-center rounded-xl"
                                :class="a.tint"
                                aria-hidden="true"
                            >
                                <svg
                                    viewBox="0 0 24 24"
                                    class="size-[18px]"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                >
                                    <template v-if="a.icon === 'permit'">
                                        <rect
                                            x="3"
                                            y="4"
                                            width="18"
                                            height="16"
                                            rx="3"
                                        />
                                        <circle cx="9" cy="11" r="2" />
                                        <path d="M15 9h2M15 13h2M6 16h6" />
                                    </template>
                                    <template v-else-if="a.icon === 'clock'">
                                        <circle cx="12" cy="12" r="8" />
                                        <path d="M12 8v4l2.5 2.5" />
                                    </template>
                                    <template v-else-if="a.icon === 'plus'">
                                        <circle cx="11" cy="13" r="7" />
                                        <path d="M11 10v3h2M18 3v4M16 5h4" />
                                    </template>
                                    <template v-else-if="a.icon === 'book'">
                                        <path
                                            d="M5 4h10a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3z"
                                        />
                                        <path d="M5 17a3 3 0 0 1 3-3h10" />
                                    </template>
                                    <template v-else>
                                        <path d="M4 10h16L12 4z" />
                                        <path
                                            d="M6 10v7M10 10v7M14 10v7M18 10v7M4 20h16"
                                        />
                                    </template>
                                </svg>
                            </span>
                            <span class="min-w-0 flex-1">{{ a.k }}</span>
                            <span
                                v-if="a.n !== null"
                                :class="[chip, a.n > 0 ? CHIP.warn : CHIP.mute]"
                                >{{ a.n }}</span
                            >
                            <span
                                aria-hidden="true"
                                class="text-muted-foreground"
                                >›</span
                            >
                        </Link>
                    </div>
                </section>

                <section
                    :class="[card, 'flex flex-col !px-4']"
                    aria-labelledby="h-now"
                >
                    <div
                        class="flex flex-wrap items-baseline gap-2 px-1 pb-1.5"
                    >
                        <h2
                            id="h-now"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Rostered now
                        </h2>
                        <span class="text-[12.5px] text-muted-foreground"
                            >approved rosters only</span
                        >
                    </div>
                    <div class="divide-y divide-border/60">
                        <div
                            v-for="n in rosteredNow"
                            :key="n.key"
                            class="flex min-h-12 flex-wrap items-center gap-x-3 gap-y-1 px-1 py-1.5"
                        >
                            <span
                                class="flex size-8 flex-none items-center justify-center rounded-full text-[11.5px] font-semibold"
                                :class="TINT[n.tint % 5]"
                                >{{ n.initials }}</span
                            >
                            <span class="min-w-0 flex-1"
                                ><span class="block font-medium">{{
                                    n.name
                                }}</span
                                ><span class="text-xs text-muted-foreground"
                                    >{{ n.role }} · {{ n.branch }} · until
                                    {{ n.until }}</span
                                ></span
                            >
                            <span :class="[chip, CHIP[n.tone]]">{{
                                n.state
                            }}</span>
                        </div>
                    </div>
                    <p
                        v-if="rosteredNow.length === 0"
                        class="px-1 py-2 text-[13px] text-muted-foreground"
                    >
                        Nobody is on a shift right now.
                    </p>
                </section>
            </aside>
        </div>
    </div>
</template>
