<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    CalendarCheck,
    CalendarX,
    Check,
    ChevronLeft,
    ChevronRight,
    FileText,
    Trash2,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import PolicyTick from '@/components/hr/policies/PolicyTick.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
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
import { dots, hrDate, HR_LINK, HR_NOTE, HR_ROW } from '@/lib/hr-ui';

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

// Clean Look: the Approvals tab is a list with one request open beside it. Selection is browser-only; Approve and Reject
// use the same dialogs and routes as before. After a decision the list shrinks and the first request opens.
const selectedPendingId = ref<string | null>(null);
const selectedPending = computed(() => {
    const rows = props.leave.approvals?.pending ?? [];

    return (
        rows.find((r) => r.publicId === selectedPendingId.value) ??
        rows[0] ??
        null
    );
});
// Page 78 layout C (owner, 8 Dec 2026): the blue hero's classes live here because hr-2 allows tokens only in the template.
const HERO =
    'relative flex flex-col gap-5 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:items-center lg:gap-6 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const HERO_GLOW =
    'pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]';
const HERO_TILE =
    'relative flex min-w-36 flex-1 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3 lg:flex-none';
const HERO_BTN =
    'min-h-11 bg-white text-[#0062cc] hover:bg-white/90 sm:min-h-9';
const HERO_TRACK =
    'mt-3 h-2.5 w-full max-w-md overflow-hidden rounded-full bg-white/20';
const HERO_FILL = 'block h-full rounded-full bg-white';
const BAR_TONES = [
    'bg-success',
    'bg-[#af52de] dark:bg-[#bf5af2]',
    'bg-primary',
];
const LEAVE_CELL: Record<'full' | 'half', string> = {
    full: 'bg-primary text-primary-foreground',
    half: 'bg-primary/25 text-primary dark:bg-primary/35 dark:text-primary-foreground',
};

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
const leftPercent = (b: Balance) => {
    const entitled = Number(b.entitled);

    return entitled > 0
        ? Math.min(100, Math.max(0, (Number(b.left) / entitled) * 100))
        : 0;
};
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

const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase() ?? '')
        .join('');

const {
    errors,
    tabs,
    statusTone,
    visit,
    branchOptions,
    yearOptions,
    tabStrip,
    selectLeaveTab,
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
const applyTile = computed(() => {
    const s = applyForm.start_date
        ? new Date(`${applyForm.start_date}T00:00:00`)
        : null;
    const e = applyForm.end_date
        ? new Date(`${applyForm.end_date}T00:00:00`)
        : null;

    if (!s || Number.isNaN(s.getTime())) {
        return null;
    }

    const month = (d: Date) =>
        d.toLocaleDateString('en-GB', { month: 'short' });

    if (!e || Number.isNaN(e.getTime()) || e <= s) {
        return {
            day: String(s.getDate()),
            sub: s.toLocaleDateString('en-GB', { weekday: 'short' }),
        };
    }

    return month(s) === month(e)
        ? { day: `${s.getDate()}–${e.getDate()}`, sub: month(s) }
        : {
              day: `${s.getDate()} ${month(s)}`,
              sub: `to ${e.getDate()} ${month(e)}`,
          };
});
const applyLine = computed(() =>
    [
        chosenType.value?.name ?? 'Choose a leave type',
        applyForm.start_date && applyForm.end_date
            ? applyForm.start_date === applyForm.end_date
                ? new Date(
                      `${applyForm.start_date}T00:00:00`,
                  ).toLocaleDateString('en-GB', {
                      weekday: 'short',
                      day: 'numeric',
                      month: 'short',
                  })
                : `${new Date(`${applyForm.start_date}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric' })} to ${new Date(`${applyForm.end_date}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' })}`
            : '',
    ]
        .filter(Boolean)
        .join(' · '),
);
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
        class="flex flex-wrap items-end gap-x-4 gap-y-3 px-4 pt-4 text-[14px] leading-[1.45] md:px-5"
        data-test="hr-leave"
    >
        <div class="min-w-0 space-y-1">
            <p class="text-[12.5px] font-medium text-muted-foreground">
                Human Capital
            </p>
            <div class="flex flex-wrap items-center gap-2">
                <h1
                    class="text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
                >
                    Leave
                </h1>
                <HrHubTabs hub="time" current="leave" />
            </div>
            <p class="text-[13px] text-muted-foreground">
                Apply for leave and see your balance. Someone else approves each
                request.
            </p>
        </div>
        <!-- DD-30 pattern (#296): the strip is found by its tablist role; the pills wrap, so nothing scrolls sideways. -->
        <div v-if="tabs.length > 1" ref="tabStrip" class="min-w-0 lg:ml-auto">
            <div
                role="tablist"
                aria-label="Leave sections"
                class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
            >
                <SlidingPill remember="hr-leave-tabs" />
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    type="button"
                    role="tab"
                    :aria-selected="leave.tab === t.value"
                    :class="[
                        'inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8',
                        leave.tab === t.value
                            ? 'font-semibold text-foreground'
                            : '',
                    ]"
                    @click="selectLeaveTab(t.value)"
                >
                    {{ t.label
                    }}<span
                        v-if="t.count !== null"
                        class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                        ><span class="sr-only">, </span>{{ t.count
                        }}<span class="sr-only"> waiting</span></span
                    >
                </button>
            </div>
        </div>
    </header>

    <ErrorState v-if="errors.leave" class="mx-5 mt-3" :message="errors.leave" />

    <!-- Approvals -->
    <div
        v-if="leave.tab === 'approvals' && leave.approvals"
        class="grid grid-cols-[minmax(0,1fr)] items-start gap-4 px-5 pt-4 pb-5 xl:grid-cols-[290px_minmax(0,1fr)_330px]"
        data-test="approvals-workspace"
    >
        <section
            :class="HERO"
            class="xl:col-span-3"
            aria-labelledby="approvals-hero-title"
            data-test="approvals-hero"
        >
            <span aria-hidden="true" :class="HERO_GLOW"></span>
            <div class="relative min-w-0 flex-1">
                <p class="text-[13px] opacity-85">Leave to decide</p>
                <h2
                    id="approvals-hero-title"
                    class="mt-1 text-[30px] leading-tight font-bold tracking-[-0.03em] lg:text-[38px]"
                >
                    <template v-if="leave.approvals.pending.length === 0"
                        >Nothing waiting</template
                    ><template v-else
                        >{{ leave.approvals.pending.length }}
                        {{
                            leave.approvals.pending.length === 1
                                ? 'request'
                                : 'requests'
                        }}
                        waiting</template
                    >
                </h2>
                <p
                    v-if="leave.approvals.pending[0]"
                    class="mt-1 text-[13px] opacity-90"
                >
                    Next: {{ leave.approvals.pending[0].person }} ·
                    {{ leave.approvals.pending[0].type }} ·
                    {{ leave.approvals.pending[0].dates }}
                </p>
            </div>
            <div class="relative flex flex-wrap gap-2.5">
                <div :class="HERO_TILE">
                    <span class="text-[12px] opacity-85">Decided this week</span
                    ><span class="text-[24px] font-bold tabular-nums">{{
                        leave.approvals.decided.length
                    }}</span>
                </div>
                <div :class="HERO_TILE">
                    <span class="text-[12px] opacity-85">Approved leave</span
                    ><span class="text-[24px] font-bold tabular-nums">{{
                        leave.approvals.approved.length
                    }}</span>
                </div>
            </div>
        </section>
        <aside
            aria-labelledby="approvals-title"
            class="flex flex-col gap-1 rounded-[26px] bg-card px-3 py-[18px] shadow-card ring-1 ring-foreground/[0.04] max-xl:order-1"
        >
            <div class="flex items-center justify-between px-2 pb-1.5">
                <h2
                    id="approvals-title"
                    class="text-[17px] font-semibold tracking-[-0.01em]"
                >
                    Waiting for your approval
                </h2>
                <span
                    class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                    >{{ leave.approvals.pending.length }}</span
                >
            </div>
            <EmptyState
                v-if="leave.approvals.pending.length === 0"
                title="Nothing waiting for you."
                description="Requests you can decide appear here. Your own requests go to someone else."
            />
            <ul
                v-else
                class="flex flex-col gap-0.5"
                data-test="pending-list"
                aria-label="Requests waiting for you"
            >
                <li v-for="r in leave.approvals.pending" :key="r.publicId">
                    <button
                        type="button"
                        class="flex min-h-14 w-full items-center gap-2.5 rounded-[14px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            selectedPending?.publicId === r.publicId
                                ? 'row-chosen'
                                : 'hover:bg-accent'
                        "
                        :aria-pressed="selectedPending?.publicId === r.publicId"
                        @click="selectedPendingId = r.publicId"
                    >
                        <span
                            aria-hidden="true"
                            class="flex size-9 flex-none items-center justify-center rounded-full bg-warning-wash text-[12px] font-semibold text-warning"
                            >{{ initials(r.person) }}</span
                        >
                        <span class="flex min-w-0 flex-1 flex-col"
                            ><span
                                :class="
                                    selectedPending?.publicId === r.publicId
                                        ? 'font-semibold'
                                        : 'font-medium'
                                "
                                >{{ r.person }}</span
                            ><span
                                class="text-xs text-muted-foreground tabular-nums"
                                >{{ r.dates }} · {{ r.days }}
                                {{ r.days === '1' ? 'day' : 'days' }}</span
                            ></span
                        >
                        <span
                            v-if="r.warnings.length > 0"
                            class="flex-none rounded-full bg-warning-wash px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap text-warning"
                            >Check</span
                        >
                    </button>
                </li>
            </ul>
            <span class="px-2 pt-3.5 pb-1 text-[14px] font-semibold"
                >Decided this week</span
            >
            <p
                v-if="leave.approvals.decided.length === 0"
                class="px-2 text-[13px] text-muted-foreground"
                data-test="decided-empty"
            >
                Nothing was decided in the last 7 days.
            </p>
            <ul v-else class="flex flex-col" data-test="decided-list">
                <li
                    v-for="r in leave.approvals.decided"
                    :key="r.publicId"
                    class="flex flex-col gap-1 border-b border-background px-2 py-2 text-[13px]"
                >
                    <span class="min-w-0"
                        ><span class="font-medium">{{ r.person }}</span> ·
                        {{ r.type }} · {{ r.dates }} · {{ r.days }}
                        {{ r.days === '1' ? 'day' : 'days' }}</span
                    >
                    <span class="flex flex-wrap items-center gap-2"
                        ><span
                            class="flex-none rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap"
                            :class="
                                r.status === 'approved'
                                    ? 'bg-success-wash text-success'
                                    : 'bg-background text-muted-foreground'
                            "
                            >{{ r.statusLabel }}</span
                        ><span class="text-xs text-muted-foreground"
                            >Decided {{ r.decidedOn }}</span
                        ></span
                    >
                </li>
            </ul>
        </aside>

        <main class="flex min-w-0 flex-col gap-3.5 max-xl:order-3">
            <section
                aria-labelledby="approved-title"
                class="flex flex-col gap-0.5 rounded-[26px] bg-card px-3.5 pt-[18px] pb-3 shadow-card ring-1 ring-foreground/[0.04]"
            >
                <div class="mx-1 mb-2 flex flex-wrap items-baseline gap-2.5">
                    <h2
                        id="approved-title"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Approved leave
                    </h2>
                    <span class="text-[12.5px] text-muted-foreground"
                        >last 30 days and ahead</span
                    >
                </div>
                <p
                    v-if="leave.approvals.approved.length === 0"
                    class="px-1.5 py-2 text-sm text-muted-foreground"
                >
                    No approved leave in the last 30 days or ahead.
                </p>
                <ul v-else class="flex flex-col">
                    <li
                        v-for="r in leave.approvals.approved"
                        :key="r.publicId"
                        class="flex min-h-11 flex-wrap items-center justify-between gap-2 border-b border-background px-1.5 py-2 text-sm"
                    >
                        <span class="min-w-0"
                            ><span class="font-medium">{{ r.person }}</span> ·
                            {{ r.type }} · {{ r.dates }} · {{ r.days }}
                            {{ r.days === '1' ? 'day' : 'days' }}</span
                        >
                        <span class="flex flex-wrap items-center gap-2">
                            <button
                                v-if="r.evidence"
                                type="button"
                                class="inline-flex min-h-11 cursor-pointer items-center rounded-full bg-[#f4f4f6] px-3.5 text-[12.5px] font-semibold sm:min-h-9 dark:bg-muted"
                                @click="openEvidence(r)"
                            >
                                Evidence ({{ r.evidence.files.length }})<span
                                    class="sr-only"
                                >
                                    for {{ r.person }}, {{ r.type }},
                                    {{ r.dates }}</span
                                >
                            </button>
                            <button
                                type="button"
                                class="inline-flex min-h-11 cursor-pointer items-center rounded-full bg-[#f4f4f6] px-3.5 text-[12.5px] font-semibold sm:min-h-9 dark:bg-muted"
                                @click="openAction('manager-cancel', r)"
                            >
                                Cancel approved leave
                            </button>
                        </span>
                    </li>
                </ul>
            </section>
        </main>

        <aside class="flex min-w-0 flex-col gap-3.5 max-xl:order-2">
            <section
                v-if="selectedPending"
                :key="selectedPending.publicId"
                class="flex flex-col gap-3 rounded-[26px] bg-card p-[18px] shadow-card ring-1 ring-foreground/[0.04]"
                aria-labelledby="h-sel"
                data-test="pending-detail"
            >
                <div class="flex items-center gap-3">
                    <span
                        aria-hidden="true"
                        class="flex size-11 flex-none items-center justify-center rounded-full bg-warning-wash font-semibold text-warning"
                        >{{ initials(selectedPending.person) }}</span
                    >
                    <span class="min-w-0"
                        ><h2 id="h-sel" class="text-[17px] font-semibold">
                            {{ selectedPending.person }}
                        </h2>
                        <span class="text-[12.5px] text-muted-foreground">{{
                            selectedPending.role
                        }}</span></span
                    >
                </div>
                <div
                    class="flex min-h-10 items-center justify-between gap-3 border-b border-[#f1f1f4]"
                >
                    <span class="text-muted-foreground">Type</span
                    ><span class="text-right font-medium">{{
                        selectedPending.type
                    }}</span>
                </div>
                <div
                    class="flex min-h-10 items-center justify-between gap-3 border-b border-[#f1f1f4]"
                >
                    <span class="text-muted-foreground">Dates</span
                    ><span class="text-right font-medium tabular-nums"
                        >{{ selectedPending.dates }} ·
                        {{ selectedPending.days }}
                        {{
                            selectedPending.days === '1' ? 'day' : 'days'
                        }}</span
                    >
                </div>
                <div class="flex gap-2">
                    <div
                        class="flex-1 rounded-[14px] bg-[#f8f8fa] px-3 py-2.5 dark:bg-muted/60"
                    >
                        <div class="text-xs text-muted-foreground">
                            Balance now
                        </div>
                        <div class="text-[20px] font-semibold tabular-nums">
                            {{ selectedPending.balanceNow ?? '—' }}
                        </div>
                    </div>
                    <div
                        class="flex-1 rounded-[14px] bg-primary/[0.08] px-3 py-2.5 dark:bg-primary/20"
                    >
                        <div class="text-xs text-muted-foreground">
                            Left after this
                        </div>
                        <div
                            class="text-[20px] font-semibold text-primary tabular-nums dark:text-foreground"
                        >
                            {{ selectedPending.leftAfter ?? '—' }}
                        </div>
                    </div>
                </div>
                <p
                    v-if="selectedPending.reason"
                    class="text-xs break-words text-muted-foreground"
                >
                    Reason: {{ selectedPending.reason }}
                </p>
                <p
                    v-if="selectedPending.evidenceReference"
                    class="text-xs break-words text-muted-foreground"
                >
                    Evidence reference:
                    {{ selectedPending.evidenceReference }}
                </p>
                <p
                    v-if="selectedPending.evidence"
                    class="flex flex-wrap items-center gap-2 text-sm"
                    data-test="evidence-line"
                >
                    <span class="text-muted-foreground"
                        >Evidence:
                        {{
                            fileCountText(selectedPending.evidence.files)
                        }}</span
                    >
                    <button
                        v-if="selectedPending.evidence.files.length > 0"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center rounded-full bg-[#f4f4f6] px-3.5 text-[12.5px] font-semibold sm:min-h-9 dark:bg-muted"
                        @click="openEvidence(selectedPending)"
                    >
                        View<span class="sr-only">
                            files for {{ selectedPending.type }},
                            {{ selectedPending.dates }}</span
                        >
                    </button>
                    <button
                        v-if="selectedPending.evidence.canAdd"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center rounded-full bg-[#f4f4f6] px-3.5 text-[12.5px] font-semibold sm:min-h-9 dark:bg-muted"
                        @click="openEvidence(selectedPending)"
                    >
                        Add file<span class="sr-only">
                            to {{ selectedPending.type }},
                            {{ selectedPending.dates }}</span
                        >
                    </button>
                </p>
                <ul
                    v-if="selectedPending.warnings.length > 0"
                    class="flex flex-col gap-1"
                >
                    <li
                        v-for="w in selectedPending.warnings"
                        :key="w"
                        class="border-l-4 border-l-warning pl-2 text-xs"
                    >
                        {{ w }}
                    </li>
                </ul>
                <div class="text-xs text-muted-foreground">
                    Nobody decides their own leave. An HR Manager's leave goes
                    to the Director.
                </div>
                <div class="flex gap-2">
                    <button
                        type="button"
                        class="min-h-11 flex-1 cursor-pointer rounded-full bg-[#f4f4f6] font-medium dark:bg-muted"
                        @click="openAction('reject', selectedPending)"
                    >
                        Reject…
                    </button>
                    <button
                        type="button"
                        class="min-h-11 flex-[2] cursor-pointer rounded-full bg-primary font-semibold text-primary-foreground hover:bg-primary/90"
                        @click="openAction('approve', selectedPending)"
                    >
                        Approve
                    </button>
                </div>
            </section>
            <section
                v-if="selectedPending"
                class="flex flex-col gap-1.5 rounded-[26px] bg-card px-[18px] py-4 shadow-card ring-1 ring-foreground/[0.04]"
                data-test="roster-on"
            >
                <h2 class="text-[15px] font-semibold">
                    Roster on those days<template
                        v-if="selectedPending.rosterBranch"
                    >
                        at {{ selectedPending.rosterBranch }}</template
                    >
                </h2>
                <ul
                    v-if="selectedPending.rosterOn.length"
                    class="rounded-xl bg-warning-wash px-2.5 py-2 text-[12.5px] text-warning tabular-nums"
                >
                    <li v-for="d in selectedPending.rosterOn" :key="d.date">
                        {{ d.label }}: {{ d.rostered }}
                        {{
                            d.rostered === 1
                                ? 'other rostered'
                                : 'others rostered'
                        }}, {{ d.onLeave }} on leave
                    </li>
                </ul>
                <p v-else class="text-[12.5px] text-muted-foreground">—</p>
            </section>
        </aside>
    </div>

    <div class="flex w-full flex-col gap-4 px-4 py-4 md:px-5">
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
                <div :class="HERO" data-test="leave-hero">
                    <span aria-hidden="true" :class="HERO_GLOW"></span>
                    <div class="relative min-w-0 flex-1">
                        <h3 class="text-[13px] font-normal opacity-85">
                            <template v-if="heroBalance"
                                >Your {{ heroBalance.name.toLowerCase() }} for
                                {{ leave.today.slice(0, 4) }}</template
                            ><template v-else
                                >Balance for
                                {{ leave.today.slice(0, 4) }}</template
                            >
                        </h3>
                        <p
                            class="mt-1 text-[30px] leading-tight font-bold tracking-[-0.03em] tabular-nums lg:text-[40px]"
                        >
                            <template v-if="heroBalance"
                                >{{ heroBalance.left }}
                                {{ dayWord(heroBalance.left) }} left</template
                            ><template v-else>No counted leave</template>
                        </p>
                        <div
                            v-if="heroBalance"
                            :class="HERO_TRACK"
                            role="img"
                            :aria-label="`${heroBalance.left} of ${heroBalance.entitled} days left`"
                        >
                            <i
                                :class="HERO_FILL"
                                :style="{
                                    width: `${leftPercent(heroBalance)}%`,
                                }"
                            ></i>
                        </div>
                        <p
                            v-if="heroBalance"
                            class="mt-2 text-[13px] tabular-nums opacity-90"
                        >
                            of {{ heroBalance.entitled }} · taken
                            {{ heroBalance.taken }} · booked
                            {{ heroBalance.booked }}
                        </p>
                        <Button
                            :class="HERO_BTN"
                            class="mt-4"
                            data-test="apply-leave"
                            @click="openApply"
                            >Apply for leave</Button
                        >
                    </div>
                    <div class="relative flex flex-wrap gap-2.5">
                        <div :class="HERO_TILE">
                            <span class="text-[12px] opacity-85">Waiting</span
                            ><span class="text-[24px] font-bold tabular-nums">{{
                                myWaiting
                            }}</span>
                        </div>
                        <div :class="HERO_TILE">
                            <span class="text-[12px] opacity-85"
                                >Next leave</span
                            ><span class="text-[17px] font-bold">{{
                                nextLeave ? nextLeave.dates : 'None booked'
                            }}</span>
                        </div>
                    </div>
                </div>
                <ul
                    v-if="otherBalances.length > 0"
                    class="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-3"
                    data-test="balances"
                >
                    <li
                        v-for="(b, i) in otherBalances"
                        :key="b.typeId"
                        class="rounded-[22px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                    >
                        <div class="flex items-baseline gap-2">
                            <h4 class="min-w-0 flex-1 text-sm font-semibold">
                                {{ b.name }}
                            </h4>
                            <span
                                class="text-[20px] font-semibold tabular-nums"
                                >{{ b.left }}</span
                            ><span
                                class="text-[12.5px] text-muted-foreground tabular-nums"
                                >of {{ b.entitled }} left</span
                            >
                        </div>
                        <div
                            class="mt-2.5 h-2 overflow-hidden rounded-full bg-muted"
                            aria-hidden="true"
                        >
                            <i
                                class="block h-full rounded-full"
                                :class="BAR_TONES[i % BAR_TONES.length]"
                                :style="{ width: `${leftPercent(b)}%` }"
                            ></i>
                        </div>
                        <p
                            class="mt-2 text-[12.5px] text-muted-foreground tabular-nums"
                        >
                            Taken {{ b.taken }} · Booked {{ b.booked }}
                        </p>
                    </li>
                </ul>
                <p
                    v-if="leave.my.balances.some((x) => !x.counted)"
                    class="text-[12.5px] text-muted-foreground"
                    data-test="not-counted"
                >
                    <template
                        v-for="(b, i) in leave.my.balances.filter(
                            (x) => !x.counted,
                        )"
                        :key="b.typeId"
                        ><template v-if="i > 0"> · </template>{{ b.name }}: Not
                        counted</template
                    >
                </p>

                <h3 class="mt-1 text-[17px] font-semibold tracking-[-0.01em]">
                    My requests
                </h3>
                <EmptyState
                    v-if="leave.my.requests.length === 0"
                    title="No leave requests yet."
                    description="Apply for leave to see it here."
                />
                <template v-else>
                    <div
                        class="hidden rounded-[26px] bg-card p-2 shadow-card ring-1 ring-foreground/[0.04] lg:block"
                    >
                        <OperationalTable
                            label="My leave requests"
                            :columns="6"
                            min-width="760px"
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
                                    <td>{{ r.dates }}</td>
                                    <td>{{ r.type }}</td>
                                    <td class="tabular-nums">{{ r.days }}</td>
                                    <td>
                                        <StatusBadge
                                            :status="`leave_${r.status}`"
                                            :label="r.statusLabel"
                                            :tone="statusTone[r.status]"
                                        />
                                    </td>
                                    <td>
                                        <p
                                            v-if="r.evidence"
                                            class="flex flex-wrap items-center gap-2 text-sm"
                                            data-test="evidence-cell"
                                        >
                                            <span class="text-muted-foreground"
                                                >Evidence:
                                                {{
                                                    fileCountText(
                                                        r.evidence.files,
                                                    )
                                                }}</span
                                            >
                                            <Button
                                                v-if="
                                                    r.evidence.files.length > 0
                                                "
                                                size="sm"
                                                variant="outline"
                                                class="min-h-11 sm:min-h-8"
                                                @click="openEvidence(r)"
                                                >View<span class="sr-only">
                                                    files for {{ r.type }},
                                                    {{ r.dates }}</span
                                                ></Button
                                            >
                                            <Button
                                                v-if="r.evidence.canAdd"
                                                size="sm"
                                                variant="outline"
                                                class="min-h-11 sm:min-h-8"
                                                @click="openEvidence(r)"
                                                >Add file<span class="sr-only">
                                                    to {{ r.type }},
                                                    {{ r.dates }}</span
                                                ></Button
                                            >
                                        </p>
                                    </td>
                                    <td class="text-right">
                                        <Button
                                            v-if="r.canCancel"
                                            size="sm"
                                            variant="outline"
                                            @click="openAction('cancel', r)"
                                            >Cancel request</Button
                                        >
                                    </td>
                                </tr>
                            </template>
                        </OperationalTable>
                    </div>
                    <ul class="flex flex-col gap-3 lg:hidden">
                        <li
                            v-for="r in leave.my.requests"
                            :key="r.publicId"
                            class="flex flex-col gap-2 rounded-[22px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <p class="text-sm font-medium">{{ r.dates }}</p>
                                <StatusBadge
                                    :status="`leave_${r.status}`"
                                    :label="r.statusLabel"
                                    :tone="statusTone[r.status]"
                                />
                            </div>
                            <p class="text-sm text-muted-foreground">
                                {{ r.type }} · {{ r.days }}
                                {{ r.days === '1' ? 'day' : 'days' }}
                            </p>
                            <p
                                v-if="r.evidence"
                                class="flex flex-wrap items-center gap-2 text-sm"
                                data-test="evidence-line"
                            >
                                <span class="text-muted-foreground"
                                    >Evidence:
                                    {{ fileCountText(r.evidence.files) }}</span
                                >
                                <Button
                                    v-if="r.evidence.files.length > 0"
                                    size="sm"
                                    variant="outline"
                                    class="min-h-11 sm:min-h-8"
                                    @click="openEvidence(r)"
                                    >View<span class="sr-only">
                                        files for {{ r.type }},
                                        {{ r.dates }}</span
                                    ></Button
                                >
                                <Button
                                    v-if="r.evidence.canAdd"
                                    size="sm"
                                    variant="outline"
                                    class="min-h-11 sm:min-h-8"
                                    @click="openEvidence(r)"
                                    >Add file<span class="sr-only">
                                        to {{ r.type }}, {{ r.dates }}</span
                                    ></Button
                                >
                            </p>
                            <Button
                                v-if="r.canCancel"
                                variant="outline"
                                class="min-h-11 w-full sm:w-fit"
                                @click="openAction('cancel', r)"
                                >Cancel request</Button
                            >
                        </li>
                    </ul>
                </template>
            </template>
        </section>

        <!-- Team calendar -->
        <section
            v-if="leave.tab === 'calendar' && calendar"
            aria-labelledby="calendar-title"
            class="flex flex-col gap-3"
        >
            <h2 id="calendar-title" class="sr-only">Team calendar</h2>
            <div class="flex flex-wrap items-center gap-3">
                <div
                    v-if="branchPills"
                    class="relative inline-flex w-fit max-w-full flex-wrap rounded-full bg-muted p-[3px]"
                    role="group"
                    aria-label="Branch"
                    data-test="calendar-branch-pills"
                >
                    <SlidingPill remember="hr-leave-calendar-branch" />
                    <Button
                        v-for="b in leave.branches"
                        :key="b.id"
                        variant="ghost"
                        size="sm"
                        class="min-h-11 rounded-full sm:min-h-8"
                        :class="
                            b.id === leave.branchId
                                ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
                                : 'text-muted-foreground'
                        "
                        :aria-pressed="b.id === leave.branchId"
                        @click="visit({ branch: b.id, month: calendar?.month })"
                        >{{ b.name }}</Button
                    >
                </div>
                <div v-else class="grid w-full gap-1 sm:w-56">
                    <Label for="calendar-branch" class="sr-only">Branch</Label>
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
                <div class="flex items-center gap-1 lg:ml-auto">
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11 rounded-full text-primary sm:size-8"
                        aria-label="Previous month"
                        @click="visit({ month: calendar.previous })"
                        ><ChevronLeft class="size-4" aria-hidden="true"
                    /></Button>
                    <span
                        class="px-2 text-sm font-semibold whitespace-nowrap tabular-nums"
                        data-test="month-label"
                        >{{ calendar.monthLabel }}</span
                    >
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-11 rounded-full text-primary sm:size-8"
                        aria-label="Next month"
                        @click="visit({ month: calendar.next })"
                        ><ChevronRight class="size-4" aria-hidden="true"
                    /></Button>
                </div>
            </div>
            <p
                v-if="!calendar.workingDaysSet"
                class="text-sm text-muted-foreground"
            >
                Working days are not set up for this branch yet.
            </p>
            <div
                class="hidden rounded-[26px] bg-card p-3 shadow-card ring-1 ring-foreground/[0.04] lg:block"
            >
                <!-- Fixed layout: 28-31 narrow day columns share the width, so the month fits at 1366 with no sideways scroll (TABLE-RULE). -->
                <table
                    class="w-full table-fixed text-sm"
                    :aria-label="`Leave for ${branchName}, ${calendar.monthLabel}`"
                >
                    <thead>
                        <tr>
                            <th
                                scope="col"
                                class="w-48 py-1 pr-2 text-left text-[13px] font-semibold text-muted-foreground"
                            >
                                Staff
                            </th>
                            <th
                                v-for="day in calendar.days"
                                :key="day.date"
                                scope="col"
                                class="px-0 py-1 text-center text-xs font-medium"
                                :class="[
                                    day.holiday ? 'bg-muted' : '',
                                    !day.working ? 'text-muted-foreground' : '',
                                ]"
                                :title="day.holiday ?? undefined"
                            >
                                <span class="block">{{ day.weekday[0] }}</span>
                                <span class="block tabular-nums">{{
                                    day.day
                                }}</span>
                                <span v-if="day.holiday" class="sr-only">{{
                                    day.holiday
                                }}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="calendar.rows.length === 0">
                            <td
                                :colspan="calendar.days.length + 1"
                                class="py-6 text-center text-sm text-muted-foreground"
                            >
                                Nobody is on approved leave this month.
                            </td>
                        </tr>
                        <tr
                            v-for="row in calendar.rows"
                            :key="row.name"
                            class="border-t border-background"
                        >
                            <th
                                scope="row"
                                class="truncate py-1.5 pr-2 text-left text-sm font-medium"
                                :title="row.name"
                            >
                                {{ row.name }}
                            </th>
                            <td
                                v-for="day in calendar.days"
                                :key="day.date"
                                class="px-0 py-1.5 text-center text-xs"
                                :class="day.holiday ? 'bg-muted' : ''"
                            >
                                <span
                                    v-if="row.cells[day.date]"
                                    class="mx-px flex h-6 items-center justify-center rounded-md text-xs font-semibold"
                                    :class="LEAVE_CELL[row.cells[day.date]]"
                                    :title="
                                        cellName(
                                            row.name,
                                            day.label,
                                            row.cells[day.date],
                                        )
                                    "
                                    ><span aria-hidden="true">{{
                                        row.cells[day.date] === 'half'
                                            ? '½'
                                            : ''
                                    }}</span
                                    ><span class="sr-only">{{
                                        cellName(
                                            row.name,
                                            day.label,
                                            row.cells[day.date],
                                        )
                                    }}</span></span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p
                    class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
                >
                    <span class="inline-flex items-center gap-1.5"
                        ><span
                            aria-hidden="true"
                            class="inline-block size-3 rounded-[4px]"
                            :class="LEAVE_CELL.full"
                        ></span
                        >On leave</span
                    ><span class="inline-flex items-center gap-1.5"
                        ><span
                            aria-hidden="true"
                            class="inline-block size-3 rounded-[4px]"
                            :class="LEAVE_CELL.half"
                        ></span
                        >Half day</span
                    ><span>Shaded columns are public holidays.</span>
                </p>
            </div>
            <ul class="flex flex-col gap-2 lg:hidden" data-test="calendar-days">
                <li
                    v-if="calendarDays.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Nobody is on approved leave this month.
                </li>
                <li
                    v-for="day in calendarDays"
                    :key="day.date"
                    class="rounded-[18px] bg-card p-3 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                >
                    <p class="flex flex-wrap items-center gap-2">
                        <span class="font-medium">{{ day.label }}</span>
                        <Badge v-if="day.holiday" variant="outline"
                            >Public holiday</Badge
                        >
                    </p>
                    <p v-if="day.holiday" class="text-xs text-muted-foreground">
                        {{ day.holiday }}
                    </p>
                    <p v-if="day.people.length > 0" class="mt-1">
                        {{ day.people.join(', ') }}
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

        <!-- Apply sheet -->
        <Sheet v-model:open="applyOpen">
            <SheetContent
                side="right"
                class="w-full gap-0 overflow-y-auto sm:max-w-lg"
                data-test="apply-sheet"
            >
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle>Apply for leave</SheetTitle>
                    <SheetDescription class="sr-only"
                        >Someone else approves your request.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="apply-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="sendApply"
                >
                    <!-- The request as the approver will see it; it follows the form. -->
                    <div
                        class="flex items-center gap-3 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        data-test="apply-band"
                    >
                        <div
                            v-if="applyTile"
                            class="flex min-w-12 flex-col items-center rounded-[14px] bg-white/[0.18] px-2.5 py-1.5 leading-tight"
                        >
                            <span
                                class="text-lg font-bold whitespace-nowrap tabular-nums"
                                >{{ applyTile.day }}</span
                            >
                            <span class="text-xs whitespace-nowrap">{{
                                applyTile.sub
                            }}</span>
                        </div>
                        <div class="flex min-w-0 flex-col gap-0.5">
                            <p
                                v-if="preview.text"
                                class="text-base font-semibold"
                                role="status"
                                aria-live="polite"
                                data-test="apply-summary"
                            >
                                {{ preview.text }}
                            </p>
                            <p v-else class="text-base font-semibold">
                                {{
                                    applyForm.start_date
                                        ? 'Counting the working days…'
                                        : 'Choose your dates'
                                }}
                            </p>
                            <p class="truncate text-[12.5px] text-white/85">
                                {{ applyLine }}
                            </p>
                            <p class="mt-1 flex flex-wrap gap-1.5">
                                <span
                                    class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                    >Someone else approves your request</span
                                >
                            </p>
                        </div>
                    </div>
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

                    <section
                        class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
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
                                    String(applyForm.leave_type_id) ===
                                    String(t.id)
                                        ? 'bg-primary/15 text-foreground'
                                        : 'bg-muted text-foreground/80 hover:bg-muted/70'
                                "
                                :aria-pressed="
                                    String(applyForm.leave_type_id) ===
                                    String(t.id)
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

                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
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
                                        (applyForm.end_date =
                                            applyForm.start_date)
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
                                <InputError
                                    :message="applyForm.errors.end_date"
                                />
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
                                            pill(
                                                applyForm.start_part ===
                                                    o.value,
                                            )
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
                                <InputError
                                    :message="applyForm.errors.end_part"
                                />
                            </div>
                        </template>
                    </section>

                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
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
                        <div
                            v-if="chosenType?.evidenceNeeded"
                            class="grid gap-1.5"
                        >
                            <Label for="apply-evidence"
                                >Evidence reference</Label
                            >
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
                            <span
                                class="text-sm font-medium"
                                id="apply-files-label"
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
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="apply-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="applyOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="apply-form"
                        class="min-h-11 flex-[2]"
                        :disabled="applyForm.processing"
                        >{{
                            applyForm.processing
                                ? applyForm.evidence_files.length > 0
                                    ? 'Uploading…'
                                    : 'Sending…'
                                : 'Send request'
                        }}</Button
                    >
                </div>
            </SheetContent>
        </Sheet>

        <!-- Evidence panel (HR-2b) -->
        <Sheet v-model:open="evidence.open">
            <SheetContent
                side="right"
                class="w-full gap-0 overflow-y-auto sm:max-w-lg"
            >
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle>Evidence</SheetTitle>
                    <SheetDescription class="sr-only"
                        >The photos and PDFs for this leave
                        request.</SheetDescription
                    >
                </SheetHeader>
                <div
                    v-if="evidenceRow?.evidence"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    data-test="evidence-panel"
                >
                    <!-- Owner picked B (9 Dec): a blue band, then the files as tiles, two to a row. -->
                    <div
                        class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        data-test="evidence-band"
                    >
                        <p class="text-base font-semibold">
                            {{ fileCountText(evidenceRow.evidence.files) }}
                        </p>
                        <p class="text-[12.5px] text-white/85">
                            {{
                                evidenceRow.person
                                    ? `${evidenceRow.person} · `
                                    : ''
                            }}{{ evidenceRow.type }} · {{ evidenceRow.dates }}
                        </p>
                        <p
                            v-if="evidenceRow.evidence.retentionDays"
                            class="mt-1 flex flex-wrap gap-1.5"
                        >
                            <span
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >Files are kept for
                                {{ evidenceRow.evidence.retentionDays }} days
                                after the leave</span
                            >
                        </p>
                    </div>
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
                                            photoAlt(
                                                f,
                                                evidenceRow.evidence.files,
                                            )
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
                        <p
                            id="evidence-help"
                            class="text-xs text-muted-foreground"
                        >
                            JPG, PNG or PDF, up to 5 MB. Tap a photo to see it
                            full size.
                        </p>
                        <InputError :message="evidence.error" />
                    </template>
                </div>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="evidence-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="evidence.open = false"
                        >Close</Button
                    >
                    <Button
                        v-if="evidenceRow?.evidence?.canAdd"
                        type="button"
                        class="min-h-11 flex-[2]"
                        aria-describedby="evidence-help"
                        :disabled="evidence.uploading"
                        @click="evidenceFileInput?.click()"
                        >{{
                            evidence.uploading
                                ? 'Uploading…'
                                : 'Add a photo or PDF'
                        }}</Button
                    >
                </div>
            </SheetContent>
        </Sheet>

        <OperationalConfirmDialog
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
            v-model:open="action.open"
            :title="actionText.title"
            :description="actionText.description"
            :hero="{
                label: 'Leave request',
                value: action.row?.days,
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
