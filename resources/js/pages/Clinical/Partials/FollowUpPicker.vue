<script setup lang="ts">
// Clinic operation (owner, 21 Dec 2026, as in the prototype): the doctor asks the patient to come back; the front desk
// sees the patient on Follow-ups due that day. Saved on its own, at once, by the server's rules.
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import OperationalSelect from '@/components/ui/select/OperationalSelect.vue';

const props = defineProps<{
    visitNumber: string;
    branchId: number;
    followUp: {
        days: number;
        dueOn: string;
        status: string;
        lockVersion: number;
    } | null;
    disabled?: boolean;
}>();

const options = [
    { value: '', label: 'No follow-up' },
    { value: '3', label: 'Come back in 3 days' },
    { value: '7', label: 'Come back in 1 week' },
    { value: '30', label: 'Come back in 1 month (refill)' },
];
const saving = ref(false);
const error = ref<string | null>(null);
const value = computed({
    get: () => (props.followUp ? String(props.followUp.days) : ''),
    set: (next: string | number) => {
        error.value = null;
        saving.value = true;
        router.post(
            `/visits/${encodeURIComponent(props.visitNumber)}/follow-up`,
            {
                days: next === '' ? null : Number(next),
                lock_version: props.followUp?.lockVersion ?? null,
                expected_branch_id: props.branchId,
            },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['followUp'],
                onError: (errors) => {
                    error.value =
                        errors.follow_up ??
                        errors.days ??
                        errors.expected_branch_id ??
                        'The follow-up was not saved.';
                },
                onFinish: () => (saving.value = false),
            },
        );
    },
});
const dueText = computed(() =>
    props.followUp
        ? new Date(`${props.followUp.dueOn}T00:00:00`).toLocaleDateString(
              'en-GB',
              { weekday: 'short', day: 'numeric', month: 'short' },
          )
        : null,
);
</script>

<template>
    <section class="mt-3" data-testid="consultation-follow-up">
        <span
            id="consultation-follow-up-label"
            class="mb-1.5 block text-[13px] font-semibold"
            >Follow-up</span
        >
        <OperationalSelect
            id="consultation-follow-up"
            v-model="value"
            :options="options"
            label="Follow-up"
            labelledby="consultation-follow-up-label"
            :disabled="disabled || saving"
            trigger-class="border-0 !h-10 !rounded-[10px] !border-[1px] border-solid !border-[#c7c7cc] !bg-white text-[15px] font-normal shadow-none dark:!border-white/20 dark:!bg-card"
        />
        <p class="mt-1 text-[12px] text-muted-foreground">
            <template v-if="followUp"
                >Due {{ dueText }}. Shows on the Registration board "Follow-ups
                due" list on that day.</template
            ><template v-else
                >Shows on the Registration board "Follow-ups due" list on that
                day.</template
            >
        </p>
        <InputError :message="error ?? undefined" />
    </section>
</template>
