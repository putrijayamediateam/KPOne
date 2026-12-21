<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { myr, toSen } from '@/types/billing';
const props = defineProps<{
    branchId: number;
    threshold: {
        configured: boolean;
        limitSen: number | null;
        lockVersion: number;
    };
}>();
const amount = ref(
    props.threshold.limitSen === null
        ? ''
        : (props.threshold.limitSen / 100).toFixed(2),
);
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
        },
        {
            preserveScroll: true,
            onError: (e) => {
                errors.value = e;
            },
            onSuccess: () => {
                key.value = crypto.randomUUID();
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
};
</script>
<template>
    <!-- Page 120 layout C (owner, 8 Dec 2026): a compact soft card; the rule folds under Show details. -->
    <section
        class="space-y-3 rounded-2xl bg-card p-4 text-sm shadow-card dark:ring-1 dark:ring-white/5"
        data-testid="adjustment-threshold"
    >
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-[15px] font-semibold">
                Invoice adjustment threshold
            </h2>
            <span class="text-[12.5px] text-muted-foreground tabular-nums">
                Now:
                {{
                    threshold.configured
                        ? myr(threshold.limitSen ?? 0)
                        : 'Not configured'
                }}
            </span>
        </div>
        <form class="flex flex-wrap items-end gap-2" @submit.prevent="save">
            <label class="grid gap-1 text-[12.5px] text-muted-foreground"
                ><span>Threshold (RM)</span
                ><input
                    v-model="amount"
                    inputmode="decimal"
                    class="block h-10 w-40 rounded-full border bg-background px-4 text-sm text-foreground tabular-nums max-lg:h-11"
                    :disabled="busy" /></label
            ><Button
                type="submit"
                size="sm"
                class="min-h-10 rounded-full px-4 max-lg:min-h-11"
                :disabled="busy"
                >Save threshold</Button
            >
        </form>
        <details class="text-xs text-muted-foreground">
            <summary
                class="cursor-pointer select-none hover:text-foreground max-lg:flex max-lg:min-h-11 max-lg:items-center"
            >
                Show details
            </summary>
            <p class="mt-1">
                One branch-wide threshold, separate from individual Panel and
                pay-later approval limits. A blank value means not configured.
                Both blank and RM 0.00 require override authority for any
                positive adjustment.
            </p>
        </details>
        <div>
            <InputError
                v-for="(message, field) in errors"
                :key="field"
                :message="message"
            />
        </div>
    </section>
</template>
