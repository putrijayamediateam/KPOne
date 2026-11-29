<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { StatusBadge } from '@/components/ui/status';
import { requestJson } from '@/lib/json-client';

// Clean Look role homes: the "Needs you" card (spec section 7). One list of the next things for this person, a live strip of counts and
// the doctor's own sales line, all read from GET /my-day/next, which reuses each board's own permission and branch checks. The first
// paint comes from the page's `next` prop; the open page then polls. Patients show as a queue number and a short name only.
export type NextThing = {
    kind: string;
    title: string;
    detail: string;
    minutes: number;
    tone: 'plain' | 'amber' | 'red';
    notReady: string | null;
    href: string;
    // The doctor's own waiting patients only: the zone word the Queue board shows them (never a reading).
    triage?: {
        zone: 'red' | 'yellow' | 'green' | null;
        triaged: boolean;
    } | null;
    // Their priority, shown once as a chip (never in the title).
    urgent?: boolean;
};
export type NextBlock = {
    live: Record<string, number> | null;
    things: NextThing[];
    thingsTotal: number;
    sales: {
        month: string;
        branch: string;
        targetSen: number | null;
        achievedSen: number;
        balanceSen: number | null;
        percent: number | null;
        reached: boolean;
        daysLeft: number | null;
    } | null;
};

const props = defineProps<{ next: NextBlock }>();
const emptyBlock: NextBlock = {
    live: null,
    things: [],
    thingsTotal: 0,
    sales: null,
};
const block = ref<NextBlock>(props.next ?? emptyBlock);
let timer: ReturnType<typeof setInterval> | undefined;
let controller: AbortController | undefined;

const liveLabels: Record<string, string> = {
    waiting: 'Waiting',
    serving: 'Serving',
    toDispense: 'To dispense',
    awaitingPayment: 'To collect',
    myWaiting: 'My waiting',
};
const strip = computed(() =>
    Object.entries(block.value.live ?? {})
        .filter(([key]) => key in liveLabels)
        .map(([key, count]) => ({ key, label: liveLabels[key], count })),
);
// The patients waiting, longest first, from the same rows as Your next things (no new request or prop).
const waitingLongest = computed(() =>
    block.value.things
        .filter((t) => t.kind === 'call' || t.kind === 'consult')
        .slice()
        .sort((a, b) => b.minutes - a.minutes)
        .slice(0, 3),
);
// A doctor's own patients are "Waiting for me"; everyone else sees the branch's waiting list.
const waitingHeading = computed(() =>
    waitingLongest.value.some((t) => t.kind === 'consult')
        ? 'Waiting for me, longest first'
        : 'Waiting, longest first',
);
const zoneWord = (zone: 'red' | 'yellow' | 'green' | null) =>
    zone
        ? { red: 'Red zone', yellow: 'Yellow zone', green: 'Green zone' }[zone]
        : 'Triaged';
const zoneDot = (zone: 'red' | 'yellow' | 'green') =>
    ({ red: 'bg-destructive', yellow: 'bg-warning', green: 'bg-success' })[
        zone
    ];
// A patient already listed under "Waiting ... longest first" is not repeated in Your next things (same names, same minutes twice).
const nextRows = computed(() => {
    const shown = new Set(waitingLongest.value.map((t) => t.href));

    return block.value.things.filter((t) => !shown.has(t.href));
});
const showNext = computed(
    () =>
        (block.value.things.length > 0 || strip.value.length > 0) &&
        (nextRows.value.length > 0 || block.value.things.length === 0),
);
const more = computed(
    () => block.value.thingsTotal - block.value.things.length,
);
const ringgit = (sen: number) =>
    `RM ${(sen / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

const read = async () => {
    if (document.visibilityState === 'hidden') {
        return;
    }

    controller?.abort();
    controller = new AbortController();

    try {
        const fresh = await requestJson<NextBlock>('/my-day/next', {
            signal: controller.signal,
        });

        // Only a well-formed block replaces the one on screen.
        if (fresh && Array.isArray(fresh.things)) {
            block.value = fresh;
        }
    } catch {
        // Keep the last good list; the next poll tries again.
    }
};

onMounted(() => {
    timer = setInterval(() => void read(), 15_000);
});
onBeforeUnmount(() => {
    if (timer) {
        clearInterval(timer);
    }

    controller?.abort();
});
</script>

<template>
    <div
        v-if="strip.length || block.things.length || block.sales"
        class="contents"
    >
        <section
            v-if="strip.length"
            class="space-card shadow-card"
            aria-labelledby="day-live"
            data-test="my-day-live"
        >
            <h2 id="day-live">Right now</h2>
            <ul class="day-figures">
                <li v-for="s in strip" :key="s.key" class="day-figure">
                    <span class="day-figure-n">{{ s.count }}</span>
                    <span class="space-muted">{{ s.label }}</span>
                </li>
            </ul>
            <template v-if="waitingLongest.length">
                <h3 class="day-sub" data-test="waiting-longest">
                    {{ waitingHeading }}
                </h3>
                <ul class="space-list">
                    <li
                        v-for="(t, i) in waitingLongest"
                        :key="`wl-${i}-${t.href}`"
                    >
                        <Link :href="t.href" class="space-row">
                            <span class="space-row-body">
                                <span class="space-row-text">
                                    <span class="space-row-main">{{
                                        t.title
                                    }}</span>
                                    <span class="space-row-sub">{{
                                        t.detail
                                    }}</span>
                                </span>
                            </span>
                            <span class="day-chips"
                                ><!-- The triage zone, dot plus word (never colour alone), for the doctor's own waiting patients. -->
                                <span
                                    v-if="t.triage?.triaged"
                                    class="inline-flex items-center gap-1 rounded-md border border-border bg-background px-2 py-0.5 text-[11px] font-medium"
                                    data-test="waiting-zone"
                                    ><span
                                        v-if="t.triage.zone"
                                        aria-hidden="true"
                                        class="size-2 shrink-0 rounded-full"
                                        :class="zoneDot(t.triage.zone)"
                                    />{{ zoneWord(t.triage.zone) }}</span
                                >
                                <span
                                    v-else-if="t.triage"
                                    class="inline-flex rounded-md border border-dashed border-border px-2 py-0.5 text-[11px] text-muted-foreground"
                                    data-test="waiting-no-triage"
                                    >No triage yet</span
                                >
                                <StatusBadge
                                    v-if="t.tone !== 'plain'"
                                    :status="t.tone"
                                    :label="
                                        t.urgent
                                            ? 'Urgent'
                                            : t.tone === 'red'
                                              ? 'Overdue'
                                              : 'Waiting long'
                                    "
                                    :tone="
                                        t.tone === 'red' ? 'danger' : 'warning'
                                    "
                                />
                            </span>
                            <ChevronRight
                                class="space-chevron"
                                aria-hidden="true"
                            />
                        </Link>
                    </li>
                </ul>
            </template>
        </section>

        <section
            v-if="showNext"
            class="space-card shadow-card"
            aria-labelledby="day-next"
            data-test="my-day-next"
        >
            <h2 id="day-next">Your next things</h2>
            <p
                v-if="!block.things.length"
                class="space-muted"
                data-test="next-empty"
            >
                Nothing is waiting for you right now.
            </p>
            <ul v-else class="space-list">
                <li
                    v-for="(t, i) in nextRows"
                    :key="`${t.kind}-${i}-${t.href}`"
                >
                    <Link :href="t.href" class="space-row" data-test="next-row">
                        <span class="space-row-body">
                            <span class="space-row-text">
                                <span class="space-row-main">{{
                                    t.title
                                }}</span>
                                <span class="space-row-sub">{{
                                    t.detail
                                }}</span>
                            </span>
                        </span>
                        <StatusBadge
                            v-if="t.notReady"
                            status="not_ready"
                            :label="t.notReady"
                            tone="warning"
                        />
                        <StatusBadge
                            v-else-if="t.tone !== 'plain'"
                            :status="t.tone"
                            :label="
                                t.urgent
                                    ? 'Urgent'
                                    : t.tone === 'red'
                                      ? 'Overdue'
                                      : 'Waiting long'
                            "
                            :tone="t.tone === 'red' ? 'danger' : 'warning'"
                        />
                        <ChevronRight
                            class="space-chevron"
                            aria-hidden="true"
                        />
                    </Link>
                </li>
            </ul>
            <p
                v-if="more > 0"
                class="space-muted mt-2 text-sm"
                data-test="next-more"
            >
                and {{ more }} more on the boards
            </p>
        </section>

        <section
            v-if="block.sales && block.sales.targetSen !== null"
            class="space-card shadow-card"
            aria-labelledby="day-sales"
            data-test="my-day-sales"
        >
            <h2 id="day-sales">My sales</h2>
            <p class="space-muted text-sm">
                {{ block.sales.branch }} · {{ block.sales.month }}
            </p>
            <p class="mt-2 text-2xl font-semibold tabular-nums">
                {{ ringgit(block.sales.achievedSen) }}
                <span class="space-muted text-sm font-normal"
                    >of {{ ringgit(block.sales.targetSen) }}</span
                >
            </p>
            <div
                class="mt-2 h-2 rounded-full bg-muted"
                role="progressbar"
                aria-label="Progress to my sales target"
                :aria-valuenow="Math.min(block.sales.percent ?? 0, 100)"
                aria-valuemin="0"
                aria-valuemax="100"
            >
                <div
                    class="h-2 rounded-full bg-primary"
                    :style="{
                        width: `${Math.min(block.sales.percent ?? 0, 100)}%`,
                    }"
                />
            </div>
            <p class="space-muted mt-2 text-sm">
                {{
                    block.sales.reached
                        ? 'Target reached.'
                        : `${ringgit(block.sales.balanceSen ?? 0)} to go${block.sales.daysLeft !== null ? `, ${block.sales.daysLeft} days left` : ''}.`
                }}
            </p>
        </section>
    </div>
</template>
