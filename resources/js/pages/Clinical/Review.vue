<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import BackLink from '@/components/BackLink.vue';
/**
 * The Director's read-only view of a consultation, at any branch (owner decision P4; 15 and 16). The server recorded this
 * view before building the page. Nothing here is editable: no buttons except Back, no inputs, no action bar, and the data
 * carries no URL or version a form could post.
 */
import ReadOnlyBanner from '@/components/ReadOnlyBanner.vue';
import { PageHeader } from '@/components/ui/page-header';

type Medicine = {
    name: string;
    strength: string | null;
    dosageForm: string | null;
    unit: string | null;
    quantity: string | null;
    dosage: string | null;
    frequency: string | null;
    duration: string | null;
    route: string | null;
    instruction: string | null;
    indication: string | null;
    precaution: string | null;
};

const props = defineProps<{
    review: {
        branch: string;
        timezone: string;
        patient: { name: string; patientNumber: string };
        visit: { visitNumber: string };
        doctor: string;
        status: string;
        startedAt: string;
        vitals: {
            observedAt: string | null;
            systolicBp: number | null;
            diastolicBp: number | null;
            pulseBpm: number | null;
            temperatureCelsius: string | number | null;
            spo2Percent: number | null;
            weightKg: string | number | null;
            heightCm: string | number | null;
            bmi: number | null;
        };
        clinicalNote: string | null;
        diagnoses: { text: string; code: string | null; isPrimary: boolean }[];
        allergies: {
            status: string;
            records: {
                allergen: string;
                reaction: string | null;
                severity: string | null;
            }[];
        };
        medicines: Medicine[];
        services: {
            name: string;
            unit: string | null;
            quantity: string | null;
            instruction: string | null;
        }[];
        withdrawn: { medicines: string[]; services: string[] };
    };
}>();

const severityLabel = (value: string | null): string | null =>
    value === null ? null : value.replace(/_/g, ' ');
const allergyLabel: Record<string, string> = {
    unknown: 'Allergies not recorded',
    no_known_allergies: 'No known allergies',
    has_allergies: 'Has allergies',
};
const qty = (value: string | null): string =>
    value === null ? '—' : String(Number(value));
const shown = (value: string | number | null, unit: string): string =>
    value === null ? '—' : `${Number(value)} ${unit}`;
const visitUrl = `/visits/${props.review.visit.visitNumber}`;
const withdrawnCount =
    props.review.withdrawn.medicines.length +
    props.review.withdrawn.services.length;
const hasVitals = Object.entries(props.review.vitals).some(
    ([key, value]) => key !== 'observedAt' && value !== null,
);

// Page review (owner, 10 Dec 2026), page 22 layout B: patient and readings on the left, the doctor's work on the right,
// and the consultation's state in the dark island on the title row.
const statusLabel = (status: string): string => {
    const text = status.replace(/_/g, ' ');

    return text.charAt(0).toUpperCase() + text.slice(1);
};
const initials = props.review.patient.name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((word) => word.charAt(0).toUpperCase())
    .join('');
const vitalTiles = [
    {
        label: 'Blood pressure',
        value:
            props.review.vitals.systolicBp === null
                ? '—'
                : `${props.review.vitals.systolicBp}/${props.review.vitals.diastolicBp} mmHg`,
    },
    { label: 'Pulse', value: shown(props.review.vitals.pulseBpm, 'bpm') },
    {
        label: 'Temperature',
        value: shown(props.review.vitals.temperatureCelsius, '°C'),
    },
    { label: 'SpO₂', value: shown(props.review.vitals.spo2Percent, '%') },
    { label: 'Weight', value: shown(props.review.vitals.weightKg, 'kg') },
    { label: 'Height', value: shown(props.review.vitals.heightCm, 'cm') },
    { label: 'BMI', value: String(props.review.vitals.bmi ?? '—') },
];
const soft =
    'rounded-2xl bg-card p-5 text-sm shadow-card dark:ring-1 dark:ring-white/5';
</script>

<template>
    <Head title="Consultation (read only)" />
    <main class="grid w-full gap-4 px-4 py-6">
        <ReadOnlyBanner />

        <PageHeader
            title="Consultation"
            :description="`${review.patient.name} · ${review.patient.patientNumber} · ${review.visit.visitNumber} · ${review.branch}`"
        >
            <template #back>
                <BackLink
                    :href="visitUrl"
                    label="Back to visit"
                    plain
                    data-testid="review-back"
                />
            </template>
            <template #actions>
                <!-- Owner, 9 Dec 2026: every island is dark and sits at the right end of the first row under the title. -->
                <div
                    data-testid="review-island"
                    class="flex min-h-11 max-w-full items-center gap-2 rounded-[26px] bg-[#1c1c1e] px-3.5 py-1 text-[13px] text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 dark:bg-[#2c2c2e]"
                >
                    <span
                        aria-hidden="true"
                        class="size-2 shrink-0 rounded-full"
                        :class="
                            review.status === 'in_progress'
                                ? 'bg-[#ff9f0a] dark:bg-[#ffb340]'
                                : 'bg-[#30d158]'
                        "
                    />
                    <span class="font-semibold">{{
                        statusLabel(review.status)
                    }}</span>
                    <span class="text-white/45" aria-hidden="true">·</span>
                    <span class="truncate">{{ review.doctor }}</span>
                    <span class="text-white/45" aria-hidden="true">·</span>
                    <span class="whitespace-nowrap text-white/70">{{
                        review.startedAt
                    }}</span>
                </div>
            </template>
        </PageHeader>

        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]"
            data-testid="review-panes"
        >
            <aside class="grid gap-4" aria-label="Patient and readings">
                <section
                    :class="soft"
                    class="grid gap-4"
                    aria-labelledby="review-consultation"
                >
                    <h2 id="review-consultation" class="sr-only">
                        Consultation
                    </h2>
                    <div class="flex items-center gap-3">
                        <span
                            class="grid size-12 shrink-0 place-items-center rounded-full bg-primary/10 text-base font-semibold text-primary"
                            aria-hidden="true"
                            >{{ initials }}</span
                        >
                        <div class="min-w-0">
                            <p class="truncate text-base font-semibold">
                                {{ review.patient.name }}
                            </p>
                            <p class="text-[13px] text-muted-foreground">
                                {{ review.patient.patientNumber }} ·
                                {{ review.visit.visitNumber }}
                            </p>
                        </div>
                    </div>
                    <dl
                        class="grid divide-y divide-border/60 rounded-[18px] bg-muted/50 px-4"
                    >
                        <div class="flex justify-between gap-3 py-2.5">
                            <dt class="text-muted-foreground">Doctor</dt>
                            <dd class="text-right font-medium">
                                {{ review.doctor }}
                            </dd>
                        </div>
                        <div class="flex justify-between gap-3 py-2.5">
                            <dt class="text-muted-foreground">Started</dt>
                            <dd class="text-right">{{ review.startedAt }}</dd>
                        </div>
                        <div class="flex justify-between gap-3 py-2.5">
                            <dt class="text-muted-foreground">Branch</dt>
                            <dd class="text-right">{{ review.branch }}</dd>
                        </div>
                    </dl>
                </section>

                <section
                    class="grid gap-2 rounded-2xl p-5 text-sm"
                    :class="
                        review.allergies.status === 'has_allergies'
                            ? 'bg-warning/10 text-warning-strong'
                            : 'bg-card shadow-card dark:ring-1 dark:ring-white/5'
                    "
                    aria-labelledby="review-allergies"
                >
                    <h2 id="review-allergies" class="font-semibold">
                        Allergies
                    </h2>
                    <p
                        v-if="review.allergies.status !== 'has_allergies'"
                        class="rounded-[14px] bg-warning/10 px-3 py-2 text-warning-strong"
                        data-testid="review-allergies-warning"
                    >
                        {{
                            review.allergies.status === 'unknown'
                                ? 'Allergy profile on record: not recorded or not reviewed.'
                                : 'Allergy profile on record: no known allergies.'
                        }}
                    </p>
                    <p v-else class="flex items-center gap-2 font-medium">
                        <span
                            class="size-2 rounded-full bg-warning"
                            aria-hidden="true"
                        />
                        {{ allergyLabel[review.allergies.status] }}
                    </p>
                    <ul
                        v-if="review.allergies.records.length"
                        class="flex flex-wrap gap-1.5"
                    >
                        <li
                            v-for="(allergy, index) in review.allergies.records"
                            :key="index"
                            class="rounded-full bg-background/70 px-3 py-1 text-[13px] text-foreground dark:bg-white/10"
                        >
                            {{ allergy.allergen
                            }}<template v-if="allergy.reaction">
                                · {{ allergy.reaction }}</template
                            ><template v-if="allergy.severity">
                                ·
                                {{ severityLabel(allergy.severity) }}</template
                            >
                        </li>
                    </ul>
                </section>

                <section
                    :class="soft"
                    class="grid gap-3"
                    aria-labelledby="review-vitals"
                >
                    <h2 id="review-vitals" class="font-semibold">
                        Vital signs
                    </h2>
                    <p v-if="!hasVitals" class="text-muted-foreground">
                        No vital signs recorded.
                    </p>
                    <dl
                        v-else
                        class="grid grid-cols-2 gap-2"
                        data-testid="review-vitals"
                    >
                        <div
                            v-for="tile in vitalTiles"
                            :key="tile.label"
                            class="grid gap-0.5 rounded-[18px] bg-muted/50 px-3.5 py-3"
                        >
                            <dt class="text-[12.5px] text-muted-foreground">
                                {{ tile.label }}
                            </dt>
                            <dd class="text-[15px] font-semibold tabular-nums">
                                {{ tile.value }}
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="review.vitals.observedAt"
                        class="text-[13px] text-muted-foreground"
                    >
                        Recorded {{ review.vitals.observedAt }}
                    </p>
                </section>
            </aside>

            <div class="grid min-w-0 gap-4">
                <section
                    :class="soft"
                    class="grid gap-2"
                    aria-labelledby="review-note"
                >
                    <h2 id="review-note" class="font-semibold">
                        Clinical note
                    </h2>
                    <p
                        v-if="review.clinicalNote"
                        class="leading-relaxed break-words whitespace-pre-wrap"
                        data-testid="review-note"
                    >
                        {{ review.clinicalNote }}
                    </p>
                    <p v-else class="text-muted-foreground">
                        No clinical note recorded.
                    </p>
                </section>

                <section
                    :class="soft"
                    class="grid gap-2"
                    aria-labelledby="review-diagnoses"
                >
                    <h2 id="review-diagnoses" class="font-semibold">
                        Diagnoses
                    </h2>
                    <p
                        v-if="!review.diagnoses.length"
                        class="text-muted-foreground"
                    >
                        No diagnosis recorded.
                    </p>
                    <ul v-else class="grid divide-y divide-border/60">
                        <li
                            v-for="(diagnosis, index) in review.diagnoses"
                            :key="index"
                            class="flex flex-wrap items-center gap-x-2 gap-y-1 py-2.5 break-words"
                        >
                            <span class="font-medium">{{
                                diagnosis.text
                            }}</span>
                            <span
                                v-if="diagnosis.code"
                                class="text-muted-foreground"
                                >{{ diagnosis.code }}</span
                            >
                            <span
                                v-if="diagnosis.isPrimary"
                                class="rounded-full bg-primary/10 px-2.5 py-0.5 text-[12px] font-medium whitespace-nowrap text-primary"
                                >Primary</span
                            >
                        </li>
                    </ul>
                </section>

                <section
                    :class="soft"
                    class="grid gap-2"
                    aria-labelledby="review-medicines"
                >
                    <h2 id="review-medicines" class="font-semibold">
                        Medicines ordered
                    </h2>
                    <p
                        v-if="!review.medicines.length"
                        class="text-muted-foreground"
                    >
                        No medicines ordered.
                    </p>
                    <div v-else class="grid divide-y divide-border/60">
                        <article
                            v-for="(medicine, index) in review.medicines"
                            :key="index"
                            class="grid gap-2.5 py-3.5 first:pt-1 last:pb-1"
                            data-testid="review-medicine"
                        >
                            <h3 class="font-medium">
                                {{ medicine.name
                                }}<span
                                    v-if="medicine.strength"
                                    class="ml-1 font-normal text-muted-foreground"
                                    >{{ medicine.strength }}</span
                                >
                            </h3>
                            <dl
                                class="grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3"
                            >
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Quantity
                                    </dt>
                                    <dd>
                                        {{ qty(medicine.quantity) }}
                                        {{ medicine.unit ?? '' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Dosage
                                    </dt>
                                    <dd>{{ medicine.dosage || '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Frequency
                                    </dt>
                                    <dd>{{ medicine.frequency || '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Duration
                                    </dt>
                                    <dd>{{ medicine.duration || '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Route
                                    </dt>
                                    <dd>{{ medicine.route || '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Instruction
                                    </dt>
                                    <dd class="break-words">
                                        {{ medicine.instruction || '—' }}
                                    </dd>
                                </div>
                            </dl>
                            <p
                                v-if="medicine.indication"
                                class="text-muted-foreground"
                            >
                                For: {{ medicine.indication }}
                            </p>
                            <p
                                v-if="medicine.precaution"
                                class="text-muted-foreground"
                            >
                                Precaution: {{ medicine.precaution }}
                            </p>
                        </article>
                    </div>
                </section>

                <section
                    :class="soft"
                    class="grid gap-2"
                    aria-labelledby="review-services"
                >
                    <h2 id="review-services" class="font-semibold">
                        Services ordered
                    </h2>
                    <p
                        v-if="!review.services.length"
                        class="text-muted-foreground"
                    >
                        No services ordered.
                    </p>
                    <div v-else class="grid divide-y divide-border/60">
                        <article
                            v-for="(service, index) in review.services"
                            :key="index"
                            class="grid gap-2.5 py-3.5 first:pt-1 last:pb-1"
                            data-testid="review-service"
                        >
                            <h3 class="font-medium">{{ service.name }}</h3>
                            <dl
                                class="grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3"
                            >
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Quantity
                                    </dt>
                                    <dd>
                                        {{ qty(service.quantity) }}
                                        {{ service.unit ?? '' }}
                                    </dd>
                                </div>
                                <div class="sm:col-span-2">
                                    <dt class="text-xs text-muted-foreground">
                                        Instruction
                                    </dt>
                                    <dd class="break-words">
                                        {{ service.instruction || '—' }}
                                    </dd>
                                </div>
                            </dl>
                        </article>
                    </div>
                </section>

                <details
                    v-if="withdrawnCount"
                    :class="soft"
                    class="text-muted-foreground"
                    data-testid="review-withdrawn"
                >
                    <summary class="cursor-pointer font-medium text-foreground">
                        Withdrawn lines ({{ withdrawnCount }})
                    </summary>
                    <ul class="mt-2 list-disc pl-5">
                        <li
                            v-for="name in [
                                ...review.withdrawn.medicines,
                                ...review.withdrawn.services,
                            ]"
                            :key="name"
                        >
                            {{ name }}
                        </li>
                    </ul>
                </details>
            </div>
        </div>
    </main>
</template>
