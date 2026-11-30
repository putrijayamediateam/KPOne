<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight } from '@lucide/vue';
import { computed, nextTick, reactive, ref } from 'vue';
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

// Collect and close frame: the helpful-info stack, which day rows are open (the chosen day starts open, with its
// counts and decisions), the count accordion, the day chooser and the glance figures.
const showPanel = ref(true);
const expanded = ref<Set<string>>(new Set([props.cashClosing.businessDate]));
const toggleRow = (date: string) => {
    const next = new Set(expanded.value);

    if (next.has(date)) {
        next.delete(date);
    } else {
        next.add(date);
    }

    expanded.value = next;
};
const countOpen = ref(false);
const onCountToggle = (event: Event) => {
    countOpen.value = (event.target as HTMLDetailsElement).open;
};
const startCount = async () => {
    countOpen.value = true;
    await nextTick();
    document.getElementById('counted')?.scrollIntoView({ block: 'center' });
};
// The latest count that still stands for the chosen day; other days carry no figures on this page, so they show "—".
const shownCounted = (date: string) =>
    date === props.cashClosing.businessDate
        ? (props.cashClosing.closings.find(
              (closing) => closing.state !== 'replaced',
          ) ??
          props.cashClosing.closings[0] ??
          null)
        : null;
// A day other than the chosen one carries no figures on this page; the chosen day with no count says so with a dash.
const emptyCell = (date: string) =>
    date === props.cashClosing.businessDate ? '—' : 'Not shown here';
const dayOptions = computed(() => {
    const options = dayRows.value.map((row) => ({
        date: row.date,
        label: `${dayLabel(row.date)} · ${dayStatus[row.status].label}`,
    }));

    if (!options.some((option) => option.date === day.value.businessDate)) {
        options.unshift({
            date: day.value.businessDate,
            label: formatDate(day.value.businessDate),
        });
    }

    return options;
});
const pickDay = (event: Event) => {
    router.get(
        '/cash-closings',
        { date: (event.target as HTMLSelectElement).value },
        { preserveScroll: true },
    );
};
const glance = computed(() => ({
    waiting: dayRows.value.filter((row) => row.status === 'waiting').length,
    notCounted: dayRows.value.filter((row) => row.status === 'not_counted')
        .length,
    returned: dayRows.value.filter((row) => row.status === 'returned').length,
    approved: dayRows.value.filter((row) => row.status === 'approved').length,
}));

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

        <!-- Collect and close frame (demo CashClosing): the date and status card, the day and quick-jump filters, the
             count as an accordion and a table of the month's days, beside the helpful-info stack. -->
        <div
            class="grid items-start gap-4"
            :class="showPanel ? 'xl:grid-cols-[minmax(0,1fr)_320px]' : ''"
            data-testid="cash-columns"
        >
            <div class="grid min-w-0 gap-4" data-testid="cash-main">
                <section
                    class="grid gap-3 rounded-[14px] bg-card p-4 shadow-card"
                >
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
                <div
                    class="flex flex-wrap items-center gap-2"
                    data-testid="cash-filters"
                >
                    <label
                        id="cash-days"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-full border bg-card px-3 text-[13px] text-muted-foreground lg:min-h-9"
                    >
                        Business day:
                        <select
                            :value="day.businessDate"
                            class="max-w-[14rem] bg-transparent font-medium text-foreground focus-visible:outline-none"
                            @change="pickDay"
                        >
                            <option
                                v-for="option in dayOptions"
                                :key="option.date"
                                :value="option.date"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                    </label>
                    <nav
                        class="flex flex-wrap items-center gap-2"
                        aria-label="Jump to"
                    >
                        <a
                            href="#cash-day-table"
                            class="rounded-full bg-muted px-3 py-2 text-[12.5px] hover:bg-muted/70"
                            >Days of the month</a
                        >
                        <a
                            href="#cash-counts"
                            class="rounded-full bg-muted px-3 py-2 text-[12.5px] hover:bg-muted/70"
                            >Counts for this day</a
                        >
                    </nav>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        class="rounded-full bg-muted px-3 text-[12.5px] max-lg:min-h-11 sm:ml-auto"
                        :aria-expanded="showPanel ? 'true' : 'false'"
                        aria-controls="cash-helpful-info"
                        @click="showPanel = !showPanel"
                        >{{
                            showPanel
                                ? 'Hide helpful info'
                                : 'Show helpful info'
                        }}</Button
                    >
                </div>

                <details
                    class="rounded-[14px] bg-card shadow-card"
                    :open="countOpen"
                    data-testid="cash-count-accordion"
                    @toggle="onCountToggle"
                >
                    <summary
                        class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-[15px] font-semibold"
                    >
                        <span
                            >Count for {{ formatDate(day.businessDate) }} ·
                            {{ day.branch }}</span
                        >
                        <ChevronDown
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </summary>
                    <div class="grid gap-4 border-t p-4">
                        <div
                            class="rounded-[10px] bg-card-quiet p-3"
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
                                {{ day.expected.receiptCount }} cash receipt(s)
                                counted. Reversed receipts are left out unless
                                their money was refunded. Only payment methods
                                marked Cash are counted.
                            </p>
                            <p
                                v-if="day.refunds.count"
                                class="mt-1 text-xs text-muted-foreground"
                                data-testid="cash-refunds"
                            >
                                Includes {{ day.refunds.count }} cash refund(s)
                                paid out: −{{ myr(day.refunds.sen) }}.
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
                                A refund recorded later for one of this day's
                                receipts changes this figure; an approved day
                                then shows "changed after approval".
                            </p>
                        </div>

                        <form
                            v-if="day.can.count"
                            class="grid gap-3"
                            data-testid="cash-count-form"
                            @submit.prevent="recordCount"
                        >
                            <div>
                                <h2 class="text-[15px] font-semibold">
                                    Record the cash count
                                </h2>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Take out the opening float first, then count
                                    only the day's takings. If more was refunded
                                    than taken, enter a minus amount (for
                                    example -20.00).
                                </p>
                            </div>
                            <label
                                class="grid gap-1 text-sm font-medium"
                                for="counted"
                            >
                                Counted cash takings (RM)
                                <Input
                                    id="counted"
                                    v-model="form.counted_cash"
                                    inputmode="text"
                                    placeholder="0.00"
                                    required
                                />
                                <InputError
                                    :message="form.errors.counted_cash"
                                />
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
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >·
                                        {{
                                            form.variance_reason_code ===
                                                'other' &&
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
                            <Button
                                type="submit"
                                :disabled="
                                    form.processing || difference === null
                                "
                                >Record count</Button
                            >
                        </form>
                        <p v-else class="text-sm text-muted-foreground">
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
                            Cash receipts for this day changed after the closing
                            was approved (for example, a receipt was reversed or
                            a refund was recorded). The approved figures are
                            kept; check Terminal Reconciliation for the change.
                        </p>
                    </div>
                </details>

                <section
                    id="cash-day-table"
                    class="day-table min-w-0 rounded-[14px] bg-card p-4 shadow-card"
                    :aria-label="`Days in ${daysTitle}`"
                    data-testid="cash-days"
                >
                    <h2 class="mb-2 text-[15px] font-semibold">
                        {{ daysTitle }}
                    </h2>
                    <table class="w-full text-left text-sm">
                        <thead class="text-xs text-muted-foreground">
                            <tr class="border-b">
                                <th scope="col" class="py-2 pr-3 font-medium">
                                    Day
                                </th>
                                <th scope="col" class="py-2 pr-3 font-medium">
                                    Counted by
                                </th>
                                <th
                                    scope="col"
                                    class="py-2 pr-3 text-right font-medium"
                                >
                                    Expected
                                </th>
                                <th
                                    scope="col"
                                    class="py-2 pr-3 text-right font-medium"
                                >
                                    Counted
                                </th>
                                <th scope="col" class="py-2 pr-3 font-medium">
                                    Status
                                </th>
                                <th scope="col" class="py-2 font-medium">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <template v-for="row in dayRows" :key="row.date">
                                <tr
                                    :class="
                                        row.date === day.businessDate
                                            ? 'bg-primary/5'
                                            : ''
                                    "
                                    :aria-current="
                                        row.date === day.businessDate
                                            ? 'date'
                                            : undefined
                                    "
                                >
                                    <td class="py-2 pr-3 font-medium">
                                        <button
                                            type="button"
                                            class="-ml-1 flex min-h-11 items-center gap-1 rounded-md px-1 text-left tabular-nums hover:bg-muted lg:min-h-9"
                                            :aria-expanded="
                                                expanded.has(row.date)
                                            "
                                            :aria-controls="`day-detail-${row.date}`"
                                            @click="toggleRow(row.date)"
                                        >
                                            <ChevronRight
                                                class="size-4 shrink-0 text-muted-foreground transition-transform"
                                                :class="
                                                    expanded.has(row.date)
                                                        ? 'rotate-90'
                                                        : ''
                                                "
                                                aria-hidden="true"
                                            />
                                            {{ dayLabel(row.date) }}
                                        </button>
                                    </td>
                                    <td
                                        class="py-2 pr-3"
                                        data-label="Counted by"
                                    >
                                        <template
                                            v-if="shownCounted(row.date)"
                                            >{{
                                                shownCounted(row.date)!
                                                    .countedBy
                                            }}</template
                                        >
                                        <span
                                            v-else
                                            class="text-xs text-muted-foreground"
                                            >{{ emptyCell(row.date) }}</span
                                        >
                                    </td>
                                    <td
                                        class="py-2 pr-3 text-right whitespace-nowrap tabular-nums"
                                        data-label="Expected"
                                    >
                                        {{
                                            shownCounted(row.date)
                                                ? money(
                                                      shownCounted(row.date)!
                                                          .expectedCashSen,
                                                  )
                                                : ''
                                        }}<span
                                            v-if="!shownCounted(row.date)"
                                            class="text-xs text-muted-foreground"
                                            >{{ emptyCell(row.date) }}</span
                                        >
                                    </td>
                                    <td
                                        class="py-2 pr-3 text-right whitespace-nowrap tabular-nums"
                                        data-label="Counted"
                                    >
                                        {{
                                            shownCounted(row.date)
                                                ? money(
                                                      shownCounted(row.date)!
                                                          .countedCashSen,
                                                  )
                                                : ''
                                        }}<span
                                            v-if="!shownCounted(row.date)"
                                            class="text-xs text-muted-foreground"
                                            >{{ emptyCell(row.date) }}</span
                                        >
                                    </td>
                                    <td class="py-2 pr-3" data-label="Status">
                                        <StatusBadge
                                            :status="row.status"
                                            :label="dayStatus[row.status].label"
                                            :tone="dayStatus[row.status].tone"
                                        />
                                        <span
                                            class="mt-0.5 block text-xs text-muted-foreground tabular-nums"
                                            >{{
                                                dayDifference(row.differenceSen)
                                            }}</span
                                        >
                                    </td>
                                    <td class="py-2 text-right" data-label="">
                                        <Button
                                            v-if="
                                                row.date === day.businessDate &&
                                                day.can.count &&
                                                (day.status === 'not_counted' ||
                                                    day.status === 'returned')
                                            "
                                            type="button"
                                            size="sm"
                                            class="max-lg:min-h-11"
                                            @click="startCount"
                                            >Count cash</Button
                                        >
                                        <Button
                                            v-else-if="
                                                row.date !== day.businessDate
                                            "
                                            as-child
                                            size="sm"
                                            variant="outline"
                                            class="max-lg:min-h-11"
                                        >
                                            <Link
                                                :href="`/cash-closings?date=${row.date}`"
                                                :aria-label="`Open ${dayLabel(row.date)}`"
                                                >Open day</Link
                                            >
                                        </Button>
                                    </td>
                                </tr>
                                <tr
                                    v-if="expanded.has(row.date)"
                                    :id="`day-detail-${row.date}`"
                                    data-testid="day-detail"
                                >
                                    <td colspan="6" class="pb-3 text-sm">
                                        <div
                                            v-if="row.date === day.businessDate"
                                            id="cash-counts"
                                            class="space-y-3"
                                            aria-label="Counts for this day"
                                            data-testid="cash-right"
                                        >
                                            <p
                                                v-if="day.closings.length === 0"
                                                class="text-sm text-muted-foreground"
                                            >
                                                No count recorded for this day.
                                            </p>
                                            <article
                                                v-for="closing in day.closings"
                                                :key="closing.publicId"
                                                class="rounded-[10px] bg-card-quiet p-3"
                                                data-testid="cash-closing-row"
                                            >
                                                <div
                                                    class="flex flex-wrap items-start justify-between gap-2"
                                                >
                                                    <div>
                                                        <p class="font-medium">
                                                            Count
                                                            {{
                                                                closing.revision
                                                            }}
                                                            ·
                                                            {{
                                                                stateText[
                                                                    closing
                                                                        .state
                                                                ]
                                                            }}
                                                        </p>
                                                        <p
                                                            class="text-xs text-muted-foreground"
                                                        >
                                                            Counted by
                                                            {{
                                                                closing.countedBy
                                                            }},
                                                            {{
                                                                closing.countedAt
                                                            }}
                                                        </p>
                                                    </div>
                                                    <dl
                                                        class="grid grid-cols-3 gap-x-4 text-right text-sm tabular-nums"
                                                    >
                                                        <dt
                                                            class="text-xs text-muted-foreground"
                                                        >
                                                            Expected
                                                        </dt>
                                                        <dt
                                                            class="text-xs text-muted-foreground"
                                                        >
                                                            Counted
                                                        </dt>
                                                        <dt
                                                            class="text-xs text-muted-foreground"
                                                        >
                                                            Difference
                                                        </dt>
                                                        <dd>
                                                            {{
                                                                money(
                                                                    closing.expectedCashSen,
                                                                )
                                                            }}
                                                        </dd>
                                                        <dd>
                                                            {{
                                                                money(
                                                                    closing.countedCashSen,
                                                                )
                                                            }}
                                                        </dd>
                                                        <dd
                                                            :class="
                                                                closing.varianceSen ===
                                                                0
                                                                    ? ''
                                                                    : 'font-semibold text-warning-strong'
                                                            "
                                                        >
                                                            {{
                                                                signed(
                                                                    closing.varianceSen,
                                                                )
                                                            }}
                                                        </dd>
                                                    </dl>
                                                </div>
                                                <p
                                                    v-if="
                                                        closing.varianceReason
                                                    "
                                                    class="mt-2 text-sm"
                                                >
                                                    Reason:
                                                    {{ closing.varianceReason }}
                                                </p>
                                                <p
                                                    v-if="closing.note"
                                                    class="mt-2 text-sm break-words"
                                                >
                                                    Note: {{ closing.note }}
                                                </p>
                                                <p
                                                    v-if="closing.decidedBy"
                                                    class="mt-2 text-xs text-muted-foreground"
                                                >
                                                    {{
                                                        closing.state ===
                                                        'approved'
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
                                                <div
                                                    v-if="closing.canDecide"
                                                    class="mt-3 grid gap-3 border-t pt-3 sm:grid-cols-2 sm:items-end"
                                                >
                                                    <label
                                                        class="grid gap-1 text-sm font-medium sm:col-span-2"
                                                        :for="`return-${closing.publicId}`"
                                                    >
                                                        Reason for recount
                                                        (needed to return)
                                                        <Input
                                                            :id="`return-${closing.publicId}`"
                                                            v-model="
                                                                returnReasons[
                                                                    closing
                                                                        .publicId
                                                                ]
                                                            "
                                                            maxlength="1000"
                                                        />
                                                    </label>
                                                    <Button
                                                        variant="outline"
                                                        :disabled="
                                                            busy[
                                                                closing.publicId
                                                            ]
                                                        "
                                                        @click="
                                                            decide(
                                                                closing,
                                                                'returned',
                                                            )
                                                        "
                                                        >Return for
                                                        recount</Button
                                                    >
                                                    <Button
                                                        :disabled="
                                                            busy[
                                                                closing.publicId
                                                            ] ||
                                                            !closing.canApproveNow
                                                        "
                                                        @click="
                                                            decide(
                                                                closing,
                                                                'approved',
                                                            )
                                                        "
                                                        >Approve closing</Button
                                                    >
                                                    <p
                                                        v-if="
                                                            !closing.canApproveNow
                                                        "
                                                        class="text-xs text-muted-foreground sm:col-span-2"
                                                    >
                                                        Approval opens after
                                                        this day ends (from
                                                        midnight, branch time),
                                                        so any cash taken later
                                                        today is included. You
                                                        can return it for a
                                                        recount now.
                                                    </p>
                                                </div>
                                                <p
                                                    v-else-if="
                                                        day.can.approve &&
                                                        closing.state ===
                                                            'waiting' &&
                                                        closing.countedByYou
                                                    "
                                                    class="mt-3 border-t pt-3 text-xs text-muted-foreground"
                                                >
                                                    You counted this cash.
                                                    Someone else must approve or
                                                    return it.
                                                </p>
                                            </article>
                                        </div>
                                        <p v-else class="text-muted-foreground">
                                            Open this day to see its counts and
                                            decisions.
                                        </p>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </section>
            </div>

            <aside
                v-if="showPanel"
                id="cash-helpful-info"
                aria-label="Helpful information"
                class="grid content-start gap-3"
                data-testid="cash-left"
            >
                <section class="rounded-[14px] bg-card px-4 py-3 shadow-card">
                    <h2 class="text-[13.5px] font-semibold">About this tab</h2>
                    <p class="mt-2 text-[12.5px] text-foreground/80">
                        Count the day's cash takings, then someone else approves
                        the closing. Expected cash is the cash receipts of the
                        day, less reversed receipts, plus cash refunds paid out.
                        A reason is needed for any difference.
                    </p>
                </section>
                <section class="rounded-[14px] bg-card px-4 py-3 shadow-card">
                    <h2 class="text-[13.5px] font-semibold">
                        Today at a glance
                    </h2>
                    <dl class="mt-2 text-[13px]">
                        <div
                            class="flex min-h-9 items-center justify-between border-t"
                        >
                            <dt>Waiting for approval</dt>
                            <dd class="text-muted-foreground tabular-nums">
                                {{ glance.waiting }}
                            </dd>
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between border-t"
                        >
                            <dt>Not counted</dt>
                            <dd class="text-muted-foreground tabular-nums">
                                {{ glance.notCounted }}
                            </dd>
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between border-t"
                        >
                            <dt>Returned</dt>
                            <dd class="text-muted-foreground tabular-nums">
                                {{ glance.returned }}
                            </dd>
                        </div>
                        <div
                            class="flex min-h-9 items-center justify-between border-t"
                        >
                            <dt>Approved</dt>
                            <dd class="text-muted-foreground tabular-nums">
                                {{ glance.approved }}
                            </dd>
                        </div>
                    </dl>
                </section>
                <details class="rounded-[14px] bg-card shadow-card">
                    <summary
                        class="flex min-h-11 cursor-pointer list-none items-center justify-between px-4 py-3 text-[13.5px] font-semibold"
                    >
                        Related pages
                        <ChevronDown
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </summary>
                    <ul class="grid gap-1 px-4 pb-3 text-[13px]">
                        <li>
                            <Link
                                href="/payment-reconciliations"
                                class="text-link hover:underline"
                                >Terminal Reconciliation</Link
                            >
                        </li>
                        <li>
                            <Link
                                :href="`/cash-closings/month?month=${day.businessDate.slice(0, 7)}`"
                                class="text-link hover:underline"
                                >Month view</Link
                            >
                        </li>
                    </ul>
                </details>
                <details class="rounded-[14px] bg-card shadow-card">
                    <summary
                        class="flex min-h-11 cursor-pointer list-none items-center justify-between px-4 py-3 text-[13.5px] font-semibold"
                    >
                        Good to know
                        <ChevronDown
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </summary>
                    <ul
                        class="list-disc space-y-2 px-4 pb-4 pl-8 text-[12.5px] text-muted-foreground"
                    >
                        <li>
                            New payments and changes to a day's bills are paused
                            while its count waits for approval.
                        </li>
                        <li>
                            Approval opens after the day ends (from midnight,
                            branch time). Someone other than the person who
                            counted approves or returns the count.
                        </li>
                        <li>
                            A day that is approved is locked: its bills and
                            receipts cannot be changed or voided. Only a refund
                            is possible.
                        </li>
                    </ul>
                </details>
            </aside>
        </div>
    </main>
</template>

<style scoped>
/* Table rule: in a panel narrower than 560 px the day table becomes one card of label/value lines per day. */
.day-table {
    container-type: inline-size;
}
@container (max-width: 560px) {
    .day-table table,
    .day-table tbody,
    .day-table tr,
    .day-table td {
        display: block;
    }
    .day-table thead {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
    }
    .day-table tbody > tr {
        padding: 0.5rem 0;
    }
    .day-table td {
        padding: 0.125rem 0;
    }
    .day-table td[data-label] {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.125rem 0.75rem;
        text-align: right;
    }
    .day-table td[data-label]::before {
        content: attr(data-label);
        flex: none;
        font-size: 0.75rem;
        font-weight: 500;
        color: var(--muted-foreground);
    }
}
</style>
