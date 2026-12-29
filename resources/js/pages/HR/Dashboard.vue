<script setup lang="ts">
// HR-9 /hr/dashboard: read-only aggregates for the Director and HR Manager (docs/teams/hr/HR-9-DESIGN.md).
// Today per branch, then the month. No salary, no leave type or reason, no score of a person.
// Owner, 28 Dec 2026 (layout A): four figures, one To do list and the branches now. Names, the month by branch and the
// staff cost open as pop-ups; the old Needs attention counts are To do lines.
import { Head, Link } from '@inertiajs/vue3';
import {
    BadgeCheck,
    Banknote,
    CalendarDays,
    Check,
    ChevronRight,
    Clock,
    FileText,
    TriangleAlert,
    UserRound,
    UsersRound,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import type { Component } from 'vue';
import BalanceRing from '@/components/hr/BalanceRing.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { OperationalTabs } from '@/components/ui/tabs';

import { useDashboardPage } from '@/composables/hr/useDashboardPage';
import type {
    BranchCard,
    DashboardPageProps,
    Person,
    PriorityAction,
    Today,
} from '@/composables/hr/useDashboardPage';

const props = defineProps<DashboardPageProps>();

const {
    monthLabel,
    chooseMonth,
    hours,
    clockedTotal,
    leaveTotal,
    overtimeMinutes,
    hasOvertime,
    rosteredNow,
} = useDashboardPage(props);

// To do: the server sends the whole list, today first; the pills only filter it.
const countOf = (when: PriorityAction['when']) =>
    props.dashboard.priorities.filter((a) => a.when === when).length;
const when = ref<string>(
    (['today', 'week', 'soon'] as const).find((w) => countOf(w) > 0) ?? 'today',
);
const whenTabs = computed(() => [
    { value: 'today', label: 'Today', count: countOf('today') },
    { value: 'week', label: 'This week', count: countOf('week') },
    { value: 'soon', label: 'Coming up', count: countOf('soon') },
]);
const actions = computed(() =>
    props.dashboard.priorities.filter((a) => a.when === when.value),
);
const ICONS: [string, Component][] = [
    ['/approvals', Check],
    ['/hr/open-shifts', TriangleAlert],
    ['/hr/roster', TriangleAlert],
    ['/hr/pay', Banknote],
    ['/hr/records', UserRound],
    ['/hr/applications', UserRound],
    ['/hr/credentials', BadgeCheck],
];
const iconOf = (a: PriorityAction) =>
    ICONS.find(([path]) => a.href.startsWith(path))?.[1] ?? FileText;
const toneOf = (a: PriorityAction) =>
    iconOf(a) === TriangleAlert
        ? 'bg-destructive/10 text-destructive'
        : iconOf(a) === Check || a.when === 'soon'
          ? CHIP.info
          : CHIP.warn;

// The four figures. A viewer without a figure's permission does not get its tile.
const monthOpen = ref(false);
const costOpen = ref(false);
const costShare = (sen: number) => {
    const total = props.dashboard.staffCost?.total ?? 0;

    return total > 0 ? `${Math.round((sen / total) * 100)}%` : '0%';
};
const branchOpen = ref<number | null>(null);
const sumOf = (pick: (t: Today) => number) =>
    props.dashboard.branches.reduce(
        (n, b) => n + (b.today ? pick(b.today) : 0),
        0,
    );
const onLeaveNames = computed(() =>
    props.dashboard.branches
        .flatMap((b) => b.today?.onLeave?.people ?? [])
        .map((p) => p.name),
);
type Tile = {
    label: string;
    value: string;
    sub: string;
    icon: Component;
    tone: string;
    href?: string;
    open?: () => void;
};
const tiles = computed<Tile[]>(() => {
    const { can, staffCost, toDecide } = props.dashboard;
    const rostered = sumOf((t) => t.rostered?.count ?? 0);
    const inNow = sumOf((t) => t.rostered?.in ?? 0);
    const out: Tile[] = [];

    if (can.attendance) {
        out.push({
            label: 'Clocked in now',
            value: can.roster
                ? `${inNow} of ${rostered}`
                : String(clockedTotal.value),
            sub: !can.roster
                ? 'All branches'
                : rostered === 0
                  ? 'Nobody rostered now'
                  : inNow === rostered
                    ? 'Everyone is in'
                    : `${rostered - inNow} not in yet`,
            icon: UsersRound,
            tone: CHIP.ok,
            href: '/hr/attendance',
        });
    }

    if (can.leave) {
        out.push({
            label: 'On leave now',
            value: String(leaveTotal.value),
            sub:
                leaveTotal.value === 0
                    ? 'Nobody'
                    : leaveTotal.value === 1
                      ? (onLeaveNames.value[0] ?? '')
                      : `${onLeaveNames.value[0]} and ${leaveTotal.value - 1} more`,
            icon: CalendarDays,
            tone: CHIP.warn,
            href: '/hr/leave',
        });
    }

    out.push({
        label: 'To decide',
        value: String(toDecide),
        sub: toDecide === 0 ? 'Nothing waiting' : 'in Approvals',
        icon: Check,
        tone: CHIP.info,
        href: '/approvals',
    });

    if (staffCost) {
        out.push({
            label: `Staff cost, ${monthLabel.value}`,
            value: staffCost.runs === 0 ? '—' : staffCost.totalText,
            sub: staffCost.runs === 0 ? 'No approved pay run yet' : 'Estimate',
            icon: Banknote,
            tone: CHIP.info,
            open: () => (costOpen.value = true),
        });
    } else if (hasOvertime.value) {
        out.push({
            label: 'Approved overtime',
            value: hours(overtimeMinutes.value),
            sub: monthLabel.value,
            icon: Clock,
            tone: CHIP.info,
            open: () => (monthOpen.value = true),
        });
    }

    return out;
});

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
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-xs font-semibold';
const card =
    'rounded-[24px] bg-card p-[18px] shadow-card dark:ring-1 dark:ring-white/5';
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
        ? { text: 'Enough', title: 'Enough staff today', tone: CHIP.ok }
        : state === 'short'
          ? { text: 'Short', title: 'Short of staff today', tone: CHIP.warn }
          : state === 'no_roster'
            ? { text: 'No shifts today', title: undefined, tone: CHIP.mute }
            : state === 'not_set'
              ? {
                    text: 'Minimum staffing not set',
                    title: undefined,
                    tone: CHIP.mute,
                }
              : { text: 'Closed', title: undefined, tone: CHIP.mute };

const statusNotes = (today: Today) => [
    ...(today.staffing?.messages ?? []),
    ...(today.rostered?.noDoctor ? ['No Resident Doctor rostered now'] : []),
];
const leaveWord = (p: Person) => (p.half ? 'half day' : 'on leave');
// "Name, Name, and 2 more": the server sends the first names and the full count.
const namesOf = (
    people: Person[],
    count: number,
    word?: (p: Person) => string,
) =>
    people
        .map((p) => (word ? `${p.name} (${word(p)})` : p.name))
        .concat(
            count > people.length ? [`and ${count - people.length} more`] : [],
        )
        .join(', ');
// One line under a branch: what is missing first, then who is on call.
const branchLine = (today: Today) =>
    statusNotes(today)[0] ??
    (today.rostered?.onCall.length
        ? `On call: ${namesOf(today.rostered.onCall, today.rostered.onCallCount)}`
        : today.onLeave?.count
          ? `${today.onLeave.count} on leave`
          : 'Nobody on leave');
const inText = (today: Today) =>
    today.rostered === null
        ? today.clockedIn
            ? `${today.clockedIn.count} in`
            : ''
        : today.rostered.count === 0
          ? today.clockedIn?.count
              ? `${today.clockedIn.count} in`
              : ''
          : today.rostered.in === null
            ? `${today.rostered.count} rostered`
            : `${today.rostered.in} of ${today.rostered.count} in`;
const factName = 'w-[110px] py-1.5 text-left font-normal text-muted-foreground';
const inBar = (today: Today) =>
    today.rostered?.count
        ? Math.round(((today.rostered.in ?? 0) / today.rostered.count) * 100)
        : 0;

const MONTH_LABELS = [
    'Days clocked',
    'Late',
    'Left early',
    'No clock-in / out',
    'Approved OT',
    'Leave days',
    'Short days',
];
// The month table's column widths, for its Total row.
const MONTH_WIDTHS = [
    'w-[74px]',
    'w-[42px]',
    'w-[60px]',
    'w-[78px]',
    'w-[88px]',
    'w-[60px]',
    'w-[76px]',
];
// The Total row of the month table; "—" where no branch has the figure.
const monthTotal = computed(() => {
    const months = props.dashboard.branches.map((b) => b.month);
    const saved = props.dashboard.attendanceSettingsSaved;
    const att = months.flatMap((m) => (m.attendance ? [m.attendance] : []));
    const leave = months.flatMap((m) => (m.leave ? [m.leave.days] : []));
    const short = months.flatMap((m) =>
        m.shortfallDays === null ? [] : [m.shortfallDays],
    );
    const sum = (xs: number[]) => xs.reduce((n, x) => n + x, 0);
    const flag = (pick: (a: (typeof att)[number]) => number) =>
        saved && att.length ? String(sum(att.map(pick))) : '—';

    return [
        att.length ? String(sum(att.map((a) => a.daysClocked))) : '—',
        flag((a) => a.late),
        flag((a) => a.leftEarly),
        saved && att.length
            ? `${flag((a) => a.noClockIn)} / ${flag((a) => a.noClockOut)}`
            : '—',
        hasOvertime.value ? hours(overtimeMinutes.value) : '—',
        leave.length ? String(sum(leave)) : '—',
        short.length ? String(sum(short)) : '—',
    ];
});
</script>

<template>
    <Head title="HR dashboard" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 px-5 pt-5 pb-6 text-[14px] leading-[1.45] lg:px-7"
        data-test="hr-dashboard"
    >
        <header class="flex flex-col gap-2">
            <h1 class="text-[26px] font-semibold tracking-[-0.02em]">
                HR dashboard
            </h1>
            <p
                class="-mt-2 text-[13px] text-muted-foreground"
                data-test="as-of"
            >
                {{ dashboard.now }}
            </p>
            <HrHubTabs hub="time" current="dashboard" />
        </header>
        <EmptyState
            v-if="dashboard.branches.length === 0"
            title="No active branch."
            description="Add a branch first."
        />

        <div
            class="grid gap-3 sm:grid-cols-2 xl:auto-cols-fr xl:grid-flow-col xl:grid-cols-none"
            data-test="figures"
        >
            <component
                :is="tile.href ? Link : 'button'"
                v-for="tile in tiles"
                :key="tile.label"
                :href="tile.href"
                :type="tile.href ? undefined : 'button'"
                class="flex cursor-pointer items-center gap-3 rounded-[18px] bg-card px-4 py-3.5 text-left shadow-card transition-shadow hover:shadow-pop dark:ring-1 dark:ring-white/5"
                @click="tile.open?.()"
            >
                <span
                    :class="[
                        'flex size-10 flex-none items-center justify-center rounded-xl',
                        tile.tone,
                    ]"
                    aria-hidden="true"
                    ><component :is="tile.icon" class="size-5"
                /></span>
                <span class="min-w-0">
                    <span class="block text-[12.5px] text-muted-foreground">{{
                        tile.label
                    }}</span>
                    <span
                        class="block text-[21px] leading-tight font-semibold tracking-[-0.02em] tabular-nums"
                        >{{ tile.value }}</span
                    >
                    <span
                        class="block truncate text-[12.5px] text-muted-foreground"
                        >{{ tile.sub }}</span
                    >
                </span>
            </component>
        </div>

        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
            <section
                :class="[card, 'min-w-0']"
                aria-labelledby="h-priority"
                data-test="priority-actions"
            >
                <div class="mb-3 flex flex-wrap items-center gap-3">
                    <h2
                        id="h-priority"
                        class="flex-1 text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        To do
                    </h2>
                    <OperationalTabs
                        v-model="when"
                        :tabs="whenTabs"
                        label="To do"
                        variant="segmented"
                    />
                </div>
                <ul v-if="actions.length">
                    <li
                        v-for="(a, i) in actions"
                        :key="`${a.href}-${i}`"
                        class="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-border/60 py-3"
                        data-test="priority-action"
                    >
                        <span
                            :class="[
                                'flex size-10 flex-none items-center justify-center rounded-xl',
                                toneOf(a),
                            ]"
                            aria-hidden="true"
                            ><component :is="iconOf(a)" class="size-5"
                        /></span>
                        <span class="min-w-[180px] flex-1">
                            <span class="block font-semibold">{{
                                a.what
                            }}</span>
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >{{ a.details }}</span
                            >
                        </span>
                        <ActionLink
                            :href="a.href"
                            :aria-label="`${a.action}: ${a.what}`"
                            :variant="
                                a.href === '/approvals' ? 'primary' : 'outline'
                            "
                            class="min-h-9 rounded-full px-4 text-[13px] font-semibold whitespace-nowrap max-lg:min-h-11"
                            >{{ a.action }}</ActionLink
                        >
                    </li>
                </ul>
                <p
                    v-else
                    class="border-t border-border/60 pt-3 text-[13px] text-muted-foreground"
                >
                    All done here.
                </p>
            </section>

            <div class="flex min-w-0 flex-col gap-3">
                <section
                    :class="card"
                    aria-labelledby="h-today"
                    data-test="today-card"
                >
                    <div class="flex items-baseline justify-between gap-3 pb-2">
                        <h2
                            id="h-today"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Branches now
                        </h2>
                        <span class="text-[12.5px] text-muted-foreground"
                            >Tap for names</span
                        >
                    </div>
                    <div
                        v-for="branch in dashboard.branches"
                        :key="branch.id"
                        class="border-t border-border/60"
                        data-test="branch-card"
                    >
                        <p
                            v-if="!branch.today"
                            class="py-3 text-[12.5px] text-muted-foreground"
                        >
                            {{ branch.name }}: today's figures are not shown for
                            this account.
                        </p>
                        <template v-else>
                            <button
                                type="button"
                                class="w-full cursor-pointer rounded-xl py-3 text-left hover:bg-muted/50"
                                :aria-label="`${branch.name}: who is on duty`"
                                @click="branchOpen = branch.id"
                            >
                                <span class="flex items-center gap-2">
                                    <span class="font-semibold">{{
                                        branch.name
                                    }}</span>
                                    <span
                                        v-if="branch.today.staffing"
                                        :title="
                                            staffingChip(
                                                branch.today.staffing.state,
                                            ).title
                                        "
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
                                    <span
                                        class="ml-auto flex-none font-semibold tabular-nums"
                                        data-test="clocked-in"
                                        >{{ inText(branch.today) }}</span
                                    >
                                    <ChevronRight
                                        class="size-4 flex-none text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span
                                    v-if="branch.today.rostered"
                                    class="mt-2 block h-2 overflow-hidden rounded-full bg-muted"
                                    aria-hidden="true"
                                    ><span
                                        class="block h-full rounded-full"
                                        :class="
                                            branch.today.staffing?.state ===
                                            'short'
                                                ? 'bg-warning'
                                                : 'bg-success'
                                        "
                                        :style="{
                                            width: `${inBar(branch.today)}%`,
                                        }"
                                    ></span
                                ></span>
                                <span
                                    class="mt-1.5 block text-[12.5px] text-muted-foreground"
                                    >{{ branchLine(branch.today) }}</span
                                >
                            </button>
                            <Dialog
                                :open="branchOpen === branch.id"
                                @update:open="branchOpen = null"
                            >
                                <DialogContent
                                    class="max-h-[90vh] overflow-y-auto rounded-[22px] sm:max-w-[520px]"
                                    :aria-describedby="undefined"
                                    data-test="branch-dialog"
                                >
                                    <DialogTitle>{{ branch.name }}</DialogTitle>
                                    <p
                                        v-for="note in statusNotes(
                                            branch.today,
                                        )"
                                        :key="note"
                                        class="rounded-xl bg-warning-wash px-3 py-2 text-[13px] text-warning"
                                    >
                                        {{ note }}
                                    </p>
                                    <div class="divide-y divide-border/60">
                                        <div
                                            v-for="n in rosteredNow.filter(
                                                (x) => x.branchId === branch.id,
                                            )"
                                            :key="n.key"
                                            class="flex min-h-12 items-center gap-3 py-2"
                                        >
                                            <span
                                                class="flex size-8 flex-none items-center justify-center rounded-full text-xs font-semibold"
                                                :class="TINT[n.tint % 5]"
                                                aria-hidden="true"
                                                >{{ n.initials }}</span
                                            >
                                            <span class="min-w-0 flex-1"
                                                ><span
                                                    class="block font-medium"
                                                    >{{ n.name }}</span
                                                ><span
                                                    class="text-xs text-muted-foreground"
                                                    >{{ n.role }} · until
                                                    {{ n.until }}</span
                                                ></span
                                            >
                                            <span
                                                v-if="branch.today.clockedIn"
                                                :class="[chip, CHIP[n.tone]]"
                                                >{{ n.state }}</span
                                            >
                                        </div>
                                    </div>
                                    <p
                                        v-if="!branch.today.rostered?.count"
                                        class="text-[13px] text-muted-foreground"
                                    >
                                        Nobody is on a shift right now.
                                    </p>
                                    <p
                                        v-else-if="
                                            branch.today.rostered.count >
                                            branch.today.rostered.people.length
                                        "
                                        class="text-[13px] text-muted-foreground"
                                    >
                                        and
                                        {{
                                            branch.today.rostered.count -
                                            branch.today.rostered.people.length
                                        }}
                                        more
                                    </p>
                                    <table class="w-full text-[13px]">
                                        <tbody class="align-top">
                                            <tr v-if="branch.today.clockedIn">
                                                <th :class="factName">
                                                    Clocked in
                                                </th>
                                                <td class="py-1.5">
                                                    {{
                                                        branch.today.clockedIn
                                                            .count
                                                    }}
                                                </td>
                                            </tr>
                                            <tr v-if="branch.today.rostered">
                                                <th :class="factName">
                                                    On call
                                                </th>
                                                <td class="py-1.5">
                                                    <!-- prettier-ignore-attribute v-if -->
                                                    <span
                                                        v-if="branch.today.rostered.onCall.length"
                                                        data-test="on-call-now"
                                                        >{{
                                                            namesOf(
                                                                branch.today
                                                                    .rostered
                                                                    .onCall,
                                                                branch.today
                                                                    .rostered
                                                                    .onCallCount,
                                                            )
                                                        }}</span
                                                    ><span v-else>—</span>
                                                </td>
                                            </tr>
                                            <tr v-if="branch.today.onLeave">
                                                <th :class="factName">
                                                    On leave
                                                </th>
                                                <td
                                                    class="py-1.5"
                                                    data-test="on-leave"
                                                >
                                                    {{
                                                        branch.today.onLeave
                                                            .count === 0
                                                            ? 'nobody'
                                                            : namesOf(
                                                                  branch.today
                                                                      .onLeave
                                                                      .people,
                                                                  branch.today
                                                                      .onLeave
                                                                      .count,
                                                                  leaveWord,
                                                              )
                                                    }}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                    <div
                                        v-if="dashboard.can.roster"
                                        class="flex flex-wrap justify-end gap-2"
                                    >
                                        <ActionLink
                                            v-if="
                                                branch.today.staffing?.state ===
                                                    'not_set' ||
                                                branch.month.shortfallDays ===
                                                    null
                                            "
                                            :href="`/hr/roster?tab=minimums&branch=${branch.id}`"
                                            variant="outline"
                                            class="min-h-9 rounded-full px-4 text-[13px] font-semibold max-lg:min-h-11"
                                            data-test="set-minimums"
                                            >Set minimum</ActionLink
                                        >
                                        <ActionLink
                                            :href="`/hr/roster?tab=planner&branch=${branch.id}`"
                                            variant="outline"
                                            class="min-h-9 rounded-full px-4 text-[13px] font-semibold max-lg:min-h-11"
                                            >Open roster planner</ActionLink
                                        >
                                    </div>
                                </DialogContent>
                            </Dialog>
                        </template>
                    </div>
                </section>
                <button
                    type="button"
                    class="inline-flex min-h-[38px] cursor-pointer items-center gap-1.5 self-end rounded-full border border-border bg-card px-5 text-[13.5px] font-semibold hover:bg-muted max-lg:min-h-11"
                    data-test="open-month"
                    @click="monthOpen = true"
                >
                    {{ monthLabel }} by branch
                    <ChevronRight class="size-4" aria-hidden="true" />
                </button>
            </div>
        </div>
        <SyntheticNote />

        <Dialog v-model:open="monthOpen">
            <DialogContent
                class="max-h-[90vh] overflow-y-auto rounded-[22px] sm:max-w-[900px]"
                :aria-describedby="undefined"
            >
                <section
                    :class="[
                        '@container flex min-w-0 flex-none flex-col gap-0.5',
                    ]"
                    aria-labelledby="h-month"
                    data-test="month"
                >
                    <div
                        class="mx-1.5 mb-2 flex flex-wrap items-start gap-3 pr-10"
                    >
                        <div class="min-w-[200px] flex-1">
                            <DialogTitle
                                id="h-month"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                {{ monthLabel }} by branch
                            </DialogTitle>
                            <p class="text-[12.5px] text-muted-foreground">
                                branch-local dates
                            </p>
                        </div>
                        <Label for="dashboard-month" class="sr-only"
                            >Month</Label
                        >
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
                    <!-- Narrow cards (phones and narrow columns): label/value pairs, no sideways scroll. -->
                    <ul
                        class="flex flex-col @min-[640px]:hidden"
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
                        </li>
                        <li
                            class="border-t border-border/60 px-2.5 py-3 tabular-nums"
                        >
                            <span class="font-semibold">Total</span>
                            <dl
                                class="mt-1.5 grid grid-cols-2 gap-x-4 gap-y-1.5 text-[13px] @min-[480px]:grid-cols-3"
                            >
                                <div
                                    v-for="(label, i) in MONTH_LABELS"
                                    :key="label"
                                >
                                    <dt class="text-xs text-muted-foreground">
                                        {{ label }}
                                    </dt>
                                    <dd class="font-semibold">
                                        {{ monthTotal[i] }}
                                    </dd>
                                </div>
                            </dl>
                        </li>
                    </ul>
                    <div
                        class="hidden @min-[640px]:block"
                        data-test="month-table"
                    >
                        <div
                            class="flex gap-2.5 px-2.5 pb-1.5 text-[12.5px] text-muted-foreground"
                        >
                            <span class="flex-[1_1_90px]">Branch</span>
                            <span class="w-[74px] flex-none">Days clocked</span>
                            <span class="w-[42px] flex-none">Late</span>
                            <span class="w-[60px] flex-none">Left early</span>
                            <span class="w-[78px] flex-none"
                                >No clock-in / out</span
                            >
                            <span class="w-[88px] flex-none">Approved OT</span>
                            <span class="w-[60px] flex-none">Leave days</span>
                            <span class="w-[76px] flex-none">Short days</span>
                        </div>
                        <div
                            v-for="branch in dashboard.branches"
                            :key="branch.id"
                            class="flex min-h-11 items-center gap-2.5 border-t border-border/60 px-2.5 py-1.5 tabular-nums"
                        >
                            <span class="flex-[1_1_90px] font-semibold">{{
                                branch.name
                            }}</span>
                            <span class="w-[74px] flex-none">{{
                                branch.month.attendance?.daysClocked ?? '—'
                            }}</span>
                            <span class="w-[42px] flex-none"
                                ><template
                                    v-if="dashboard.attendanceSettingsSaved"
                                    >{{
                                        branch.month.attendance?.late ?? '—'
                                    }}</template
                                ><template v-else>—</template></span
                            >
                            <span class="w-[60px] flex-none"
                                ><template
                                    v-if="dashboard.attendanceSettingsSaved"
                                    >{{
                                        branch.month.attendance?.leftEarly ??
                                        '—'
                                    }}</template
                                ><template v-else>—</template></span
                            >
                            <span class="w-[78px] flex-none"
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
                            <span class="w-[88px] flex-none">{{
                                branch.month.overtime
                                    ? hours(
                                          branch.month.overtime.approvedMinutes,
                                      )
                                    : '—'
                            }}</span>
                            <span class="w-[60px] flex-none">{{
                                branch.month.leave
                                    ? branch.month.leave.days
                                    : '—'
                            }}</span>
                            <span class="w-[76px] flex-none">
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
                                <template v-else>—</template>
                            </span>
                        </div>
                        <div
                            class="flex min-h-11 items-center gap-2.5 border-t border-border/60 px-2.5 py-1.5 font-semibold tabular-nums"
                            data-test="month-total"
                        >
                            <span class="flex-[1_1_90px]">Total</span>
                            <span
                                v-for="(value, i) in monthTotal"
                                :key="i"
                                class="flex-none"
                                :class="MONTH_WIDTHS[i]"
                                >{{ value }}</span
                            >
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
                            <span>Read only; it changes nothing.</span>
                            <!-- prettier-ignore -->
                            <span data-test="rules-note">"Enough" and "Short" are for today, by the roster planner's own rule.
                                Minimums apply to every day. Leave never shows its type or reason.</span>
                            <!-- prettier-ignore -->
                            <span data-test="month-note">Late and early count only after HR saved a grace period.
                                Leave days are all types added together. No ranking and no score of any person.</span>
                        </div>
                    </details>
                </section>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="costOpen">
            <DialogContent
                class="max-h-[90vh] overflow-y-auto rounded-[22px] sm:max-w-[480px]"
                :aria-describedby="undefined"
            >
                <section
                    v-if="dashboard.staffCost"
                    class="flex flex-col gap-2.5"
                    aria-labelledby="staff-cost-title"
                    data-test="staff-cost"
                >
                    <div class="flex items-center gap-2 pr-10">
                        <DialogTitle
                            id="staff-cost-title"
                            class="flex-1 text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Staff cost · {{ monthLabel }}
                        </DialogTitle>
                        <span
                            class="rounded-full bg-warning-wash px-[9px] py-0.5 text-xs font-semibold text-warning"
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
                        <div class="flex flex-col gap-1">
                            <span
                                class="text-[30px] leading-tight font-semibold tracking-[-0.02em] tabular-nums"
                                data-test="staff-cost-total"
                                >{{ dashboard.staffCost.totalText }}</span
                            >
                            <span class="text-[12.5px] text-muted-foreground"
                                >Gross pay plus the clinic's statutory
                                contributions, from approved pay runs only.
                                Unpaid leave taken off.</span
                            >
                        </div>
                        <div class="grid gap-4 py-2 sm:grid-cols-2">
                            <BalanceRing
                                label="Pay after unpaid leave"
                                :value="dashboard.staffCost.earnings"
                                :of="dashboard.staffCost.total"
                                :text="costShare(dashboard.staffCost.earnings)"
                            >
                                <p>{{ dashboard.staffCost.earningsText }}</p>
                            </BalanceRing>
                            <BalanceRing
                                label="Employer contributions"
                                :value="dashboard.staffCost.employer"
                                :of="dashboard.staffCost.total"
                                :text="costShare(dashboard.staffCost.employer)"
                            >
                                <p>{{ dashboard.staffCost.employerText }}</p>
                            </BalanceRing>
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
                        class="rounded-[14px] bg-muted px-3 py-2.5 text-[12.5px] text-foreground/80"
                    >
                        To confirm with the clinic's accountant before real use.
                        Synthetic data only. An estimate until the pay rules are
                        checked against current law. One clinic-wide figure. Not
                        split by person or branch. The Director's and HR
                        Manager's own pay and locums are paid outside KPJaya, so
                        they are not in it.
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <Link
                            href="/hr/payroll"
                            class="inline-flex min-h-9 items-center rounded-full border border-border px-4 text-[13px] font-semibold hover:bg-muted max-lg:min-h-11"
                            >Payroll runs</Link
                        >
                        <Link
                            href="/hr/locum-pay"
                            class="inline-flex min-h-9 items-center rounded-full border border-border px-4 text-[13px] font-semibold hover:bg-muted max-lg:min-h-11"
                            >Locum pay</Link
                        >
                    </div>
                </section>
            </DialogContent>
        </Dialog>
    </div>
</template>
