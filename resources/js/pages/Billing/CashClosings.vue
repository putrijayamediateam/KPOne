<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Undo2 } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import BillingHubTabs from '@/components/billing/BillingHubTabs.vue';
import TerminalCheck from '@/components/billing/TerminalCheck.vue';
import type { TerminalData } from '@/components/billing/TerminalCheck.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTable } from '@/components/ui/table';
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
            expectedSen?: number | null;
            countedSen?: number | null;
        }>;
    };
    // Billing page 4 (owner, 24 Dec 2026): the card terminal check of the same day, for those who record it.
    terminal?: TerminalData | null;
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
const pickDate = ref(false);
const openDay = (date: string) =>
    router.get(`/cash-closings?date=${date}`, {}, { preserveScroll: true });
const showCounts = ref(false);
const showTerminal = ref(false);
const terminalCheck = ref<{ record: (id?: number) => void } | null>(null);
// The day before or after the chosen one, as yyyy-mm-dd (calendar days, no time zone involved).
const shiftDay = (by: number) => {
    const date = new Date(`${day.value.businessDate}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + by);

    return date.toISOString().slice(0, 10);
};
// Card terminal status of each day of the month, from the terminal page's own day rule.
const terminalLook: Record<
    string,
    { label: string; chip: string; done: boolean }
> = {
    recorded: {
        label: 'Recorded',
        chip: 'bg-success-wash text-success',
        done: true,
    },
    difference: {
        label: 'Recorded · difference',
        chip: 'bg-warning-wash text-warning-strong',
        done: true,
    },
    not_recorded: {
        label: 'Not closed',
        chip: 'bg-danger-wash text-danger',
        done: false,
    },
    open: {
        label: 'Not closed yet',
        chip: 'bg-muted text-foreground',
        done: false,
    },
    nothing: {
        label: 'Nothing to close',
        chip: 'bg-muted text-foreground',
        done: true,
    },
};
const terminalDays = computed(
    () =>
        new Map(
            (props.terminal?.days?.rows ?? []).map((row) => [
                row.date,
                row.status,
            ]),
        ),
);
const terminalDay = (date: string) => {
    const status = terminalDays.value.get(date);

    return status ? terminalLook[status] : null;
};
const terminalStep = computed(() => {
    const t = props.terminal;

    if (!t) {
        return null;
    }

    const cards = t.methods.filter((method) => !method.isCash);
    const totals = cards.reduce(
        (sum, method) => {
            const paid = t.paymentsByMethod[method.id];

            return {
                count: sum.count + (paid?.postedCount ?? 0),
                sen: sum.sen + (paid?.postedTotalSen ?? 0),
            };
        },
        { count: 0, sen: 0 },
    );
    const look = terminalDay(t.businessDate) ?? terminalLook.nothing;

    return {
        ...look,
        canRecord: cards.length > 0,
        detail: totals.count
            ? `${totals.count} card or e-wallet receipt(s) · ${myr(totals.sen)}`
            : 'No card or e-wallet receipts on this day',
    };
});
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
</script>

<template>
    <Head title="Daily closing" />
    <main class="w-full space-y-4 px-4 py-6 md:px-6 lg:px-8">
        <!-- Billing and Panel build, page 4 (owner pick A, 24 Dec 2026): Daily closing is a checklist. One card for the
             chosen day with its two steps (count the cash, close the card terminal), then the recent days. -->
        <PageHeader
            title="Billing"
            :description="`Daily closing · ${day.branch}`"
        />

        <BillingHubTabs current="eod" />

        <section
            class="grid gap-1 rounded-[18px] bg-card p-3.5 text-sm shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
            aria-labelledby="cash-day-title"
            data-testid="cash-day-card"
        >
            <div class="flex flex-wrap items-start gap-2">
                <div class="mr-auto min-w-0">
                    <h2
                        id="cash-day-title"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Close {{ formatDate(day.businessDate) }}
                    </h2>
                    <p class="text-[12.5px] text-muted-foreground">
                        {{
                            terminal
                                ? 'Two steps to close the day.'
                                : 'Count the cash to close the day.'
                        }}
                    </p>
                </div>
                <div
                    class="inline-flex items-center gap-1 rounded-full border border-border bg-card p-1"
                    aria-label="Day"
                    role="group"
                >
                    <Link
                        :href="`/cash-closings?date=${shiftDay(-1)}`"
                        preserve-scroll
                        class="grid size-8 place-items-center rounded-full bg-muted hover:bg-muted/70"
                        aria-label="Day before"
                        ><ChevronLeft class="size-4"
                    /></Link>
                    <button
                        type="button"
                        class="min-h-8 px-2 text-[14px] font-semibold"
                        :aria-expanded="pickDate"
                        aria-controls="cash-date-form"
                        @click="pickDate = !pickDate"
                    >
                        {{ formatDate(day.businessDate) }}
                    </button>
                    <Link
                        v-if="day.businessDate < day.today"
                        :href="`/cash-closings?date=${shiftDay(1)}`"
                        preserve-scroll
                        class="grid size-8 place-items-center rounded-full bg-muted hover:bg-muted/70"
                        aria-label="Next day"
                        ><ChevronRight class="size-4"
                    /></Link>
                    <span
                        v-else
                        class="grid size-8 place-items-center rounded-full bg-muted text-muted-foreground"
                        aria-hidden="true"
                        ><ChevronRight class="size-4"
                    /></span>
                </div>
                <Link
                    href="/cash-closings/month"
                    class="inline-flex min-h-10 items-center rounded-full border border-border bg-card px-4 text-[14px] font-semibold hover:bg-muted"
                    data-testid="eod-view"
                    >Month view</Link
                >
            </div>
            <form
                v-if="pickDate || errors.business_date"
                id="cash-date-form"
                class="flex flex-wrap items-end gap-2 pt-2"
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
                <InputError class="w-full" :message="errors.business_date" />
            </form>

            <div
                class="flex flex-wrap items-center gap-3 border-b border-border/60 py-3"
                data-testid="cash-step"
            >
                <span
                    class="grid size-8 shrink-0 place-items-center rounded-full font-bold"
                    :class="
                        chosenStatus === 'approved'
                            ? 'bg-success-wash text-success'
                            : 'bg-muted'
                    "
                    aria-hidden="true"
                    >{{ chosenStatus === 'approved' ? '✓' : '1' }}</span
                >
                <div class="min-w-0 flex-1" data-testid="cash-expected">
                    <p class="font-semibold">Count the cash</p>
                    <p class="text-[12.5px] text-muted-foreground">
                        Expected {{ money(day.expected.cashSen) }} ·
                        {{ day.expected.receiptCount }} cash receipt(s)<template
                            v-if="current"
                        >
                            · Counted {{ money(current.countedCashSen) }} by
                            {{ current.countedBy }} ·
                            <span
                                :class="
                                    current.varianceSen !== 0
                                        ? 'font-semibold text-warning-strong'
                                        : ''
                                "
                                >{{
                                    current.varianceSen === 0
                                        ? 'Matches'
                                        : signed(current.varianceSen)
                                }}</span
                            ></template
                        >
                    </p>
                </div>
                <StatusBadge
                    :status="chosenStatus"
                    :label="dayStatus[chosenStatus].label"
                    :tone="dayStatus[chosenStatus].tone"
                    data-testid="cash-closing-status"
                />
                <Button
                    v-if="day.can.count"
                    type="button"
                    class="rounded-full font-semibold max-lg:min-h-11"
                    :variant="day.status === 'waiting' ? 'outline' : 'default'"
                    @click="counting = true"
                    >{{
                        day.status === 'waiting'
                            ? 'Count again'
                            : 'Record count'
                    }}</Button
                >
                <div class="grid w-full gap-2 empty:hidden sm:pl-11">
                    <div v-if="day.closings.length">
                        <button
                            type="button"
                            class="text-[12.5px] font-semibold text-primary"
                            :aria-expanded="showCounts"
                            aria-controls="cash-counts"
                            @click="showCounts = !showCounts"
                        >
                            {{ showCounts ? 'Hide' : 'Show' }} counts ({{
                                day.closings.length
                            }})
                        </button>
                        <div
                            v-show="showCounts"
                            id="cash-counts"
                            class="mt-1 rounded-xl bg-muted/50 px-3 dark:bg-white/5"
                            data-testid="cash-counts"
                        >
                            <ul class="divide-y text-sm">
                                <li
                                    v-for="closing in day.closings"
                                    :key="closing.publicId"
                                    class="grid gap-1 py-2.5"
                                    data-testid="cash-closing-row"
                                >
                                    <div
                                        class="flex flex-wrap items-center gap-x-3 gap-y-1"
                                    >
                                        <div
                                            class="min-w-0 flex-1 max-sm:basis-full"
                                        >
                                            <p class="font-medium">
                                                Count {{ closing.revision }}
                                            </p>
                                            <p
                                                class="text-xs text-muted-foreground"
                                            >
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
                                                        : signed(
                                                              closing.varianceSen,
                                                          )
                                                }}</span
                                            >
                                        </span>
                                        <StatusBadge
                                            :status="closing.state"
                                            :label="
                                                stateText[closing.state].label
                                            "
                                            :tone="
                                                stateText[closing.state].tone
                                            "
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
                        </div>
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
                </div>
            </div>

            <div
                v-if="terminal && terminalStep"
                class="flex flex-wrap items-center gap-3 py-3"
                data-testid="terminal-step"
            >
                <span
                    class="grid size-8 shrink-0 place-items-center rounded-full font-bold"
                    :class="
                        terminalStep.done
                            ? 'bg-success-wash text-success'
                            : 'bg-muted'
                    "
                    aria-hidden="true"
                    >{{ terminalStep.done ? '✓' : '2' }}</span
                >
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">Close the card terminal</p>
                    <p class="text-[12.5px] text-muted-foreground">
                        {{ terminalStep.detail }}
                    </p>
                </div>
                <span
                    class="rounded-full px-2.5 py-0.5 text-[12.5px] font-semibold whitespace-nowrap"
                    :class="terminalStep.chip"
                    >{{ terminalStep.label }}</span
                >
                <Button
                    type="button"
                    :variant="terminalStep.done ? 'outline' : 'default'"
                    class="rounded-full font-semibold max-lg:min-h-11"
                    :disabled="!terminalStep.canRecord"
                    data-testid="terminal-record-open"
                    @click="terminalCheck?.record()"
                    >Record close</Button
                >
                <div class="grid w-full gap-2 sm:pl-11">
                    <button
                        v-if="terminal.reconciliations.length"
                        type="button"
                        class="w-fit text-[12.5px] font-semibold text-primary"
                        :aria-expanded="showTerminal"
                        @click="showTerminal = !showTerminal"
                    >
                        {{ showTerminal ? 'Hide' : 'Show' }} terminal closes ({{
                            terminal.reconciliations.length
                        }})
                    </button>
                    <div v-show="showTerminal">
                        <TerminalCheck
                            v-if="terminal"
                            ref="terminalCheck"
                            :terminal="terminal"
                            base-path="/cash-closings"
                            return-to="eod"
                            title-prefix="Card terminal · "
                            variant="closing"
                        />
                    </div>
                </div>
            </div>
        </section>

        <section
            id="cash-day-table"
            class="grid min-w-0 gap-3 rounded-[18px] bg-card p-3.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
            :aria-label="`Days in ${daysTitle}`"
            data-testid="cash-days"
        >
            <div class="flex flex-wrap items-center gap-2">
                <div class="mr-auto">
                    <h2 class="text-[15px] font-semibold tracking-[-0.01em]">
                        Recent days
                    </h2>
                    <p class="text-[12px] text-muted-foreground">
                        {{ daysTitle }} · click a day to open it
                    </p>
                </div>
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
            </div>
            <OperationalTable
                label="Cash days"
                :columns="terminal ? 5 : 4"
                min-width="0px"
                class="!rounded-none !border-0 !shadow-none [&_thead]:!bg-transparent [&_thead]:!text-[12.5px] [&_thead]:!font-medium"
                data-testid="cash-day-list"
            >
                <template #head>
                    <tr>
                        <th scope="col">Day</th>
                        <th scope="col">Cash</th>
                        <th v-if="terminal" scope="col">Card terminal</th>
                        <th scope="col">Cash counted</th>
                        <th scope="col"><span class="sr-only">Open</span></th>
                    </tr>
                </template>
                <template #body>
                    <tr
                        v-for="row in shownRows"
                        :key="row.date"
                        class="cursor-pointer"
                        :class="
                            row.date === day.businessDate ? 'bg-primary/10' : ''
                        "
                        data-testid="cash-day-row"
                        @click="openDay(row.date)"
                    >
                        <td class="whitespace-nowrap">
                            <Link
                                :href="`/cash-closings?date=${row.date}`"
                                preserve-scroll
                                class="text-[14px] font-semibold"
                                :aria-current="
                                    row.date === day.businessDate
                                        ? 'date'
                                        : undefined
                                "
                                @click.stop
                                >{{ formatDate(row.date) }}</Link
                            >
                        </td>
                        <td>
                            <StatusBadge
                                :status="row.status"
                                :label="
                                    dayStatus[row.status].label +
                                    (row.changed
                                        ? ' · Changed after approval'
                                        : '')
                                "
                                :tone="dayStatus[row.status].tone"
                            />
                        </td>
                        <td v-if="terminal">
                            <span
                                v-if="terminalDay(row.date)"
                                class="rounded-full px-2.5 py-0.5 text-[12.5px] font-semibold whitespace-nowrap"
                                :class="terminalDay(row.date)!.chip"
                                >{{ terminalDay(row.date)!.label }}</span
                            >
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td class="whitespace-nowrap tabular-nums">
                            <template v-if="row.countedSen != null">
                                {{ money(row.countedSen) }} ·
                                {{
                                    row.differenceSen
                                        ? signed(row.differenceSen)
                                        : 'Matches'
                                }}
                            </template>
                            <span v-else class="text-muted-foreground">—</span>
                        </td>
                        <td
                            class="text-right text-muted-foreground"
                            aria-hidden="true"
                        >
                            ›
                        </td>
                    </tr>
                    <tr v-if="shownRows.length === 0">
                        <td
                            :colspan="terminal ? 5 : 4"
                            class="text-muted-foreground"
                        >
                            No days here.
                        </td>
                    </tr>
                </template>
            </OperationalTable>
        </section>

        <Dialog :open="counting" @update:open="(value) => (counting = value)">
            <DialogContent class="confirm-card form-card sm:max-w-[480px]">
                <DialogTitle
                    >Count cash ·
                    {{ formatDate(day.businessDate) }}</DialogTitle
                >
                <ConfirmHero
                    label="Expected cash"
                    :value="money(day.expected.cashSen)"
                    :detail="`${day.branch} · ${formatDate(day.businessDate)}`"
                />
                <form
                    data-testid="cash-count-form"
                    @submit.prevent="recordCount"
                >
                    <div class="form-panel">
                        <DialogDescription
                            >Take out the opening float first, then count only
                            the day's takings. If more was refunded than taken,
                            enter a minus amount (for example
                            -20.00).</DialogDescription
                        >
                        <p class="text-sm">
                            Expected
                            <span class="font-semibold tabular-nums">{{
                                money(day.expected.cashSen)
                            }}</span>
                        </p>
                        <label
                            class="grid gap-1 text-sm font-medium"
                            for="counted"
                        >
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
                                <option value="" disabled>
                                    Choose a reason
                                </option>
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
                            <span
                                class="text-xs font-normal text-muted-foreground"
                            >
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
                            Counting now pauses new payments for the rest of
                            today, until it's approved after midnight or
                            returned.
                        </p>
                        <InputError
                            :message="
                                errors.cash_closing ??
                                form.errors.business_date ??
                                form.errors.idempotency_key
                            "
                        />
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="counting = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="form.processing || difference === null"
                            >Record count</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>

        <OperationalConfirmDialog
            :open="approving !== null"
            title="Approve this cash closing?"
            description="Approving locks the day: its bills and receipts can no longer be changed or voided, only refunded."
            :hero="{
                label: 'Cash counted',
                value: myr(approving?.countedCashSen ?? 0),
                detail: `Expected ${myr(approving?.expectedCashSen ?? 0)} · ${dayLabel(day.businessDate)}`,
            }"
            confirm-label="Approve and lock the day"
            processing-label="Approving…"
            :processing="
                approving !== null && busy[approving.publicId] === true
            "
            @update:open="(open) => !open && (approving = null)"
            @confirm="approving && decide(approving, 'approved')"
        />
        <OperationalConfirmDialog
            :open="returning !== null"
            title="Return this count for recount?"
            description="The day stays paused until it is counted again and approved."
            :hero="{
                label: 'Cash count',
                value: `Count ${returning?.revision ?? ''}`,
                detail: dayLabel(day.businessDate),
            }"
            confirm-label="Return for recount"
            processing-label="Returning…"
            destructive
            :processing="
                returning !== null && busy[returning.publicId] === true
            "
            @update:open="(value) => !value && (returning = null)"
            @confirm="returning && decide(returning, 'returned')"
        >
            <label
                v-if="returning"
                class="grid gap-1 text-sm font-medium"
                :for="`return-${returning.publicId}`"
            >
                <span>Reason for recount (needed to return)</span>
                <Input
                    :id="`return-${returning.publicId}`"
                    v-model="returnReasons[returning.publicId]"
                    maxlength="1000"
                    @keydown.enter.prevent="
                        returning && decide(returning, 'returned')
                    "
                />
                <InputError :message="errors.reason ?? errors.cash_closing" />
            </label>
        </OperationalConfirmDialog>
    </main>
</template>
