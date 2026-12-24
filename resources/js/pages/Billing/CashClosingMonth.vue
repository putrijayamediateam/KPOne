<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    TriangleAlert,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import BillingHubTabs from '@/components/billing/BillingHubTabs.vue';
import CashClosingStartDate from '@/components/billing/CashClosingStartDate.vue';
import { ActionLink } from '@/components/ui/action-link';
import { PageHeader } from '@/components/ui/page-header';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { myr } from '@/types/billing';

type Status =
    | 'approved'
    | 'waiting'
    | 'returned'
    | 'not_counted'
    | 'open'
    | 'before_start';
type Flag = 'no_count' | 'not_approved' | 'changed_after_approval';
type Row = {
    date: string;
    status: Status;
    countedCashSen: number | null;
    expectedCashSen: number | null;
    differenceSen: number | null;
    countedBy: string | null;
    decision: 'approved' | 'returned' | null;
    decidedBy: string | null;
    flags: Flag[];
};

const props = defineProps<{
    cashClosingMonth: {
        branch: string;
        month: string;
        today: string;
        isCurrentMonth: boolean;
        previousMonth: string | null;
        nextMonth: string | null;
        summary: {
            approved: number;
            waiting: number;
            returned: number;
            notCounted: number;
            countedSen: number;
            expectedSen: number;
            differenceSen: number;
            countsShown: number;
        };
        hasClosings: boolean;
        startsOn: string | null;
        beforeStart: boolean;
        rows: Row[];
        /** BIL-15: the branch's set start date (null until set), who set it, and whether you may change it. */
        startDate: {
            startsOn: string | null;
            revision: number;
            setBy: string | null;
            movedLaterFrom: string | null;
            setAt: string | null;
            canSet: boolean;
        };
    };
}>();

const view = computed(() => props.cashClosingMonth);
const loading = ref(false);
const failed = ref(false);
const lastTried = ref<string | null>(null);
const failedBy = ref<'http' | 'network'>('network');

// BIL-6: refunds can make a day's cash below zero, which the shared myr() does not format (same as the daily page).
const money = (sen: number) => (sen < 0 ? `−${myr(-sen)}` : myr(sen));
const signed = (sen: number) =>
    sen === 0
        ? 'Matches'
        : `${myr(Math.abs(sen))} ${sen < 0 ? 'short' : 'over'}`;

const asDate = (iso: string) => {
    const [y, m, d] = iso.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d));
};
const monthTitle = computed(() =>
    asDate(`${view.value.month}-01`).toLocaleDateString('en-GB', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }),
);
const titleOf = (month: string | null) =>
    month === null
        ? 'this month'
        : asDate(`${month}-01`).toLocaleDateString('en-GB', {
              month: 'long',
              year: 'numeric',
              timeZone: 'UTC',
          });
const plainDate = (iso: string) =>
    asDate(iso).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });
const shortDate = (iso: string) =>
    asDate(iso).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
const longDate = (iso: string) =>
    asDate(iso).toLocaleDateString('en-GB', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    });

// Explicit tones: the shared "returned" key is pink (accent), which reads as brand, not as a problem.
const statusInfo: Record<
    Status,
    { label: string; tone: 'success' | 'warning' | 'danger' | 'neutral' }
> = {
    approved: { label: 'Approved', tone: 'success' },
    waiting: { label: 'Waiting for approval', tone: 'warning' },
    returned: { label: 'Returned', tone: 'danger' },
    not_counted: { label: 'Not counted', tone: 'danger' },
    open: { label: 'Open', tone: 'neutral' },
    before_start: { label: 'Not in use yet', tone: 'neutral' },
};
// Flags add only what the badge does not already say (design lead, 2026-11-06): "No count" and "Not approved"
// repeat the Not counted, Waiting and Returned badges, so those rows keep the warning border without the text.
const changedText =
    'Expected cash changed after approval. The approved figures are shown.';
const changed = (row: Row) => row.flags.includes('changed_after_approval');

const dayHref = (row: Row) => `/cash-closings?date=${row.date}`;
const decidedText = (row: Row) =>
    row.decidedBy === null
        ? null
        : `${row.decision === 'approved' ? 'Approved' : 'Returned'} by ${row.decidedBy}`;

// Layout C (owner, 8 Dec 2026): newest day first, and the days before the start fold into one line.
type Entry =
    { kind: 'day'; row: Row } | { kind: 'before'; first: string; last: string };
const entries = computed(() =>
    [...view.value.rows].reverse().reduce<Entry[]>((list, row) => {
        const previous = list[list.length - 1];

        if (row.status !== 'before_start') {
            list.push({ kind: 'day', row });
        } else if (previous?.kind === 'before') {
            previous.first = row.date;
        } else {
            list.push({ kind: 'before', first: row.date, last: row.date });
        }

        return list;
    }, []),
);
const dayOfMonth = (iso: string) => String(Number(iso.slice(8, 10)));
const beforeText = (entry: { first: string; last: string }) =>
    `${entry.first === entry.last ? '' : `${dayOfMonth(entry.first)}–`}${shortDate(entry.last).replace(/^\S+ /, '')} · Not in use yet`;

const opened = ref(new Set<string>());
const isOpen = (date: string) => opened.value.has(date);
const toggle = (date: string) => {
    const next = new Set(opened.value);

    if (!next.delete(date)) {
        next.add(date);
    }

    opened.value = next;
};

const startsInFuture = computed(
    () =>
        view.value.startsOn !== null && view.value.startsOn > view.value.today,
);

const goTo = (month: string | null) => {
    if (month === null || loading.value) {
        return;
    }

    failed.value = false;
    lastTried.value = month;
    router.get(
        '/cash-closings/month',
        { month },
        {
            preserveScroll: true,
            onStart: () => {
                loading.value = true;
            },
            onFinish: () => {
                loading.value = false;
            },
            onHttpException: () => {
                failed.value = true;
                failedBy.value = 'http';

                return false;
            },
            onNetworkError: () => {
                failed.value = true;
                failedBy.value = 'network';

                return false;
            },
        },
    );
};
</script>

<template>
    <Head title="Daily closing · Month" />
    <main class="w-full space-y-4 px-4 py-6 md:px-6 lg:px-8">
        <!-- Billing and Panel build, page 4: the month view of End of day (Day view | Month view). -->
        <PageHeader
            title="Billing"
            :description="`Daily closing · ${view.branch}`"
        />

        <BillingHubTabs current="eod" />

        <div
            class="flex flex-wrap items-center gap-3 rounded-[18px] bg-card p-3.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
            data-testid="eod-view"
        >
            <h2 class="mr-auto text-[15px] font-semibold tracking-[-0.01em]">
                Day or month
            </h2>
            <Link
                href="/cash-closings"
                class="inline-flex min-h-10 items-center rounded-full border border-border bg-card px-4 text-[14px] font-semibold hover:bg-muted"
                >Day view</Link
            >
            <span
                class="inline-flex min-h-10 items-center rounded-full bg-foreground px-4 text-[14px] font-semibold text-background"
                aria-current="page"
                >Month view</span
            >
        </div>

        <!-- Layout C (owner, 8 Dec 2026): the month switcher, the money and the day counts in one blue card. -->
        <section
            class="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
            aria-labelledby="month-title"
            data-testid="month-hero"
        >
            <nav
                aria-label="Month"
                data-testid="month-nav"
                class="flex items-center gap-1"
            >
                <button
                    type="button"
                    class="inline-flex size-11 items-center justify-center rounded-full bg-card/70 hover:bg-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-disabled:cursor-not-allowed aria-disabled:opacity-40 lg:size-9"
                    :aria-disabled="
                        view.previousMonth === null || loading
                            ? 'true'
                            : undefined
                    "
                    data-testid="month-previous"
                    @click="goTo(view.previousMonth)"
                >
                    <ChevronLeft class="size-4" aria-hidden="true" />
                    <span class="sr-only">Previous month</span>
                </button>
                <h2
                    id="month-title"
                    class="min-w-36 px-2 text-center text-lg font-semibold"
                    data-testid="month-title"
                >
                    {{ monthTitle }}
                </h2>
                <button
                    type="button"
                    class="inline-flex size-11 items-center justify-center rounded-full bg-card/70 hover:bg-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-disabled:cursor-not-allowed aria-disabled:opacity-40 lg:size-9"
                    :aria-disabled="
                        view.nextMonth === null || loading ? 'true' : undefined
                    "
                    :title="
                        view.nextMonth === null
                            ? 'This is the current month'
                            : undefined
                    "
                    data-testid="month-next"
                    @click="goTo(view.nextMonth)"
                >
                    <ChevronRight class="size-4" aria-hidden="true" />
                    <span class="sr-only"
                        >Next month<span v-if="view.nextMonth === null"
                            >, this is the current month</span
                        ></span
                    >
                </button>
            </nav>

            <!-- contents: the money and the tiles take part in the card's own wrap. -->
            <div
                v-if="!view.beforeStart"
                class="contents"
                data-testid="month-summary"
            >
                <dl
                    class="ms-auto flex flex-wrap items-baseline gap-x-5 gap-y-1 text-sm"
                    :aria-label="
                        view.isCurrentMonth
                            ? 'So far this month'
                            : 'Month summary'
                    "
                >
                    <div class="flex items-baseline gap-1.5">
                        <dt class="text-muted-foreground">Counted</dt>
                        <dd
                            class="text-lg font-semibold tabular-nums"
                            data-testid="summary-counted"
                        >
                            {{
                                view.summary.countsShown === 0
                                    ? '—'
                                    : money(view.summary.countedSen)
                            }}
                        </dd>
                    </div>
                    <div class="flex items-baseline gap-1.5">
                        <dt class="text-muted-foreground">Expected</dt>
                        <dd
                            class="font-medium tabular-nums"
                            data-testid="summary-expected"
                        >
                            {{
                                view.summary.countsShown === 0
                                    ? '—'
                                    : money(view.summary.expectedSen)
                            }}
                        </dd>
                    </div>
                    <div class="flex items-baseline gap-1.5">
                        <dt class="sr-only">Difference</dt>
                        <dd
                            class="font-semibold tabular-nums"
                            :class="
                                view.summary.countsShown > 0 &&
                                view.summary.differenceSen !== 0
                                    ? 'text-warning-strong'
                                    : 'text-success'
                            "
                            data-testid="summary-difference"
                        >
                            {{
                                view.summary.countsShown === 0
                                    ? '—'
                                    : signed(view.summary.differenceSen)
                            }}
                        </dd>
                    </div>
                </dl>
                <dl class="grid basis-full grid-cols-2 gap-2 md:grid-cols-4">
                    <div
                        v-for="tile in [
                            {
                                label: 'Waiting for approval',
                                value: view.summary.waiting,
                                id: 'summary-waiting',
                            },
                            {
                                label: 'Returned',
                                value: view.summary.returned,
                                id: 'summary-returned',
                            },
                            {
                                label: 'Approved',
                                value: view.summary.approved,
                                id: 'summary-approved',
                            },
                            {
                                label: 'Not counted',
                                value: view.summary.notCounted,
                                id: 'summary-not-counted',
                            },
                        ]"
                        :key="tile.id"
                        class="flex flex-row-reverse items-baseline justify-end gap-2 rounded-xl bg-card/70 px-3 py-2"
                    >
                        <dt class="text-xs text-muted-foreground">
                            {{ tile.label }}
                        </dt>
                        <dd
                            class="text-lg font-semibold tabular-nums"
                            :data-testid="tile.id"
                        >
                            {{ tile.value }}
                        </dd>
                    </div>
                </dl>
            </div>
        </section>

        <CashClosingStartDate
            :start-date="view.startDate"
            :month="view.month"
        />

        <ErrorState
            v-if="failed"
            :title="`Could not load ${titleOf(lastTried)}`"
            :message="`Still showing ${monthTitle}. ${failedBy === 'network' ? 'Check the connection, then try again.' : 'Try again in a moment.'}`"
            data-testid="month-error"
        >
            <template #action>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center rounded-full border border-destructive/40 px-4 text-sm font-medium hover:bg-destructive/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    data-testid="month-retry"
                    @click="goTo(lastTried)"
                >
                    Try again
                </button>
            </template>
        </ErrorState>

        <EmptyState
            v-if="view.beforeStart"
            :title="
                view.startsOn
                    ? startsInFuture
                        ? `Cash closing starts on ${plainDate(view.startsOn)}.`
                        : `Cash closing started on ${plainDate(view.startsOn)}.`
                    : 'No cash counts at this branch yet.'
            "
            :description="
                view.startsOn
                    ? `There is nothing to count for ${monthTitle}.`
                    : 'Open the daily view to record the first count.'
            "
            data-testid="month-empty"
        />

        <p
            v-else-if="!view.hasClosings"
            class="text-sm text-muted-foreground"
            data-testid="month-no-counts"
        >
            No cash counts in {{ monthTitle }}.
        </p>

        <!-- Desktop: one line per day; ▾ opens the expected amount, the difference, the decision and any flag. -->
        <div v-if="!view.beforeStart" class="hidden lg:block">
            <ul
                class="rounded-2xl bg-card px-5 py-2 shadow-card transition-opacity dark:ring-1 dark:ring-white/5"
                :class="loading ? 'opacity-60' : ''"
                :aria-busy="loading"
                :aria-label="`Cash closings, ${monthTitle}`"
                data-testid="month-list"
            >
                <template
                    v-for="entry in entries"
                    :key="entry.kind === 'day' ? entry.row.date : entry.first"
                >
                    <li
                        v-if="entry.kind === 'before'"
                        class="border-t py-3 pl-3 text-sm text-muted-foreground first:border-t-0"
                        data-testid="month-before-start"
                    >
                        {{ beforeText(entry) }}
                    </li>
                    <li
                        v-else
                        class="border-t first:border-t-0"
                        :data-testid="`month-row-${entry.row.date}`"
                    >
                        <div
                            class="grid min-h-12 cursor-pointer grid-cols-[7rem_minmax(0,13rem)_minmax(0,1fr)_minmax(0,14rem)_auto_2rem] items-center gap-3 border-l-4 pl-2 text-sm"
                            :class="
                                entry.row.flags.length
                                    ? 'border-l-4 border-l-warning'
                                    : 'border-l-4 border-l-transparent'
                            "
                            @click="toggle(entry.row.date)"
                        >
                            <span class="font-medium whitespace-nowrap">{{
                                shortDate(entry.row.date)
                            }}</span>
                            <span class="flex flex-wrap items-center gap-x-2">
                                <StatusBadge
                                    :status="entry.row.status"
                                    :label="statusInfo[entry.row.status].label"
                                    :tone="statusInfo[entry.row.status].tone"
                                />
                                <span
                                    v-if="entry.row.status === 'open'"
                                    class="text-xs text-muted-foreground"
                                    >Day not ended.</span
                                >
                                <TriangleAlert
                                    v-if="changed(entry.row)"
                                    class="size-3.5 text-warning-strong"
                                    aria-hidden="true"
                                />
                                <span v-if="changed(entry.row)" class="sr-only"
                                    >Changed after approval</span
                                >
                            </span>
                            <span class="truncate text-muted-foreground">{{
                                entry.row.countedBy
                                    ? `Counted by ${entry.row.countedBy}`
                                    : '—'
                            }}</span>
                            <span
                                class="text-right whitespace-nowrap tabular-nums"
                            >
                                <template
                                    v-if="entry.row.countedCashSen !== null"
                                >
                                    <span class="font-semibold">{{
                                        money(entry.row.countedCashSen)
                                    }}</span>
                                    <span
                                        v-if="entry.row.differenceSen !== null"
                                        class="text-muted-foreground"
                                    >
                                        ·
                                        {{
                                            signed(entry.row.differenceSen)
                                        }}</span
                                    >
                                </template>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </span>
                            <ActionLink
                                :href="dayHref(entry.row)"
                                variant="secondary"
                                :aria-label="`Open day, ${longDate(entry.row.date)}`"
                                @click.stop
                                >Open day</ActionLink
                            >
                            <button
                                type="button"
                                class="inline-flex size-8 items-center justify-center rounded-full text-muted-foreground hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :aria-expanded="isOpen(entry.row.date)"
                                :aria-label="`Details, ${longDate(entry.row.date)}`"
                                @click.stop="toggle(entry.row.date)"
                            >
                                <ChevronDown
                                    class="size-4 transition-transform motion-reduce:transition-none"
                                    :class="
                                        isOpen(entry.row.date)
                                            ? 'rotate-180'
                                            : ''
                                    "
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        <dl
                            v-if="isOpen(entry.row.date)"
                            class="mb-3 ml-3 grid grid-cols-4 gap-3 rounded-xl bg-muted/50 px-4 py-3 text-sm"
                            data-testid="month-day-details"
                        >
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Counted
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        entry.row.countedCashSen === null
                                            ? '—'
                                            : money(entry.row.countedCashSen)
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Expected
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        entry.row.expectedCashSen === null
                                            ? '—'
                                            : money(entry.row.expectedCashSen)
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Difference
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        entry.row.differenceSen === null
                                            ? '—'
                                            : signed(entry.row.differenceSen)
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Approved or returned by
                                </dt>
                                <dd>{{ entry.row.decidedBy ?? '—' }}</dd>
                            </div>
                            <p
                                v-if="changed(entry.row)"
                                class="col-span-4 flex items-start gap-1 text-xs font-medium text-warning-strong"
                            >
                                <TriangleAlert
                                    class="mt-0.5 size-3.5 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>{{ changedText }}</span>
                            </p>
                        </dl>
                    </li>
                </template>
            </ul>
        </div>

        <!-- Phone and tablet: one soft card per day, the whole card opens the day. -->
        <ul
            v-if="!view.beforeStart"
            class="space-y-2 lg:hidden"
            :aria-busy="loading"
            :aria-label="`Cash closings, ${monthTitle}`"
        >
            <template
                v-for="entry in entries"
                :key="entry.kind === 'day' ? entry.row.date : entry.first"
            >
                <li
                    v-if="entry.kind === 'before'"
                    class="px-1 py-2 text-sm text-muted-foreground"
                >
                    {{ beforeText(entry) }}
                </li>
                <li v-else>
                    <Link
                        :href="dayHref(entry.row)"
                        class="block min-h-11 rounded-2xl bg-card p-3 shadow-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:ring-1 dark:ring-white/5"
                        :class="
                            entry.row.flags.length
                                ? 'border-l-4 border-l-warning pl-[9px]'
                                : ''
                        "
                        :data-testid="`month-card-${entry.row.date}`"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium">{{
                                shortDate(entry.row.date)
                            }}</span>
                            <StatusBadge
                                :status="entry.row.status"
                                :label="statusInfo[entry.row.status].label"
                                :tone="statusInfo[entry.row.status].tone"
                            />
                        </div>
                        <p
                            v-if="entry.row.status === 'open'"
                            class="mt-0.5 text-right text-xs text-muted-foreground"
                        >
                            Day not ended.
                        </p>
                        <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Counted
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        entry.row.countedCashSen === null
                                            ? '—'
                                            : money(entry.row.countedCashSen)
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Expected
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        entry.row.expectedCashSen === null
                                            ? '—'
                                            : money(entry.row.expectedCashSen)
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Difference
                                </dt>
                                <dd class="tabular-nums">
                                    {{
                                        entry.row.differenceSen === null
                                            ? '—'
                                            : signed(entry.row.differenceSen)
                                    }}
                                </dd>
                            </div>
                        </dl>
                        <p
                            v-if="entry.row.countedBy"
                            class="mt-2 text-xs text-muted-foreground"
                        >
                            Counted by {{ entry.row.countedBy
                            }}<template v-if="decidedText(entry.row)">
                                · {{ decidedText(entry.row) }}</template
                            >
                        </p>
                        <p
                            v-if="changed(entry.row)"
                            class="mt-2 flex items-start gap-1 text-xs font-medium text-warning-strong"
                        >
                            <TriangleAlert
                                class="mt-0.5 size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span>{{ changedText }}</span>
                        </p>
                        <p
                            class="mt-2 text-right text-sm font-medium text-brand-strong"
                        >
                            Open day <span aria-hidden="true">›</span>
                        </p>
                    </Link>
                </li>
            </template>
        </ul>
    </main>
</template>
