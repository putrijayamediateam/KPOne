<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { myr, toSen } from '@/types/billing';
const props = defineProps<{
    branchId: number;
    branchName: string;
    threshold: {
        configured: boolean;
        limitSen: number | null;
        lockVersion: number;
    };
    onPayments?: boolean;
}>();
const amount = ref(
    props.threshold.limitSen === null
        ? ''
        : (props.threshold.limitSen / 100).toFixed(2),
);
const open = ref(false);
const busy = ref(false);
const errors = ref<Record<string, string>>({});
const key = ref(crypto.randomUUID());
watch(
    () => [props.branchId, props.threshold.lockVersion],
    () => {
        amount.value =
            props.threshold.limitSen === null
                ? ''
                : (props.threshold.limitSen / 100).toFixed(2);
        key.value = crypto.randomUUID();
        errors.value = {};
    },
);
const change = () => {
    amount.value =
        props.threshold.limitSen === null
            ? ''
            : (props.threshold.limitSen / 100).toFixed(2);
    errors.value = {};
    open.value = true;
};
const save = () => {
    const sen = amount.value.trim() === '' ? null : toSen(amount.value);

    if (amount.value.trim() !== '' && sen === null) {
        errors.value = {
            limit_sen:
                'Enter a bounded amount with at most two decimal places.',
        };

        return;
    }

    busy.value = true;
    router.post(
        '/billing-approval-limits/adjustment-threshold',
        {
            expected_branch_id: props.branchId,
            lock_version: props.threshold.lockVersion,
            limit_sen: sen,
            idempotency_key: key.value,
            on_payments: props.onPayments,
        },
        {
            preserveScroll: true,
            onError: (e) => {
                errors.value = e;
            },
            onSuccess: () => {
                key.value = crypto.randomUUID();
                open.value = false;
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
};
</script>
<template>
    <section
        class="space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
        data-testid="adjustment-threshold"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="max-w-3xl min-w-0 flex-1 basis-72">
                <h2 class="text-[16px] font-semibold">
                    Invoice adjustment threshold
                </h2>
                <p class="text-[13px] text-muted-foreground">
                    One branch-wide threshold, separate from individual Panel
                    and pay-later approval limits. A blank value means not
                    configured. Both blank and RM 0.00 require override
                    authority for any positive adjustment.
                </p>
            </div>
            <Button
                type="button"
                variant="outline"
                class="h-10 rounded-full px-5 font-semibold"
                aria-label="Change the invoice adjustment threshold"
                @click="change"
                >Change</Button
            >
        </div>
        <div class="rounded-[14px] bg-[#f5f6f8] px-3.5 py-2.5 dark:bg-white/5">
            <div class="text-[12.5px] text-muted-foreground">
                Threshold (RM)
            </div>
            <div class="text-[15px] font-semibold tabular-nums">
                {{
                    threshold.configured
                        ? myr(threshold.limitSen ?? 0)
                        : 'Not configured'
                }}
            </div>
        </div>
        <Dialog :open="open" @update:open="!busy && (open = $event)">
            <DialogContent class="confirm-card form-card sm:max-w-[480px]">
                <DialogTitle>Invoice adjustment threshold</DialogTitle>
                <ConfirmHero
                    label="Branch"
                    :value="branchName"
                    :detail="
                        threshold.configured
                            ? `Now: ${myr(threshold.limitSen ?? 0)}`
                            : 'Now: not configured'
                    "
                />
                <form @submit.prevent="save">
                    <div class="form-panel">
                        <DialogDescription class="sr-only">{{
                            branchName
                        }}</DialogDescription>
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Threshold (RM)</span>
                            <input
                                v-model="amount"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="Not configured"
                                class="h-11 w-full rounded-[10px] !border-[1px] border-0 border-[#d2d2d7] bg-card px-3 text-[15px] font-normal tabular-nums outline-none focus-visible:border-primary dark:border-white/15"
                                :disabled="busy"
                            />
                            <InputError
                                v-for="(message, field) in errors"
                                :key="field"
                                :message="message"
                            />
                        </label>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="busy"
                            >Save threshold</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>
    </section>
</template>
