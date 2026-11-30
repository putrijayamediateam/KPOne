<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

export type DirectorHome = {
    scope: string;
    period: 'day' | 'month' | 'year';
    branches: Array<{ code: string; name: string }>;
    asOf: string;
    money: {
        text: string;
        previousText: string;
        changePercent: number | null;
    };
    visits: {
        count: number;
        previous: number;
        changePercent: number | null;
        usual: { average: number; percent: number } | null;
    };
    queue: { waiting: number | null; averageWait: number | null };
    intraday: { today: number[]; yesterday: number[]; hour: number } | null;
    need: {
        state: 'none' | 'set' | 'reached';
        percent: number | null;
        todayText: string | null;
        neededText: string | null;
        href: string | null;
    };
    mix: {
        new: number;
        returning: number;
        branches: Array<{ name: string; new: number; returning: number }>;
    };
    panel: {
        stillText: string;
        claimsText: string;
        unclaimedText: string;
        claimsPercent: number;
        rows: Array<{
            name: string;
            openText: string;
            unclaimedText: string;
            over90Text: string;
        }>;
        over90Text: string | null;
        href: string | null;
    };
    cards: Array<{
        code: string;
        name: string;
        moneyText: string;
        visits: number;
        returningPercent: number | null;
        salesText: string;
        targetPercent: number | null;
    }>;
    links: Array<{ title: string; href: string }>;
};

const props = defineProps<{
    home: DirectorHome;
    name: string;
    timezone: string | null;
    approvals: { total: number; href: string | null } | null;
}>();

const firstName = computed(
    () =>
        props.name
            .split(' ')
            .find(
                (w) => !/^(dr|dr\.|dato'?|datin|tan|sri|encik|puan)$/i.test(w),
            ) ?? props.name,
);
const now = ref(new Date());
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    timer = setInterval(() => (now.value = new Date()), 30_000);
});
onBeforeUnmount(() => timer && clearInterval(timer));
const zone = computed(() => props.timezone ?? 'Asia/Kuala_Lumpur');
const hour = computed(() =>
    Number(
        new Intl.DateTimeFormat('en-GB', {
            hour: 'numeric',
            hour12: false,
            timeZone: zone.value,
        }).format(now.value),
    ),
);
const greeting = computed(() =>
    hour.value < 12
        ? 'Good morning'
        : hour.value < 18
          ? 'Good afternoon'
          : 'Good evening',
);
const fmt = (o: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat('en-GB', { timeZone: zone.value, ...o }).format(
        now.value,
    );
const stamp = computed(
    () =>
        `Live · ${fmt({ weekday: 'long', day: 'numeric', month: 'long' })} · updated ${fmt({ hour: 'numeric', minute: '2-digit', hour12: false })}`,
);

const W = computed(
    () =>
        ({ day: 'today', month: 'this month', year: 'this year' })[
            props.home.period
        ],
);
const CMP = computed(
    () =>
        ({
            day: 'Same time yesterday',
            month: 'Same point last month',
            year: 'Same point last year',
        })[props.home.period],
);
const scopeName = computed(
    () =>
        props.home.branches.find((b) => b.code === props.home.scope)?.name ??
        'Overall (all branches)',
);
const scopeLine = computed(
    () =>
        `Showing ${scopeName.value}, ${
            {
                day: `today, ${fmt({ weekday: 'short', day: 'numeric', month: 'short' })} up to ${fmt({ hour: 'numeric', minute: '2-digit', hour12: false })}`,
                month: `this month, up to ${fmt({ day: 'numeric', month: 'short' })}`,
                year: `this year, up to ${fmt({ day: 'numeric', month: 'short' })}`,
            }[props.home.period]
        }.`,
);

const go = (data: { scope?: string; period?: string }) =>
    router.reload({
        data: { scope: props.home.scope, period: props.home.period, ...data },
    });

const delta = (p: number | null) =>
    p === null ? '' : `${p > 0 ? '+' : p < 0 ? '−' : '±'}${Math.abs(p)}%`;

const open = reactive<Record<string, boolean>>({});
const tog = (k: string) => (open[k] = !open[k]);

const series = computed(() => {
    const d = props.home.intraday;
    const n = d ? d.today.length : 24;

    return {
        today: d?.today ?? new Array<number>(n).fill(0),
        yesterday: d?.yesterday ?? new Array<number>(n).fill(0),
    };
});
const ymax = computed(() =>
    Math.max(1, ...series.value.today, ...series.value.yesterday),
);
const xy = (a: number[], i: number) => [
    (i * 600) / Math.max(1, a.length - 1),
    116 - ((a[i] ?? 0) / ymax.value) * 108,
];
const path = (a: number[]) =>
    a
        .map((_, i) => {
            const p = xy(a, i);

            return `${i ? 'L' : 'M'}${(p[0] ?? 0).toFixed(1)} ${(p[1] ?? 0).toFixed(1)}`;
        })
        .join(' ');
const lastDot = computed(() => {
    const a = series.value.today;
    const i = Math.min(a.length - 1, props.home.intraday?.hour ?? a.length - 1);

    return xy(a, i);
});
const axis = computed(
    () =>
        ({
            day: ['12 am', '12 pm', 'now'],
            month: ['Start of month', 'Mid-month', 'Today'],
            year: ['Jan', 'Jun', 'Now'],
        })[props.home.period],
);

const RC = 2 * Math.PI * 48;
const ringPct = computed(() => props.home.need.percent ?? 0);
const retTotal = computed(() => props.home.mix.new + props.home.mix.returning);
const retPct = computed(() =>
    retTotal.value
        ? Math.round((props.home.mix.returning * 100) / retTotal.value)
        : 0,
);
const maxVisits = computed(() =>
    Math.max(1, ...props.home.mix.branches.map((b) => b.new + b.returning)),
);
const busy = computed(() => props.home.visits.usual?.percent ?? 0);
const pct = (b: { new: number; returning: number }) =>
    b.new + b.returning
        ? Math.round((b.returning * 100) / (b.new + b.returning))
        : 0;

const reports = computed(() =>
    props.home.links.find((l) => l.title === 'Reports'),
);
const heroLinks = computed(() =>
    props.home.links.filter((l) => l.title !== 'Reports'),
);
const shownCards = computed(() =>
    props.home.cards.filter(
        (x) => props.home.scope === 'all' || x.code === props.home.scope,
    ),
);
</script>

<template>
    <div class="dov" data-test="director-home">
        <section class="dov-sec" aria-labelledby="dov-h">
            <div class="dov-row">
                <div class="dov-grow">
                    <h1 id="dov-h" class="dov-h1">
                        {{ greeting }}, {{ firstName }}
                    </h1>
                    <p class="dov-stamp" data-test="director-date">
                        <span aria-hidden="true" class="dov-live"></span
                        >{{ stamp }}
                    </p>
                </div>
                <div role="group" aria-label="Branch" class="dov-seg">
                    <button
                        v-for="b in [
                            { code: 'all', name: 'Overall' },
                            ...home.branches,
                        ]"
                        :key="b.code"
                        type="button"
                        :aria-pressed="home.scope === b.code"
                        :class="{ on: home.scope === b.code }"
                        @click="go({ scope: b.code })"
                    >
                        {{ b.name }}
                    </button>
                </div>
                <div role="group" aria-label="Period" class="dov-seg">
                    <button
                        v-for="p in [
                            ['day', 'Day'],
                            ['month', 'Month'],
                            ['year', 'Year'],
                        ]"
                        :key="p[0]"
                        type="button"
                        :aria-pressed="home.period === p[0]"
                        :class="{ on: home.period === p[0] }"
                        @click="go({ period: p[0] })"
                    >
                        {{ p[1] }}
                    </button>
                </div>
                <Link v-if="reports" :href="reports.href" class="dov-pill"
                    >Reports →</Link
                >
            </div>
            <p role="status" aria-live="polite" class="dov-scope">
                {{ scopeLine }}
            </p>

            <div class="dov-grid">
                <!-- Money in -->
                <section
                    class="dov-card dov-s2 dov-hero"
                    aria-labelledby="dov-money"
                    data-test="director-money"
                >
                    <div aria-hidden="true" class="dov-glow"></div>
                    <div class="dov-flex">
                        <h3 id="dov-money" class="dov-hero-t">
                            Money in {{ W }}
                        </h3>
                        <span
                            v-if="home.money.changePercent !== null"
                            class="dov-chip dov-chip-dark"
                            >{{ delta(home.money.changePercent) }}</span
                        >
                    </div>
                    <div class="dov-hero-v">{{ home.money.text }}</div>
                    <div class="dov-hero-c">
                        {{ CMP }}: {{ home.money.previousText }}
                    </div>
                    <div class="dov-mini">
                        <div>
                            <div class="dov-mini-v">
                                {{ home.queue.waiting ?? 0 }}
                            </div>
                            <div class="dov-mini-k">waiting now</div>
                        </div>
                        <div>
                            <div class="dov-mini-v">
                                {{
                                    home.queue.averageWait === null
                                        ? '—'
                                        : home.queue.averageWait + ' min'
                                }}
                            </div>
                            <div class="dov-mini-k">average wait</div>
                        </div>
                    </div>
                    <div class="dov-chart">
                        <svg
                            role="img"
                            :aria-label="`Money in ${W}, building up to ${home.money.text}, against ${home.money.previousText} ${CMP.toLowerCase()}`"
                            viewBox="0 0 600 120"
                            preserveAspectRatio="none"
                        >
                            <defs>
                                <linearGradient
                                    id="dov-hg"
                                    x1="0"
                                    y1="0"
                                    x2="0"
                                    y2="1"
                                >
                                    <stop
                                        offset="0"
                                        stop-color="#ffffff"
                                        stop-opacity="0.42"
                                    />
                                    <stop
                                        offset="1"
                                        stop-color="#ffffff"
                                        stop-opacity="0"
                                    />
                                </linearGradient>
                            </defs>
                            <path
                                :d="path(series.today) + ' L600 120 L0 120 Z'"
                                fill="url(#dov-hg)"
                            />
                            <path
                                :d="path(series.yesterday)"
                                fill="none"
                                stroke="#ffffff"
                                stroke-opacity="0.55"
                                stroke-width="2"
                                stroke-dasharray="4 5"
                                vector-effect="non-scaling-stroke"
                            />
                            <path
                                :d="path(series.today)"
                                fill="none"
                                stroke="#ffffff"
                                stroke-width="2.6"
                                stroke-linejoin="round"
                                stroke-linecap="round"
                                vector-effect="non-scaling-stroke"
                            />
                        </svg>
                        <span
                            aria-hidden="true"
                            class="dov-dot"
                            :style="{
                                left: (lastDot[0] ?? 0) / 6 + '%',
                                top: ((lastDot[1] ?? 0) / 120) * 110 + 'px',
                            }"
                        ></span>
                    </div>
                    <div class="dov-axis">
                        <span>{{ axis[0] }}</span
                        ><span>{{ axis[1] }}</span
                        ><span>{{ axis[2] }}</span>
                    </div>
                    <div class="dov-legend">
                        <span
                            ><span class="dov-leg-now"></span>This
                            {{
                                { day: 'day', month: 'month', year: 'year' }[
                                    home.period
                                ]
                            }}</span
                        ><span><span class="dov-leg-cmp"></span>{{ CMP }}</span>
                    </div>
                    <div class="dov-links">
                        <Link
                            v-for="l in heroLinks"
                            :key="l.href"
                            :href="l.href"
                            class="dov-hl"
                            >{{ l.title }} →</Link
                        >
                        <button
                            type="button"
                            class="dov-hl dov-hl-solid"
                            :aria-expanded="!!open.m"
                            @click="tog('m')"
                        >
                            {{ open.m ? 'Hide details' : 'Details' }}
                        </button>
                    </div>
                    <div v-if="open.m" class="dov-hfold">
                        <div
                            v-for="c in shownCards"
                            :key="c.code"
                            class="dov-hrow"
                        >
                            <span>{{ c.name }}</span
                            ><b>{{ c.moneyText }}</b>
                        </div>
                    </div>
                </section>

                <!-- Visits -->
                <section
                    class="dov-card"
                    aria-labelledby="dov-pt"
                    data-test="director-visits"
                >
                    <div class="dov-flex dov-gap8">
                        <h3 id="dov-pt" class="dov-t">Visits {{ W }}</h3>
                        <span
                            v-if="home.visits.changePercent !== null"
                            class="dov-chip"
                            :class="
                                home.visits.changePercent >= 0
                                    ? 'dov-good'
                                    : 'dov-warn'
                            "
                            >{{ delta(home.visits.changePercent) }}</span
                        >
                    </div>
                    <div class="dov-big46">{{ home.visits.count }}</div>
                    <div class="dov-cmp">
                        {{ CMP }}: {{ home.visits.previous }}
                    </div>
                    <div class="dov-busy">
                        <div class="dov-between">
                            <span>Busy-ness</span
                            ><b>{{
                                home.visits.usual
                                    ? home.visits.usual.percent + '%'
                                    : '—'
                            }}</b>
                        </div>
                        <div aria-hidden="true" class="dov-bar8">
                            <div
                                class="dov-bar-fill dov-grad"
                                :style="{ width: Math.min(100, busy) + '%' }"
                            ></div>
                        </div>
                        <span class="dov-note">{{
                            home.visits.usual
                                ? `So far, of a usual weekday (${home.visits.usual.average} patients)`
                                : 'Shown for Day only'
                        }}</span>
                    </div>
                    <div class="dov-push">
                        <button
                            type="button"
                            class="dov-det"
                            :aria-expanded="!!open.p"
                            @click="tog('p')"
                        >
                            {{ open.p ? 'Hide details' : 'Details' }}
                        </button>
                    </div>
                    <div v-if="open.p" class="dov-fold">
                        <div
                            v-for="b in home.mix.branches"
                            :key="b.name"
                            class="dov-drow"
                        >
                            <span>{{ b.name }}</span
                            ><span>{{ b.new + b.returning }}</span>
                        </div>
                        <div class="dov-drow">
                            <span>Waiting now</span
                            ><span>{{ home.queue.waiting ?? 0 }}</span>
                        </div>
                    </div>
                </section>

                <!-- Today vs daily need -->
                <section
                    class="dov-card"
                    aria-labelledby="dov-tg"
                    data-test="director-need"
                >
                    <h3 id="dov-tg" class="dov-t">Today vs daily need</h3>
                    <div class="dov-ringrow">
                        <svg
                            role="img"
                            :aria-label="`${ringPct} percent of the daily need`"
                            viewBox="0 0 120 120"
                            class="dov-ring104"
                        >
                            <defs>
                                <linearGradient
                                    id="dov-rg"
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
                                cx="60"
                                cy="60"
                                r="48"
                                fill="none"
                                class="dov-track"
                                stroke-width="12"
                            />
                            <circle
                                cx="60"
                                cy="60"
                                r="48"
                                fill="none"
                                stroke="url(#dov-rg)"
                                stroke-width="12"
                                stroke-linecap="round"
                                :stroke-dasharray="`${(Math.min(100, ringPct) / 100) * RC} ${RC}`"
                                transform="rotate(-90 60 60)"
                            />
                            <text
                                x="60"
                                y="66"
                                text-anchor="middle"
                                font-size="24"
                                font-weight="700"
                                class="dov-svgtext"
                            >
                                {{ ringPct }}%
                            </text>
                        </svg>
                        <div class="dov-col2">
                            <span class="dov-v26">{{
                                home.need.todayText ?? 'RM 0.00'
                            }}</span>
                            <span class="dov-cmp">{{
                                home.need.state === 'none'
                                    ? 'No target set'
                                    : home.need.neededText
                                      ? `sales today, of ${home.need.neededText} needed`
                                      : 'sales today · daily need reached'
                            }}</span>
                        </div>
                    </div>
                    <span
                        class="dov-pace"
                        :class="
                            home.need.state === 'set'
                                ? 'dov-warn-t'
                                : 'dov-good-t'
                        "
                        >{{
                            home.need.state === 'none'
                                ? 'Set a sales target to see the daily need'
                                : home.need.state === 'reached'
                                  ? 'Daily need reached'
                                  : `${home.need.neededText} needed a day to stay on target`
                        }}</span
                    >
                    <div class="dov-push">
                        <Link
                            v-if="home.need.state === 'none' && home.need.href"
                            :href="home.need.href"
                            class="dov-det"
                            >Set a sales target</Link
                        >
                    </div>
                </section>

                <!-- Returning and new -->
                <section
                    class="dov-card dov-s2 dov-gap14"
                    aria-labelledby="dov-ret"
                    data-test="director-mix"
                >
                    <div class="dov-baseline">
                        <h3 id="dov-ret" class="dov-t16">
                            Returning and new patients {{ W }}
                        </h3>
                        <span class="dov-sub">{{
                            home.scope === 'all'
                                ? 'All branches · each branch below'
                                : scopeName
                        }}</span>
                    </div>
                    <div class="dov-ringrow dov-gap22">
                        <svg
                            role="img"
                            :aria-label="`${retPct} percent returning`"
                            viewBox="0 0 120 120"
                            class="dov-ring120"
                        >
                            <circle
                                cx="60"
                                cy="60"
                                r="48"
                                fill="none"
                                class="dov-track2"
                                stroke-width="14"
                            />
                            <circle
                                cx="60"
                                cy="60"
                                r="48"
                                fill="none"
                                stroke="#007aff"
                                stroke-width="14"
                                :stroke-dasharray="`${(retPct / 100) * RC} ${RC}`"
                                transform="rotate(-90 60 60)"
                            />
                            <text
                                x="60"
                                y="60"
                                text-anchor="middle"
                                font-size="25"
                                font-weight="700"
                                class="dov-svgtext"
                            >
                                {{ retPct }}%
                            </text>
                            <text
                                x="60"
                                y="77"
                                text-anchor="middle"
                                font-size="10.5"
                                class="dov-svgsub"
                            >
                                returning
                            </text>
                        </svg>
                        <div class="dov-counts">
                            <div>
                                <div class="dov-v32">
                                    {{ home.mix.returning }}
                                </div>
                                <div class="dov-ck">
                                    <span class="dov-d dov-d1"></span>Returning
                                    patients
                                </div>
                            </div>
                            <div>
                                <div class="dov-v32">{{ home.mix.new }}</div>
                                <div class="dov-ck">
                                    <span class="dov-d dov-d2"></span>New
                                    patients
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="dov-rows">
                        <div
                            v-for="b in home.mix.branches"
                            :key="b.name"
                            class="dov-rrow"
                            :title="`${b.name}: ${b.returning} returning, ${b.new} new`"
                        >
                            <span class="dov-rname">{{ b.name }}</span>
                            <div class="dov-rtrack">
                                <div
                                    class="dov-rwrap"
                                    :style="{
                                        width:
                                            home.scope === 'all'
                                                ? ((b.new + b.returning) *
                                                      100) /
                                                      maxVisits +
                                                  '%'
                                                : '100%',
                                    }"
                                >
                                    <span
                                        class="dov-rret"
                                        :style="{ width: pct(b) + '%' }"
                                    ></span
                                    ><span class="dov-rnew"></span>
                                </div>
                            </div>
                            <span class="dov-rv"
                                >{{ b.returning }} returning · {{ b.new }} new ·
                                {{ pct(b) }}%</span
                            >
                        </div>
                    </div>
                    <span class="dov-sub"
                        >Returning: came to Klinik Putrijaya before. New: first
                        ever visit. Hover a bar for the numbers.</span
                    >
                </section>

                <!-- Panels -->
                <section
                    class="dov-card dov-s2 dov-gap10"
                    aria-labelledby="dov-pn"
                    data-test="director-panel"
                >
                    <div class="dov-baseline">
                        <h3 id="dov-pn" class="dov-t16">
                            Still to come from Panels
                        </h3>
                        <span class="dov-sub"
                            >Right now · not changed by Day, Month or Year</span
                        >
                    </div>
                    <div class="dov-big40">{{ home.panel.stillText }}</div>
                    <div
                        role="img"
                        :aria-label="`Panel claims open ${home.panel.claimsText} and not yet claimed ${home.panel.unclaimedText}`"
                        class="dov-pbar"
                    >
                        <span
                            class="dov-rret"
                            :style="{ width: home.panel.claimsPercent + '%' }"
                        ></span
                        ><span class="dov-rnew"></span>
                    </div>
                    <div class="dov-leg2">
                        <span
                            ><span class="dov-d dov-d1"></span>Panel claims open
                            <b>{{ home.panel.claimsText }}</b></span
                        >
                        <span
                            ><span class="dov-d dov-d2"></span>Not yet claimed
                            <b>{{ home.panel.unclaimedText }}</b></span
                        >
                    </div>
                    <span
                        class="dov-pace"
                        :class="
                            home.panel.over90Text ? 'dov-warn-t' : 'dov-good-t'
                        "
                        >{{
                            home.panel.over90Text
                                ? `${home.panel.over90Text} over 90 days`
                                : 'None over 90 days'
                        }}</span
                    >
                    <div class="dov-links2">
                        <Link
                            v-if="home.panel.href"
                            :href="home.panel.href"
                            class="dov-a"
                            >Panel summary →</Link
                        >
                        <button
                            type="button"
                            class="dov-det dov-ml"
                            :aria-expanded="!!open.n"
                            @click="tog('n')"
                        >
                            {{ open.n ? 'Hide details' : 'Details' }}
                        </button>
                    </div>
                    <div v-if="open.n" class="dov-fold">
                        <div
                            v-for="r in home.panel.rows"
                            :key="r.name"
                            class="dov-drow"
                        >
                            <span>{{ r.name }}</span
                            ><span
                                >open {{ r.openText }} · not claimed
                                {{ r.unclaimedText }} · {{ r.over90Text }} over
                                90 days</span
                            >
                        </div>
                    </div>
                </section>

                <!-- By branch -->
                <section
                    v-if="home.scope === 'all'"
                    class="dov-full dov-gap12"
                    aria-labelledby="dov-by"
                    data-test="director-cards"
                >
                    <div class="dov-baseline">
                        <h3 id="dov-by" class="dov-t16">By branch</h3>
                        <span class="dov-sub"
                            >Each branch is measured on its own. Press a branch
                            to see only that branch.</span
                        >
                    </div>
                    <div class="dov-bgrid">
                        <button
                            v-for="c in home.cards"
                            :key="c.code"
                            type="button"
                            class="dov-bc"
                            :aria-label="`Show ${c.name} only`"
                            @click="go({ scope: c.code })"
                        >
                            <span class="dov-flex dov-gap8"
                                ><span class="dov-bname">{{ c.name }}</span
                                ><span class="dov-chip dov-good"
                                    >Open today</span
                                ></span
                            >
                            <span class="dov-sub dov-mt6"
                                >Money in {{ W }}</span
                            >
                            <span class="dov-v28">{{ c.moneyText }}</span>
                            <span class="dov-bline"
                                >{{ c.visits }} patients ·
                                {{
                                    c.returningPercent === null
                                        ? '—'
                                        : c.returningPercent + '%'
                                }}
                                returning</span
                            >
                            <span aria-hidden="true" class="dov-bar6"
                                ><span
                                    class="dov-bar-fill"
                                    :style="{
                                        width:
                                            Math.min(
                                                100,
                                                c.targetPercent ?? 0,
                                            ) + '%',
                                        background: '#007aff',
                                    }"
                                ></span
                            ></span>
                            <span class="dov-sub"
                                >Sales this month {{ c.salesText
                                }}{{
                                    c.targetPercent === null
                                        ? ' · No target set'
                                        : ` · ${c.targetPercent}% of target`
                                }}</span
                            >
                            <span class="dov-bdet">Details →</span>
                        </button>
                    </div>
                </section>

                <!-- Decisions and stock -->
                <section class="dov-full dov-gap12" aria-labelledby="dov-dec">
                    <div class="dov-baseline">
                        <h3 id="dov-dec" class="dov-t16">
                            Decisions and stock
                        </h3>
                        <span class="dov-sub"
                            >Whole clinic and central store · not changed by the
                            switches</span
                        >
                    </div>
                    <div class="dov-dgrid">
                        <Link
                            v-if="approvals?.href"
                            :href="approvals.href"
                            class="dov-card dov-dk"
                        >
                            <span class="dov-sub"
                                >Approvals waiting for you</span
                            >
                            <span class="dov-v24 dov-blue">{{
                                approvals.total
                            }}</span>
                            <span class="dov-sub">Open to decide</span>
                        </Link>
                        <div v-else class="dov-card dov-dk">
                            <span class="dov-sub"
                                >Approvals waiting for you</span
                            >
                            <span class="dov-v24 dov-blue">{{
                                approvals?.total ?? 0
                            }}</span>
                            <span class="dov-sub">Open to decide</span>
                        </div>
                        <div
                            v-for="t in [
                                'Purchase orders to approve',
                                'Central store items at or below reorder level',
                                'Stock expiring within 60 days',
                                'Transfer differences open',
                            ]"
                            :key="t"
                            class="dov-card dov-dk"
                        >
                            <span class="dov-sub">{{ t }}</span>
                            <span class="dov-v24">—</span>
                            <span class="dov-sub">Not counted here yet</span>
                        </div>
                    </div>
                </section>

                <!-- Insights -->
                <section
                    class="dov-card dov-full dov-ins"
                    aria-labelledby="dov-ins"
                >
                    <div class="dov-grow">
                        <h3 id="dov-ins" class="dov-t16">
                            More detail (Insights)
                        </h3>
                        <p class="dov-sub">
                            Sales, clinic time, payments, stock and patients,
                            with rankings and downloads. Closed to keep the page
                            simple.
                        </p>
                    </div>
                    <Link v-if="reports" :href="reports.href" class="dov-solid"
                        >Show more detail</Link
                    >
                </section>

                <section
                    class="dov-full"
                    aria-label="How these numbers are counted"
                >
                    <button
                        type="button"
                        class="dov-pill dov-self"
                        :aria-expanded="!!open.h"
                        @click="tog('h')"
                    >
                        {{
                            open.h
                                ? 'Hide how these numbers are counted'
                                : 'How these numbers are counted'
                        }}
                    </button>
                    <div v-if="open.h" class="dov-notes">
                        <p>
                            <b>Money in:</b> cash plus non-cash receipts by
                            receipt date, after reversals (the Daily summary's
                            total received). Panel cover is not money received.
                        </p>
                        <p>
                            <b>Same time yesterday:</b> what was collected, or
                            how many patients had arrived, up to this time
                            yesterday.
                        </p>
                        <p>
                            <b>Returning and new patients:</b> a patient's first
                            ever visit is new, otherwise returning, counted once
                            per branch in the period.
                        </p>
                        <p>
                            <b>Still to come from Panels:</b> claims open plus
                            approved Panel invoices not yet claimed.
                        </p>
                    </div>
                </section>
            </div>
        </section>
    </div>
</template>

<style>
.space-shell[data-classic-frame] .space-main.is-day > .dov {
    grid-column: 1 / -1;
}
.dov {
    --dov-card: #ffffff;
    --dov-ink: #1d1d1f;
    --dov-ink2: #3a3a3c;
    --dov-mute: #6e6e73;
    --dov-track: #ececf0;
    --dov-soft: #f5f5f7;
    --dov-line: #f2f2f5;
    --dov-ring: rgba(0, 0, 0, 0.06);
    font-family:
        -apple-system, BlinkMacSystemFont, 'SF Pro Text', Inter, 'Segoe UI',
        sans-serif;
    color: var(--dov-ink);
    font-size: 14px;
    line-height: 1.45;
    min-width: 0;
}
.dark .dov {
    --dov-card: #1c1c1e;
    --dov-ink: #f5f5f7;
    --dov-ink2: #d1d1d6;
    --dov-mute: #98989f;
    --dov-track: #3a3a3c;
    --dov-soft: #2c2c2e;
    --dov-line: #2c2c2e;
    --dov-ring: rgba(255, 255, 255, 0.1);
}
.dov-sec {
    display: flex;
    flex-direction: column;
    gap: 16px;
    min-width: 0;
}
.dov-row {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.dov-grow {
    flex: 1 1 260px;
    min-width: 0;
}
.dov-h1 {
    margin: 0;
    font-size: 28px;
    font-weight: 600;
    letter-spacing: -0.025em;
}
.dov-stamp {
    margin: 3px 0 0;
    font-size: 12.5px;
    color: var(--dov-mute);
}
.dov-live {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #34c759;
    margin-right: 6px;
    vertical-align: 1px;
}
.dov-seg {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 2px;
    background: var(--dov-card);
    border-radius: 980px;
    padding: 3px;
    box-shadow: 0 0 0 1px var(--dov-ring);
}
.dov-seg button {
    border: 0;
    cursor: pointer;
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    border-radius: 980px;
    padding: 0 14px;
    min-height: 36px;
    background: transparent;
    color: var(--dov-ink2);
    transition:
        background-color 200ms ease,
        color 200ms ease;
}
.dov-seg button.on {
    background: rgba(0, 122, 255, 0.08);
    color: #0062cc;
}
.dark .dov-seg button.on {
    color: #64a8ff;
}
.dov-pill {
    display: inline-flex;
    align-items: center;
    min-height: 40px;
    padding: 0 14px;
    border: 0;
    border-radius: 980px;
    background: var(--dov-card);
    color: inherit;
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    box-shadow: 0 0 0 1px var(--dov-ring);
    cursor: pointer;
    text-decoration: none;
}
.dov-self {
    align-self: flex-start;
    min-height: 36px;
}
.dov-scope {
    margin: -6px 0 0;
    font-size: 13px;
    color: var(--dov-ink2);
}
.dov-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    align-items: stretch;
}
.dov-s2 {
    grid-column: span 2;
}
.dov-full {
    grid-column: 1 / -1;
    display: flex;
    flex-direction: column;
    min-width: 0;
}
@media (max-width: 1100px) {
    .dov-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 640px) {
    .dov-grid {
        grid-template-columns: minmax(0, 1fr);
    }
    .dov-s2 {
        grid-column: auto;
    }
    .dov-h1 {
        font-size: 24px;
    }
}
.dov-card {
    background: var(--dov-card);
    border-radius: 14px;
    padding: 22px;
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 0;
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.05),
        0 0 0 1px var(--dov-ring);
    transition:
        transform 0.18s ease,
        box-shadow 0.18s ease;
    color: inherit;
    text-decoration: none;
}
.dov-card:hover {
    transform: translateY(-2px);
    box-shadow:
        0 12px 28px rgba(0, 0, 0, 0.08),
        0 1px 2px rgba(0, 0, 0, 0.04);
}
@media (prefers-reduced-motion: reduce) {
    .dov-card,
    .dov-card:hover {
        transition: none;
        transform: none;
    }
}
.dov-hero {
    position: relative;
    overflow: hidden;
    padding: 24px 26px 20px;
    color: #ffffff;
    gap: 4px;
    background: radial-gradient(
        120% 140% at 0% 0%,
        #5ac8fa 0%,
        #007aff 38%,
        #0062cc 100%
    );
    box-shadow: 0 18px 40px rgba(0, 98, 204, 0.22);
}
.dov-glow {
    position: absolute;
    right: -60px;
    top: -80px;
    width: 260px;
    height: 260px;
    border-radius: 50%;
    background: radial-gradient(
        circle,
        rgba(255, 255, 255, 0.28),
        rgba(255, 255, 255, 0) 70%
    );
}
.dov-flex {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.dov-gap8 {
    gap: 8px;
}
.dov-hero-t {
    margin: 0;
    font-size: 15px;
    font-weight: 600;
    opacity: 0.92;
}
.dov-hero-v {
    font-size: clamp(30px, 9vw, 56px);
    font-weight: 700;
    letter-spacing: -0.04em;
    line-height: 1.05;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.dov-hero-c {
    font-size: 13px;
    opacity: 0.88;
    font-variant-numeric: tabular-nums;
}
.dov-mini {
    display: flex;
    gap: 22px;
    flex-wrap: wrap;
    margin-top: 8px;
}
.dov-mini-v {
    font-size: 24px;
    font-weight: 600;
    letter-spacing: -0.02em;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}
.dov-mini-k {
    font-size: 12.5px;
    opacity: 0.85;
    margin-top: 3px;
}
.dov-chart {
    position: relative;
    margin-top: 10px;
}
.dov-chart svg {
    display: block;
    width: 100%;
    height: 110px;
    overflow: visible;
}
.dov-dot {
    position: absolute;
    width: 10px;
    height: 10px;
    margin: -5px 0 0 -5px;
    border-radius: 50%;
    background: #ffffff;
    box-shadow: 0 0 0 4px rgba(255, 255, 255, 0.25);
}
.dov-axis {
    display: flex;
    justify-content: space-between;
    font-size: 11px;
    opacity: 0.8;
}
.dov-legend {
    display: flex;
    gap: 14px;
    font-size: 11.5px;
    opacity: 0.85;
    flex-wrap: wrap;
}
.dov-leg-now,
.dov-leg-cmp {
    display: inline-block;
    width: 14px;
    height: 0;
    vertical-align: 3px;
    margin-right: 6px;
}
.dov-leg-now {
    border-top: 2.5px solid #fff;
}
.dov-leg-cmp {
    border-top: 2px dashed rgba(255, 255, 255, 0.7);
}
.dov-links {
    display: flex;
    gap: 8px;
    margin-top: 10px;
    flex-wrap: wrap;
    align-items: center;
}
.dov-hl {
    display: inline-flex;
    align-items: center;
    min-height: 36px;
    padding: 0 14px;
    border: 0;
    border-radius: 980px;
    background: rgba(255, 255, 255, 0.18);
    color: #fff;
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
}
.dov-hl-solid {
    margin-left: auto;
    background: rgba(255, 255, 255, 0.92);
    color: #0062cc;
}
.dov-hfold {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding-top: 12px;
    margin-top: 10px;
    border-top: 1px solid rgba(255, 255, 255, 0.25);
}
.dov-hrow {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    font-size: 12.5px;
}
.dov-chip {
    display: inline-flex;
    align-items: center;
    font-size: 12px;
    font-weight: 600;
    border-radius: 980px;
    padding: 2px 9px;
    white-space: nowrap;
}
.dov-chip-dark {
    background: rgba(255, 255, 255, 0.22);
    color: #fff;
}
.dov-good {
    background: #e9f8ee;
    color: #1d7a3a;
}
.dov-warn {
    background: #fff4dc;
    color: #8a5a00;
}
.dov-good-t {
    color: #1d7a3a;
}
.dov-warn-t {
    color: #8a5a00;
}
.dark .dov-good-t {
    color: #30d158;
}
.dark .dov-warn-t {
    color: #ffb340;
}
.dov-t {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    color: var(--dov-ink2);
}
.dov-t16 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
}
.dov-big46 {
    font-size: clamp(34px, 9vw, 46px);
    font-weight: 700;
    letter-spacing: -0.035em;
    line-height: 1.05;
    font-variant-numeric: tabular-nums;
}
.dov-big40 {
    font-size: clamp(30px, 8vw, 40px);
    font-weight: 700;
    letter-spacing: -0.035em;
    line-height: 1.05;
    font-variant-numeric: tabular-nums;
}
.dov-cmp,
.dov-sub {
    font-size: 12.5px;
    color: var(--dov-mute);
    font-variant-numeric: tabular-nums;
}
.dov-note {
    font-size: 12px;
    color: var(--dov-mute);
}
.dov-busy {
    margin-top: 6px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.dov-between {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    font-size: 12.5px;
    color: var(--dov-ink2);
}
.dov-between b {
    font-weight: 600;
    color: var(--dov-ink);
}
.dov-bar8 {
    height: 8px;
    border-radius: 980px;
    background: var(--dov-track);
    overflow: hidden;
}
.dov-bar6 {
    display: block;
    height: 6px;
    border-radius: 980px;
    background: var(--dov-track);
    overflow: hidden;
    margin-top: 8px;
}
.dov-bar-fill {
    display: block;
    height: 100%;
    border-radius: 980px;
}
.dov-grad {
    background: linear-gradient(90deg, #5ac8fa, #0062cc);
}
.dov-push {
    margin-top: auto;
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}
.dov-det {
    border: 0;
    cursor: pointer;
    font: inherit;
    font-size: 12.5px;
    font-weight: 600;
    min-height: 32px;
    padding: 0 12px;
    border-radius: 980px;
    background: var(--dov-soft);
    color: var(--dov-ink2);
    display: inline-flex;
    align-items: center;
    text-decoration: none;
}
.dov-ml {
    margin-left: auto;
}
.dov-fold {
    display: flex;
    flex-direction: column;
    gap: 3px;
    padding-top: 10px;
    border-top: 1px solid var(--dov-line);
}
.dov-drow {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    font-size: 12.5px;
    color: var(--dov-mute);
}
.dov-drow span:last-child {
    color: var(--dov-ink);
    font-weight: 500;
    font-variant-numeric: tabular-nums;
}
.dov-ringrow {
    display: flex;
    align-items: center;
    gap: 14px;
}
.dov-gap22 {
    gap: 22px;
    flex-wrap: wrap;
}
.dov-ring104 {
    flex: none;
    width: 104px;
    height: 104px;
}
.dov-ring120 {
    flex: none;
    width: 120px;
    height: 120px;
}
.dov-track {
    stroke: #f0f0f3;
}
.dov-track2 {
    stroke: #d6e8ff;
}
.dark .dov-track {
    stroke: #3a3a3c;
}
.dark .dov-track2 {
    stroke: #1f3a5f;
}
.dov-svgtext {
    fill: var(--dov-ink);
}
.dov-svgsub {
    fill: var(--dov-mute);
}
.dov-col2 {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.dov-v26 {
    font-size: clamp(20px, 6.5vw, 26px);
    font-weight: 700;
    letter-spacing: -0.025em;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.dov-pace {
    font-size: 12.5px;
    font-weight: 600;
}
.dov-gap14 {
    gap: 14px;
}
.dov-gap12 {
    gap: 12px;
}
.dov-gap10 {
    gap: 10px;
}
.dov-baseline {
    display: flex;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
}
.dov-counts {
    display: flex;
    gap: 26px;
    flex-wrap: wrap;
}
.dov-v32 {
    font-size: 32px;
    font-weight: 700;
    letter-spacing: -0.03em;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}
.dov-ck {
    font-size: 12.5px;
    color: var(--dov-mute);
    margin-top: 4px;
}
.dov-d {
    display: inline-block;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    margin-right: 6px;
}
.dov-d1 {
    background: #007aff;
}
.dov-d2 {
    background: #9ec9ff;
}
.dov-rows {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.dov-rrow {
    display: grid;
    grid-template-columns: minmax(84px, 120px) minmax(0, 1fr) auto;
    gap: 12px;
    align-items: center;
}
.dov-rname {
    font-size: 13px;
    font-weight: 500;
}
.dov-rtrack {
    height: 12px;
    border-radius: 980px;
    background: var(--dov-line);
    overflow: hidden;
}
.dov-rwrap {
    display: flex;
    height: 100%;
}
.dov-rret {
    display: block;
    height: 100%;
    background: #007aff;
}
.dov-rnew {
    display: block;
    height: 100%;
    background: #9ec9ff;
    flex: 1;
}
.dov-rv {
    font-size: 12.5px;
    color: var(--dov-ink2);
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
@media (max-width: 640px) {
    .dov-rrow {
        grid-template-columns: minmax(0, 1fr);
        gap: 4px;
    }
    .dov-rv {
        white-space: normal;
    }
}
.dov-pbar {
    display: flex;
    height: 14px;
    border-radius: 980px;
    overflow: hidden;
    background: var(--dov-line);
}
.dov-leg2 {
    display: flex;
    gap: 18px;
    flex-wrap: wrap;
    font-size: 12.5px;
    color: var(--dov-ink2);
}
.dov-leg2 b {
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}
.dov-links2 {
    margin-top: auto;
    display: flex;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
}
.dov-a {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--dov-ink2);
    display: inline-flex;
    align-items: center;
    min-height: 32px;
    text-decoration: none;
}
.dov-bgrid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 14px;
}
.dov-bc {
    all: unset;
    box-sizing: border-box;
    cursor: pointer;
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
    padding: 18px 20px;
    border-radius: 14px;
    background: var(--dov-card);
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.05),
        0 0 0 1px var(--dov-ring);
    min-height: 44px;
}
.dov-bc:focus-visible,
.dov-seg button:focus-visible,
.dov-det:focus-visible,
.dov-pill:focus-visible {
    outline: 2px solid #007aff;
    outline-offset: 2px;
}
.dov-bname {
    font-size: 15px;
    font-weight: 600;
}
.dov-mt6 {
    margin-top: 6px;
}
.dov-v28 {
    font-size: 28px;
    font-weight: 700;
    letter-spacing: -0.025em;
    font-variant-numeric: tabular-nums;
}
.dov-bline {
    font-size: 12.5px;
    color: var(--dov-ink2);
    font-variant-numeric: tabular-nums;
}
.dov-bdet {
    font-size: 12.5px;
    font-weight: 600;
    color: #0062cc;
    margin-top: 4px;
}
.dark .dov-bdet {
    color: #64a8ff;
}
.dov-dgrid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
    gap: 12px;
}
.dov-dk {
    padding: 16px 18px;
    gap: 4px;
}
.dov-v24 {
    font-size: 24px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}
.dov-blue {
    color: #0062cc;
}
.dark .dov-blue {
    color: #64a8ff;
}
.dov-ins {
    flex-direction: row;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    padding: 20px 22px;
}
.dov-solid {
    display: inline-flex;
    align-items: center;
    min-height: 40px;
    padding: 0 16px;
    border-radius: 980px;
    background: #007aff;
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
}
.dov-notes {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 8px 2px;
}
.dov-notes p {
    margin: 0;
    font-size: 12px;
    color: var(--dov-mute);
}
.dov-notes b {
    color: var(--dov-ink2);
    font-weight: 600;
}
</style>
