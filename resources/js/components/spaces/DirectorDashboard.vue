<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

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

const props = defineProps<{ home: DirectorHome; timezone: string | null }>();
const page = usePage();
const firstName = computed(
    () => (page.props.auth.user?.name ?? '').split(' ')[0] ?? '',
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
const dateLine = computed(() =>
    new Intl.DateTimeFormat('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        timeZone: zone.value,
    }).format(now.value),
);

const words = computed(
    () =>
        ({
            day: { now: 'today', before: 'same time yesterday' },
            month: { now: 'this month', before: 'same point last month' },
            year: { now: 'this year', before: 'same point last year' },
        })[props.home.period],
);

const go = (data: { scope?: string; period?: string }) =>
    router.reload({
        data: {
            scope: props.home.scope,
            period: props.home.period,
            ...data,
        },
    });

const change = (p: number | null) =>
    p === null ? '' : `${p > 0 ? '+' : ''}${p}%`;

// Intraday line: cumulative receipts by hour, today solid and yesterday dashed, on one shared scale.
const chart = computed(() => {
    const d = props.home.intraday;

    if (!d) {
        return null;
    }

    const max = Math.max(1, ...d.today, ...d.yesterday);
    const x = (i: number) => (i / 23) * 300;
    const y = (v: number) => 56 - (v / max) * 52;
    const line = (a: number[]) =>
        a.map((v, i) => `${i === 0 ? 'M' : 'L'}${x(i)},${y(v)}`).join(' ');

    return { today: line(d.today), yesterday: line(d.yesterday) };
});

const ring = computed(() => {
    const p = props.home.need.percent ?? 0;
    const c = 2 * Math.PI * 34;

    return { c, dash: (Math.min(100, p) / 100) * c };
});

const mixTotal = computed(
    () => props.home.mix.new + props.home.mix.returning || 1,
);
</script>

<template>
    <div class="contents" data-test="director-home">
        <header class="day-wide flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-2xl font-semibold tracking-tight">
                    {{ greeting }}, {{ firstName }}
                </h2>
                <p class="space-muted" data-test="director-date">
                    {{ dateLine }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <div
                    class="inline-flex rounded-full border p-0.5"
                    role="group"
                    aria-label="Branch"
                >
                    <button
                        v-for="b in [
                            { code: 'all', name: 'Overall' },
                            ...home.branches,
                        ]"
                        :key="b.code"
                        type="button"
                        class="min-h-9 rounded-full px-3 text-[13px] font-medium max-lg:min-h-11"
                        :class="
                            home.scope === b.code
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:bg-muted'
                        "
                        :aria-pressed="home.scope === b.code"
                        @click="go({ scope: b.code })"
                    >
                        {{ b.name }}
                    </button>
                </div>
                <div
                    class="inline-flex rounded-full border p-0.5"
                    role="group"
                    aria-label="Period"
                >
                    <button
                        v-for="p in ['day', 'month', 'year']"
                        :key="p"
                        type="button"
                        class="min-h-9 rounded-full px-3 text-[13px] font-medium capitalize max-lg:min-h-11"
                        :class="
                            home.period === p
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:bg-muted'
                        "
                        :aria-pressed="home.period === p"
                        @click="go({ period: p })"
                    >
                        {{ p }}
                    </button>
                </div>
                <Link
                    v-for="l in home.links.filter((x) => x.title === 'Reports')"
                    :key="l.href"
                    :href="l.href"
                    class="inline-flex min-h-9 items-center rounded-full border border-primary px-3.5 text-[13px] font-medium text-primary hover:bg-primary/10 max-lg:min-h-11"
                    >Reports</Link
                >
            </div>
        </header>

        <section
            class="day-wide rounded-2xl bg-primary p-5 text-primary-foreground shadow-card"
            aria-labelledby="dir-money"
            data-test="director-money"
        >
            <div class="grid gap-5 lg:grid-cols-[1fr_320px]">
                <div>
                    <h2 id="dir-money" class="text-sm font-medium opacity-90">
                        Money in {{ words.now }}
                    </h2>
                    <p
                        class="text-4xl font-semibold tracking-tight tabular-nums"
                    >
                        {{ home.money.text }}
                    </p>
                    <p class="text-sm opacity-90">
                        {{ words.before }} {{ home.money.previousText }}
                        <template v-if="home.money.changePercent !== null">
                            ({{ change(home.money.changePercent) }})</template
                        >
                    </p>
                    <p
                        v-if="home.queue.waiting !== null"
                        class="mt-3 text-sm opacity-90"
                    >
                        {{ home.queue.waiting }} waiting now<template
                            v-if="home.queue.averageWait !== null"
                        >
                            · average wait
                            {{ home.queue.averageWait }} min</template
                        >
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <Link
                            v-for="l in home.links.filter(
                                (x) => x.title !== 'Reports',
                            )"
                            :key="l.href"
                            :href="l.href"
                            class="inline-flex min-h-9 items-center rounded-full border border-primary-foreground/60 px-3.5 text-[13px] font-medium hover:bg-primary-foreground/15 max-lg:min-h-11"
                            >{{ l.title }}</Link
                        >
                    </div>
                </div>
                <div v-if="chart" aria-hidden="true">
                    <svg
                        viewBox="0 0 300 60"
                        class="h-20 w-full"
                        preserveAspectRatio="none"
                    >
                        <path
                            :d="chart.yesterday"
                            fill="none"
                            stroke="currentColor"
                            stroke-opacity="0.55"
                            stroke-dasharray="4 3"
                            stroke-width="2"
                            vector-effect="non-scaling-stroke"
                        />
                        <path
                            :d="chart.today"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2.5"
                            vector-effect="non-scaling-stroke"
                        />
                    </svg>
                    <p class="text-xs opacity-80">
                        Receipts by hour: today (solid) and yesterday (dashed)
                    </p>
                </div>
            </div>
        </section>

        <section
            class="space-card shadow-card"
            aria-labelledby="dir-visits"
            data-test="director-visits"
        >
            <h2 id="dir-visits">Visits {{ words.now }}</h2>
            <p class="text-3xl font-semibold tabular-nums">
                {{ home.visits.count }}
            </p>
            <p class="space-muted">
                {{ words.before }} {{ home.visits.previous }}
                <template v-if="home.visits.changePercent !== null">
                    ({{ change(home.visits.changePercent) }})</template
                >
            </p>
            <p v-if="home.visits.usual" class="space-muted">
                {{ home.visits.usual.percent }}% of a usual weekday (average
                {{ home.visits.usual.average }} at this time)
            </p>
        </section>

        <section
            class="space-card shadow-card"
            aria-labelledby="dir-need"
            data-test="director-need"
        >
            <h2 id="dir-need">Today vs daily need</h2>
            <div
                v-if="home.need.state !== 'none'"
                class="flex items-center gap-4"
            >
                <svg viewBox="0 0 80 80" class="size-20" aria-hidden="true">
                    <circle
                        cx="40"
                        cy="40"
                        r="34"
                        fill="none"
                        stroke="currentColor"
                        class="text-muted"
                        stroke-width="8"
                    />
                    <circle
                        cx="40"
                        cy="40"
                        r="34"
                        fill="none"
                        stroke="currentColor"
                        class="text-primary"
                        stroke-width="8"
                        stroke-linecap="round"
                        :stroke-dasharray="`${ring.dash} ${ring.c}`"
                        transform="rotate(-90 40 40)"
                    />
                </svg>
                <div>
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ home.need.percent }}%
                    </p>
                    <p class="space-muted">
                        {{ home.need.todayText }} sold today<template
                            v-if="home.need.neededText"
                        >
                            of {{ home.need.neededText }} needed a day</template
                        ><template v-else> · target reached</template>
                    </p>
                </div>
            </div>
            <p v-else class="space-muted">
                No target set<template v-if="home.need.href">
                    ·
                    <Link :href="home.need.href" class="text-link underline"
                        >Set a sales target</Link
                    ></template
                >
            </p>
        </section>

        <section
            class="space-card shadow-card"
            aria-labelledby="dir-mix"
            data-test="director-mix"
        >
            <h2 id="dir-mix">Returning and new patients {{ words.now }}</h2>
            <p class="space-muted">
                {{ home.mix.returning }} returning · {{ home.mix.new }} new
            </p>
            <ul class="mt-2 space-y-2">
                <li v-for="b in home.mix.branches" :key="b.name">
                    <div class="flex justify-between text-[13px]">
                        <span>{{ b.name }}</span>
                        <span class="tabular-nums"
                            >{{ b.returning }} / {{ b.new }}</span
                        >
                    </div>
                    <div
                        class="flex h-2 overflow-hidden rounded-full bg-muted"
                        aria-hidden="true"
                    >
                        <div
                            class="bg-primary"
                            :style="{
                                width:
                                    (b.returning * 100) /
                                        (b.returning + b.new || 1) +
                                    '%',
                            }"
                        ></div>
                    </div>
                </li>
            </ul>
            <p class="sr-only">{{ mixTotal }} patients</p>
        </section>

        <section
            class="space-card shadow-card"
            aria-labelledby="dir-panel"
            data-test="director-panel"
        >
            <h2 id="dir-panel">Still to come from Panels</h2>
            <p class="text-2xl font-semibold tabular-nums">
                {{ home.panel.stillText }}
            </p>
            <p class="space-muted">
                Open claims and not yet claimed<template
                    v-if="home.panel.over90Text"
                >
                    ·
                    <span class="text-warning-strong"
                        >{{ home.panel.over90Text }} over 90 days</span
                    ></template
                >
            </p>
            <Link
                v-if="home.panel.href"
                :href="home.panel.href"
                class="text-[13px] font-medium text-primary hover:underline"
                >Open Panel summary</Link
            >
        </section>

        <section
            class="day-wide grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
            aria-label="By branch"
            data-test="director-cards"
        >
            <article
                v-for="c in home.cards"
                :key="c.code"
                class="space-card shadow-card"
            >
                <h2>{{ c.name }}</h2>
                <dl class="space-y-1 text-[13px]">
                    <div class="flex justify-between">
                        <dt class="space-muted">Money in {{ words.now }}</dt>
                        <dd class="font-medium tabular-nums">
                            {{ c.moneyText }}
                        </dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="space-muted">Visits</dt>
                        <dd class="font-medium tabular-nums">{{ c.visits }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="space-muted">Returning</dt>
                        <dd class="font-medium tabular-nums">
                            {{
                                c.returningPercent === null
                                    ? '–'
                                    : c.returningPercent + '%'
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="space-muted">Sales this month</dt>
                        <dd class="font-medium tabular-nums">
                            {{ c.salesText
                            }}<template v-if="c.targetPercent !== null">
                                · {{ c.targetPercent }}% of target</template
                            ><template v-else> · No target set</template>
                        </dd>
                    </div>
                </dl>
            </article>
        </section>
    </div>
</template>
