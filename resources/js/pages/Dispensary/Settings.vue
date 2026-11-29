<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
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
        lockVersion: number;
        // CL3: who last turned the switch and when; null until someone has.
        lastChanged?: { by: string | null; at: string } | null;
    };
    canOpenDoctorChecks?: boolean;
}>();

const busy = ref(false);
const errors = ref<Record<string, string>>({});
const on = computed(() => props.settings.doctorCheckRequired);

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
            onFinish: () => (busy.value = false),
        },
    );
};
</script>

<template>
    <Head title="Dispensary settings" />
    <PageFrame width="narrow">
        <PageHeader
            title="Dispensary settings"
            :description="`${branch.name} · These settings apply to this branch only.`"
        />
        <div class="rounded-xl border bg-card text-sm shadow-card">
            <section
                class="flex flex-col gap-3 p-4 sm:min-h-19 sm:flex-row sm:items-center sm:justify-between sm:gap-6 sm:px-5"
                data-testid="doctor-check-setting"
            >
                <div class="min-w-0">
                    <h2 id="doctor-check-label" class="font-semibold">
                        Doctor checks prepared medicine before payment
                    </h2>
                    <p
                        id="doctor-check-help"
                        class="mt-0.5 text-muted-foreground"
                    >
                        When on, the CA sends each consultation case to the
                        attending doctor, who verifies it before the visit goes
                        to billing. Stock is taken out when the doctor verifies.
                        OTC visits are not affected.
                    </p>
                    <InputError
                        :message="
                            errors.doctor_check_required ??
                            errors.expected_branch_id
                        "
                    />
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="on"
                        aria-labelledby="doctor-check-label"
                        aria-describedby="doctor-check-help"
                        :disabled="busy"
                        class="relative inline-flex h-11 w-[4.5rem] shrink-0 items-center rounded-full border-2 border-transparent p-1.5 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:opacity-60"
                        :class="on ? 'bg-brand' : 'bg-muted-foreground/40'"
                        data-testid="doctor-check-switch"
                        @click="toggle"
                    >
                        <span
                            class="block size-7 rounded-full bg-background shadow transition-transform"
                            :class="on ? 'translate-x-7' : 'translate-x-0'"
                            aria-hidden="true"
                        />
                    </button>
                    <span class="w-7 font-medium" aria-hidden="true">{{
                        on ? 'On' : 'Off'
                    }}</span>
                </div>
            </section>
            <!-- CL3 (demo DispensarySettings): who last changed the switch, from the setting row. -->
            <dl
                class="flex min-h-13 items-center justify-between gap-3 border-t px-4 sm:px-5"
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
        </div>
        <div
            class="-mt-2 rounded-xl border border-dashed p-3.5 text-[12.5px] text-muted-foreground"
            data-testid="doctor-check-who"
        >
            Who can change it: the Director, and the CA Supervisor for their own
            branch. Each change is recorded in the audit log. A case already
            waiting for the doctor stays waiting if the switch is turned off.
        </div>
        <Link
            v-if="canOpenDoctorChecks"
            href="/dispensary/doctor-checks"
            class="-mt-2 inline-flex min-h-11 items-center self-start rounded-full border bg-card px-4 text-[13.5px] font-medium shadow-card hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            data-testid="doctor-check-waiting-link"
            >See cases waiting for the doctor's check</Link
        >
    </PageFrame>
</template>
