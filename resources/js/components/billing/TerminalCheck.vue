<script setup lang="ts">
/**
 * Billing page 4 (owner, 24 Dec 2026, from the prototype): the card terminal part of End of day. One table of the day's
 * terminal closes (latest revision per method), the days that still need a close, and the close history. Recording a
 * close or a correction opens a centred pop-up with the existing form; every rule stays in PaymentReconciliationService.
 */
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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
import { OperationalTable } from '@/components/ui/table';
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
export type Reconciliation = {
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
export type TerminalData = {
    branch: { name: string; timezone: string };
    branchId: number;
    businessDate: string;
    methods: PaymentMethod[];
    paymentsByMethod: Record<number, PaymentTotals>;
    reconciliations: Reconciliation[];
    days?: {
        month: string;
        rows: Array<{
            date: string;
            status: DayStatus;
            closedMethods: number;
            methodsWithReceipts: number;
        }>;
    };
};

const props = defineProps<{
    terminal: TerminalData;
    /** Where the page lives: End of day (/cash-closings) or the terminal page. */
    basePath: string;
    returnTo?: 'eod';
    titlePrefix?: string;
    /**
     * closing: Daily closing (owner pick A, 24 Dec 2026) shows its own step row and day list, so only the day's closes
     * (when there are any) and the record pop-up appear here; the page opens the pop-up through record().
     */
    variant?: 'page' | 'closing';
}>();
const closing = computed(() => props.variant === 'closing');

const page = usePage();
const pageErrors = computed(
    () => page.props.errors as Record<string, string> | undefined,
);
const prefix = computed(() => props.titlePrefix ?? '');

// Card and e-wallet methods only: cash is counted on the cash closing.
const terminalMethods = computed(() =>
    props.terminal.methods.filter((method) => !method.isCash),
);
const form = useForm({
    expected_branch_id: props.terminal.branchId,
    payment_method_id: '',
    business_date: props.terminal.businessDate,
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
    return_to: props.returnTo ?? '',
});
const methodId = computed(() => Number(form.payment_method_id));
const selectedTotals = computed(
    () =>
        props.terminal.paymentsByMethod[methodId.value] ?? {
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
const formatDifference = (sen: number) =>
    `${sen > 0 ? '+' : sen < 0 ? '−' : ''}${myr(Math.abs(sen))}`;
const plural = (count: number, word: string) =>
    `${count} ${count === 1 ? word : `${word}s`}`;

// The latest close of each method for the day (the history is newest revision first).
const latest = computed(() => {
    const byMethod = new Map<string, Reconciliation>();

    for (const close of props.terminal.reconciliations) {
        if (!byMethod.has(close.method)) {
            byMethod.set(close.method, close);
        }
    }

    return [...byMethod.values()];
});
const methodIdOf = (name: string) =>
    props.terminal.methods.find((method) => method.name === name)?.id;
// Days of the month with card or e-wallet receipts and no close (or a method still open), other than nothing to close.
const toClose = computed(() =>
    (props.terminal.days?.rows ?? []).filter(
        (row) => row.status === 'not_recorded',
    ),
);
// Today's methods that took receipts and have no close yet.
const openToday = computed(() =>
    terminalMethods.value.filter(
        (method) =>
            (props.terminal.paymentsByMethod[method.id]?.postedCount ?? 0) >
                0 &&
            !latest.value.some((close) => close.method === method.name),
    ),
);

const recording = ref(false);
const record = (id?: number) => {
    form.clearErrors();
    form.payment_method_id = String(
        id ?? openToday.value[0]?.id ?? terminalMethods.value[0]?.id ?? '',
    );
    form.idempotency_key = crypto.randomUUID();
    recording.value = true;
};
defineExpose({ record });
const recordClose = () => {
    form.transform((data) => ({
        ...data,
        payment_method_id: Number(data.payment_method_id),
        terminal_batch_reference: data.terminal_batch_reference.trim() || null,
        variance_reason: data.variance_reason.trim() || null,
        notes: data.notes.trim() || null,
        return_to: data.return_to || undefined,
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
            recording.value = false;
        },
    });
};

const changing = ref(false);
const newDate = ref({ value: props.terminal.businessDate });
const openDate = (iso: string) => {
    changing.value = false;

    if (iso && iso !== props.terminal.businessDate) {
        router.get(props.basePath, { date: iso }, { preserveScroll: true });
    }
};
</script>

<template>
    <section
        v-if="!closing || latest.length"
        :class="
            closing
                ? 'rounded-xl bg-muted/50 px-3 pt-1 pb-1 dark:bg-white/5'
                : 'rounded-[18px] bg-card px-3.5 pt-3.5 pb-2 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]'
        "
        :aria-labelledby="closing ? undefined : 'terminal-day-title'"
        :aria-label="closing ? 'Terminal closes' : undefined"
        data-testid="terminal-methods"
    >
        <div v-if="!closing" class="mb-2 flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
                <h2
                    id="terminal-day-title"
                    class="text-[15px] font-semibold tracking-[-0.01em]"
                >
                    {{ prefix }}{{ formatDate(terminal.businessDate) }}
                </h2>
                <p class="text-[12px] text-muted-foreground">
                    Card and e-wallet receipts compared with the terminal
                </p>
            </div>
            <Button
                v-if="!closing"
                variant="outline"
                class="rounded-full font-semibold max-lg:min-h-11"
                @click="changing = true"
                >Change day</Button
            >
            <Button
                v-if="!closing"
                class="rounded-full font-semibold max-lg:min-h-11"
                :disabled="terminalMethods.length === 0"
                data-testid="terminal-record-open"
                @click="record()"
                >{{
                    openToday.length || !terminal.reconciliations.length
                        ? 'Record terminal close'
                        : 'Record a correction'
                }}</Button
            >
        </div>
        <OperationalTable
            v-if="latest.length"
            label="Terminal closes"
            :columns="6"
            fit
            class="!rounded-none !border-0 !shadow-none [&_thead]:!bg-transparent [&_thead]:!text-[12.5px] [&_thead]:!font-medium"
        >
            <template #head>
                <tr>
                    <th scope="col">Payment method</th>
                    <th scope="col">Terminal approved sales</th>
                    <th scope="col">KPJaya posted receipts</th>
                    <th scope="col">Difference (terminal − KPJaya)</th>
                    <th scope="col">Batch reference</th>
                    <th scope="col"><span class="sr-only">Action</span></th>
                </tr>
            </template>
            <template #body>
                <tr
                    v-for="close in latest"
                    :key="close.publicId"
                    data-testid="terminal-method-row"
                >
                    <td>
                        <span class="block text-[14px] font-semibold">{{
                            close.method
                        }}</span>
                        <span class="block text-[12px] text-muted-foreground"
                            >Revision {{ close.revision }}</span
                        >
                    </td>
                    <td class="tabular-nums">
                        <span class="block">{{
                            myr(close.terminalSalesSen)
                        }}</span>
                        <span class="block text-[12px] text-muted-foreground">{{
                            plural(close.terminalSalesCount, 'sale')
                        }}</span>
                    </td>
                    <td class="tabular-nums">
                        <span class="block">{{
                            myr(close.kponePaymentTotalSen)
                        }}</span>
                        <span class="block text-[12px] text-muted-foreground">{{
                            plural(close.kponePaymentCount, 'receipt')
                        }}</span>
                    </td>
                    <td>
                        <span
                            class="inline-block rounded-full px-2.5 py-0.5 text-[12px] font-semibold tabular-nums"
                            :class="
                                close.paymentTotalVarianceSen === 0 &&
                                close.paymentCountVariance === 0
                                    ? 'bg-success-wash text-success'
                                    : 'bg-danger-wash text-danger'
                            "
                            >{{
                                formatDifference(close.paymentTotalVarianceSen)
                            }}</span
                        >
                    </td>
                    <td>{{ close.terminalBatchReference ?? '–' }}</td>
                    <td class="text-right">
                        <Button
                            variant="outline"
                            size="sm"
                            class="min-h-9 rounded-full px-4 font-semibold"
                            @click="record(methodIdOf(close.method))"
                            >Record a correction</Button
                        >
                    </td>
                </tr>
            </template>
        </OperationalTable>
        <p v-else class="pb-2 text-sm text-muted-foreground">
            {{
                openToday.length
                    ? 'Card or e-wallet receipts on this day have no terminal close yet.'
                    : 'No card or e-wallet receipts on this day. You can still record a terminal close.'
            }}
        </p>
    </section>

    <section
        v-if="!closing"
        class="rounded-[18px] bg-card p-3.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
        aria-labelledby="terminal-check-title"
        data-testid="terminal-strip"
    >
        <h2
            id="terminal-check-title"
            class="text-[15px] font-semibold tracking-[-0.01em]"
        >
            Card terminal check
        </h2>
        <p class="text-[12px] text-muted-foreground">
            Days with card or e-wallet receipts and no terminal close
        </p>
        <ul class="mt-2 divide-y text-sm">
            <li
                v-for="method in openToday"
                :key="`today-${method.id}`"
                class="flex items-center justify-between gap-3 py-2"
            >
                <span
                    >{{ formatDate(terminal.businessDate) }} ·
                    {{ method.name }} ·
                    {{
                        plural(
                            terminal.paymentsByMethod[method.id]?.postedCount ??
                                0,
                            'receipt',
                        )
                    }}</span
                >
                <Button
                    variant="outline"
                    size="sm"
                    class="rounded-full font-semibold"
                    @click="record(method.id)"
                    >Record</Button
                >
            </li>
            <li
                v-for="row in toClose.filter(
                    (r) => r.date !== terminal.businessDate,
                )"
                :key="row.date"
                class="flex items-center justify-between gap-3 py-2"
            >
                <span
                    >{{ formatDate(row.date) }} ·
                    {{ row.methodsWithReceipts - row.closedMethods }} of
                    {{ plural(row.methodsWithReceipts, 'method') }} not
                    closed</span
                >
                <Button
                    variant="outline"
                    size="sm"
                    class="rounded-full font-semibold"
                    @click="openDate(row.date)"
                    >Open day</Button
                >
            </li>
            <template
                v-if="
                    openToday.length === 0 &&
                    toClose.filter((r) => r.date !== terminal.businessDate)
                        .length === 0
                "
            >
                <li class="py-2">Nothing to close</li>
                <li class="py-2">Every day with card receipts is recorded.</li>
            </template>
        </ul>
    </section>

    <section
        v-if="!closing"
        class="rounded-[18px] bg-card p-3.5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
        aria-labelledby="terminal-history-title"
        data-testid="terminal-history"
    >
        <h2
            id="terminal-history-title"
            class="text-[15px] font-semibold tracking-[-0.01em]"
        >
            {{ prefix }}Close history ·
            {{ formatDate(terminal.businessDate) }}
        </h2>
        <p class="text-[12px] text-muted-foreground">
            Latest revisions first. Summary-level evidence; no patient details
            are shown.
        </p>
        <ul class="mt-2 divide-y text-sm">
            <li
                v-for="close in terminal.reconciliations"
                :key="close.publicId"
                class="flex flex-wrap justify-between gap-x-4 gap-y-0.5 py-2"
                data-testid="terminal-history-row"
            >
                <span
                    >Revision {{ close.revision }} · {{ close.method }} ·
                    {{ myr(close.terminalSalesSen)
                    }}<template v-if="close.varianceReason">
                        · Difference explanation:
                        {{ close.varianceReason }}</template
                    ><template v-if="close.notes">
                        · Notes: {{ close.notes }}</template
                    ></span
                >
                <span class="text-muted-foreground tabular-nums">{{
                    close.reconciledAt
                }}</span>
            </li>
            <li
                v-if="terminal.reconciliations.length === 0"
                class="py-2 text-muted-foreground"
            >
                No terminal closes have been recorded for this date.
            </li>
        </ul>
    </section>

    <Dialog :open="changing" @update:open="changing = $event">
        <DialogContent class="confirm-card form-card sm:max-w-[480px]">
            <DialogTitle>Change day</DialogTitle>
            <ConfirmHero
                label="Card terminal"
                :value="formatDate(terminal.businessDate)"
                :detail="terminal.branch.name"
            />
            <form @submit.prevent="openDate(newDate.value)">
                <div class="form-panel">
                    <DialogDescription class="sr-only">{{
                        terminal.branch.name
                    }}</DialogDescription
                    ><label
                        class="grid gap-1 text-sm font-medium"
                        for="terminal-date"
                        >Date
                        <DateField id="terminal-date" v-model="newDate.value" />
                    </label>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        @click="changing = false"
                        >Cancel</Button
                    >
                    <Button type="submit">Open</Button>
                </div>
            </form></DialogContent
        >
    </Dialog>

    <Dialog
        :open="recording"
        @update:open="!form.processing && (recording = $event)"
    >
        <DialogContent
            class="confirm-card form-card sm:max-w-[640px]"
            data-testid="terminal-record"
        >
            <DialogTitle>Record terminal close</DialogTitle>
            <ConfirmHero
                label="KPJaya receipts"
                :value="myr(selectedTotals.postedTotalSen)"
                :detail="`${plural(selectedTotals.postedCount, 'card payment')} · ${formatDate(terminal.businessDate)}`"
            />
            <form id="terminal-record-form" @submit.prevent="recordClose">
                <div class="form-panel">
                    <DialogDescription
                        >{{ formatDate(terminal.businessDate) }} ·
                        {{ terminal.branch.name }}. Enter the terminal's
                        approved sales totals and transaction counts for this
                        method and day.</DialogDescription
                    ><label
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
                                v-for="method in terminalMethods"
                                :key="method.id"
                                :value="String(method.id)"
                            >
                                {{ method.name
                                }}{{ method.isActive ? '' : ' (inactive)' }}
                            </option>
                        </select>
                        <InputError :message="form.errors.payment_method_id" />
                    </label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label
                            class="grid content-start gap-1 text-sm font-medium"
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
                            <span
                                class="text-xs font-normal text-muted-foreground"
                                >KPJaya receipts recorded for this method and
                                day: {{ selectedTotals.postedCount }} · Posted
                                total
                                {{ myr(selectedTotals.postedTotalSen) }}</span
                            >
                            <InputError
                                :message="form.errors.terminal_sales_count"
                            />
                        </label>
                        <label
                            class="grid content-start gap-1 text-sm font-medium"
                            for="sales-total"
                        >
                            <span>Terminal approved sales total (RM)</span>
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
                        class="grid gap-3 rounded-xl bg-muted/70 p-3 sm:grid-cols-2 dark:bg-white/5"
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
                    <p
                        class="rounded-xl bg-warning-wash px-3 py-2 text-xs text-warning-strong"
                    >
                        Do not enter patient names or identifiers, cardholder
                        data, full card numbers, credentials, or secrets.
                    </p>
                    <label
                        class="grid gap-1 text-sm font-medium"
                        for="batch-reference"
                    >
                        <span>Batch reference (optional)</span>
                        <Input
                            id="batch-reference"
                            v-model="form.terminal_batch_reference"
                            maxlength="100"
                        />
                        <InputError
                            :message="form.errors.terminal_batch_reference"
                        />
                    </label>
                    <p
                        v-if="estimatedDifference !== null"
                        class="text-sm font-medium"
                        data-testid="terminal-estimated-difference"
                    >
                        Estimated sales difference:
                        <span
                            :class="
                                estimatedDifference === 0
                                    ? 'text-success'
                                    : 'text-warning-strong'
                            "
                            >{{ formatDifference(estimatedDifference) }}</span
                        >
                        <span
                            v-if="
                                Number(form.terminal_sales_count) !==
                                selectedTotals.postedCount
                            "
                            class="block text-xs font-normal text-warning-strong"
                            >Transaction count also differs.</span
                        >
                    </p>
                    <label
                        v-if="hasDifference"
                        class="grid gap-1 text-sm font-medium"
                        for="variance-reason"
                    >
                        <span>Difference explanation (required)</span>
                        <textarea
                            id="variance-reason"
                            v-model="form.variance_reason"
                            maxlength="1000"
                            rows="3"
                            class="rounded-[10px] border border-input bg-field-fill px-3 py-2 text-sm"
                            required
                        />
                        <InputError :message="form.errors.variance_reason" />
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
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="recording = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        :disabled="form.processing || !form.payment_method_id"
                    >
                        {{
                            form.processing
                                ? 'Recording…'
                                : 'Record terminal close'
                        }}
                    </Button>
                </div>
            </form></DialogContent
        >
    </Dialog>
</template>
