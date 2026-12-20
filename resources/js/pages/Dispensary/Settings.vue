<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import ClinicSettingsTabs from '@/components/settings/ClinicSettingsTabs.vue';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';

/**
 * DSP-23 (owner answer 12 = A): the branch's "doctor checks prepared medicine" switch. The Director and the branch's
 * CA Supervisor turn it on or off; each change is recorded. Daniel's note 8: a 44 px target with the word On or Off
 * beside it and one sentence saying what it changes; it saves with a confirm toast.
 */
const props = defineProps<{
    branch: { id: number; name: string };
    settings: {
        doctorCheckRequired: boolean;
        // Clinic operation (owner, 20 Dec 2026): ask every patient about allergy before Complete, not only OTC.
        allergyQuestionRequired?: boolean;
        lockVersion: number;
        // CL3: who last turned the switch and when; null until someone has.
        lastChanged?: { by: string | null; at: string } | null;
    };
    canOpenDoctorChecks?: boolean;
}>();

const busy = ref(false);
const errors = ref<Record<string, string>>({});
const on = computed(() => props.settings.doctorCheckRequired);
// Page review 33 (owner, 8 Dec 2026, B): where the doctor's check sits between the CA and billing.
const steps = computed(() => [
    {
        key: 'ca',
        label: 'CA prepares',
        sub: on.value ? '' : 'Stock comes out here',
    },
    {
        key: 'doctor',
        label: 'Doctor verifies',
        sub: on.value ? 'Stock comes out here' : 'Skipped while off',
    },
    { key: 'billing', label: 'Billing', sub: '' },
]);

// UI-P0-1: turning the doctor's check off removes a safety step, so that direction is confirmed first.
const confirmingOff = ref(false);
const pressSwitch = () => {
    if (on.value) {
        confirmingOff.value = true;

        return;
    }

    toggle();
};
const toggle = () => {
    busy.value = true;
    errors.value = {};
    router.put(
        '/dispensary-settings',
        {
            expected_branch_id: props.branch.id,
            doctor_check_required: !on.value,
            lock_version: props.settings.lockVersion,
            retry_key: crypto.randomUUID(),
        },
        {
            preserveScroll: true,
            onError: (failed) => (errors.value = failed),
            onSuccess: () => (confirmingOff.value = false),
            onFinish: () => (busy.value = false),
        },
    );
};

const askOn = computed(() => props.settings.allergyQuestionRequired ?? false);
const toggleAsk = () => {
    busy.value = true;
    errors.value = {};
    router.put(
        '/dispensary-settings',
        {
            expected_branch_id: props.branch.id,
            allergy_question_required: !askOn.value,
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
</script>

<template>
    <Head title="Dispensary settings" />
    <PageFrame width="narrow">
        <PageHeader title="Dispensary settings" :description="branch.name">
            <template #back>
                <BackLink
                    href="/clinic-management"
                    label="Clinic management"
                    data-testid="dispensary-settings-back"
                />
            </template>
        </PageHeader>
        <ClinicSettingsTabs current="dispensary" />
        <!-- Page review 33 (B): one blue card with the switch and the path a consultation case takes. -->
        <section
            class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 text-sm shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))] dark:ring-1 dark:ring-white/5"
            data-testid="doctor-check-setting"
        >
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <h2 class="text-base font-semibold">Doctor's check</h2>
                    <p id="doctor-check-label" class="text-muted-foreground">
                        Doctor checks prepared medicine before payment
                    </p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="on"
                        aria-labelledby="doctor-check-label"
                        aria-describedby="doctor-check-help"
                        :disabled="busy"
                        class="relative inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:opacity-60 lg:h-[26px]"
                        data-testid="doctor-check-switch"
                        @click="pressSwitch"
                    >
                        <span
                            class="flex h-[26px] w-11 items-center rounded-full p-0.5 transition-colors"
                            :class="
                                on ? 'bg-success' : 'bg-muted-foreground/40'
                            "
                            aria-hidden="true"
                        >
                            <span
                                class="block size-[22px] rounded-full bg-background shadow transition-transform"
                                :class="
                                    on ? 'translate-x-[18px]' : 'translate-x-0'
                                "
                            />
                        </span>
                    </button>
                    <span class="w-7 font-medium" aria-hidden="true">{{
                        on ? 'On' : 'Off'
                    }}</span>
                </div>
            </div>
            <InputError
                :message="
                    errors.doctor_check_required ?? errors.expected_branch_id
                "
            />
            <ol
                class="mt-4 grid items-center gap-2 sm:grid-cols-[1fr_auto_1fr_auto_1fr]"
                aria-label="What happens to a consultation case"
                data-testid="doctor-check-flow"
            >
                <template v-for="(step, index) in steps" :key="step.key">
                    <li
                        class="rounded-xl px-3 py-2.5 text-center transition-[opacity,box-shadow]"
                        :class="[
                            step.key === 'doctor' && on
                                ? 'bg-card font-semibold ring-2 ring-primary'
                                : 'bg-card/70 dark:bg-white/5',
                            step.key === 'doctor' && !on && 'opacity-60',
                        ]"
                    >
                        <span class="block">{{ step.label }}</span>
                        <span
                            v-if="step.sub"
                            class="block text-xs font-normal text-muted-foreground"
                            >{{ step.sub }}</span
                        >
                    </li>
                    <ArrowRight
                        v-if="index < steps.length - 1"
                        class="mx-auto size-4 rotate-90 text-muted-foreground sm:rotate-0"
                        aria-hidden="true"
                    />
                </template>
            </ol>
            <p
                id="doctor-check-help"
                class="mt-3 text-xs text-muted-foreground"
            >
                Consultation visits only. OTC visits go straight to billing.
            </p>
        </section>
        <section
            class="flex items-start justify-between gap-4 rounded-2xl bg-card p-4 text-sm shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
            data-testid="allergy-question-setting"
        >
            <div class="min-w-0">
                <h2 class="text-base font-semibold">Allergy question</h2>
                <p id="allergy-question-label" class="text-muted-foreground">
                    Ask the patient about allergy on every case before Complete
                </p>
                <p class="mt-1 text-xs text-muted-foreground">
                    Off: asked on OTC cases only.
                </p>
                <InputError :message="errors.allergy_question_required" />
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <button
                    type="button"
                    role="switch"
                    :aria-checked="askOn"
                    aria-labelledby="allergy-question-label"
                    :disabled="busy"
                    class="relative inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:opacity-60 lg:h-[26px]"
                    data-testid="allergy-question-switch"
                    @click="toggleAsk"
                >
                    <span
                        class="flex h-[26px] w-11 items-center rounded-full p-0.5 transition-colors"
                        :class="askOn ? 'bg-success' : 'bg-muted-foreground/40'"
                        aria-hidden="true"
                    >
                        <span
                            class="block size-[22px] rounded-full bg-background shadow transition-transform"
                            :class="
                                askOn ? 'translate-x-[18px]' : 'translate-x-0'
                            "
                        />
                    </span>
                </button>
                <span class="w-7 font-medium" aria-hidden="true">{{
                    askOn ? 'On' : 'Off'
                }}</span>
            </div>
        </section>
        <!-- CL3 (demo DispensarySettings): who last changed the switch. -->
        <dl
            class="flex min-h-13 items-center justify-between gap-3 rounded-2xl bg-card px-4 text-sm shadow-card sm:px-5 dark:ring-1 dark:ring-white/5"
            data-testid="doctor-check-last-changed"
        >
            <dt
                class="shrink-0 text-[12.5px] whitespace-nowrap text-muted-foreground"
            >
                Last changed
            </dt>
            <dd class="text-right">
                <!-- CL3 (Daniel): the person first, then the time. -->
                <template v-if="settings.lastChanged"
                    ><template v-if="settings.lastChanged.by"
                        ><span class="font-medium">{{
                            settings.lastChanged.by
                        }}</span>
                        ·
                    </template>
                    <span class="whitespace-nowrap">{{
                        settings.lastChanged.at
                    }}</span></template
                >
                <template v-else>Not changed yet</template>
            </dd>
        </dl>
        <!-- Owner (7 Dec 2026): no "who can change this" list on settings screens; keep the one fact staff need. -->
        <p
            class="-mt-2 text-[12.5px] text-muted-foreground"
            data-testid="doctor-check-note"
        >
            Turning it off doesn't release cases already waiting for the doctor.
        </p>
        <OperationalConfirmDialog
            v-model:open="confirmingOff"
            :title="`Turn off the doctor's check at ${branch.name}?`"
            description="Prepared medicine then goes straight to billing without a doctor verifying it, and stock comes out when the CA prepares it. You can turn it on again later."
            confirm-label="Turn off the check"
            processing-label="Turning off…"
            :processing="busy"
            destructive
            @confirm="toggle"
        />
    </PageFrame>
</template>
