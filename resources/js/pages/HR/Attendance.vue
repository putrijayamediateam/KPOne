<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarCheck,
    CalendarX,
    ChevronLeft,
    ChevronRight,
    Clock,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ClockPhotoNotice from '@/components/hr/attendance/ClockPhotoNotice.vue';
import ClockPhotoThumb from '@/components/hr/attendance/ClockPhotoThumb.vue';
import LocationCheckSettings from '@/components/hr/attendance/LocationCheckSettings.vue';
import MyOvertimeSection from '@/components/hr/attendance/MyOvertime.vue';
import OvertimeAskSheet from '@/components/hr/attendance/OvertimeAskSheet.vue';
import OvertimeSettingsForm from '@/components/hr/attendance/OvertimeSettingsForm.vue';
import OvertimeTab from '@/components/hr/attendance/OvertimeTab.vue';
import PhotoStorageCard from '@/components/hr/attendance/PhotoStorageCard.vue';
import SummaryTab from '@/components/hr/attendance/SummaryTab.vue';
import type {
    LocationCheckCard,
    PhotoStorageCard as PhotoStorageData,
    MyOvertime,
    OvertimeOptions,
    OvertimeSettingsCard,
    OvertimeTabData,
    SummaryTabData,
} from '@/components/hr/attendance/types';
import { weekTone } from '@/components/hr/attendance/types';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyFacts from '@/components/hr/policies/PolicyFacts.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import PolicyVersions from '@/components/hr/policies/PolicyVersions.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField, DateTimeField } from '@/components/ui/date-field';
import { Dialog, DialogContent } from '@/components/ui/dialog';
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
import { OperationalTable } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useAttendancePage } from '@/composables/hr/useAttendancePage';
import type {
    Tab,
    Option,
    Row,
    Correction,
} from '@/composables/hr/useAttendancePage';
import { hrDate } from '@/lib/hr-ui';

const props = defineProps<{
    /** HR-5a: your own expiring or expired credentials, in words. */
    credentialReminders?: string[];
    attendance: {
        tab: Tab;
        tabs: Tab[];
        pendingCount: number;
        kinds: Option[];
        reasons: Option[];
        rejectReasons: Option[];
        overtimeOptions: OvertimeOptions;
        overtimePendingCount: number;
        my: {
            branch: { id: number; name: string } | null;
            timezone: string;
            serverNow: string;
            canPress: boolean;
            refusal: string | null;
            state: 'out' | 'in' | 'done';
            clockedInLabel: string | null;
            doneLabel: string | null;
            undo: {
                sessionId: string;
                lockVersion: number;
                pressedAt: string;
                until: string;
            } | null;
            staleLabel: string | null;
            todayShift: string | null;
            todayHasBreak: boolean;
            week: Row[];
            weekLabel: string;
            attention: Row[];
            settingsReady: boolean;
            correctionDays: number | null;
            corrections: Correction[];
            overtime: MyOvertime;
            /** HR-16a: on at the branch the next press goes to. */
            location: {
                consentNeeded: boolean;
                consentEn: string | null;
                consentBm: string | null;
                /** Your own latest result, in plain words. */
                lastResult: string | null;
            } | null;
        } | null;
        review: {
            branches: { id: number; name: string }[];
            branch: { id: number; name: string } | null;
            date: string | null;
            dateLabel?: string;
            prevDate?: string;
            nextDate?: string;
            isToday?: boolean;
            settingsReady?: boolean;
            rows: Row[];
            summary: string;
            pending: Correction[];
            staff: { id: number; name: string }[];
        } | null;
        settings: {
            today: string;
            current: {
                graceMinutes: number;
                forgottenWindowMinutes: number;
                correctionDays: number;
                effectiveFrom: string;
            } | null;
            suggested: {
                graceMinutes: number;
                forgottenWindowMinutes: number;
                correctionDays: number;
            };
            history: {
                id: number;
                effectiveFrom: string;
                summary: string;
                by: string;
            }[];
            overtime: OvertimeSettingsCard;
            location: LocationCheckCard | null;
            /** HR-PHOTO-STORAGE (owner, 16 Nov 2026): the read-only storage card, Director and HR Manager only. */
            photoStorage?: PhotoStorageData;
        } | null;
        overtime: OvertimeTabData | null;
        summary: SummaryTabData | null;
    };
}>();

const {
    errors,
    clockNotes,
    userName,
    tabs,
    reviewQuery,
    visit,
    selectTab,
    aboutPhotos,
    reviewHasOthersPhotos,
    serverTime,
    serverDate,
    announcement,
    clockOnMe,
    correction,
    correctionErrors,
    kindOptions,
    compareLine,
    openCorrection,
    openForgottenDay,
    sendCorrection,
    withdrawing,
    cancelCorrection,
    decision,
    undo,
    openUndo,
    confirmUndo,
    openDecision,
    confirmDecision,
    ask,
    choiceFor,
    openAsk,
    openAskFor,
    settingsForm,
    saveSettings,
    reviewBranchOptions,
    staffOptions,
    correctionStatusTone,
    formatLocal,
} = useAttendancePage(props);

// Correct my times band: the recorded press and the new one, side by side.
const correctionTiles = computed(() => {
    if (correction.kind === 'change_in') {
        return {
            recorded: correction.recordedIn ?? 'None',
            next: formatLocal(correction.inTime) || '–',
        };
    }

    if (correction.kind === 'set_out') {
        return {
            recorded: correction.recordedOut ?? 'None',
            next: formatLocal(correction.outTime) || '–',
        };
    }

    return {
        recorded: 'None',
        next: `${formatLocal(correction.inTime) || '–'} – ${formatLocal(correction.outTime) || '–'}`,
    };
});
const correctionBandLine = computed(() => {
    const value =
        correction.kind === 'set_out' ? correction.outTime : correction.inTime;
    const day = value
        ? new Date(`${value.split('T')[0]}T00:00:00`).toLocaleDateString(
              'en-GB',
              { weekday: 'short', day: 'numeric', month: 'short' },
          )
        : '';
    const what =
        correction.kind === 'change_in'
            ? 'Clock-in'
            : correction.kind === 'set_out'
              ? 'Clock-out'
              : 'A day not clocked';

    return [what, day, correction.person].filter(Boolean).join(' · ');
});
const kindPill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';

// Page 79 layout C (owner, 8 Dec 2026): a blue hero on My attendance and Review, section tabs in Settings.
const HERO =
    'relative flex flex-col gap-5 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:items-center lg:gap-6 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const HERO_GLOW =
    'pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]';
const HERO_TILE =
    'relative flex min-w-36 flex-1 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3 lg:flex-none';
const HERO_BTN =
    'min-h-11 bg-white text-[#0062cc] hover:bg-white/90 sm:min-h-9';
const HERO_GHOST =
    'min-h-11 bg-white/15 text-white hover:bg-white/25 hover:text-white sm:min-h-9';
const HERO_ROUND =
    'size-11 rounded-full bg-white/15 text-white hover:bg-white/25 hover:text-white sm:size-9';
const HERO_PILL =
    'min-h-11 rounded-full hover:bg-transparent sm:min-h-8 dark:hover:bg-transparent';

const myToday = computed(() =>
    attendanceDay(
        props.attendance.my?.serverNow,
        props.attendance.my?.timezone,
    ),
);
function attendanceDay(iso?: string, timeZone?: string): string {
    if (!iso) {
        return '';
    }

    // en-CA formats as YYYY-MM-DD, the same shape as each row's date.
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: timeZone || undefined,
    }).format(new Date(iso));
}
const myCorrectionsWaiting = computed(
    () =>
        props.attendance.my?.corrections.filter((c) => c.status === 'pending')
            .length ?? 0,
);
// The same count as the server's summary line ("2 flags" means two flagged rows).
const reviewFlags = computed(
    () =>
        props.attendance.review?.rows.filter((r) => r.flags.length > 0)
            .length ?? 0,
);
const reviewBranchPills = computed(() => {
    const count = props.attendance.review?.branches.length ?? 0;

    return count > 1 && count <= 4;
});

type SettingsSection = 'attendance' | 'overtime' | 'location' | 'photos';
const settingsSections = computed(() => {
    const s = props.attendance.settings;
    const list: { value: SettingsSection; label: string }[] = [
        { value: 'attendance', label: 'Attendance' },
        { value: 'overtime', label: 'Overtime' },
    ];

    if (s?.location) {
        list.push({ value: 'location', label: 'Location check' });
    }

    if (s?.photoStorage) {
        list.push({ value: 'photos', label: 'Photos' });
    }

    return list;
});
const settingsSection = ref<SettingsSection>('attendance');
const settingsOpen = ref(false);
const clockFacts = computed(() => {
    const s = props.attendance.settings;
    const now = s?.current ?? s?.suggested;

    return [
        { label: 'Grace minutes', value: now?.graceMinutes ?? '' },
        {
            label: 'Forgotten clock-out after (minutes)',
            value: now?.forgottenWindowMinutes ?? '',
        },
        {
            label: 'Corrections up to (days back)',
            value: now?.correctionDays ?? '',
        },
        ...(s?.current
            ? [{ label: 'Applies from', value: s.current.effectiveFrom }]
            : []),
    ];
});
</script>

<template>
    <Head
        :title="attendance.tab === 'settings' ? 'HR Policies' : 'Attendance'"
    />
    <HrPolicies v-if="attendance.tab === 'settings'" section="attendance" />
    <header
        v-else
        class="flex flex-wrap items-end gap-x-4 gap-y-3 px-4 pt-4 text-[14px] leading-[1.45] md:px-5"
        data-test="hr-attendance"
    >
        <div class="min-w-0 space-y-1">
            <p class="text-[12.5px] font-medium text-muted-foreground">
                Human Capital
            </p>
            <div class="flex flex-wrap items-center gap-2">
                <!-- prettier-ignore -->
                <h1 class="text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]">Attendance</h1>
                <HrHubTabs hub="time" current="attendance" />
            </div>
            <p class="text-[13px] text-muted-foreground">
                Clock in and out on your own account. Someone else approves each
                correction.
            </p>
        </div>
        <!-- The pills wrap, so nothing scrolls sideways; the strip is found by its tablist role. -->
        <div v-if="tabs.length > 1" ref="tabStrip" class="min-w-0 lg:ml-auto">
            <div
                role="tablist"
                aria-label="Attendance sections"
                class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
            >
                <SlidingPill remember="hr-attendance-tabs" />
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    type="button"
                    role="tab"
                    :aria-selected="attendance.tab === t.value"
                    :aria-label="t.label"
                    :class="[
                        'inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8',
                        attendance.tab === t.value
                            ? 'font-semibold text-foreground'
                            : '',
                    ]"
                    @click="selectTab(t.value)"
                >
                    {{ t.text
                    }}<span
                        v-if="t.count !== null"
                        aria-hidden="true"
                        class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                        >{{ t.count }}</span
                    >
                </button>
            </div>
        </div>
    </header>
    <div class="flex w-full flex-col gap-4 px-4 py-4 md:px-5">
        <p aria-live="polite" class="sr-only" data-test="clock-announcer">
            {{ announcement }}
        </p>

        <ErrorState
            v-if="errors.attendance && !correction.open && !decision.open"
            :message="errors.attendance"
        />

        <!-- My attendance -->
        <section
            v-if="attendance.tab === 'my' && attendance.my"
            aria-labelledby="my-attendance-title"
            class="flex flex-col gap-4"
        >
            <h2 id="my-attendance-title" class="sr-only">My attendance</h2>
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

            <div :class="HERO" data-test="clock-card">
                <span aria-hidden="true" :class="HERO_GLOW"></span>
                <div class="relative flex min-w-0 flex-1 flex-col gap-2">
                    <p class="text-[13px] opacity-85">
                        {{ serverDate }}
                        <span v-if="attendance.my.branch">
                            · {{ attendance.my.branch.name }}</span
                        >
                        ·
                        <template v-if="attendance.my.todayShift"
                            >Today: {{ attendance.my.todayShift }}</template
                        ><template v-else>No approved shift today.</template>
                    </p>
                    <p
                        v-if="attendance.my.state === 'out'"
                        class="text-[30px] leading-tight font-bold tracking-[-0.03em] lg:text-[40px]"
                        data-test="not-clocked-in"
                    >
                        Not clocked in
                    </p>
                    <p
                        v-if="
                            attendance.my.state === 'in' &&
                            attendance.my.clockedInLabel
                        "
                        class="text-[30px] leading-tight font-bold tracking-[-0.03em] lg:text-[40px]"
                        data-test="clocked-in"
                    >
                        {{ attendance.my.clockedInLabel }}
                    </p>
                    <p
                        v-if="attendance.my.state === 'done'"
                        class="text-[30px] leading-tight font-bold tracking-[-0.03em] lg:text-[40px]"
                        data-test="done-today"
                    >
                        {{ attendance.my.doneLabel }}
                    </p>
                    <p
                        class="text-[13px] tabular-nums opacity-90"
                        data-test="server-time"
                    >
                        Server time {{ serverTime }}
                    </p>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <!-- One Clock in (owner, 18 Nov 2026): every press is on Me, with the photo and any location check. -->
                        <Button
                            v-if="
                                attendance.my.state === 'out' &&
                                attendance.my.canPress
                            "
                            as-child
                            :class="HERO_BTN"
                        >
                            <Link :href="clockOnMe" data-test="clock-in-on-me"
                                >Clock in on My day
                                <ArrowRight class="size-4" aria-hidden="true"
                            /></Link>
                        </Button>
                        <Button
                            v-else-if="
                                attendance.my.state === 'in' &&
                                attendance.my.branch
                            "
                            as-child
                            :class="HERO_BTN"
                        >
                            <Link :href="clockOnMe" data-test="clock-out-on-me"
                                >Clock out on My day
                                <ArrowRight class="size-4" aria-hidden="true"
                            /></Link>
                        </Button>
                        <Button
                            v-if="
                                attendance.my.settingsReady &&
                                attendance.my.branch
                            "
                            variant="ghost"
                            :class="HERO_GHOST"
                            data-test="add-day"
                            @click="openForgottenDay(false)"
                        >
                            Add a day I forgot to clock
                        </Button>
                    </div>
                    <!-- Me shows no clock without an active branch, so a person still clocked in with none is pointed to a
                     correction instead of a link that leads nowhere (Suresh, m1). -->
                    <p
                        v-if="
                            attendance.my.state === 'in' &&
                            !attendance.my.branch
                        "
                        class="text-[13px] opacity-90"
                        data-test="clock-out-no-branch"
                    >
                        You are clocked in, but you have no branch to work at
                        now, so Me cannot clock you out. Ask HR to add your
                        clock-out time as a correction.
                    </p>
                    <!-- Undo clock-out (owner, 16 Nov 2026): for 15 minutes after the person's own clock-out. -->
                    <div
                        v-if="attendance.my.undo"
                        class="flex flex-col gap-1"
                        data-test="undo-clock-out"
                    >
                        <Button
                            variant="outline"
                            class="min-h-11 self-start"
                            data-test="undo-clock-out-button"
                            @click="openUndo"
                        >
                            Undo clock-out
                        </Button>
                        <p class="text-[13px] opacity-90">
                            Clocked out by mistake? You can undo this until
                            {{ attendance.my.undo.until }}.
                        </p>
                    </div>
                    <div
                        v-if="errors.clock"
                        class="w-fit rounded-xl bg-card px-3 py-1.5"
                    >
                        <InputError :message="errors.clock" />
                    </div>
                    <p
                        v-if="
                            attendance.my.state === 'out' &&
                            attendance.my.refusal &&
                            !errors.clock
                        "
                        class="text-[13px] opacity-90"
                        data-test="clock-refusal"
                    >
                        {{ attendance.my.refusal }}
                    </p>
                    <template v-if="clockNotes">
                        <p
                            v-if="!attendance.my.settingsReady"
                            class="text-[13px] opacity-90"
                        >
                            Attendance is not set up yet. Your times are still
                            recorded; late and early flags start once HR saves
                            the settings.
                        </p>
                        <p
                            v-if="attendance.my.staleLabel"
                            class="text-[13px] opacity-90"
                            data-test="stale"
                        >
                            {{ attendance.my.staleLabel }}
                        </p>
                    </template>
                </div>
                <div class="relative flex flex-wrap gap-2.5">
                    <div :class="HERO_TILE">
                        <span class="text-[12px] opacity-85">This week</span
                        ><span class="text-[22px] font-bold tabular-nums">{{
                            attendance.my.overtime.weekHours.label
                        }}</span>
                    </div>
                    <div :class="HERO_TILE">
                        <span class="text-[12px] opacity-85"
                            >Corrections waiting</span
                        ><span class="text-[22px] font-bold tabular-nums">{{
                            myCorrectionsWaiting
                        }}</span>
                    </div>
                </div>
            </div>

            <div
                class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_330px] xl:items-start"
            >
                <div class="flex min-w-0 flex-col gap-4">
                    <!-- Earlier days that need a clock-out time -->
                    <div
                        v-if="attendance.my.attention.length > 0"
                        class="rounded-[22px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                        data-test="attention"
                    >
                        <h3 class="text-sm font-semibold">
                            Needs your clock-out time
                        </h3>
                        <ul class="mt-2 flex flex-col gap-2">
                            <li
                                v-for="r in attendance.my.attention"
                                :key="r.key"
                                class="flex flex-wrap items-center justify-between gap-2 text-sm"
                            >
                                <span
                                    >{{ r.dateLabel }} · Clocked in at
                                    {{ r.session?.in }}</span
                                >
                                <Button
                                    variant="outline"
                                    class="min-h-11 sm:min-h-8"
                                    @click="openCorrection(r)"
                                >
                                    Add clock-out time<span class="sr-only">
                                        for {{ r.dateLabel }}</span
                                    >
                                </Button>
                            </li>
                        </ul>
                    </div>
                    <div class="flex flex-col gap-1">
                        <h3
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            This week
                            <span
                                class="text-sm font-normal text-muted-foreground"
                                >{{ attendance.my.weekLabel }}</span
                            >
                        </h3>
                        <p
                            class="flex flex-wrap items-center gap-2 text-sm"
                            data-test="week-hours"
                        >
                            <span class="tabular-nums"
                                >{{
                                    attendance.my.overtime.weekHours.label
                                }}
                                this week</span
                            >
                            <StatusBadge
                                v-if="attendance.my.overtime.weekHours.chip"
                                status="week"
                                :label="attendance.my.overtime.weekHours.chip"
                                :tone="
                                    weekTone(
                                        attendance.my.overtime.weekHours.level,
                                    )
                                "
                            />
                        </p>
                    </div>
                    <EmptyState
                        v-if="attendance.my.week.length === 0"
                        title="No shifts or clock times this week yet."
                        description="Your approved shifts and clock times appear here."
                    />
                    <ul
                        v-else
                        class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
                        data-test="my-week"
                    >
                        <li
                            v-for="r in attendance.my.week"
                            :key="r.key"
                            class="flex flex-col gap-2 rounded-[22px] bg-card p-4 shadow-card"
                            :class="
                                r.date === myToday
                                    ? 'ring-2 ring-primary'
                                    : 'ring-1 ring-foreground/[0.04]'
                            "
                            :aria-current="
                                r.date === myToday ? 'date' : undefined
                            "
                        >
                            <h4 class="text-sm font-semibold">
                                {{ r.dateLabel }}
                            </h4>
                            <div class="flex min-w-0 flex-col gap-1 text-sm">
                                <p v-if="r.shift">
                                    Shift: {{ r.shift.label
                                    }}<span v-if="r.shift.branch">
                                        · {{ r.shift.branch }}</span
                                    >
                                </p>
                                <p v-else class="text-muted-foreground">
                                    No shift
                                </p>
                                <p v-if="r.session" class="tabular-nums">
                                    In {{ r.session.in }} · Out
                                    {{ r.session.out ?? '–'
                                    }}<span v-if="r.worked">
                                        · Worked {{ r.worked }}</span
                                    >
                                </p>
                                <div
                                    v-if="r.photos?.in || r.photos?.out"
                                    class="flex flex-wrap items-center gap-3"
                                    data-test="my-photos"
                                >
                                    <ClockPhotoThumb
                                        v-if="r.photos?.in"
                                        :photo="r.photos.in"
                                        :name="`Your clock-in photo, ${r.dateLabel}`"
                                    />
                                    <ClockPhotoThumb
                                        v-if="r.photos?.out"
                                        :photo="r.photos.out"
                                        :name="`Your clock-out photo, ${r.dateLabel}`"
                                    />
                                </div>
                                <div
                                    v-if="
                                        r.flags.length > 0 ||
                                        r.correctionWaiting
                                    "
                                    class="flex flex-wrap gap-1"
                                >
                                    <StatusBadge
                                        v-for="f in r.flags"
                                        :key="f.code"
                                        status="flag"
                                        :label="f.label"
                                        tone="warning"
                                    />
                                    <StatusBadge
                                        v-if="r.correctionWaiting"
                                        status="waiting"
                                        label="Correction waiting"
                                        tone="neutral"
                                    />
                                </div>
                            </div>
                            <div
                                v-if="
                                    r.session &&
                                    !r.correctionWaiting &&
                                    attendance.my.settingsReady
                                "
                                class="mt-auto flex flex-wrap gap-2"
                            >
                                <Button
                                    v-if="choiceFor(r)"
                                    variant="outline"
                                    class="min-h-11 w-full sm:min-h-8 sm:w-auto"
                                    data-test="ask-overtime"
                                    @click="openAsk(r.session.publicId)"
                                >
                                    Ask for overtime<span class="sr-only">
                                        for {{ r.dateLabel }}</span
                                    >
                                </Button>
                                <Button
                                    variant="outline"
                                    class="min-h-11 w-full sm:min-h-8 sm:w-auto"
                                    @click="openCorrection(r)"
                                >
                                    {{
                                        r.needsClockOut
                                            ? 'Add clock-out time'
                                            : 'Correct'
                                    }}<span class="sr-only">
                                        for {{ r.dateLabel }}</span
                                    >
                                </Button>
                            </div>
                        </li>
                    </ul>

                    <div
                        v-if="attendance.my.corrections.length > 0"
                        class="flex flex-col gap-2"
                    >
                        <h3
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            My corrections
                        </h3>
                        <ul
                            class="flex flex-col gap-2"
                            data-test="my-corrections"
                        >
                            <li
                                v-for="c in attendance.my.corrections"
                                :key="c.publicId"
                                class="flex flex-wrap items-center justify-between gap-2 rounded-[22px] bg-card p-3 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                            >
                                <div class="flex min-w-0 flex-col gap-1">
                                    <span class="font-medium"
                                        >{{ c.dayLabel }} ·
                                        {{ c.kindLabel }}</span
                                    >
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                        >{{ c.compare }} · {{ c.reason }}</span
                                    >
                                </div>
                                <div class="flex items-center gap-2">
                                    <StatusBadge
                                        :status="c.status"
                                        :label="c.statusLabel"
                                        :tone="correctionStatusTone(c.status)"
                                    />
                                    <Button
                                        v-if="c.canCancel"
                                        variant="ghost"
                                        class="min-h-11 sm:min-h-8"
                                        :disabled="withdrawing !== ''"
                                        @click="cancelCorrection(c)"
                                    >
                                        Withdraw<span class="sr-only">
                                            correction for
                                            {{ c.dayLabel }}</span
                                        >
                                    </Button>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <div
                        v-if="
                            attendance.my.overtime.eligible &&
                            attendance.my.overtime.choices.length > 0
                        "
                        class="flex flex-wrap items-center justify-between gap-2 rounded-[22px] bg-card p-4 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                        data-test="overtime-days"
                    >
                        <span
                            >{{
                                attendance.my.overtime.choices.length === 1
                                    ? '1 day'
                                    : `${attendance.my.overtime.choices.length} days`
                            }}
                            with time beyond your roster can still be asked
                            for.</span
                        >
                        <Button
                            variant="outline"
                            class="min-h-11 sm:min-h-9"
                            @click="
                                openAsk(
                                    attendance.my.overtime.choices[0].sessionId,
                                )
                            "
                        >
                            Ask for overtime
                        </Button>
                    </div>
                    <MyOvertimeSection :data="attendance.my.overtime" />
                </div>
                <aside
                    class="flex flex-col gap-2 rounded-[22px] bg-muted/60 p-4"
                    aria-labelledby="about-clock-title"
                    data-test="about-clock"
                >
                    <h3
                        id="about-clock-title"
                        class="text-[15px] font-semibold"
                    >
                        About clock-ins
                    </h3>
                    <!-- HR-PHOTO: shown at every branch, beside the location note where the branch checks location. -->
                    <p
                        class="text-[13px] text-muted-foreground"
                        data-test="privacy-line"
                    >
                        KPJaya records the time and a photo of you at each
                        press. HR can see it. Kept for 7 years.
                    </p>
                    <p
                        v-if="attendance.my.location"
                        class="text-[13px] text-muted-foreground"
                        data-test="location-note"
                    >
                        This branch checks your location when you press. Only
                        inside, outside or not available is kept, never where
                        you are.
                    </p>
                    <p
                        v-if="attendance.my.location?.lastResult"
                        class="text-[13px] text-muted-foreground"
                        data-test="location-last"
                    >
                        {{ attendance.my.location.lastResult }}
                    </p>
                    <!-- HR month dry run S1 (owner, 16 Nov 2026): the break comes off the worked time, so nobody clocks out for it. -->
                    <p
                        v-if="attendance.my.todayHasBreak"
                        class="text-[13px] text-muted-foreground"
                        data-test="break-line"
                    >
                        Stay clocked in for your break; KPJaya takes the
                        rostered break off.
                    </p>
                    <p
                        v-if="
                            attendance.my.state !== 'out' ||
                            attendance.my.doneLabel
                        "
                        class="text-[13px] text-muted-foreground"
                    >
                        Signed in as
                        {{ userName }}. Sign out if this is a shared computer.
                    </p>
                    <button
                        type="button"
                        class="min-h-11 self-start text-[13px] font-semibold text-primary underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-8"
                        data-test="clock-photo-about"
                        @click="aboutPhotos = true"
                    >
                        About clock-in photos
                    </button>
                </aside>
            </div>
        </section>

        <!-- Review -->
        <section
            v-if="attendance.tab === 'review' && attendance.review"
            aria-labelledby="review-title"
            class="flex flex-col gap-4"
        >
            <h2 id="review-title" class="sr-only">Attendance review</h2>
            <EmptyState
                v-if="!attendance.review.branch"
                title="No active branch."
                description="Add a branch first."
            />
            <template v-else>
                <div :class="HERO" data-test="review-hero">
                    <span aria-hidden="true" :class="HERO_GLOW"></span>
                    <div class="relative flex min-w-0 flex-1 flex-col gap-3">
                        <div
                            v-if="reviewBranchPills"
                            class="relative inline-flex w-fit max-w-full flex-wrap items-center gap-0.5 rounded-full bg-white/15 p-1"
                            role="group"
                            aria-label="Branch"
                            data-test="review-branch-pills"
                        >
                            <SlidingPill
                                remember="hr-attendance-review-branch"
                            />
                            <Button
                                v-for="b in attendance.review.branches"
                                :key="b.id"
                                variant="ghost"
                                size="sm"
                                :class="[
                                    HERO_PILL,
                                    b.id === attendance.review.branch.id
                                        ? 'font-semibold text-foreground'
                                        : 'text-white/85 hover:text-white',
                                ]"
                                :aria-pressed="
                                    b.id === attendance.review.branch.id
                                "
                                @click="
                                    visit({
                                        branch: b.id,
                                        date:
                                            attendance.review?.date ??
                                            undefined,
                                    })
                                "
                                >{{ b.name }}</Button
                            >
                        </div>
                        <div
                            v-else
                            class="grid w-full gap-1 text-foreground sm:w-56"
                        >
                            <Label for="review-branch" class="sr-only"
                                >Branch</Label
                            >
                            <OperationalSelect
                                id="review-branch"
                                :model-value="attendance.review.branch.id"
                                :options="reviewBranchOptions"
                                label="Branch"
                                @update:model-value="
                                    (v) =>
                                        visit({
                                            branch: v,
                                            date:
                                                attendance.review?.date ??
                                                undefined,
                                        })
                                "
                            />
                        </div>
                        <div class="flex items-center gap-2">
                            <Button
                                variant="ghost"
                                size="icon"
                                :class="HERO_ROUND"
                                aria-label="Previous day"
                                @click="
                                    visit({
                                        branch: attendance.review?.branch?.id,
                                        date: attendance.review?.prevDate,
                                    })
                                "
                                ><ChevronLeft class="size-4" aria-hidden="true"
                            /></Button>
                            <h3
                                class="text-[22px] leading-tight font-bold tracking-[-0.03em] sm:text-[26px] lg:text-[34px]"
                            >
                                {{ attendance.review.dateLabel }}
                            </h3>
                            <Button
                                variant="ghost"
                                size="icon"
                                :class="HERO_ROUND"
                                aria-label="Next day"
                                @click="
                                    visit({
                                        branch: attendance.review?.branch?.id,
                                        date: attendance.review?.nextDate,
                                    })
                                "
                                ><ChevronRight
                                    class="size-4"
                                    aria-hidden="true"
                            /></Button>
                        </div>
                        <p
                            class="text-[13px] opacity-90"
                            data-test="review-summary"
                        >
                            {{ attendance.review.summary }}
                        </p>
                        <div class="flex flex-wrap items-center gap-2">
                            <Label
                                for="review-date"
                                class="text-[13px] opacity-90"
                                >Go to a day</Label
                            >
                            <div class="rounded-full bg-card text-foreground">
                                <DateField
                                    id="review-date"
                                    :model-value="attendance.review.date ?? ''"
                                    @change="
                                        (value: string) =>
                                            visit({
                                                branch: attendance.review
                                                    ?.branch?.id,
                                                date: value,
                                            })
                                    "
                                />
                            </div>
                            <Button
                                :class="HERO_BTN"
                                :disabled="!attendance.review.settingsReady"
                                data-test="review-add-day"
                                @click="openForgottenDay(true)"
                            >
                                Add a forgotten day
                            </Button>
                        </div>
                    </div>
                    <div class="relative flex flex-wrap gap-2.5">
                        <div :class="HERO_TILE">
                            <span class="text-[12px] opacity-85">Flags</span
                            ><span class="text-[22px] font-bold tabular-nums">{{
                                reviewFlags
                            }}</span>
                        </div>
                        <div :class="HERO_TILE">
                            <span class="text-[12px] opacity-85"
                                >Corrections waiting</span
                            ><span class="text-[22px] font-bold tabular-nums">{{
                                attendance.review.pending.length
                            }}</span>
                        </div>
                    </div>
                </div>
                <div
                    class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_360px] xl:items-start"
                >
                    <div class="flex min-w-0 flex-col gap-4">
                        <p
                            v-if="!attendance.review.settingsReady"
                            class="text-sm text-muted-foreground"
                        >
                            Attendance is not set up yet. Times are shown
                            without flags.
                        </p>
                        <EmptyState
                            v-if="attendance.review.rows.length === 0"
                            title="No shifts or clock times on this day."
                            description="Approved shifts and clock times for this branch appear here."
                        />
                        <template v-else>
                            <div
                                class="hidden rounded-[26px] bg-card p-2 shadow-card ring-1 ring-foreground/[0.04] lg:block"
                            >
                                <OperationalTable
                                    label="Roster against attendance"
                                    :columns="4"
                                    min-width="640px"
                                >
                                    <template #head>
                                        <tr>
                                            <th scope="col">
                                                Person and shift
                                            </th>
                                            <th scope="col">In and out</th>
                                            <th scope="col">
                                                Worked and flags
                                            </th>
                                            <th scope="col">
                                                <span class="sr-only"
                                                    >Actions</span
                                                >
                                            </th>
                                        </tr>
                                    </template>
                                    <template #body>
                                        <tr
                                            v-for="r in attendance.review.rows"
                                            :key="r.key"
                                            data-test="review-row"
                                        >
                                            <td class="font-medium">
                                                {{ r.person }}
                                                <StatusBadge
                                                    v-if="r.week?.chip"
                                                    status="week"
                                                    :label="r.week.chip"
                                                    :tone="
                                                        weekTone(r.week.level)
                                                    "
                                                    class="mt-1"
                                                />
                                                <p
                                                    class="text-xs font-normal text-muted-foreground"
                                                >
                                                    {{
                                                        r.shift?.label ??
                                                        'No shift'
                                                    }}
                                                </p>
                                            </td>
                                            <td class="tabular-nums">
                                                <div
                                                    class="flex flex-wrap items-center gap-2"
                                                >
                                                    <span
                                                        ><span
                                                            class="text-xs text-muted-foreground"
                                                            >In</span
                                                        >
                                                        {{
                                                            r.session?.in ?? '–'
                                                        }}</span
                                                    >
                                                    <ClockPhotoThumb
                                                        v-if="r.photos?.in"
                                                        :photo="r.photos.in"
                                                        :name="`Clock-in photo of ${r.person}`"
                                                    />
                                                </div>
                                                <p
                                                    v-if="r.location?.in"
                                                    class="text-xs text-muted-foreground"
                                                    data-test="review-location-in"
                                                >
                                                    {{ r.location.in }}
                                                </p>
                                                <div
                                                    class="flex flex-wrap items-center gap-2"
                                                >
                                                    <span
                                                        ><span
                                                            class="text-xs text-muted-foreground"
                                                            >Out</span
                                                        >
                                                        {{
                                                            r.session?.out ??
                                                            '–'
                                                        }}</span
                                                    >
                                                    <ClockPhotoThumb
                                                        v-if="r.photos?.out"
                                                        :photo="r.photos.out"
                                                        :name="`Clock-out photo of ${r.person}`"
                                                    />
                                                </div>
                                                <p
                                                    v-if="r.location?.out"
                                                    class="text-xs text-muted-foreground"
                                                    data-test="review-location-out"
                                                >
                                                    {{ r.location.out }}
                                                </p>
                                                <p
                                                    v-if="r.undoneLabel"
                                                    class="text-xs text-muted-foreground"
                                                    data-test="review-undone"
                                                >
                                                    {{ r.undoneLabel }}
                                                </p>
                                            </td>
                                            <td>
                                                <p class="tabular-nums">
                                                    {{ r.worked ?? '–' }}
                                                </p>
                                                <div
                                                    v-if="
                                                        r.flags.length > 0 ||
                                                        r.correctionWaiting
                                                    "
                                                    class="mt-1 flex flex-wrap gap-1"
                                                >
                                                    <StatusBadge
                                                        v-for="f in r.flags"
                                                        :key="f.code"
                                                        status="flag"
                                                        :label="f.label"
                                                        tone="warning"
                                                    />
                                                    <StatusBadge
                                                        v-if="
                                                            r.correctionWaiting
                                                        "
                                                        status="waiting"
                                                        label="Correction waiting"
                                                        tone="neutral"
                                                    />
                                                </div>
                                            </td>
                                            <td class="text-right">
                                                <div
                                                    class="flex flex-wrap justify-end gap-2"
                                                >
                                                    <Button
                                                        v-if="r.overtimeChoice"
                                                        variant="outline"
                                                        size="sm"
                                                        data-test="review-ask-overtime"
                                                        @click="openAskFor(r)"
                                                    >
                                                        Ask for overtime<span
                                                            class="sr-only"
                                                        >
                                                            for
                                                            {{ r.person }}</span
                                                        >
                                                    </Button>
                                                    <Button
                                                        v-if="
                                                            r.session &&
                                                            !r.correctionWaiting &&
                                                            attendance.review
                                                                .settingsReady
                                                        "
                                                        variant="outline"
                                                        size="sm"
                                                        @click="
                                                            openCorrection(
                                                                r,
                                                                true,
                                                            )
                                                        "
                                                    >
                                                        Correct<span
                                                            class="sr-only"
                                                        >
                                                            times for
                                                            {{ r.person }}</span
                                                        >
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                </OperationalTable>
                            </div>
                            <ul class="flex flex-col gap-2 lg:hidden">
                                <li
                                    v-for="r in attendance.review.rows"
                                    :key="r.key"
                                    class="rounded-[22px] bg-card p-4 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                                >
                                    <p class="font-semibold">{{ r.person }}</p>
                                    <StatusBadge
                                        v-if="r.week?.chip"
                                        status="week"
                                        :label="r.week.chip"
                                        :tone="weekTone(r.week.level)"
                                    />
                                    <p>{{ r.shift?.label ?? 'No shift' }}</p>
                                    <p class="tabular-nums">
                                        In {{ r.session?.in ?? '–' }} · Out
                                        {{ r.session?.out ?? '–'
                                        }}<span v-if="r.worked">
                                            · Worked {{ r.worked }}</span
                                        >
                                    </p>
                                    <div
                                        v-if="r.photos?.in || r.photos?.out"
                                        class="flex flex-col gap-2"
                                        data-test="review-card-photos"
                                    >
                                        <!-- One line each, named In and Out, so each Show or Hide belongs to its own press (Daniel). -->
                                        <div
                                            v-if="r.photos?.in"
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <span
                                                class="w-8 text-xs text-muted-foreground"
                                                >In</span
                                            >
                                            <ClockPhotoThumb
                                                :photo="r.photos.in"
                                                :name="`Clock-in photo of ${r.person}`"
                                            />
                                        </div>
                                        <div
                                            v-if="r.photos?.out"
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <span
                                                class="w-8 text-xs text-muted-foreground"
                                                >Out</span
                                            >
                                            <ClockPhotoThumb
                                                :photo="r.photos.out"
                                                :name="`Clock-out photo of ${r.person}`"
                                            />
                                        </div>
                                    </div>
                                    <p
                                        v-if="r.location?.in"
                                        class="text-xs text-muted-foreground"
                                    >
                                        Clock in: {{ r.location.in }}
                                    </p>
                                    <p
                                        v-if="r.location?.out"
                                        class="text-xs text-muted-foreground"
                                    >
                                        Clock out: {{ r.location.out }}
                                    </p>
                                    <p
                                        v-if="r.undoneLabel"
                                        class="text-xs text-muted-foreground"
                                        data-test="review-undone"
                                    >
                                        {{ r.undoneLabel }}
                                    </p>
                                    <div
                                        v-if="
                                            r.flags.length > 0 ||
                                            r.correctionWaiting
                                        "
                                        class="mt-1 flex flex-wrap gap-1"
                                    >
                                        <StatusBadge
                                            v-for="f in r.flags"
                                            :key="f.code"
                                            status="flag"
                                            :label="f.label"
                                            tone="warning"
                                        />
                                        <StatusBadge
                                            v-if="r.correctionWaiting"
                                            status="waiting"
                                            label="Correction waiting"
                                            tone="neutral"
                                        />
                                    </div>
                                    <Button
                                        v-if="r.overtimeChoice"
                                        variant="outline"
                                        class="mt-2 min-h-11 w-full"
                                        @click="openAskFor(r)"
                                    >
                                        Ask for overtime<span class="sr-only">
                                            for {{ r.person }}</span
                                        >
                                    </Button>
                                    <Button
                                        v-if="
                                            r.session &&
                                            !r.correctionWaiting &&
                                            attendance.review.settingsReady
                                        "
                                        variant="outline"
                                        class="mt-2 min-h-11 w-full"
                                        @click="openCorrection(r, true)"
                                    >
                                        Correct<span class="sr-only">
                                            times for {{ r.person }}</span
                                        >
                                    </Button>
                                </li>
                            </ul>
                            <p
                                v-if="reviewHasOthersPhotos"
                                class="text-xs text-muted-foreground"
                                data-test="review-photo-recorded"
                            >
                                Showing a photo is recorded.
                            </p>
                        </template>
                    </div>

                    <div
                        class="flex flex-col gap-2 rounded-[22px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                        data-test="pending-corrections"
                    >
                        <div class="flex items-center gap-2">
                            <h3
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                Corrections waiting
                            </h3>
                            <span
                                class="ml-auto rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                                >{{ attendance.review.pending.length }}</span
                            >
                        </div>
                        <p
                            v-if="attendance.review.pending.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            Nothing is waiting.
                        </p>
                        <ul v-else class="flex flex-col divide-y">
                            <li
                                v-for="c in attendance.review.pending"
                                :key="c.publicId"
                                class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
                            >
                                <div class="flex min-w-0 flex-col gap-1">
                                    <span class="font-medium"
                                        >{{ c.person }} · {{ c.dayLabel }} ·
                                        {{ c.branch }}</span
                                    >
                                    <span>{{ c.kindLabel }}</span>
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                        >{{ c.compare }}</span
                                    >
                                    <span class="text-muted-foreground">
                                        {{ c.reason
                                        }}<span v-if="c.note"
                                            >: {{ c.note }}</span
                                        ><span v-if="c.onBehalf">
                                            · Proposed by
                                            {{ c.proposedBy }}</span
                                        >
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <template v-if="c.canDecide">
                                        <Button
                                            variant="outline"
                                            class="min-h-11 sm:min-h-8"
                                            @click="openDecision(c, true)"
                                        >
                                            Approve<span class="sr-only">
                                                correction for
                                                {{ c.person }}</span
                                            >
                                        </Button>
                                        <Button
                                            variant="outline"
                                            class="min-h-11 sm:min-h-8"
                                            @click="openDecision(c, false)"
                                        >
                                            Reject<span class="sr-only">
                                                correction for
                                                {{ c.person }}</span
                                            >
                                        </Button>
                                    </template>
                                    <Button
                                        v-else-if="c.canCancel"
                                        variant="ghost"
                                        class="min-h-11 sm:min-h-8"
                                        :disabled="withdrawing !== ''"
                                        @click="cancelCorrection(c, true)"
                                    >
                                        Withdraw<span class="sr-only">
                                            correction for {{ c.person }}</span
                                        >
                                    </Button>
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground"
                                        >Someone else decides this one.</span
                                    >
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>
            </template>
        </section>

        <!-- HR-3b Overtime and Summary -->
        <OvertimeTab
            v-if="attendance.tab === 'overtime' && attendance.overtime"
            :data="attendance.overtime"
            :options="attendance.overtimeOptions"
            :error="errors.overtime"
        />
        <SummaryTab
            v-if="attendance.tab === 'summary' && attendance.summary"
            :data="attendance.summary"
        />

        <!-- Settings -->
        <section
            v-if="attendance.tab === 'settings' && attendance.settings"
            aria-label="Attendance settings"
            class="flex flex-col gap-4"
        >
            <PolicyCard title="Attendance settings">
                <PolicyTabs
                    v-model="settingsSection"
                    :options="settingsSections"
                    label="Attendance settings"
                    remember="hr-attendance-settings"
                    data-test="settings-sections"
                />
            </PolicyCard>
            <PolicyCard
                v-if="settingsSection === 'attendance'"
                title="Attendance"
                :sub="
                    attendance.settings.current
                        ? `In force since ${attendance.settings.current.effectiveFrom}.`
                        : undefined
                "
            >
                <template #actions
                    ><Button
                        class="min-h-11 sm:min-h-9"
                        @click="settingsOpen = true"
                        >Change settings</Button
                    ></template
                >
                <p
                    v-if="!attendance.settings.current"
                    class="text-sm text-muted-foreground"
                    data-test="settings-not-set"
                >
                    Attendance is not set up yet. The numbers below are
                    suggestions from the clinic HR proposal; nothing counts
                    until you save.
                </p>
                <PolicyFacts :facts="clockFacts" />
                <PolicyVersions
                    title="Saved versions"
                    :rows="
                        attendance.settings.history.map((v) => ({
                            id: v.id,
                            text: `From ${v.effectiveFrom}: ${v.summary}`,
                            by: v.by,
                        }))
                    "
                />
                <HrFormDialog
                    v-model:open="settingsOpen"
                    title="Change attendance settings"
                    :hero="{
                        label: 'Applies from',
                        value:
                            hrDate(settingsForm.effective_from) ||
                            'Choose a date',
                        detail: 'Past days keep the settings they had.',
                    }"
                >
                    <form
                        id="attendance-settings-form"
                        class="grid gap-4 sm:grid-cols-2"
                        data-test="settings-form"
                        @submit.prevent="
                            saveSettings(() => (settingsOpen = false))
                        "
                    >
                        <div class="grid content-start gap-1">
                            <Label for="grace-minutes">Grace minutes *</Label>
                            <Input
                                id="grace-minutes"
                                v-model="settingsForm.grace_minutes"
                                inputmode="numeric"
                                class="min-h-11 sm:min-h-9"
                                aria-describedby="grace-help"
                            />
                            <p
                                id="grace-help"
                                class="text-xs text-muted-foreground"
                            >
                                Minutes after the shift starts before a clock-in
                                counts as late, and before the end for leaving
                                early.
                            </p>
                            <InputError :message="errors.grace_minutes" />
                        </div>
                        <div class="grid content-start gap-1">
                            <Label for="forgotten-window"
                                >Forgotten clock-out after (minutes) *</Label
                            >
                            <Input
                                id="forgotten-window"
                                v-model="settingsForm.forgotten_window_minutes"
                                inputmode="numeric"
                                class="min-h-11 sm:min-h-9"
                                aria-describedby="forgotten-help"
                            />
                            <p
                                id="forgotten-help"
                                class="text-xs text-muted-foreground"
                            >
                                Minutes after the shift ends before "No
                                clock-out" shows. Nothing is closed
                                automatically.
                            </p>
                            <InputError
                                :message="errors.forgotten_window_minutes"
                            />
                        </div>
                        <div class="grid content-start gap-1">
                            <Label for="correction-days"
                                >Corrections up to (days back) *</Label
                            >
                            <Input
                                id="correction-days"
                                v-model="settingsForm.correction_days"
                                inputmode="numeric"
                                class="min-h-11 sm:min-h-9"
                                aria-describedby="correction-help"
                            />
                            <p
                                id="correction-help"
                                class="text-xs text-muted-foreground"
                            >
                                How far back staff may propose a corrected time.
                            </p>
                            <InputError :message="errors.correction_days" />
                        </div>
                        <div class="grid content-start gap-1">
                            <Label for="effective-from">Applies from *</Label>
                            <DateField
                                id="effective-from"
                                v-model="settingsForm.effective_from"
                                aria-describedby="effective-help"
                            />
                            <p
                                id="effective-help"
                                class="text-xs text-muted-foreground"
                            >
                                Past days keep the settings they had.
                            </p>
                            <InputError :message="errors.effective_from" />
                        </div>
                    </form>
                    <template #foot>
                        <Button
                            type="button"
                            variant="outline"
                            @click="settingsOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            form="attendance-settings-form"
                            :disabled="settingsForm.processing"
                            >{{
                                settingsForm.processing
                                    ? 'Saving…'
                                    : 'Save settings'
                            }}</Button
                        >
                    </template>
                </HrFormDialog>
            </PolicyCard>
            <OvertimeSettingsForm
                v-if="settingsSection === 'overtime'"
                :card="attendance.settings.overtime"
                :today="attendance.settings.today"
            />
            <LocationCheckSettings
                v-if="
                    settingsSection === 'location' &&
                    attendance.settings.location
                "
                :card="attendance.settings.location"
            />
            <PhotoStorageCard
                v-if="
                    settingsSection === 'photos' &&
                    attendance.settings.photoStorage
                "
                :card="attendance.settings.photoStorage"
            />
        </section>

        <!-- Clock out confirm (Daniel: only Clock out asks) -->
        <OperationalConfirmDialog
            v-model:open="undo.open"
            title="Undo your clock-out?"
            description="You stay clocked in from your clock-in. Clock out again when you leave; that takes a new photo."
            :hero="{
                label: 'Clock-out',
                value: attendance.my?.undo?.pressedAt,
                detail: 'Today',
            }"
            confirm-label="Undo clock-out"
            processing-label="Undoing…"
            :processing="undo.processing"
            :error="undo.error"
            @confirm="confirmUndo"
        >
            <template #icon>
                <Clock class="size-5" />
            </template>
        </OperationalConfirmDialog>

        <!-- Decision -->
        <OperationalConfirmDialog
            v-model:open="decision.open"
            :title="
                decision.approve
                    ? 'Approve this correction?'
                    : 'Reject this correction?'
            "
            :description="
                decision.approve
                    ? 'The hours change to the corrected times.'
                    : 'The staff member sees the reason you choose.'
            "
            :hero="{
                label: 'Time correction',
                value: decision.target?.compare,
                detail: decision.target
                    ? `${decision.target.person} · ${decision.target.dayLabel}`
                    : '',
            }"
            :destructive="!decision.approve"
            :confirm-label="
                decision.approve ? 'Approve correction' : 'Reject correction'
            "
            :processing-label="decision.approve ? 'Approving…' : 'Rejecting…'"
            :processing="decision.processing"
            :error="decision.error"
            @confirm="confirmDecision"
        >
            <template #icon>
                <CalendarCheck v-if="decision.approve" class="size-5" />
                <CalendarX v-else class="size-5" />
            </template>
            <p
                v-if="decision.approve && decision.target?.lockedMonth"
                class="text-sm"
                data-test="correction-locked-month"
            >
                {{ decision.target.lockedMonth }}'s payroll is already locked:
                after approving, add the hours on an adjustment run.
            </p>
            <div v-if="!decision.approve" class="grid gap-2">
                <Label for="decision-reason">Reason *</Label>
                <OperationalSelect
                    id="decision-reason"
                    v-model="decision.reason"
                    :options="attendance.rejectReasons"
                    label="Reason"
                    placeholder="Choose a reason"
                />
            </div>
        </OperationalConfirmDialog>

        <OvertimeAskSheet
            v-model:open="ask.open"
            :choices="ask.choices"
            :reasons="attendance.overtimeOptions.reasons"
            :session-id="ask.sessionId"
            :person="ask.person"
            :user-id="ask.userId"
            :from-review="ask.fromReview"
            :review-query="reviewQuery"
        />

        <!-- Correction sheet -->
        <Sheet v-model:open="correction.open">
            <SheetContent
                side="right"
                class="w-full gap-0 overflow-y-auto sm:max-w-lg"
                data-test="correction-sheet"
            >
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle>{{
                        correction.person
                            ? `Correct times for ${correction.person}`
                            : 'Correct my times'
                    }}</SheetTitle>
                    <SheetDescription class="sr-only"
                        >Someone else approves it. Your original presses stay on
                        record.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="correction-form"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                    @submit.prevent="sendCorrection"
                >
                    <ErrorState
                        v-if="correctionErrors.attendance"
                        :message="correctionErrors.attendance"
                    />
                    <!-- Owner picked C (9 Dec): Recorded → New tiles in the band, reasons as a tick list. -->
                    <div
                        class="flex flex-col gap-2 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        data-test="correction-band"
                    >
                        <p class="truncate text-[12.5px] text-white/85">
                            {{ correctionBandLine }}
                        </p>
                        <div
                            class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2"
                            aria-hidden="true"
                        >
                            <div
                                class="rounded-[16px] bg-white/[0.18] px-3 py-2"
                            >
                                <p class="text-xs text-white/80">Recorded</p>
                                <p
                                    class="truncate text-lg font-bold tabular-nums"
                                >
                                    {{ correctionTiles.recorded }}
                                </p>
                            </div>
                            <ArrowRight class="size-4 text-white/80" />
                            <div class="rounded-[16px] bg-white px-3 py-2">
                                <p class="text-xs text-[#0062cc]">New</p>
                                <p
                                    class="truncate text-lg font-bold text-[#0062cc] tabular-nums"
                                >
                                    {{ correctionTiles.next }}
                                </p>
                            </div>
                        </div>
                        <p
                            class="sr-only tabular-nums"
                            data-test="correction-compare"
                        >
                            {{ compareLine }}
                        </p>
                        <p class="flex flex-wrap gap-1.5">
                            <span
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >Someone else approves</span
                            >
                            <span
                                class="rounded-full bg-white/[0.18] px-2 py-px text-xs"
                                >Your original presses stay on record</span
                            >
                        </p>
                    </div>

                    <section
                        class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <div
                            v-if="
                                correction.fromReview &&
                                correction.sessionId === ''
                            "
                            class="grid gap-1.5"
                        >
                            <Label for="correction-person"
                                >Staff member *</Label
                            >
                            <OperationalSelect
                                id="correction-person"
                                v-model="correction.userId"
                                :options="staffOptions"
                                label="Staff member"
                                placeholder="Choose a staff member"
                            />
                            <InputError :message="correctionErrors.user_id" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="correction-kind"
                                ><span id="correction-kind-label"
                                    >What to correct *</span
                                ></Label
                            >
                            <div
                                id="correction-kind"
                                class="relative grid grid-cols-1 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                                role="group"
                                aria-labelledby="correction-kind-label"
                            >
                                <SlidingPill />
                                <Button
                                    v-for="k in kindOptions"
                                    :key="k.value"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="h-auto min-h-11 rounded-full whitespace-normal sm:min-h-8"
                                    :class="
                                        kindPill(correction.kind === k.value)
                                    "
                                    :aria-pressed="correction.kind === k.value"
                                    @click="
                                        correction.kind =
                                            k.value as typeof correction.kind
                                    "
                                    >{{ k.label }}</Button
                                >
                            </div>
                            <InputError
                                :message="
                                    correctionErrors.kind ??
                                    correctionErrors.session_id
                                "
                            />
                        </div>
                        <div class="grid gap-3">
                            <div
                                v-if="correction.kind !== 'set_out'"
                                class="grid gap-1.5"
                            >
                                <Label for="correction-in"
                                    >Clock-in date and time *</Label
                                >
                                <DateTimeField
                                    id="correction-in"
                                    v-model="correction.inTime"
                                />
                                <InputError
                                    :message="correctionErrors.in_time"
                                />
                            </div>
                            <div
                                v-if="correction.kind !== 'change_in'"
                                class="grid gap-1.5"
                            >
                                <Label for="correction-out"
                                    >Clock-out date and time *</Label
                                >
                                <DateTimeField
                                    id="correction-out"
                                    v-model="correction.outTime"
                                />
                                <InputError
                                    :message="correctionErrors.out_time"
                                />
                            </div>
                        </div>
                        <InputError :message="correctionErrors.branch_id" />
                    </section>

                    <section
                        class="flex flex-col gap-1 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <Label for="correction-reason"
                            ><span id="correction-reason-label"
                                >Reason *</span
                            ></Label
                        >
                        <div
                            id="correction-reason"
                            class="flex flex-col"
                            role="radiogroup"
                            aria-labelledby="correction-reason-label"
                            data-test="correction-reasons"
                        >
                            <button
                                v-for="r in attendance.reasons"
                                :key="r.value"
                                type="button"
                                role="radio"
                                class="flex min-h-11 items-center justify-between gap-3 border-b border-border/60 py-1 text-left text-sm last:border-b-0 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :aria-checked="correction.reason === r.value"
                                @click="correction.reason = String(r.value)"
                            >
                                <span
                                    :class="
                                        correction.reason === r.value
                                            ? 'font-semibold'
                                            : ''
                                    "
                                    >{{ r.label }}</span
                                >
                                <span
                                    class="size-[18px] shrink-0 rounded-full border-2"
                                    :class="
                                        correction.reason === r.value
                                            ? 'border-[5px] border-primary'
                                            : 'border-muted-foreground/50'
                                    "
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        <InputError :message="correctionErrors.reason_code" />
                    </section>

                    <section
                        class="flex flex-col gap-1.5 rounded-[18px] bg-muted/50 px-4 py-3"
                    >
                        <Label for="correction-note">Note</Label>
                        <Textarea
                            id="correction-note"
                            v-model="correction.note"
                            maxlength="200"
                            rows="3"
                            aria-describedby="correction-note-help"
                        />
                        <p
                            id="correction-note-help"
                            class="text-xs text-muted-foreground"
                        >
                            Do not write medical details here.
                        </p>
                        <InputError :message="correctionErrors.note" />
                    </section>
                </form>
                <div
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                    data-test="correction-foot"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="correction.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="correction-form"
                        class="min-h-11 flex-[2]"
                        :disabled="correction.processing"
                    >
                        {{
                            correction.processing
                                ? 'Sending…'
                                : 'Send for approval'
                        }}
                    </Button>
                </div>
            </SheetContent>
        </Sheet>
        <Dialog v-model:open="aboutPhotos">
            <DialogContent
                class="flex max-h-[90vh] max-w-[min(32rem,calc(100%-2rem))] flex-col p-0"
                :show-close-button="false"
                data-test="clock-photo-about-dialog"
            >
                <ClockPhotoNotice mode="info" @cancel="aboutPhotos = false" />
            </DialogContent>
        </Dialog>
    </div>
</template>
