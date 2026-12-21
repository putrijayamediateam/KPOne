<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Undo2 } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import CollectCloseTabs from '@/components/billing/CollectCloseTabs.vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { formatDate } from '@/lib/presentation';
import { myr } from '@/types/billing';

type Closing = {
    publicId: string;
    revision: number;
    expectedReceiptCount: number;
    expectedCashSen: number;
    countedCashSen: number;
    varianceSen: number;
    varianceReason: string | null;
    varianceReasonCode?: string | null;
    note?: string | null;
    countedBy: string;
    countedAt: string;
    state: 'waiting' | 'approved' | 'returned' | 'replaced';
    decisionReason: string | null;
    decidedBy: string | null;
    decidedAt: string | null;
    canDecide: boolean;
    canApproveNow: boolean;
    countedByYou: boolean;
};

type DayStatus =
    | 'approved'
    | 'waiting'
    | 'returned'
    | 'not_counted'
    | 'open'
    | 'before_start';

const props = defineProps<{
    cashClosing: {
        branch: string;
        branchId: number;
        businessDate: string;
        today: string;
        expected: { receiptCount: number; cashSen: number };
        refunds: { count: number; sen: number; waiting: number };
        status: 'not_counted' | 'waiting' | 'returned' | 'approved';
        dayEnded: boolean;
        changedSinceApproval: boolean;
        locked?: boolean;
        can: { count: boolean; approve: boolean };
        closings: Closing[];
        // CL3 (owner approval 29 Nov 2026): the fixed reasons for a difference.
        reasons?: Array<{ code: string; label: string }>;
    };
    // CL3 (demo CashClosing): the month's days, newest first, by the month view's rule.
    cashClosingDays?: {
        month: string;
        rows: Array<{
            date: string;
            status: DayStatus;
            differenceSen: number | null;
            changed: boolean;
        }>;
    };
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const day = computed(() => props.cashClosing);
const selectedDate = reactive({ value: props.cashClosing.businessDate });

const form = useForm({
    expected_branch_id: props.cashClosing.branchId,
    business_date: props.cashClosing.businessDate,
    counted_cash: '',
    variance_reason: '',
    variance_reason_code: '',
    note: '',
    idempotency_key: crypto.randomUUID(),
});

const parseSen = (value: string): number | null => {
    const match = /^(-?)(0|[1-9]\d{0,9})(?:\.(\d{1,2}))?$/.exec(
        value.trim().replace('\u2212', '-'),
    );

    if (!match) {
        return null;
    }

    const sen =
        Number(match[2]) * 100 + Number((match[3] ?? '').padEnd(2, '0'));

    return match[1] === '-' ? -sen : sen;
};
// BIL-6: refunds can make a day's cash below zero, which the shared myr() does not format.
const money = (sen: number) => (sen < 0 ? `−${myr(-sen)}` : myr(sen));
const difference = computed(() => {
    const counted = parseSen(form.counted_cash);

    return counted === null ? null : counted - day.value.expected.cashSen;
});
const signed = (sen: number) =>
    sen === 0 ? myr(0) : `${myr(Math.abs(sen))} ${sen < 0 ? 'short' : 'over'}`;

// The month page's own labels and tones (CashClosingMonth), so both pages read the same.
const dayStatus: Record<
    DayStatus,
    { label: string; tone: 'success' | 'warning' | 'danger' | 'neutral' }
> = {
    approved: { label: 'Approved', tone: 'success' },
    waiting: { label: 'Waiting for approval', tone: 'warning' },
    returned: { label: 'Returned', tone: 'danger' },
    not_counted: { label: 'Not counted', tone: 'danger' },
    open: { label: 'Open', tone: 'neutral' },
    before_start: { label: 'Not in use yet', tone: 'neutral' },
};
// The chosen day reads like its row in the list: a day not counted yet is still Open until it ends.
const chosenStatus = computed<DayStatus>(() =>
    day.value.status === 'not_counted' && !day.value.dayEnded
        ? 'open'
        : day.value.status,
);
const stateText: Record<
    Closing['state'],
    { label: string; tone: 'success' | 'warning' | 'danger' | 'neutral' }
> = {
    waiting: { label: 'Waiting for approval', tone: 'warning' },
    approved: { label: 'Approved', tone: 'success' },
    returned: { label: 'Returned', tone: 'danger' },
    replaced: { label: 'Replaced', tone: 'neutral' },
};

const asUtcDate = (iso: string) => {
    const [y, m, d] = iso.split('-').map(Number);

    return new Date(Date.UTC(y, m - 1, d));
};
const dayLabel = (iso: string) =>
    asUtcDate(iso).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    });
const daysTitle = computed(() =>
    props.cashClosingDays
        ? asUtcDate(`${props.cashClosingDays.month}-01`).toLocaleDateString(
              'en-GB',
              { month: 'long', year: 'numeric', timeZone: 'UTC' },
          )
        : '',
);
// Days before cash closing started were never due: the month view still lists them; this short list leaves them out.
const dayRows = computed(() =>
    (props.cashClosingDays?.rows ?? []).filter(
        (row) => row.status !== 'before_start',
    ),
);
const dayDifference = (sen: number | null) =>
    sen === null
        ? ''
        : sen === 0
          ? 'Matches'
          : `${myr(Math.abs(sen))} ${sen < 0 ? 'short' : 'over'}`;

// Layout B (owner, 9 Dec 2026): the month's days on the left, with status pills that filter them.
type Filter = 'all' | 'waiting' | 'not_counted' | 'returned';
const filter = ref<Filter>('all');
const filters = computed(() =>
    (
        [
            ['all', 'All'],
            ['waiting', 'Waiting'],
            ['not_counted', 'Not counted'],
            ['returned', 'Returned'],
        ] as const
    ).map(([key, label]) => ({
        key,
        label,
        count:
            key === 'all'
                ? 0
                : dayRows.value.filter((row) => row.status === key).length,
    })),
);
const shownRows = computed(() =>
    filter.value === 'all'
        ? dayRows.value
        : dayRows.value.filter((row) => row.status === filter.value),
);

// The count that still stands for the chosen day.
const current = computed(
    () =>
        day.value.closings.find((closing) => closing.state !== 'replaced') ??
        day.value.closings[0] ??
        null,
);

const loadDate = () =>
    router.get(
        '/cash-closings',
        { date: selectedDate.value },
        { preserveScroll: true },
    );

const counting = ref(false);
const recordCount = () =>
    form
        .transform((data) => ({
            ...data,
            counted_cash: data.counted_cash.trim(),
            variance_reason: data.variance_reason.trim() || null,
            variance_reason_code: data.variance_reason_code || null,
            note: data.note.trim() || null,
        }))
        .post('/cash-closings', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset(
                    'counted_cash',
                    'variance_reason',
                    'variance_reason_code',
                    'note',
                );
                form.idempotency_key = crypto.randomUUID();
                counting.value = false;
            },
        });

const returning = ref<Closing | null>(null);
const returnReasons = reactive<Record<string, string>>({});
const busy = reactive<Record<string, boolean>>({});
// UI-P0-1: approving locks the day, so it is confirmed first; one key per attempt, so a retry is not a second decision.
const approving = ref<Closing | null>(null);
const decisionKeys = reactive<Record<string, string>>({});
const decide = (closing: Closing, decision: 'approved' | 'returned') => {
    busy[closing.publicId] = true;
    decisionKeys[closing.publicId] ??= crypto.randomUUID();
    router.post(
        `/cash-closings/${closing.publicId}/${decision}`,
        {
            expected_branch_id: day.value.branchId,
            business_date: day.value.businessDate,
            reason:
                decision === 'returned'
                    ? (returnReasons[closing.publicId] ?? '').trim() || null
                    : null,
            idempotency_key: decisionKeys[closing.publicId],
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                delete decisionKeys[closing.publicId];
                returning.value = null;
                approving.value = null;
            },
            onFinish: () => {
                busy[closing.publicId] = false;
            },
        },
    );
};

const helpAbout =
    "Count the day's cash takings, then someone else approves the closing.";
const helpTips = [
    'Expected cash is the cash receipts of the day, less reversed receipts, plus cash refunds paid out. Reversed receipts are left out unless their money was refunded. Only payment methods marked Cash are counted.',
    'A refund recorded later for one of this day\'s receipts changes the expected figure; an approved day then shows "changed after approval".',
    "New payments and changes to a day's bills are paused while its count waits for approval. Registration and consultations carry on.",
    'Approval opens after the day ends (from midnight, branch time). Someone other than the person who counted approves or returns the count.',
    "A day that is approved is locked: its bills and receipts can't be changed or voided. Only a refund is possible.",
];
</script>

<template>
    <Head title="Daily cash closing" />
    <main class="w-full space-y-4 px-4 py-6 md:px-6 lg:px-8">
        <!-- Owner, 8 Dec 2026: the pills below replace the header shortcuts to the other pages. -->
        <PageHeader title="Collect and close" :description="day.branch" />

        <CollectCloseTabs current="cash" />

        <!-- Layout B (owner, 9 Dec 2026): the month's days on the left; the chosen day in a blue card on the right,
             with its counts below. Counting and returning open as popups over the page. -->
        <div
            class="grid items-start gap-4 lg:grid-cols-[21rem_minmax(0,1fr)]"
            data-testid="cash-columns"
        >
            <section
                id="cash-day-table"
                class="grid min-w-0 gap-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                :aria-label="`Days in ${daysTitle}`"
                data-testid="cash-days"
            >
                <h2 class="text-[15px] font-semibold">{{ daysTitle }}</h2>
                <div
                    role="group"
                    aria-label="Show days"
                    class="flex w-fit flex-wrap gap-0.5 rounded-full bg-muted p-[3px]"
                >
                    <SlidingPill />
                    <button
                        v-for="option in filters"
                        :key="option.key"
                        type="button"
                        class="inline-flex min-h-8 items-center gap-1 rounded-full px-2.5 text-[12.5px] max-lg:min-h-11"
                        :class="
                            filter === option.key
                                ? 'bg-card font-semibold shadow-card'
                                : ''
                        "
                        :aria-pressed="filter === option.key"
                        @click="filter = option.key"
                    >
                        {{ option.label }}
                        <span
                            v-if="option.count"
                            class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                            >{{ option.count }}</span
                        >
                    </button>
                </div>
                <ul class="grid gap-0.5" data-testid="cash-day-list">
                    <li v-for="row in shownRows" :key="row.date">
                        <Link
                            :href="`/cash-closings?date=${row.date}`"
                            preserve-scroll
                            class="flex min-h-11 flex-wrap items-center gap-x-2 gap-y-0.5 rounded-xl px-2.5 py-1.5 text-sm hover:bg-muted lg:min-h-10"
                            :class="
                                row.date === day.businessDate
                                    ? 'row-chosen hover:bg-transparent'
                                    : ''
                            "
                            :aria-current="
                                row.date === day.businessDate
                                    ? 'date'
                                    : undefined
                            "
                            data-testid="cash-day-row"
                        >
                            <span
                                class="w-12 tabular-nums"
                                :class="
                                    row.date === day.businessDate
                                        ? 'font-semibold'
                                        : 'font-medium'
                                "
                                >{{ dayLabel(row.date) }}</span
                            >
                            <StatusBadge
                                :status="row.status"
                                :label="dayStatus[row.status].label"
                                :tone="dayStatus[row.status].tone"
                            />
                            <span
                                class="ml-auto text-xs text-muted-foreground tabular-nums"
                                >{{ dayDifference(row.differenceSen) }}</span
                            >
                            <span
                                v-if="row.changed"
                                class="basis-full pl-14 text-xs text-warning-strong"
                                >Changed after approval</span
                            >
                        </Link>
                    </li>
                    <li
                        v-if="shownRows.length === 0"
                        class="px-2.5 py-2 text-sm text-muted-foreground"
                    >
                        No days here.
                    </li>
                </ul>
                <form
                    class="flex flex-wrap items-end gap-2 border-t pt-3"
                    @submit.prevent="loadDate"
                >
                    <label
                        class="grid min-w-0 flex-1 gap-1 text-xs font-medium text-muted-foreground"
                        for="cash-date"
                    >
                        <span>Another date</span>
                        <DateField
                            id="cash-date"
                            v-model="selectedDate.value"
                            :max="day.today"
                        />
                    </label>
                    <Button type="submit" variant="outline">Open</Button>
                    <InputError
                        class="w-full"
                        :message="errors.business_date"
                    />
                </form>
            </section>

            <div class="grid min-w-0 gap-4 max-lg:order-first">
                <section
                    class="grid gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 text-sm sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                    aria-labelledby="cash-day-title"
                    data-testid="cash-day-card"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <h2
                            id="cash-day-title"
                            class="text-lg font-semibold tracking-[-0.01em]"
                        >
                            {{ formatDate(day.businessDate) }}
                        </h2>
                        <StatusBadge
                            :status="chosenStatus"
                            :label="dayStatus[chosenStatus].label"
                            :tone="dayStatus[chosenStatus].tone"
                            data-testid="cash-closing-status"
                        />
                        <Button
                            v-if="day.can.count"
                            type="button"
                            class="ml-auto max-lg:min-h-11"
                            :variant="
                                day.status === 'waiting' ? 'outline' : 'default'
                            "
                            @click="counting = true"
                            >{{
                                day.status === 'waiting'
                                    ? 'Count again'
                                    : 'Count cash'
                            }}</Button
                        >
                    </div>
                    <p
                        v-if="day.status === 'waiting'"
                        class="text-muted-foreground"
                        role="note"
                        data-testid="cash-closing-paused"
                    >
                        Payments and bill changes for this day are paused until
                        it's approved or returned.
                    </p>
                    <p
                        v-else-if="day.locked"
                        class="text-success"
                        data-testid="cash-closing-locked"
                    >
                        Locked: this day's bills and receipts can't be changed
                        or voided. Only a refund is possible.
                    </p>

                    <dl class="grid gap-2 sm:grid-cols-3">
                        <div
                            class="rounded-xl bg-card/70 p-3"
                            data-testid="cash-expected"
                        >
                            <dt class="text-xs text-muted-foreground">
                                Expected
                            </dt>
                            <dd class="text-xl font-semibold tabular-nums">
                                {{ money(day.expected.cashSen) }}
                            </dd>
                            <dd class="text-xs text-muted-foreground">
                                {{ day.expected.receiptCount }} cash receipt(s)
                            </dd>
                        </div>
                        <div class="rounded-xl bg-card/70 p-3">
                            <dt class="text-xs text-muted-foreground">
                                Counted
                            </dt>
                            <dd class="text-xl font-semibold tabular-nums">
                                {{
                                    current
                                        ? money(current.countedCashSen)
                                        : '—'
                                }}
                            </dd>
                            <dd
                                v-if="current"
                                class="truncate text-xs text-muted-foreground"
                            >
                                by {{ current.countedBy }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-card/70 p-3">
                            <dt class="text-xs text-muted-foreground">
                                Difference
                            </dt>
                            <dd
                                class="text-xl font-semibold tabular-nums"
                                :class="
                                    current && current.varianceSen !== 0
                                        ? 'text-warning-strong'
                                        : ''
                                "
                            >
                                {{
                                    current
                                        ? current.varianceSen === 0
                                            ? 'Matches'
                                            : signed(current.varianceSen)
                                        : '—'
                                }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="day.refunds.count"
                        class="text-xs text-muted-foreground"
                        data-testid="cash-refunds"
                    >
                        Includes {{ day.refunds.count }} cash refund(s) paid
                        out: −{{ myr(day.refunds.sen) }}.
                        <span
                            v-if="day.refunds.waiting"
                            class="font-medium text-warning-strong"
                            >{{ day.refunds.waiting }} still waiting for
                            approval{{
                                day.status === 'approved'
                                    ? '.'
                                    : '; the day cannot be approved until they are decided.'
                            }}</span
                        >
                    </p>
                    <p
                        v-if="day.changedSinceApproval"
                        class="rounded-xl bg-warning-wash p-3 text-warning-strong"
                        data-testid="cash-changed-since-approval"
                    >
                        Cash receipts changed after approval (a receipt was
                        reversed or a refund was recorded). The approved figures
                        are kept; check Terminal Reconciliation.
                    </p>

                    <template
                        v-for="closing in day.closings"
                        :key="closing.publicId"
                    >
                        <div
                            v-if="closing.canDecide"
                            class="flex flex-wrap items-center justify-end gap-2"
                            data-testid="cash-decision"
                        >
                            <p
                                v-if="!closing.canApproveNow"
                                class="mr-auto text-xs text-muted-foreground"
                            >
                                Approval opens after this day ends (from
                                midnight, branch time). You can return it now.
                            </p>
                            <!-- UI-P0-6 (owner pick A, 16 Dec 2026): the destructive action is a quiet red button at the far end, never beside the main one in the same look. -->
                            <Button
                                type="button"
                                variant="ghost"
                                class="order-first mr-auto text-destructive max-lg:min-h-11"
                                :disabled="busy[closing.publicId]"
                                @click="returning = closing"
                                ><Undo2 class="size-4" />Return for
                                recount…</Button
                            >
                            <Button
                                type="button"
                                class="max-lg:min-h-11"
                                :disabled="
                                    busy[closing.publicId] ||
                                    !closing.canApproveNow
                                "
                                @click="approving = closing"
                                >Approve closing…</Button
                            >
                        </div>
                        <p
                            v-else-if="
                                day.can.approve &&
                                closing.state === 'waiting' &&
                                closing.countedByYou
                            "
                            class="text-xs text-muted-foreground"
                        >
                            You counted this cash. Someone else must approve or
                            return it.
                        </p>
                    </template>
                    <p
                        v-if="!day.can.count && day.status === 'approved'"
                        class="text-xs text-muted-foreground"
                    >
                        This day is closed and approved. It cannot be counted
                        again.
                    </p>
                    <InputError
                        :message="
                            errors.cash_closing ??
                            errors.expected_branch_id ??
                            errors.idempotency_key
                        "
                    />
                </section>

                <section
                    id="cash-counts"
                    class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                    aria-labelledby="cash-counts-title"
                    data-testid="cash-counts"
                >
                    <h2
                        id="cash-counts-title"
                        class="text-[15px] font-semibold"
                    >
                        Counts
                    </h2>
                    <p
                        v-if="day.closings.length === 0"
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        No count recorded for this day.
                    </p>
                    <ul v-else class="mt-1 divide-y text-sm">
                        <li
                            v-for="closing in day.closings"
                            :key="closing.publicId"
                            class="grid gap-1 py-2.5"
                            data-testid="cash-closing-row"
                        >
                            <div
                                class="flex flex-wrap items-center gap-x-3 gap-y-1"
                            >
                                <div class="min-w-0 flex-1 max-sm:basis-full">
                                    <p class="font-medium">
                                        Count {{ closing.revision }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ closing.countedBy }} ·
                                        {{ closing.countedAt }}
                                    </p>
                                </div>
                                <span class="text-right tabular-nums">
                                    {{ money(closing.countedCashSen) }}
                                    <span
                                        class="block text-xs"
                                        :class="
                                            closing.varianceSen === 0
                                                ? 'text-muted-foreground'
                                                : 'font-semibold text-warning-strong'
                                        "
                                        >{{
                                            closing.varianceSen === 0
                                                ? 'Matches'
                                                : signed(closing.varianceSen)
                                        }}</span
                                    >
                                </span>
                                <StatusBadge
                                    :status="closing.state"
                                    :label="stateText[closing.state].label"
                                    :tone="stateText[closing.state].tone"
                                />
                            </div>
                            <p
                                v-if="closing.varianceReason"
                                class="text-muted-foreground"
                            >
                                Reason: {{ closing.varianceReason }}
                            </p>
                            <p
                                v-if="closing.note"
                                class="break-words text-muted-foreground"
                            >
                                Note: {{ closing.note }}
                            </p>
                            <p
                                v-if="closing.decidedBy"
                                class="text-xs text-muted-foreground"
                            >
                                {{
                                    closing.state === 'approved'
                                        ? 'Approved'
                                        : 'Returned'
                                }}
                                by {{ closing.decidedBy }},
                                {{ closing.decidedAt
                                }}{{
                                    closing.decisionReason
                                        ? ` · ${closing.decisionReason}`
                                        : ''
                                }}
                            </p>
                        </li>
                    </ul>
                </section>

                <HelpfulInfo :about="helpAbout" :tips="helpTips" />
            </div>
        </div>

        <Dialog :open="counting" @update:open="(value) => (counting = value)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >Count cash ·
                        {{ formatDate(day.businessDate) }}</DialogTitle
                    >
                    <DialogDescription>
                        Take out the opening float first, then count only the
                        day's takings. If more was refunded than taken, enter a
                        minus amount (for example -20.00).
                    </DialogDescription>
                </DialogHeader>
                <form
                    class="grid gap-3"
                    data-testid="cash-count-form"
                    @submit.prevent="recordCount"
                >
                    <p class="text-sm">
                        Expected
                        <span class="font-semibold tabular-nums">{{
                            money(day.expected.cashSen)
                        }}</span>
                    </p>
                    <label class="grid gap-1 text-sm font-medium" for="counted">
                        <span>Counted cash takings (RM)</span>
                        <Input
                            id="counted"
                            v-model="form.counted_cash"
                            inputmode="text"
                            placeholder="0.00"
                            required
                        />
                        <InputError :message="form.errors.counted_cash" />
                    </label>
                    <p
                        v-if="difference !== null"
                        class="text-sm font-medium"
                        data-testid="cash-difference"
                    >
                        Difference:
                        <span
                            :class="
                                difference === 0
                                    ? 'text-success'
                                    : 'text-warning-strong'
                            "
                            >{{ signed(difference) }}</span
                        >
                    </p>
                    <label
                        v-if="difference !== null && difference !== 0"
                        class="grid gap-1 text-sm font-medium"
                        for="variance-reason"
                    >
                        <span>Reason for the difference</span>
                        <select
                            id="variance-reason"
                            v-model="form.variance_reason_code"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm max-lg:h-11"
                            required
                        >
                            <option value="" disabled>Choose a reason</option>
                            <option
                                v-for="reason in day.reasons ?? []"
                                :key="reason.code"
                                :value="reason.code"
                            >
                                {{ reason.label }}
                            </option>
                        </select>
                        <InputError
                            :message="
                                form.errors.variance_reason_code ??
                                form.errors.variance_reason
                            "
                        />
                    </label>
                    <label
                        class="grid gap-1 text-sm font-medium"
                        for="count-note"
                    >
                        <span
                            >Note
                            <span class="font-normal text-muted-foreground"
                                >·
                                {{
                                    form.variance_reason_code === 'other' &&
                                    difference !== null &&
                                    difference !== 0
                                        ? 'needed for Other'
                                        : 'optional'
                                }}</span
                            ></span
                        >
                        <textarea
                            id="count-note"
                            v-model="form.note"
                            maxlength="500"
                            rows="2"
                            placeholder="Anything the approver should know"
                            class="rounded-[10px] border border-input bg-field-fill px-3 py-2 text-sm"
                        />
                        <span class="text-xs font-normal text-muted-foreground">
                            Do not enter patient names or identifiers.
                        </span>
                        <InputError :message="form.errors.note" />
                    </label>
                    <!-- Q1 (owner, 9 Dec 2026): keep the rule, but warn before a count is sent while the day is still open. -->
                    <p
                        v-if="!day.dayEnded"
                        class="rounded-xl bg-warning-wash p-3 text-sm text-warning-strong"
                        role="note"
                        data-testid="cash-count-pause-warning"
                    >
                        Counting now pauses new payments for the rest of today,
                        until it's approved after midnight or returned.
                    </p>
                    <InputError
                        :message="
                            errors.cash_closing ??
                            form.errors.business_date ??
                            form.errors.idempotency_key
                        "
                    />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            class="max-lg:min-h-11"
                            @click="counting = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="max-lg:min-h-11"
                            :disabled="form.processing || difference === null"
                            >Record count</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <OperationalConfirmDialog
            :open="approving !== null"
            :title="`Approve the cash closing for ${dayLabel(day.businessDate)}?`"
            :description="`Counted ${myr(approving?.countedCashSen ?? 0)} against ${myr(approving?.expectedCashSen ?? 0)} expected. Approving locks the day: its bills and receipts can no longer be changed or voided, only refunded.`"
            confirm-label="Approve and lock the day"
            processing-label="Approving…"
            :processing="
                approving !== null && busy[approving.publicId] === true
            "
            @update:open="(open) => !open && (approving = null)"
            @confirm="approving && decide(approving, 'approved')"
        />
        <Dialog
            :open="returning !== null"
            @update:open="(value) => !value && (returning = null)"
        >
            <DialogContent v-if="returning" class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >Return count {{ returning.revision }} for
                        recount?</DialogTitle
                    >
                    <DialogDescription>
                        The day stays paused until it is counted again and
                        approved.
                    </DialogDescription>
                </DialogHeader>
                <form
                    class="grid gap-3"
                    @submit.prevent="decide(returning, 'returned')"
                >
                    <label
                        class="grid gap-1 text-sm font-medium"
                        :for="`return-${returning.publicId}`"
                    >
                        <span>Reason for recount (needed to return)</span>
                        <Input
                            :id="`return-${returning.publicId}`"
                            v-model="returnReasons[returning.publicId]"
                            maxlength="1000"
                        />
                        <InputError
                            :message="errors.reason ?? errors.cash_closing"
                        />
                    </label>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            class="max-lg:min-h-11"
                            @click="returning = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            variant="destructive"
                            class="max-lg:min-h-11"
                            :disabled="busy[returning.publicId]"
                            >Return for recount</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
