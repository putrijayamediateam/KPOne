<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref, useTemplateRef } from 'vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import PeriodSwitch from '@/components/hr/roster/PeriodSwitch.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import type {
    Correction,
    ReviewData,
    Row,
} from '@/composables/hr/useAttendancePage';
import {
    dots,
    HR_CARD,
    HR_CHIP,
    HR_H2,
    HR_NOTE,
    HR_ROW,
    HR_TABLE,
    hrSwitch,
    SOFT_BUTTON,
} from '@/lib/hr-ui';
import AttendanceDayDialog from './AttendanceDayDialog.vue';
import { dayLook, isLate, otherFlags } from './day';
import GoToDay from './GoToDay.vue';
import SummaryTab from './SummaryTab.vue';
import TimeRequests from './TimeRequests.vue';
import type { OvertimeOptions, OvertimeTabData, SummaryTabData } from './types';

/**
 * The clinic's attendance on one page (owner, 28 Dec 2026, prototype Idea 22): the day's people with what needs a
 * decision, and the same card by week or month. The old Review, Overtime and Summary addresses all open it.
 */
const props = defineProps<{
    review: ReviewData;
    overtime: OvertimeTabData;
    summary: SummaryTabData | null;
    options: OvertimeOptions;
    /** The part a link asked for. */
    show: 'decide' | 'decided' | null;
    othersPhotos: boolean;
    error?: string;
}>();
const emit = defineEmits<{
    correct: [row: Row];
    addDay: [];
    askOvertime: [row: Row];
    decide: [correction: Correction, approve: boolean];
    withdraw: [correction: Correction];
}>();

const visit = (params: Record<string, string | number | undefined>) =>
    router.get('/hr/attendance', params, { preserveScroll: true });
const day = (params: Record<string, string | number | undefined>) =>
    visit({
        tab: 'review',
        branch: props.review.branch?.id,
        date: props.review.date ?? undefined,
        ...params,
    });
const setView = (view: 'Day' | 'Week' | 'Month') =>
    view === 'Day'
        ? day({ date: undefined })
        : visit({
              tab: 'summary',
              branch: props.summary?.branch?.id ?? props.review.branch?.id,
              period: view.toLowerCase(),
              date: props.summary?.date ?? props.review.date ?? undefined,
          });
const view = computed(() =>
    !props.summary ? 'Day' : props.summary.period === 'week' ? 'Week' : 'Month',
);
const branchPills = computed(
    () => props.review.branches.length > 1 && props.review.branches.length <= 4,
);

type Shown = 'all' | 'out' | 'late' | 'in' | 'done' | 'decide' | 'decided';
const shown = ref<Shown>(props.show ?? 'all');
const requests = computed(
    () => shown.value === 'decide' || shown.value === 'decided',
);
const IS: Record<'all' | 'out' | 'late' | 'in' | 'done', (r: Row) => boolean> =
    {
        all: () => true,
        out: (r) => ['no_clock_in', 'not_yet', 'later'].includes(r.state ?? ''),
        late: isLate,
        in: (r) => ['working', 'no_clock_out'].includes(r.state ?? ''),
        done: (r) => r.state === 'done',
    };
const count = (key: keyof typeof IS) =>
    props.review.rows.filter(IS[key]).length;
const waiting = computed(
    () => props.review.pending.length + props.overtime.pending.length,
);
const pills = computed(() => [
    {
        value: 'all',
        label: props.review.isToday ? 'Today' : 'Everyone',
        count: props.review.rows.length + props.review.away.length,
    },
    {
        value: 'out',
        label: props.review.isToday ? 'Not in yet' : 'No clock-in',
        count: count('out'),
    },
    { value: 'late', label: 'Late', count: count('late') },
    {
        value: 'in',
        label: props.review.isToday ? 'Working' : 'Still clocked in',
        count: count('in'),
    },
    { value: 'done', label: 'Done', count: count('done') },
    {
        value: 'decide',
        label: 'To decide',
        count: waiting.value,
        due: waiting.value > 0,
    },
    {
        value: 'decided',
        label: 'Decided',
        count: props.review.decided.length + props.overtime.decided.length,
    },
]);
const noClockIn = computed(
    () => props.review.rows.filter((r) => r.state === 'no_clock_in').length,
);
const tiles = computed(() => [
    {
        label: 'On the roster',
        value: new Set(
            props.review.rows.filter((r) => r.shift).map((r) => r.userId),
        ).size,
        tone: '',
    },
    {
        label: props.review.isToday ? 'Clocked in now' : 'Still clocked in',
        value: count('in'),
        tone: '',
    },
    {
        label: props.review.isToday ? 'Late today' : 'Late',
        value: count('late'),
        tone: 'text-warning',
    },
    {
        label: 'No clock-in',
        value: noClockIn.value,
        tone: 'text-destructive',
    },
    {
        label: 'To decide, all branches',
        value: waiting.value,
        tone: 'text-warning',
    },
]);

// Red first, then amber, then everyone else in roster order.
const urgency = (r: Row) =>
    ({ red: 0, amber: 1 })[dayLook(r, !!props.review.isToday).tone as string] ??
    2;
const people = computed(() =>
    requests.value
        ? []
        : props.review.rows
              .filter(IS[shown.value as keyof typeof IS])
              .sort((a, b) => urgency(a) - urgency(b)),
);
const away = computed(() => (shown.value === 'all' ? props.review.away : []));

const correctionOf = (r: Row) =>
    props.review.pending.find((c) =>
        r.session
            ? c.sessionId === r.session.publicId
            : !c.sessionId && c.userId === r.userId && c.date === r.date,
    );
const overtimeOf = (r: Row) =>
    r.session
        ? props.overtime.pending.find(
              (o) => o.sessionId === r.session?.publicId,
          )
        : undefined;
const requestOf = (r: Row) => correctionOf(r) ?? overtimeOf(r);
const small = (r: Row) =>
    dots(
        ...otherFlags(r, !!props.review.isToday),
        correctionOf(r) && 'Correction waiting',
        overtimeOf(r) && 'Overtime waiting',
        r.week?.chip,
    );
/** A day the server lets HR correct: a clocked one, or a finished shift with no clock time at all. */
const fixable = (r: Row) =>
    !!props.review.settingsReady &&
    !correctionOf(r) &&
    (!!r.session || (r.state === 'no_clock_in' && !r.time));

const list = useTemplateRef<InstanceType<typeof TimeRequests>>('list');
const openDay = ref(false);
const chosen = ref<Row | null>(null);
const showDay = (r: Row) => {
    chosen.value = r;
    openDay.value = true;
};
const reviewRequest = (r: Row) => {
    const request = requestOf(r);

    if (request) {
        openDay.value = false;
        list.value?.show(request);
    }
};
</script>

<template>
    <EmptyState
        v-if="!review.branch"
        title="No active branch."
        description="Add a branch first."
    />
    <template v-else>
        <dl
            class="grid grid-cols-2 gap-3 lg:grid-cols-5"
            data-test="attendance-figures"
        >
            <div
                v-for="t in tiles"
                :key="t.label"
                :class="HR_CARD"
                class="px-4 py-3.5 max-lg:last:col-span-2"
            >
                <dt class="text-[12.5px] text-muted-foreground">
                    {{ t.label }}
                </dt>
                <dd
                    class="text-[24px] leading-tight font-semibold tracking-[-0.02em] tabular-nums"
                    :class="t.value > 0 && t.tone"
                >
                    {{ t.value }}
                </dd>
            </div>
        </dl>

        <template v-if="view === 'Day' && !requests">
            <PolicyTabs
                v-if="branchPills"
                :model-value="String(review.branch.id)"
                :options="
                    review.branches.map((b) => ({
                        value: String(b.id),
                        label: b.name,
                    }))
                "
                label="Branch"
                remember="hr-attendance-review-branch"
                data-test="review-branch-pills"
                @update:model-value="(v: string) => day({ branch: v })"
            />
            <div
                v-else-if="review.branches.length > 1"
                class="grid w-full gap-1 sm:w-56"
            >
                <Label for="review-branch" class="sr-only">Branch</Label>
                <OperationalSelect
                    id="review-branch"
                    :model-value="review.branch.id"
                    :options="
                        review.branches.map((b) => ({
                            value: b.id,
                            label: b.name,
                        }))
                    "
                    label="Branch"
                    @update:model-value="(v) => day({ branch: v })"
                />
            </div>
        </template>

        <section
            :class="HR_CARD"
            class="flex flex-col gap-3.5 p-[18px]"
            aria-labelledby="team-title"
            data-test="team-attendance"
        >
            <div class="flex flex-wrap items-center gap-2">
                <div class="mr-auto min-w-0">
                    <h2 id="team-title" :class="HR_H2">
                        {{
                            summary
                                ? dots(
                                      summary.branch?.name,
                                      summary.periodLabel,
                                  )
                                : requests
                                  ? 'Corrections and overtime'
                                  : review.dateLabel
                        }}
                    </h2>
                    <p
                        v-if="requests && overtime.summary !== '0 waiting'"
                        class="text-[12.5px] text-muted-foreground"
                        data-test="overtime-summary"
                    >
                        Overtime: {{ overtime.summary }}
                    </p>
                    <p
                        v-else-if="!requests"
                        class="sr-only"
                        data-test="review-summary"
                    >
                        {{ review.summary }}
                    </p>
                </div>
                <div
                    v-if="!requests"
                    class="flex gap-1.5"
                    role="group"
                    aria-label="Show by"
                >
                    <Button
                        v-for="v in ['Day', 'Week', 'Month'] as const"
                        :key="v"
                        variant="ghost"
                        :class="hrSwitch(view === v)"
                        :aria-pressed="view === v"
                        @click="setView(v)"
                        >{{ v }}</Button
                    >
                </div>
                <template v-if="shown === 'decided'">
                    <PeriodSwitch
                        period="month"
                        :label="overtime.monthLabel"
                        @previous="
                            day({ show: 'decided', month: overtime.prevMonth })
                        "
                        @next="
                            day({ show: 'decided', month: overtime.nextMonth })
                        "
                        @current="day({ show: 'decided' })"
                    />
                </template>
                <template v-else-if="view === 'Day' && !requests">
                    <Button
                        variant="outline"
                        size="icon"
                        :class="SOFT_BUTTON"
                        aria-label="Previous day"
                        @click="day({ date: review.prevDate })"
                        ><ChevronLeft class="size-4" aria-hidden="true"
                    /></Button>
                    <Button
                        variant="outline"
                        size="icon"
                        :class="SOFT_BUTTON"
                        aria-label="Next day"
                        @click="day({ date: review.nextDate })"
                        ><ChevronRight class="size-4" aria-hidden="true"
                    /></Button>
                    <GoToDay
                        :date="review.date ?? ''"
                        @go="(d) => day({ date: d })"
                    />
                    <Button
                        variant="outline"
                        :class="SOFT_BUTTON"
                        :disabled="!review.settingsReady"
                        data-test="review-add-day"
                        @click="emit('addDay')"
                        >Add a forgotten day</Button
                    >
                </template>
            </div>

            <SummaryTab v-if="summary" :data="summary" />
            <template v-else>
                <PolicyTabs
                    :model-value="shown"
                    :options="pills"
                    label="Show people"
                    remember="hr-attendance-show"
                    @update:model-value="(v: string) => (shown = v as Shown)"
                />
                <p
                    v-if="!review.settingsReady && !requests"
                    class="text-[13px] text-muted-foreground"
                >
                    Attendance is not set up yet. Times are shown without flags.
                </p>
                <EmptyState
                    v-if="!requests && people.length + away.length === 0"
                    :title="
                        shown === 'all'
                            ? 'No shifts or clock times on this day.'
                            : 'Nobody here.'
                    "
                    :description="
                        shown === 'all'
                            ? 'Approved shifts and clock times for this branch appear here.'
                            : ''
                    "
                />
                <OperationalTable
                    v-else-if="!requests"
                    label="Roster against attendance"
                    :columns="7"
                    fit
                    min-width="860px"
                    :class="HR_TABLE"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Staff</th>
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
                            v-for="r in people"
                            :key="r.key"
                            class="cursor-pointer"
                            data-test="review-row"
                            @click="showDay(r)"
                        >
                            <td>
                                <button
                                    type="button"
                                    class="cursor-pointer text-left font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    @click.stop="showDay(r)"
                                >
                                    {{ r.person }}
                                </button>
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{ r.role }}</span
                                >
                            </td>
                            <td class="tabular-nums">
                                {{ r.shift?.label ?? '–' }}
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
                                            dayLook(r, !!review.isToday).tone
                                        ]
                                    "
                                    >{{
                                        dayLook(r, !!review.isToday).text
                                    }}</span
                                >
                                <span
                                    v-if="small(r)"
                                    class="mt-0.5 block text-[12.5px] text-muted-foreground"
                                    >{{ small(r) }}</span
                                >
                            </td>
                            <td
                                class="tabular-nums"
                                :class="
                                    r.state === 'no_clock_in' &&
                                    r.time &&
                                    'font-semibold text-destructive'
                                "
                            >
                                {{ r.time ?? '–' }}
                            </td>
                            <td class="text-right">
                                <Button
                                    v-if="requestOf(r)?.canDecide"
                                    :class="HR_ROW"
                                    @click.stop="reviewRequest(r)"
                                    >Review<span class="sr-only">
                                        the request of {{ r.person }}</span
                                    ></Button
                                >
                                <Button
                                    v-else-if="
                                        dayLook(r, !!review.isToday).tone ===
                                            'red' && fixable(r)
                                    "
                                    variant="outline"
                                    :class="HR_ROW"
                                    @click.stop="emit('correct', r)"
                                    >Correct<span class="sr-only">
                                        times for {{ r.person }}</span
                                    ></Button
                                >
                            </td>
                        </tr>
                        <tr v-for="p in away" :key="`away-${p.userId}`">
                            <td>
                                <span class="font-semibold">{{
                                    p.person
                                }}</span>
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{ p.role }}</span
                                >
                            </td>
                            <td>–</td>
                            <td>–</td>
                            <td>–</td>
                            <td>
                                <span :class="HR_CHIP.grey">On leave</span>
                            </td>
                            <td>–</td>
                            <td></td>
                        </tr>
                    </template>
                </OperationalTable>
                <p
                    v-if="!requests && othersPhotos"
                    :class="HR_NOTE"
                    data-test="review-photo-recorded"
                >
                    Showing a photo is recorded.
                </p>
                <TimeRequests
                    ref="list"
                    :view="requests ? (shown as 'decide' | 'decided') : null"
                    :data="overtime"
                    :pending="review.pending"
                    :decided="review.decided"
                    :options="options"
                    :error="error"
                    :query="{
                        review_branch: review.branch.id,
                        review_date: review.date ?? undefined,
                    }"
                    @decide="(c, approve) => emit('decide', c, approve)"
                    @withdraw="(c) => emit('withdraw', c)"
                />
            </template>
        </section>

        <AttendanceDayDialog
            v-if="chosen"
            v-model:open="openDay"
            :row="chosen"
            :day="review.dateLabel ?? ''"
            :today="!!review.isToday"
            :waiting="small(chosen)"
            :request="!!requestOf(chosen)"
            :fixable="fixable(chosen)"
            :ask="!!chosen.overtimeChoice"
            @request="reviewRequest(chosen)"
            @correct="
                openDay = false;
                emit('correct', chosen);
            "
            @ask-overtime="
                openDay = false;
                emit('askOvertime', chosen);
            "
        />
    </template>
</template>
