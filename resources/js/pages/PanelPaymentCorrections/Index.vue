<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { Textarea } from '@/components/ui/textarea';
import { openRow } from '@/composables/useRowLink';
import { myr } from '@/types/billing';

type RecordedPayment = {
    kind: 'payment' | 'remittance';
    publicId: string;
    panelName: string;
    amountSen: number;
    receivedDate: string;
    reference: string | null;
    recordedBy: string;
    recordedByMe: boolean;
    claims: {
        claimNo: string;
        showUrl: string;
        invoiceNumber: string;
        patientName: string;
        amountSen: number;
    }[];
    reversal: {
        reason: string;
        note: string;
        reversedBy: string;
        reversedDate: string;
    } | null;
};

const props = defineProps<{
    branch: { id: number; name: string };
    reasons: { code: string; label: string }[];
    payments: {
        data: RecordedPayment[];
        total: number;
        currentPage: number;
        lastPage: number;
    };
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
// Every message in the error bag, so a refused request is never silent.
const errorMessages = computed(() => [
    ...new Set(
        Object.values(errors.value).filter((message): message is string =>
            Boolean(message),
        ),
    ),
]);

const keyOf = (payment: RecordedPayment) =>
    `${payment.kind}-${payment.publicId}`;
const kindLabel = (payment: RecordedPayment) =>
    payment.kind === 'remittance'
        ? 'Split Panel payment'
        : 'Payment on one claim';

// Page review 113, layout B (owner, 8 Dec 2026): the list on the left, the chosen payment and its reverse form
// on the right. The choice stays when the list reloads (a reversal, a refusal) while the payment is still listed.
const selectedKey = ref<string | null>(
    props.payments.data[0] ? keyOf(props.payments.data[0]) : null,
);
const selected = computed(
    () =>
        props.payments.data.find(
            (payment) => keyOf(payment) === selectedKey.value,
        ) ?? null,
);
watch(
    () => props.payments.data,
    (payments) => {
        if (!payments.some((payment) => keyOf(payment) === selectedKey.value)) {
            selectedKey.value = payments[0] ? keyOf(payments[0]) : null;
        }
    },
);

// Pressing Reverse asks once more; the confirmed press makes the same server call as before.
const confirming = ref<RecordedPayment | null>(null);
const form = reactive({
    reason: '',
    note: '',
    confirmed: false,
    busy: false,
    key: crypto.randomUUID(),
});

const focusOn = (id: string) =>
    nextTick(() => document.getElementById(id)?.focus());

// A new choice starts a clean form with a new idempotency key; a retry after a refusal keeps the key.
const resetForm = () => {
    form.reason = '';
    form.note = '';
    form.confirmed = false;
    form.key = crypto.randomUUID();
};
const choose = (payment: RecordedPayment) => {
    if (keyOf(payment) !== selectedKey.value) {
        selectedKey.value = keyOf(payment);
        resetForm();
    }

    // Below lg the detail sits under the list, so bring it into view.
    if (window.matchMedia('(max-width: 1023px)').matches) {
        nextTick(() =>
            document
                .getElementById('reverse-detail')
                ?.scrollIntoView({ block: 'start' }),
        );
    }
};

const canSubmit = computed(
    () =>
        !form.busy &&
        form.reason !== '' &&
        form.note.trim() !== '' &&
        form.confirmed,
);

const confirmReverse = () => {
    const payment = confirming.value;
    confirming.value = null;

    if (payment) {
        reverse(payment);
    }
};
const reverse = (payment: RecordedPayment) => {
    if (!canSubmit.value) {
        return;
    }

    form.busy = true;
    router.post(
        '/panel-payment-corrections',
        {
            expected_branch_id: props.branch.id,
            idempotency_key: form.key,
            kind: payment.kind,
            target: payment.publicId,
            reason_code: form.reason,
            note: form.note,
            recording_error_only: form.confirmed,
            page: props.payments.currentPage,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                resetForm();
            },
            onError: () => {
                focusOn(`reverse-reason-${payment.publicId}`);
            },
            onFinish: () => {
                form.busy = false;
            },
        },
    );
};

const turnPage = (value: number) =>
    router.get('/panel-payment-corrections', value > 1 ? { page: value } : {}, {
        preserveScroll: true,
        replace: true,
    });
</script>

<template>
    <Head title="Reverse a Panel payment" />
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
        <PanelHubTabs hub="claims" current="reverse" />

        <section
            class="rounded-2xl bg-primary/10 px-4 py-3 text-sm"
            aria-label="About reversing a Panel payment"
            data-testid="reverse-info"
        >
            <p>
                Reverse a Panel payment recorded by mistake. Not a refund:
                nothing is paid back to the Panel and nothing is deleted. You
                cannot reverse a payment you recorded.
            </p>
            <details class="mt-1 text-muted-foreground">
                <summary class="cursor-pointer font-medium text-primary">
                    How this works
                </summary>
                <p class="mt-1">
                    The payment stays listed as reversed and no longer counts as
                    received. A payment split across several claims is reversed
                    as a whole. Record the correct payment again on the Panel
                    payments page or the claim page.
                </p>
            </details>
        </section>
        <p
            v-for="message in errorMessages"
            :key="message"
            class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
            role="alert"
        >
            {{ message }}
        </p>

        <EmptyState
            v-if="payments.data.length === 0"
            title="No Panel payments recorded yet"
            description="Payments recorded on the Panel payments page or a claim page appear here."
        />
        <div
            v-else
            class="grid items-start gap-4 lg:grid-cols-[22rem_minmax(0,1fr)]"
        >
            <section
                class="min-w-0 space-y-3 rounded-2xl bg-card p-3 shadow-card dark:ring-1 dark:ring-white/5"
                aria-labelledby="recorded-payments-heading"
            >
                <div class="flex flex-wrap items-baseline gap-x-2 px-1">
                    <h2
                        id="recorded-payments-heading"
                        class="text-base font-semibold"
                    >
                        Recorded payments
                    </h2>
                    <p class="text-[13px] text-muted-foreground tabular-nums">
                        newest first · {{ payments.total }}
                        {{ payments.total === 1 ? 'payment' : 'payments' }}
                    </p>
                </div>
                <ul class="grid gap-1" aria-label="Recorded Panel payments">
                    <li v-for="payment in payments.data" :key="keyOf(payment)">
                        <button
                            type="button"
                            class="grid w-full gap-1 rounded-xl px-3 py-2.5 text-left text-sm transition-colors hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-[current=true]:bg-primary/10"
                            :aria-current="
                                keyOf(payment) === selectedKey
                                    ? 'true'
                                    : undefined
                            "
                            @click="choose(payment)"
                        >
                            <span
                                class="flex items-baseline justify-between gap-2"
                            >
                                <span class="min-w-0 font-medium wrap-anywhere">
                                    {{ payment.panelName }}
                                </span>
                                <span
                                    class="font-semibold whitespace-nowrap tabular-nums"
                                    :class="{
                                        'text-muted-foreground line-through':
                                            payment.reversal,
                                    }"
                                    >{{ myr(payment.amountSen) }}</span
                                >
                            </span>
                            <span
                                class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
                            >
                                {{ payment.receivedDate }} ·
                                {{ kindLabel(payment) }}
                                <StatusBadge
                                    v-if="payment.reversal"
                                    status="reversed"
                                />
                                <span
                                    v-else
                                    class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold"
                                    :class="
                                        payment.recordedByMe
                                            ? 'bg-warning-wash text-warning-strong'
                                            : 'bg-success-wash text-success'
                                    "
                                    >{{
                                        payment.recordedByMe
                                            ? 'You recorded it'
                                            : 'Can reverse'
                                    }}</span
                                >
                            </span>
                        </button>
                    </li>
                </ul>
                <CompactPagination
                    v-if="payments.total > 0"
                    :current-page="payments.currentPage"
                    :last-page="payments.lastPage"
                    :total="payments.total"
                    @change="turnPage"
                />
            </section>

            <section
                v-if="selected"
                id="reverse-detail"
                class="min-w-0 scroll-mt-4 space-y-4 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                aria-label="Chosen Panel payment"
                data-testid="reverse-detail"
            >
                <div class="space-y-1">
                    <div
                        class="flex flex-wrap items-baseline justify-between gap-2"
                    >
                        <h2
                            class="min-w-0 text-[17px] font-semibold tracking-[-0.01em] wrap-anywhere"
                        >
                            {{ selected.panelName }}
                        </h2>
                        <strong
                            class="text-[17px] tabular-nums"
                            :class="{
                                'text-muted-foreground line-through':
                                    selected.reversal,
                            }"
                            >{{ myr(selected.amountSen) }}</strong
                        >
                    </div>
                    <p class="text-[13px] wrap-anywhere text-muted-foreground">
                        Received {{ selected.receivedDate }} ·
                        {{ kindLabel(selected) }} · Reference:
                        {{ selected.reference || 'None' }} · Recorded by
                        {{ selected.recordedBy }}
                    </p>
                </div>

                <ul
                    class="divide-y divide-border/60 rounded-xl bg-muted/40 text-sm"
                    aria-label="Claims this payment counts on"
                >
                    <li
                        v-for="claim in selected.claims"
                        :key="claim.claimNo"
                        class="flex cursor-pointer flex-wrap items-center justify-between gap-x-3 gap-y-1 px-3 py-1 hover:bg-muted/40"
                        @click="openRow($event, claim.showUrl)"
                    >
                        <span class="min-w-0 wrap-anywhere">
                            Claim {{ claim.claimNo }} ·
                            <span class="font-mono text-xs">{{
                                claim.invoiceNumber
                            }}</span>
                            · {{ claim.patientName }}
                        </span>
                        <span class="ml-auto flex items-center gap-3">
                            <span
                                class="tabular-nums"
                                :class="{
                                    'text-muted-foreground line-through':
                                        selected.reversal,
                                }"
                                >{{ myr(claim.amountSen) }}</span
                            >
                            <Link
                                :href="claim.showUrl"
                                class="inline-flex min-h-11 items-center text-[13px] font-medium text-primary hover:underline"
                                :aria-label="`Open claim ${claim.claimNo}`"
                                >Open claim</Link
                            >
                        </span>
                    </li>
                </ul>

                <p
                    v-if="selected.reversal"
                    class="rounded-xl bg-muted p-3 text-sm wrap-anywhere"
                    data-testid="reversal-details"
                >
                    Reversed on {{ selected.reversal.reversedDate }} by
                    {{ selected.reversal.reversedBy }} ·
                    {{ selected.reversal.reason }}:
                    {{ selected.reversal.note }}
                </p>
                <p
                    v-else-if="selected.recordedByMe"
                    class="rounded-xl bg-warning-wash p-3 text-sm text-warning-strong"
                >
                    You recorded this payment, so someone else must reverse it.
                </p>
                <form
                    v-else
                    class="grid gap-3 rounded-xl bg-destructive/5 p-3 dark:bg-destructive/10"
                    aria-label="Reverse this payment"
                    @submit.prevent="confirming = canSubmit ? selected : null"
                >
                    <h3 class="text-sm font-semibold">Reverse this payment</h3>
                    <div class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span :id="`reverse-reason-label-${selected.publicId}`"
                            >Reason *</span
                        >
                        <OperationalSelect
                            :id="`reverse-reason-${selected.publicId}`"
                            v-model="form.reason"
                            :options="
                                reasons.map((reason) => ({
                                    value: reason.code,
                                    label: reason.label,
                                }))
                            "
                            label="Reason"
                            :labelledby="`reverse-reason-label-${selected.publicId}`"
                            placeholder="Choose a reason"
                            trigger-class="h-9 w-full min-w-0 bg-card sm:max-w-sm"
                            :invalid="Boolean(errors.reason_code)"
                            :describedby="
                                errors.reason_code
                                    ? `reverse-reason-error-${selected.publicId}`
                                    : undefined
                            "
                        />
                        <span
                            v-if="errors.reason_code"
                            :id="`reverse-reason-error-${selected.publicId}`"
                            class="font-normal text-destructive"
                            >{{ errors.reason_code }}</span
                        >
                    </div>
                    <label class="grid min-w-0 gap-1 text-[13px] font-medium">
                        <span>What was wrong *</span>
                        <Textarea
                            v-model="form.note"
                            maxlength="200"
                            rows="2"
                            class="min-h-16"
                            :aria-invalid="errors.note ? 'true' : undefined"
                            :aria-describedby="`reverse-note-hint-${selected.publicId}`"
                        />
                        <span
                            :id="`reverse-note-hint-${selected.publicId}`"
                            class="text-xs font-normal"
                            :class="
                                errors.note
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                            >{{
                                errors.note ||
                                `Required, up to 200 characters (${form.note.length}/200). Do not type patient or clinical details: this note is stored as plain text.`
                            }}</span
                        >
                    </label>
                    <label class="flex items-start gap-2 text-[13px]">
                        <input
                            v-model="form.confirmed"
                            type="checkbox"
                            class="mt-0.5 size-4"
                        />
                        <span>
                            This corrects a recording mistake. It is not a
                            refund.
                            <template v-if="selected.kind === 'remittance'">
                                This payment no longer counts on any of its
                                {{ selected.claims.length }}
                                {{
                                    selected.claims.length === 1
                                        ? 'claim'
                                        : 'claims'
                                }}.
                            </template>
                            <template v-else>
                                This payment no longer counts on the claim.
                            </template>
                        </span>
                    </label>
                    <p
                        v-if="errors.reversal"
                        class="text-[13px] text-destructive"
                        role="alert"
                    >
                        {{ errors.reversal }}
                    </p>
                    <p
                        v-else-if="!canSubmit && !form.busy"
                        class="text-[13px] text-muted-foreground"
                    >
                        Choose a reason, write what was wrong and tick the box
                        to continue.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            variant="destructive"
                            class="rounded-full px-[22px] font-semibold max-sm:min-h-11"
                            :disabled="!canSubmit"
                        >
                            {{
                                form.busy
                                    ? 'Reversing…'
                                    : `Reverse ${myr(selected.amountSen)}`
                            }}
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            class="max-sm:min-h-11"
                            :disabled="form.busy"
                            @click="resetForm"
                        >
                            Clear
                        </Button>
                    </div>
                </form>
            </section>
        </div>
    </main>
    <OperationalConfirmDialog
        :open="confirming !== null"
        title="Reverse this payment?"
        description="Nothing is paid back to the Panel. The payment stays listed as reversed and no longer counts as received. A payment split across several claims is reversed as a whole."
        :hero="{
            label: 'Panel payment',
            value: confirming ? myr(confirming.amountSen) : '',
            detail: confirming?.panelName,
        }"
        destructive
        confirm-label="Reverse payment"
        @update:open="(value: boolean) => !value && (confirming = null)"
        @confirm="confirmReverse"
    />
</template>
