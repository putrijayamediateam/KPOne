<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import CollectCloseTabs from '@/components/billing/CollectCloseTabs.vue';
import InputError from '@/components/InputError.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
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
        ? '—'
        : sen === 0
          ? 'Matches'
          : `${myr(Math.abs(sen))} ${sen < 0 ? 'short' : 'over'}`;

const statusText = computed(
    () =>
        ({
            not_counted: 'Not counted yet',
            waiting: 'Waiting for approval',
            returned: 'Returned, count again',
            approved: 'Closed and approved',
        })[day.value.status],
);
const stateText: Record<Closing['state'], string> = {
    waiting: 'Waiting for approval',
    approved: 'Approved',
    returned: 'Returned',
    replaced: 'Replaced by a newer count',
};

const loadDate = () =>
    router.get(
        '/cash-closings',
        { date: selectedDate.value },
        { preserveScroll: true },
    );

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
            },
        });

const returnReasons = reactive<Record<string, string>>({});
const busy = reactive<Record<string, boolean>>({});
const decide = (closing: Closing, decision: 'approved' | 'returned') => {
    busy[closing.publicId] = true;
    router.post(
        `/cash-closings/${closing.publicId}/${decision}`,
        {
            expected_branch_id: day.value.branchId,
            business_date: day.value.businessDate,
            reason:
                decision === 'returned'
                    ? (returnReasons[closing.publicId] ?? '').trim() || null
                    : null,
            idempotency_key: crypto.randomUUID(),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                busy[closing.publicId] = false;
            },
        },
    );
};
</script>

<template>
    <Head title="Daily cash closing" />
    <main class="mx-auto w-full max-w-7xl space-y-4 px-4 py-6 md:px-6 lg:px-8">
        <PageHeader
            title="Daily cash closing"
            :description="`${day.branch} · Count the day's cash takings, then someone else approves the closing`"
        >
            <template #actions>
                <ActionLink href="/payment-reconciliations" variant="secondary">
                    Card Terminal Reconciliation
                </ActionLink>
                <ActionLink
                    :href="`/cash-closings/month?month=${day.businessDate.slice(0, 7)}`"
                    variant="secondary"
                >
                    Month view
                </ActionLink>
            </template>
        </PageHeader>

        <CollectCloseTabs current="cash" />

        <!-- CL3 (demo CashClosing): the day on the left, the count in the middle, the counts and decisions on the right. -->
        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,300px)_minmax(0,1fr)] xl:grid-cols-[minmax(0,300px)_minmax(0,1fr)_minmax(0,340px)]"
            data-testid="cash-columns"
        >
            <aside
                class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-4"
                data-testid="cash-left"
            >
                <section class="grid gap-3 rounded-xl border bg-card p-4">
                    <form
                        class="flex flex-wrap items-end gap-2"
                        @submit.prevent="loadDate"
                    >
                        <label
                            class="grid gap-1 text-sm font-medium"
                            for="cash-date"
                        >
                            Business date
                            <DateField
                                id="cash-date"
                                v-model="selectedDate.value"
                                :max="day.today"
                                :echo="false"
                            />
                        </label>
                        <Button type="submit" variant="outline"
                            >Load day</Button
                        >
                    </form>
                    <p
                        class="inline-flex w-fit items-center gap-1.5 rounded-lg border px-2.5 py-1 text-[12.5px] font-semibold"
                        :class="
                            day.status === 'approved'
                                ? 'border-success/25 bg-success-wash text-success'
                                : 'border-warning/25 bg-warning-wash text-warning-strong'
                        "
                        data-testid="cash-closing-status"
                    >
                        <span
                            class="size-2 shrink-0 rounded-full bg-current"
                            aria-hidden="true"
                        />{{ statusText }}
                    </p>
                    <InputError
                        class="w-full"
                        :message="errors.business_date"
                    />
                    <div
                        v-if="day.status === 'waiting'"
                        class="w-full rounded-xl border border-warning/25 bg-warning-wash p-3 text-sm"
                        role="note"
                        data-testid="cash-closing-paused"
                    >
                        <p class="font-medium text-warning-strong">
                            Waiting for approval
                        </p>
                        <p class="mt-1 text-muted-foreground">
                            New payments and changes to this day's bills are
                            paused until it is approved or returned for a
                            recount. Registration and consultations carry on.
                        </p>
                    </div>
                    <p
                        v-else-if="day.locked"
                        class="w-full text-sm text-success"
                        data-testid="cash-closing-locked"
                    >
                        Locked: this day's bills and receipts cannot be changed
                        or voided. Only a refund is possible.
                    </p>
                </section>
                <nav
                    v-if="dayRows.length"
                    class="rounded-xl border bg-card p-2"
                    :aria-label="`Days in ${daysTitle}`"
                    data-testid="cash-days"
                >
                    <h2 class="px-2 pt-1 pb-2 text-[15px] font-semibold">
                        {{ daysTitle }}
                    </h2>
                    <ul class="grid grid-cols-[minmax(0,1fr)] gap-0.5">
                        <li v-for="row in dayRows" :key="row.date">
                            <Link
                                :href="`/cash-closings?date=${row.date}`"
                                class="flex min-h-11 min-w-0 items-center gap-2 rounded-lg px-2 text-sm hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                                :class="
                                    row.date === day.businessDate &&
                                    'bg-primary/10 font-medium'
                                "
                                :aria-current="
                                    row.date === day.businessDate
                                        ? 'date'
                                        : undefined
                                "
                            >
                                <span class="grid min-w-0 flex-1 py-1">
                                    <span class="tabular-nums">{{
                                        dayLabel(row.date)
                                    }}</span>
                                    <span
                                        class="text-xs text-muted-foreground tabular-nums"
                                        >{{
                                            dayDifference(row.differenceSen)
                                        }}</span
                                    >
                                </span>
                                <StatusBadge
                                    class="shrink-0"
                                    :status="row.status"
                                    :label="dayStatus[row.status].label"
                                    :tone="dayStatus[row.status].tone"
                                />
                            </Link>
                        </li>
                    </ul>
                </nav>
            </aside>

            <section class="grid gap-4" data-testid="cash-main">
                <div
                    class="rounded-xl border bg-card p-4"
                    data-testid="cash-expected"
                >
                    <p class="text-xs text-muted-foreground">
                        Expected cash for
                        <span class="whitespace-nowrap">{{
                            formatDate(day.businessDate)
                        }}</span>
                    </p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ money(day.expected.cashSen) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ day.expected.receiptCount }} cash receipt(s) counted.
                        Reversed receipts are left out unless their money was
                        refunded. Only payment methods marked Cash are counted.
                    </p>
                    <p
                        v-if="day.refunds.count"
                        class="mt-1 text-xs text-muted-foreground"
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
                    <p class="mt-1 text-xs text-muted-foreground">
                        A refund recorded later for one of this day's receipts
                        changes this figure; an approved day then shows "changed
                        after approval".
                    </p>
                </div>

                <form
                    v-if="day.can.count"
                    class="grid gap-3 rounded-xl border bg-card p-4"
                    data-testid="cash-count-form"
                    @submit.prevent="recordCount"
                >
                    <div>
                        <h2 class="text-[15px] font-semibold">
                            Record the cash count
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Take out the opening float first, then count only
                            the day's takings. If more was refunded than taken,
                            enter a minus amount (for example -20.00).
                        </p>
                    </div>
                    <label class="grid gap-1 text-sm font-medium" for="counted">
                        Counted cash takings (RM)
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
                        Reason for the difference
                        <select
                            id="variance-reason"
                            v-model="form.variance_reason_code"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm"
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
                    <Button
                        type="submit"
                        :disabled="form.processing || difference === null"
                        >Record count</Button
                    >
                </form>
                <p
                    v-else
                    class="rounded-xl border bg-card p-4 text-sm text-muted-foreground"
                >
                    {{
                        day.status === 'approved'
                            ? 'This day is closed and approved. It cannot be counted again.'
                            : 'You can view this day but not record a count.'
                    }}
                </p>

                <InputError
                    :message="
                        errors.cash_closing ??
                        errors.reason ??
                        errors.expected_branch_id ??
                        errors.idempotency_key
                    "
                />
                <p
                    v-if="day.changedSinceApproval"
                    class="rounded-xl border border-warning/25 bg-warning-wash p-3 text-sm text-warning-strong"
                    data-testid="cash-changed-since-approval"
                >
                    Cash receipts for this day changed after the closing was
                    approved (for example, a receipt was reversed or a refund
                    was recorded). The approved figures are kept; check Terminal
                    Reconciliation for the change.
                </p>
            </section>

            <section
                class="space-y-3 lg:col-span-2 xl:col-span-1"
                aria-label="Counts for this day"
                data-testid="cash-right"
            >
                <h2 class="text-[15px] font-semibold">Counts for this day</h2>
                <p
                    v-if="day.closings.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No count recorded for this day.
                </p>
                <article
                    v-for="closing in day.closings"
                    :key="closing.publicId"
                    class="rounded-xl border bg-card p-4"
                    data-testid="cash-closing-row"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div>
                            <p class="font-medium">
                                Count {{ closing.revision }} ·
                                {{ stateText[closing.state] }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Counted by {{ closing.countedBy }},
                                {{ closing.countedAt }}
                            </p>
                        </div>
                        <dl
                            class="grid grid-cols-3 gap-x-4 text-right text-sm tabular-nums"
                        >
                            <dt class="text-xs text-muted-foreground">
                                Expected
                            </dt>
                            <dt class="text-xs text-muted-foreground">
                                Counted
                            </dt>
                            <dt class="text-xs text-muted-foreground">
                                Difference
                            </dt>
                            <dd>{{ money(closing.expectedCashSen) }}</dd>
                            <dd>{{ money(closing.countedCashSen) }}</dd>
                            <dd
                                :class="
                                    closing.varianceSen === 0
                                        ? ''
                                        : 'font-semibold text-warning-strong'
                                "
                            >
                                {{ signed(closing.varianceSen) }}
                            </dd>
                        </dl>
                    </div>
                    <p v-if="closing.varianceReason" class="mt-2 text-sm">
                        Reason: {{ closing.varianceReason }}
                    </p>
                    <p v-if="closing.note" class="mt-2 text-sm break-words">
                        Note: {{ closing.note }}
                    </p>
                    <p
                        v-if="closing.decidedBy"
                        class="mt-2 text-xs text-muted-foreground"
                    >
                        {{
                            closing.state === 'approved'
                                ? 'Approved'
                                : 'Returned'
                        }}
                        by {{ closing.decidedBy }}, {{ closing.decidedAt
                        }}{{
                            closing.decisionReason
                                ? ` · ${closing.decisionReason}`
                                : ''
                        }}
                    </p>
                    <div
                        v-if="closing.canDecide"
                        class="mt-3 grid gap-2 border-t pt-3 sm:grid-cols-2 sm:items-end"
                    >
                        <label
                            class="grid gap-1 text-sm font-medium sm:col-span-2"
                            :for="`return-${closing.publicId}`"
                        >
                            Reason for recount (needed to return)
                            <Input
                                :id="`return-${closing.publicId}`"
                                v-model="returnReasons[closing.publicId]"
                                maxlength="1000"
                            />
                        </label>
                        <Button
                            variant="outline"
                            :disabled="busy[closing.publicId]"
                            @click="decide(closing, 'returned')"
                            >Return for recount</Button
                        >
                        <Button
                            :disabled="
                                busy[closing.publicId] || !closing.canApproveNow
                            "
                            @click="decide(closing, 'approved')"
                            >Approve closing</Button
                        >
                        <p
                            v-if="!closing.canApproveNow"
                            class="text-xs text-muted-foreground sm:col-span-2"
                        >
                            Approval opens after this day ends (from midnight,
                            branch time), so any cash taken later today is
                            included. You can return it for a recount now.
                        </p>
                    </div>
                    <p
                        v-else-if="
                            day.can.approve &&
                            closing.state === 'waiting' &&
                            closing.countedByYou
                        "
                        class="mt-3 border-t pt-3 text-xs text-muted-foreground"
                    >
                        You counted this cash. Someone else must approve or
                        return it.
                    </p>
                </article>
            </section>
        </div>
    </main>
</template>
