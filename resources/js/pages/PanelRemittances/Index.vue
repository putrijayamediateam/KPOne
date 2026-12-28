<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import PanelStatementHelper from '@/components/panel/PanelStatementHelper.vue';
import type { Statement } from '@/components/panel/PanelStatementHelper.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import { StatusBadge } from '@/components/ui/status';
import { myr } from '@/types/billing';

type OpenClaim = {
    publicId: string;
    claimNo: string;
    invoiceNumber: string;
    patientName: string;
    visitDate: string;
    acceptedSen: number;
    receivedSen: number;
    outstandingSen: number;
};
type Remittance = {
    publicId: string;
    panelName: string;
    amountSen: number;
    receivedDate: string;
    reference: string | null;
    recordedBy: string;
    reversed?: boolean;
    splits: {
        claimNo: string;
        invoiceNumber: string;
        patientName: string;
        amountSen: number;
    }[];
};

const props = defineProps<{
    branch: { id: number; name: string; today: string };
    panels: { code: string; name: string }[];
    filters: { panel: string };
    maxSplits: number;
    canReverse?: boolean;
    statement?: Statement | null;
    statementLimits?: { maxRows: number; retentionDays: number };
    openClaims: OpenClaim[];
    openClaimsTruncated?: boolean;
    remittances: {
        data: Remittance[];
        total: number;
        currentPage: number;
        lastPage: number;
    };
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const errorMessages = computed(() => {
    const keys = [
        'remittance',
        'panel',
        'amount_sen',
        'received_date',
        'reference',
        'splits',
        'expected_branch_id',
        'idempotency_key',
    ];
    const itemKey = Object.keys(errors.value).find((key) =>
        key.startsWith('splits.'),
    );

    return [...keys, ...(itemKey ? [itemKey] : [])]
        .map((key) => errors.value[key])
        .filter((message): message is string => Boolean(message));
});

// RM text to whole sen without floating point; null when the text is not a valid amount.
const toSen = (text: string): number | null => {
    const value = text.trim();

    if (value === '') {
        return 0;
    }

    const match = /^(\d{1,9})(?:\.(\d{1,2}))?$/.exec(value);

    if (!match) {
        return null;
    }

    return Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
};
const fromSen = (sen: number) =>
    `${Math.floor(sen / 100)}.${String(sen % 100).padStart(2, '0')}`;

const form = reactive({
    amount: '',
    receivedDate: props.branch.today,
    reference: '',
    busy: false,
});
const parts = ref<Record<string, string>>({});
// One key per payment; a retry after a refusal reuses it, so a payment is never recorded twice.
const idempotencyKey = ref(crypto.randomUUID());

// A new Panel starts a new split. When the list reloads (a refusal, paging the history), typed amounts are
// kept for claims that are still listed.
watch(
    () => props.filters.panel,
    () => {
        parts.value = {};
    },
);
watch(
    () => props.openClaims,
    (claims) => {
        const listed = new Set(claims.map((claim) => claim.publicId));
        parts.value = Object.fromEntries(
            Object.entries(parts.value).filter(([id]) => listed.has(id)),
        );
    },
);

const amountSen = computed(() => toSen(form.amount));
const partSen = (claim: OpenClaim) => toSen(parts.value[claim.publicId] ?? '');
const invalidParts = computed(() =>
    props.openClaims.filter((claim) => {
        const sen = partSen(claim);

        return sen === null || sen > claim.outstandingSen;
    }),
);
const splitRows = computed(() =>
    props.openClaims
        .map((claim) => ({ claim, sen: partSen(claim) ?? 0 }))
        .filter((row) => row.sen > 0),
);
const splitTotalSen = computed(() =>
    splitRows.value.reduce((sum, row) => sum + row.sen, 0),
);
// A claim that gets less than its unpaid balance is only partly paid by this payment.
const isPart = (claim: OpenClaim) => {
    const sen = partSen(claim) ?? 0;

    return sen > 0 && sen < claim.outstandingSen;
};
const leftSen = computed(() => (amountSen.value ?? 0) - splitTotalSen.value);
// The same running message as the Check card, shown beside the split table while the person types.
const splitMessage = computed(() =>
    amountSen.value === null
        ? 'Enter RM with up to two decimals'
        : !amountSen.value
          ? 'Enter the amount received'
          : leftSen.value === 0
            ? 'Fully split'
            : leftSen.value > 0
              ? `${myr(leftSen.value)} still to split`
              : `${myr(-leftSen.value)} over the payment`,
);
const canRecord = computed(
    () =>
        !form.busy &&
        props.filters.panel !== '' &&
        amountSen.value !== null &&
        amountSen.value > 0 &&
        invalidParts.value.length === 0 &&
        splitRows.value.length > 0 &&
        splitRows.value.length <= props.maxSplits &&
        leftSen.value === 0,
);

const choosePanel = (code: string) => {
    router.get('/panel-remittances', code === '' ? {} : { panel: code }, {
        preserveScroll: true,
        replace: true,
    });
};
// Fills the oldest claims first with what is still unpaid, until the payment is used up.
const fillOldestFirst = () => {
    let left = amountSen.value ?? 0;
    const next: Record<string, string> = {};

    for (const claim of props.openClaims) {
        if (left <= 0) {
            break;
        }

        const take = Math.min(left, claim.outstandingSen);
        next[claim.publicId] = fromSen(take);
        left -= take;
    }

    parts.value = next;
};
const clearSplit = () => {
    parts.value = {};
};
// PNL-7: ticked statement rows fill the split; amounts already typed are replaced only after a confirmation.
const pendingStatementParts = ref<{ claim: string; sen: number }[] | null>(
    null,
);
const applyStatementParts = (rows: { claim: string; sen: number }[]) => {
    const listed = new Set(props.openClaims.map((claim) => claim.publicId));
    const usable = rows.filter((row) => listed.has(row.claim));
    parts.value = Object.fromEntries(
        usable.map((row) => [row.claim, fromSen(row.sen)]),
    );
    pendingStatementParts.value = null;
    toast.success(
        usable.length === rows.length
            ? 'Split filled from the statement. Check the total, then record the payment.'
            : `Split filled from the statement. ${rows.length - usable.length} of the claims are not in the list below; record this payment, then use the statement again.`,
    );
    nextTick(() => document.getElementById('split-summary')?.focus());
};
const useStatement = (rows: { claim: string; sen: number }[]) => {
    if (splitRows.value.length > 0) {
        pendingStatementParts.value = rows;

        return;
    }

    applyStatementParts(rows);
};
const turnPage = (value: number) =>
    router.get(
        '/panel-remittances',
        {
            ...(props.filters.panel ? { panel: props.filters.panel } : {}),
            page: value,
        },
        { preserveScroll: true, preserveState: true, replace: true },
    );
const record = () => {
    if (!canRecord.value) {
        return;
    }

    form.busy = true;
    router.post(
        '/panel-remittances',
        {
            expected_branch_id: props.branch.id,
            idempotency_key: idempotencyKey.value,
            panel: props.filters.panel,
            amount_sen: amountSen.value,
            received_date: form.receivedDate,
            reference: form.reference,
            splits: splitRows.value.map((row) => ({
                claim: row.claim.publicId,
                amount_sen: row.sen,
            })),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                form.amount = '';
                form.reference = '';
                parts.value = {};
                idempotencyKey.value = crypto.randomUUID();
            },
            onFinish: () => {
                form.busy = false;
            },
        },
    );
};
</script>

<template>
    <Head title="Panel payments" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <!-- Same header as the other Panel claims hub pages, so the tab bar stays in one place. -->
        <header>
            <h1
                class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
            >
                Panel claims
            </h1>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ branch.name }}
            </p>
        </header>
        <PanelHubTabs hub="claims" current="payments" />

        <!-- Page review 112, layout B (owner, 8 Dec 2026): the payment as the Panel sent it sits in one blue card
             across the top; the split, its running total and Record payment sit together below. -->
        <section
            class="grid min-w-0 gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))]"
            aria-label="Record a Panel payment"
            data-testid="payment-hero"
        >
            <div class="min-w-0">
                <h2 class="text-[17px] font-semibold tracking-[-0.01em]">
                    Record a Panel payment
                </h2>
                <p class="text-[13px] text-muted-foreground">
                    Enter the payment as it appears on the Panel's statement or
                    bank transfer, then split it across that Panel's accepted
                    claims. A recorded payment cannot be edited or deleted.
                </p>
            </div>
            <div
                class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.4fr)_repeat(3,minmax(0,1fr))]"
            >
                <div class="grid min-w-0 gap-1 text-[13px] font-medium">
                    <span id="remit-panel-label">Panel</span>
                    <OperationalSelect
                        :model-value="filters.panel"
                        :options="[
                            { value: '', label: 'Select a Panel' },
                            ...panels.map((panel) => ({
                                value: panel.code,
                                label: panel.name,
                            })),
                        ]"
                        label="Panel"
                        labelledby="remit-panel-label"
                        trigger-class="h-9 w-full min-w-0 bg-card"
                        @update:model-value="
                            (value) => choosePanel(String(value))
                        "
                    />
                </div>
                <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                    <span>Amount received (RM)</span>
                    <Input
                        v-model="form.amount"
                        inputmode="decimal"
                        placeholder="0.00"
                        class="bg-card"
                        :disabled="filters.panel === ''"
                    />
                </label>
                <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                    <span>Date received</span>
                    <DateField
                        v-model="form.receivedDate"
                        :max="branch.today"
                        :disabled="filters.panel === ''"
                    />
                </label>
                <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                    <span>Payment reference (optional)</span>
                    <Input
                        v-model="form.reference"
                        maxlength="100"
                        class="bg-card"
                        :disabled="filters.panel === ''"
                    />
                </label>
            </div>
            <PanelStatementHelper
                v-if="filters.panel !== '' && openClaims.length > 0"
                class="border-transparent bg-card/70"
                :branch-id="branch.id"
                :panel="filters.panel"
                :statement="statement ?? null"
                :max-rows="statementLimits?.maxRows ?? 500"
                :retention-days="statementLimits?.retentionDays ?? 30"
                :error="errors.statement"
                @use="useStatement"
            />
        </section>

        <section
            class="min-w-0 space-y-4 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="Split the payment"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-semibold">
                    Split across accepted claims
                </h2>
                <div
                    v-if="filters.panel !== '' && openClaims.length > 0"
                    class="flex flex-wrap items-center gap-2"
                >
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="!amountSen"
                        @click="fillOldestFirst"
                    >
                        Fill oldest claims first
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="clearSplit"
                    >
                        Clear split
                    </Button>
                </div>
            </div>
            <p
                v-if="filters.panel === ''"
                class="rounded-xl bg-muted/50 p-6 text-center text-sm text-muted-foreground"
            >
                Choose a Panel to see its accepted claims that still wait for
                payment.
            </p>
            <p
                v-else-if="openClaims.length === 0"
                class="rounded-xl bg-muted/50 p-6 text-center text-sm text-muted-foreground"
                data-testid="no-open-claims"
            >
                This Panel has no accepted claims waiting for payment at this
                branch.
            </p>
            <template v-else>
                <p
                    v-if="openClaimsTruncated"
                    class="rounded-xl bg-warning-wash px-3 py-2 text-sm text-warning-strong"
                    role="status"
                >
                    Only the 200 oldest claims are listed. Record this payment,
                    then the next claims will appear.
                </p>
                <!-- Phones and tablets: one card per claim so the amount box is always on screen (PNL-14: at 768 px the table cut the amount box off). -->
                <ul
                    class="divide-y rounded-xl border lg:hidden"
                    aria-label="Accepted claims waiting for payment"
                >
                    <li
                        v-for="claim in openClaims"
                        :key="claim.publicId"
                        class="grid gap-2 p-3 text-sm"
                    >
                        <div class="flex flex-wrap justify-between gap-2">
                            <span class="font-medium">
                                Claim {{ claim.claimNo }}
                            </span>
                            <span
                                class="font-mono text-xs text-muted-foreground"
                            >
                                {{ claim.invoiceNumber }}
                            </span>
                        </div>
                        <p class="wrap-anywhere">
                            {{ claim.patientName }} · {{ claim.visitDate }}
                        </p>
                        <p class="text-xs text-muted-foreground tabular-nums">
                            Accepted {{ myr(claim.acceptedSen) }} · Received
                            {{ myr(claim.receivedSen) }}
                        </p>
                        <div
                            class="flex flex-wrap items-end justify-between gap-2"
                        >
                            <span class="font-medium tabular-nums">
                                Unpaid {{ myr(claim.outstandingSen) }}
                                <span
                                    v-if="isPart(claim)"
                                    class="ml-1 inline-flex items-center rounded-full bg-warning-wash px-2 py-0.5 text-xs font-semibold text-warning-strong"
                                    >Part</span
                                >
                            </span>
                            <!-- PNL-14 (Daniel): the box carries the same visible label as the table column. -->
                            <label
                                class="grid gap-1 text-xs font-medium text-muted-foreground"
                                data-testid="split-card-payment-label"
                            >
                                <span>This payment (RM)</span>
                                <input
                                    v-model="parts[claim.publicId]"
                                    inputmode="decimal"
                                    placeholder="0.00"
                                    :aria-label="`Amount of this payment for claim ${claim.claimNo}`"
                                    :aria-invalid="invalidParts.includes(claim)"
                                    :aria-describedby="
                                        invalidParts.includes(claim)
                                            ? 'split-amount-error'
                                            : undefined
                                    "
                                    class="h-9 w-32 rounded-full border bg-background px-3 text-right text-sm text-foreground tabular-nums aria-invalid:border-destructive max-lg:h-11"
                                />
                            </label>
                        </div>
                    </li>
                </ul>
                <div
                    class="relative hidden max-w-full overflow-x-auto rounded-xl border lg:block"
                    role="region"
                    aria-label="Accepted claims waiting for payment"
                    tabindex="0"
                >
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b bg-muted/60 text-xs text-muted-foreground"
                        >
                            <tr class="[&_th]:px-3 [&_th]:py-2.5">
                                <th scope="col">Claim · invoice</th>
                                <th scope="col">Patient · visit date</th>
                                <th scope="col" class="text-right">Accepted</th>
                                <th scope="col" class="text-right">Received</th>
                                <th scope="col" class="text-right">Unpaid</th>
                                <th scope="col" class="w-44 text-right">
                                    This payment (RM)
                                </th>
                            </tr>
                        </thead>
                        <tbody
                            class="[&_td]:px-3 [&_td]:py-2.5 [&_tr]:border-b [&_tr:last-child]:border-0"
                        >
                            <tr
                                v-for="claim in openClaims"
                                :key="claim.publicId"
                            >
                                <td class="whitespace-nowrap">
                                    <div class="font-medium">
                                        Claim {{ claim.claimNo }}
                                    </div>
                                    <div
                                        class="font-mono text-xs text-muted-foreground"
                                    >
                                        {{ claim.invoiceNumber }}
                                    </div>
                                </td>
                                <td class="min-w-0">
                                    <div class="wrap-anywhere">
                                        {{ claim.patientName }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ claim.visitDate }}
                                    </div>
                                </td>
                                <td
                                    class="text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(claim.acceptedSen) }}
                                </td>
                                <td
                                    class="text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(claim.receivedSen) }}
                                </td>
                                <td
                                    class="text-right font-medium whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(claim.outstandingSen) }}
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <span
                                        v-if="isPart(claim)"
                                        class="mr-2 inline-flex items-center rounded-full bg-warning-wash px-2 py-0.5 text-xs font-semibold text-warning-strong"
                                        data-testid="split-part-chip"
                                        >Part</span
                                    >
                                    <input
                                        v-model="parts[claim.publicId]"
                                        inputmode="decimal"
                                        placeholder="0.00"
                                        :aria-label="`Amount of this payment for claim ${claim.claimNo}`"
                                        :aria-invalid="
                                            invalidParts.includes(claim)
                                        "
                                        :aria-describedby="
                                            invalidParts.includes(claim)
                                                ? 'split-amount-error'
                                                : undefined
                                        "
                                        class="h-9 w-28 rounded-full border bg-background px-3 text-right text-sm tabular-nums aria-invalid:border-destructive"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p
                    v-if="invalidParts.length > 0"
                    id="split-amount-error"
                    class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    role="alert"
                >
                    Check the amounts for claim
                    {{ invalidParts.map((claim) => claim.claimNo).join(', ') }}:
                    enter RM with up to two decimals, no more than what is still
                    unpaid.
                </p>
                <p
                    v-if="splitRows.length > maxSplits"
                    class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    role="alert"
                >
                    Split one payment across at most {{ maxSplits }} claims.
                </p>
            </template>
            <p
                v-for="message in errorMessages"
                :key="message"
                role="alert"
                class="rounded-xl bg-destructive/10 px-3 py-2 text-sm wrap-anywhere text-destructive"
            >
                {{ message }}
            </p>
            <!-- The running total and Record payment sit right under the amounts being typed. -->
            <div
                v-if="filters.panel !== '' && openClaims.length > 0"
                id="split-summary"
                tabindex="-1"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl p-3 text-sm"
                :class="
                    !amountSen
                        ? 'bg-muted/60'
                        : leftSen === 0
                          ? 'bg-success-wash'
                          : 'bg-warning-wash'
                "
                data-testid="split-summary"
            >
                <p class="min-w-0 tabular-nums">
                    Split {{ myr(splitTotalSen) }} of
                    {{ myr(amountSen ?? 0) }} across
                    {{ splitRows.length }} claim{{
                        splitRows.length === 1 ? '' : 's'
                    }}
                    ·
                    <span
                        class="font-semibold"
                        :class="
                            !amountSen
                                ? 'text-muted-foreground'
                                : leftSen === 0
                                  ? 'text-success'
                                  : 'text-warning-strong'
                        "
                        data-testid="split-left-strip"
                        >{{ splitMessage }}</span
                    >
                </p>
                <Button
                    type="button"
                    class="rounded-full px-[22px] font-semibold"
                    :disabled="!canRecord"
                    @click="record"
                >
                    Record payment
                </Button>
            </div>
        </section>

        <section
            class="min-w-0 space-y-3 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="Recorded Panel payments"
        >
            <div>
                <h2 class="text-base font-semibold">Recorded Panel payments</h2>
                <p class="text-[13px] text-muted-foreground">
                    A payment recorded by mistake cannot be edited. The Finance
                    Officer or the Director reverses it, then the correct
                    payment is recorded again.
                </p>
            </div>
            <p
                v-if="remittances.data.length === 0"
                class="rounded-xl bg-muted/50 p-6 text-center text-sm text-muted-foreground"
            >
                No Panel payment has been recorded at this branch yet.
            </p>
            <ul v-else class="divide-y divide-border/60 rounded-xl bg-muted/40">
                <li
                    v-for="remittance in remittances.data"
                    :key="remittance.publicId"
                    class="space-y-2 p-3 text-sm"
                >
                    <div
                        class="flex flex-wrap items-baseline justify-between gap-2"
                    >
                        <span class="min-w-0 font-medium wrap-anywhere">
                            {{ remittance.panelName }} ·
                            {{ remittance.receivedDate }}
                            <StatusBadge
                                v-if="remittance.reversed"
                                status="reversed"
                                class="ml-1"
                            />
                        </span>
                        <strong
                            class="tabular-nums"
                            :class="{
                                'text-muted-foreground line-through':
                                    remittance.reversed,
                            }"
                            >{{ myr(remittance.amountSen) }}</strong
                        >
                    </div>
                    <p class="text-xs wrap-anywhere text-muted-foreground">
                        Reference: {{ remittance.reference || 'None' }} ·
                        Recorded by {{ remittance.recordedBy }}
                    </p>
                    <ul class="space-y-1 text-xs">
                        <li
                            v-for="split in remittance.splits"
                            :key="split.claimNo"
                            class="flex flex-wrap justify-between gap-2"
                        >
                            <span class="min-w-0 wrap-anywhere">
                                Claim {{ split.claimNo }} ·
                                {{ split.invoiceNumber }} ·
                                {{ split.patientName }}
                            </span>
                            <span
                                class="tabular-nums"
                                :class="{
                                    'text-muted-foreground line-through':
                                        remittance.reversed,
                                }"
                                >{{ myr(split.amountSen) }}</span
                            >
                        </li>
                    </ul>
                </li>
            </ul>
            <CompactPagination
                v-if="remittances.total > 0"
                :current-page="remittances.currentPage"
                :last-page="remittances.lastPage"
                :total="remittances.total"
                @change="turnPage"
            />
        </section>
        <OperationalConfirmDialog
            :open="pendingStatementParts !== null"
            title="Replace the current split?"
            description="Amounts you typed will be cleared."
            :hero="{ label: 'Payment to split', value: myr(amountSen ?? 0) }"
            confirm-label="Replace split"
            @update:open="
                (value) => {
                    if (!value) pendingStatementParts = null;
                }
            "
            @confirm="
                pendingStatementParts &&
                applyStatementParts(pendingStatementParts)
            "
        />
    </main>
</template>
