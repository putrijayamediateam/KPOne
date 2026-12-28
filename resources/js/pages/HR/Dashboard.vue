<script setup lang="ts">
// HR-9 /hr/dashboard: read-only aggregates for the Director and HR Manager (docs/teams/hr/HR-9-DESIGN.md).
// Today per branch, then the month. No salary, no leave type or reason, no score of a person.
// Owner, 28 Dec 2026 (HR prototype): Priority actions first, then who is on duty now and the month as two tables by
// branch; staff cost, needs attention and rostered now on the right.
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import { ActionLink } from '@/components/ui/action-link';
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
    rosteredTotal,
    clockedTotal,
    shortBranches,
    leaveTotal,
    overtimeMinutes,
    hasOvertime,
    rosteredNow,
} = useDashboardPage(props);

// Priority actions: the server sends the whole list, today first; the pills only filter it.
const WHEN = {
    today: { text: 'Today', tone: 'bg-destructive/10 text-destructive' },
    week: { text: 'This week', tone: 'bg-warning-wash text-warning' },
    soon: { text: 'Coming up', tone: 'bg-info-wash text-info' },
} as const;
const countOf = (when: PriorityAction['when']) =>
    props.dashboard.priorities.filter((a) => a.when === when).length;
const when = ref<string>(countOf('today') > 0 ? 'today' : 'all');
const whenTabs = computed(() => [
    { value: 'all', label: 'All', count: props.dashboard.priorities.length },
    { value: 'today', label: 'Today', count: countOf('today') },
    { value: 'week', label: 'This week', count: countOf('week') },
    { value: 'soon', label: 'Coming up', count: countOf('soon') },
]);
const actions = computed(() =>
    props.dashboard.priorities.filter(
        (a) => when.value === 'all' || a.when === when.value,
    ),
);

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
// The page's tables: below 640 px of the card's own width each row becomes a block of label and value pairs.
const th =
    'px-2.5 py-2 text-left align-bottom text-[12.5px] font-medium text-muted-foreground';
const tr =
    'block border-t border-border/60 py-2 @min-[640px]:table-row @min-[640px]:py-0';
const td =
    'flex items-baseline justify-between gap-4 px-2.5 py-1.5 text-right before:flex-none before:text-xs before:font-normal before:text-muted-foreground before:content-[attr(data-label)] @min-[640px]:table-cell @min-[640px]:py-3 @min-[640px]:text-left @min-[640px]:align-middle @min-[640px]:before:hidden';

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
const todayLine = computed(() => {
    const parts = [
        `${clockedTotal.value} clocked in`,
        `${rosteredTotal.value} rostered now`,
    ];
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
        <header class="flex flex-col gap-2">
            <h1 class="text-[26px] font-semibold tracking-[-0.02em]">
                HR dashboard
            </h1>
            <p
                class="-mt-2 text-[13px] text-muted-foreground"
                data-test="as-of"
            >
                {{ dashboard.now }} (Kuala Lumpur time) ·
                <span>Read only; it changes nothing.</span>
            </p>
            <HrHubTabs hub="time" current="dashboard" />
        </header>
        <SyntheticNote />
        <EmptyState
            v-if="dashboard.branches.length === 0"
            title="No active branch."
            description="Add a branch first."
        />
        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
            <main class="flex min-w-0 flex-col gap-4">
                <section
                    :class="[card, '@container flex flex-col gap-3']"
                    aria-labelledby="h-priority"
                    data-test="priority-actions"
                >
                    <div>
                        <h2
                            id="h-priority"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Priority actions
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            A line goes away when the work is done.
                        </p>
                    </div>
                    <OperationalTabs
                        v-model="when"
                        :tabs="whenTabs"
                        label="Priority actions"
                        variant="segmented"
                    />
                    <table
                        v-if="actions.length"
                        class="block w-full border-collapse text-[13.5px] @min-[640px]:table"
                    >
                        <thead class="hidden @min-[640px]:table-header-group">
                            <tr>
                                <th :class="[th, 'w-[104px]']">When</th>
                                <th :class="[th, 'w-[32%]']">What</th>
                                <th :class="th">Details</th>
                                <th :class="th">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="block @min-[640px]:table-row-group">
                            <tr
                                v-for="(a, i) in actions"
                                :key="`${a.href}-${i}`"
                                :class="[
                                    tr,
                                    'cursor-pointer hover:bg-muted/50',
                                ]"
                                data-test="priority-action"
                                @click="router.visit(a.href)"
                            >
                                <td :class="td" data-label="When">
                                    <span :class="[chip, WHEN[a.when].tone]">{{
                                        WHEN[a.when].text
                                    }}</span>
                                </td>
                                <td
                                    :class="[td, 'font-semibold']"
                                    data-label="What"
                                >
                                    {{ a.what }}
                                </td>
                                <td :class="td" data-label="Details">
                                    {{ a.details }}
                                </td>
                                <td
                                    :class="[
                                        td,
                                        'justify-end @min-[640px]:text-right',
                                    ]"
                                >
                                    <ActionLink
                                        :href="a.href"
                                        :aria-label="`${a.action}: ${a.what}`"
                                        :variant="
                                            a.when === 'today'
                                                ? 'primary'
                                                : 'outline'
                                        "
                                        class="min-h-9 rounded-full px-4 text-[13px] font-semibold whitespace-nowrap max-lg:min-h-11"
                                        @click.stop
                                        >{{ a.action }}</ActionLink
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        v-else
                        class="px-2.5 py-2 text-[13px] text-muted-foreground"
                    >
                        All done here.
                    </p>
                </section>

                <section
                    :class="[card, '@container flex flex-col gap-2']"
                    aria-labelledby="h-today"
                    data-test="today-card"
                >
                    <div class="flex flex-wrap items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <h2
                                id="h-today"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                On duty now
                            </h2>
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ todayLine }}
                            </p>
                        </div>
                        <ActionLink
                            v-if="dashboard.can.roster"
                            href="/hr/roster"
                            variant="outline"
                            class="min-h-[38px] rounded-full px-5 text-[14px] font-semibold max-lg:min-h-11"
                            >Open roster planner</ActionLink
                        >
                    </div>
                    <table
                        class="block w-full border-collapse text-[13.5px] @min-[640px]:table"
                    >
                        <thead class="hidden @min-[640px]:table-header-group">
                            <tr>
                                <th :class="th">Branch</th>
                                <th :class="[th, 'w-[76px]']">Clocked in</th>
                                <th :class="[th, 'w-[82px]']">Rostered now</th>
                                <th :class="[th, 'w-[28%]']">Status</th>
                                <th :class="th">On call</th>
                                <th :class="th">On leave</th>
                            </tr>
                        </thead>
                        <tbody class="block @min-[640px]:table-row-group">
                            <tr
                                v-for="branch in dashboard.branches"
                                :key="branch.id"
                                :class="tr"
                                data-test="branch-card"
                            >
                                <td
                                    :class="[td, 'font-semibold']"
                                    data-label="Branch"
                                >
                                    {{ branch.name }}
                                </td>
                                <template v-if="branch.today">
                                    <td
                                        :class="[
                                            td,
                                            'font-semibold tabular-nums',
                                        ]"
                                        data-label="Clocked in"
                                        data-test="clocked-in"
                                    >
                                        {{
                                            branch.today.clockedIn?.count ?? '—'
                                        }}
                                    </td>
                                    <td
                                        :class="[td, 'tabular-nums']"
                                        data-label="Rostered now"
                                        data-test="rostered"
                                    >
                                        {{
                                            branch.today.rostered?.count ?? '—'
                                        }}
                                    </td>
                                    <td :class="td" data-label="Status">
                                        <div
                                            class="flex flex-col items-end gap-1 @min-[640px]:items-start"
                                        >
                                            <span
                                                v-if="branch.today.staffing"
                                                :title="
                                                    staffingChip(
                                                        branch.today.staffing
                                                            .state,
                                                    ).title
                                                "
                                                :class="[
                                                    chip,
                                                    staffingChip(
                                                        branch.today.staffing
                                                            .state,
                                                    ).tone,
                                                ]"
                                                >{{
                                                    staffingChip(
                                                        branch.today.staffing
                                                            .state,
                                                    ).text
                                                }}</span
                                            >
                                            <span
                                                v-for="note in statusNotes(
                                                    branch.today,
                                                )"
                                                :key="note"
                                                class="text-xs text-muted-foreground"
                                                >{{ note }}</span
                                            >
                                            <ActionLink
                                                v-if="
                                                    dashboard.can.roster &&
                                                    (branch.today.staffing
                                                        ?.state === 'not_set' ||
                                                        branch.month
                                                            .shortfallDays ===
                                                            null)
                                                "
                                                :href="`/hr/roster?tab=minimums&branch=${branch.id}`"
                                                variant="outline"
                                                class="mt-0.5 min-h-8 rounded-full px-3 text-[12.5px] font-semibold max-lg:min-h-11"
                                                data-test="set-minimums"
                                                >Set minimum</ActionLink
                                            >
                                        </div>
                                    </td>
                                    <td :class="td" data-label="On call">
                                        <template v-if="!branch.today.rostered"
                                            >—</template
                                        >
                                        <template v-else>
                                            <!-- prettier-ignore-attribute v-if -->
                                            <span
                                                v-if="branch.today.rostered.onCall.length"
                                                data-test="on-call-now"
                                                >{{
                                                    namesOf(
                                                        branch.today.rostered
                                                            .onCall,
                                                        branch.today.rostered
                                                            .onCallCount,
                                                    )
                                                }}</span
                                            ><span v-else>—</span>
                                        </template>
                                    </td>
                                    <td
                                        :class="td"
                                        data-label="On leave"
                                        data-test="on-leave"
                                    >
                                        <template v-if="!branch.today.onLeave"
                                            >—</template
                                        >
                                        <template
                                            v-else-if="
                                                branch.today.onLeave.count === 0
                                            "
                                            >nobody</template
                                        >
                                        <template v-else>{{
                                            namesOf(
                                                branch.today.onLeave.people,
                                                branch.today.onLeave.count,
                                                leaveWord,
                                            )
                                        }}</template>
                                    </td>
                                </template>
                                <td
                                    v-else
                                    colspan="5"
                                    :class="[td, 'text-muted-foreground']"
                                >
                                    Today's figures are not shown for this
                                    account.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <section
                    :class="[
                        card,
                        '@container flex flex-none flex-col gap-0.5 !px-3.5 !pb-2.5',
                    ]"
                    aria-labelledby="h-month"
                    data-test="month"
                >
                    <div class="mx-1.5 mb-2 flex flex-wrap items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <h2
                                id="h-month"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                {{ monthLabel }} by branch
                            </h2>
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

            <!-- Staff cost (Director), needs attention, rostered now. -->
            <aside class="flex min-w-0 flex-col gap-4">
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
                        <div
                            class="flex flex-col gap-1 rounded-[14px] bg-info-wash px-3.5 py-3 text-info"
                        >
                            <span class="text-[12.5px] font-medium"
                                >Gross pay plus the clinic's statutory
                                contributions, from approved pay runs only.
                                Unpaid leave taken off.</span
                            >
                            <span
                                class="text-[30px] leading-tight font-semibold tracking-[-0.02em] tabular-nums"
                                data-test="staff-cost-total"
                                >{{ dashboard.staffCost.totalText }}</span
                            >
                        </div>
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
                                class="flex size-8 flex-none items-center justify-center rounded-full text-xs font-semibold"
                                :class="TINT[n.tint % 5]"
                                >{{ n.initials }}</span
                            >
                            <span class="min-w-[180px] flex-1"
                                ><span class="block font-medium">{{
                                    n.name
                                }}</span
                                ><span class="text-xs text-muted-foreground"
                                    >{{ n.role }} · {{ n.branch }} · until
                                    {{ n.until }}</span
                                ></span
                            >
                            <span
                                :class="[
                                    chip,
                                    CHIP[n.tone],
                                    'max-xl:ml-0 xl:ml-11',
                                ]"
                                >{{ n.state }}</span
                            >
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
