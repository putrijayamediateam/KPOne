<script setup lang="ts">
/**
 * Billing and Panel build, page 3 (owner OK 22 Dec 2026, from the prototype): "Take RM X" on Bills to collect opens the
 * same kind of payment pop-up as the Registration board (method tiles, cash change), without the Dispensed step or Pay
 * later. It records the payment with the existing billing.payment action, so every rule stays on the server.
 */
import { router, usePage } from '@inertiajs/vue3';
import {
    Banknote,
    CircleCheckBig,
    CreditCard,
    QrCode,
    Wallet,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import IssuePrintButton from '@/components/billing/IssuePrintButton.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { myr, toSen } from '@/types/billing';

type Method = {
    code: string;
    name: string;
    requiresReference: boolean;
    cash: boolean;
};
export type CollectBill = {
    patientName: string;
    patientNumber: string;
    visitNumber: string;
    invoiceNumber: string;
    invoicePublicId: string;
    lockVersion: number;
    totalSen: number;
    paidSen: number;
    owedSen: number;
    doctor: string | null;
    dueDate: string;
};

const props = defineProps<{
    open: boolean;
    bill: CollectBill | null;
    methods: Method[];
    branchId: number;
}>();
const emit = defineEmits<{ 'update:open': [open: boolean] }>();

// Page 3 (owner, 24 Dec 2026): the patient panel and bill lines of the Billing page's pay pop-up (same server
// services, so identity and phone stay masked and allergies show only to the dispensing roles), then "Payment received".
type Facts = {
    ageYears: number | null;
    sex: string | null;
    coverage: string;
    memberReference: string | null;
    identity: string | null;
    phone: string | null;
    allergies: string[];
};
type Line = {
    type: string;
    name: string;
    unit: string | null;
    quantity: string | number;
    totalSen: number;
};
type Receipt = {
    number: string;
    amountSen: number;
    method: string;
    receivedAt: string;
    printUrl: string | null;
};
const facts = ref<Facts | null>(null);
const lines = ref<Line[]>([]);
const receipt = ref<Receipt | null>(null);
const paid = ref(false);
const load = async () => {
    if (!props.bill) {
        return null;
    }

    const response = await fetch(
        `/pay-later-collections/${encodeURIComponent(props.bill.visitNumber)}/take`,
        {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        },
    );

    return response.ok
        ? ((await response.json()) as {
              facts: Facts | null;
              lines: Line[];
              receipt: Receipt | null;
          })
        : null;
};
const sexLabel = computed(
    () => ({ female: 'Female', male: 'Male' })[facts.value?.sex ?? ''] ?? null,
);

const method = ref('');
const reference = ref('');
const cashReceived = ref('');
const busy = ref(false);
const error = ref('');
let idempotencyKey = '';
watch(
    () => props.open,
    (open) => {
        if (open) {
            method.value =
                props.methods.length === 1 ? props.methods[0].code : '';
            reference.value = '';
            cashReceived.value = '';
            error.value = '';
            idempotencyKey = crypto.randomUUID();
            paid.value = false;
            receipt.value = null;
            facts.value = null;
            lines.value = [];
            load().then((data) => {
                facts.value = data?.facts ?? null;
                lines.value = data?.lines ?? [];
            });
        }
    },
);

const page = usePage();
const owed = computed(() => props.bill?.owedSen ?? 0);
const tiles = computed(() => [
    ...props.methods.filter((m) => m.cash),
    ...props.methods.filter((m) => !m.cash),
]);
const chosen = computed(
    () => props.methods.find((m) => m.code === method.value) ?? null,
);
const iconFor = (m: Method) => {
    const words = `${m.name} ${m.code}`.toLowerCase();

    if (m.cash) {
        return Banknote;
    }

    if (/card|debit|credit|visa|master/.test(words)) {
        return CreditCard;
    }

    return /qr|duitnow/.test(words) ? QrCode : Wallet;
};
// Change is worked out on screen only; the receipt records the amount owed.
const changeSen = computed(() => {
    const received = toSen(cashReceived.value);

    return received === null ? null : Number(received) - owed.value;
});
const quickCash = computed(() =>
    [(owed.value / 100).toFixed(2), '50.00', '100.00'].filter(
        (v, i) => i === 0 || Number(v) > owed.value / 100,
    ),
);
const canTake = computed(
    () =>
        !busy.value &&
        chosen.value !== null &&
        owed.value > 0 &&
        (!chosen.value.requiresReference || reference.value.trim() !== '') &&
        (!chosen.value.cash ||
            cashReceived.value === '' ||
            (changeSen.value !== null && changeSen.value >= 0)),
);
const take = () => {
    if (!canTake.value || !props.bill) {
        return;
    }

    busy.value = true;
    error.value = '';
    router.post(
        `/visits/${encodeURIComponent(props.bill.visitNumber)}/billing/${props.bill.invoicePublicId}/payments`,
        {
            expected_branch_id:
                page.props.branchContext?.active?.id ?? props.branchId,
            lock_version: props.bill.lockVersion,
            amount_sen: owed.value,
            method: method.value,
            reference: reference.value.trim() || null,
            idempotency_key: idempotencyKey,
            return_to: 'bills',
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                error.value =
                    Object.values(errors)[0] ??
                    'The payment could not be recorded.';
            },
            onSuccess: () => {
                paid.value = true;
                load().then((data) => (receipt.value = data?.receipt ?? null));
            },
            onFinish: () => (busy.value = false),
        },
    );
};
</script>

<template>
    <Dialog :open="open" @update:open="!busy && emit('update:open', $event)">
        <DialogContent
            v-if="bill"
            class="confirm-card form-card sm:max-w-[1000px]"
            :show-close-button="!busy"
            data-testid="collect-pay-dialog"
            @escape-key-down="busy && $event.preventDefault()"
            @interact-outside="busy && $event.preventDefault()"
        >
            <DialogTitle>
                {{ paid ? 'Payment received' : 'Take payment' }} ·
                {{ bill.invoiceNumber }} ·
                {{ bill.patientName }}
            </DialogTitle>
            <ConfirmHero
                :label="paid ? 'Paid' : 'Still owed'"
                :value="myr(paid ? (receipt?.amountSen ?? owed) : owed)"
                :detail="`${bill.patientName} · ${bill.visitNumber} · ${bill.invoiceNumber}`"
            />
            <div class="form-panel">
                <DialogDescription class="sr-only"
                    >{{ bill.patientNumber }} ·
                    {{ bill.visitNumber }}</DialogDescription
                >
                <div
                    class="grid gap-4 lg:grid-cols-[minmax(0,240px)_minmax(0,1fr)]"
                >
                    <aside
                        class="flex flex-col gap-3 self-start rounded-2xl bg-muted/70 p-4 dark:bg-white/5"
                        aria-label="Patient"
                    >
                        <div>
                            <h2 class="text-[17px] font-bold break-words">
                                {{ bill.patientName }}
                            </h2>
                            <p class="text-muted-foreground">
                                {{ bill.patientNumber
                                }}<template v-if="facts?.ageYears != null">
                                    · {{ facts.ageYears }} years</template
                                ><template v-if="sexLabel">
                                    · {{ sexLabel }}</template
                                >
                            </p>
                        </div>
                        <p
                            v-if="facts"
                            class="rounded-[10px] px-2.5 py-2 font-bold"
                            :class="
                                facts.allergies.length
                                    ? 'bg-destructive/10 text-destructive'
                                    : 'bg-success-wash text-success'
                            "
                            data-testid="collect-pay-allergies"
                        >
                            Allergies:
                            {{
                                facts.allergies.length
                                    ? facts.allergies.join(', ')
                                    : 'None known'
                            }}
                        </p>
                        <dl class="flex flex-col gap-2.5">
                            <div v-if="facts">
                                <dt class="text-xs text-muted-foreground">
                                    Coverage
                                </dt>
                                <dd class="font-semibold">
                                    {{
                                        facts.memberReference
                                            ? `${facts.coverage} · ${facts.memberReference}`
                                            : facts.coverage
                                    }}
                                </dd>
                            </div>
                            <div v-if="facts?.identity">
                                <dt class="text-xs text-muted-foreground">
                                    Identity
                                </dt>
                                <dd class="font-semibold">
                                    {{ facts.identity }}
                                </dd>
                            </div>
                            <div v-if="facts?.phone">
                                <dt class="text-xs text-muted-foreground">
                                    Phone
                                </dt>
                                <dd class="font-semibold">{{ facts.phone }}</dd>
                            </div>
                            <div v-if="bill.doctor">
                                <dt class="text-xs text-muted-foreground">
                                    Doctor
                                </dt>
                                <dd class="font-semibold">{{ bill.doctor }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Visit
                                </dt>
                                <dd class="font-semibold">
                                    {{ bill.visitNumber }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Due date
                                </dt>
                                <dd class="font-semibold">
                                    {{ bill.dueDate }}
                                </dd>
                            </div>
                        </dl>
                    </aside>
                    <div
                        v-if="paid"
                        class="flex min-w-0 flex-col gap-3"
                        data-testid="collect-pay-received"
                    >
                        <div
                            class="flex items-center gap-3 rounded-2xl bg-success-wash px-4 py-3 text-success"
                        >
                            <CircleCheckBig class="size-6" aria-hidden="true" />
                            <div>
                                <p class="text-lg font-bold tabular-nums">
                                    Paid {{ myr(receipt?.amountSen ?? owed) }}
                                </p>
                                <p class="text-[13px]">
                                    by {{ receipt?.method ?? chosen?.name }} ·
                                    Nothing is due now.
                                </p>
                            </div>
                        </div>
                        <dl
                            v-if="receipt"
                            class="grid grid-cols-2 gap-2 rounded-2xl bg-muted/70 p-3 sm:grid-cols-4 dark:bg-white/5"
                        >
                            <div
                                v-for="item in [
                                    { label: 'Receipt', value: receipt.number },
                                    {
                                        label: 'Amount',
                                        value: myr(receipt.amountSen),
                                    },
                                    { label: 'Method', value: receipt.method },
                                    {
                                        label: 'Date',
                                        value: receipt.receivedAt,
                                    },
                                ]"
                                :key="item.label"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    {{ item.label }}
                                </dt>
                                <dd class="font-semibold tabular-nums">
                                    {{ item.value }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <div v-else class="flex min-w-0 flex-col gap-3">
                        <section
                            v-if="lines.length"
                            class="rounded-2xl border p-3"
                            data-testid="collect-pay-items"
                        >
                            <h3 class="mb-1 text-xs text-muted-foreground">
                                What the patient gets
                            </h3>
                            <ul class="divide-y">
                                <li
                                    v-for="(line, i) in lines"
                                    :key="i"
                                    class="grid grid-cols-[minmax(0,1fr)_auto_7rem] gap-3 py-2"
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
                                        class="text-right font-semibold tabular-nums"
                                        >{{ myr(line.totalSen) }}</span
                                    >
                                </li>
                            </ul>
                        </section>
                        <dl class="grid grid-cols-3 gap-2">
                            <div
                                v-for="box in [
                                    { label: 'Bill total', sen: bill.totalSen },
                                    { label: 'Paid so far', sen: bill.paidSen },
                                    { label: 'Still owed', sen: bill.owedSen },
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
                        <h3 id="collect-pay-how" class="font-semibold">
                            How does the patient pay?
                        </h3>
                        <div
                            role="radiogroup"
                            aria-labelledby="collect-pay-how"
                            class="grid grid-cols-[repeat(auto-fit,minmax(110px,1fr))] gap-2"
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
                        </div>
                        <div
                            v-if="chosen"
                            class="rounded-2xl bg-muted/70 p-3 dark:bg-white/5"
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
                                            class="h-10 rounded-lg border bg-card px-3 text-[15px] tabular-nums"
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
                                    >Reference{{
                                        chosen.requiresReference
                                            ? ''
                                            : ' (optional)'
                                    }}</span
                                >
                                <input
                                    v-model="reference"
                                    maxlength="100"
                                    class="h-10 rounded-lg border bg-card px-3 text-[15px]"
                                    :disabled="busy"
                                />
                            </label>
                        </div>
                        <p
                            v-if="error"
                            role="alert"
                            class="rounded-lg bg-destructive/10 px-3 py-2 text-destructive"
                        >
                            {{ error }}
                        </p>
                    </div>
                </div>
            </div>
            <div v-if="paid" class="confirm-actions">
                <IssuePrintButton
                    v-if="receipt?.printUrl"
                    :url="receipt.printUrl"
                    label="Print receipt"
                    return-to="bills"
                    variant="outline"
                    size="default"
                />
                <Button
                    data-testid="collect-pay-done"
                    @click="emit('update:open', false)"
                    >Done</Button
                >
            </div>
            <div v-else class="confirm-actions">
                <Button
                    variant="outline"
                    :disabled="busy"
                    @click="emit('update:open', false)"
                    >Cancel</Button
                >
                <Button
                    :disabled="!canTake"
                    data-testid="collect-pay-take"
                    @click="take"
                    >{{ busy ? 'Recording…' : `Take ${myr(owed)}` }}</Button
                >
            </div>
        </DialogContent>
    </Dialog>
</template>
