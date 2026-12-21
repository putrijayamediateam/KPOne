<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import CollectCloseTabs from '@/components/billing/CollectCloseTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import { formatDate } from '@/lib/presentation';
import { myr } from '@/types/billing';

type PaymentMethod = {
    id: number;
    name: string;
    code: string;
    isActive: boolean;
    requiresReference: boolean;
    isCash?: boolean;
};
type DayStatus =
    'recorded' | 'difference' | 'not_recorded' | 'open' | 'nothing';
type PaymentTotals = {
    postedCount: number;
    postedTotalSen: number;
    reversedCount: number;
    reversedTotalSen: number;
};
type Reconciliation = {
    publicId: string;
    method: string;
    revision: number;
    businessDate: string;
    terminalSalesCount: number;
    terminalSalesSen: number;
    terminalRefundsCount: number;
    terminalRefundsSen: number;
    terminalVoidsCount: number;
    terminalVoidsSen: number;
    kponePaymentCount: number;
    kponePaymentTotalSen: number;
    paymentCountVariance: number;
    paymentTotalVarianceSen: number;
    terminalBatchReference: string | null;
    varianceReason: string | null;
    notes: string | null;
    reconciledAt: string;
};

const props = defineProps<{
    branch: { name: string; timezone: string };
    branchId: number;
    businessDate: string;
    methods: PaymentMethod[];
    paymentsByMethod: Record<number, PaymentTotals>;
    reconciliations: Reconciliation[];
    // CL3 (demo TerminalCheck): the month's days, newest first, and whether each was closed.
    days?: {
        month: string;
        rows: Array<{
            date: string;
            status: DayStatus;
            closedMethods: number;
            methodsWithReceipts: number;
        }>;
    };
}>();
const page = usePage();
const pageErrors = computed(
    () => page.props.errors as Record<string, string> | undefined,
);

const form = useForm({
    expected_branch_id: props.branchId,
    payment_method_id:
        props.methods.find((method) => method.isActive)?.id.toString() ?? '',
    business_date: props.businessDate,
    terminal_sales_count: '0',
    terminal_sales_total: '0.00',
    terminal_refunds_count: '0',
    terminal_refunds_total: '0.00',
    terminal_voids_count: '0',
    terminal_voids_total: '0.00',
    terminal_batch_reference: '',
    variance_reason: '',
    notes: '',
    idempotency_key: crypto.randomUUID(),
});

const methodId = computed(() => Number(form.payment_method_id));
const selectedTotals = computed(
    () =>
        props.paymentsByMethod[methodId.value] ?? {
            postedCount: 0,
            postedTotalSen: 0,
            reversedCount: 0,
            reversedTotalSen: 0,
        },
);
const parseSen = (value: string): number | null => {
    if (!/^(?:0|[1-9]\d{0,9})(?:\.\d{1,2})?$/.test(value)) {
        return null;
    }

    const [whole, fraction = ''] = value.split('.');

    return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
};
const estimatedDifference = computed(() => {
    const total = parseSen(form.terminal_sales_total);

    return total === null ? null : total - selectedTotals.value.postedTotalSen;
});
const hasDifference = computed(
    () =>
        Number(form.terminal_sales_count) !==
            selectedTotals.value.postedCount || estimatedDifference.value !== 0,
);
// UI-P1-2: the shared formatter, so negatives read "−RM" as everywhere else.
const formatMoney = myr;
const formatDifference = (sen: number) =>
    `${sen > 0 ? '+' : sen < 0 ? '−' : ''}${formatMoney(Math.abs(sen))}`;
// CL3 (demo TerminalCheck): the day list, the strip and the per-method table, from what the page already holds.
const dayStatus: Record<
    DayStatus,
    { label: string; tone: 'success' | 'warning' | 'danger' | 'neutral' }
> = {
    recorded: { label: 'Recorded', tone: 'success' },
    difference: { label: 'Difference', tone: 'warning' },
    not_recorded: { label: 'Not recorded', tone: 'danger' },
    open: { label: 'Open', tone: 'neutral' },
    nothing: { label: 'Nothing to close', tone: 'neutral' },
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
// Days with nothing to close are left out of this short list.
const dayRows = computed(() =>
    (props.days?.rows ?? []).filter((row) => row.status !== 'nothing'),
);
const daysNotRecorded = computed(
    () =>
        (props.days?.rows ?? []).filter((row) => row.status === 'not_recorded')
            .length,
);
// The latest close of each method for the day (the history is newest revision first).
const latestByMethod = computed(() => {
    const latest = new Map<string, Reconciliation>();

    for (const close of props.reconciliations) {
        if (!latest.has(close.method)) {
            latest.set(close.method, close);
        }
    }

    return latest;
});
// Methods that took receipts or were closed on the day; cash only when it was closed here.
const methodRows = computed(() =>
    props.methods
        .map((method) => {
            const totals = props.paymentsByMethod[method.id];
            const close = latestByMethod.value.get(method.name) ?? null;

            return {
                id: method.id,
                name: method.name,
                postedCount: totals?.postedCount ?? 0,
                postedSen: totals?.postedTotalSen ?? 0,
                close,
                isCash: method.isCash ?? false,
            };
        })
        .filter(
            (row) => row.close !== null || (!row.isCash && row.postedCount > 0),
        )
        .map((row) => ({
            ...row,
            status: (row.close === null
                ? 'not_recorded'
                : row.close.paymentTotalVarianceSen !== 0 ||
                    row.close.paymentCountVariance !== 0
                  ? 'difference'
                  : 'recorded') as DayStatus,
        })),
);
const dayPostedSen = computed(() =>
    methodRows.value.reduce((sum, row) => sum + row.postedSen, 0),
);
const dayTerminalSen = computed(() =>
    methodRows.value.reduce(
        (sum, row) => sum + (row.close?.terminalSalesSen ?? 0),
        0,
    ),
);

// Page 121 layout B (owner, 8 Dec 2026): the day's methods on the left; the chosen method (the form's payment
// method) in the blue card, with its result or the record form.
const firstToCheck =
    methodRows.value.find((row) => row.status !== 'recorded') ??
    methodRows.value[0];

if (firstToCheck) {
    form.payment_method_id = String(firstToCheck.id);
}

const chosen = computed(
    () => methodRows.value.find((row) => row.id === methodId.value) ?? null,
);
const chosenName = computed(
    () =>
        props.methods.find((method) => method.id === methodId.value)?.name ??
        '',
);
// A method with a close shows its result; Record a correction opens the same form.
const correcting = ref(false);
const showForm = computed(
    () => correcting.value || chosen.value?.close == null,
);
const choose = async (row: { id: number }) => {
    form.payment_method_id = String(row.id);
    correcting.value = false;

    if (window.matchMedia('(max-width: 1023px)').matches) {
        await nextTick();
        document
            .getElementById('terminal-chosen')
            ?.scrollIntoView({ block: 'start' });
    }
};
const transactions = (count: number) =>
    `${count} ${count === 1 ? 'transaction' : 'transactions'}`;
const daySummary = computed(() => {
    const total = methodRows.value.length;
    const parts = [`${total} ${total === 1 ? 'method' : 'methods'}`];

    for (const status of ['recorded', 'difference', 'not_recorded'] as const) {
        const count = methodRows.value.filter(
            (row) => row.status === status,
        ).length;

        if (count > 0) {
            parts.push(`${count} ${dayStatus[status].label.toLowerCase()}`);
        }
    }

    return parts.join(' · ');
});
// Other days this month still to look at, as quick links.
const daysToCheck = computed(() =>
    dayRows.value.filter(
        (row) =>
            (row.status === 'not_recorded' || row.status === 'difference') &&
            row.date !== props.businessDate,
    ),
);
const pickDate = (iso: string) => {
    if (iso && iso !== props.businessDate) {
        router.get(
            '/payment-reconciliations',
            { date: iso },
            { preserveScroll: true },
        );
    }
};
const recordClose = () => {
    form.transform((data) => ({
        ...data,
        payment_method_id: Number(data.payment_method_id),
        terminal_batch_reference: data.terminal_batch_reference.trim() || null,
        variance_reason: data.variance_reason.trim() || null,
        notes: data.notes.trim() || null,
    })).post('/payment-reconciliations', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset(
                'terminal_sales_count',
                'terminal_sales_total',
                'terminal_refunds_count',
                'terminal_refunds_total',
                'terminal_voids_count',
                'terminal_voids_total',
                'terminal_batch_reference',
                'variance_reason',
                'notes',
            );
            form.idempotency_key = crypto.randomUUID();
            correcting.value = false;
        },
    });
};
</script>

<template>
    <Head title="Card terminal check" />
    <main class="flex w-full flex-1 flex-col gap-4 px-4 py-6 md:px-6 lg:px-8">
        <!-- Owner, 8 Dec 2026: the pills below replace the Daily cash closing shortcut. -->
        <PageHeader title="Collect and close" :description="branch.name" />

        <CollectCloseTabs current="terminal" />

        <!-- Page 121 layout B (owner, 8 Dec 2026): the day and its methods on the left; the chosen method's result,
             or the record form, in the blue card on the right. Below 1024 px the card sits right under the day card. -->
        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]"
            data-testid="terminal-columns"
        >
            <div
                class="flex min-w-0 flex-col gap-4 max-lg:contents"
                data-testid="terminal-main"
            >
                <section
                    class="rounded-2xl bg-card p-4 shadow-card max-lg:order-1 md:p-5 dark:ring-1 dark:ring-white/5"
                    data-testid="terminal-methods"
                >
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 class="text-[15px] font-semibold">
                                {{ formatDate(businessDate) }}
                            </h2>
                            <p
                                v-if="methodRows.length"
                                class="text-[12.5px] text-muted-foreground"
                                data-testid="terminal-summary"
                            >
                                {{ daySummary }}
                            </p>
                        </div>
                        <label
                            class="grid w-44 gap-1 text-[12.5px] text-muted-foreground"
                            for="report-date"
                        >
                            <span>Change day</span>
                            <DateField
                                id="report-date"
                                v-model="form.business_date"
                                @change="pickDate"
                            />
                        </label>
                    </div>
                    <InputError class="mt-2" :message="pageErrors?.date" />

                    <ul v-if="methodRows.length" class="mt-3 grid">
                        <li
                            v-for="row in methodRows"
                            :key="row.id"
                            class="border-t border-border/60 py-1 first:border-t-0"
                        >
                            <button
                                type="button"
                                class="flex min-h-12 w-full items-center gap-3 rounded-xl px-2 text-left hover:bg-muted/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                :class="
                                    row.id === methodId
                                        ? 'bg-primary/10 ring-1 ring-primary/40'
                                        : ''
                                "
                                :aria-pressed="row.id === methodId"
                                data-testid="terminal-method-row"
                                @click="choose(row)"
                            >
                                <span class="min-w-0 flex-1">
                                    <span class="block font-medium">{{
                                        row.name
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground tabular-nums"
                                        >{{ formatMoney(row.postedSen) }} ·
                                        {{
                                            transactions(row.postedCount)
                                        }}</span
                                    >
                                </span>
                                <StatusBadge
                                    :status="row.status"
                                    :label="dayStatus[row.status].label"
                                    :tone="dayStatus[row.status].tone"
                                />
                            </button>
                        </li>
                    </ul>
                    <p
                        v-else
                        class="mt-3 rounded-xl bg-muted/50 p-4 text-sm text-muted-foreground"
                    >
                        No card or e-wallet receipts on this day. You can still
                        record a terminal close.
                    </p>
                    <p
                        v-if="methodRows.length"
                        class="mt-2 border-t border-border/60 pt-2 text-[12.5px] text-muted-foreground tabular-nums"
                    >
                        KPJaya receipts {{ formatMoney(dayPostedSen) }} ·
                        Terminal {{ formatMoney(dayTerminalSen) }}
                    </p>
                </section>

                <section
                    v-if="days"
                    class="rounded-2xl bg-card px-4 py-3 shadow-card max-lg:order-3 dark:ring-1 dark:ring-white/5"
                    data-testid="terminal-strip"
                >
                    <h2 class="text-[13.5px] font-semibold">This month</h2>
                    <p class="mt-1 text-[12.5px] text-muted-foreground">
                        {{
                            daysNotRecorded === 0
                                ? 'Every day with card receipts is recorded.'
                                : `${daysNotRecorded} ${daysNotRecorded === 1 ? 'day' : 'days'} not recorded`
                        }}
                    </p>
                    <div
                        v-if="daysToCheck.length"
                        class="mt-2 flex flex-wrap gap-1.5"
                    >
                        <button
                            v-for="row in daysToCheck"
                            :key="row.date"
                            type="button"
                            class="min-h-9 rounded-full bg-muted px-3 text-[12.5px] hover:bg-muted/70 max-lg:min-h-11"
                            @click="pickDate(row.date)"
                        >
                            {{ dayLabel(row.date) }} ·
                            {{ dayStatus[row.status].label }}
                        </button>
                    </div>
                </section>

                <details
                    class="rounded-2xl bg-card shadow-card max-lg:order-3 dark:ring-1 dark:ring-white/5"
                    data-testid="terminal-history"
                >
                    <summary
                        id="terminal-close-history"
                        class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-[13.5px] font-semibold"
                    >
                        <span
                            >Close history ·
                            <span class="tabular-nums">{{
                                reconciliations.length
                            }}</span></span
                        >
                        <ChevronDown
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </summary>
                    <div class="px-4 pb-4">
                        <p class="text-[12.5px] text-muted-foreground">
                            Latest revisions first. Summary-level evidence; no
                            patient details are shown.
                        </p>
                        <div
                            v-if="reconciliations.length"
                            class="mt-3 grid gap-2"
                        >
                            <article
                                v-for="close in reconciliations"
                                :key="close.publicId"
                                class="rounded-xl bg-muted/50 p-3"
                            >
                                <div
                                    class="flex flex-wrap items-baseline justify-between gap-2"
                                >
                                    <h3 class="text-sm font-medium">
                                        {{ close.method }} · Revision
                                        {{ close.revision }}
                                    </h3>
                                    <span
                                        class="text-xs text-muted-foreground"
                                        >{{ close.reconciledAt }}</span
                                    >
                                </div>
                                <dl
                                    class="mt-2 grid gap-x-4 gap-y-1 text-[13px] sm:grid-cols-2"
                                >
                                    <dt class="text-muted-foreground">
                                        Terminal approved sales
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{ close.terminalSalesCount }} ·
                                        {{
                                            formatMoney(close.terminalSalesSen)
                                        }}
                                    </dd>
                                    <dt class="text-muted-foreground">
                                        KPJaya posted receipts
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{ close.kponePaymentCount }} ·
                                        {{
                                            formatMoney(
                                                close.kponePaymentTotalSen,
                                            )
                                        }}
                                    </dd>
                                    <dt class="text-muted-foreground">
                                        Difference (terminal − KPJaya)
                                    </dt>
                                    <dd class="font-medium tabular-nums">
                                        {{ close.paymentCountVariance }}
                                        transactions ·
                                        {{
                                            formatDifference(
                                                close.paymentTotalVarianceSen,
                                            )
                                        }}
                                    </dd>
                                    <dt class="text-muted-foreground">
                                        Terminal refunds / voids
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{ close.terminalRefundsCount }} /
                                        {{
                                            formatMoney(
                                                close.terminalRefundsSen,
                                            )
                                        }}
                                        · {{ close.terminalVoidsCount }} /
                                        {{
                                            formatMoney(close.terminalVoidsSen)
                                        }}
                                    </dd>
                                    <dt
                                        v-if="close.terminalBatchReference"
                                        class="text-muted-foreground"
                                    >
                                        Batch reference
                                    </dt>
                                    <dd v-if="close.terminalBatchReference">
                                        {{ close.terminalBatchReference }}
                                    </dd>
                                </dl>
                                <p
                                    v-if="close.varianceReason"
                                    class="mt-2 text-[13px]"
                                >
                                    <span class="font-medium"
                                        >Difference explanation:</span
                                    >
                                    {{ close.varianceReason }}
                                </p>
                                <p
                                    v-if="close.notes"
                                    class="mt-1 text-[13px] text-muted-foreground"
                                >
                                    {{ close.notes }}
                                </p>
                            </article>
                        </div>
                        <p v-else class="mt-2 text-sm text-muted-foreground">
                            No terminal closes have been recorded for this date.
                        </p>
                    </div>
                </details>

                <details
                    class="rounded-2xl bg-card shadow-card max-lg:order-3 dark:ring-1 dark:ring-white/5"
                    data-testid="terminal-good-to-know"
                >
                    <summary
                        class="flex min-h-11 cursor-pointer list-none items-center justify-between px-4 py-3 text-[13.5px] font-semibold"
                    >
                        Good to know
                        <ChevronDown
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </summary>
                    <div class="grid content-start gap-3 px-4 pb-4 text-sm">
                        <p class="text-muted-foreground">
                            Record a terminal closing summary and compare
                            approved sales with KPJaya receipts, per payment
                            method. This page compares only: it never creates,
                            changes or refunds a payment and does not confirm
                            the bank settlement. The business day uses
                            {{ branch.timezone }}.
                        </p>
                        <ul
                            class="list-disc space-y-2 pl-5 text-muted-foreground"
                        >
                            <li>
                                Close the terminal first, then enter its
                                approved sales count and gross sales total here.
                            </li>
                            <li>
                                KPJaya compares those values with posted
                                receipts for the same branch, date, and payment
                                method.
                            </li>
                            <li>
                                A mismatch requires an explanation. The close is
                                retained as evidence and is never silently
                                overwritten.
                            </li>
                            <li>
                                To correct a close or record later-entered
                                receipts, submit a new revision. Earlier
                                revisions remain in the history.
                            </li>
                            <li>
                                Continue recording each real customer payment
                                against its invoice in KPJaya. Never enter the
                                terminal's summary as a payment.
                            </li>
                        </ul>
                        <div class="rounded-xl bg-warning-wash p-3">
                            <h3 class="font-medium">
                                Outside this manual close
                            </h3>
                            <p class="mt-1 text-muted-foreground">
                                This does not connect to or refund the terminal,
                                confirm bank settlement, calculate acquirer
                                fees, or create KPJaya receipts. Verify
                                refund/void handling and net settlement in the
                                terminal or acquirer report.
                            </p>
                        </div>
                    </div>
                </details>
            </div>

            <aside
                id="terminal-chosen"
                class="scroll-mt-20 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-5 shadow-card max-lg:order-2 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))] dark:ring-1 dark:ring-white/5"
                aria-labelledby="terminal-chosen-title"
                data-testid="terminal-chosen"
            >
                <div
                    v-if="!showForm && chosen?.close"
                    class="grid gap-4"
                    data-testid="terminal-result"
                >
                    <div>
                        <p class="text-xs text-muted-foreground">
                            Revision {{ chosen.close.revision }} · recorded
                            {{ chosen.close.reconciledAt }}
                        </p>
                        <h2
                            id="terminal-chosen-title"
                            class="text-[19px] font-semibold"
                        >
                            {{ chosen.name }}
                        </h2>
                    </div>
                    <dl class="grid grid-cols-3 gap-2">
                        <div class="rounded-xl bg-card/70 px-3 py-2">
                            <dd class="text-[15px] font-semibold tabular-nums">
                                {{
                                    formatMoney(
                                        chosen.close.kponePaymentTotalSen,
                                    )
                                }}
                            </dd>
                            <dt class="text-[12.5px] text-muted-foreground">
                                KPJaya ·
                                {{ chosen.close.kponePaymentCount }}
                            </dt>
                        </div>
                        <div class="rounded-xl bg-card/70 px-3 py-2">
                            <dd class="text-[15px] font-semibold tabular-nums">
                                {{ formatMoney(chosen.close.terminalSalesSen) }}
                            </dd>
                            <dt class="text-[12.5px] text-muted-foreground">
                                Terminal ·
                                {{ chosen.close.terminalSalesCount }}
                            </dt>
                        </div>
                        <div class="rounded-xl bg-card/70 px-3 py-2">
                            <dd
                                class="text-[15px] font-semibold tabular-nums"
                                :class="
                                    chosen.close.paymentTotalVarianceSen === 0
                                        ? ''
                                        : 'text-warning-strong'
                                "
                            >
                                {{
                                    formatDifference(
                                        chosen.close.paymentTotalVarianceSen,
                                    )
                                }}
                            </dd>
                            <dt class="text-[12.5px] text-muted-foreground">
                                Difference
                            </dt>
                        </div>
                    </dl>
                    <p
                        v-if="chosen.close.paymentCountVariance !== 0"
                        class="-mt-2 text-xs text-warning-strong"
                    >
                        Transaction count also differs ({{
                            chosen.close.paymentCountVariance
                        }}).
                    </p>
                    <div
                        v-if="chosen.close.varianceReason"
                        class="rounded-xl bg-card/70 p-3 text-sm"
                    >
                        <p class="text-xs text-muted-foreground">
                            Difference explanation
                        </p>
                        {{ chosen.close.varianceReason }}
                    </div>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-[13px]"
                    >
                        <dt class="text-muted-foreground">Refunds / voids</dt>
                        <dd class="tabular-nums">
                            {{ chosen.close.terminalRefundsCount }} /
                            {{ formatMoney(chosen.close.terminalRefundsSen) }}
                            ·
                            {{ chosen.close.terminalVoidsCount }} /
                            {{ formatMoney(chosen.close.terminalVoidsSen) }}
                        </dd>
                        <template v-if="chosen.close.terminalBatchReference">
                            <dt class="text-muted-foreground">
                                Batch reference
                            </dt>
                            <dd>{{ chosen.close.terminalBatchReference }}</dd>
                        </template>
                        <template v-if="chosen.close.notes">
                            <dt class="text-muted-foreground">Notes</dt>
                            <dd>{{ chosen.close.notes }}</dd>
                        </template>
                    </dl>
                    <p
                        v-if="
                            chosen.postedSen !==
                                chosen.close.kponePaymentTotalSen ||
                            chosen.postedCount !==
                                chosen.close.kponePaymentCount
                        "
                        class="text-xs text-muted-foreground"
                        data-testid="terminal-receipts-changed"
                    >
                        KPJaya now shows
                        {{ formatMoney(chosen.postedSen) }} from
                        {{ transactions(chosen.postedCount) }}. Record a
                        correction to compare again.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-10 w-full rounded-full"
                        @click="correcting = true"
                        >Record a correction</Button
                    >
                </div>

                <form
                    v-else
                    id="terminal-record"
                    class="grid content-start gap-5"
                    data-testid="terminal-record"
                    @submit.prevent="recordClose"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    correcting
                                        ? 'New revision'
                                        : 'Not recorded yet'
                                }}
                                · {{ formatDate(businessDate) }}
                            </p>
                            <h2
                                id="terminal-chosen-title"
                                class="text-[19px] font-semibold"
                            >
                                {{ chosenName || 'Record terminal close' }}
                            </h2>
                            <p class="mt-1 text-sm text-muted-foreground">
                                Enter the terminal's approved sales totals and
                                transaction counts for this method and day.
                            </p>
                        </div>
                        <Button
                            v-if="correcting"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="rounded-full max-lg:min-h-11"
                            @click="correcting = false"
                            >Cancel</Button
                        >
                    </div>
                    <label
                        class="grid gap-1 text-sm font-medium"
                        for="payment-method"
                    >
                        <span>Payment method</span>
                        <select
                            id="payment-method"
                            v-model="form.payment_method_id"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm max-lg:h-11"
                            required
                        >
                            <option value="" disabled>
                                Select a payment method
                            </option>
                            <option
                                v-for="method in methods"
                                :key="method.id"
                                :value="String(method.id)"
                            >
                                {{ method.name
                                }}{{ method.isActive ? '' : ' (inactive)' }}
                            </option>
                        </select>
                        <span
                            v-if="methods.length === 0"
                            class="text-xs font-normal text-destructive"
                        >
                            No payment methods are configured. Ask a Director or
                            Finance Officer to set them up first.
                        </span>
                        <InputError :message="form.errors.payment_method_id" />
                    </label>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <label
                            class="grid gap-1 text-sm font-medium"
                            for="sales-count"
                        >
                            <span>Approved sales transactions</span>
                            <Input
                                id="sales-count"
                                v-model="form.terminal_sales_count"
                                type="number"
                                min="0"
                                max="1000000"
                                required
                            />
                            <InputError
                                :message="form.errors.terminal_sales_count"
                            />
                        </label>
                        <label
                            class="grid gap-1 text-sm font-medium"
                            for="sales-total"
                        >
                            <span>Approved sales total (RM)</span>
                            <Input
                                id="sales-total"
                                v-model="form.terminal_sales_total"
                                inputmode="decimal"
                                placeholder="0.00"
                                required
                            />
                            <InputError
                                :message="form.errors.terminal_sales_total"
                            />
                        </label>
                    </div>

                    <div
                        class="grid gap-3 rounded-xl bg-card/70 p-3 sm:grid-cols-2"
                    >
                        <label
                            class="grid gap-1 text-sm font-medium"
                            for="refund-count"
                        >
                            <span>Terminal refunds (count)</span>
                            <Input
                                id="refund-count"
                                v-model="form.terminal_refunds_count"
                                type="number"
                                min="0"
                                max="1000000"
                                required
                            />
                            <InputError
                                :message="form.errors.terminal_refunds_count"
                            />
                        </label>
                        <label
                            class="grid gap-1 text-sm font-medium"
                            for="refund-total"
                        >
                            <span>Terminal refunds (RM)</span>
                            <Input
                                id="refund-total"
                                v-model="form.terminal_refunds_total"
                                inputmode="decimal"
                                required
                            />
                            <InputError
                                :message="form.errors.terminal_refunds_total"
                            />
                        </label>
                        <label
                            class="grid gap-1 text-sm font-medium"
                            for="void-count"
                        >
                            <span>Voided transactions (count)</span>
                            <Input
                                id="void-count"
                                v-model="form.terminal_voids_count"
                                type="number"
                                min="0"
                                max="1000000"
                                required
                            />
                            <InputError
                                :message="form.errors.terminal_voids_count"
                            />
                        </label>
                        <label
                            class="grid gap-1 text-sm font-medium"
                            for="void-total"
                        >
                            <span>Voided transactions (RM)</span>
                            <Input
                                id="void-total"
                                v-model="form.terminal_voids_total"
                                inputmode="decimal"
                                required
                            />
                            <InputError
                                :message="form.errors.terminal_voids_total"
                            />
                        </label>
                        <p class="text-xs text-muted-foreground sm:col-span-2">
                            Refunds and voids are saved as terminal-reported
                            information. They are not subtracted from approved
                            sales and do not trigger a KPJaya refund or
                            reversal.
                        </p>
                    </div>

                    <label
                        class="grid gap-1 text-sm font-medium"
                        for="batch-reference"
                    >
                        Terminal batch / close reference (optional)
                        <span class="text-xs font-normal text-muted-foreground">
                            Do not enter patient names or identifiers,
                            cardholder data, full card numbers, credentials, or
                            secrets.
                        </span>
                        <Input
                            id="batch-reference"
                            v-model="form.terminal_batch_reference"
                            maxlength="100"
                        />
                        <InputError
                            :message="form.errors.terminal_batch_reference"
                        />
                    </label>

                    <div class="rounded-xl bg-card/70 p-3 text-sm">
                        <h3 class="font-medium">
                            KPJaya receipts recorded for this method and day
                        </h3>
                        <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1">
                            <dt class="text-muted-foreground">
                                Posted receipts
                            </dt>
                            <dd class="text-right tabular-nums">
                                {{ selectedTotals.postedCount }}
                            </dd>
                            <dt class="text-muted-foreground">Posted total</dt>
                            <dd class="text-right tabular-nums">
                                {{ formatMoney(selectedTotals.postedTotalSen) }}
                            </dd>
                            <dt class="text-muted-foreground">
                                Reversed receipts (excluded)
                            </dt>
                            <dd class="text-right tabular-nums">
                                {{ selectedTotals.reversedCount }} ·
                                {{
                                    formatMoney(selectedTotals.reversedTotalSen)
                                }}
                            </dd>
                        </dl>
                        <p
                            v-if="estimatedDifference !== null"
                            class="mt-2 border-t pt-2 font-medium"
                        >
                            Estimated sales difference:
                            <span
                                :class="
                                    estimatedDifference === 0
                                        ? 'text-success'
                                        : 'text-warning-strong'
                                "
                            >
                                {{ formatDifference(estimatedDifference) }}
                            </span>
                            <span
                                v-if="
                                    Number(form.terminal_sales_count) !==
                                    selectedTotals.postedCount
                                "
                                class="block text-xs font-normal text-warning-strong"
                            >
                                Transaction count also differs.
                            </span>
                        </p>
                    </div>
                    <InputError :message="form.errors.variance_reason" />
                    <label
                        v-if="hasDifference"
                        class="grid gap-1 text-sm font-medium"
                        for="variance-reason"
                    >
                        <span>Explain the difference (required)</span>
                        <textarea
                            id="variance-reason"
                            v-model="form.variance_reason"
                            maxlength="1000"
                            rows="3"
                            class="rounded-[10px] border border-input bg-field-fill px-3 py-2 text-sm"
                            required
                        />
                    </label>
                    <label
                        class="grid gap-1 text-sm font-medium"
                        for="close-notes"
                    >
                        <span>Notes (optional)</span>
                        <textarea
                            id="close-notes"
                            v-model="form.notes"
                            maxlength="1000"
                            rows="2"
                            class="rounded-[10px] border border-input bg-field-fill px-3 py-2 text-sm"
                        />
                        <InputError :message="form.errors.notes" />
                    </label>
                    <InputError :message="pageErrors?.reconciliation" />
                    <Button
                        type="submit"
                        class="min-h-10 w-full rounded-full"
                        :disabled="
                            form.processing ||
                            methods.length === 0 ||
                            !form.payment_method_id
                        "
                    >
                        {{ form.processing ? 'Recording…' : 'Record close' }}
                    </Button>
                </form>
            </aside>
        </div>
    </main>
</template>
