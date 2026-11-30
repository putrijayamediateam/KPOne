<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Check, TriangleAlert } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import {
    READING_NAMES,
    loweringRefusal,
    rank,
    readingNames,
    suggest,
    zoneToConfirm,
} from '@/lib/triage-zone';
import type { AgeBand, TriageLimit, TriageZone } from '@/lib/triage-zone';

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
}>();

const fields = [
    { key: 'systolic_bp', label: 'Systolic BP', unit: 'mmHg', decimal: false },
    {
        key: 'diastolic_bp',
        label: 'Diastolic BP',
        unit: 'mmHg',
        decimal: false,
    },
    { key: 'pulse_bpm', label: 'Pulse', unit: 'bpm', decimal: false },
    {
        key: 'temperature_celsius',
        label: 'Temperature',
        unit: '°C',
        decimal: true,
    },
    { key: 'spo2_percent', label: 'SpO2', unit: '%', decimal: true },
    { key: 'weight_kg', label: 'Weight', unit: 'kg', decimal: true },
    { key: 'height_cm', label: 'Height', unit: 'cm', decimal: true },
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
const allergyLine = computed(() => {
    if (!props.patient) {
        return null;
    }

    const names = props.patient.allergies;

    if (names.length > 0) {
        return `${names.length > 1 ? 'Allergies' : 'Allergy'}: ${names.join(', ')}`;
    }

    return props.patient.allergyStatus === 'no_known_allergies'
        ? 'Allergies: None known'
        : 'Allergies: Not yet reviewed';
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
    <main
        class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-4 px-4 pt-5 pb-10 sm:px-6 lg:px-8 lg:pt-6"
    >
        <PageHeader
            title="Triage"
            :description="`${visit.patientName} · ${visit.patientNumber}${visit.queueNumber ? ` · ${visit.queueNumber}` : ''}`"
        >
            <template #actions>
                <Button as-child variant="outline" size="sm">
                    <Link href="/registration?tab=triage"
                        >Back to Triage tab</Link
                    >
                </Button>
            </template>
        </PageHeader>

        <p
            v-if="patient"
            class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm lg:hidden"
            data-testid="triage-patient-summary"
        >
            <span>{{ ageSex }}</span>
            <span
                class="inline-flex items-center gap-1 font-semibold"
                :class="
                    patient.allergies.length > 0
                        ? 'text-destructive'
                        : patient.allergyStatus === 'no_known_allergies'
                          ? 'text-muted-foreground'
                          : 'text-warning-strong'
                "
            >
                <TriangleAlert
                    v-if="patient.allergyStatus !== 'no_known_allergies'"
                    aria-hidden="true"
                    class="size-4 shrink-0"
                />{{ allergyLine }}
            </span>
        </p>

        <p
            v-if="readOnly"
            role="status"
            class="rounded-xl border border-warning/25 bg-warning-wash px-4 py-3 text-sm text-warning-strong"
        >
            {{ readOnly }}
        </p>

        <div class="flex flex-wrap items-start gap-5">
            <div class="flex min-w-0 flex-[999_1_640px] flex-col gap-4">
                <p
                    v-if="!readOnly && !guideline"
                    class="rounded-xl border bg-card-quiet px-4 py-3 text-sm text-muted-foreground"
                >
                    No triage guideline is approved yet, so triage records the
                    readings only and suggests no zone.
                </p>

                <form
                    v-if="!readOnly"
                    class="flex flex-col gap-6 rounded-xl border bg-card px-4 pb-5 shadow-card sm:px-5"
                    aria-labelledby="triage-form-heading"
                    novalidate
                    @submit.prevent="submit"
                >
                    <h2
                        id="triage-form-heading"
                        class="-mb-2 flex min-h-12 items-center text-[15px] font-semibold"
                    >
                        Triage
                    </h2>

                    <fieldset>
                        <legend class="text-[13px] font-semibold">
                            Readings
                        </legend>
                        <p
                            class="mt-0.5 mb-3 text-[12.5px] text-muted-foreground"
                        >
                            No reading is required. A blank reading never counts
                            as normal.
                        </p>
                        <div
                            class="grid gap-x-4 gap-y-3 sm:grid-cols-[repeat(auto-fit,minmax(220px,1fr))]"
                        >
                            <div
                                v-for="f in fields"
                                :key="f.key"
                                class="grid content-start gap-1.5"
                            >
                                <label
                                    :for="`triage-${f.key}`"
                                    class="text-[13px] font-medium"
                                    >{{ f.label }}
                                    <span
                                        class="text-xs font-normal text-muted-foreground"
                                        >({{ f.unit }})</span
                                    ></label
                                >
                                <input
                                    :id="`triage-${f.key}`"
                                    v-model="form[f.key]"
                                    :inputmode="
                                        f.decimal ? 'decimal' : 'numeric'
                                    "
                                    autocomplete="off"
                                    class="h-11 rounded-md border bg-field-fill px-3 text-sm tabular-nums outline-none focus:border-ring focus:ring-2 focus:ring-ring/30 lg:h-9"
                                    :class="
                                        crossedZone(f.key) === 'red'
                                            ? 'border-2 border-destructive font-semibold'
                                            : crossedZone(f.key) === 'yellow'
                                              ? 'border-2 border-warning font-semibold'
                                              : 'border-input'
                                    "
                                    :aria-invalid="
                                        errorFor(f.key) ? 'true' : undefined
                                    "
                                    :aria-describedby="`triage-${f.key}-note`"
                                />
                                <p
                                    :id="`triage-${f.key}-note`"
                                    class="flex min-h-4 items-start gap-1.5 text-xs leading-4 sm:min-h-8"
                                >
                                    <template v-if="crossedText(f.key)">
                                        <span
                                            aria-hidden="true"
                                            class="mt-[3px] size-2.5 shrink-0 rounded-full"
                                            :class="
                                                zoneDot(crossedZone(f.key)!)
                                            "
                                        />
                                        <span
                                            class="font-semibold"
                                            :class="
                                                crossedZone(f.key) === 'red'
                                                    ? 'text-destructive'
                                                    : 'text-warning-strong'
                                            "
                                            >{{ crossedText(f.key) }}</span
                                        >
                                    </template>
                                    <template
                                        v-else-if="
                                            lowering.readingsToRetake.includes(
                                                f.key,
                                            )
                                        "
                                    >
                                        <span
                                            aria-hidden="true"
                                            class="mt-[3px] size-2.5 shrink-0 rounded-full bg-warning"
                                        />
                                        <span
                                            class="font-semibold text-warning-strong"
                                            >Retake: this reading crossed a
                                            limit earlier</span
                                        >
                                    </template>
                                </p>
                                <InputError :message="errorFor(f.key)" />
                            </div>
                        </div>
                    </fieldset>

                    <fieldset
                        v-if="guideline && guideline.redFlags.length"
                        class="border-t pt-4"
                    >
                        <legend class="sr-only">Red flags</legend>
                        <h3
                            class="text-[13px] font-semibold"
                            aria-hidden="true"
                        >
                            Red flags
                        </h3>
                        <p
                            class="mt-0.5 mb-1 text-[12.5px] text-muted-foreground"
                        >
                            Any red flag puts the patient in the red zone.
                        </p>
                        <label
                            v-for="sign in guideline.redFlags"
                            :key="sign.code"
                            class="flex min-h-11 items-start gap-3 py-1 text-sm lg:min-h-9"
                            ><input
                                v-model="form.red_flag_codes"
                                type="checkbox"
                                :value="sign.code"
                                class="mt-0.5 size-4 accent-primary"
                            /><span>{{ sign.label }}</span></label
                        >
                    </fieldset>
                    <fieldset
                        v-if="guideline && guideline.yellowSigns.length"
                        class="border-t pt-4"
                    >
                        <legend class="sr-only">Yellow signs</legend>
                        <h3
                            class="mb-1 text-[13px] font-semibold"
                            aria-hidden="true"
                        >
                            Yellow signs
                        </h3>
                        <label
                            v-for="sign in guideline.yellowSigns"
                            :key="sign.code"
                            class="flex min-h-11 items-start gap-3 py-1 text-sm lg:min-h-9"
                            ><input
                                v-model="form.yellow_sign_codes"
                                type="checkbox"
                                :value="sign.code"
                                class="mt-0.5 size-4 accent-primary"
                            /><span>{{ sign.label }}</span></label
                        >
                    </fieldset>

                    <section
                        class="border-t pt-4 [&>*]:max-w-xl"
                        aria-labelledby="triage-zone-heading"
                    >
                        <h3
                            id="triage-zone-heading"
                            class="text-[13px] font-semibold"
                        >
                            Zone
                        </h3>

                        <template v-if="assessment && form.chosen_zone">
                            <p
                                class="mt-2 flex flex-wrap items-center gap-2 text-sm"
                                aria-live="polite"
                            >
                                Suggested:
                                <StatusBadge
                                    status="zone"
                                    :tone="zoneTone(assessment.zone)"
                                    :label="`${zoneLabel(assessment.zone)} zone`"
                                />
                                <span
                                    v-if="heldReason"
                                    class="text-xs text-muted-foreground"
                                    >({{ heldReason }})</span
                                >
                            </p>
                            <div
                                v-if="offered?.heldBy"
                                role="status"
                                class="mt-3 flex gap-2 rounded-lg border border-warning/25 bg-warning-wash px-3 py-2.5 text-[12.5px] text-warning-strong"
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
                            <fieldset class="mt-3">
                                <legend
                                    class="text-[12.5px] font-medium text-muted-foreground"
                                >
                                    Zone to save
                                </legend>
                                <div class="mt-1 grid grid-cols-3 gap-2">
                                    <button
                                        v-for="zone in [
                                            'green',
                                            'yellow',
                                            'red',
                                        ] as TriageZone[]"
                                        :key="zone"
                                        type="button"
                                        class="flex min-h-11 items-center justify-center gap-1.5 rounded-full px-2 text-sm lg:min-h-9"
                                        :class="
                                            form.chosen_zone === zone
                                                ? 'border-2 border-foreground bg-muted font-semibold text-foreground'
                                                : 'border border-input text-foreground'
                                        "
                                        :aria-pressed="
                                            form.chosen_zone === zone
                                        "
                                        @click="choose(zone)"
                                    >
                                        <Check
                                            v-if="form.chosen_zone === zone"
                                            aria-hidden="true"
                                            class="size-4 shrink-0"
                                        />
                                        <span
                                            aria-hidden="true"
                                            class="size-2.5 shrink-0 rounded-full"
                                            :class="zoneDot(zone)"
                                        />
                                        {{ zoneLabel(zone) }}
                                    </button>
                                </div>
                            </fieldset>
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
                                class="mt-3 grid gap-1.5"
                            >
                                <label
                                    for="triage-reason"
                                    class="text-[13px] font-medium"
                                >
                                    {{
                                        direction < 0
                                            ? 'Reason for a lower zone (required)'
                                            : 'Reason for a higher zone (optional)'
                                    }}
                                </label>
                                <select
                                    id="triage-reason"
                                    v-model="form.override_reason_code"
                                    :aria-invalid="
                                        errorFor('override_reason_code')
                                            ? 'true'
                                            : undefined
                                    "
                                    aria-describedby="triage-zone-error"
                                    class="h-11 rounded-md border border-input bg-field-fill px-3 text-sm lg:h-9"
                                >
                                    <option :value="null">
                                        Choose a reason
                                    </option>
                                    <option
                                        v-for="o in reasonOptions"
                                        :key="o.value"
                                        :value="o.value"
                                    >
                                        {{ o.label }}
                                    </option>
                                </select>
                            </div>
                            <p
                                v-if="refusal"
                                aria-live="polite"
                                class="mt-3 rounded-lg border border-destructive/25 bg-destructive/10 px-3 py-2.5 text-[12.5px] text-destructive"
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
                        <p v-else class="mt-2 text-sm text-muted-foreground">
                            Readings only (no guideline approved).
                        </p>
                        <p
                            v-if="tellDoctor"
                            role="alert"
                            class="mt-3 rounded-lg border border-destructive/25 bg-destructive/10 px-3 py-2.5 text-sm font-semibold text-destructive"
                        >
                            Tell the doctor now
                        </p>
                        <p
                            v-if="missingNames.length"
                            class="mt-3 text-[12.5px] text-muted-foreground"
                        >
                            Not entered: {{ missingNames.join(', ') }}
                        </p>
                        <InputError class="mt-2" :message="generalError" />
                    </section>

                    <div
                        class="flex justify-end border-t pt-4 max-lg:sticky max-lg:bottom-0 max-lg:z-10 max-lg:-mb-5 max-lg:rounded-b-xl max-lg:bg-card max-lg:pb-[calc(1rem+env(safe-area-inset-bottom))] max-sm:-mx-4 max-sm:px-4 sm:max-lg:-mx-5 sm:max-lg:px-5"
                    >
                        <Button
                            type="submit"
                            class="h-11 w-full sm:w-auto lg:h-9"
                            :disabled="form.processing || Boolean(refusal)"
                        >
                            {{ form.processing ? 'Saving…' : 'Save triage' }}
                        </Button>
                    </div>
                </form>
            </div>

            <aside
                aria-label="Helpful information"
                class="flex min-w-0 flex-[1_1_280px] flex-col gap-3 lg:max-w-[320px]"
            >
                <section
                    v-if="patient"
                    class="rounded-xl border bg-card px-4 py-4 text-sm shadow-card"
                    aria-labelledby="triage-patient-heading"
                    data-testid="triage-patient-card"
                >
                    <h2
                        id="triage-patient-heading"
                        class="text-[15px] font-semibold"
                    >
                        Patient details
                    </h2>
                    <dl
                        class="mt-2 grid grid-cols-[6.5rem_1fr] gap-x-3 gap-y-2"
                    >
                        <dt class="text-muted-foreground">Age, sex</dt>
                        <dd>{{ ageSex }}</dd>
                        <dt class="text-muted-foreground">Allergies</dt>
                        <dd data-testid="triage-patient-allergies">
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
                                    patient.allergyStatus ===
                                    'no_known_allergies'
                                "
                                >None known</template
                            >
                            <StatusBadge
                                v-else
                                status="unknown"
                                tone="warning"
                                label="Not yet reviewed"
                            />
                        </dd>
                        <dt class="text-muted-foreground">Who pays</dt>
                        <dd>
                            {{ patient.coverageLabel }}
                            <span v-if="patient.memberReference">
                                · {{ patient.memberReference }}
                            </span>
                        </dd>
                        <dt class="text-muted-foreground">Reason</dt>
                        <dd>{{ patient.reason ?? 'None given' }}</dd>
                        <dt class="text-muted-foreground">Last visit</dt>
                        <dd>
                            {{
                                patient.lastVisit
                                    ? `${patient.lastVisit.visitNumber}${patient.lastVisit.on ? ` on ${patient.lastVisit.on}` : ''}`
                                    : 'No earlier visit'
                            }}
                        </dd>
                    </dl>
                </section>
                <section
                    v-if="latest"
                    aria-labelledby="latest-triage"
                    class="rounded-xl border bg-card px-4 py-4 text-sm shadow-card"
                >
                    <h2 id="latest-triage" class="text-[15px] font-semibold">
                        Latest triage (save {{ latest.sequence }})
                    </h2>
                    <p class="mt-1 text-[12.5px] text-muted-foreground">
                        {{ latest.recordedAt
                        }}<span v-if="latest.recordedBy">
                            · {{ latest.recordedBy }}</span
                        >
                    </p>
                    <div
                        class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5"
                    >
                        <StatusBadge
                            v-if="latest.chosenZone"
                            status="zone"
                            :tone="zoneTone(latest.chosenZone)"
                            :label="`${zoneLabel(latest.chosenZone)} zone`"
                        />
                        <span
                            v-for="f in fields.filter(
                                (f) => latest?.readings[f.key],
                            )"
                            :key="f.key"
                            class="tabular-nums"
                            >{{ f.label }} {{ latest.readings[f.key] }}
                            {{ f.unit }}</span
                        >
                    </div>
                </section>
                <section
                    class="rounded-xl border bg-card px-4 py-4 text-sm shadow-card"
                    aria-labelledby="triage-guideline-heading"
                >
                    <h2
                        id="triage-guideline-heading"
                        class="text-[15px] font-semibold"
                    >
                        Triage guideline
                    </h2>
                    <p
                        v-if="guideline"
                        class="mt-1 text-[12.5px] text-muted-foreground"
                    >
                        Triage guideline v{{ guideline.versionNumber }}
                    </p>
                    <p v-else class="mt-1 text-[12.5px] text-muted-foreground">
                        Readings only (no guideline approved).
                    </p>
                </section>
            </aside>
        </div>
    </main>
</template>
