<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { CalendarCheck, CalendarX, Check, FileText, Trash2 } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import CoverPicker from '@/components/hr/leave/CoverPicker.vue';
import RequestDialog from '@/components/hr/leave/RequestDialog.vue';
import RequestList from '@/components/hr/leave/RequestList.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import PolicyTick from '@/components/hr/policies/PolicyTick.vue';
import PeriodSwitch from '@/components/hr/roster/PeriodSwitch.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { Switch } from '@/components/ui/switch';
import { OperationalTable } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useLeavePage } from '@/composables/hr/useLeavePage';
import type {
    Tab,
    Option,
    MyRequest,
    PendingRow,
    ApprovedRow,
    DecidedRow,
    Entry,
    LeaveTypeOption,
    Balance,
    Settings,
    Calendar,
} from '@/composables/hr/useLeavePage';
import {
    dots,
    hrDate,
    HR_CARD,
    HR_CHIP,
    HR_H2,
    HR_LINK,
    HR_NOTE,
    HR_ROW,
    HR_TABLE,
    hrTeams,
    initials,
    SHIFT_DAY,
    SHIFT_NIGHT,
} from '@/lib/hr-ui';

const props = defineProps<{
    leave: {
        tab: Tab;
        tabs: Tab[];
        today: string;
        year: number;
        setUp: boolean;
        approvalCount: number;
        branches: { id: number; name: string }[];
        branchId: number | null;
        my: {
            balances: Balance[];
            types: LeaveTypeOption[];
            requests: MyRequest[];
        } | null;
        approvals: {
            pending: PendingRow[];
            approved: ApprovedRow[];
            decided: DecidedRow[];
        } | null;
        calendar: Calendar | null;
        settings: Settings | null;
        rejectReasons: Option[];
        cancelReasons: Option[];
    };
}>();

const dayWord = (n: string) => (n === '1' ? 'day' : 'days');
const countedBalances = computed(
    () => props.leave.my?.balances.filter((b) => b.counted) ?? [],
);
// The hero shows annual leave when the clinic has it, otherwise the first counted type.
const heroBalance = computed(
    () =>
        countedBalances.value.find((b) => /annual/i.test(b.name)) ??
        countedBalances.value[0] ??
        null,
);
const otherBalances = computed(() =>
    countedBalances.value.filter((b) => b !== heroBalance.value),
);
const myWaiting = computed(
    () =>
        props.leave.my?.requests.filter((r) => r.status === 'pending').length ??
        0,
);
const nextLeave = computed(
    () =>
        [...(props.leave.my?.requests ?? [])]
            .filter(
                (r) =>
                    (r.status === 'pending' || r.status === 'approved') &&
                    r.endDate >= props.leave.today,
            )
            .sort((a, b) => a.startDate.localeCompare(b.startDate))[0] ?? null,
);
const branchPills = computed(
    () => props.leave.branches.length > 1 && props.leave.branches.length <= 4,
);

type SettingsSection =
    'types' | 'entitlements' | 'working' | 'holidays' | 'entries';
const settingsSections: { value: SettingsSection; label: string }[] = [
    { value: 'types', label: 'Leave types' },
    { value: 'entitlements', label: 'Entitlements' },
    { value: 'working', label: 'Working days' },
    { value: 'holidays', label: 'Public holidays' },
    { value: 'entries', label: 'Balances and adjustments' },
];
const settingsSection = ref<SettingsSection>('types');
const personOpen = ref(false);
const holidayOpen = ref(false);
const entryOpen = ref(false);
const roleEdit = ref<Option | null>(null);
// The table shows what is saved; the pop-up edits a copy that Cancel puts back.
const savedDays = (typeId: number, role: string) =>
    props.leave.settings?.entitlements.find(
        (e) => e.leaveTypeId === typeId && e.role === role,
    )?.days ?? '';
// One line for each person with their own figure.
const entitledPeople = computed(() =>
    Object.values(
        Object.groupBy(personEntitlements.value, (e) => e.userId ?? 0),
    ).flatMap((rows) => (rows ? [rows] : [])),
);
const editRole = (role: Option) => {
    resetEntitlements();
    roleEdit.value = role;
};
const closeRole = () => {
    roleEdit.value = null;
    resetEntitlements();
};

const {
    errors,
    visit,
    branchOptions,
    yearOptions,
    teamRows,
    request,
    requestRow,
    coverOpen,
    cover,
    coverError,
    openRequest,
    openCover,
    applyOpen,
    applyForm,
    chosenType,
    singleDay,
    firstDayOptions,
    lastDayOptions,
    preview,
    openApply,
    applyFileInput,
    sizeLabel,
    chooseApplyFiles,
    dropApplyFile,
    applyFileError,
    sendApply,
    evidence,
    evidenceRow,
    evidenceFileInput,
    openEvidence,
    fileCountText,
    photoAlt,
    uploadEvidence,
    removal,
    removalNeedsReason,
    openRemoval,
    confirmRemoval,
    removalReasons,
    action,
    actionDetail,
    actionText,
    actionPayrollLine,
    openAction,
    confirmAction,
    typeOpen,
    typeForm,
    openType,
    MAX_EVIDENCE_DAYS,
    savedRetentionDays,
    saveType,
    archiveType,
    flags,
    setFlag,
    flagValue,
    balanceTypes,
    entitlementValues,
    resetEntitlements,
    personEntitlements,
    entitlementSaving,
    saveEntitlements,
    personForm,
    savePerson,
    yearAction,
    yearText,
    plural,
    openYear,
    confirmYear,
    weekdays,
    workingDays,
    toggleDay,
    saveWorkingDays,
    holidayForm,
    addHoliday,
    removeHoliday,
    entryForm,
    saveEntry,
    decideEntry,
    entryTone,
    entryLabel,
    peopleOptions,
    balanceTypeOptions,
    typeName,
    calendar,
    branchName,
    cellName,
    calendarDays,
} = useLeavePage(props);
const compactSelect =
    '!w-auto !border-0 !bg-muted !px-3.5 !text-[13px] !font-semibold !shadow-none max-sm:!h-11 sm:!h-8';
// "Use KPJaya defaults" shows only while it would add something.
const defaultsToAdd = computed(() => {
    const d = props.leave.settings?.defaults;

    return !!d && (d.typesToAdd.length > 0 || d.rows > 0);
});
const editingType = computed(() =>
    props.leave.settings?.types.find((t) => t.id === typeForm.leave_type_id),
);
const checking = ref<Entry | null>(null);
const checkState = reactive({
    busy: false,
    action: 'confirm' as 'confirm' | 'secondary',
    error: '',
});
const check = (decision: 'confirm' | 'reject') => {
    if (!checking.value) {
        return;
    }

    checkState.action = decision === 'confirm' ? 'confirm' : 'secondary';
    checkState.error = '';
    checkState.busy = true;
    decideEntry(checking.value, decision, {
        onSuccess: () => (checking.value = null),
        onError: (e) => (checkState.error = Object.values(e)[0] ?? ''),
        onFinish: () => (checkState.busy = false),
    });
};
// Leave type panel band: the rules that are on, in the panel's own words.
const typeChips = computed(() => [
    ...flags.filter((f) => flagValue(f.key)).map((f) => f.label),
    ...(typeForm.accepts_evidence_files && typeForm.evidence_retention_days
        ? [`Files kept ${typeForm.evidence_retention_days} days`]
        : []),
    ...(typeForm.uses_balance && typeForm.carry_max_days
        ? [`Carry up to ${typeForm.carry_max_days} days`]
        : []),
]);
// Apply panel (owner picked B, 9 Dec; no "What / When / Why" headings): a blue band with the day count, leave
// types as cards with the days left.
const typeLeft = (t: LeaveTypeOption) => {
    const b = props.leave.my?.balances.find((x) => x.typeId === t.id);

    if (!t.usesBalance || !b || !b.counted) {
        return 'Not counted';
    }

    return `${b.left} ${b.left === '1' ? 'day' : 'days'} left`;
};
// The dates as chosen, on the blue card.
const applyDates = computed(() => {
    const { start_date: s, end_date: e } = applyForm;

    return !s
        ? 'Choose your dates'
        : e && e !== s
          ? `${hrDate(s)} to ${hrDate(e)}`
          : hrDate(s);
});
const applyDetail = computed(
    () =>
        preview.text ||
        (applyForm.leave_type_id && applyForm.start_date && !preview.error
            ? 'Counting the working days…'
            : 'Someone else approves your request.'),
);
const page = usePage();
const holds = (name: string) =>
    (
        (page.props.auth as { permissions?: string[] })?.permissions ?? []
    ).includes(name);
// The calendar in the look of the Roster (owner, 28 Dec 2026): days in a row join into one bar.
const calendarTeams = computed(() => hrTeams(calendar.value?.rows ?? []));
const daysAway = computed(() =>
    (calendar.value?.rows ?? []).reduce(
        (n, row) =>
            n +
            Object.values(row.cells).reduce(
                (sum, cell) => sum + (cell === 'half' ? 0.5 : 1),
                0,
            ),
        0,
    ),
);
const leaveBar = (cells: Record<string, 'full' | 'half'>, index: number) => {
    const at = (i: number) => cells[calendar.value?.days[i]?.date ?? ''];

    return [
        at(index) === 'half' ? SHIFT_DAY : SHIFT_NIGHT,
        at(index - 1) === at(index) ? '' : 'ml-0.5 rounded-l-[9px]',
        at(index + 1) === at(index) ? '' : 'mr-0.5 rounded-r-[9px]',
    ];
};
const holidayNames = computed(() =>
    (calendar.value?.days ?? [])
        .filter((d) => d.holiday)
        .map((d) => `${d.day} ${hrDate(d.date).split(' ')[1]}: ${d.holiday}`)
        .join(' · '),
);
const statusChip: Record<MyRequest['status'], string> = {
    pending: HR_CHIP.amber,
    approved: HR_CHIP.green,
    rejected: HR_CHIP.grey,
    cancelled: HR_CHIP.grey,
};
const pill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
</script>

<template>
    <Head :title="leave.tab === 'settings' ? 'HR Policies' : 'Leave'" />
    <HrPolicies v-if="leave.tab === 'settings'" section="leave" />
    <header
        v-else
        class="flex flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7"
        data-test="hr-leave"
    >
        <h1 class="text-[26px] font-semibold tracking-[-0.02em]">Leave</h1>
        <p class="-mt-2 text-[13px] text-muted-foreground">
            <template v-if="leave.tab === 'my'"
                >Apply for leave and see your balance. Someone else approves
                each request.</template
            ><template v-else
                >Decide requests and see who is away on the same page.</template
            >
        </p>
        <HrHubTabs hub="time" current="leave" :own="leave.tab === 'my'" />
    </header>

    <ErrorState v-if="errors.leave" class="mx-5 mt-3" :message="errors.leave" />

    <div
        class="flex w-full flex-col gap-4 px-4 py-4 md:px-5"
        :class="leave.tab !== 'settings' && 'lg:px-7'"
    >
        <!-- Approvals -->
        <RequestList
            v-if="leave.approvals"
            :rows="teamRows"
            :approved="leave.approvals.approved"
            :today="leave.today"
            :can-cover="holds('hr.roster.manage.organisation')"
            @open="openRequest"
            @approve="openAction('approve', $event)"
            @cover="openCover"
        />

        <!-- My leave -->
        <section
            v-if="leave.tab === 'my' && leave.my"
            aria-labelledby="my-leave-title"
            class="flex flex-col gap-3.5"
        >
            <h2 id="my-leave-title" class="sr-only">My leave</h2>
            <EmptyState
                v-if="!leave.setUp"
                title="Leave is not set up yet."
                description="Ask HR to add the leave types for the clinic."
            />
            <template v-else>
                <div
                    :class="HR_CARD"
                    class="flex flex-col gap-3 p-[18px]"
                    data-test="leave-hero"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <h3 :class="HR_H2">
                                <template v-if="heroBalance"
                                    >Your
                                    {{ heroBalance.name.toLowerCase() }} for
                                    {{ leave.today.slice(0, 4) }}</template
                                ><template v-else
                                    >Balance for
                                    {{ leave.today.slice(0, 4) }}</template
                                >
                            </h3>
                            <p
                                v-if="heroBalance"
                                class="text-[12.5px] text-muted-foreground tabular-nums"
                            >
                                of {{ heroBalance.entitled }} · taken
                                {{ heroBalance.taken }} · booked
                                {{ heroBalance.booked }}
                            </p>
                        </div>
                        <Button
                            class="max-sm:w-full"
                            data-test="apply-leave"
                            @click="openApply"
                            >Apply for leave</Button
                        >
                    </div>
                    <p
                        class="rounded-[14px] bg-info-wash px-4 py-2.5 text-[26px] leading-tight font-bold tracking-[-0.02em] text-info tabular-nums lg:text-[30px]"
                    >
                        <template v-if="heroBalance"
                            >{{ heroBalance.left }}
                            {{ dayWord(heroBalance.left) }} left</template
                        ><template v-else>No counted leave</template>
                    </p>
                    <dl class="grid grid-cols-2 gap-2">
                        <div class="rounded-[14px] bg-muted/60 px-3.5 py-2.5">
                            <dt class="text-xs text-muted-foreground">
                                Waiting
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                {{ myWaiting }}
                            </dd>
                        </div>
                        <div class="rounded-[14px] bg-muted/60 px-3.5 py-2.5">
                            <dt class="text-xs text-muted-foreground">
                                Next leave
                            </dt>
                            <dd class="font-semibold">
                                {{
                                    nextLeave ? nextLeave.dates : 'None booked'
                                }}
                            </dd>
                        </div>
                    </dl>
                </div>
                <ul
                    v-if="otherBalances.length > 0"
                    class="grid gap-4 sm:grid-cols-2"
                    data-test="balances"
                >
                    <li
                        v-for="b in otherBalances"
                        :key="b.typeId"
                        :class="HR_CARD"
                        class="p-[18px]"
                    >
                        <h3 class="text-[15px] font-semibold">{{ b.name }}</h3>
                        <p
                            class="text-[12.5px] text-muted-foreground tabular-nums"
                        >
                            Taken {{ b.taken }} · Booked {{ b.booked }}
                        </p>
                        <div
                            class="mt-2.5 rounded-[14px] bg-muted/60 px-3.5 py-2.5"
                        >
                            <p
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                of {{ b.entitled }} left
                            </p>
                            <p class="font-semibold tabular-nums">
                                {{ b.left }}
                            </p>
                        </div>
                    </li>
                </ul>

                <div :class="HR_CARD" class="flex flex-col gap-3 p-[18px]">
                    <div>
                        <h3 :class="HR_H2">My requests</h3>
                        <p
                            v-if="leave.my.balances.some((x) => !x.counted)"
                            class="text-[12.5px] text-muted-foreground"
                            data-test="not-counted"
                        >
                            {{
                                leave.my.balances
                                    .filter((x) => !x.counted)
                                    .map((b) => `${b.name}: Not counted`)
                                    .join(' · ')
                            }}
                        </p>
                    </div>
                    <EmptyState
                        v-if="leave.my.requests.length === 0"
                        title="No leave requests yet."
                        description="Apply for leave to see it here."
                    />
                    <OperationalTable
                        v-else
                        label="My leave requests"
                        :columns="6"
                        fit
                        min-width="760px"
                        :class="HR_TABLE"
                    >
                        <template #head>
                            <tr>
                                <th scope="col">Dates</th>
                                <th scope="col">Type</th>
                                <th scope="col">Days</th>
                                <th scope="col">Status</th>
                                <th scope="col">Evidence</th>
                                <th scope="col">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="r in leave.my.requests"
                                :key="r.publicId"
                            >
                                <td class="font-semibold">{{ r.dates }}</td>
                                <td>{{ r.type }}</td>
                                <td class="tabular-nums">{{ r.days }}</td>
                                <td>
                                    <span :class="statusChip[r.status]">{{
                                        r.statusLabel
                                    }}</span>
                                </td>
                                <td :class="!r.evidence && 'max-sm:!hidden'">
                                    <button
                                        v-if="
                                            r.evidence &&
                                            (r.evidence.files.length > 0 ||
                                                r.evidence.canAdd)
                                        "
                                        type="button"
                                        :class="HR_LINK.blue"
                                        data-test="evidence-cell"
                                        @click="openEvidence(r)"
                                    >
                                        {{
                                            r.evidence.files.length > 0
                                                ? `${fileCountText(r.evidence.files)} · View`
                                                : 'Add file'
                                        }}<span class="sr-only">
                                            for {{ r.type }},
                                            {{ r.dates }}</span
                                        >
                                    </button>
                                    <span
                                        v-else-if="r.evidence"
                                        class="text-muted-foreground"
                                        >{{
                                            fileCountText(r.evidence.files)
                                        }}</span
                                    >
                                </td>
                                <td
                                    class="text-right"
                                    :class="!r.canCancel && 'max-sm:!hidden'"
                                >
                                    <Button
                                        v-if="r.canCancel"
                                        variant="outline"
                                        :class="HR_ROW"
                                        @click="openAction('cancel', r)"
                                        >Cancel request</Button
                                    >
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </div>
            </template>
        </section>

        <!-- Team calendar -->
        <section
            v-if="calendar"
            aria-labelledby="calendar-title"
            :class="HR_CARD"
            class="overflow-hidden"
            data-test="team-calendar"
        >
            <div class="flex flex-col gap-4 p-5">
                <div>
                    <h2 id="calendar-title" :class="HR_H2">Team calendar</h2>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                        {{
                            calendar.workingDaysSet
                                ? 'Approved leave only.'
                                : 'Working days are not set up for this branch yet.'
                        }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <PolicyTabs
                        v-if="branchPills"
                        :model-value="String(leave.branchId)"
                        :options="
                            leave.branches.map((b) => ({
                                value: String(b.id),
                                label: b.name,
                            }))
                        "
                        label="Branch"
                        remember="hr-leave-calendar-branch"
                        data-test="calendar-branch-pills"
                        @update:model-value="
                            (v: string) =>
                                visit({ branch: v, month: calendar?.month })
                        "
                    />
                    <div v-else class="grid w-full gap-1 sm:w-56">
                        <Label for="calendar-branch" class="sr-only"
                            >Branch</Label
                        >
                        <OperationalSelect
                            id="calendar-branch"
                            :model-value="leave.branchId ?? ''"
                            :options="branchOptions"
                            label="Branch"
                            @update:model-value="
                                (v: string | number) =>
                                    visit({ branch: v, month: calendar?.month })
                            "
                        />
                    </div>
                    <PeriodSwitch
                        period="month"
                        :label="calendar.monthLabel"
                        :at-current="calendar.month === leave.today.slice(0, 7)"
                        data-test="month-label"
                        @previous="visit({ month: calendar.previous })"
                        @next="visit({ month: calendar.next })"
                        @current="visit({ month: leave.today.slice(0, 7) })"
                    />
                </div>
            </div>
            <div class="hidden lg:block">
                <!-- Fixed layout: 28-31 narrow day columns share the width, so the month fits at 1366 with no sideways scroll (TABLE-RULE). -->
                <table
                    class="w-full table-fixed text-sm"
                    :aria-label="`Leave for ${branchName}, ${calendar.monthLabel}`"
                >
                    <thead>
                        <tr class="border-y border-border/60">
                            <th
                                scope="col"
                                class="w-[21%] px-5 py-3 text-left align-bottom text-[12.5px] font-normal text-muted-foreground tabular-nums"
                            >
                                <span class="sr-only">Staff: </span
                                >{{ calendar.rows.length }} staff ·
                                {{ daysAway }}
                                {{ daysAway === 1 ? 'day' : 'days' }} away
                            </th>
                            <th
                                v-for="day in calendar.days"
                                :key="day.date"
                                scope="col"
                                class="px-0 py-3 text-center font-normal"
                                :class="day.holiday && 'bg-muted/60'"
                                :title="day.holiday ?? undefined"
                                :aria-label="
                                    dots(day.label, day.holiday ?? undefined)
                                "
                                :aria-current="
                                    day.date === leave.today
                                        ? 'date'
                                        : undefined
                                "
                            >
                                <span
                                    class="block text-[12px] text-muted-foreground"
                                    >{{ day.weekday[0] }}</span
                                >
                                <span
                                    class="block text-[14px] font-semibold tabular-nums"
                                    :class="
                                        day.date === leave.today
                                            ? 'text-primary'
                                            : !day.working &&
                                              'text-muted-foreground'
                                    "
                                    >{{ day.day }}</span
                                >
                            </th>
                            <th class="w-3 p-0" aria-hidden="true"></th>
                        </tr>
                    </thead>
                    <tbody v-if="calendar.rows.length === 0">
                        <tr>
                            <td
                                :colspan="calendar.days.length + 2"
                                class="px-5 py-10 text-center text-[13.5px] text-muted-foreground"
                            >
                                Nobody is on approved leave this month.
                            </td>
                        </tr>
                    </tbody>
                    <tbody v-for="team in calendarTeams" :key="team.name">
                        <tr>
                            <th
                                scope="rowgroup"
                                :colspan="calendar.days.length + 2"
                                class="px-5 pt-4 pb-1.5 text-left text-[12px] font-semibold text-muted-foreground"
                            >
                                {{ team.name }}
                            </th>
                        </tr>
                        <tr
                            v-for="row in team.rows"
                            :key="row.name"
                            class="transition-colors hover:bg-muted/35"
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
                                v-for="(day, index) in calendar.days"
                                :key="day.date"
                                class="px-0 py-1"
                                :class="day.holiday && 'bg-muted/60'"
                            >
                                <span
                                    v-if="row.cells[day.date]"
                                    class="flex h-9 items-center justify-center text-[12px] font-semibold"
                                    :class="leaveBar(row.cells, index)"
                                    :title="
                                        cellName(
                                            row.name,
                                            day.label,
                                            row.cells[day.date],
                                        )
                                    "
                                    ><span
                                        v-if="row.cells[day.date] === 'half'"
                                        aria-hidden="true"
                                        >½</span
                                    ><span class="sr-only">{{
                                        cellName(
                                            row.name,
                                            day.label,
                                            row.cells[day.date],
                                        )
                                    }}</span></span
                                >
                            </td>
                            <td aria-hidden="true"></td>
                        </tr>
                    </tbody>
                </table>
                <div
                    class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-1 border-t border-border/60 px-5 py-3 text-[12px] text-muted-foreground"
                >
                    <span class="inline-flex items-center gap-1.5"
                        ><span
                            class="size-3.5 rounded-[5px]"
                            :class="SHIFT_NIGHT"
                            aria-hidden="true"
                        ></span
                        >On leave</span
                    >
                    <span class="inline-flex items-center gap-1.5"
                        ><span
                            class="size-3.5 rounded-[5px]"
                            :class="SHIFT_DAY"
                            aria-hidden="true"
                        ></span
                        >Half day</span
                    >
                    <span class="inline-flex items-center gap-1.5"
                        ><span
                            class="size-3.5 rounded-[5px] bg-muted ring-1 ring-foreground/10 ring-inset"
                            aria-hidden="true"
                        ></span
                        >Public holiday</span
                    >
                    <span v-if="holidayNames" class="ml-auto">{{
                        holidayNames
                    }}</span>
                </div>
            </div>
            <ul
                class="flex flex-col gap-3 px-4 pb-4 lg:hidden"
                data-test="calendar-days"
            >
                <li
                    v-if="calendarDays.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Nobody is on approved leave this month.
                </li>
                <li
                    v-for="day in calendarDays"
                    :key="day.date"
                    class="rounded-[14px] bg-muted/50 p-4"
                >
                    <h3 class="text-sm font-semibold">{{ day.label }}</h3>
                    <p v-if="day.holiday" class="text-xs text-muted-foreground">
                        Public holiday: {{ day.holiday }}
                    </p>
                    <p
                        v-for="person in day.people"
                        :key="person.name"
                        class="mt-2 flex items-center gap-2.5 text-sm font-medium"
                    >
                        <span
                            class="grid size-8 shrink-0 place-items-center rounded-full bg-muted text-[12px] font-semibold text-muted-foreground"
                            aria-hidden="true"
                            >{{ initials(person.name) }}</span
                        >
                        <span class="min-w-0 flex-1">{{ person.name }}</span>
                        <span
                            class="rounded-full px-2.5 py-1 text-[12px] font-semibold"
                            :class="
                                person.cells[day.date] === 'half'
                                    ? SHIFT_DAY
                                    : SHIFT_NIGHT
                            "
                            >{{
                                person.cells[day.date] === 'half'
                                    ? 'Half day'
                                    : 'On leave'
                            }}</span
                        >
                    </p>
                </li>
            </ul>
        </section>

        <!-- Settings -->
        <section
            v-if="leave.tab === 'settings' && leave.settings"
            aria-label="Leave settings"
            class="flex flex-col gap-4"
        >
            <div class="flex flex-wrap items-center gap-2">
                <PolicyTabs
                    v-model="settingsSection"
                    :options="settingsSections"
                    label="Leave settings"
                    remember="hr-leave-settings"
                    class="lg:mr-auto"
                    data-test="settings-sections"
                />
                <!-- Only where the choice changes what is shown. -->
                <OperationalSelect
                    v-if="settingsSection !== 'working'"
                    id="settings-year"
                    :model-value="leave.year"
                    :options="yearOptions"
                    label="Year"
                    :trigger-class="compactSelect"
                    @update:model-value="
                        (v: string | number) => visit({ year: v })
                    "
                />
                <OperationalSelect
                    v-if="['working', 'holidays'].includes(settingsSection)"
                    id="settings-branch"
                    :model-value="leave.branchId ?? ''"
                    :options="branchOptions"
                    label="Branch"
                    :trigger-class="compactSelect"
                    @update:model-value="
                        (v: string | number) => visit({ branch: v })
                    "
                />
            </div>

            <!-- 1. Leave types -->
            <PolicyCard
                v-if="settingsSection === 'types'"
                title="Leave types"
                :sub="
                    defaultsToAdd
                        ? 'Add the types the clinic uses, or start from the KPJaya defaults.'
                        : undefined
                "
                data-test="types-card"
            >
                <template #actions>
                    <Button
                        v-if="defaultsToAdd"
                        variant="outline"
                        class="min-h-11 sm:min-h-9"
                        data-test="use-defaults"
                        @click="openYear('defaults')"
                        >Use KPJaya defaults</Button
                    >
                    <Button class="min-h-11 sm:min-h-9" @click="openType()"
                        >Add leave type</Button
                    >
                </template>
                <p
                    v-if="leave.settings.types.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No leave types yet.
                </p>
                <PolicyTable
                    v-else
                    stack
                    caption="Leave types"
                    :heads="[
                        'Type',
                        'Paid',
                        'Uses balance',
                        'Half days',
                        'Evidence',
                        '',
                    ]"
                    :widths="['w-[36%]', '', '', '', '', 'w-24']"
                >
                    <tr v-for="t in leave.settings.types" :key="t.id">
                        <th scope="row">
                            {{ t.name }}
                            <span
                                class="block text-[12.5px] leading-snug font-normal text-muted-foreground"
                                >{{
                                    dots(
                                        t.code,
                                        !t.isActive && 'Archived',
                                        t.setByDefaults && 'KPJaya default',
                                        t.carryMaxDays &&
                                            `Carry up to ${t.carryMaxDays}`,
                                    )
                                }}</span
                            >
                            <span
                                class="block text-[12.5px] font-normal sm:hidden"
                                >{{
                                    dots(
                                        t.isPaid ? 'Paid' : 'Unpaid',
                                        t.usesBalance && 'Uses balance',
                                        t.allowHalfDays && 'Half days',
                                        t.evidenceNeeded && 'Evidence needed',
                                    )
                                }}</span
                            >
                        </th>
                        <td class="max-sm:!hidden">
                            <PolicyTick :on="t.isPaid" />
                        </td>
                        <td class="max-sm:!hidden">
                            <PolicyTick :on="t.usesBalance" />
                        </td>
                        <td class="max-sm:!hidden">
                            <PolicyTick :on="t.allowHalfDays" />
                        </td>
                        <td class="max-sm:!hidden">
                            <PolicyTick :on="t.evidenceNeeded" />
                        </td>
                        <td>
                            <Button
                                type="button"
                                variant="outline"
                                :class="HR_ROW"
                                :aria-label="`Edit ${t.name}`"
                                @click="openType(t)"
                            >
                                Edit
                            </Button>
                        </td>
                    </tr>
                </PolicyTable>
                <p
                    v-if="leave.settings.types.some((t) => t.setByDefaults)"
                    :class="HR_NOTE"
                    data-test="defaults-label"
                >
                    {{ leave.settings.defaults.label }}
                </p>
            </PolicyCard>

            <!-- 2. Entitlements -->
            <template v-if="settingsSection === 'entitlements'">
                <PolicyCard
                    :title="`Entitlements for ${leave.year}`"
                    sub="Days a year for each role."
                    data-test="entitlements-card"
                >
                    <ErrorState
                        v-if="errors.entitlements"
                        :message="errors.entitlements"
                    />
                    <p
                        v-if="balanceTypes.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Add a leave type that counts against a balance first.
                    </p>
                    <template v-else>
                        <div class="max-sm:hidden">
                            <PolicyTable
                                caption="Days per year by role"
                                :heads="[
                                    'Role',
                                    ...balanceTypes.map(
                                        (t) => `${t.name} days`,
                                    ),
                                    '',
                                ]"
                                :widths="[
                                    'w-[24%]',
                                    ...balanceTypes.map(() => ''),
                                    'w-24',
                                ]"
                            >
                                <tr
                                    v-for="role in leave.settings.roles"
                                    :key="role.value"
                                >
                                    <th scope="row">{{ role.label }}</th>
                                    <td
                                        v-for="t in balanceTypes"
                                        :key="t.id"
                                        class="tabular-nums"
                                    >
                                        {{ savedDays(t.id, role.value) || '—' }}
                                    </td>
                                    <td>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            :class="HR_ROW"
                                            :aria-label="`Edit ${role.label}`"
                                            @click="editRole(role)"
                                        >
                                            Edit
                                        </Button>
                                    </td>
                                </tr>
                            </PolicyTable>
                        </div>
                        <ul
                            class="flex flex-col divide-y divide-border/60 sm:hidden"
                        >
                            <li
                                v-for="role in leave.settings.roles"
                                :key="role.value"
                                class="flex items-center gap-2 py-1.5 text-[13.5px]"
                            >
                                <span class="min-w-0 flex-1"
                                    ><b class="font-semibold">{{
                                        role.label
                                    }}</b
                                    ><span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{
                                            dots(
                                                ...balanceTypes.map(
                                                    (t) =>
                                                        `${t.name} ${savedDays(t.id, role.value) || '—'}`,
                                                ),
                                            )
                                        }}</span
                                    ></span
                                ><Button
                                    type="button"
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`Edit ${role.label}`"
                                    @click="editRole(role)"
                                >
                                    Edit
                                </Button>
                            </li>
                        </ul>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                class="min-h-11 sm:min-h-9"
                                data-test="grant"
                                @click="openYear('grant')"
                                >Give this year's entitlement</Button
                            >
                            <Button
                                variant="outline"
                                class="min-h-11 sm:min-h-9"
                                @click="openYear('carry-forward')"
                                >Carry forward from {{ leave.year }}</Button
                            >
                            <Button
                                variant="outline"
                                class="min-h-11 sm:min-h-9"
                                @click="openYear('expire')"
                                >Expire carried days</Button
                            >
                        </div>
                        <InputError :message="errors.year" />
                        <p
                            v-if="
                                leave.settings.entitlements.some(
                                    (e) => e.setByDefaults,
                                )
                            "
                            :class="HR_NOTE"
                            data-test="defaults-entitlement-label"
                        >
                            Some figures here come from KPJaya defaults:
                            {{ leave.settings.defaults.label }}
                        </p>
                    </template>
                </PolicyCard>
                <PolicyCard
                    v-if="balanceTypes.length > 0"
                    title="Set for one person"
                >
                    <template #actions>
                        <Button
                            variant="outline"
                            class="min-h-11 sm:min-h-9"
                            @click="personOpen = true"
                            >Set for one person</Button
                        >
                    </template>
                    <ul
                        v-if="personEntitlements.length > 0"
                        class="flex flex-col text-[13.5px]"
                    >
                        <li
                            v-for="row in entitledPeople"
                            :key="row[0].userId ?? 0"
                            class="flex flex-wrap gap-x-4 border-t border-border/60 py-2"
                        >
                            <b class="w-56 max-w-full font-semibold">{{
                                row[0].person
                            }}</b>
                            <span class="tabular-nums"
                                ><template v-for="(e, i) in row" :key="i"
                                    >{{ i ? ' · ' : ''
                                    }}{{ typeName(e.leaveTypeId) }}
                                    {{ e.days }}</template
                                ><span
                                    v-if="row.some((e) => e.setByDefaults)"
                                    class="text-muted-foreground"
                                >
                                    · KPJaya default</span
                                ></span
                            >
                        </li>
                    </ul>
                    <p v-else class="text-[13.5px] text-muted-foreground">
                        Nobody has their own figure.
                    </p>
                </PolicyCard>
            </template>

            <!-- 3. Working days -->
            <PolicyCard
                v-if="settingsSection === 'working'"
                :title="`Working days · ${branchName}`"
                sub="Leave is counted on these days only."
                data-test="working-days-card"
            >
                <div
                    role="group"
                    aria-label="Working weekdays"
                    class="grid grid-cols-2 gap-2 sm:grid-cols-4 xl:grid-cols-7"
                >
                    <button
                        v-for="d in weekdays"
                        :key="d.value"
                        type="button"
                        :aria-pressed="workingDays.includes(d.value)"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[12px] border text-[13.5px] font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            workingDays.includes(d.value)
                                ? 'border-primary bg-info-wash text-foreground'
                                : 'border-border bg-card text-foreground hover:bg-muted'
                        "
                        @click="
                            toggleDay(d.value, !workingDays.includes(d.value))
                        "
                    >
                        <Check
                            v-if="workingDays.includes(d.value)"
                            class="size-4"
                            aria-hidden="true"
                        />{{ d.label }}
                    </button>
                </div>
                <InputError :message="errors.weekdays" />
                <Button
                    class="min-h-11 w-fit sm:min-h-9"
                    @click="saveWorkingDays"
                    >Save working days</Button
                >
            </PolicyCard>

            <!-- 4. Public holidays -->
            <PolicyCard
                v-if="settingsSection === 'holidays'"
                :title="`Public holidays ${leave.year} · ${branchName}`"
                data-test="holidays-card"
            >
                <template #actions>
                    <Button
                        class="min-h-11 sm:min-h-9"
                        @click="holidayOpen = true"
                        >Add holiday</Button
                    >
                </template>
                <InputError :message="errors.holiday" />
                <p
                    v-if="leave.settings.holidays.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No public holidays for {{ leave.year }} yet.
                </p>
                <PolicyTable
                    v-else
                    caption="Public holidays"
                    :heads="['Date', 'Name', '']"
                    :widths="['w-[30%]', '', 'w-24']"
                >
                    <tr v-for="h in leave.settings.holidays" :key="h.id">
                        <td class="tabular-nums">{{ h.label }}</td>
                        <th scope="row">{{ h.name }}</th>
                        <td>
                            <Button
                                type="button"
                                variant="outline"
                                :class="HR_ROW"
                                :aria-label="`Remove ${h.name}, ${h.label}`"
                                @click="removeHoliday(h.id)"
                            >
                                Remove
                            </Button>
                        </td>
                    </tr>
                </PolicyTable>
            </PolicyCard>

            <!-- 5. Opening balances and adjustments -->
            <PolicyCard
                v-if="settingsSection === 'entries'"
                title="Opening balances and adjustments"
                sub="Counts after it is checked."
                data-test="entries-card"
            >
                <template #actions>
                    <Button
                        class="min-h-11 sm:min-h-9"
                        @click="entryOpen = true"
                        >Add an entry</Button
                    >
                </template>
                <p
                    v-if="leave.settings.entries.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No opening balances or adjustments for {{ leave.year }}.
                </p>
                <PolicyTable
                    v-else
                    caption="Opening balances and adjustments"
                    :heads="['Person', 'Days', 'Status', '']"
                    :widths="['w-[34%]', '', 'w-[10rem]', 'w-[9rem]']"
                    data-test="entries"
                >
                    <tr v-for="e in leave.settings.entries" :key="e.publicId">
                        <th scope="row">
                            {{ e.person }} · {{ e.type }} {{ e.year }}
                        </th>
                        <td>
                            <span class="tabular-nums">{{ e.days }}</span> ·
                            {{
                                e.kind === 'opening'
                                    ? 'Opening balance'
                                    : e.reason
                            }}
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >Entered by {{ e.enteredBy
                                }}<template v-if="e.note">
                                    · {{ e.note }}</template
                                ></span
                            >
                        </td>
                        <td>
                            <StatusBadge
                                :status="`leave_check_${e.status}`"
                                :label="entryLabel[e.status]"
                                :tone="entryTone[e.status]"
                            />
                        </td>
                        <td>
                            <Button
                                v-if="e.canDecide"
                                type="button"
                                variant="outline"
                                :class="HR_ROW"
                                :aria-label="`Check ${e.person}, ${e.days} days`"
                                @click="checking = e"
                            >
                                Check
                            </Button>
                            <span
                                v-else-if="e.status === 'pending'"
                                class="text-xs text-muted-foreground"
                                >Another manager checks this.</span
                            >
                        </td>
                    </tr>
                </PolicyTable>
            </PolicyCard>

            <HrFormDialog
                :open="roleEdit !== null"
                title="Edit entitlement"
                :hero="{
                    label: 'Days per year',
                    value: roleEdit?.label,
                    detail: String(leave.year),
                }"
                width="sm:max-w-[480px]"
                @update:open="(v) => !v && closeRole()"
            >
                <form
                    id="role-form"
                    class="grid gap-4 sm:grid-cols-2"
                    data-test="entitlement-cards"
                    @submit.prevent="saveEntitlements(closeRole)"
                >
                    <template
                        v-for="role in roleEdit ? [roleEdit] : []"
                        :key="role.value"
                    >
                        <div
                            v-for="t in balanceTypes"
                            :key="t.id"
                            class="grid gap-1"
                        >
                            <Label :for="`ent-${t.id}-${role.value}`"
                                >{{ t.name }} days</Label
                            >
                            <Input
                                :id="`ent-${t.id}-${role.value}`"
                                v-model="
                                    entitlementValues[`${t.id}:${role.value}`]
                                "
                                inputmode="decimal"
                                class="h-11 tabular-nums"
                            />
                        </div>
                    </template>
                </form>
                <InputError
                    v-for="(message, key) in errors"
                    v-show="String(key).startsWith('rows.')"
                    :key="key"
                    :message="message"
                />
                <template #foot>
                    <Button type="button" variant="outline" @click="closeRole"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="role-form"
                        :disabled="entitlementSaving"
                        >Save entitlements</Button
                    >
                </template>
            </HrFormDialog>

            <HrFormDialog
                v-model:open="personOpen"
                title="Set for one person"
                :hero="{
                    label: `Entitlement ${leave.year}`,
                    value:
                        peopleOptions.find(
                            (p) => p.value === personForm.user_id,
                        )?.label ?? 'Choose a person',
                    detail: 'This figure wins over the role.',
                }"
                width="sm:max-w-[480px]"
            >
                <form
                    id="person-form"
                    class="grid gap-4"
                    @submit.prevent="savePerson(() => (personOpen = false))"
                >
                    <div class="grid gap-1.5">
                        <Label for="person-entitlement-user">Person *</Label>
                        <OperationalSelect
                            id="person-entitlement-user"
                            v-model="personForm.user_id"
                            :options="peopleOptions"
                            label="Person"
                            placeholder="Choose a person"
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="person-entitlement-type"
                            >Leave type *</Label
                        >
                        <OperationalSelect
                            id="person-entitlement-type"
                            v-model="personForm.leave_type_id"
                            :options="balanceTypeOptions"
                            label="Leave type"
                            placeholder="Choose a type"
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="person-entitlement-days">Days *</Label>
                        <Input
                            id="person-entitlement-days"
                            v-model="personForm.days"
                            inputmode="decimal"
                            class="h-11"
                        />
                    </div>
                    <InputError
                        v-for="(message, key) in errors"
                        v-show="
                            String(key).startsWith('rows') ||
                            key === 'entitlements'
                        "
                        :key="key"
                        :message="message"
                    />
                </form>
                <template #foot>
                    <Button
                        type="button"
                        variant="outline"
                        @click="personOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="person-form"
                        :disabled="personForm.processing"
                        >Save for person</Button
                    >
                </template>
            </HrFormDialog>

            <HrFormDialog
                v-model:open="holidayOpen"
                title="Add public holiday"
                :hero="{
                    label: `Public holiday · ${branchName}`,
                    value: holidayForm.name || 'New holiday',
                    detail: hrDate(holidayForm.holiday_date),
                }"
                width="sm:max-w-[480px]"
            >
                <form
                    id="holiday-form"
                    class="grid gap-4"
                    @submit.prevent="addHoliday(() => (holidayOpen = false))"
                >
                    <div class="grid gap-1.5">
                        <Label for="holiday-date">Date *</Label>
                        <DateField
                            id="holiday-date"
                            v-model="holidayForm.holiday_date"
                        />
                        <InputError
                            :message="holidayForm.errors.holiday_date"
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="holiday-name">Name *</Label>
                        <Input
                            id="holiday-name"
                            v-model="holidayForm.name"
                            maxlength="80"
                            class="h-11"
                        />
                        <InputError :message="holidayForm.errors.name" />
                    </div>
                </form>
                <template #foot>
                    <Button
                        type="button"
                        variant="outline"
                        @click="holidayOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="holiday-form"
                        :disabled="holidayForm.processing"
                        >Add holiday</Button
                    >
                </template>
            </HrFormDialog>

            <HrFormDialog
                v-model:open="entryOpen"
                title="Add an entry"
                :hero="{
                    label:
                        entryForm.kind === 'opening'
                            ? `Opening balance ${leave.year}`
                            : `Adjustment ${leave.year}`,
                    value:
                        peopleOptions.find((p) => p.value === entryForm.user_id)
                            ?.label ?? 'Choose a person',
                    detail: dots(
                        balanceTypeOptions.find(
                            (t) => t.value === entryForm.leave_type_id,
                        )?.label,
                        entryForm.days && `${entryForm.days} days`,
                    ),
                }"
            >
                <form
                    id="entry-form"
                    class="grid gap-4 sm:grid-cols-2"
                    @submit.prevent="saveEntry(() => (entryOpen = false))"
                >
                    <div class="grid content-start gap-1.5">
                        <Label for="entry-kind">Entry</Label>
                        <OperationalSelect
                            id="entry-kind"
                            v-model="entryForm.kind"
                            :options="[
                                { value: 'opening', label: 'Opening balance' },
                                { value: 'adjustment', label: 'Adjustment' },
                            ]"
                            label="Entry"
                        />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="entry-person">Person *</Label>
                        <OperationalSelect
                            id="entry-person"
                            v-model="entryForm.user_id"
                            :options="peopleOptions"
                            label="Person"
                            placeholder="Choose a person"
                            :invalid="!!entryForm.errors.user_id"
                        />
                        <InputError :message="entryForm.errors.user_id" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="entry-type">Leave type *</Label>
                        <OperationalSelect
                            id="entry-type"
                            v-model="entryForm.leave_type_id"
                            :options="balanceTypeOptions"
                            label="Leave type"
                            placeholder="Choose a type"
                            :invalid="!!entryForm.errors.leave_type_id"
                        />
                        <InputError :message="entryForm.errors.leave_type_id" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="entry-days">Days *</Label>
                        <Input
                            id="entry-days"
                            v-model="entryForm.days"
                            inputmode="decimal"
                            class="h-11"
                            aria-describedby="entry-days-help"
                        />
                        <p
                            id="entry-days-help"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                entryForm.kind === 'opening'
                                    ? 'Days left on the day the clinic starts using KPJaya leave.'
                                    : 'Use a minus sign to remove days, for example -1.'
                            }}
                        </p>
                        <InputError :message="entryForm.errors.days" />
                    </div>
                    <template v-if="entryForm.kind === 'adjustment'">
                        <div class="grid content-start gap-1.5">
                            <Label for="entry-reason">Reason *</Label>
                            <OperationalSelect
                                id="entry-reason"
                                v-model="entryForm.reason_code"
                                :options="leave.settings.adjustmentReasons"
                                label="Reason"
                                placeholder="Choose a reason"
                                :invalid="!!entryForm.errors.reason_code"
                            />
                            <InputError
                                :message="entryForm.errors.reason_code"
                            />
                        </div>
                        <div class="grid content-start gap-1.5">
                            <Label for="entry-note">Note</Label>
                            <Textarea
                                id="entry-note"
                                v-model="entryForm.note"
                                maxlength="200"
                                rows="2"
                            />
                            <InputError :message="entryForm.errors.note" />
                        </div>
                    </template>
                </form>
                <template #foot>
                    <Button
                        type="button"
                        variant="outline"
                        @click="entryOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="entry-form"
                        :disabled="entryForm.processing"
                        >Add entry</Button
                    >
                </template>
            </HrFormDialog>
        </section>

        <!-- Apply -->
        <HrFormDialog
            v-model:open="applyOpen"
            title="Apply for leave"
            :hero="{
                label: chosenType?.name ?? 'Choose a leave type',
                value: applyDates,
                detail: applyDetail,
            }"
            data-test="apply-sheet"
        >
            <p
                class="sr-only"
                role="status"
                aria-live="polite"
                data-test="apply-summary"
            >
                {{ preview.text }}
            </p>
            <form
                id="apply-form"
                class="flex flex-col gap-3.5"
                @submit.prevent="sendApply"
            >
                <p
                    v-if="
                        !preview.text &&
                        preview.error &&
                        preview.error !== applyForm.errors.end_date
                    "
                    class="text-sm text-destructive"
                    role="status"
                    aria-live="polite"
                >
                    {{ preview.error }}
                </p>

                <section class="flex flex-col gap-1.5">
                    <Label for="apply-type">Leave type *</Label>
                    <div
                        id="apply-type"
                        class="grid grid-cols-2 gap-1.5 sm:grid-cols-3"
                        role="group"
                        aria-label="Leave type"
                        data-test="apply-type-cards"
                    >
                        <button
                            v-for="t in leave.my?.types ?? []"
                            :key="t.id"
                            type="button"
                            class="flex min-h-14 flex-col items-start justify-center rounded-[14px] px-3 py-2 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                String(applyForm.leave_type_id) === String(t.id)
                                    ? 'bg-primary/15 text-foreground'
                                    : 'bg-muted text-foreground/80 hover:bg-muted/70'
                            "
                            :aria-pressed="
                                String(applyForm.leave_type_id) === String(t.id)
                            "
                            @click="applyForm.leave_type_id = t.id"
                        >
                            <span
                                class="text-[13px] leading-tight"
                                :class="
                                    String(applyForm.leave_type_id) ===
                                    String(t.id)
                                        ? 'font-semibold'
                                        : 'font-medium'
                                "
                                >{{ t.name }}</span
                            >
                            <span class="text-xs text-muted-foreground">{{
                                typeLeft(t)
                            }}</span>
                        </button>
                    </div>
                    <InputError :message="applyForm.errors.leave_type_id" />
                </section>

                <section class="flex flex-col gap-3">
                    <div class="grid grid-cols-2 items-start gap-3">
                        <div class="grid gap-1.5">
                            <Label for="apply-start">Start date *</Label>
                            <DateField
                                id="apply-start"
                                v-model="applyForm.start_date"
                                :aria-invalid="
                                    applyForm.errors.start_date
                                        ? 'true'
                                        : undefined
                                "
                                @change="
                                    applyForm.end_date ||
                                    (applyForm.end_date = applyForm.start_date)
                                "
                            />
                            <InputError
                                :message="applyForm.errors.start_date"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="apply-end">End date *</Label>
                            <DateField
                                id="apply-end"
                                v-model="applyForm.end_date"
                                :min="applyForm.start_date || undefined"
                                :aria-invalid="
                                    applyForm.errors.end_date
                                        ? 'true'
                                        : undefined
                                "
                            />
                            <InputError :message="applyForm.errors.end_date" />
                        </div>
                    </div>
                    <template v-if="chosenType?.allowHalfDays">
                        <div class="grid gap-1.5">
                            <Label for="apply-first">{{
                                singleDay
                                    ? 'Half day'
                                    : 'Half day on the first day'
                            }}</Label>
                            <div
                                id="apply-first"
                                class="relative grid grid-cols-1 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                                role="group"
                                :aria-label="
                                    singleDay
                                        ? 'Half day'
                                        : 'Half day on the first day'
                                "
                            >
                                <SlidingPill />
                                <Button
                                    v-for="o in firstDayOptions"
                                    :key="o.value"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="min-h-11 rounded-full sm:min-h-8"
                                    :class="
                                        pill(applyForm.start_part === o.value)
                                    "
                                    :aria-pressed="
                                        applyForm.start_part === o.value
                                    "
                                    @click="applyForm.start_part = o.value"
                                    >{{ o.label }}</Button
                                >
                            </div>
                            <InputError
                                :message="applyForm.errors.start_part"
                            />
                        </div>
                        <div v-if="!singleDay" class="grid gap-1.5">
                            <Label for="apply-last"
                                >Half day on the last day</Label
                            >
                            <div
                                id="apply-last"
                                class="relative grid grid-cols-1 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                                role="group"
                                aria-label="Half day on the last day"
                            >
                                <SlidingPill />
                                <Button
                                    v-for="o in lastDayOptions"
                                    :key="o.value"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="min-h-11 rounded-full sm:min-h-8"
                                    :class="
                                        pill(applyForm.end_part === o.value)
                                    "
                                    :aria-pressed="
                                        applyForm.end_part === o.value
                                    "
                                    @click="applyForm.end_part = o.value"
                                    >{{ o.label }}</Button
                                >
                            </div>
                            <InputError :message="applyForm.errors.end_part" />
                        </div>
                    </template>
                </section>

                <section class="flex flex-col gap-3">
                    <div class="grid gap-1.5">
                        <Label for="apply-reason">Reason</Label>
                        <Textarea
                            id="apply-reason"
                            v-model="applyForm.reason"
                            maxlength="300"
                            rows="3"
                            aria-describedby="apply-reason-help"
                        />
                        <p
                            id="apply-reason-help"
                            class="text-xs text-muted-foreground"
                        >
                            Do not write medical details here.
                        </p>
                        <InputError :message="applyForm.errors.reason" />
                    </div>
                    <div v-if="chosenType?.evidenceNeeded" class="grid gap-1.5">
                        <Label for="apply-evidence">Evidence reference</Label>
                        <Input
                            id="apply-evidence"
                            v-model="applyForm.evidence_reference"
                            maxlength="100"
                            class="h-11 sm:h-9"
                            aria-describedby="apply-evidence-help"
                        />
                        <p
                            id="apply-evidence-help"
                            class="text-xs text-muted-foreground"
                        >
                            For example, the MC serial number. HR checks the
                            paper copy.
                        </p>
                        <InputError
                            :message="applyForm.errors.evidence_reference"
                        />
                    </div>
                    <div
                        v-if="chosenType?.acceptsFiles"
                        class="grid gap-1.5"
                        data-test="apply-files"
                    >
                        <span class="text-sm font-medium" id="apply-files-label"
                            >Photo or PDF (optional)</span
                        >
                        <input
                            ref="applyFileInput"
                            type="file"
                            class="sr-only"
                            accept="image/jpeg,image/png,application/pdf"
                            multiple
                            tabindex="-1"
                            aria-hidden="true"
                            @change="chooseApplyFiles"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11 w-full sm:min-h-9 sm:w-fit"
                            aria-describedby="apply-files-help"
                            :disabled="applyForm.evidence_files.length >= 3"
                            @click="applyFileInput?.click()"
                            >Add a photo or PDF</Button
                        >
                        <ul
                            v-if="applyForm.evidence_files.length > 0"
                            class="flex flex-col gap-1 text-sm"
                        >
                            <li
                                v-for="(f, i) in applyForm.evidence_files"
                                :key="`${f.name}-${i}`"
                                class="flex min-w-0 items-center justify-between gap-2"
                            >
                                <span class="min-w-0 truncate"
                                    >{{ f.name }} ·
                                    {{ sizeLabel(f.size) }}</span
                                >
                                <Button
                                    type="button"
                                    variant="link"
                                    class="min-h-11 min-w-11 shrink-0 px-3 sm:min-h-8"
                                    :aria-label="`Remove ${f.name}`"
                                    @click="dropApplyFile(i)"
                                    >Remove</Button
                                >
                            </li>
                        </ul>
                        <!-- prettier-ignore -->
                        <p
                                id="apply-files-help"
                                class="text-xs text-muted-foreground"
                            >
                                JPG, PNG or PDF, up to 5 MB. Take a clear photo of
                                the whole MC.<template
                                    v-if="chosenType.retentionDays"
                                >
                                    Files are kept for
                                    {{ chosenType.retentionDays }} days after
                                    your leave.</template
                                >
                            </p>
                        <InputError :message="applyFileError" />
                    </div>
                </section>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="applyOpen = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="apply-form"
                    :disabled="applyForm.processing"
                    >{{
                        applyForm.processing
                            ? applyForm.evidence_files.length > 0
                                ? 'Uploading…'
                                : 'Sending…'
                            : 'Send request'
                    }}</Button
                >
            </template>
        </HrFormDialog>

        <!-- One request, then who covers its shifts -->
        <RequestDialog
            v-if="requestRow && leave.approvals"
            v-model:open="request.open"
            :row="requestRow"
            :approved="leave.approvals.approved"
            :today="leave.today"
            :cover="cover"
            :cover-error="coverError"
            :can-cover="holds('hr.roster.manage.organisation')"
            @approve="openAction('approve', requestRow)"
            @reject="openAction('reject', requestRow)"
            @cancel="openAction('manager-cancel', requestRow)"
            @cover="openCover(requestRow)"
            @evidence="'evidence' in requestRow && openEvidence(requestRow)"
        />
        <CoverPicker
            v-if="requestRow"
            v-model:open="coverOpen"
            :row="requestRow"
            :cover="cover"
            :cover-error="coverError"
            :can-post="holds('hr.open_shifts.manage.organisation')"
        />

        <!-- Evidence panel (HR-2b). The keys mount this and the questions after the request's pop-up, so they open on top. -->
        <HrFormDialog
            :key="`evidence-${request.id}`"
            v-model:open="evidence.open"
            title="Evidence"
            :hero="{
                label: dots(evidenceRow?.person, evidenceRow?.type),
                value: fileCountText(evidenceRow?.evidence?.files ?? []),
                detail: evidenceRow?.dates,
            }"
        >
            <div
                v-if="evidenceRow?.evidence"
                class="flex flex-col gap-3"
                data-test="evidence-panel"
            >
                <EmptyState
                    v-if="evidenceRow.evidence.files.length === 0"
                    title="No files yet."
                    description="Add a photo or PDF of the MC."
                />
                <ul
                    v-else
                    class="grid grid-cols-2 gap-2"
                    data-test="evidence-grid"
                >
                    <li
                        v-for="f in evidenceRow.evidence.files"
                        :key="f.publicId"
                        class="flex min-w-0 flex-col gap-2 rounded-[18px] bg-muted/50 p-2"
                    >
                        <a
                            v-if="f.kind !== 'pdf'"
                            :href="f.url"
                            target="_blank"
                            rel="noopener"
                            class="block rounded-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :aria-label="`Open ${f.label} full size`"
                        >
                            <div
                                class="overflow-hidden rounded-lg border bg-muted p-2"
                            >
                                <img
                                    :src="f.url"
                                    :alt="
                                        photoAlt(f, evidenceRow.evidence.files)
                                    "
                                    class="mx-auto block h-28 w-full object-cover"
                                    loading="lazy"
                                />
                            </div>
                        </a>
                        <a
                            v-else
                            :href="f.url"
                            class="flex h-[8.5rem] flex-col items-center justify-center gap-1 rounded-lg bg-muted text-sm font-medium text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <FileText
                                class="size-7 text-muted-foreground"
                                aria-hidden="true"
                            />
                            Download PDF<span class="sr-only">
                                {{ f.label }}</span
                            >
                        </a>
                        <div class="flex flex-col gap-0.5 px-1">
                            <p class="truncate text-[13px] font-medium">
                                {{ f.label }} · {{ f.size }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Added by {{ f.addedBy }} on {{ f.addedOn
                                }}<template v-if="f.onBehalf">
                                    (paper copy scanned by HR)</template
                                >
                            </p>
                            <Button
                                v-if="f.canRemove"
                                variant="ghost"
                                size="sm"
                                class="-ml-2 min-h-11 w-fit px-2 text-destructive sm:min-h-8"
                                :aria-label="`Remove ${f.label}`"
                                @click="openRemoval(f)"
                                >Remove</Button
                            >
                        </div>
                    </li>
                </ul>
                <template v-if="evidenceRow.evidence.canAdd">
                    <input
                        ref="evidenceFileInput"
                        type="file"
                        class="sr-only"
                        accept="image/jpeg,image/png,application/pdf"
                        tabindex="-1"
                        aria-hidden="true"
                        @change="uploadEvidence"
                    />
                    <p id="evidence-help" class="text-xs text-muted-foreground">
                        JPG, PNG or PDF, up to 5 MB. Tap a photo to see it full
                        size.
                    </p>
                    <InputError :message="evidence.error" />
                </template>
                <p
                    v-if="evidenceRow.evidence.retentionDays"
                    class="text-xs text-muted-foreground"
                >
                    Files are kept for
                    {{ evidenceRow.evidence.retentionDays }} days after the
                    leave.
                </p>
            </div>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="evidence.open = false"
                    >Close</Button
                >
                <Button
                    v-if="evidenceRow?.evidence?.canAdd"
                    type="button"
                    aria-describedby="evidence-help"
                    :disabled="evidence.uploading"
                    @click="evidenceFileInput?.click()"
                    >{{
                        evidence.uploading ? 'Uploading…' : 'Add a photo or PDF'
                    }}</Button
                >
            </template>
        </HrFormDialog>

        <OperationalConfirmDialog
            :key="`removal-${request.id}`"
            v-model:open="removal.open"
            title="Remove this file?"
            description="The file is deleted. A record that it was added and removed stays."
            :hero="{
                label: 'File',
                value: removal.file?.label,
                detail: removal.file
                    ? `Added by ${removal.file.addedBy} on ${removal.file.addedOn}`
                    : '',
            }"
            confirm-label="Remove file"
            processing-label="Removing…"
            :processing="removal.processing"
            :error="removal.error"
            destructive
            @confirm="confirmRemoval"
        >
            <template #icon>
                <Trash2 class="size-5" />
            </template>
            <div v-if="removalNeedsReason" class="grid gap-2">
                <Label for="removal-reason">Reason *</Label>
                <OperationalSelect
                    id="removal-reason"
                    v-model="removal.reason"
                    :options="removalReasons"
                    label="Reason"
                    placeholder="Choose a reason"
                />
            </div>
        </OperationalConfirmDialog>

        <!-- Opening balance or adjustment: confirm or reject -->
        <OperationalConfirmDialog
            :open="checking !== null"
            title="Check this entry"
            description="Confirm to count it in the balance, or reject it."
            :hero="{
                label: checking
                    ? `${checking.type} ${checking.year} · ${checking.kind === 'opening' ? 'Opening balance' : checking.reason}`
                    : '',
                value: `${checking?.days} days`,
                detail: dots(
                    checking?.person,
                    checking && `Entered by ${checking.enteredBy}`,
                    checking?.note,
                ),
            }"
            confirm-label="Confirm"
            secondary-label="Reject"
            secondary-variant="destructive"
            :processing="checkState.busy"
            :processing-action="checkState.action"
            :error="checkState.error"
            @update:open="
                (v: boolean) => {
                    if (!v) {
                        checking = null;
                        checkState.error = '';
                    }
                }
            "
            @confirm="check('confirm')"
            @secondary="check('reject')"
        />

        <!-- Leave type -->
        <HrFormDialog
            v-model:open="typeOpen"
            :title="
                typeForm.leave_type_id ? 'Edit leave type' : 'Add leave type'
            "
            description="A type in use keeps its balance and half-day settings."
            :hero="{
                label: typeForm.code || 'Leave type',
                value: typeForm.name || 'New leave type',
                detail: dots(...typeChips),
            }"
            data-test="type-sheet"
        >
            <form
                id="type-form"
                class="flex flex-col gap-3"
                @submit.prevent="saveType"
            >
                <section
                    class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <div class="grid grid-cols-[7rem_minmax(0,1fr)] gap-3">
                        <div class="grid gap-1.5">
                            <Label for="type-code">Code *</Label>
                            <Input
                                id="type-code"
                                v-model="typeForm.code"
                                maxlength="20"
                                class="h-11 uppercase sm:h-9"
                                :disabled="!!typeForm.leave_type_id"
                                aria-describedby="type-code-help"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="type-name">Name *</Label>
                            <Input
                                id="type-name"
                                v-model="typeForm.name"
                                maxlength="60"
                                class="h-11 sm:h-9"
                            />
                        </div>
                    </div>
                    <p
                        id="type-code-help"
                        class="text-xs text-muted-foreground"
                    >
                        For example AL. It cannot change later.
                    </p>
                    <InputError :message="typeForm.errors.code" />
                    <InputError :message="typeForm.errors.name" />
                </section>

                <section
                    class="flex flex-col rounded-[18px] bg-muted/50 px-4 py-1.5"
                    aria-label="Rules"
                    data-test="type-rules"
                >
                    <div
                        v-for="f in flags"
                        :key="f.key"
                        class="flex min-h-11 items-center justify-between gap-3 py-1"
                    >
                        <span class="flex min-w-0 flex-col">
                            <Label :for="`type-${f.key}`">{{ f.label }}</Label>
                            <span
                                v-if="f.key === 'allow_negative'"
                                class="text-xs text-muted-foreground"
                                >Only when it counts against a balance.</span
                            >
                        </span>
                        <Switch
                            :id="`type-${f.key}`"
                            :model-value="flagValue(f.key)"
                            :disabled="
                                f.key === 'allow_negative' &&
                                !typeForm.uses_balance
                            "
                            hide-word
                            @update:model-value="
                                (v) => setFlag(f.key, v === true)
                            "
                        />
                    </div>
                    <InputError :message="typeForm.errors.uses_balance" />
                    <div data-test="type-evidence" class="flex flex-col">
                        <div
                            class="flex min-h-11 items-center justify-between gap-3 py-1"
                        >
                            <Label for="type-accepts-files"
                                >Accept evidence files</Label
                            >
                            <Switch
                                id="type-accepts-files"
                                :model-value="typeForm.accepts_evidence_files"
                                hide-word
                                @update:model-value="
                                    (v) =>
                                        (typeForm.accepts_evidence_files =
                                            v === true)
                                "
                            />
                        </div>
                        <div
                            v-if="typeForm.accepts_evidence_files"
                            class="grid gap-1.5 pt-1 pb-2"
                        >
                            <Label for="type-retention"
                                >Keep files for (days after the leave ends)
                                *</Label
                            >
                            <Input
                                id="type-retention"
                                v-model="typeForm.evidence_retention_days"
                                inputmode="numeric"
                                class="h-11 w-32 sm:h-9"
                                aria-describedby="type-retention-help"
                            />
                            <!-- prettier-ignore -->
                            <p
                                    id="type-retention-help"
                                    class="text-xs text-muted-foreground"
                                >
                                    Files are deleted after this. Requests and their
                                    history stay. At most 2,555 days (7 years). When
                                    you lower the days, files already older than
                                    that are deleted the next night.
                                </p>
                            <!-- prettier-ignore -->
                            <p
                                    v-if="savedRetentionDays > MAX_EVIDENCE_DAYS"
                                    class="text-xs text-muted-foreground"
                                    data-test="type-retention-over-cap"
                                >
                                    This type was saved with
                                    {{ savedRetentionDays.toLocaleString('en-MY') }}
                                    days. Leave records are deleted 7 years after
                                    their leave year, and the files go with them, so
                                    the 7 years win. Enter 2,555 or fewer to save a
                                    change.
                                </p>
                            <InputError
                                :message="
                                    typeForm.errors.evidence_retention_days
                                "
                            />
                        </div>
                    </div>
                </section>

                <section
                    v-if="typeForm.uses_balance"
                    class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <div class="grid grid-cols-2 items-start gap-3">
                        <div class="grid gap-1.5">
                            <Label for="type-carry"
                                >Carry forward up to (days)</Label
                            >
                            <Input
                                id="type-carry"
                                v-model="typeForm.carry_max_days"
                                inputmode="decimal"
                                class="h-11 sm:h-9"
                                aria-describedby="type-carry-help"
                            />
                        </div>
                        <div
                            v-if="typeForm.carry_max_days"
                            class="grid gap-1.5"
                        >
                            <Label for="type-expiry"
                                >Carried days expire on (MM-DD)</Label
                            >
                            <Input
                                id="type-expiry"
                                v-model="typeForm.carry_expires_on"
                                placeholder="03-31"
                                maxlength="5"
                                class="h-11 sm:h-9"
                            />
                        </div>
                    </div>
                    <p
                        id="type-carry-help"
                        class="text-xs text-muted-foreground"
                    >
                        Leave empty for no carry-forward.
                    </p>
                    <InputError :message="typeForm.errors.carry_max_days" />
                    <InputError :message="typeForm.errors.carry_expires_on" />
                </section>
            </form>
            <template v-if="editingType" #more>
                <button
                    type="button"
                    :class="editingType.isActive ? HR_LINK.red : HR_LINK.blue"
                    @click="
                        archiveType(editingType);
                        typeOpen = false;
                    "
                >
                    {{
                        editingType.isActive
                            ? 'Archive this leave type'
                            : 'Restore this leave type'
                    }}
                </button>
            </template>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="typeOpen = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="type-form"
                    :disabled="typeForm.processing"
                    >Save leave type</Button
                >
            </template></HrFormDialog
        >

        <OperationalConfirmDialog
            :key="`action-${request.id}`"
            v-model:open="action.open"
            :title="actionText.title"
            :description="actionText.description"
            :hero="{
                label: 'Leave request',
                value:
                    action.row &&
                    `${action.row.days} ${dayWord(action.row.days)}`,
                detail: actionDetail,
            }"
            :confirm-label="actionText.confirm"
            :processing-label="actionText.busy"
            :processing="action.processing"
            :destructive="action.kind !== 'approve'"
            :error="action.error"
            @confirm="confirmAction"
        >
            <template #icon>
                <CalendarCheck
                    v-if="action.kind === 'approve'"
                    class="size-5"
                />
                <CalendarX v-else class="size-5" />
            </template>
            <p
                v-if="actionPayrollLine"
                class="text-sm"
                data-test="leave-locked-month"
            >
                {{ actionPayrollLine }}
            </p>
            <div
                v-if="action.kind === 'approve' && action.evidenceNeeded"
                class="flex min-h-11 items-center gap-2"
            >
                <Checkbox
                    id="evidence-seen"
                    :model-value="action.evidenceSeen"
                    @update:model-value="
                        (v) => (action.evidenceSeen = v === true)
                    "
                />
                <Label for="evidence-seen">Evidence seen</Label>
            </div>
            <div
                v-if="
                    action.kind === 'reject' || action.kind === 'manager-cancel'
                "
                class="grid gap-2"
            >
                <Label for="action-reason">Reason *</Label>
                <OperationalSelect
                    id="action-reason"
                    v-model="action.reason"
                    :options="
                        action.kind === 'reject'
                            ? leave.rejectReasons
                            : leave.cancelReasons
                    "
                    label="Reason"
                    placeholder="Choose a reason"
                />
            </div>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            v-model:open="yearAction.open"
            :title="yearText.title"
            :description="yearText.description"
            :hero="{
                label: 'Leave year',
                value:
                    yearText.confirm === 'Carry forward'
                        ? `${leave.year} to ${leave.year + 1}`
                        : String(leave.year),
                detail: yearText.detail,
            }"
            :confirm-label="yearText.confirm"
            processing-label="Working…"
            :processing="yearAction.processing"
            :error="yearAction.error"
            @confirm="confirmYear"
        >
            <template #icon>
                <CalendarCheck class="size-5" />
            </template>
            <div
                v-if="
                    yearAction.kind === 'defaults' &&
                    leave.settings &&
                    (leave.settings.defaults.typesToAdd.length > 0 ||
                        leave.settings.defaults.rows > 0)
                "
                class="grid gap-2 text-sm"
                data-test="defaults-details"
            >
                <ul class="list-disc pl-5">
                    <li>
                        Annual leave 8, 12 or 16 days and sick leave 14, 18 or
                        22 days a year, by service under 2 years, 2 to 5 years,
                        and 5 years or more at 1 January.
                    </li>
                    <li>
                        Hospitalisation leave: 60 days a year including sick
                        leave, so 60 less the sick days in force.
                    </li>
                    <li>
                        Maternity leave (98 days a confinement) and paternity
                        leave (7 days a birth): paid, no yearly balance; the
                        approver checks the days.
                    </li>
                    <li>
                        Annual leave by completed months for someone who leaves
                        during the year (Employment Act section 60E(1A)) and, as
                        KPJaya's default, for someone who joins during it. It
                        uses the dates in the staff file when you press; press
                        again after a join or a leave to update them. Sick leave
                        is not pro-rated.
                    </li>
                    <li>No carry-forward.</li>
                </ul>
                <p class="text-muted-foreground">
                    Check that the clinic does not already have these types
                    under other codes.
                </p>
                <p class="text-muted-foreground">
                    {{
                        plural(leave.settings.defaults.base, 'person', 'people')
                    }}
                    under 2 years ·
                    {{ leave.settings.defaults.middle }} with 2 to 5 years ·
                    {{ leave.settings.defaults.long }} with 5 years or more.
                    <template v-if="leave.settings.defaults.prorated > 0"
                        >{{ ' '
                        }}{{
                            plural(
                                leave.settings.defaults.prorated,
                                'person joins or leaves',
                                'people join or leave',
                            )
                        }}
                        during {{ leave.year }}, so their annual leave is
                        pro-rated.</template
                    >
                </p>
                <p
                    v-if="
                        leave.settings.defaults.noRecord > 0 ||
                        leave.settings.defaults.crossing > 0
                    "
                    class="text-muted-foreground"
                >
                    Check by hand:
                    <template v-if="leave.settings.defaults.noRecord > 0"
                        >{{
                            plural(
                                leave.settings.defaults.noRecord,
                                'person has',
                                'people have',
                            )
                        }}
                        no employment start date in their staff file, so they
                        get the first tier.</template
                    >
                    <template v-if="leave.settings.defaults.crossing > 0"
                        >{{ ' '
                        }}{{
                            plural(
                                leave.settings.defaults.crossing,
                                'person reaches',
                                'people reach',
                            )
                        }}
                        2 or 5 years during {{ leave.year }}; add a person
                        entitlement if needed.</template
                    >
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ leave.settings.defaults.label }}
                </p>
            </div>
        </OperationalConfirmDialog>
    </div>
</template>
