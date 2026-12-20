<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { Check, TriangleAlert } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import BoardDialogFrame from '@/components/board/BoardDialogFrame.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import OperationalSelect from '@/components/ui/select/OperationalSelect.vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { readingComplete, tidyReading } from '@/lib/triage-reading';
import {
    READING_NAMES,
    loweringRefusal,
    rank,
    readingNames,
    suggest,
    zoneToConfirm,
} from '@/lib/triage-zone';
import type { AgeBand, TriageLimit, TriageZone } from '@/lib/triage-zone';
import type RegistrationBoardPage from '@/pages/Registration/Index.vue';

// TRI-1b: the Classic triage form. The server decides every save; this page shows the CA the zone the approved
// guideline suggests as the readings are typed, and why a lower zone may not be possible yet (owner rule 1).
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Patient Registration', href: '/registration?tab=triage' },
            { title: 'Triage', href: '/registration?tab=triage' },
        ],
    },
});

type Option = { value: string; label: string };
type Sign = { code: string; label: string };
const props = defineProps<{
    visit: {
        visitNumber: string;
        patientName: string;
        patientNumber: string;
        queueNumber: string | null;
        queueStatus: string | null;
        priority: string;
    };
    branchId: number;
    readOnly: string | null;
    expected: {
        visitLockVersion: number;
        queueLockVersion: number | null;
        latestTriageId: number | null;
        guidelineVersionId: number | null;
    };
    ageBand: AgeBand | null;
    guideline: {
        versionNumber: number;
        childAgeLimitYears: number;
        redFlags: Sign[];
        yellowSigns: Sign[];
        limits: TriageLimit[];
    } | null;
    latest: {
        sequence: number;
        readings: Record<string, string | null>;
        chosenZone: TriageZone | null;
        recordedAt: string;
        recordedBy: string | null;
    } | null;
    lowering: {
        previousZone: TriageZone | null;
        hasEarlierTriage: boolean;
        hadRedFlag: boolean;
        readingsToRetake: string[];
    };
    lowerReasons: Option[];
    higherReasons: Option[];
    // CL3: the queue board's patient details (Q-16c), opened and audited by the server for the same people.
    patient: {
        ageYears: number | null;
        sex: string;
        allergyStatus: string;
        allergies: string[];
        lastVisit: { visitNumber: string; on: string | null } | null;
        coverageLabel: string;
        memberReference: string | null;
        reason: string | null;
    } | null;
    /** Clinic operation build (20 Dec 2026): the Registration board behind the pop-up (deferred). */
    board?: InstanceType<typeof RegistrationBoardPage>['$props'] | null;
}>();

// max and places only shape typing on this page (owner, 7 Dec 2026): a reading cannot run to thousands, and the cursor
// moves on once a reading cannot take another digit. The server's own limits are unchanged.
const fields = [
    {
        key: 'systolic_bp',
        label: 'Systolic BP',
        unit: 'mmHg',
        max: 300,
        places: 0,
    },
    {
        key: 'diastolic_bp',
        label: 'Diastolic BP',
        unit: 'mmHg',
        max: 200,
        places: 0,
    },
    { key: 'pulse_bpm', label: 'Pulse', unit: 'bpm', max: 250, places: 0 },
    {
        key: 'temperature_celsius',
        label: 'Temperature',
        unit: '°C',
        max: 45,
        places: 1,
    },
    { key: 'spo2_percent', label: 'SpO2', unit: '%', max: 100, places: 0 },
    { key: 'weight_kg', label: 'Weight', unit: 'kg', max: 300, places: 1 },
    { key: 'height_cm', label: 'Height', unit: 'cm', max: 250, places: 1 },
] as const;
type Field = (typeof fields)[number]['key'];

const form = useForm({
    expected_branch_id: props.branchId,
    visit_lock_version: props.expected.visitLockVersion,
    queue_lock_version: props.expected.queueLockVersion,
    expected_latest_triage_id: props.expected.latestTriageId,
    expected_guideline_version_id: props.expected.guidelineVersionId,
    systolic_bp: '',
    diastolic_bp: '',
    pulse_bpm: '',
    temperature_celsius: '',
    spo2_percent: '',
    weight_kg: '',
    height_cm: '',
    red_flag_codes: [] as string[],
    yellow_sign_codes: [] as string[],
    chosen_zone: null as TriageZone | null,
    override_reason_code: null as string | null,
    idempotency_key: crypto.randomUUID(),
});
// A refused save comes back with the current versions; the readings the CA typed stay in the form.
watch(
    () => props.expected,
    (expected) => {
        form.visit_lock_version = expected.visitLockVersion;
        form.queue_lock_version = expected.queueLockVersion;
        form.expected_latest_triage_id = expected.latestTriageId;
        form.expected_guideline_version_id = expected.guidelineVersionId;
    },
);

const readings = computed<Record<string, string>>(() =>
    Object.fromEntries(fields.map((f) => [f.key, form[f.key]])),
);
const assessment = computed(() =>
    props.guideline && props.ageBand
        ? suggest(
              readings.value,
              form.red_flag_codes,
              form.yellow_sign_codes,
              props.ageBand,
              props.guideline.limits,
          )
        : null,
);
const context = computed(() =>
    assessment.value
        ? {
              suggested: assessment.value.zone,
              crossed: assessment.value.crossed,
              readings: readings.value,
              redFlags: form.red_flag_codes,
              ...props.lowering,
          }
        : null,
);
const offered = computed(() =>
    context.value ? zoneToConfirm(context.value) : null,
);
const zoneTouched = ref(false);
watch(
    offered,
    (value) => {
        if (value && !zoneTouched.value) {
            form.chosen_zone = value.zone;
        }
    },
    { immediate: true },
);
const choose = (zone: TriageZone) => {
    zoneTouched.value = true;
    form.chosen_zone = zone;
};
const resetZone = () => {
    zoneTouched.value = false;
    form.chosen_zone = offered.value?.zone ?? null;
};
const direction = computed(() => {
    if (!assessment.value || !form.chosen_zone) {
        return 0;
    }

    return Math.sign(rank(form.chosen_zone) - rank(assessment.value.zone));
});
// A zone the form holds above the suggestion (owner rule 1) is not the CA's override, so no reason is asked.
const reasonOptions = computed(() =>
    !zoneTouched.value && direction.value > 0
        ? []
        : direction.value < 0
          ? props.lowerReasons
          : direction.value > 0
            ? props.higherReasons
            : [],
);
watch(direction, () => {
    if (
        !reasonOptions.value.some((o) => o.value === form.override_reason_code)
    ) {
        form.override_reason_code = null;
    }
});
const refusal = computed(() =>
    context.value && form.chosen_zone
        ? loweringRefusal(form.chosen_zone, context.value)
        : null,
);
const tellDoctor = computed(
    () =>
        props.ageBand === 'child' &&
        assessment.value?.crossed.temperature_celsius?.direction ===
            'very_high',
);
const missingNames = computed(() =>
    fields
        .filter((f) => readings.value[f.key].trim() === '')
        .map((f) => READING_NAMES[f.key]),
);
const zoneLabel = (zone: TriageZone) =>
    zone.charAt(0).toUpperCase() + zone.slice(1);
const zoneTone = (zone: TriageZone) =>
    ({ green: 'success', yellow: 'warning', red: 'danger' })[zone] as
        'success' | 'warning' | 'danger';
// Design review (Daniel, 20 Nov): a zone always shows as a coloured dot plus its word, never colour alone.
const zoneDot = (zone: TriageZone) =>
    ({ green: 'bg-success', yellow: 'bg-warning', red: 'bg-destructive' })[
        zone
    ];
const crossedZone = (key: Field) =>
    assessment.value?.crossed[key]?.zone ?? null;
const crossedText = (key: Field) => {
    const c = assessment.value?.crossed[key];

    if (!c) {
        return null;
    }

    return `${zoneLabel(c.zone)} · ${c.direction === 'very_high' ? 'Very high' : 'Very low'} · past the ${c.zone} limit`;
};
// Why the suggestion cannot be saved yet, naming the readings that hold it (owner rule 1).
const heldReason = computed(() => {
    if (!offered.value?.heldBy || !assessment.value) {
        return null;
    }

    if (props.lowering.hadRedFlag || form.red_flag_codes.length > 0) {
        return 'not allowed: a red flag was ticked at this visit';
    }

    const suggested = assessment.value.zone;
    const blocking = props.lowering.readingsToRetake.filter((field) => {
        const value = readings.value[field] ?? '';
        const crossed = assessment.value?.crossed[field];

        return (
            value.trim() === '' ||
            (crossed !== undefined && rank(crossed.zone) > rank(suggested))
        );
    });

    if (blocking.length === 0) {
        return 'not allowed yet';
    }

    return `not allowed until the ${readingNames(blocking).toLowerCase()} ${blocking.length > 1 ? 'are' : 'is'} retaken`;
});
const errorFor = (key: string) => (form.errors as Record<string, string>)[key];
const generalError = computed(
    () =>
        errorFor('lock_version') ||
        errorFor('triage') ||
        errorFor('expected_guideline_version_id') ||
        errorFor('expected_branch_id') ||
        errorFor('idempotency_key') ||
        errorFor('red_flag_codes') ||
        errorFor('yellow_sign_codes'),
);
// CL3 (Daniel, 29 Nov): "36 years · sex not recorded", and the allergy line shown on a phone before the readings.
const ageSex = computed(() => {
    if (!props.patient) {
        return null;
    }

    const age =
        props.patient.ageYears === null
            ? 'Age unknown'
            : `${props.patient.ageYears} years`;
    const sex =
        props.patient.sex === 'unknown'
            ? 'sex not recorded'
            : props.patient.sex;

    return `${age} · ${sex}`;
});

// Page review 15 (owner, 7 Dec 2026): layout C, each reading a tile (blood pressure one tile of two), and one zone card
// in the suggested zone's colour holding the zone choice and Save, kept in view while the readings are typed.
const tiles: Array<{ label: string; unit: string; parts: Field[] }> = [
    {
        label: 'Blood pressure',
        unit: 'mmHg',
        parts: ['systolic_bp', 'diastolic_bp'],
    },
    { label: 'Pulse', unit: 'bpm', parts: ['pulse_bpm'] },
    { label: 'Temperature', unit: '°C', parts: ['temperature_celsius'] },
    { label: 'SpO2', unit: '%', parts: ['spo2_percent'] },
    { label: 'Weight', unit: 'kg', parts: ['weight_kg'] },
    { label: 'Height', unit: 'cm', parts: ['height_cm'] },
];
const fieldFor = (key: Field) => fields.find((f) => f.key === key)!;
const tileZone = (parts: Field[]) =>
    parts
        .map((key) => crossedZone(key))
        .reduce<TriageZone | null>(
            (worst, zone) =>
                zone && (!worst || rank(zone) > rank(worst)) ? zone : worst,
            null,
        );
// The reading saved at the last triage, so a retake shows what it was.
const earlier = (key: Field) => props.latest?.readings[key] ?? null;
// Owner, 7 Dec 2026: no outlined boxes; state shows as a soft tint, not a border.
const zoneWash = (zone: TriageZone) =>
    ({
        green: 'bg-success-wash text-success',
        yellow: 'bg-warning-wash text-warning-strong',
        red: 'bg-destructive/10 text-destructive dark:bg-destructive/20',
    })[zone];
// The chosen zone in the segmented control: the shared sliding pill, in the zone's own colour.
const ZONES: TriageZone[] = ['green', 'yellow', 'red'];
const zonePill = (zone: TriageZone) =>
    ({ green: 'bg-success', yellow: 'bg-warning', red: 'bg-destructive' })[
        zone
    ];
const zoneOnPill = (zone: TriageZone) =>
    ({
        green: 'text-success-foreground',
        yellow: 'text-warning-foreground',
        red: 'text-destructive-foreground',
    })[zone];
const typeReading = (key: Field, event: Event) => {
    const input = event.target as HTMLInputElement;
    const value = tidyReading(input.value, fieldFor(key));
    input.value = value;
    form[key] = value;

    if (
        (event as InputEvent).inputType?.startsWith('insert') &&
        readingComplete(value, fieldFor(key))
    ) {
        const next = fields[fields.findIndex((f) => f.key === key) + 1];
        const nextInput = next
            ? (document.getElementById(
                  `triage-${next.key}`,
              ) as HTMLInputElement | null)
            : null;
        nextInput?.focus();
        nextInput?.select();
    }
};
// The whole tile is the field: a tap anywhere on it puts the cursor in its first reading.
const focusTile = (event: MouseEvent, parts: Field[]) => {
    if (!(event.target instanceof HTMLInputElement)) {
        document.getElementById(`triage-${parts[0]}`)?.focus();
    }
};
// One line under the suggested zone saying what put it there.
const zoneWhy = computed(() => {
    const result = assessment.value;

    if (!result) {
        return '';
    }

    if (form.red_flag_codes.length > 0) {
        return 'A red flag is ticked.';
    }

    const crossed = fields
        .map((f) => f.key)
        .filter((key) => result.crossed[key]?.zone === result.zone);

    if (crossed.length > 0) {
        return `${readingNames(crossed)} past the ${result.zone} limit.`;
    }

    if (result.zone === 'yellow' && form.yellow_sign_codes.length > 0) {
        return 'A yellow sign is ticked.';
    }

    return missingNames.value.length === fields.length
        ? 'No readings entered yet.'
        : 'The readings entered are within limits.';
});
// Until a reading or a sign is entered the card stays neutral, so an empty form never looks like a green patient.
const anythingEntered = computed(
    () =>
        missingNames.value.length < fields.length ||
        form.red_flag_codes.length > 0 ||
        form.yellow_sign_codes.length > 0,
);
const reasonSelectOptions = computed(() => [
    { value: '', label: 'Choose a reason', disabled: true },
    ...reasonOptions.value,
]);
const reasonValue = computed({
    get: () => form.override_reason_code ?? '',
    set: (value: string | number) => {
        form.override_reason_code = value === '' ? null : String(value);
    },
});

// Round 2 B (owner, 9 Dec 2026): the branch joins the description, so PageHeader shows no separate branch line.
const branchName = computed(
    () =>
        (
            usePage().props.branchContext as
                { active?: { name?: string } } | undefined
        )?.active?.name ?? null,
);
const submit = () => {
    form.transform((data) => ({
        ...data,
        ...Object.fromEntries(
            fields.map((f) => [
                f.key,
                data[f.key].trim() === '' ? null : data[f.key].trim(),
            ]),
        ),
    })).post(`/visits/${props.visit.visitNumber}/triage`, {
        preserveScroll: true,
        // A new key once this save succeeded, so a page restored from history never reuses it; a refusal keeps it.
        onSuccess: () => {
            form.idempotency_key = crypto.randomUUID();
        },
    });
};
</script>

<template>
    <Head title="Triage" />
    <BoardDialogFrame
        :board="board"
        close-href="/registration"
        width="1080px"
    />
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 pt-5 pb-10 sm:px-6 lg:px-8 lg:pt-6"
    >
        <PageHeader
            :title="visit.patientName"
            :description="`Triage · ${visit.queueNumber ? `${visit.queueNumber} · ` : ''}${visit.patientNumber}${ageSex ? ` · ${ageSex}` : ''}${branchName ? ` · ${branchName}` : ''}`"
        >
            <template #back>
                <BackLink href="/registration" label="Registration board" />
            </template>
            <!-- Round 2 B (owner, 9 Dec 2026): the suggested zone, the zone to save and Save triage in the dark island. -->
            <template v-if="!readOnly" #actions>
                <div
                    data-testid="triage-island"
                    class="flex max-w-full flex-wrap items-center gap-x-3 gap-y-1 rounded-[26px] bg-[#1c1c1e] py-1 pr-1 pl-4 text-[13px] text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 max-sm:w-full max-sm:justify-between sm:min-h-11 dark:bg-[#2c2c2e]"
                >
                    <span
                        v-if="assessment && form.chosen_zone"
                        class="flex items-center gap-1.5 whitespace-nowrap"
                        ><span
                            aria-hidden="true"
                            class="size-2.5 shrink-0 rounded-full"
                            :class="zoneDot(assessment.zone)"
                        />Suggested {{ zoneLabel(assessment.zone) }}</span
                    >
                    <span v-else class="text-white/70">Readings only</span>
                    <fieldset
                        v-if="assessment && form.chosen_zone"
                        class="max-sm:w-full"
                    >
                        <legend class="sr-only">Zone to save</legend>
                        <div
                            class="relative grid grid-cols-3 rounded-full bg-white/10 p-0.5"
                        >
                            <SlidingPill
                                :pill-class="
                                    form.chosen_zone
                                        ? `shadow-sm ${zonePill(form.chosen_zone)}`
                                        : undefined
                                "
                            />
                            <button
                                v-for="zone in ZONES"
                                :key="zone"
                                type="button"
                                class="relative flex h-11 items-center justify-center gap-1.5 rounded-full px-3 text-[13px] font-medium transition-colors duration-300 focus-visible:ring-2 focus-visible:ring-ring/50 focus-visible:outline-none lg:h-9"
                                :class="
                                    form.chosen_zone === zone
                                        ? zoneOnPill(zone)
                                        : 'text-white/70 hover:text-white'
                                "
                                :aria-pressed="form.chosen_zone === zone"
                                @click="choose(zone)"
                            >
                                <Check
                                    v-if="form.chosen_zone === zone"
                                    aria-hidden="true"
                                    class="size-4 shrink-0"
                                />
                                <span
                                    v-else
                                    aria-hidden="true"
                                    class="size-2.5 shrink-0 rounded-full"
                                    :class="zoneDot(zone)"
                                />
                                {{ zoneLabel(zone) }}
                            </button>
                        </div>
                    </fieldset>
                    <Button
                        type="submit"
                        form="triage-form"
                        class="h-11 shrink-0 rounded-full px-5 max-lg:hidden lg:h-9"
                        :disabled="form.processing || Boolean(refusal)"
                    >
                        {{ form.processing ? 'Saving…' : 'Save triage' }}
                    </Button>
                </div>
            </template>
        </PageHeader>

        <p
            v-if="readOnly"
            role="status"
            class="rounded-2xl bg-warning-wash px-4 py-3 text-sm text-warning-strong"
        >
            {{ readOnly }}
        </p>

        <!-- Round 2 B: the patient's allergies, reason, coverage, last visit and last triage in one strip. -->
        <section
            class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl bg-card px-5 py-3 text-sm shadow-card dark:ring-1 dark:ring-white/10"
            aria-labelledby="triage-patient-heading"
            data-testid="triage-patient-card"
        >
            <h2 id="triage-patient-heading" class="sr-only">Patient details</h2>
            <template v-if="patient">
                <span class="inline-flex items-center gap-1.5"
                    ><span class="text-muted-foreground">Allergies</span>
                    <span data-testid="triage-patient-allergies">
                        <span
                            v-if="patient.allergies.length > 0"
                            class="inline-flex items-start gap-1 font-semibold text-destructive"
                            ><TriangleAlert
                                aria-hidden="true"
                                class="mt-0.5 size-4 shrink-0"
                            />{{ patient.allergies.join(', ') }}</span
                        >
                        <template
                            v-else-if="
                                patient.allergyStatus === 'no_known_allergies'
                            "
                            >None known</template
                        >
                        <StatusBadge
                            v-else
                            status="unknown"
                            tone="warning"
                            label="Not yet reviewed"
                        /> </span
                ></span>
                <span
                    ><span class="text-muted-foreground">Reason</span>
                    {{ patient.reason ?? 'None given' }}</span
                >
                <span
                    ><span class="text-muted-foreground">Coverage</span>
                    {{ patient.coverageLabel
                    }}<span v-if="patient.memberReference">
                        · {{ patient.memberReference }}</span
                    ></span
                >
                <span
                    ><span class="text-muted-foreground">Last visit</span>
                    {{
                        patient.lastVisit
                            ? `${patient.lastVisit.visitNumber}${patient.lastVisit.on ? ` on ${patient.lastVisit.on}` : ''}`
                            : 'No earlier visit'
                    }}</span
                >
            </template>
            <span
                class="inline-flex flex-wrap items-center gap-1.5"
                data-testid="triage-latest"
                ><span class="text-muted-foreground">Last triage</span>
                <template v-if="latest"
                    ><StatusBadge
                        v-if="latest.chosenZone"
                        status="zone"
                        :tone="zoneTone(latest.chosenZone)"
                        :label="`${zoneLabel(latest.chosenZone)} zone`"
                    /><span
                        >save {{ latest.sequence }} · {{ latest.recordedAt
                        }}<template v-if="latest.recordedBy">
                            · {{ latest.recordedBy }}</template
                        ></span
                    ></template
                ><template v-else>None for this visit</template></span
            >
            <span class="text-[12.5px] text-muted-foreground lg:ml-auto">{{
                guideline
                    ? `Triage guideline v${guideline.versionNumber}`
                    : 'Readings only (no guideline approved)'
            }}</span>
        </section>

        <p
            v-if="!readOnly && !guideline"
            class="rounded-2xl bg-card-quiet px-4 py-3 text-sm text-muted-foreground"
        >
            No triage guideline is approved yet, so triage records the readings
            only and suggests no zone.
        </p>

        <form
            v-if="!readOnly"
            id="triage-form"
            class="flex flex-col gap-4"
            aria-labelledby="triage-form-heading"
            novalidate
            @submit.prevent="submit"
        >
            <h2 id="triage-form-heading" class="sr-only">Readings</h2>
            <fieldset>
                <legend class="sr-only">Readings</legend>
                <!-- Each reading a tile; the tile takes the colour of a limit its reading crossed. -->
                <div
                    class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-[minmax(0,1.5fr)_repeat(5,minmax(0,1fr))]"
                    data-testid="triage-reading-tiles"
                >
                    <div
                        v-for="tile in tiles"
                        :key="tile.label"
                        class="flex min-w-0 cursor-text flex-col gap-1 rounded-2xl p-4 shadow-card transition-shadow focus-within:ring-2 focus-within:ring-primary/40 dark:ring-1 dark:ring-white/5"
                        :class="[
                            tile.parts.length > 1
                                ? 'col-span-2 sm:col-span-1'
                                : '',
                            tileZone(tile.parts)
                                ? zoneWash(tileZone(tile.parts)!)
                                : 'bg-card',
                        ]"
                        @click="focusTile($event, tile.parts)"
                    >
                        <span
                            class="text-[12.5px] font-medium text-muted-foreground"
                            >{{ tile.label }}</span
                        >
                        <div class="flex items-baseline gap-1.5">
                            <template
                                v-for="(key, index) in tile.parts"
                                :key="key"
                            >
                                <span
                                    v-if="index > 0"
                                    aria-hidden="true"
                                    class="text-[26px] font-light text-muted-foreground"
                                    >/</span
                                >
                                <label :for="`triage-${key}`" class="sr-only"
                                    >{{ fieldFor(key).label }} ({{
                                        fieldFor(key).unit
                                    }})</label
                                >
                                <input
                                    :id="`triage-${key}`"
                                    :value="form[key]"
                                    :inputmode="
                                        fieldFor(key).places
                                            ? 'decimal'
                                            : 'numeric'
                                    "
                                    :maxlength="
                                        String(fieldFor(key).max).length +
                                        (fieldFor(key).places
                                            ? fieldFor(key).places + 1
                                            : 0)
                                    "
                                    @input="typeReading(key, $event)"
                                    autocomplete="off"
                                    :placeholder="
                                        tile.parts.length > 1
                                            ? index === 0
                                                ? 'Sys'
                                                : 'Dia'
                                            : '—'
                                    "
                                    class="h-11 w-full min-w-0 bg-transparent p-0 text-[30px] leading-none font-semibold tracking-tight tabular-nums outline-none placeholder:font-normal placeholder:text-muted-foreground"
                                    :class="[
                                        tile.parts.length > 1
                                            ? 'max-w-[4.5ch] placeholder:text-[18px]'
                                            : '',
                                        crossedZone(key) === 'red'
                                            ? 'text-destructive'
                                            : crossedZone(key) === 'yellow'
                                              ? 'text-warning-strong'
                                              : 'text-foreground',
                                    ]"
                                    :aria-invalid="
                                        errorFor(key) ? 'true' : undefined
                                    "
                                    :aria-describedby="`triage-${key}-note`"
                                />
                            </template>
                        </div>
                        <p
                            v-for="key in tile.parts"
                            :id="`triage-${key}-note`"
                            :key="key"
                            class="flex items-start gap-1.5 text-xs leading-4 empty:hidden"
                        >
                            <template v-if="crossedText(key)"
                                ><span
                                    aria-hidden="true"
                                    class="mt-[3px] size-2.5 shrink-0 rounded-full"
                                    :class="zoneDot(crossedZone(key)!)"
                                /><span
                                    class="font-semibold"
                                    :class="
                                        crossedZone(key) === 'red'
                                            ? 'text-destructive'
                                            : 'text-warning-strong'
                                    "
                                    >{{ crossedText(key) }}</span
                                ></template
                            ><template
                                v-else-if="
                                    lowering.readingsToRetake.includes(key)
                                "
                                ><span
                                    aria-hidden="true"
                                    class="mt-[3px] size-2.5 shrink-0 rounded-full bg-warning"
                                /><span
                                    class="font-semibold text-warning-strong"
                                    >Retake: this reading crossed a limit
                                    earlier<template v-if="earlier(key)"
                                        >, it was {{ earlier(key) }}</template
                                    ></span
                                ></template
                            ><template v-else-if="earlier(key)"
                                ><span class="text-muted-foreground"
                                    >Earlier {{ earlier(key) }}
                                    {{ fieldFor(key).unit }}</span
                                ></template
                            >
                        </p>
                        <InputError
                            v-for="key in tile.parts"
                            :key="`${key}-error`"
                            :message="errorFor(key)"
                        />
                    </div>
                </div>
                <p class="mt-2 text-[12px] text-muted-foreground">
                    No reading is required. A blank reading never counts as
                    normal.
                </p>
            </fieldset>
            <div
                class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_360px]"
            >
                <div
                    v-if="
                        guideline &&
                        (guideline.redFlags.length ||
                            guideline.yellowSigns.length)
                    "
                    class="grid gap-5 rounded-2xl bg-card p-5 shadow-card md:grid-cols-2 dark:ring-1 dark:ring-white/10"
                >
                    <fieldset v-if="guideline.redFlags.length">
                        <legend class="text-[13px] font-semibold">
                            Red flags
                        </legend>
                        <p class="mb-2 text-[12.5px] text-muted-foreground">
                            Any red flag puts the patient in the red zone.
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="sign in guideline.redFlags"
                                :key="sign.code"
                                class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full px-3.5 py-2 text-[13px] transition-colors has-[input:focus-visible]:ring-2 has-[input:focus-visible]:ring-ring/50 lg:min-h-9"
                                :class="
                                    form.red_flag_codes.includes(sign.code)
                                        ? 'bg-destructive/10 font-semibold text-destructive dark:bg-destructive/20'
                                        : 'bg-muted/60 text-foreground hover:bg-muted'
                                "
                                ><input
                                    v-model="form.red_flag_codes"
                                    type="checkbox"
                                    :value="sign.code"
                                    class="sr-only"
                                /><Check
                                    v-if="
                                        form.red_flag_codes.includes(sign.code)
                                    "
                                    aria-hidden="true"
                                    class="size-3.5 shrink-0"
                                /><span>{{ sign.label }}</span></label
                            >
                        </div>
                    </fieldset>
                    <fieldset v-if="guideline.yellowSigns.length">
                        <legend class="text-[13px] font-semibold">
                            Yellow signs
                        </legend>
                        <p class="mb-2 text-[12.5px] text-muted-foreground">
                            A yellow sign puts the patient at least in the
                            yellow zone.
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="sign in guideline.yellowSigns"
                                :key="sign.code"
                                class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full px-3.5 py-2 text-[13px] transition-colors has-[input:focus-visible]:ring-2 has-[input:focus-visible]:ring-ring/50 lg:min-h-9"
                                :class="
                                    form.yellow_sign_codes.includes(sign.code)
                                        ? 'bg-warning-wash font-semibold text-warning-strong'
                                        : 'bg-muted/60 text-foreground hover:bg-muted'
                                "
                                ><input
                                    v-model="form.yellow_sign_codes"
                                    type="checkbox"
                                    :value="sign.code"
                                    class="sr-only"
                                /><Check
                                    v-if="
                                        form.yellow_sign_codes.includes(
                                            sign.code,
                                        )
                                    "
                                    aria-hidden="true"
                                    class="size-3.5 shrink-0"
                                /><span>{{ sign.label }}</span></label
                            >
                        </div>
                    </fieldset>
                </div>
                <section
                    class="rounded-2xl p-5 shadow-card transition-colors lg:col-start-2 dark:ring-1 dark:ring-white/10"
                    :class="
                        assessment && anythingEntered
                            ? zoneWash(assessment.zone)
                            : 'bg-card'
                    "
                    aria-labelledby="triage-zone-heading"
                    data-testid="triage-zone-card"
                >
                    <template v-if="assessment && form.chosen_zone">
                        <h2
                            id="triage-zone-heading"
                            class="text-[12.5px] font-medium"
                        >
                            Suggested zone
                        </h2>
                        <p
                            class="mt-0.5 flex items-center gap-2 text-[26px] leading-tight font-semibold"
                            aria-live="polite"
                        >
                            <span
                                aria-hidden="true"
                                class="size-3.5 shrink-0 rounded-full"
                                :class="zoneDot(assessment.zone)"
                            />{{ zoneLabel(assessment.zone) }}
                        </p>
                        <p class="mt-1 text-[12.5px]">{{ zoneWhy }}</p>
                        <p
                            v-if="heldReason"
                            class="mt-1 text-[12px] opacity-90"
                        >
                            Lower zone {{ heldReason }}
                        </p>
                        <div
                            v-if="offered?.heldBy"
                            role="status"
                            class="mt-3 flex gap-2 rounded-xl bg-card/80 px-3 py-2.5 text-[12.5px] text-warning-strong"
                        >
                            <TriangleAlert
                                aria-hidden="true"
                                class="mt-0.5 size-4 shrink-0"
                            />
                            <div>
                                <p class="font-semibold">
                                    Held at
                                    {{ zoneLabel(offered.zone) }}
                                </p>
                                <p class="mt-0.5">
                                    {{ offered.heldBy }}
                                </p>
                            </div>
                        </div>
                        <button
                            v-if="zoneTouched"
                            type="button"
                            class="mt-2 min-h-11 text-[12.5px] font-medium text-link underline lg:min-h-0"
                            @click="resetZone"
                        >
                            Use the suggested zone
                        </button>
                        <div
                            v-if="reasonOptions.length"
                            class="mt-3 grid gap-1.5 text-foreground"
                        >
                            <span
                                id="triage-reason-label"
                                class="text-[13px] font-medium"
                            >
                                {{
                                    direction < 0
                                        ? 'Reason for a lower zone (required)'
                                        : 'Reason for a higher zone (optional)'
                                }}
                            </span>
                            <OperationalSelect
                                id="triage-reason"
                                v-model="reasonValue"
                                :options="reasonSelectOptions"
                                label="Reason"
                                labelledby="triage-reason-label"
                                describedby="triage-zone-error"
                                :invalid="
                                    Boolean(errorFor('override_reason_code'))
                                "
                            />
                        </div>
                        <p
                            v-if="refusal"
                            aria-live="polite"
                            class="mt-3 rounded-xl bg-card/80 px-3 py-2.5 text-[12.5px] text-destructive"
                        >
                            {{ refusal }}
                        </p>
                        <InputError
                            id="triage-zone-error"
                            :message="
                                errorFor('chosen_zone') ||
                                errorFor('override_reason_code')
                            "
                        />
                    </template>
                    <template v-else>
                        <h2
                            id="triage-zone-heading"
                            class="text-[15px] font-semibold"
                        >
                            Zone
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Readings only (no guideline approved).
                        </p>
                    </template>
                    <p
                        v-if="tellDoctor"
                        role="alert"
                        class="mt-3 rounded-xl bg-card/80 px-3 py-2.5 text-sm font-semibold text-destructive"
                    >
                        Tell the doctor now
                    </p>
                    <p
                        v-if="missingNames.length"
                        class="mt-3 text-[12.5px] opacity-90"
                        :title="`Not entered: ${missingNames.join(', ')}`"
                    >
                        {{ missingNames.length }} of
                        {{ fields.length }} readings blank
                    </p>
                    <InputError class="mt-2" :message="generalError" />
                </section>
            </div>
        </form>
        <!-- On a phone the zone card sits below the readings, so the zone and Save stay pinned to the bottom. -->
        <div
            v-if="!readOnly"
            class="sticky bottom-0 z-10 -mx-4 -mb-10 flex items-center gap-3 bg-card/95 px-4 py-3 shadow-[0_-4px_16px_rgb(0_0_0/0.06)] backdrop-blur sm:-mx-6 sm:px-6 lg:hidden"
            data-testid="triage-phone-save"
        >
            <span
                v-if="assessment && form.chosen_zone && anythingEntered"
                class="flex items-center gap-1.5 text-sm font-semibold"
                ><span
                    aria-hidden="true"
                    class="size-2.5 shrink-0 rounded-full"
                    :class="zoneDot(form.chosen_zone)"
                />{{ zoneLabel(form.chosen_zone) }} zone</span
            >
            <Button
                type="submit"
                form="triage-form"
                class="ml-auto h-11"
                :disabled="form.processing || Boolean(refusal)"
            >
                {{ form.processing ? 'Saving…' : 'Save triage' }}
            </Button>
        </div>
    </main>
</template>
