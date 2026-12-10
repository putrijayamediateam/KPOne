<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { formatDate, formatDateTime } from '@/lib/presentation';
import type { ClinicalHistoryDetailPage } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Queue', href: '/queue' }] },
});

const { historical } = defineProps<{
    historical: ClinicalHistoryDetailPage;
}>();

const display = (value: number | string | null, suffix = '') =>
    value === null ? 'Not recorded' : `${value}${suffix}`;
// Page review 21 (owner, 8 Dec 2026): layout B, one column; the vitals are chips and the observed time is its own line.
const vitalChips = computed(() => {
    const v = historical.vitals;

    return [
        {
            label: 'BP',
            value:
                v.systolicBp !== null && v.diastolicBp !== null
                    ? `${v.systolicBp}/${v.diastolicBp} mmHg`
                    : 'Not recorded',
        },
        { label: 'Pulse', value: display(v.pulseBpm, ' bpm') },
        { label: 'Temperature', value: display(v.temperatureCelsius, ' °C') },
        { label: 'SpO2', value: display(v.spo2Percent, '%') },
        { label: 'Weight', value: display(v.weightKg, ' kg') },
        { label: 'Height', value: display(v.heightCm, ' cm') },
        { label: 'BMI', value: display(v.bmi) },
    ];
});
const tz = historical.branch.timezone;
</script>

<template>
    <Head title="Previous Consultation" />
    <main
        class="mx-auto flex w-full max-w-[1100px] flex-1 flex-col gap-4 p-4 md:p-6"
    >
        <header class="flex flex-wrap items-center gap-3">
            <BackLink
                :href="historical.navigation.backUrl"
                :label="historical.navigation.backLabel"
            />
            <div class="min-w-0 flex-1">
                <h1 class="text-[19px] font-semibold tracking-[-0.01em]">
                    Previous consultation
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    Nothing here can be changed, and it never changes today's
                    visit.
                </p>
            </div>
            <span
                class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground"
            >
                Read only
            </span>
        </header>

        <!-- Layout B with the blue of layout C: who, which visit, which doctor and when, in one strip. -->
        <section
            class="grid gap-x-6 gap-y-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:grid-cols-2 sm:p-5 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)] dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))] dark:ring-1 dark:ring-white/5"
            data-testid="history-summary"
        >
            <div class="min-w-0">
                <div class="text-[12.5px] text-muted-foreground">Patient</div>
                <div class="font-semibold break-words">
                    {{ historical.patient.name }}
                </div>
                <div class="text-[12.5px] text-muted-foreground tabular-nums">
                    {{ historical.patient.patientNumber }} ·
                    {{
                        historical.patient.dateOfBirth
                            ? formatDate(historical.patient.dateOfBirth)
                            : 'DOB unknown'
                    }}
                    ·
                    <span class="capitalize">{{ historical.patient.sex }}</span>
                </div>
            </div>
            <div class="min-w-0">
                <div class="text-[12.5px] text-muted-foreground">Visit</div>
                <div class="font-semibold tabular-nums">
                    {{ historical.visit.visitNumber }}
                </div>
            </div>
            <div class="min-w-0">
                <div class="text-[12.5px] text-muted-foreground">Doctor</div>
                <div class="font-semibold break-words">
                    {{ historical.encounter.attendingClinician }}
                </div>
            </div>
            <div class="min-w-0">
                <div class="text-[12.5px] text-muted-foreground">
                    Date · {{ historical.branch.name }}
                </div>
                <div class="font-semibold">
                    {{ formatDateTime(historical.encounter.startedAt, tz) }}
                </div>
            </div>
        </section>

        <section
            class="flex flex-col gap-2.5 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
        >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-base font-semibold tracking-[-0.01em]">
                    Vitals
                </h2>
                <span class="text-[12.5px] text-muted-foreground">
                    Observed
                    {{
                        historical.vitals.observedAt
                            ? formatDateTime(historical.vitals.observedAt, tz)
                            : 'time not recorded'
                    }}
                </span>
            </div>
            <ul class="flex flex-wrap gap-2" data-testid="history-vitals">
                <li
                    v-for="chip in vitalChips"
                    :key="chip.label"
                    class="inline-flex items-baseline gap-1.5 rounded-full bg-muted px-3 py-1.5 text-[13px]"
                >
                    <span class="text-muted-foreground">{{ chip.label }}</span>
                    <span
                        class="font-semibold tabular-nums"
                        :class="
                            chip.value === 'Not recorded'
                                ? 'font-normal text-muted-foreground'
                                : ''
                        "
                        >{{ chip.value }}</span
                    >
                </li>
            </ul>
        </section>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <section
                class="flex min-w-0 flex-col gap-2 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
            >
                <h2 class="text-base font-semibold tracking-[-0.01em]">
                    Clinical note
                </h2>
                <p class="text-[14px] leading-relaxed whitespace-pre-wrap">
                    {{
                        historical.encounter.clinicalNote ??
                        'No clinical note recorded.'
                    }}
                </p>
            </section>

            <section
                class="flex min-w-0 flex-col gap-2 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
            >
                <h2 class="text-base font-semibold tracking-[-0.01em]">
                    Diagnoses
                </h2>
                <ol v-if="historical.diagnoses.length">
                    <li
                        v-for="(diagnosis, index) in historical.diagnoses"
                        :key="`${index}-${diagnosis.diagnosisText}`"
                        class="flex min-h-11 flex-wrap items-center justify-between gap-x-2.5 gap-y-1 border-b border-border/60 py-2 last:border-b-0"
                    >
                        <span class="min-w-0 font-medium"
                            >{{ index + 1 }}.
                            {{ diagnosis.diagnosisText }}</span
                        >
                        <span class="flex items-center gap-1.5">
                            <span
                                v-if="diagnosis.isPrimary"
                                class="rounded-full bg-primary px-2 py-0.5 text-xs font-semibold text-primary-foreground"
                                >Primary</span
                            >
                            <span
                                v-if="
                                    diagnosis.diagnosisCode &&
                                    diagnosis.codeSystem
                                "
                                class="text-xs text-muted-foreground tabular-nums"
                                >{{ diagnosis.codeSystem }}
                                {{ diagnosis.diagnosisCode }}</span
                            >
                        </span>
                    </li>
                </ol>
                <p v-else class="text-sm text-muted-foreground">
                    No diagnosis recorded for this visit.
                </p>
            </section>
        </div>
    </main>
</template>
