<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/presentation';
import type { ClinicalHistoryDetailPage } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Queue', href: '/queue' }] },
});

const { historical } = defineProps<{
    historical: ClinicalHistoryDetailPage;
}>();

const display = (value: number | string | null, suffix = '') =>
    value === null ? 'Not recorded' : `${value}${suffix}`;
const vitalTiles = computed(() => {
    const v = historical.vitals;

    return [
        {
            label: 'Blood pressure',
            value:
                v.systolicBp !== null && v.diastolicBp !== null
                    ? `${v.systolicBp} / ${v.diastolicBp} mmHg`
                    : 'Not recorded',
        },
        { label: 'Pulse', value: display(v.pulseBpm, ' bpm') },
        { label: 'Temperature', value: display(v.temperatureCelsius, ' °C') },
        { label: 'SpO2', value: display(v.spo2Percent, '%') },
        { label: 'Weight', value: display(v.weightKg, ' kg') },
        { label: 'Height', value: display(v.heightCm, ' cm') },
        { label: 'Derived BMI', value: display(v.bmi) },
        {
            label: 'Observed',
            value: v.observedAt
                ? formatDateTime(v.observedAt, historical.branch.timezone)
                : 'Not recorded',
        },
    ];
});
</script>

<template>
    <Head title="Previous Consultation" />
    <main
        class="mx-auto flex w-full max-w-[1100px] flex-1 flex-col gap-4 p-4 md:p-6"
    >
        <!-- Port of the demo PreviousConsultation: read-only record in white cards, summary on the left, context on the right. -->
        <header class="flex flex-wrap items-center gap-3">
            <div class="min-w-0">
                <BackLink
                    :href="historical.navigation.backUrl"
                    :label="historical.navigation.backLabel"
                    class="mb-1"
                />
                <h1 class="text-[19px] font-semibold tracking-[-0.01em]">
                    Previous consultation
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    {{ historical.patient.name }} · previous visits
                </p>
            </div>
            <span
                class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground"
            >
                Read only
            </span>
        </header>

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_280px]">
            <div class="flex min-w-0 flex-col gap-3.5">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="min-w-60 flex-1">
                        <h2
                            class="text-[22px] font-semibold tracking-[-0.02em]"
                        >
                            Previous Consultation
                        </h2>
                        <span class="text-[12.5px] text-muted-foreground"
                            >Historical clinical record</span
                        >
                    </div>
                    <div class="text-left sm:text-right">
                        <div class="font-semibold">
                            {{ historical.branch.name }}
                        </div>
                        <div class="text-[12.5px] text-muted-foreground">
                            {{
                                formatDateTime(
                                    historical.encounter.startedAt,
                                    historical.branch.timezone,
                                )
                            }}
                        </div>
                    </div>
                </div>

                <section
                    class="grid gap-3.5 rounded-[14px] border bg-card px-[18px] py-4 shadow-card sm:grid-cols-2"
                >
                    <div>
                        <div class="text-[12.5px] text-muted-foreground">
                            Patient
                        </div>
                        <div class="font-semibold">
                            {{ historical.patient.name }}
                        </div>
                        <div
                            class="font-mono text-[12.5px] text-muted-foreground"
                        >
                            {{ historical.patient.patientNumber }} ·
                            {{
                                historical.patient.dateOfBirth ?? 'DOB unknown'
                            }}
                            · {{ historical.patient.sex }}
                        </div>
                    </div>
                    <div>
                        <div class="text-[12.5px] text-muted-foreground">
                            Encounter
                        </div>
                        <div class="font-mono">
                            {{ historical.visit.visitNumber }}
                        </div>
                        <div class="text-[12.5px] text-muted-foreground">
                            {{ historical.encounter.attendingClinician }} · In
                            progress
                        </div>
                    </div>
                </section>

                <section
                    class="flex flex-col gap-2.5 rounded-[14px] border bg-card px-[18px] py-4 shadow-card"
                >
                    <h2 class="text-base font-semibold tracking-[-0.01em]">
                        Vitals
                    </h2>
                    <div
                        class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-2"
                    >
                        <div
                            v-for="tile in vitalTiles"
                            :key="tile.label"
                            class="rounded-[14px] bg-card-quiet px-3 py-2.5"
                        >
                            <div class="text-xs text-muted-foreground">
                                {{ tile.label }}
                            </div>
                            <div class="mt-0.5 font-semibold">
                                {{ tile.value }}
                            </div>
                        </div>
                    </div>
                </section>

                <section
                    class="flex flex-col gap-2 rounded-[14px] border bg-card px-[18px] py-4 shadow-card"
                >
                    <h2 class="text-base font-semibold tracking-[-0.01em]">
                        Clinical Note
                    </h2>
                    <p
                        class="rounded-[14px] bg-card-quiet px-3.5 py-3 whitespace-pre-wrap"
                    >
                        {{
                            historical.encounter.clinicalNote ??
                            'No clinical note recorded.'
                        }}
                    </p>
                </section>

                <section
                    class="flex flex-col gap-2 rounded-[14px] border bg-card px-[18px] py-4 shadow-card"
                >
                    <h2 class="text-base font-semibold tracking-[-0.01em]">
                        Diagnoses
                    </h2>
                    <ol v-if="historical.diagnoses.length">
                        <li
                            v-for="(diagnosis, index) in historical.diagnoses"
                            :key="`${index}-${diagnosis.diagnosisText}`"
                            class="flex min-h-11 items-center justify-between gap-2.5 border-b last:border-b-0"
                        >
                            <span class="font-medium"
                                >{{ index + 1 }}.
                                {{ diagnosis.diagnosisText }}</span
                            >
                            <span class="flex items-center gap-1.5">
                                <span
                                    v-if="diagnosis.isPrimary"
                                    class="rounded-full bg-success-wash px-2 py-0.5 text-xs font-semibold text-success"
                                    >Primary</span
                                >
                                <span
                                    v-if="
                                        diagnosis.diagnosisCode &&
                                        diagnosis.codeSystem
                                    "
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ diagnosis.codeSystem }} ·
                                    {{ diagnosis.diagnosisCode }}</span
                                >
                            </span>
                        </li>
                    </ol>
                    <p v-else class="text-sm text-muted-foreground">
                        No diagnosis recorded for this Encounter.
                    </p>
                </section>
            </div>

            <aside class="flex min-w-0 flex-col gap-3.5">
                <section
                    class="flex flex-col gap-1 rounded-[14px] border bg-card p-3 shadow-card"
                >
                    <h2
                        class="px-1.5 py-1 text-base font-semibold tracking-[-0.01em]"
                    >
                        Previous visits
                    </h2>
                    <p class="px-1.5 text-xs text-muted-foreground">
                        {{ historical.visit.visitNumber }} is shown. Other
                        previous visits open from the consultation.
                    </p>
                </section>
                <section
                    class="flex flex-col gap-1.5 rounded-[14px] border bg-card px-[18px] py-4 shadow-card"
                >
                    <h2 class="text-base font-semibold tracking-[-0.01em]">
                        About this page
                    </h2>
                    <span class="text-[13px] text-foreground/80"
                        >Opened from "Previous visits" on today's consultation.
                        Nothing here can be changed, and it never changes
                        today's visit.</span
                    >
                    <span class="text-[12.5px] text-muted-foreground"
                        >Only a Resident Doctor can open past
                        consultations.</span
                    >
                </section>
            </aside>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2.5 pt-1">
            <Button as-child variant="outline" class="min-h-11">
                <a :href="historical.navigation.backUrl">{{
                    historical.navigation.backLabel
                }}</a>
            </Button>
            <span class="text-xs text-muted-foreground"
                >No invoice link is available on this page.</span
            >
            <Button type="button" variant="outline" class="min-h-11" disabled
                >Open invoice for this visit</Button
            >
        </div>
    </main>
</template>
