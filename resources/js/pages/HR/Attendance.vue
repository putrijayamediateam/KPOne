<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, CalendarCheck, CalendarX, Clock } from '@lucide/vue';
import { computed, ref } from 'vue';
import AttendanceDayDialog from '@/components/hr/attendance/AttendanceDayDialog.vue';
import ClockPhotoNotice from '@/components/hr/attendance/ClockPhotoNotice.vue';
import { dayLook, otherFlags } from '@/components/hr/attendance/day';
import LocationCheckSettings from '@/components/hr/attendance/LocationCheckSettings.vue';
import OvertimeAskSheet from '@/components/hr/attendance/OvertimeAskSheet.vue';
import OvertimeSettingsForm from '@/components/hr/attendance/OvertimeSettingsForm.vue';
import PhotoStorageCard from '@/components/hr/attendance/PhotoStorageCard.vue';
import TeamAttendance from '@/components/hr/attendance/TeamAttendance.vue';
import TimeRequests from '@/components/hr/attendance/TimeRequests.vue';
import type {
    LocationCheckCard,
    PhotoStorageCard as PhotoStorageData,
    MyOvertime,
    OvertimeOptions,
    OvertimeSettingsCard,
    OvertimeTabData,
    SummaryTabData,
} from '@/components/hr/attendance/types';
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
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useAttendancePage } from '@/composables/hr/useAttendancePage';
import type {
    Tab,
    Option,
    Row,
    Correction,
    ReviewData,
} from '@/composables/hr/useAttendancePage';
import {
    dots,
    HR_CARD,
    HR_CHIP,
    HR_H2,
    HR_ROW,
    HR_TABLE,
    hrDate,
} from '@/lib/hr-ui';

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
        /** The list of the team page a link asked for. */
        show: 'decide' | 'decided' | null;
        review: ReviewData | null;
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
    reviewQuery,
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
    staffOptions,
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
        next:
            correction.inTime || correction.outTime
                ? `${formatLocal(correction.inTime) || '…'} – ${formatLocal(correction.outTime) || '…'}`
                : '–',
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

const HR_STATE = 'text-[24px] leading-tight font-semibold tracking-[-0.02em]';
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
const mySmall = (r: Row) =>
    dots(
        ...otherFlags(r, r.date === myToday.value),
        r.correctionWaiting && 'Correction waiting',
    );
const myFixable = (r: Row) =>
    !!r.session && !r.correctionWaiting && !!props.attendance.my?.settingsReady;
const myDayOpen = ref(false);
const myDay = ref<Row | null>(null);
const showMyDay = (r: Row) => {
    myDay.value = r;
    myDayOpen.value = true;
};
const overtimeEmpty = computed(() => {
    const overtime = props.attendance.my?.overtime;

    return !overtime?.ready
        ? 'Overtime is not set up yet. HR will tell you when it is.'
        : overtime.eligible
          ? 'On a day you worked past your roster, press Ask for overtime on that day.'
          : 'Your role cannot claim overtime. Ask HR if this is wrong.';
});
const myMonth = computed(() => {
    const f = props.attendance.my?.overtime.month.figures;

    return f
        ? [
              ['Rostered', f.rostered],
              ['Worked', f.worked],
              ['Late', f.late],
              ['Left early', f.leftEarly],
              ['No clock-in', f.noClockIn],
              ['No clock-out', f.noClockOut],
              ['Overtime approved', f.overtime],
          ]
        : [];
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
        class="flex flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7"
        data-test="hr-attendance"
    >
        <!-- prettier-ignore -->
        <h1 class="text-[26px] font-semibold tracking-[-0.02em]">Attendance</h1>
        <p class="-mt-2 text-[13px] text-muted-foreground">
            <template v-if="attendance.tab === 'my'"
                >Your clock times, corrections and overtime.</template
            ><template v-else
                >Who is in, who is late and what needs a decision, on one
                page.</template
            >
        </p>
        <HrHubTabs
            hub="time"
            current="attendance"
            :own="attendance.tab === 'my'"
        />
    </header>
    <div
        class="flex w-full flex-col gap-4 px-4 py-4 md:px-5"
        :class="attendance.tab !== 'settings' && 'lg:px-7'"
    >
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

            <div
                :class="HR_CARD"
                class="flex flex-wrap items-start justify-between gap-x-6 gap-y-4 px-[22px] py-5"
                data-test="clock-card"
            >
                <div class="flex min-w-0 flex-1 basis-80 flex-col gap-1.5">
                    <p class="text-[13px] text-muted-foreground">
                        {{
                            dots(
                                serverDate,
                                attendance.my.branch?.name,
                                attendance.my.todayShift
                                    ? `Today: ${attendance.my.todayShift}`
                                    : 'No approved shift today.',
                            )
                        }}
                    </p>
                    <p
                        v-if="attendance.my.state === 'out'"
                        :class="HR_STATE"
                        data-test="not-clocked-in"
                    >
                        Not clocked in
                    </p>
                    <p
                        v-if="
                            attendance.my.state === 'in' &&
                            attendance.my.clockedInLabel
                        "
                        :class="HR_STATE"
                        data-test="clocked-in"
                    >
                        {{ attendance.my.clockedInLabel }}
                    </p>
                    <p
                        v-if="attendance.my.state === 'done'"
                        :class="HR_STATE"
                        data-test="done-today"
                    >
                        {{ attendance.my.doneLabel }}
                    </p>
                    <p
                        class="text-[13px] text-muted-foreground tabular-nums"
                        data-test="server-time"
                    >
                        Server time {{ serverTime }}
                    </p>
                    <!-- Me shows no clock without an active branch, so a person still clocked in with none is pointed to a
                     correction instead of a link that leads nowhere (Suresh, m1). -->
                    <p
                        v-if="
                            attendance.my.state === 'in' &&
                            !attendance.my.branch
                        "
                        class="text-[13px] text-muted-foreground"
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
                        <p class="text-[13px] text-muted-foreground">
                            Clocked out by mistake? You can undo this until
                            {{ attendance.my.undo.until }}.
                        </p>
                    </div>
                    <InputError :message="errors.clock" />
                    <p
                        v-if="
                            attendance.my.state === 'out' &&
                            attendance.my.refusal &&
                            !errors.clock
                        "
                        class="text-[13px] text-muted-foreground"
                        data-test="clock-refusal"
                    >
                        {{ attendance.my.refusal }}
                    </p>
                    <template v-if="clockNotes">
                        <p
                            v-if="!attendance.my.settingsReady"
                            class="text-[13px] text-muted-foreground"
                        >
                            Attendance is not set up yet. Your times are still
                            recorded; late and early flags start once HR saves
                            the settings.
                        </p>
                        <p
                            v-if="attendance.my.staleLabel"
                            class="text-[13px] text-muted-foreground"
                            data-test="stale"
                        >
                            {{ attendance.my.staleLabel }}
                        </p>
                    </template>
                </div>
                <div class="flex flex-wrap items-center gap-2 max-sm:w-full">
                    <Button
                        v-if="
                            attendance.my.settingsReady && attendance.my.branch
                        "
                        variant="outline"
                        class="min-h-11 max-sm:w-full"
                        data-test="add-day"
                        @click="openForgottenDay(false)"
                    >
                        Add a day I forgot to clock
                    </Button>
                    <!-- One Clock in (owner, 18 Nov 2026): every press is on Me, with the photo and any location check. -->
                    <Button
                        v-if="
                            attendance.my.state === 'out' &&
                            attendance.my.canPress
                        "
                        as-child
                        class="min-h-11 max-sm:w-full"
                    >
                        <Link :href="clockOnMe" data-test="clock-in-on-me"
                            >Clock in on My day
                            <ArrowRight class="size-4" aria-hidden="true"
                        /></Link>
                    </Button>
                    <Button
                        v-else-if="
                            attendance.my.state === 'in' && attendance.my.branch
                        "
                        as-child
                        class="min-h-11 max-sm:w-full"
                    >
                        <Link :href="clockOnMe" data-test="clock-out-on-me"
                            >Clock out on My day
                            <ArrowRight class="size-4" aria-hidden="true"
                        /></Link>
                    </Button>
                </div>
                <!-- What each press records (HR-PHOTO), beside the location note where the branch checks location. -->
                <div
                    class="flex w-full flex-col gap-1 border-t border-border/60 pt-3 text-[12.5px] text-muted-foreground"
                >
                    <!-- HR month dry run S1 (owner, 16 Nov 2026): the break comes off the worked time, so nobody clocks out for it. -->
                    <p
                        v-if="attendance.my.todayHasBreak"
                        data-test="break-line"
                    >
                        Stay clocked in for your break; KPJaya takes the
                        rostered break off.
                    </p>
                    <p data-test="privacy-line">
                        KPJaya records the time and a photo of you at each
                        press. HR can see it. Kept for 7 years.
                        <button
                            type="button"
                            class="font-semibold text-primary underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-sm:min-h-11"
                            data-test="clock-photo-about"
                            @click="aboutPhotos = true"
                        >
                            About clock-in photos
                        </button>
                    </p>
                    <p v-if="attendance.my.location" data-test="location-note">
                        This branch checks your location when you press, so turn
                        on location to clock in. Only inside, outside or not
                        available is kept, never where you are.
                    </p>
                    <p
                        v-if="attendance.my.location?.lastResult"
                        data-test="location-last"
                    >
                        {{ attendance.my.location.lastResult }}
                    </p>
                    <p v-if="attendance.my.state !== 'out'">
                        Signed in as {{ userName }}. Sign out if this is a
                        shared computer.
                    </p>
                </div>
            </div>

            <div
                :class="HR_CARD"
                class="flex flex-col gap-3 p-[18px]"
                data-test="my-week"
            >
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <div class="mr-auto">
                        <h3 :class="HR_H2">This week</h3>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{ attendance.my.weekLabel }}
                        </p>
                    </div>
                    <p
                        class="flex flex-wrap items-center gap-2 text-[13.5px]"
                        data-test="week-hours"
                    >
                        <span class="font-semibold tabular-nums"
                            >{{ attendance.my.overtime.weekHours.label }} this
                            week</span
                        >
                        <span
                            v-if="attendance.my.overtime.weekHours.chip"
                            :class="HR_CHIP.amber"
                            >{{ attendance.my.overtime.weekHours.chip }}</span
                        >
                    </p>
                </div>
                <!-- Earlier days that need a clock-out time -->
                <ul
                    v-if="attendance.my.attention.length > 0"
                    class="flex flex-col gap-2 rounded-[12px] bg-warning-wash px-3.5 py-2.5"
                    data-test="attention"
                >
                    <li
                        v-for="r in attendance.my.attention"
                        :key="r.key"
                        class="flex flex-wrap items-center justify-between gap-2 text-[13px] text-warning"
                    >
                        <span
                            >{{ r.dateLabel }} · Clocked in at
                            {{ r.session?.in }}, no clock-out</span
                        >
                        <Button
                            variant="outline"
                            :class="HR_ROW"
                            @click="openCorrection(r)"
                        >
                            Add clock-out time<span class="sr-only">
                                for {{ r.dateLabel }}</span
                            >
                        </Button>
                    </li>
                </ul>
                <EmptyState
                    v-if="attendance.my.week.length === 0"
                    title="No shifts or clock times this week yet."
                    description="Your approved shifts and clock times appear here."
                />
                <OperationalTable
                    v-else
                    label="My week"
                    :columns="7"
                    fit
                    min-width="820px"
                    :class="HR_TABLE"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Day</th>
                            <th scope="col">Shift</th>
                            <th scope="col">In</th>
                            <th scope="col">Out</th>
                            <th scope="col">Status</th>
                            <th scope="col">Time at work</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="r in attendance.my.week"
                            :key="r.key"
                            class="cursor-pointer"
                            :aria-current="
                                r.date === myToday ? 'date' : undefined
                            "
                            @click="showMyDay(r)"
                        >
                            <td>
                                <button
                                    type="button"
                                    class="cursor-pointer text-left font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    @click.stop="showMyDay(r)"
                                >
                                    {{ r.dateLabel }}
                                </button>
                                <span
                                    v-if="r.date === myToday"
                                    class="block text-[12.5px] text-primary"
                                    >Today</span
                                >
                            </td>
                            <td class="tabular-nums">
                                {{ r.shift?.label ?? '–' }}
                                <span
                                    v-if="r.shift"
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{ r.shift.branch }}</span
                                >
                            </td>
                            <td class="tabular-nums">
                                {{ r.session?.in ?? '–' }}
                            </td>
                            <td class="tabular-nums">
                                {{ r.session?.out ?? '–' }}
                            </td>
                            <td>
                                <span
                                    :class="
                                        HR_CHIP[
                                            dayLook(r, r.date === myToday).tone
                                        ]
                                    "
                                    >{{
                                        dayLook(r, r.date === myToday).text
                                    }}</span
                                >
                                <span
                                    v-if="mySmall(r)"
                                    class="mt-0.5 block text-[12.5px] text-muted-foreground"
                                    >{{ mySmall(r) }}</span
                                >
                            </td>
                            <td class="tabular-nums">{{ r.time ?? '–' }}</td>
                            <td class="text-right">
                                <Button
                                    v-if="choiceFor(r) && r.session"
                                    variant="outline"
                                    :class="HR_ROW"
                                    data-test="ask-overtime"
                                    @click.stop="openAsk(r.session.publicId)"
                                >
                                    Ask for overtime<span class="sr-only">
                                        for {{ r.dateLabel }}</span
                                    >
                                </Button>
                                <Button
                                    v-else-if="myFixable(r)"
                                    variant="outline"
                                    :class="HR_ROW"
                                    @click.stop="openCorrection(r)"
                                >
                                    {{
                                        r.needsClockOut
                                            ? 'Add clock-out time'
                                            : 'Correct'
                                    }}<span class="sr-only">
                                        for {{ r.dateLabel }}</span
                                    >
                                </Button>
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </div>

            <div :class="HR_CARD" class="flex flex-col gap-3 p-[18px]">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 :class="HR_H2">My corrections and overtime</h3>
                    <Button
                        v-if="
                            attendance.my.overtime.eligible &&
                            attendance.my.overtime.choices.length > 0
                        "
                        variant="outline"
                        class="min-h-11 sm:min-h-9"
                        data-test="overtime-days"
                        @click="
                            openAsk(attendance.my.overtime.choices[0].sessionId)
                        "
                    >
                        Ask for overtime
                    </Button>
                </div>
                <TimeRequests
                    view="mine"
                    :data="{
                        ready: true,
                        month: '',
                        monthLabel: '',
                        pending: [],
                        decided: attendance.my.overtime.requests,
                    }"
                    :pending="[]"
                    :decided="attendance.my.corrections"
                    :options="attendance.overtimeOptions"
                    :error="errors.overtime"
                    :empty="overtimeEmpty"
                    :query="{ tab: 'my' }"
                    @withdraw="(c) => cancelCorrection(c)"
                />
            </div>

            <div
                :class="HR_CARD"
                class="flex flex-col gap-3 p-[18px]"
                data-test="my-month"
            >
                <div>
                    <h3 :class="HR_H2">My month</h3>
                    <p class="text-[12.5px] text-muted-foreground">
                        {{ attendance.my.overtime.month.label }}
                    </p>
                </div>
                <dl
                    class="grid grid-cols-2 gap-2 sm:grid-cols-4 xl:grid-cols-7"
                >
                    <div
                        v-for="[label, value] in myMonth"
                        :key="label"
                        class="min-w-0 rounded-[14px] bg-muted/60 px-3 py-2.5"
                    >
                        <dt class="text-xs text-muted-foreground">
                            {{ label }}
                        </dt>
                        <dd class="text-[14px] font-semibold tabular-nums">
                            {{ value }}
                        </dd>
                    </div>
                </dl>
            </div>

            <AttendanceDayDialog
                v-if="myDay"
                v-model:open="myDayOpen"
                :row="myDay"
                :day="attendance.my.branch?.name ?? ''"
                :today="myDay.date === myToday"
                :waiting="mySmall(myDay)"
                :request="false"
                :fixable="myFixable(myDay)"
                :ask="!!choiceFor(myDay)"
                @correct="
                    myDayOpen = false;
                    openCorrection(myDay);
                "
                @ask-overtime="
                    myDayOpen = false;
                    openAsk(myDay.session?.publicId ?? '');
                "
            />
        </section>

        <TeamAttendance
            v-if="attendance.review && attendance.overtime"
            :review="attendance.review"
            :overtime="attendance.overtime"
            :summary="attendance.summary"
            :options="attendance.overtimeOptions"
            :show="attendance.show"
            :others-photos="reviewHasOthersPhotos"
            :error="errors.overtime"
            @correct="(row) => openCorrection(row, true)"
            @add-day="openForgottenDay(true)"
            @ask-overtime="openAskFor"
            @decide="openDecision"
            @withdraw="(c) => cancelCorrection(c, true)"
        />

        <!-- Settings -->
        <section
            v-if="attendance.tab === 'settings' && attendance.settings"
            aria-label="Attendance settings"
            class="flex flex-col gap-4"
        >
            <PolicyTabs
                v-model="settingsSection"
                :options="settingsSections"
                label="Attendance settings"
                remember="hr-attendance-settings"
                data-test="settings-sections"
            />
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

        <HrFormDialog
            v-model:open="correction.open"
            :title="
                correction.person
                    ? `Correct times for ${correction.person}`
                    : correction.fromReview
                      ? 'Add a forgotten day'
                      : 'Correct my times'
            "
            :hero="{
                label: correctionBandLine,
                value: `${correctionTiles.recorded} → ${correctionTiles.next}`,
                detail: correction.fromReview
                    ? 'The original presses stay on record.'
                    : 'HR approves it. Your original presses stay on record.',
            }"
            data-test="correction-dialog"
        >
            <p class="sr-only tabular-nums" data-test="correction-compare">
                {{ compareLine }}
            </p>
            <form
                id="correction-form"
                class="flex flex-col gap-4"
                @submit.prevent="sendCorrection"
            >
                <ErrorState
                    v-if="correctionErrors.attendance"
                    :message="correctionErrors.attendance"
                />
                <section class="flex flex-col gap-3">
                    <div
                        v-if="correction.fromReview && correction.person === ''"
                        class="grid gap-1.5"
                    >
                        <Label for="correction-person">Staff member *</Label>
                        <OperationalSelect
                            id="correction-person"
                            v-model="correction.userId"
                            :options="staffOptions"
                            label="Staff member"
                            placeholder="Choose a staff member"
                        />
                        <InputError :message="correctionErrors.user_id" />
                    </div>
                    <div v-if="kindOptions.length > 1" class="grid gap-1.5">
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
                                :class="kindPill(correction.kind === k.value)"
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
                            <InputError :message="correctionErrors.in_time" />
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
                            <InputError :message="correctionErrors.out_time" />
                        </div>
                    </div>
                    <InputError :message="correctionErrors.branch_id" />
                </section>

                <section class="flex flex-col gap-1">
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

                <section class="flex flex-col gap-1.5">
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
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="correction.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="correction-form"
                    :disabled="correction.processing"
                    >{{
                        correction.processing ? 'Sending…' : 'Send for approval'
                    }}</Button
                >
            </template>
        </HrFormDialog>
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
