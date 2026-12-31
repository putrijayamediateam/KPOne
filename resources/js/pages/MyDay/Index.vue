<script setup lang="ts">
// My day, design A (owner, 31 Dec 2026): what to do now, the branch in one card, my routine and my week. Every row and number comes
// from the server behind its own permission. Clock in is a button only; nobody is stopped here to clock in.
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck,
    Banknote,
    CalendarDays,
    CalendarX2,
    Clock,
    FileText,
    Package,
    Phone,
    Pill,
    QrCode,
    Receipt,
    Stamp,
    Stethoscope,
    Thermometer,
    UsersRound,
    Wallet,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import MyDayNow from '@/components/MyDayNow.vue';
import type { Now } from '@/components/MyDayNow.vue';
import MyRoutine from '@/components/MyRoutine.vue';
import RedZoneAlertBanner from '@/components/queue/RedZoneAlertBanner.vue';
import DirectorDashboard from '@/components/spaces/DirectorDashboard.vue';
import type { DirectorHome } from '@/components/spaces/DirectorDashboard.vue';
import { Button } from '@/components/ui/button';
import { useClockShortcut } from '@/composables/useClockShortcut';
import { useLiveRefresh } from '@/composables/useLiveRefresh';
import { greetingFor, hourFromAsOf } from '@/lib/greeting';
import { HR_CARD, HR_H2, HR_ROW } from '@/lib/hr-ui';

type Todo = {
    key: string;
    icon: string;
    title: string;
    detail: string;
    button: string;
    href: string;
    late: boolean;
};

const props = defineProps<{
    todo: Todo[];
    now: Now | null;
    header: { date: string; branchName: string | null };
    today: {
        ring: {
            state: string;
            refusal: string | null;
            clockedInAt: string | null;
            clockedInLabel: string | null;
            doneLabel: string | null;
            shiftLabel: string | null;
            lateMinutes: number | null;
        } | null;
        sevenDays: {
            days: Array<{
                day: string;
                number: string;
                result: string;
                word: string;
                today: boolean;
            }>;
            next: string | null;
        } | null;
        station: {
            stationLabel: string;
            room: string | null;
        } | null;
        stationHref: string | null;
        tiles: {
            leave: {
                text: string;
                href: string;
                action?: { label: string; href: string } | null;
            } | null;
        };
        time: { serverNow: string; timezone: string } | null;
        asOf: string | null;
    };
    room: { name: string | null; href: string } | null;
    mmc: { set: boolean; verified: boolean; href: string } | null;
    routine: InstanceType<typeof MyRoutine>['$props']['routine'];
    directorHome: DirectorHome | null;
}>();

const ICONS: Record<string, Component> = {
    badge: BadgeCheck,
    bill: Receipt,
    box: Package,
    cal: CalendarDays,
    cash: Banknote,
    claim: FileText,
    drug: Pill,
    expiry: CalendarX2,
    follow: Phone,
    fridge: Thermometer,
    ok: Stamp,
    pay: Wallet,
    people: UsersRound,
    qr: QrCode,
    roster: CalendarDays,
    treat: Stethoscope,
    wait: Clock,
};

const page = usePage();
const auth = computed(
    () => page.props.auth as { user: { name: string }; permissions: string[] },
);
// The red-zone alert is the Queue's own, shown here as it is.
const redZone = computed(() => {
    const branch = (
        page.props.branchContext as { active?: { id: number } | null } | null
    )?.active;

    return branch &&
        ['queue.call.own', 'visits.triage.record.branch'].some((p) =>
            auth.value.permissions.includes(p),
        )
        ? branch.id
        : null;
});
const greeting = computed(
    () =>
        `${greetingFor(null, hourFromAsOf(props.today.asOf))}, ${auth.value.user.name}`,
);
// "Thu 31 Dec 2026" from the server, with the day in full.
const date = computed(() => {
    const days: Record<string, string> = {
        Mon: 'Monday',
        Tue: 'Tuesday',
        Wed: 'Wednesday',
        Thu: 'Thursday',
        Fri: 'Friday',
        Sat: 'Saturday',
        Sun: 'Sunday',
    };

    return props.header.date.replace(/^(\w{3}) /, (_m, d) => `${days[d]}, `);
});

const { press } = useClockShortcut();
const ring = computed(() => props.today.ring);
const hm = (min: number) =>
    min < 60
        ? `${min} min`
        : [`${Math.floor(min / 60)} h`, min % 60 ? `${min % 60} min` : '']
              .filter(Boolean)
              .join(' ');
// The time comes from the server and moves with the live refresh.
const nowMs = computed(() => Date.parse(props.today.time?.serverNow ?? ''));
// How far today's shift has gone: "9:00 AM to 5:00 PM" as minutes of the day.
const shift = computed(() => {
    const ends = [
        ...(ring.value?.shiftLabel ?? '').matchAll(/(\d+):(\d+) (AM|PM)/g),
    ];
    const time = props.today.time;

    if (ends.length < 2 || !time) {
        return null;
    }

    const minutes = (m: RegExpMatchArray) =>
        (Number(m[1]) % 12) * 60 + Number(m[2]) + (m[3] === 'PM' ? 720 : 0);
    const clock = new Intl.DateTimeFormat('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        timeZone: time.timezone,
    })
        .format(nowMs.value)
        .replace(/\s/g, ' ');
    const start = minutes(ends[0]);
    let end = minutes(ends[1]);
    let at = minutes(clock.match(/(\d+):(\d+) (AM|PM)/)!);

    // A night shift ends the next day.
    if (end <= start) {
        end += 1440;
        at += at < end - 1440 ? 1440 : 0;
    }

    return {
        from: ends[0][0],
        to: ends[1][0],
        percent: Math.round(
            (Math.min(Math.max(at - start, 0), end - start) / (end - start)) *
                100,
        ),
        text:
            at < start
                ? `Starts in ${hm(start - at)}`
                : at < end
                  ? `Now ${clock}, ${hm(end - at)} left`
                  : 'Shift ended',
    };
});
type Fact = { label: string; value: string; href?: string | null };
const facts = computed<Fact[]>(() => {
    const r = ring.value;
    const week = props.today.sevenDays;
    const station = props.today.station;
    const list: Fact[] = [];

    if (r) {
        list.push({ label: 'Shift today', value: r.shiftLabel ?? 'No shift' });
        list.push(
            r.state === 'done'
                ? {
                      label: 'Worked today',
                      value: (r.doneLabel ?? 'Done').replace(
                          'Done for today: ',
                          '',
                      ),
                  }
                : {
                      label: 'Clocked in',
                      value:
                          r.state === 'in'
                              ? (r.clockedInLabel ?? 'Yes').replace(
                                    'Clocked in at ',
                                    '',
                                ) +
                                (r.lateMinutes
                                    ? `, ${hm(r.lateMinutes)} late`
                                    : '')
                              : 'Not yet',
                  },
        );

        if (r.state === 'in' && r.clockedInAt) {
            list.push({
                label: 'Duration',
                value: hm(
                    Math.max(
                        0,
                        Math.floor(
                            (nowMs.value - Date.parse(r.clockedInAt)) / 60000,
                        ),
                    ),
                ),
            });
        }
    }

    if (week) {
        list.push({ label: 'Next shift', value: week.next ?? 'Not planned' });
    }

    if (station) {
        list.push({
            label: 'Station',
            value: [station.stationLabel, station.room]
                .filter(Boolean)
                .join(', '),
            href: props.today.stationHref,
        });
    }

    if (props.room) {
        list.push({
            label: 'Room',
            value: props.room.name ?? 'Not chosen',
            href: props.room.href,
        });
    }

    if (props.mmc) {
        list.push({
            label: 'MMC number',
            value: props.mmc.verified
                ? 'Verified'
                : props.mmc.set
                  ? 'Not verified yet'
                  : 'Not entered',
            href: props.mmc.href,
        });
    }

    return list;
});
// "Annual leave: 9 days left" as a label and its value; "Not set up yet" has no leave type.
const leave = computed(() => {
    const text = props.today.tiles.leave?.text ?? '';

    return text.includes(': ') ? text.split(': ', 2) : ['Leave', text];
});
const dot = (result: string) =>
    ({
        ontime: 'bg-success',
        late: 'bg-warning',
        missed: 'bg-destructive',
        leave: 'bg-info',
        shift: 'bg-foreground/20',
    })[result] ?? 'bg-transparent';

// About every 10 seconds, the figures only: the routine someone is typing in is left alone.
const { notice } = useLiveRefresh([
    'todo',
    'now',
    'today',
    'room',
    'mmc',
    'directorHome',
]);
</script>

<template>
    <Head title="My day" />
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 p-4 lg:p-6"
        data-test="my-day"
    >
        <RedZoneAlertBanner v-if="redZone !== null" :branch-id="redZone" />
        <section
            class="relative overflow-hidden rounded-[22px] bg-[linear-gradient(115deg,var(--card)_35%,#dcebff)] p-5 shadow-card sm:p-6 dark:bg-[linear-gradient(115deg,var(--card)_35%,#12325f)] dark:ring-1 dark:ring-white/5"
            aria-labelledby="my-day-hello"
        >
            <div
                class="flex flex-wrap items-start justify-between gap-x-6 gap-y-4"
            >
                <div class="min-w-0">
                    <h1
                        id="my-day-hello"
                        class="text-[26px] leading-tight font-semibold tracking-tight sm:text-[30px]"
                    >
                        {{ greeting }}
                    </h1>
                    <p class="mt-1 text-[13.5px] text-muted-foreground">
                        {{ date
                        }}<template v-if="header.branchName"
                            >, {{ header.branchName }}</template
                        >
                    </p>
                </div>
                <Button
                    v-if="ring && ring.state !== 'done' && !ring.refusal"
                    size="lg"
                    class="max-sm:w-full"
                    data-test="my-day-clock"
                    @click="press()"
                    ><Clock aria-hidden="true" />{{
                        ring.state === 'in' ? 'Clock out' : 'Clock in'
                    }}</Button
                >
            </div>
            <dl v-if="facts.length" class="mt-4 flex flex-wrap gap-x-9 gap-y-3">
                <div v-for="fact in facts" :key="fact.label">
                    <dt class="text-[12.5px] text-muted-foreground">
                        {{ fact.label }}
                    </dt>
                    <dd class="text-[15px] font-semibold tabular-nums">
                        <Link
                            v-if="fact.href"
                            :href="fact.href"
                            class="rounded-md hover:text-link focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >{{ fact.value }}</Link
                        >
                        <template v-else>{{ fact.value }}</template>
                    </dd>
                </div>
            </dl>
            <div v-if="shift" class="mt-4" data-test="my-day-shift">
                <div
                    class="h-2 overflow-hidden rounded-full bg-foreground/10"
                    role="progressbar"
                    aria-label="Shift progress"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-valuenow="shift.percent"
                    :aria-valuetext="shift.text"
                >
                    <div
                        class="h-full rounded-full bg-[linear-gradient(90deg,#5ac8fa,var(--primary))]"
                        :style="{ width: `${shift.percent}%` }"
                    />
                </div>
                <div
                    class="mt-1.5 flex justify-between gap-3 text-[12.5px] text-muted-foreground tabular-nums"
                >
                    <span>{{ shift.from }}</span>
                    <span class="font-semibold text-foreground">{{
                        shift.text
                    }}</span>
                    <span>{{ shift.to }}</span>
                </div>
            </div>
            <p
                v-if="ring?.refusal"
                class="mt-3 text-[13px] text-muted-foreground"
            >
                {{ ring.refusal }}
            </p>
        </section>
        <p v-if="notice" role="status" class="text-[13px] text-warning">
            {{ notice }}
        </p>

        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]"
        >
            <div class="flex min-w-0 flex-col gap-4">
                <section
                    :class="HR_CARD"
                    class="p-[18px]"
                    aria-labelledby="my-day-todo"
                    data-test="my-day-todo"
                >
                    <h2 id="my-day-todo" :class="HR_H2">To do now</h2>
                    <p
                        v-if="!todo.length"
                        class="py-5 text-[14px] text-muted-foreground"
                    >
                        Nothing is waiting for you.
                    </p>
                    <ul v-else class="mt-1.5">
                        <li
                            v-for="row in todo"
                            :key="row.key"
                            class="flex min-h-[60px] items-center gap-3 border-t border-border/60 py-2 first:border-t-0"
                        >
                            <span
                                class="grid size-9 flex-none place-items-center rounded-full bg-info-wash text-info"
                                aria-hidden="true"
                                ><component
                                    :is="ICONS[row.icon]"
                                    class="size-[18px]"
                            /></span>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block text-[14.5px] font-semibold"
                                    >{{ row.title }}</span
                                >
                                <span
                                    class="block text-[13px]"
                                    :class="
                                        row.late
                                            ? 'text-warning'
                                            : 'text-muted-foreground'
                                    "
                                    >{{ row.detail }}</span
                                >
                            </span>
                            <Button as-child variant="outline" :class="HR_ROW"
                                ><Link :href="row.href"
                                    >{{ row.button
                                    }}<span class="sr-only">
                                        {{ row.title }}</span
                                    ></Link
                                ></Button
                            >
                        </li>
                    </ul>
                </section>
                <MyDayNow v-if="now" :now="now" />
            </div>
            <div class="flex min-w-0 flex-col gap-4">
                <section
                    :class="HR_CARD"
                    class="p-[18px]"
                    aria-labelledby="my-day-routine"
                >
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 id="my-day-routine" :class="HR_H2">My routine</h2>
                        <span
                            v-if="routine.total"
                            class="text-[13px] text-muted-foreground tabular-nums"
                            >{{ routine.done }} of {{ routine.total }}</span
                        >
                    </div>
                    <MyRoutine class="mt-2" :routine="routine" variant="ca" />
                </section>
                <section
                    v-if="today.sevenDays || today.tiles.leave"
                    :class="HR_CARD"
                    class="p-[18px]"
                    aria-labelledby="my-day-week"
                    data-test="my-day-week"
                >
                    <h2 id="my-day-week" :class="HR_H2">My week</h2>
                    <ul
                        v-if="today.sevenDays"
                        class="mt-2 grid grid-cols-7 text-center"
                    >
                        <li
                            v-for="d in today.sevenDays.days"
                            :key="d.day"
                            class="rounded-xl py-1.5"
                            :class="d.today && 'bg-info-wash text-info'"
                            :title="d.word"
                        >
                            <span class="block text-xs text-muted-foreground">{{
                                d.day
                            }}</span>
                            <span
                                class="block text-[15px] font-semibold tabular-nums"
                                >{{ d.number }}</span
                            >
                            <span
                                class="mx-auto mt-1 block size-1.5 rounded-full"
                                :class="dot(d.result)"
                            />
                            <span class="sr-only">{{ d.word }}</span>
                        </li>
                    </ul>
                    <p
                        v-if="today.tiles.leave"
                        class="mt-3 flex items-center justify-between gap-3 border-t border-border/60 pt-3 text-[13.5px]"
                    >
                        <span
                            >{{ leave[0] }}:
                            <b class="font-semibold">{{ leave[1] }}</b></span
                        >
                        <Button
                            v-if="today.tiles.leave.action"
                            as-child
                            variant="outline"
                            :class="HR_ROW"
                            ><Link :href="today.tiles.leave.action.href">{{
                                today.tiles.leave.action.label
                            }}</Link></Button
                        >
                    </p>
                </section>
            </div>
        </div>

        <DirectorDashboard
            v-if="directorHome"
            :home="directorHome"
            :timezone="today.time?.timezone ?? null"
        />
    </div>
</template>
