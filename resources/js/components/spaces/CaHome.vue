<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import MyRoutine from '@/components/MyRoutine.vue';
import HomeCardView from '@/components/spaces/HomeCardView.vue';
import type { HomeCard } from '@/components/spaces/HomeCardView.vue';
import type { NextBlock } from '@/components/spaces/NextThings.vue';
import { useClockShortcut } from '@/composables/useClockShortcut';

// CL3 CA home (owner, 29 Nov 2026: "look exactly like the demo"): the Clinic Assistant's My day, a 1:1 port of the demo's
// HomeCA. Every figure comes from the server (each behind its own board's permission and the active branch); a part the
// server sends as null still shows its card with 0 or a dash, so the layout never changes shape.
export type CaNow = {
    branchName: string;
    waiting: {
        count: number;
        averageMinutes: number | null;
        longestMinutes: number | null;
        rows: Array<{
            queueNumber: string | null;
            patient: string;
            doctor: string | null;
            minutes: number;
            notReady: string | null;
            href: string;
        }>;
    } | null;
    withDoctor: { count: number; doctors: string[] } | null;
    inTreatment: { count: number; first: string | null } | null;
    dispensary: { count: number; inProgress: number } | null;
    toPay: { count: number } | null;
    toTriage: { count: number; href: string } | null;
    qr: { total: number; href: string } | null;
    boardHref: string | null;
};

type Ring = {
    state: 'in' | 'out' | 'done';
    canPress: boolean;
    refusal: string | null;
    serverNow: string;
    timezone: string;
    clockedInAt: string | null;
    clockedInLabel: string | null;
    doneLabel: string | null;
    shiftLabel: string | null;
    rosteredMinutes: number | null;
    onTime: boolean | null;
    lateMinutes: number | null;
} | null;

type Week = {
    days: Array<{ day: string; date: string; result: string; word: string }>;
    summary: string;
} | null;

const props = defineProps<{
    greeting: string;
    date: string;
    branchName: string | null;
    ring: Ring;
    week: Week;
    station?: { stationLabel: string } | null;
    time: { serverNow: string; timezone: string } | null;
    links: Array<{ title: string; href: string }>;
    routine: InstanceType<typeof MyRoutine>['$props']['routine'];
    now: CaNow | null;
    next: NextBlock;
    leave:
        | { rows: Array<{ name: string; left: string }> }
        | { notSetUp: true }
        | null;
    leaveHref: string | null;
    rosterHref: string | null;
    forYou: Array<{
        kind: string;
        title: string;
        detail: string;
        href: string;
        tone?: string;
    }>;
    // MYDAY-PORT: the other role homes reuse this frame (hero, My week, For you) and pass their own cards. Left out, the CA home
    // draws exactly as before.
    roleLabel?: string;
    place?: { k: string; v: string } | null;
    aside?: HomeCard | null;
    wide?: HomeCard[];
    mains?: HomeCard[];
    sides?: HomeCard[];
    leaveText?: string | null;
    hideForYou?: boolean;
}>();
const custom = computed(() => props.mains !== undefined);

// The browser only ticks a display from the server's own "now", so a wrong device clock cannot change a fact.
const offset = props.time ? Date.parse(props.time.serverNow) - Date.now() : 0;
const nowMs = ref(Date.now() + offset);
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    timer = setInterval(() => (nowMs.value = Date.now() + offset), 30_000);
});
onBeforeUnmount(() => clearInterval(timer));

const zone = computed(() => props.time?.timezone ?? 'Asia/Kuala_Lumpur');
const hhmm = (ms: number) =>
    new Intl.DateTimeFormat('en-GB', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: zone.value,
    }).format(new Date(ms));
const minutesOfDay = (ms: number) => {
    const [h, m] = hhmm(ms).split(':').map(Number);

    return h * 60 + m;
};
const clock24 = (m: number) =>
    `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
const hm = (m: number) => `${Math.floor(m / 60)} h ${m % 60} min`;
const nowText = computed(() => hhmm(nowMs.value));
const place = computed(() => props.now?.branchName ?? props.branchName ?? '');
const dateLine = computed(() =>
    [
        props.date,
        nowText.value,
        props.roleLabel ?? 'Clinic assistant',
        place.value,
    ]
        .filter(Boolean)
        .join(' · '),
);

// "8:00 AM to 6:00 PM" (the attendance shift label) → minutes of the day.
const shift = computed(() => {
    const label = props.ring?.shiftLabel ?? '';
    const found = [...label.matchAll(/(\d{1,2}):(\d{2})\s*(AM|PM)/gi)].map(
        (m) =>
            ((Number(m[1]) % 12) + (m[3].toUpperCase() === 'PM' ? 12 : 0)) *
                60 +
            Number(m[2]),
    );

    return found.length >= 2 ? { start: found[0], end: found[1] } : null;
});
const shiftPct = computed(() => {
    const s = shift.value;

    if (!s || s.end <= s.start) {
        return 0;
    }

    const n = minutesOfDay(nowMs.value);

    return Math.round(
        (Math.min(Math.max(n - s.start, 0), s.end - s.start) /
            (s.end - s.start)) *
            100,
    );
});
const shiftMid = computed(() => {
    const s = shift.value;

    if (!s) {
        return `now ${nowText.value}`;
    }

    return `now ${nowText.value} · ${hm(Math.max(0, s.end - minutesOfDay(nowMs.value)))} left`;
});
const clockedInAt = computed(() =>
    props.ring?.clockedInAt ? hhmm(Date.parse(props.ring.clockedInAt)) : null,
);
const workedMin = computed(() =>
    props.ring?.clockedInAt
        ? Math.max(
              0,
              Math.floor(
                  (nowMs.value - Date.parse(props.ring.clockedInAt)) / 60000,
              ),
          )
        : 0,
);
const state = computed(() => props.ring?.state ?? 'out');
const facts = computed(() => {
    const s = shift.value;
    const r = props.ring;
    const where = [place.value, props.station?.stationLabel]
        .filter(Boolean)
        .join(' · ');
    const rows: Array<{ k: string; v: string; good?: boolean }> = [
        {
            k: 'Shift today',
            v: s ? `${clock24(s.start)} – ${clock24(s.end)}` : 'No shift',
        },
        props.place ?? { k: 'Where', v: where || '–' },
    ];

    if (state.value === 'in') {
        rows.push({
            k: 'Clocked in',
            v:
                (clockedInAt.value ?? '–') +
                (r?.onTime
                    ? ' · on time'
                    : r?.lateMinutes
                      ? ` · ${r.lateMinutes} min late`
                      : ''),
            good: r?.onTime === true,
        });
        rows.push({ k: 'So far today', v: hm(workedMin.value) });
    } else {
        rows.push({
            k: 'Attendance',
            v:
                state.value === 'done'
                    ? (r?.doneLabel ?? 'Done for today')
                    : 'Not clocked in',
        });
        rows.push({ k: 'Shift ends', v: s ? clock24(s.end) : '–' });
    }

    return rows;
});

const { press } = useClockShortcut();
const pill = computed(() => {
    if (state.value === 'in') {
        return {
            label: 'Clock out',
            cls: 'is-in',
            note: `${props.ring?.clockedInLabel ?? 'Clocked in'} · server time`,
        };
    }

    if (state.value === 'done') {
        return {
            label: 'Done for today',
            cls: 'is-done',
            note: props.ring?.doneLabel ?? '',
        };
    }

    return {
        label: 'Clock in',
        cls: 'is-out',
        note: `Records the server time for ${place.value}`,
    };
});
const canPress = computed(
    () => props.ring !== null && props.ring.canPress && state.value !== 'done',
);

// My routine today: the ring counts the person's own ticks.
const C = 2 * Math.PI * 34;
const rtDone = computed(() => props.routine.done);
const rtTotal = computed(() => props.routine.total);
const rtDash = computed(
    () =>
        `${(rtTotal.value ? (C * rtDone.value) / rtTotal.value : 0).toFixed(1)} ${C.toFixed(1)}`,
);
const rtSub = computed(() => {
    if (rtTotal.value === 0) {
        return 'Nothing on your list yet';
    }

    if (rtDone.value === rtTotal.value) {
        return 'All done. Nice work today.';
    }

    const nextItem = props.routine.items.find((i) => !i.done);

    return `${rtTotal.value - rtDone.value} left · next: ${nextItem?.title ?? ''}`;
});

// Right now at <branch>: five coloured tiles; a part the CA may not open shows 0.
const n = computed(() => props.now);
const longest = computed(() => n.value?.waiting?.longestMinutes ?? 0);
const waitTone = computed(() =>
    longest.value >= 60
        ? '#ff3b30'
        : longest.value >= 30
          ? '#ff9f0a'
          : '#34c759',
);
// A part the server sends as null is a board this person may not open: the tile stays (same layout) but shows a dash, never a 0 or a link.
const NA = '–';
const NA_TEXT = 'not open to you';
const tiles = computed(() => {
    const w = n.value?.waiting;
    const d = n.value?.withDoctor;
    const t = n.value?.inTreatment;
    const ds = n.value?.dispensary;
    const p = n.value?.toPay;

    return [
        {
            k: 'Waiting',
            v: w ? w.count : NA,
            sub: !w
                ? NA_TEXT
                : w.count > 0
                  ? `average ${w.averageMinutes ?? 0} min · longest ${w.longestMinutes ?? 0} min`
                  : 'nobody waiting',
            dot: waitTone.value,
            pulse: true,
            warn: longest.value >= 30,
            href: w ? (n.value?.boardHref ?? null) : null,
        },
        {
            k: 'With a doctor',
            v: d ? d.count : NA,
            sub: !d
                ? NA_TEXT
                : d.doctors.length
                  ? d.doctors.join(' · ')
                  : 'no doctor serving',
            dot: '#007aff',
            pulse: false,
            warn: false,
            href: d ? '/queue' : null,
        },
        {
            k: 'In treatment',
            v: t ? t.count : NA,
            sub: !t ? NA_TEXT : (t.first ?? 'no treatment running'),
            dot: '#5ac8fa',
            pulse: true,
            warn: false,
            href: t ? '/queue' : null,
        },
        {
            k: 'Dispensary',
            v: ds ? ds.count : NA,
            sub: ds ? `${ds.inProgress} being prepared` : NA_TEXT,
            dot: '#af52de',
            pulse: false,
            warn: false,
            href: ds ? '/dispensary' : null,
        },
        {
            k: 'To pay',
            v: p ? p.count : NA,
            sub: p ? 'on the Billing tab' : NA_TEXT,
            dot: '#34c759',
            pulse: false,
            warn: false,
            href:
                p && n.value?.boardHref
                    ? `${n.value.boardHref}?tab=billing`
                    : null,
        },
    ];
});
const showAll = ref(false);
const waitRows = computed(() => n.value?.waiting?.rows ?? []);
const chipTone = (m: number) =>
    m >= 60 ? 'is-red' : m >= 30 ? 'is-amber' : '';

// Your next things: triage and QR first (the boards' own counts), then the next-things list, most urgent first.
const nextRows = computed(() => {
    const rows: Array<{
        key: string;
        tag: string;
        tagCls: string;
        title: string;
        sub: string;
        chip: string;
        chipCls: string;
        btn: string;
        href: string;
    }> = [];
    const tri = n.value?.toTriage;

    if (tri && tri.count > 0) {
        rows.push({
            key: 'tri',
            tag: 'TR',
            tagCls: 'is-red',
            title: `Triage ${tri.count} patient${tri.count === 1 ? '' : 's'}`,
            sub: 'Waiting with no triage yet',
            chip: 'Not triaged',
            chipCls: 'is-bad',
            btn: 'Triage',
            href: tri.href,
        });
    }

    const qr = n.value?.qr;

    if (qr && qr.total > 0) {
        rows.push({
            key: 'qr',
            tag: 'QR',
            tagCls: 'is-blue',
            title: 'QR check-ins to review',
            sub: `${qr.total} waiting`,
            chip: String(qr.total),
            chipCls: 'is-mute',
            btn: 'Review',
            href: qr.href,
        });
    }

    for (const [i, t] of props.next.things.entries()) {
        const kind = t.notReady
            ? { tag: 'NR', cls: 'is-amber', btn: 'Open' }
            : t.kind === 'dispense'
              ? { tag: 'Rx', cls: 'is-purple', btn: 'Hand over' }
              : t.kind === 'payment'
                ? { tag: 'RM', cls: 'is-green', btn: 'Collect' }
                : { tag: 'Q', cls: 'is-grey', btn: 'Open' };
        rows.push({
            key: `t${i}`,
            tag: kind.tag,
            tagCls: kind.cls,
            title: t.title,
            sub: t.notReady ? `Not ready to call · ${t.notReady}` : t.detail,
            chip:
                t.minutes > 0
                    ? `${t.minutes} min`
                    : t.kind === 'payment'
                      ? 'Bill'
                      : 'New',
            chipCls:
                t.tone === 'red'
                    ? 'is-bad'
                    : t.tone === 'amber'
                      ? 'is-warn'
                      : 'is-mute',
            btn: kind.btn,
            href: t.href,
        });
    }

    return rows;
});

// My week: Monday to Sunday of this week, today highlighted; the word is My attendance's own result for the day.
const week = computed(() => {
    const days = props.week?.days ?? [];
    const first = days[0]?.date ?? null;
    const todayIso = new Intl.DateTimeFormat('en-CA', {
        timeZone: zone.value,
    }).format(new Date(nowMs.value));
    const base = first
        ? new Date(`${first}T00:00:00Z`)
        : (() => {
              const d = new Date(`${todayIso}T00:00:00Z`);
              d.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 6) % 7));

              return d;
          })();

    return Array.from({ length: 7 }, (_, i) => {
        const d = new Date(base);
        d.setUTCDate(base.getUTCDate() + i);
        const iso = d.toISOString().slice(0, 10);
        const row = days.find((x) => x.date === iso);
        const worked = row && ['ontime', 'late'].includes(row.result);

        return {
            iso,
            dow: ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'][i],
            dn: String(d.getUTCDate()),
            word: row?.word ?? (iso > todayIso ? 'Not yet' : 'Off'),
            today: iso === todayIso,
            worked: !!worked,
        };
    });
});
const leaveRows = computed(() =>
    props.leave && 'rows' in props.leave ? props.leave.rows : [],
);
</script>

<template>
    <div class="kpca" data-test="ca-home">
        <div class="kpca-grid">
            <section
                class="kpca-card kpca-hero kpca-s2"
                aria-labelledby="kpca-h"
                data-test="ca-hero"
            >
                <div class="kpca-glow" aria-hidden="true" />
                <div class="kpca-hero-top">
                    <div class="kpca-hero-text">
                        <h1 id="kpca-h">{{ greeting }}</h1>
                        <p class="kpca-dateline">
                            <span class="kpca-live" aria-hidden="true" />{{
                                dateLine
                            }}
                        </p>
                    </div>
                    <div class="kpca-clock">
                        <button
                            type="button"
                            class="kpca-pill"
                            :class="pill.cls"
                            :aria-disabled="!canPress"
                            aria-describedby="kpca-clk-note"
                            data-test="ca-clock"
                            @click="canPress && press()"
                        >
                            <span class="kpca-pill-dot" aria-hidden="true" />{{
                                pill.label
                            }}
                        </button>
                        <span id="kpca-clk-note" class="kpca-note">{{
                            pill.note
                        }}</span>
                    </div>
                </div>
                <p v-if="ring?.refusal" class="kpca-note">{{ ring.refusal }}</p>
                <div class="kpca-facts">
                    <div v-for="f in facts" :key="f.k">
                        <div class="kpca-fact-k">{{ f.k }}</div>
                        <div class="kpca-fact-v" :class="{ 'is-good': f.good }">
                            {{ f.v }}
                        </div>
                    </div>
                </div>
                <div class="kpca-shift">
                    <div
                        class="kpca-bar"
                        role="progressbar"
                        :aria-label="`Shift progress: ${shiftPct}%`"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-valuenow="shiftPct"
                    >
                        <div
                            class="kpca-bar-fill"
                            :style="{ width: `${shiftPct}%` }"
                        />
                    </div>
                    <div class="kpca-bar-labels">
                        <span>{{ shift ? clock24(shift.start) : '–' }}</span
                        ><span>{{ shiftMid }}</span
                        ><span>{{ shift ? clock24(shift.end) : '–' }}</span>
                    </div>
                </div>
                <nav class="kpca-links" aria-label="Quick links">
                    <Link
                        v-for="l in links"
                        :key="l.href"
                        :href="l.href"
                        class="kpca-link"
                        >{{ l.title }} →</Link
                    >
                </nav>
            </section>

            <HomeCardView v-if="aside" :card="aside" variant="aside" />
            <section
                v-else
                class="kpca-card kpca-plain"
                aria-labelledby="kpca-rt"
                data-test="ca-routine"
            >
                <div class="kpca-rt-head">
                    <svg
                        role="img"
                        :aria-label="`Routine: ${rtDone} of ${rtTotal} done`"
                        viewBox="0 0 84 84"
                        class="kpca-ring"
                    >
                        <defs>
                            <linearGradient
                                id="kpca-rg"
                                x1="0"
                                y1="0"
                                x2="1"
                                y2="1"
                            >
                                <stop offset="0" stop-color="#5ac8fa" />
                                <stop offset="1" stop-color="#0062cc" />
                            </linearGradient>
                        </defs>
                        <circle
                            cx="42"
                            cy="42"
                            r="34"
                            fill="none"
                            class="kpca-ring-track"
                            stroke-width="9"
                        />
                        <circle
                            v-if="rtDone > 0"
                            cx="42"
                            cy="42"
                            r="34"
                            fill="none"
                            :stroke="
                                rtTotal && rtDone === rtTotal
                                    ? '#34c759'
                                    : 'url(#kpca-rg)'
                            "
                            stroke-width="9"
                            stroke-linecap="round"
                            :stroke-dasharray="rtDash"
                            transform="rotate(-90 42 42)"
                        />
                        <text
                            x="42"
                            y="47"
                            text-anchor="middle"
                            font-size="16"
                            font-weight="700"
                            class="kpca-ring-text"
                        >
                            {{ rtDone }}/{{ rtTotal }}
                        </text>
                    </svg>
                    <div class="min-w-0">
                        <h2 id="kpca-rt">My routine today</h2>
                        <p class="kpca-sub" role="status" aria-live="polite">
                            {{ rtSub }}
                        </p>
                    </div>
                </div>
                <MyRoutine :routine="routine" variant="ca" />
                <span class="kpca-foot"
                    >Your own checklist from My day. Add to my routine or Edit
                    list changes only your list; a removed item can be restored.
                    Each tick is saved with the time.</span
                >
            </section>

            <template v-if="!custom">
                <section
                    class="kpca-card kpca-plain kpca-full"
                    aria-labelledby="kpca-now"
                    data-test="ca-right-now"
                >
                    <div class="kpca-head">
                        <h2 id="kpca-now">Right now at {{ place }}</h2>
                        <span class="kpca-sub"
                            ><span class="kpca-live" aria-hidden="true" />Live ·
                            refreshes every 10 seconds, like the Registration
                            board</span
                        >
                        <Link
                            v-if="now?.boardHref"
                            :href="now.boardHref"
                            class="kpca-head-link"
                            >Open the board →</Link
                        >
                    </div>
                    <div class="kpca-tiles">
                        <component
                            :is="t.href ? Link : 'div'"
                            v-for="t in tiles"
                            :key="t.k"
                            :href="t.href ?? undefined"
                            class="kpca-tile"
                            :class="{ 'is-warn': t.warn }"
                            :aria-label="`${t.k}: ${t.v}, ${t.sub}`"
                        >
                            <span class="kpca-tile-k"
                                ><span
                                    class="kpca-dot"
                                    :class="{ 'is-pulse': t.pulse }"
                                    :style="{
                                        background: t.dot,
                                        '--dot': t.dot,
                                    }"
                                    aria-hidden="true"
                                /><span>{{ t.k }}</span></span
                            >
                            <span class="kpca-tile-v">{{ t.v }}</span>
                            <span
                                class="kpca-tile-sub"
                                :class="{ 'is-warn': t.warn }"
                                >{{ t.sub }}</span
                            >
                        </component>
                    </div>
                    <div class="kpca-wait">
                        <div class="kpca-wait-head">
                            <h3>Waiting, longest first</h3>
                            <span class="kpca-hint"
                                >Amber from 30 minutes, red from 60</span
                            >
                            <button
                                v-if="waitRows.length > 3"
                                type="button"
                                class="kpca-soft-btn"
                                :aria-expanded="showAll"
                                aria-controls="kpca-wl"
                                @click="showAll = !showAll"
                            >
                                {{
                                    showAll
                                        ? 'Show fewer'
                                        : `Show all ${waitRows.length}`
                                }}
                            </button>
                        </div>
                        <div id="kpca-wl" class="kpca-wait-list">
                            <Link
                                v-for="w in showAll
                                    ? waitRows
                                    : waitRows.slice(0, 3)"
                                :key="w.href"
                                :href="w.href"
                                class="kpca-wait-row"
                            >
                                <span class="kpca-wait-no">{{
                                    w.queueNumber ?? '–'
                                }}</span>
                                <span class="kpca-wait-name"
                                    >{{ w.patient }}
                                    <span class="kpca-wait-doc"
                                        >· {{ w.doctor ?? 'any doctor' }}</span
                                    ></span
                                >
                                <span v-if="w.notReady" class="kpca-flag"
                                    >Not ready · {{ w.notReady }}</span
                                >
                                <span
                                    class="kpca-chip"
                                    :class="chipTone(w.minutes)"
                                    >Waiting {{ w.minutes }} min</span
                                >
                            </Link>
                            <p v-if="!waitRows.length" class="kpca-empty">
                                Nobody is waiting right now.
                            </p>
                        </div>
                    </div>
                </section>

                <section
                    class="kpca-card kpca-plain kpca-s2"
                    aria-labelledby="kpca-nx"
                    data-test="ca-next"
                >
                    <div class="kpca-head">
                        <h2 id="kpca-nx">Your next things</h2>
                        <span class="kpca-count">{{ nextRows.length }}</span>
                        <span class="kpca-sub"
                            >Most urgent first · from the boards at
                            {{ place }}</span
                        >
                    </div>
                    <div class="kpca-next">
                        <div
                            v-for="r in nextRows"
                            :key="r.key"
                            class="kpca-row"
                        >
                            <span
                                class="kpca-tag"
                                :class="r.tagCls"
                                aria-hidden="true"
                                >{{ r.tag }}</span
                            >
                            <span class="kpca-row-text">
                                <span class="kpca-row-title"
                                    ><span>{{ r.title }}</span
                                    ><span
                                        class="kpca-row-chip"
                                        :class="r.chipCls"
                                        >{{ r.chip }}</span
                                    ></span
                                >
                                <span class="kpca-row-sub">{{ r.sub }}</span>
                            </span>
                            <Link :href="r.href" class="kpca-act">{{
                                r.btn
                            }}</Link>
                        </div>
                    </div>
                    <p v-if="!nextRows.length" class="kpca-empty">
                        All clear for now. New work shows here as it arrives on
                        the boards.
                    </p>
                    <span class="kpca-foot"
                        >The button opens the right board. A row clears by
                        itself once the work is saved there.</span
                    >
                </section>
            </template>
            <HomeCardView
                v-for="c in wide ?? []"
                :key="c.key"
                :card="c"
                variant="wide"
            />
            <div v-if="custom" class="kpca-main kpca-s2">
                <HomeCardView
                    v-for="c in mains ?? []"
                    :key="c.key"
                    :card="c"
                    variant="main"
                />
            </div>
            <div class="kpca-side">
                <HomeCardView
                    v-for="c in sides ?? []"
                    :key="c.key"
                    :card="c"
                    variant="side"
                />
                <section
                    class="kpca-card kpca-plain kpca-small"
                    aria-labelledby="kpca-wk"
                    data-test="ca-week"
                >
                    <div class="kpca-head">
                        <h2 id="kpca-wk">My week</h2>
                        <span class="kpca-sub"
                            >{{ week.filter((d) => d.worked).length }} days
                            worked this week</span
                        >
                        <Link
                            v-if="rosterHref"
                            :href="rosterHref"
                            class="kpca-head-link"
                            >Roster →</Link
                        >
                    </div>
                    <div role="list" aria-label="This week" class="kpca-week">
                        <div
                            v-for="d in week"
                            :key="d.iso"
                            role="listitem"
                            class="kpca-day"
                            :class="{
                                'is-today': d.today,
                                'is-on': d.worked && !d.today,
                            }"
                            :aria-label="`${d.today ? 'Today, ' : ''}${d.dow} ${d.dn}: ${d.word}`"
                        >
                            <span class="kpca-day-dow">{{ d.dow }}</span>
                            <span class="kpca-day-dn">{{ d.dn }}</span>
                            <span
                                class="kpca-day-bar"
                                :class="{ 'is-on': d.worked || d.today }"
                                aria-hidden="true"
                            />
                            <span class="kpca-day-t">{{ d.word }}</span>
                        </div>
                    </div>
                    <div v-if="leave || leaveText" class="kpca-leave">
                        <div class="kpca-leave-head">
                            <span>Leave balance</span>
                            <Link
                                v-if="leaveHref"
                                :href="leaveHref"
                                class="kpca-head-link"
                                >Apply →</Link
                            >
                        </div>
                        <div
                            v-for="l in leaveRows"
                            :key="l.name"
                            class="kpca-leave-row"
                        >
                            <span class="kpca-leave-k">{{ l.name }}</span
                            ><span class="kpca-leave-v">{{ l.left }}</span>
                        </div>
                        <p v-if="!leaveRows.length" class="kpca-hint">
                            {{ leaveText ?? 'Not set up yet' }}
                        </p>
                    </div>
                </section>

                <section
                    v-if="!hideForYou"
                    class="kpca-card kpca-plain kpca-small kpca-me"
                    aria-labelledby="kpca-me"
                    data-test="ca-for-you"
                >
                    <div class="kpca-head">
                        <h2 id="kpca-me">For you</h2>
                        <span v-if="forYou.length" class="kpca-count">{{
                            forYou.length
                        }}</span>
                    </div>
                    <Link
                        v-for="m in forYou"
                        :key="m.kind + m.title"
                        :href="m.href"
                        class="kpca-me-row"
                    >
                        <span
                            class="kpca-me-dot"
                            :class="m.tone ? `is-${m.tone}` : ''"
                            aria-hidden="true"
                        />
                        <span class="kpca-row-text"
                            ><span class="kpca-me-k">{{ m.title }}</span
                            ><span
                                class="kpca-row-sub"
                                :class="{ 'is-amber': m.tone === 'amber' }"
                                >{{ m.detail }}</span
                            ></span
                        >
                        <span class="kpca-me-arrow" aria-hidden="true">›</span>
                    </Link>
                    <p v-if="!forYou.length" class="kpca-hint">
                        Nothing for you to read or renew.
                    </p>
                </section>
                <section
                    v-if="aside"
                    class="kpca-card kpca-plain kpca-small"
                    aria-labelledby="kpca-rt2"
                    data-test="home-routine"
                >
                    <div class="kpca-rt-head">
                        <svg
                            role="img"
                            :aria-label="`Routine: ${rtDone} of ${rtTotal} done`"
                            viewBox="0 0 84 84"
                            class="kpca-ring"
                        >
                            <defs>
                                <linearGradient
                                    id="kpca-rg2"
                                    x1="0"
                                    y1="0"
                                    x2="1"
                                    y2="1"
                                >
                                    <stop offset="0" stop-color="#5ac8fa" />
                                    <stop offset="1" stop-color="#0062cc" />
                                </linearGradient>
                            </defs>
                            <circle
                                cx="42"
                                cy="42"
                                r="34"
                                fill="none"
                                class="kpca-ring-track"
                                stroke-width="9"
                            />
                            <circle
                                v-if="rtDone > 0"
                                cx="42"
                                cy="42"
                                r="34"
                                fill="none"
                                :stroke="
                                    rtTotal && rtDone === rtTotal
                                        ? '#34c759'
                                        : 'url(#kpca-rg2)'
                                "
                                stroke-width="9"
                                stroke-linecap="round"
                                :stroke-dasharray="rtDash"
                                transform="rotate(-90 42 42)"
                            />
                            <text
                                x="42"
                                y="47"
                                text-anchor="middle"
                                font-size="16"
                                font-weight="700"
                                class="kpca-ring-text"
                            >
                                {{ rtDone }}/{{ rtTotal }}
                            </text>
                        </svg>
                        <div class="min-w-0">
                            <h2 id="kpca-rt2">My routine today</h2>
                            <p
                                class="kpca-sub"
                                role="status"
                                aria-live="polite"
                            >
                                {{ rtSub }}
                            </p>
                        </div>
                    </div>
                    <MyRoutine :routine="routine" variant="ca" />
                    <span class="kpca-foot"
                        >Your own checklist from My day. Add to my routine or
                        Edit list changes only your list; a removed item can be
                        restored. Each tick is saved with the time.</span
                    >
                </section>
            </div>
        </div>
    </div>
</template>

<style>
/* Not scoped: every class is `kpca-` prefixed, so HomeCardView (the other role homes) draws with the same rules. */
.kpca {
    --ink: #1d1d1f;
    --ink-2: #3a3a3c;
    --muted: #6e6e73;
    --muted-2: #86868b;
    --card: #ffffff;
    --tile: #f7f7f9;
    --line: #f2f2f5;
    --soft: #f5f5f7;
    --accent: #007aff;
    color: var(--ink);
    font-family:
        -apple-system, BlinkMacSystemFont, 'SF Pro Text', Inter, 'Segoe UI',
        sans-serif;
    font-size: 14px;
    line-height: 1.45;
    min-width: 0;
}
.dark .kpca {
    --ink: #f5f5f7;
    --ink-2: #d1d1d6;
    --muted: #a1a1a6;
    --muted-2: #8e8e93;
    --card: #1c1c1e;
    --tile: #2c2c2e;
    --line: #2c2c2e;
    --soft: #2c2c2e;
}
.kpca h1,
.kpca h2,
.kpca h3 {
    margin: 0;
}
.kpca-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    align-items: start;
}
.kpca-s2 {
    grid-column: span 2;
}
.kpca-full {
    grid-column: 1 / -1;
}
.kpca-card {
    position: relative;
    min-width: 0;
    border-radius: 14px;
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.05),
        0 0 0 1px rgba(0, 0, 0, 0.04);
    display: flex;
    flex-direction: column;
    transition:
        transform 0.18s ease,
        box-shadow 0.18s ease;
}
.kpca-card:hover {
    transform: translateY(-2px);
    box-shadow:
        0 12px 28px rgba(0, 0, 0, 0.08),
        0 1px 2px rgba(0, 0, 0, 0.04);
}
.kpca-plain {
    background: var(--card);
    padding: 22px;
    gap: 12px;
}
.kpca-small {
    padding: 20px;
}
.kpca-full {
    gap: 14px;
}
.kpca-hero {
    overflow: hidden;
    padding: 24px 26px 22px;
    gap: 14px;
    background: linear-gradient(135deg, #ffffff 0%, #ffffff 45%, #eef5ff 100%);
}
.dark .kpca-hero {
    background: linear-gradient(135deg, #1c1c1e 0%, #1c1c1e 45%, #0f2340 100%);
}
.kpca-glow {
    position: absolute;
    right: -70px;
    top: -90px;
    width: 260px;
    height: 260px;
    border-radius: 50%;
    background: radial-gradient(
        circle,
        rgba(0, 122, 255, 0.1),
        rgba(0, 122, 255, 0) 70%
    );
}
.kpca-hero-top {
    position: relative;
    display: flex;
    align-items: flex-start;
    gap: 16px;
    flex-wrap: wrap;
}
.kpca-hero-text {
    flex: 1 1 260px;
    min-width: 0;
}
.kpca-hero h1 {
    font-size: 28px;
    font-weight: 600;
    letter-spacing: -0.025em;
    line-height: 1.2;
}
.kpca-dateline {
    margin: 4px 0 0;
    font-size: 13px;
    color: var(--muted);
}
.kpca-live {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #34c759;
    margin-right: 6px;
    vertical-align: 1px;
    animation: kpcaPulseG 2.4s ease-out infinite;
}
.kpca-clock {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 6px;
}
.kpca-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: 0;
    cursor: pointer;
    font: inherit;
    font-size: 14px;
    font-weight: 600;
    min-height: 44px;
    padding: 0 20px;
    border-radius: 980px;
}
.kpca-pill.is-out {
    background: var(--accent);
    color: #ffffff;
    box-shadow: 0 6px 16px rgba(0, 122, 255, 0.28);
}
.kpca-pill.is-in {
    background: #e9f8ee;
    color: #1d7a3a;
    box-shadow: inset 0 0 0 1px rgba(29, 122, 58, 0.18);
}
.kpca-pill.is-done {
    cursor: default;
    background: var(--soft);
    color: var(--muted);
}
.kpca-pill-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #ffffff;
}
.kpca-pill.is-in .kpca-pill-dot {
    background: #34c759;
    animation: kpcaPulseG 2.4s ease-out infinite;
}
.kpca-pill.is-done .kpca-pill-dot {
    background: #86868b;
}
.kpca-note {
    font-size: 11.5px;
    color: var(--muted);
    margin: 0;
}
.kpca-facts {
    position: relative;
    display: flex;
    gap: 26px;
    flex-wrap: wrap;
}
.kpca-fact-k {
    font-size: 12px;
    color: var(--muted);
}
.kpca-fact-v {
    font-size: 15px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.kpca-fact-v.is-good {
    color: #1d7a3a;
}
.kpca-shift {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.kpca-bar {
    height: 8px;
    border-radius: 980px;
    background: rgba(0, 0, 0, 0.06);
    overflow: hidden;
}
.kpca-bar-fill {
    height: 100%;
    border-radius: 980px;
    background: linear-gradient(90deg, #5ac8fa, var(--accent));
}
.kpca-bar-labels {
    display: flex;
    justify-content: space-between;
    font-size: 11.5px;
    color: var(--muted);
    font-variant-numeric: tabular-nums;
}
.kpca-links {
    position: relative;
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.kpca-link {
    display: inline-flex;
    align-items: center;
    min-height: 36px;
    padding: 0 14px;
    border-radius: 980px;
    background: var(--card);
    font-size: 13px;
    font-weight: 600;
    box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.08);
}
.kpca-rt-head {
    display: flex;
    align-items: center;
    gap: 14px;
}
.kpca-ring {
    flex: none;
    width: 84px;
    height: 84px;
}
.kpca-ring-track {
    stroke: #f0f0f3;
}
.kpca-ring-text {
    fill: var(--ink);
}
.kpca h2 {
    font-size: 16px;
    font-weight: 600;
}
.kpca-sub {
    margin: 2px 0 0;
    font-size: 12.5px;
    color: var(--muted);
}
.kpca-foot {
    font-size: 11.5px;
    color: var(--muted-2);
}
.kpca-head {
    display: flex;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
}
.kpca-head-link {
    margin-left: auto;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--ink-2);
    display: inline-flex;
    align-items: center;
    min-height: 32px;
}
.kpca-tiles {
    display: grid;
    grid-template-columns: repeat(var(--kph-cols, 5), minmax(0, 1fr));
    gap: 10px;
}
.kpca-tile {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
    padding: 14px 16px;
    border-radius: 14px;
    color: inherit;
    background: var(--tile);
    transition:
        transform 200ms ease,
        box-shadow 200ms ease;
}
.kpca-tile:hover {
    transform: translateY(-1px);
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.04),
        0 8px 22px rgba(0, 0, 0, 0.07);
}
.kpca-tile.is-warn {
    background: #fffaf0;
    box-shadow: inset 0 0 0 1px rgba(255, 159, 10, 0.25);
}
.dark .kpca-tile.is-warn {
    background: #3a2a0a;
}
.kpca-tile-k {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12.5px;
    font-weight: 500;
    color: var(--ink-2);
}
.kpca-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    flex: none;
    box-shadow: 0 0 0 4px color-mix(in srgb, var(--dot) 13%, transparent);
}
.kpca-dot.is-pulse {
    animation: kpcaPulse 2.4s ease-out infinite;
}
.kpca-tile-v {
    font-size: 34px;
    font-weight: 700;
    letter-spacing: -0.03em;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
}
.kpca-tile-sub {
    font-size: 12px;
    font-variant-numeric: tabular-nums;
    color: var(--muted);
}
.kpca-tile-sub.is-warn {
    color: #8a5a00;
    font-weight: 600;
}
.kpca-wait {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.kpca-wait-head {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.kpca-wait-head h3 {
    font-size: 13px;
    font-weight: 600;
    color: var(--ink-2);
}
.kpca-hint {
    font-size: 12px;
    color: var(--muted);
    margin: 0;
}
.kpca-soft-btn {
    margin-left: auto;
    border: 0;
    cursor: pointer;
    font: inherit;
    font-size: 12.5px;
    font-weight: 600;
    min-height: 32px;
    padding: 0 12px;
    border-radius: 980px;
    background: var(--soft);
    color: var(--ink-2);
}
.kpca-wait-list {
    display: flex;
    flex-direction: column;
}
.kpca-wait-row {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 46px;
    border-top: 1px solid var(--line);
    color: inherit;
}
.kpca-wait-no {
    flex: none;
    width: 52px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}
.kpca-wait-name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.kpca-wait-doc {
    color: var(--muted);
    font-size: 12.5px;
}
.kpca-flag {
    display: inline-flex;
    align-items: center;
    font-size: 12px;
    font-weight: 600;
    border-radius: 980px;
    padding: 3px 10px;
    white-space: nowrap;
    background: #fff4dc;
    color: #8a5a00;
    box-shadow: inset 0 0 0 1px rgba(138, 90, 0, 0.2);
}
.kpca-chip {
    flex: none;
    display: inline-flex;
    align-items: center;
    font-size: 12px;
    font-weight: 600;
    border-radius: 980px;
    padding: 3px 10px;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
    background: var(--soft);
    color: var(--ink-2);
}
.kpca-chip.is-amber {
    background: #fff4dc;
    color: #8a5a00;
}
.kpca-chip.is-red {
    color: #c4001a;
}
.kpca-empty {
    margin: 0;
    font-size: 13px;
    color: var(--muted);
    text-align: center;
    padding: 18px 0;
}
.kpca-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 22px;
    padding: 0 7px;
    border-radius: 980px;
    background: rgba(0, 122, 255, 0.08);
    color: #0062cc;
    font-size: 12px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    align-self: center;
}
.kpca-next {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.kpca-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border-radius: 14px;
    background: var(--tile);
    overflow: hidden;
    transition:
        transform 200ms ease,
        box-shadow 200ms ease,
        background-color 200ms ease;
}
.kpca-row:hover {
    transform: translateY(-1px);
    background: var(--card);
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.04),
        0 8px 22px rgba(0, 0, 0, 0.07);
}
.kpca-tag {
    flex: none;
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 700;
    background: #f5f5f7;
    color: #3a3a3c;
}
.kpca-tag.is-red {
    background: #f5f5f7;
    color: #c4001a;
}
.kpca-tag.is-blue {
    background: #e8f0fe;
    color: #1a4fa0;
}
.kpca-tag.is-purple {
    background: #f4ecfb;
    color: #7a3fa8;
}
.kpca-tag.is-green {
    background: #e9f8ee;
    color: #1d7a3a;
}
.kpca-tag.is-amber {
    background: #fff4dc;
    color: #8a5a00;
}
.kpca-row-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 1px;
}
.kpca-row-title {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
}
.kpca-row-title > span:first-child {
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.kpca-row-chip {
    flex: none;
    display: inline-flex;
    align-items: center;
    font-size: 11.5px;
    font-weight: 600;
    border-radius: 980px;
    padding: 2px 9px;
    white-space: nowrap;
    background: #f5f5f7;
    color: #3a3a3c;
}
.kpca-row-chip.is-bad {
    color: #c4001a;
    animation: kpcaPulseR 2.4s ease-out infinite;
}
.kpca-row-chip.is-warn {
    background: #fff4dc;
    color: #8a5a00;
}
.kpca-row-chip.is-ok {
    background: #e9f8ee;
    color: #1d7a3a;
}
.kpca-row-sub {
    font-size: 12.5px;
    color: var(--muted);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.kpca-row-sub.is-amber {
    color: #8a5a00;
}
.kpca-act {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    box-sizing: border-box;
    min-width: 96px;
    min-height: 36px;
    padding: 0 14px;
    border-radius: 980px;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
    background: var(--accent);
    color: #ffffff;
}
.kpca-side {
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-width: 0;
}
.kpca-week {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 4px;
}
.kpca-day {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 3px;
    padding: 8px 2px;
    border-radius: 12px;
    min-width: 0;
    background: transparent;
    color: var(--muted-2);
}
.kpca-day.is-on {
    background: var(--tile);
    color: var(--ink);
}
.kpca-day.is-today {
    background: rgba(0, 122, 255, 0.08);
    color: #0062cc;
}
.kpca-day-dow {
    font-size: 10.5px;
    font-weight: 600;
    letter-spacing: 0.03em;
    opacity: 0.8;
}
.kpca-day-dn {
    font-size: 16px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.kpca-day-bar {
    display: block;
    width: 70%;
    height: 4px;
    border-radius: 980px;
    background: transparent;
}
.kpca-day-bar.is-on {
    background: #c7d9f5;
}
.kpca-day.is-today .kpca-day-bar {
    background: var(--accent);
}
.kpca-day-t {
    font-size: 10.5px;
    line-height: 1.25;
    text-align: center;
    opacity: 0.85;
    max-width: 100%;
    overflow-wrap: anywhere;
}
.kpca-leave {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding-top: 10px;
    border-top: 1px solid var(--line);
}
.kpca-leave-head {
    display: flex;
    align-items: baseline;
    gap: 8px;
    font-size: 13px;
    font-weight: 600;
}
.kpca-leave-row {
    display: flex;
    justify-content: space-between;
    font-size: 12.5px;
}
.kpca-leave-k {
    color: var(--ink-2);
}
.kpca-leave-v {
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}
.kpca-me {
    gap: 4px;
}
.kpca-me-row {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 50px;
    padding: 6px 8px;
    margin: 0 -8px;
    border-radius: 12px;
    color: inherit;
}
.kpca-me-row:hover {
    background: var(--tile);
}
.kpca-me-dot {
    flex: none;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #007aff;
    box-shadow: 0 0 0 4px rgba(0, 122, 255, 0.12);
}
.kpca-me-dot.is-amber {
    background: #ff9f0a;
    box-shadow: none;
}
.kpca-me-dot.is-red {
    background: #ff3b30;
    box-shadow: none;
}
.kpca-me-k {
    font-weight: 500;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.kpca-me-arrow {
    color: var(--muted-2);
    font-size: 16px;
}
.kpca a:focus-visible,
.kpca button:focus-visible {
    outline: 2px solid #007aff;
    outline-offset: 2px;
}
@keyframes kpcaPulseG {
    0% {
        box-shadow: 0 0 0 0 rgba(52, 199, 89, 0.4);
    }
    70% {
        box-shadow: 0 0 0 8px rgba(52, 199, 89, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(52, 199, 89, 0);
    }
}
@keyframes kpcaPulseR {
    0% {
        box-shadow: 0 0 0 0 rgba(255, 59, 48, 0.45);
    }
    70% {
        box-shadow: 0 0 0 8px rgba(255, 59, 48, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(255, 59, 48, 0);
    }
}
@keyframes kpcaPulse {
    0% {
        box-shadow: 0 0 0 0 color-mix(in srgb, var(--dot) 45%, transparent);
    }
    70% {
        box-shadow: 0 0 0 8px color-mix(in srgb, var(--dot) 0%, transparent);
    }
    100% {
        box-shadow: 0 0 0 0 color-mix(in srgb, var(--dot) 0%, transparent);
    }
}
/* MYDAY-PORT: the parts the other role homes add (HomeCardView). */
.kpca-main {
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-width: 0;
}
.kpca-row-btn {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 72px;
}
.kpca-mini {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}
.kpca-mini .kpca-tile {
    padding: 12px 14px;
}
.kpca-mini .kpca-tile-v {
    font-size: 20px;
    overflow-wrap: anywhere;
}
.kpca-side-list {
    display: flex;
    flex-direction: column;
}
.kpca-side-list .kpca-me-k {
    white-space: normal;
}
/* Design review (Daniel): a side row's second line wraps instead of being cut, and a lone mini tile takes the card width. */
.kpca-side-list .kpca-row-sub {
    white-space: normal;
}
.kpca-mini > :only-child {
    grid-column: 1 / -1;
}
/* A long word value ("Not counted") is smaller than a count and may wrap between words. */
.kpca-tile-v.is-long {
    font-size: 26px;
}
/* Design review (Daniel): a ringgit figure never wraps. "RM" and the figure stay on one line, and the figure is sized to the
   tile's own width (13 characters at most), so a narrow tile gets a smaller figure; on a phone each money tile has its own row. */
.kpca-tile.is-money {
    container-type: inline-size;
}
.kpca-tile.is-money .kpca-tile-v {
    white-space: nowrap;
    font-size: min(30px, 12cqi);
}
@media (max-width: 560px) {
    .kpca-tiles > .kpca-tile.is-money {
        grid-column: 1 / -1;
    }
}
/* Below 1024 px the row buttons are a 44 px touch target; 1366 keeps the demo's compact pill. */
@media (max-width: 1023px) {
    .kpca-row-btn {
        min-height: 44px;
    }
}
.kpca-tag.is-small {
    width: 32px;
    height: 32px;
    font-size: 11px;
    border-radius: 10px;
}
.kpca-badge {
    display: inline-flex;
    align-items: center;
    font-size: 11.5px;
    font-weight: 600;
    border-radius: 980px;
    padding: 2px 9px;
    background: var(--soft);
    color: var(--ink-2);
}
.kpca-stat {
    display: flex;
    flex-direction: column;
    min-width: 0;
}
.kpca-ring.is-big {
    width: 112px;
    height: 112px;
}
.kpca-stat strong {
    font-size: 24px;
    font-weight: 700;
    letter-spacing: -0.02em;
    font-variant-numeric: tabular-nums;
}
.kpca-ring-sub {
    fill: var(--muted);
}
.kpca-me-dot.is-green {
    background: #34c759;
    box-shadow: none;
}
@media (max-width: 1100px) {
    .kpca-tiles {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}
@media (max-width: 900px) {
    .kpca-grid {
        grid-template-columns: minmax(0, 1fr);
    }
    .kpca-s2 {
        grid-column: auto;
    }
}
@media (max-width: 560px) {
    .kpca-tiles {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    /* Phone: the clock button sits on its own row under the date line, left-aligned like the other buttons. */
    .kpca-clock {
        flex: 1 1 100%;
        align-items: flex-start;
    }
    /* Phone (the demo overflows here): a waiting row wraps, the not-ready flag drops under the name, nothing scrolls sideways. */
    .kpca-wait-row {
        flex-wrap: wrap;
        row-gap: 4px;
        padding: 8px 0;
    }
    .kpca-wait-name {
        white-space: normal;
    }
    .kpca-flag {
        order: 3;
        margin-left: 64px;
        max-width: calc(100% - 64px);
        white-space: normal;
    }
    /* Next things: the title and line wrap instead of shrinking to a few letters. */
    .kpca-row {
        align-items: flex-start;
        flex-wrap: wrap;
    }
    .kpca-row-text {
        flex: 1 1 calc(100% - 52px);
    }
    .kpca-row-title {
        flex-wrap: wrap;
    }
    .kpca-row-title > span:first-child,
    .kpca-row-sub {
        white-space: normal;
    }
    .kpca-act {
        margin-left: 52px;
    }
    .kpca-row .kpca-row-btn {
        margin-left: 52px;
    }
    .kpca-mini {
        grid-template-columns: minmax(0, 1fr);
    }
}
@media (prefers-reduced-motion: reduce) {
    .kpca *,
    .kpca-card {
        animation: none !important;
        transition: none !important;
    }
    .kpca-card:hover,
    .kpca-row:hover,
    .kpca-tile:hover {
        transform: none;
    }
}
</style>
