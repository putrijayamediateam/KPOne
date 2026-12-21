<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ChevronDown, TriangleAlert, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import BoardDialogFrame from '@/components/board/BoardDialogFrame.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import OperationalSelect from '@/components/ui/select/OperationalSelect.vue';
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

    return `${zoneLabel(c.zone)} · ${c.direction === 'very_high' ? 'Very high' : 'Very low'}`;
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
// Clinic operation build (owner, 21 Dec 2026, "triage tak sama popupnya"): the pop-up follows the prototype: "31 F".
const ageSex = computed(() => {
    if (!props.patient) {
        return null;
    }

    const age =
        props.patient.ageYears === null ? '' : `${props.patient.ageYears}`;
    const sex =
        props.patient.sex === 'unknown'
            ? ''
            : props.patient.sex.charAt(0).toUpperCase();

    return [age, sex].filter(Boolean).join(' ') || null;
});
const fieldLabel = (key: Field) => {
    const f = fieldFor(key);

    return f.key === 'systolic_bp' ||
        f.key === 'diastolic_bp' ||
        f.key === 'pulse_bpm'
        ? f.label
        : `${f.label} (${f.unit})`;
};
const fieldFor = (key: Field) => fields.find((f) => f.key === key)!;
// The reading saved at the last triage, so a retake shows what it was.
const earlier = (key: Field) => props.latest?.readings[key] ?? null;
// Owner, 7 Dec 2026: state shows as a soft tint.
const zoneWash = (zone: TriageZone) =>
    ({
        green: 'bg-success-wash text-success',
        yellow: 'bg-warning-wash text-warning-strong',
        red: 'bg-destructive/10 text-destructive dark:bg-destructive/20',
    })[zone];
// Red flags and yellow signs: a field like the prototype's select that opens a list, since more than one can be ticked.
const signGroups = computed(() =>
    props.guideline
        ? [
              {
                  key: 'red_flag_codes' as const,
                  label: 'Red flags (any one = Red)',
                  signs: props.guideline.redFlags,
              },
              {
                  key: 'yellow_sign_codes' as const,
                  label: 'Yellow signs',
                  signs: props.guideline.yellowSigns,
              },
          ].filter((g) => g.signs.length > 0)
        : [],
);
const signSummary = (
    key: 'red_flag_codes' | 'yellow_sign_codes',
    signs: Sign[],
) =>
    signs
        .filter((sign) => form[key].includes(sign.code))
        .map((sign) => sign.label)
        .join(', ') || 'None';
// Zone to save: "Use the suggested zone" until the CA picks one, as in the prototype.
const zoneSelectOptions = computed(() => [
    {
        value: '',
        label: 'Use the suggested zone',
    },
    ...(['green', 'yellow', 'red'] as TriageZone[]).map((zone) => ({
        value: zone,
        label: zoneLabel(zone),
    })),
]);
const zoneValue = computed({
    get: () => (zoneTouched.value ? (form.chosen_zone ?? '') : ''),
    set: (value: string | number) => {
        if (value === '') {
            resetZone();
        } else {
            choose(value as TriageZone);
        }
    },
});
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
    <BoardDialogFrame :board="board" close-href="/registration" width="640px" />
    <!-- Clinic operation build (owner, 21 Dec 2026): the triage pop-up as in the prototype: back to the visit, the readings
    as labelled fields four to a row, red flags and yellow signs, the suggested zone, Zone to save, a help line and the
    buttons at the bottom. The rules are unchanged: the server decides every save. -->
    <main
        class="relative flex w-full flex-col gap-3 p-5 text-[13px]"
        data-testid="triage-dialog"
    >
        <Link
            href="/registration"
            aria-label="Close"
            class="absolute top-4 right-4 inline-flex size-8 items-center justify-center rounded-full bg-muted text-muted-foreground hover:text-foreground"
            ><X class="size-4" aria-hidden="true"
        /></Link>
        <header class="pr-10">
            <Link
                :href="`/visits/${encodeURIComponent(visit.visitNumber)}`"
                class="mb-1 inline-flex items-center gap-1 text-[13px] font-medium text-primary hover:underline"
                data-testid="triage-back-to-visit"
                ><ArrowLeft class="size-3.5" aria-hidden="true" />Back to Visit
                {{ visit.queueNumber ?? visit.visitNumber }}</Link
            >
            <h1 class="text-lg font-bold">
                Triage<template v-if="visit.queueNumber">
                    · {{ visit.queueNumber }}</template
                >
                · {{ visit.patientName }}
            </h1>
            <p class="text-muted-foreground">
                {{ visit.patientNumber
                }}<template v-if="ageSex"> · {{ ageSex }}</template
                ><template v-if="patient?.reason">
                    · {{ patient.reason }}</template
                >
            </p>
            <!-- The patient's allergies, coverage and last visit stay in view, on one quiet line. -->
            <p
                v-if="patient"
                class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-[12.5px] text-muted-foreground"
                data-testid="triage-patient-card"
            >
                <span class="inline-flex items-center gap-1"
                    >Allergies
                    <span data-testid="triage-patient-allergies">
                        <span
                            v-if="patient.allergies.length > 0"
                            class="inline-flex items-start gap-1 font-semibold text-destructive"
                            ><TriangleAlert
                                aria-hidden="true"
                                class="mt-0.5 size-3.5 shrink-0"
                            />{{ patient.allergies.join(', ') }}</span
                        >
                        <span
                            v-else-if="
                                patient.allergyStatus === 'no_known_allergies'
                            "
                            class="text-foreground"
                            >None known</span
                        >
                        <StatusBadge
                            v-else
                            status="unknown"
                            tone="warning"
                            label="Not yet reviewed"
                        /> </span
                ></span>
                <span
                    >Coverage
                    <span class="text-foreground"
                        >{{ patient.coverageLabel
                        }}<template v-if="patient.memberReference">
                            · {{ patient.memberReference }}</template
                        ></span
                    ></span
                >
                <span
                    >Last visit
                    <span class="text-foreground">{{
                        patient.lastVisit
                            ? `${patient.lastVisit.visitNumber}${patient.lastVisit.on ? ` on ${patient.lastVisit.on}` : ''}`
                            : 'No earlier visit'
                    }}</span></span
                >
            </p>
        </header>

        <p
            v-if="readOnly"
            role="status"
            class="rounded-xl bg-warning-wash px-3 py-2.5 text-warning-strong"
        >
            {{ readOnly }}
        </p>

        <form
            v-if="!readOnly"
            id="triage-form"
            class="flex flex-col gap-3"
            aria-label="Triage readings"
            novalidate
            @submit.prevent="submit"
        >
            <fieldset>
                <legend class="sr-only">Readings</legend>
                <div
                    class="grid grid-cols-2 gap-2.5 sm:grid-cols-4"
                    data-testid="triage-readings"
                >
                    <div v-for="f in fields" :key="f.key" class="min-w-0">
                        <label
                            :for="`triage-${f.key}`"
                            class="mb-1 block text-[12px] font-semibold text-foreground/80"
                            >{{ fieldLabel(f.key) }}</label
                        >
                        <input
                            :id="`triage-${f.key}`"
                            :value="form[f.key]"
                            :inputmode="f.places ? 'decimal' : 'numeric'"
                            :maxlength="
                                String(f.max).length +
                                (f.places ? f.places + 1 : 0)
                            "
                            autocomplete="off"
                            class="h-10 w-full min-w-0 rounded-[10px] border border-[#c7c7cc] bg-background px-3 text-[14px] tabular-nums outline-none focus:border-primary focus:ring-2 focus:ring-primary/30 dark:border-white/20"
                            :class="
                                crossedZone(f.key)
                                    ? [
                                          zoneWash(crossedZone(f.key)!),
                                          'font-semibold',
                                      ]
                                    : ''
                            "
                            :aria-invalid="errorFor(f.key) ? 'true' : undefined"
                            :aria-describedby="`triage-${f.key}-note`"
                            @input="typeReading(f.key, $event)"
                        />
                        <p
                            :id="`triage-${f.key}-note`"
                            class="mt-0.5 flex items-start gap-1 text-[12px] leading-4 empty:hidden"
                        >
                            <template v-if="crossedText(f.key)"
                                ><span
                                    aria-hidden="true"
                                    class="mt-[3px] size-2 shrink-0 rounded-full"
                                    :class="zoneDot(crossedZone(f.key)!)"
                                /><span
                                    class="font-semibold"
                                    :class="
                                        crossedZone(f.key) === 'red'
                                            ? 'text-destructive'
                                            : 'text-warning-strong'
                                    "
                                    >{{ crossedText(f.key) }}</span
                                ></template
                            ><template
                                v-else-if="
                                    lowering.readingsToRetake.includes(f.key)
                                "
                                ><span class="font-semibold text-warning-strong"
                                    >Retake: this reading crossed a limit
                                    earlier<template v-if="earlier(f.key)"
                                        >, it was {{ earlier(f.key) }}</template
                                    ></span
                                ></template
                            ><template v-else-if="earlier(f.key)"
                                ><span class="text-muted-foreground"
                                    >Earlier {{ earlier(f.key) }}
                                    {{ f.unit }}</span
                                ></template
                            >
                        </p>
                        <InputError :message="errorFor(f.key)" />
                    </div>
                </div>
            </fieldset>

            <!-- With no approved guideline there are no signs to tick: the two fields show, switched off, as in the prototype. -->
            <div
                v-if="!guideline"
                class="grid gap-2.5 sm:grid-cols-2"
                data-testid="triage-signs-off"
            >
                <div
                    v-for="label in [
                        'Red flags (any one = Red)',
                        'Yellow signs',
                    ]"
                    :key="label"
                >
                    <span
                        class="mb-1 block text-[12px] font-semibold text-foreground/80"
                        >{{ label }}</span
                    >
                    <div
                        aria-disabled="true"
                        class="flex h-10 items-center justify-between rounded-[10px] border border-[#c7c7cc] bg-muted/50 px-3 text-[14px] text-muted-foreground dark:border-white/20"
                    >
                        None
                        <ChevronDown class="size-4" aria-hidden="true" />
                    </div>
                </div>
                <p class="text-[12px] text-muted-foreground sm:col-span-2">
                    Red flags and yellow signs come from the approved Triage
                    guideline. None is approved yet.
                </p>
            </div>
            <div
                v-if="signGroups.length"
                class="grid gap-2.5 sm:grid-cols-2"
                data-testid="triage-signs"
            >
                <div v-for="group in signGroups" :key="group.key">
                    <span
                        :id="`triage-${group.key}-label`"
                        class="mb-1 block text-[12px] font-semibold text-foreground/80"
                        >{{ group.label }}</span
                    >
                    <details class="group relative">
                        <summary
                            :aria-labelledby="`triage-${group.key}-label`"
                            class="flex h-10 cursor-pointer list-none items-center justify-between gap-2 rounded-[10px] border border-[#c7c7cc] bg-background px-3 text-[14px] dark:border-white/20 [&::-webkit-details-marker]:hidden"
                            :class="
                                form[group.key].length
                                    ? group.key === 'red_flag_codes'
                                        ? 'font-semibold text-destructive'
                                        : 'font-semibold text-warning-strong'
                                    : ''
                            "
                        >
                            <span class="truncate">{{
                                signSummary(group.key, group.signs)
                            }}</span>
                            <ChevronDown
                                class="size-4 shrink-0 text-muted-foreground group-open:rotate-180"
                                aria-hidden="true"
                            />
                        </summary>
                        <div
                            class="absolute inset-x-0 top-11 z-10 rounded-[10px] bg-popover p-1 shadow-lg ring-1 ring-black/10 dark:ring-white/10"
                        >
                            <label
                                v-for="sign in group.signs"
                                :key="sign.code"
                                class="flex min-h-9 cursor-pointer items-center gap-2 rounded-lg px-2 hover:bg-muted"
                                ><input
                                    v-model="form[group.key]"
                                    type="checkbox"
                                    :value="sign.code"
                                    class="size-4 accent-primary"
                                />{{ sign.label }}</label
                            >
                        </div>
                    </details>
                </div>
            </div>

            <div
                class="rounded-xl px-3 py-2.5 font-bold"
                :class="
                    assessment && anythingEntered
                        ? zoneWash(assessment.zone)
                        : 'bg-muted/60 text-foreground'
                "
                aria-live="polite"
                data-testid="triage-zone-card"
            >
                <template v-if="assessment"
                    >Suggested zone: {{ zoneLabel(assessment.zone) }}
                    <span class="text-[12.5px] font-medium"
                        >· {{ zoneWhy }}</span
                    ></template
                ><template v-else
                    >Readings only
                    <span class="text-[12.5px] font-medium"
                        >· No triage guideline is approved yet, so triage
                        records the readings only and suggests no zone.</span
                    ></template
                >
                <p
                    v-if="heldReason"
                    class="mt-0.5 text-[12px] font-medium opacity-90"
                >
                    Lower zone {{ heldReason }}
                </p>
            </div>
            <div
                v-if="offered?.heldBy"
                role="status"
                class="flex gap-2 rounded-xl bg-warning-wash px-3 py-2.5 text-[12.5px] text-warning-strong"
            >
                <TriangleAlert
                    aria-hidden="true"
                    class="mt-0.5 size-4 shrink-0"
                />
                <div>
                    <p class="font-semibold">
                        Held at {{ zoneLabel(offered.zone) }}
                    </p>
                    <p class="mt-0.5">{{ offered.heldBy }}</p>
                </div>
            </div>

            <div
                v-if="assessment && form.chosen_zone"
                class="flex flex-wrap items-end gap-2.5"
            >
                <div class="min-w-[200px] flex-[1_1_200px]">
                    <span
                        id="triage-zone-label"
                        class="mb-1 block text-[12px] font-semibold text-foreground/80"
                        >Zone to save</span
                    >
                    <OperationalSelect
                        id="triage-zone"
                        v-model="zoneValue"
                        :options="zoneSelectOptions"
                        label="Zone to save"
                        labelledby="triage-zone-label"
                        describedby="triage-zone-error"
                    />
                </div>
                <div
                    v-if="reasonOptions.length"
                    class="min-w-[240px] flex-[2_1_260px]"
                >
                    <span
                        id="triage-reason-label"
                        class="mb-1 block text-[12px] font-semibold text-foreground/80"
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
                        :invalid="Boolean(errorFor('override_reason_code'))"
                    />
                </div>
            </div>
            <p
                v-if="refusal"
                aria-live="polite"
                class="rounded-xl bg-destructive/10 px-3 py-2.5 text-[12.5px] text-destructive"
            >
                {{ refusal }}
            </p>
            <InputError
                id="triage-zone-error"
                :message="
                    errorFor('chosen_zone') || errorFor('override_reason_code')
                "
            />
            <p
                v-if="tellDoctor"
                role="alert"
                class="rounded-xl bg-destructive/10 px-3 py-2.5 font-semibold text-destructive"
            >
                Tell the doctor now
            </p>

            <p class="text-[12px] text-muted-foreground">
                Limits come from the signed Triage guideline<template
                    v-if="guideline"
                >
                    v{{ guideline.versionNumber }}</template
                >
                (Clinic settings). No reading is required, and a blank reading
                never counts as normal. Retake a reading that crossed a limit
                before lowering a zone. If no guideline is approved yet, triage
                saves "Readings only".
                <span data-testid="triage-latest"
                    >Last triage:
                    <template v-if="latest"
                        ><template v-if="latest.chosenZone"
                            >{{ zoneLabel(latest.chosenZone) }} zone, </template
                        >save {{ latest.sequence }} · {{ latest.recordedAt
                        }}<template v-if="latest.recordedBy">
                            · {{ latest.recordedBy }}</template
                        >.</template
                    ><template v-else>none for this visit.</template></span
                >
                A red zone alerts every resident doctor in the branch.
                <template v-if="missingNames.length"
                    >{{ missingNames.length }} of {{ fields.length }} readings
                    blank.</template
                >
            </p>
            <InputError :message="generalError" />
        </form>

        <div class="flex justify-end gap-2">
            <Button as-child variant="outline" class="h-10 rounded-full px-4">
                <Link href="/registration">{{
                    readOnly ? 'Close' : 'Cancel'
                }}</Link>
            </Button>
            <Button
                v-if="!readOnly"
                type="submit"
                form="triage-form"
                class="h-10 rounded-full px-5 font-bold"
                :disabled="form.processing || Boolean(refusal)"
            >
                {{ form.processing ? 'Saving…' : 'Save triage' }}
            </Button>
        </div>
    </main>
</template>
