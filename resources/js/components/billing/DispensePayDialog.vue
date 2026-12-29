<script setup lang="ts">
/**
 * Clinic operation (owner, 20 Dec 2026, from the prototype): "Dispense and pay" in one pop-up on the Billing page.
 * The patient panel on the left; on the right what the patient gets, the totals, one tile per payment method and
 * Take RM. It records nothing itself: Take asks the Billing page to confirm the bill (when still a draft) and record
 * the payment with the existing actions, so every rule stays on the server.
 */
import {
    Banknote,
    CalendarClock,
    Check,
    CreditCard,
    QrCode,
    Wallet,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import type { BillingPage } from '@/types/billing';
import { myr, toSen } from '@/types/billing';

const props = defineProps<{
    open: boolean;
    billing: BillingPage;
    busy: boolean;
    error: string;
}>();
const emit = defineEmits<{
    'update:open': [open: boolean];
    take: [payment: { method: string; reference: string }];
    payLater: [];
}>();

const method = ref('');
const reference = ref('');
const cashReceived = ref('');
watch(
    () => props.open,
    (open) => {
        if (open) {
            const only = props.billing.methods.length === 1;
            method.value = only ? props.billing.methods[0].code : '';
            reference.value = '';
            cashReceived.value = '';
        }
    },
);

const facts = computed(() => props.billing.payFacts ?? null);
const sexLabel = computed(() =>
    facts.value?.sex
        ? (({ female: 'Female', male: 'Male' } as Record<string, string>)[
              facts.value.sex
          ] ?? null)
        : null,
);
const rows = computed(() => {
    const f = facts.value;

    if (!f) {
        return [];
    }

    return [
        { label: 'Queue number', value: f.queueNumber },
        {
            label: 'Coverage',
            value: f.memberReference
                ? `${f.coverage} · ${f.memberReference}`
                : f.coverage,
        },
        // As on the dispensing pop-up: the prototype says "MyKad ending 3390".
        {
            label: 'Identity',
            value: f.identity
                ? `${f.identity.includes('-') ? 'MyKad ending' : 'Ending'} ${f.identity.slice(-4)}`
                : null,
        },
        { label: 'Phone', value: f.phone },
        { label: 'Doctor', value: f.doctor },
        { label: 'Diagnosis', value: f.diagnosis },
        { label: 'Visit reason', value: f.visitReason },
        { label: "Doctor's note", value: f.doctorNote },
    ].filter((row) => row.value);
});

const state = computed(() => props.billing.invoice?.state ?? null);
const dueSen = computed(() => state.value?.due_now ?? 0);
const dueText = computed(() => (dueSen.value / 100).toFixed(2));
const tiles = computed(() => [
    ...props.billing.methods.filter((m) => m.cash),
    ...props.billing.methods.filter((m) => !m.cash),
]);
const chosen = computed(
    () => props.billing.methods.find((m) => m.code === method.value) ?? null,
);
const iconFor = (m: { cash: boolean; name: string; code: string }) => {
    const words = `${m.name} ${m.code}`.toLowerCase();

    if (m.cash) {
        return Banknote;
    }

    if (/card|debit|credit|visa|master/.test(words)) {
        return CreditCard;
    }

    if (/qr|duitnow/.test(words)) {
        return QrCode;
    }

    return Wallet;
};
// Change is worked out on screen only; the receipt records the amount due.
const changeSen = computed(() => {
    const received = toSen(cashReceived.value);

    return received === null ? null : Number(received) - dueSen.value;
});
const canTake = computed(
    () =>
        !props.busy &&
        chosen.value !== null &&
        dueSen.value > 0 &&
        (!chosen.value.cash ||
            cashReceived.value === '' ||
            (changeSen.value !== null && changeSen.value >= 0)),
);
const quickCash = computed(() =>
    [dueText.value, '50.00', '100.00'].filter(
        (v, i) => i === 0 || Number(v) > dueSen.value / 100,
    ),
);
// Page 11 rebuild (owner, 22 Dec 2026): the prototype's who-pays chips, the Panel share note and "The patient pays for".
const panelName = computed(() => props.billing.visit.coverage);
const patientLines = computed(() =>
    (props.billing.invoice?.lines ?? []).filter(
        (line) => line.payer === 'patient',
    ),
);
const overLimitSen = computed(
    () => props.billing.payerSplit?.overLimitSen ?? 0,
);
const take = () => {
    if (canTake.value) {
        emit('take', { method: method.value, reference: reference.value });
    }
};
</script>

<template>
    <Dialog :open="open" @update:open="!busy && emit('update:open', $event)">
        <DialogContent
            class="confirm-card form-card sm:max-w-[1080px]"
            :show-close-button="!busy"
            data-testid="dispense-pay-dialog"
            @escape-key-down="busy && $event.preventDefault()"
            @interact-outside="busy && $event.preventDefault()"
        >
            <DialogTitle>
                Dispense and pay<template v-if="facts?.queueNumber">
                    · {{ facts.queueNumber }}</template
                >
                · {{ billing.patient.name }}
            </DialogTitle>
            <ConfirmHero
                label="Patient pays"
                :value="myr(state?.due_now ?? 0)"
                :detail="
                    [
                        billing.patient.name,
                        billing.visit.visitNumber,
                        billing.invoice?.number,
                    ]
                        .filter(Boolean)
                        .join(' · ')
                "
            />
            <div class="form-panel">
                <DialogDescription>
                    {{ billing.patient.patientNumber
                    }}<template v-if="facts?.ageYears != null">
                        · {{ facts.ageYears }}</template
                    ><template v-if="sexLabel">{{
                        '\u00a0' + sexLabel[0]
                    }}</template
                    ><template v-if="facts?.visitReason">
                        · {{ facts.visitReason }}</template
                    >
                </DialogDescription>
                <div
                    class="grid gap-4"
                    :class="
                        facts
                            ? 'lg:grid-cols-[minmax(0,240px)_minmax(0,1fr)]'
                            : ''
                    "
                >
                    <aside
                        v-if="facts"
                        class="flex flex-col gap-3 self-start rounded-2xl bg-muted/70 p-4 dark:bg-white/5"
                        aria-label="Patient"
                        data-testid="dispense-pay-patient"
                    >
                        <div>
                            <h2 class="text-[17px] font-bold break-words">
                                {{ billing.patient.name }}
                            </h2>
                            <p class="text-muted-foreground">
                                {{ billing.patient.patientNumber
                                }}<template v-if="facts.ageYears != null">
                                    · {{ facts.ageYears }} years</template
                                ><template v-if="sexLabel">
                                    · {{ sexLabel }}</template
                                >
                            </p>
                        </div>
                        <p
                            class="rounded-[10px] px-2.5 py-2 font-bold"
                            :class="
                                facts.allergies.length
                                    ? 'bg-destructive/10 text-destructive'
                                    : 'bg-success-wash text-success'
                            "
                        >
                            Allergies:
                            {{
                                facts.allergies.length
                                    ? facts.allergies.join(', ')
                                    : 'None known'
                            }}
                        </p>
                        <dl class="flex flex-col gap-2.5">
                            <div v-for="row in rows" :key="row.label">
                                <dt class="text-xs text-muted-foreground">
                                    {{ row.label }}
                                </dt>
                                <dd
                                    class="font-semibold break-words whitespace-pre-line"
                                >
                                    {{ row.value }}
                                </dd>
                            </div>
                        </dl>
                    </aside>
                    <div class="flex min-w-0 flex-col gap-3">
                        <ol
                            class="flex items-center gap-2 text-[13px] font-semibold"
                        >
                            <li
                                class="inline-flex items-center gap-1 rounded-full bg-success-wash px-2.5 py-1 text-success"
                            >
                                <Check class="size-3.5" aria-hidden="true" />1
                                Dispensed
                            </li>
                            <li
                                aria-hidden="true"
                                class="text-muted-foreground"
                            >
                                —
                            </li>
                            <li
                                class="rounded-full bg-primary/10 px-2.5 py-1 text-primary"
                                aria-current="step"
                            >
                                2 Pay
                            </li>
                        </ol>
                        <section
                            v-if="billing.invoice"
                            class="rounded-2xl border p-3"
                            data-testid="dispense-pay-items"
                        >
                            <h3 class="mb-1 text-xs text-muted-foreground">
                                What the patient gets · check before you take
                                payment
                            </h3>
                            <ul class="divide-y">
                                <li
                                    v-for="(line, i) in billing.invoice.lines"
                                    :key="i"
                                    class="grid grid-cols-[minmax(0,1fr)_auto_auto_6rem] items-center gap-3 py-2"
                                >
                                    <span class="font-semibold break-words">{{
                                        line.name
                                    }}</span>
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                        >{{ Number(line.quantity) }}
                                        {{
                                            line.type === 'medicine'
                                                ? line.unit
                                                : ''
                                        }}</span
                                    >
                                    <span
                                        v-if="line.payer"
                                        class="rounded-full px-2 py-0.5 text-xs font-bold"
                                        :class="
                                            line.payer === 'panel'
                                                ? 'bg-[#e8f0fe] text-[#006ae0] dark:bg-primary/15 dark:text-primary'
                                                : 'bg-[#fff4dc] text-[#7a4f00] dark:bg-amber-950/40 dark:text-amber-200'
                                        "
                                        data-testid="dispense-pay-payer"
                                        >{{
                                            line.payer === 'panel'
                                                ? panelName
                                                : 'Patient'
                                        }}</span
                                    >
                                    <span v-else aria-hidden="true"></span>
                                    <span
                                        class="text-right font-semibold tabular-nums"
                                        >{{ myr(line.totalSen) }}</span
                                    >
                                </li>
                            </ul>
                        </section>
                        <dl v-if="state" class="grid grid-cols-3 gap-2">
                            <div
                                v-for="box in [
                                    { label: 'Bill total', sen: state.total },
                                    { label: 'Panel covers', sen: state.panel },
                                    {
                                        label: 'Patient pays',
                                        sen: state.due_now,
                                    },
                                ]"
                                :key="box.label"
                                class="flex flex-col rounded-xl bg-muted/70 p-3 dark:bg-white/5"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    {{ box.label }}
                                </dt>
                                <dd
                                    class="text-xl font-bold whitespace-nowrap tabular-nums"
                                >
                                    {{ myr(box.sen) }}
                                </dd>
                            </div>
                        </dl>
                        <p
                            v-if="billing.panel"
                            class="rounded-[10px] bg-[#fff4dc] px-2.5 py-2 text-[#7a4f00] dark:bg-amber-950/40 dark:text-amber-200"
                            data-testid="dispense-pay-panel-share"
                        >
                            The {{ billing.panel.panelName ?? panelName }} share
                            of
                            {{ myr(billing.panel.amountSen) }}
                            {{
                                billing.panel.status === 'approved'
                                    ? 'is approved. The claim starts from it.'
                                    : 'is waiting for approval on the Billing page, by someone within their approval limit. The claim starts from it.'
                            }}
                        </p>
                        <section
                            v-if="patientLines.length || overLimitSen > 0"
                            class="rounded-[10px] bg-[#fff4dc] px-2.5 py-2 text-[#7a4f00] dark:bg-amber-950/40 dark:text-amber-200"
                            data-testid="dispense-pay-patient-pays"
                        >
                            <h3 class="font-bold">The patient pays for</h3>
                            <p
                                v-for="(line, i) in patientLines"
                                :key="i"
                                class="flex justify-between gap-3 text-foreground"
                            >
                                <span>{{ line.name }}</span
                                ><b class="tabular-nums">{{
                                    myr(line.totalSen)
                                }}</b>
                            </p>
                            <p
                                v-if="overLimitSen > 0"
                                class="flex justify-between gap-3 text-foreground"
                            >
                                <span
                                    >Above the {{ panelName }} limit<template
                                        v-if="
                                            billing.payerSplit?.limitSen != null
                                        "
                                    >
                                        of
                                        {{
                                            myr(billing.payerSplit.limitSen)
                                        }}</template
                                    >
                                    a visit</span
                                ><b class="tabular-nums">{{
                                    myr(overLimitSen)
                                }}</b>
                            </p>
                            <p class="mt-1 text-xs">
                                Worked out from each line (Panel list and
                                limit). Switch a line on the dispensing page if
                                needed.
                            </p>
                        </section>
                        <h3 id="dispense-pay-how" class="font-semibold">
                            How does the patient pay?
                        </h3>
                        <div
                            role="radiogroup"
                            aria-labelledby="dispense-pay-how"
                            class="grid grid-cols-[repeat(auto-fit,minmax(110px,1fr))] gap-2"
                            data-testid="dispense-pay-tiles"
                        >
                            <button
                                v-for="m in tiles"
                                :key="m.code"
                                type="button"
                                role="radio"
                                :aria-checked="method === m.code"
                                class="kp-option flex min-h-[76px] flex-col items-center justify-center gap-1.5 px-2 py-2.5 text-center font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="method === m.code ? 'text-primary' : ''"
                                :disabled="busy"
                                @click="method = m.code"
                            >
                                <component
                                    :is="iconFor(m)"
                                    class="size-5"
                                    aria-hidden="true"
                                />
                                <span class="line-clamp-2">{{ m.name }}</span>
                            </button>
                            <button
                                v-if="billing.can.deferPropose"
                                type="button"
                                class="kp-option flex min-h-[76px] flex-col items-center justify-center gap-1.5 px-2 py-2.5 text-center font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :disabled="busy"
                                @click="emit('payLater')"
                            >
                                <CalendarClock
                                    class="size-5"
                                    aria-hidden="true"
                                />
                                Pay later
                            </button>
                        </div>
                        <div
                            v-if="chosen"
                            class="rounded-2xl bg-muted/70 p-3 dark:bg-white/5"
                            data-testid="dispense-pay-detail"
                        >
                            <template v-if="chosen.cash">
                                <div class="flex flex-wrap items-end gap-4">
                                    <label
                                        class="flex min-w-[12rem] flex-1 flex-col gap-1"
                                    >
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >Cash received (RM)</span
                                        >
                                        <input
                                            v-model="cashReceived"
                                            inputmode="decimal"
                                            class="!h-10 !rounded-[10px] !border-[1px] border-0 border-solid !border-[#c7c7cc] !bg-white px-3 text-[15px] tabular-nums dark:!border-white/20 dark:!bg-card"
                                            :disabled="busy"
                                        />
                                    </label>
                                    <div class="text-right">
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            Change
                                        </p>
                                        <p
                                            class="text-2xl font-bold tabular-nums"
                                            :class="
                                                changeSen !== null &&
                                                changeSen < 0
                                                    ? 'text-destructive'
                                                    : ''
                                            "
                                            data-testid="dispense-pay-change"
                                        >
                                            {{
                                                changeSen === null
                                                    ? '·'
                                                    : changeSen < 0
                                                      ? `Short ${myr(-changeSen)}`
                                                      : myr(changeSen)
                                            }}
                                        </p>
                                    </div>
                                </div>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <button
                                        v-for="(v, i) in quickCash"
                                        :key="v"
                                        type="button"
                                        class="rounded-full border bg-card px-3 py-1 font-medium hover:bg-muted"
                                        @click="cashReceived = v"
                                    >
                                        {{
                                            i === 0
                                                ? 'Exact'
                                                : `RM ${Number(v)}`
                                        }}
                                    </button>
                                </div>
                            </template>
                            <label v-else class="flex flex-col gap-1">
                                <span class="text-xs text-muted-foreground"
                                    >Transaction reference (no card
                                    details)</span
                                >
                                <input
                                    v-model="reference"
                                    class="!h-10 !rounded-[10px] !border-[1px] border-0 border-solid !border-[#c7c7cc] !bg-white px-3 dark:!border-white/20 dark:!bg-card"
                                    maxlength="100"
                                    :disabled="busy"
                                />
                            </label>
                        </div>
                        <p v-if="error" role="alert" class="text-destructive">
                            {{ error }}
                        </p>
                    </div>
                </div>
            </div>
            <div class="confirm-actions">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="busy"
                    @click="emit('update:open', false)"
                    >Cancel</Button
                >
                <Button
                    type="button"
                    :disabled="!canTake"
                    data-testid="dispense-pay-take"
                    @click="take"
                    >Take RM {{ dueText }}</Button
                >
            </div>
        </DialogContent>
    </Dialog>
</template>
