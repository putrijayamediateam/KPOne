<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Undo2 } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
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

const props = defineProps<{ billing: BillingPage }>();
const open = ref(false);
const reverse = ref(false);
const busy = ref(false);
const errors = ref<Record<string, string>>({});
const key = ref(crypto.randomUUID());
const form = reactive({
    direction: 'deduct',
    type: 'fixed',
    value: '',
    reason: '',
    confirmed: false,
});
const controls = computed(() => props.billing.invoice?.adjustmentControls);
const base = computed(() => props.billing.invoice?.adjustment.subtotalSen ?? 0);
// UI-P0-7 (S-06): the reverse sheet names the amount it undoes.
const reverseTitle = computed(() => {
    const sen = props.billing.invoice?.adjustment.adjustmentSen ?? 0;

    return sen === 0
        ? 'Reverse adjustment'
        : `Reverse the ${myr(Math.abs(sen))} adjustment?`;
});
const magnitude = computed(() => {
    const input = toSen(form.value);

    if (input === null) {
        return null;
    }

    const n = BigInt(input);

    if (form.type === 'percentage') {
        return n > 10000n
            ? null
            : Number((BigInt(base.value) * n + 5000n) / 10000n);
    }

    return Number(n);
});
const above = computed(
    () =>
        !reverse.value &&
        (magnitude.value ?? 0) > (controls.value?.threshold.limitSen ?? 0),
);
const preview = computed(
    () =>
        base.value +
        (form.direction === 'add' ? 1 : -1) * (magnitude.value ?? 0),
);
const reset = () => {
    open.value = false;
    key.value = crypto.randomUUID();
    Object.assign(form, {
        direction: 'deduct',
        type: 'fixed',
        value: '',
        reason: '',
        confirmed: false,
    });
    errors.value = {};
};
watch(
    () => [
        props.billing.activity.branchId,
        props.billing.invoice?.publicId,
        props.billing.invoice?.lockVersion,
    ],
    reset,
);
watch(
    () => [form.direction, form.type, form.value],
    () => {
        form.confirmed = false;
    },
);
const start = (isReverse: boolean) => {
    reset();
    reverse.value = isReverse;
    open.value = true;
};
const submit = () => {
    const invoice = props.billing.invoice;

    if (!invoice || busy.value) {
        return;
    }

    errors.value = {};

    if (
        !reverse.value &&
        (magnitude.value === null ||
            magnitude.value < 1 ||
            magnitude.value > base.value)
    ) {
        errors.value.input_value =
            'Enter a positive amount up to the original subtotal, or a percentage up to 100%.';

        return;
    }

    busy.value = true;
    const url = controls.value?.url;

    if (!url) {
        busy.value = false;

        return;
    }

    router.post(
        reverse.value ? `${url}/${invoice.adjustment.activeId}/reverse` : url,
        {
            expected_branch_id: props.billing.activity.branchId,
            lock_version: invoice.lockVersion,
            idempotency_key: key.value,
            reason: form.reason,
            ...(reverse.value
                ? {}
                : {
                      direction: form.direction,
                      input_type: form.type,
                      input_value: toSen(form.value),
                      threshold_version: controls.value?.threshold.lockVersion,
                      confirm_above_limit: form.confirmed,
                  }),
        },
        {
            preserveScroll: true,
            onError: (e) => {
                errors.value = e;
            },
            onSuccess: reset,
            onFinish: () => {
                busy.value = false;
            },
        },
    );
};
</script>

<template>
    <div v-if="controls?.add || controls?.reverse" class="mt-3 flex gap-2">
        <Button
            v-if="controls.add"
            size="sm"
            variant="outline"
            @click="start(false)"
            >Add Adjustment</Button
        >
        <!-- UI-P0-6 (owner pick A, 16 Dec 2026): the destructive action is a quiet red button at the far end, never beside the main one in the same look. -->
        <Button
            v-if="controls.reverse"
            size="sm"
            variant="ghost"
            class="ml-auto text-destructive"
            @click="start(true)"
            ><Undo2 class="size-4" />Reverse adjustment</Button
        >
    </div>
    <Dialog
        :open="open"
        @update:open="!busy && ($event ? (open = true) : reset())"
    >
        <DialogContent
            class="confirm-card form-card sm:max-w-[480px]"
            :show-close-button="!busy"
            @interact-outside="busy && $event.preventDefault()"
            @escape-key-down="busy && $event.preventDefault()"
        >
            <DialogTitle>{{
                reverse ? reverseTitle : 'Add Adjustment'
            }}</DialogTitle>
            <ConfirmHero
                label="Original subtotal"
                :value="myr(base)"
                :detail="`${billing.invoice?.number ?? billing.patient.name} · items and prices stay unchanged`"
            />
            <form @submit.prevent="submit">
                <div class="form-panel">
                    <DialogDescription class="sr-only">{{
                        reverse
                            ? 'Independent reversal of the active adjustment. The original record is retained.'
                            : 'Adjust the payable amount. Original billed items and prices stay unchanged.'
                    }}</DialogDescription>
                    <dl class="flex justify-between rounded-lg bg-muted p-3">
                        <dt>Original subtotal</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ myr(base) }}
                        </dd>
                    </dl>
                    <template v-if="!reverse">
                        <div class="grid grid-cols-2 gap-3">
                            <label class="space-y-1"
                                ><span>Adjustment</span
                                ><select
                                    v-model="form.direction"
                                    class="h-10 w-full rounded-md border bg-background px-2"
                                >
                                    <option value="deduct">
                                        Deduct (discount)
                                    </option>
                                    <option value="add">Add (surcharge)</option>
                                </select></label
                            >
                            <label class="space-y-1"
                                ><span>Calculation</span
                                ><select
                                    v-model="form.type"
                                    class="h-10 w-full rounded-md border bg-background px-2"
                                >
                                    <option value="fixed">
                                        Fixed amount (RM)
                                    </option>
                                    <option value="percentage">
                                        Percentage (%)
                                    </option>
                                </select></label
                            >
                        </div>
                        <label class="block space-y-1"
                            ><span>{{
                                form.type === 'fixed'
                                    ? 'Amount (RM)'
                                    : 'Percentage (%)'
                            }}</span
                            ><input
                                v-model="form.value"
                                inputmode="decimal"
                                class="h-10 w-full rounded-md border bg-background px-3"
                                required
                                :disabled="busy"
                        /></label>
                        <InputError :message="errors.input_value" />
                        <p class="text-xs text-muted-foreground">
                            Percentage uses the original subtotal, rounded once
                            to the nearest sen.
                        </p>
                        <dl class="space-y-2 rounded-lg border p-3">
                            <div class="flex justify-between">
                                <dt>Adjustment</dt>
                                <dd>
                                    {{ form.direction === 'deduct' ? '−' : '+'
                                    }}{{ myr(magnitude ?? 0) }}
                                </dd>
                            </div>
                            <div
                                class="flex justify-between border-t pt-2 font-semibold"
                            >
                                <dt>New payable amount</dt>
                                <dd>{{ preview >= 0 ? myr(preview) : '—' }}</dd>
                            </div>
                        </dl>
                        <p class="text-xs text-muted-foreground">
                            Branch threshold:
                            {{
                                controls?.threshold.configured
                                    ? myr(controls.threshold.limitSen ?? 0)
                                    : 'Not configured (RM 0.00 for authority checks)'
                            }}
                        </p>
                        <div
                            v-if="above"
                            class="space-y-2 rounded-xl border border-warning/25 bg-warning-wash p-3 text-xs"
                            role="status"
                        >
                            <p class="font-semibold">
                                Above branch adjustment limit
                            </p>
                            <label
                                v-if="controls?.override"
                                class="flex items-start gap-2"
                                ><input
                                    v-model="form.confirmed"
                                    type="checkbox"
                                    class="mt-0.5"
                                />I confirm this adjustment exceeds the branch
                                threshold and uses my override authority.</label
                            >
                            <p v-else>
                                An authorised override holder is required.
                            </p>
                        </div>
                    </template>
                    <label class="block space-y-1"
                        ><span>Reason (required)</span
                        ><textarea
                            v-model="form.reason"
                            required
                            maxlength="500"
                            rows="3"
                            class="w-full rounded-md border bg-background p-3"
                            :disabled="busy"
                        />
                    </label>
                    <p class="text-xs text-muted-foreground">
                        The reason is retained privately and does not appear on
                        the invoice or activity log.
                    </p>
                    <div>
                        <InputError
                            v-for="(message, field) in errors"
                            :key="field"
                            :message="message"
                        />
                    </div>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="busy"
                        @click="reset"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        :disabled="
                            busy ||
                            (above && (!controls?.override || !form.confirmed))
                        "
                        >{{
                            busy
                                ? 'Saving…'
                                : reverse
                                  ? 'Reverse adjustment'
                                  : 'Apply adjustment'
                        }}</Button
                    >
                </div>
            </form></DialogContent
        >
    </Dialog>
</template>
