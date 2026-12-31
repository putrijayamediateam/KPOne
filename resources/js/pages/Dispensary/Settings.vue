<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { OperationalTabs } from '@/components/ui/tabs';

/**
 * The branch's allergy question; each change is recorded. The doctor's check (DSP-23) was removed by the owner on
 * 23 Dec 2026. Owner, 31 Dec 2026: the one real setting first, then the drug label facts.
 */
const props = defineProps<{
    branch: { id: number; name: string };
    settings: {
        // Clinic operation (owner, 20 Dec 2026): ask every patient about allergy before Complete, not only OTC.
        allergyQuestionRequired?: boolean;
        lockVersion: number;
        // CL3: who last changed it and when; null until someone has.
        lastChanged?: { by: string | null; at: string } | null;
    };
    labels: { size: string; controlledMarker: string };
}>();

const busy = ref(false);
const errors = ref<Record<string, string>>({});
const chosen = computed(() =>
    props.settings.allergyQuestionRequired ? 'every' : 'otc',
);
const choose = (value: string) => {
    if (value === chosen.value || busy.value) {
        return;
    }

    busy.value = true;
    errors.value = {};
    router.put(
        '/dispensary-settings',
        {
            expected_branch_id: props.branch.id,
            allergy_question_required: value === 'every',
            lock_version: props.settings.lockVersion,
            retry_key: crypto.randomUUID(),
        },
        {
            preserveScroll: true,
            onError: (failed) => (errors.value = failed),
            onFinish: () => (busy.value = false),
        },
    );
};
const lastChanged = computed(() => {
    const last = props.settings.lastChanged;

    return last
        ? [last.by, last.at].filter(Boolean).join(' · ')
        : 'Not changed yet';
});
const label = computed(() => [
    ['Size', props.labels.size],
    ['Printer', 'Default printer of the computer'],
    ['Prints', 'Clinic, patient, medicine, directions, date'],
    ['Batch selection', 'Earliest expiry date first'],
    ['Controlled medicine marker', props.labels.controlledMarker],
]);
const card =
    'w-full max-w-3xl rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5';
</script>

<template>
    <Head title="Dispensary settings" />
    <PageFrame width="default">
        <SettingsFrame current="dispensary" />
        <section
            :class="card"
            class="flex flex-wrap items-center justify-between gap-4"
            data-testid="allergy-question-setting"
        >
            <div>
                <h2 class="text-[17px] font-semibold">
                    Allergy check before Complete
                </h2>
                <p
                    class="text-[13px] text-muted-foreground"
                    data-testid="dispensary-settings-last-changed"
                >
                    {{ branch.name }} · Last changed: {{ lastChanged }}
                </p>
                <InputError
                    :message="
                        errors.allergy_question_required ?? errors.lock_version
                    "
                />
            </div>
            <OperationalTabs
                :model-value="chosen"
                :tabs="[
                    { value: 'otc', label: 'OTC cases only' },
                    { value: 'every', label: 'Every case' },
                ]"
                label="Allergy check before Complete"
                variant="pill"
                @update:model-value="choose(String($event))"
            />
        </section>
        <section :class="card" data-testid="labels-card">
            <h2 class="mb-1 text-[17px] font-semibold">Drug label</h2>
            <dl>
                <div
                    v-for="[name, value] in label"
                    :key="name"
                    class="grid min-h-10 grid-cols-[2fr_3fr] items-center gap-3 border-b py-1.5 text-[14px] last:border-b-0 sm:grid-cols-[200px_1fr]"
                >
                    <dt class="text-muted-foreground">{{ name }}</dt>
                    <dd class="font-medium">{{ value }}</dd>
                </div>
            </dl>
        </section>
    </PageFrame>
</template>
