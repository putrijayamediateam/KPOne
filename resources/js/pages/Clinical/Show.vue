<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Check,
    Printer,
    LoaderCircle,
    Megaphone,
    Trash2,
    X,
} from '@lucide/vue';
import {
    computed,
    defineAsyncComponent,
    nextTick,
    onBeforeUnmount,
    ref,
    watch,
} from 'vue';
import IrisConsultationSuggestions from '@/components/agents/IrisConsultationSuggestions.vue';
import IrisSparkle from '@/components/agents/IrisSparkle.vue';
import DiagnosisPresetPicker from '@/components/clinical/DiagnosisPresetPicker.vue';
import FamilyWaitingCard from '@/components/clinical/FamilyWaitingCard.vue';
import UnsavedClinicalWorkContinueDialog from '@/components/clinical/UnsavedClinicalWorkContinueDialog.vue';
import UnsavedClinicalWorkDialog from '@/components/clinical/UnsavedClinicalWorkDialog.vue';
import InputError from '@/components/InputError.vue';
import RedZoneAlertBanner from '@/components/queue/RedZoneAlertBanner.vue';
import TreatmentProgressActions from '@/components/queue/TreatmentProgressActions.vue';
import TreatmentProgressBadge from '@/components/queue/TreatmentProgressBadge.vue';
import ReadOnlyBanner from '@/components/ReadOnlyBanner.vue';
import { Button } from '@/components/ui/button';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { appendPresetDiagnosis } from '@/lib/diagnosis-draft';
import { formatDate } from '@/lib/presentation';
import { tidyReading } from '@/lib/triage-reading';
import {
    VITAL_ORDER,
    VITAL_RANGES,
    vitalRangeProblem,
} from '@/lib/vital-ranges';
import {
    crossesRedLimit,
    parseVitalsFromNote,
    planFill,
} from '@/lib/vitals-from-note';
import type { NoteReading } from '@/lib/vitals-from-note';
import type AttendancePage from '@/pages/Attendance/Index.vue';
import AllergyProblemPanel from '@/pages/Clinical/Partials/AllergyProblemPanel.vue';
import ClinicalHistoryPanel from '@/pages/Clinical/Partials/ClinicalHistoryPanel.vue';
import DispensaryAttentionPanel from '@/pages/Clinical/Partials/DispensaryAttentionPanel.vue';
import FollowUpPicker from '@/pages/Clinical/Partials/FollowUpPicker.vue';
import PackageSuggestionsStrip from '@/pages/Clinical/Partials/PackageSuggestionsStrip.vue';
import TreatmentPlanPanel from '@/pages/Clinical/Partials/TreatmentPlanPanel.vue';
import type MedicalCertificatesPage from '@/pages/MedicalCertificates/Index.vue';
import type ReferralsPage from '@/pages/Referrals/Index.vue';
import type {
    ClinicalEncounterPage,
    ClinicalPackageSuggestion,
    IrisConsultationSuggestions as IrisSuggestions,
    TreatmentProgress,
} from '@/types';
import { myrNoBreak } from '@/types/billing';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Queue', href: '/queue' }],
    },
});

const props = defineProps<{
    clinical: ClinicalEncounterPage;
    treatmentRooms?: Array<{ id: number; name: string }>;
    /** Diagnosis design A (owner, 21 Dec 2026): the doctor's own most-used diagnoses, one tap each. */
    frequentDiagnoses?: Array<{
        text: string;
        code: string | null;
        codeSystem: string | null;
    }>;
    /** Clinic operation (owner, 21 Dec 2026): the doctor's "come back in…" for this visit. */
    followUp?: {
        days: number;
        dueOn: string;
        status: string;
        lockVersion: number;
    } | null;
    // Q-2: the Serving consultation's treatment step (board only; never the TV).
    treatmentProgress?: TreatmentProgress | null;
    // BIL-37: the doctor's read-only bill of this visit (only once a finalised invoice exists).
    billViewUrl?: string | null;
    // Page review 20 (build A): each document's history, loaded only when the Documents tab opens it.
    certificates?:
        | InstanceType<typeof MedicalCertificatesPage>['$props']['certificates']
        | null;
    referrals?:
        InstanceType<typeof ReferralsPage>['$props']['referrals'] | null;
    attendance?:
        InstanceType<typeof AttendancePage>['$props']['attendance'] | null;
}>();
const page = usePage();
// Show the authorized visit note only when non-empty.
const panelNote = computed(() => props.clinical.visit.panelNote);
// Demo Consultation: the allergy status as one line under the patient card. Display only; the Review, Record and
// Declare controls stay in the allergy panel below, and the medicine rule (a current review) is unchanged.
const allergyLine = computed(() => {
    const allergies = props.clinical.allergies;

    if (!allergies) {
        return null;
    }

    const reviewed = allergies.encounterReview?.isCurrent === true;

    if (allergies.status === 'unknown') {
        return {
            text: 'Allergy status not yet reviewed',
            tone: 'bg-white text-[#8a5a00] dark:bg-card dark:text-amber-300',
            warn: true,
        };
    }

    const suffix = reviewed
        ? ' · reviewed for this consultation'
        : ' · review required';

    if (allergies.status === 'no_known_allergies') {
        return {
            text: `No known allergies${suffix}`,
            // Rebuild page 9: the prototype's white line, green when reviewed.
            tone: reviewed
                ? 'bg-white text-[#1d7a3a] dark:bg-card dark:text-green-400'
                : 'bg-white text-[#8a5a00] dark:bg-card dark:text-amber-300',
            warn: !reviewed,
        };
    }

    return {
        text: `Allergies: ${allergies.records.map((record) => record.allergen).join(', ')}${suffix}`,
        tone: 'bg-white text-[#c7141f] dark:bg-card dark:text-red-400',
        warn: true,
    };
});
// Demo Consultation: the helpful-info panel, shown or hidden from the header (under the patient since page review 20).
const triageGuidelineLabel = computed(
    () => `Triage guideline v${props.clinical.vitalLimits?.versionNumber}.`,
);
const consultationCompleted = computed(
    () => props.clinical.treatmentPlan.checkout !== null,
);
const canViewPatient = computed(() =>
    page.props.auth.permissions.includes('patients.view.organisation'),
);
const hasDocuments = computed(() => {
    const permissions = page.props.auth.permissions;

    return [
        'medical_certificates.view.own',
        'referrals.view.own',
        'attendance_documents.view.own',
    ].some((permission) => permissions.includes(permission));
});
// Page review 20 (owner, 8 Dec 2026, build A): the MC and letters are issued here, in the Documents tab, through each
// document's own page, so its form, numbering, Replace and Void, consent tick and audit stay exactly the same.
// Routed pages load lazily here, so each keeps its own Vite entry for a full page load.
const MedicalCertificatesIndex = defineAsyncComponent(
    () => import('@/pages/MedicalCertificates/Index.vue'),
);
const ReferralsIndex = defineAsyncComponent(
    () => import('@/pages/Referrals/Index.vue'),
);
const AttendanceIndex = defineAsyncComponent(
    () => import('@/pages/Attendance/Index.vue'),
);
type DocumentPanel = 'certificates' | 'referrals' | 'attendance';
const documentPanel = ref<DocumentPanel | null>(null);
const documentTitles: Record<DocumentPanel, string> = {
    certificates: 'Medical certificates',
    referrals: 'Referral letters',
    attendance: 'Time slip',
};
const loadDocument = (panel: DocumentPanel) => router.reload({ only: [panel] });
const toggleDocument = (panel: DocumentPanel) => {
    documentPanel.value = documentPanel.value === panel ? null : panel;

    if (documentPanel.value) {
        loadDocument(panel);
    }
};

// A full reload (for example after an MC is saved) drops the history, so the open panel fetches it again.
for (const panel of ['certificates', 'referrals', 'attendance'] as const) {
    watch(
        () => props[panel],
        (value) => {
            if (value === undefined && documentPanel.value === panel) {
                loadDocument(panel);
            }
        },
    );
}

const documentAction = (
    panel: DocumentPanel,
    issuePermission: string,
    issueLabel: string,
    current: unknown,
) =>
    !page.props.auth.permissions.includes(issuePermission)
        ? 'View'
        : current
          ? 'Manage'
          : issueLabel;
// CL3: the demo's "Past visits" card, from the history summaries this page already receives (no new data).
const pastVisits = computed(() => props.clinical.history.slice(0, 3));
// BP trend: the blood pressures of the last three earlier consultations, newest first.
const bpTrend = computed(() =>
    props.clinical.history.filter((visit) => visit.bloodPressure).slice(0, 3),
);
// Consultation like the prototype (owner, 20 Dec 2026): no tabs; the note and diagnoses on the left, the treatment
// plan, documents and treatment room on the right, so everything stays mounted and Save, On Hold and Complete
// consultation still see unsaved work.
const showTreatmentRoom = computed(
    () =>
        (props.clinical.queue.canRecall &&
            (props.treatmentRooms?.length ?? 0) > 0) ||
        (props.treatmentProgress?.canManage === true &&
            !consultationCompleted.value),
);
// Prototype (owner, 21 Dec 2026): the treatment room opens from "Send to treatment room"; a step in progress keeps it open.
const treatmentOpen = ref(!!props.treatmentProgress?.state);
// Prototype (owner, 21 Dec 2026): quick phrases for the note.
const QUICK_PHRASES = [
    'No rash.',
    'Throat injected.',
    'Chest clear.',
    'Advised plenty of fluids.',
];
const addPhrase = (phrase: string) => {
    const note = form.clinical_note.trimEnd();

    form.clinical_note = note ? `${note} ${phrase}` : phrase;
};
const scrollToSection = (id: string) =>
    void nextTick(() =>
        document
            .getElementById(id)
            ?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }),
    );
const showHistory = ref(false);
const openPreviousConsultations = () => {
    showHistory.value = true;
    scrollToSection('consultation-history');
};
// Diagnosis code and code system: open on "Add code", or while they hold a value or an error.
const codeOpen = ref<Record<number, boolean>>({});
const showCode = (index: number) => {
    const row = form.diagnoses[index];
    const errors = form.errors as Record<string, string>;

    return (
        codeOpen.value[index] === true ||
        row.diagnosis_code !== '' ||
        row.code_system !== '' ||
        Boolean(errors[`diagnoses.${index}.diagnosis_code`]) ||
        Boolean(errors[`diagnoses.${index}.code_system`])
    );
};
const patientAge = computed(() => {
    const value = props.clinical.patient.dateOfBirth;

    if (!value || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return 'Age unknown';
    }

    const birth = new Date(`${value}T00:00:00Z`);

    if (
        Number.isNaN(birth.getTime()) ||
        birth.toISOString().slice(0, 10) !== value
    ) {
        return 'Age unknown';
    }

    const today = new Intl.DateTimeFormat('en-CA', {
        timeZone: props.clinical.branch.timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date());

    if (value > today) {
        return 'Age unknown';
    }

    const years =
        Number(today.slice(0, 4)) -
        Number(value.slice(0, 4)) -
        (today.slice(5) < value.slice(5) ? 1 : 0);

    return `${years} years`;
});
const patientSex = computed(() => {
    const sex = props.clinical.patient.sex ?? '';

    return sex.charAt(0).toUpperCase() + sex.slice(1);
});
const holdProcessing = ref(false);
const holdError = ref('');
type NumericInput = number | string | null;
type DiagnosisInput = {
    diagnosis_text: string;
    diagnosis_code: string;
    code_system: string;
    is_primary: boolean;
};

// Shared with the initial useForm() seed below and with the prop-resync
// watcher (OH-06), so the two can never drift into different shapes.
const vitalsExpanded = ref(false);
// "37.20" from the database reads and edits as "37.2".
const plainReading = (value: NumericInput): NumericInput =>
    value === null || value === '' ? value : String(Number(value));
const vitalsFromProps = () => ({
    systolic_bp: props.clinical.vitals.systolicBp as NumericInput,
    diastolic_bp: props.clinical.vitals.diastolicBp as NumericInput,
    pulse_bpm: props.clinical.vitals.pulseBpm as NumericInput,
    temperature_celsius: plainReading(props.clinical.vitals.temperatureCelsius),
    spo2_percent: plainReading(props.clinical.vitals.spo2Percent),
    weight_kg: plainReading(props.clinical.vitals.weightKg),
    height_cm: plainReading(props.clinical.vitals.heightCm),
});
const diagnosesFromProps = (): DiagnosisInput[] =>
    props.clinical.diagnoses.map((diagnosis): DiagnosisInput => ({
        diagnosis_text: diagnosis.diagnosisText,
        diagnosis_code: diagnosis.diagnosisCode ?? '',
        code_system: diagnosis.codeSystem ?? '',
        is_primary: diagnosis.isPrimary,
    }));

const form = useForm({
    expected_branch_id: props.clinical.branch.id,
    lock_version: props.clinical.encounter.lockVersion,
    clinical_note: props.clinical.encounter.clinicalNote ?? '',
    vitals: vitalsFromProps(),
    diagnoses: diagnosesFromProps(),
});

// Q-11 (owner decisions 2026-11-21): vitals the doctor typed into the note are filled straight into the EMPTY vitals boxes (rule-based, in the
// browser; no AI service). The note is never edited, a box that already has a value is never overwritten, and nothing is saved until the
// doctor presses Save clinical record. Undo clears what was auto-filled.
const noteForVitals = ref(form.clinical_note);
let noteVitalsTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => form.clinical_note,
    (value) => {
        clearTimeout(noteVitalsTimer);
        noteVitalsTimer = setTimeout(() => {
            noteForVitals.value = value;
        }, 800);
    },
);
onBeforeUnmount(() => clearTimeout(noteVitalsTimer));
const noteVitals = computed(() => parseVitalsFromNote(noteForVitals.value));
const filledReadings = ref<NoteReading[]>([]);
// Only readings whose boxes still hold what KPJaya put there: once the doctor edits a box it drops off this line.
const stillAutoFilled = computed(() =>
    filledReadings.value.filter((reading) =>
        Object.entries(reading.values).every(
            ([field, value]) =>
                form.vitals[field as keyof typeof form.vitals] === value,
        ),
    ),
);
const filledFromNote = computed(() =>
    stillAutoFilled.value.map((reading) => reading.label),
);
// Filled readings at or past the guideline's red limit: still filled, but flagged "Check" so a typo in the note is not missed.
const filledChecks = computed(() =>
    stillAutoFilled.value
        .filter((reading) =>
            crossesRedLimit(reading.values, props.clinical.vitalLimits),
        )
        .map((reading) => reading.label),
);
// What KPJaya itself put in each box. A box still holding that value counts as empty, so "temp 38" then "38.1" updates it;
// a box the doctor changed is theirs and is never touched.
const autoValues: Partial<Record<keyof typeof form.vitals, string>> = {};
// Field and value pairs already applied once, so Undo (or clearing a box) is not undone by the next typing pause.
const appliedFromNote = new Set<string>();
const boxesForPlan = () => {
    const boxes = { ...form.vitals } as Record<string, string>;

    for (const [field, value] of Object.entries(autoValues)) {
        if (boxes[field] === value) {
            boxes[field] = '';
        }
    }

    return boxes as typeof form.vitals;
};
const noteVitalsPlan = computed(() =>
    planFill(noteVitals.value, boxesForPlan()),
);
const showNoteVitals = computed(
    () =>
        noteVitalsPlan.value.skipped.length > 0 ||
        noteVitals.value.notRead.length > 0,
);
const autoFillVitalsFromNote = () => {
    const plan = noteVitalsPlan.value;
    const touched: (keyof typeof form.vitals)[] = [];

    for (const [field, value] of Object.entries(plan.fill)) {
        const key = `${field}:${value}`;

        if (appliedFromNote.has(key)) {
            continue;
        }

        appliedFromNote.add(key);
        form.vitals[field as keyof typeof form.vitals] = value;
        autoValues[field as keyof typeof form.vitals] = value;
        touched.push(field as keyof typeof form.vitals);
    }

    if (touched.length === 0) {
        return;
    }

    // Everything KPJaya has put in the boxes and the doctor has not changed (so a later update never drops an earlier fill).
    const autoRead = noteVitals.value.readings.filter((reading) =>
        Object.entries(reading.values).every(
            ([field, value]) =>
                autoValues[field as keyof typeof form.vitals] === value &&
                form.vitals[field as keyof typeof form.vitals] === value,
        ),
    );
    filledReadings.value = autoRead;
    // Focus is never moved and the boxes stay closed: the doctor is still typing in the note, and the tiles show the values.
};
// Fill only after a typing pause, never on load: a saved record that is reopened is not refilled.
watch(noteForVitals, () => {
    autoFillVitalsFromNote();
});
const undoNoteVitals = () => {
    for (const [field, value] of Object.entries(autoValues)) {
        if (form.vitals[field as keyof typeof form.vitals] === value) {
            form.vitals[field as keyof typeof form.vitals] = '';
        }

        delete autoValues[field as keyof typeof form.vitals];
    }

    filledReadings.value = [];
};
const vitalsUnsaved = computed(
    () => JSON.stringify(form.vitals) !== JSON.stringify(vitalsFromProps()),
);
// Once the record is saved the "check them" line has done its job.
watch(
    () => form.recentlySuccessful,
    (saved) => {
        if (saved) {
            filledReadings.value = [];
        }
    },
);

// OH-06: Hold and Resume intentionally use `preserveState: true` (see
// changeHoldState below) so a doctor's in-progress edits are never disturbed
// by a hold/resume click. That means this component is never remounted by
// those actions, so nothing else re-seeds `form` from the fresh `clinical`
// prop that DOES arrive with the hold/resume response - `form` would
// silently drift from what the server (and the database) actually hold.
//
// Safety rule: lock_version must only ever move together with the content it
// guards, in the same assignment, never on its own - an update sent with a
// lock_version that no longer matches its content would defeat the backend's
// optimistic-concurrency check.
//
// - Clean form (no unsaved edits): safe to adopt the fresh values wholesale.
// - Dirty form (doctor mid-edit): never touch content or lock_version. The
//   next Save will be sent with the OLD lock_version and the backend will
//   reject it (ValidationException on `lock_version`) rather than silently
//   overwriting whatever changed elsewhere - surfaced here as a clear banner
//   with an explicit Reload action instead of a silent failure.
const recordDrifted = ref(false);

const adoptLatestRecord = () => {
    form.clinical_note = props.clinical.encounter.clinicalNote ?? '';
    form.vitals = vitalsFromProps();
    form.diagnoses = diagnosesFromProps();
    form.lock_version = props.clinical.encounter.lockVersion;
    form.clearErrors();
    form.defaults();
    recordDrifted.value = false;
};

watch(
    () => props.clinical.encounter.lockVersion,
    () => {
        if (form.isDirty) {
            recordDrifted.value = true;

            return;
        }

        adoptLatestRecord();
    },
);

// OH-06c: pressing On Hold while there is unsaved clinical work (this form,
// or the sibling Treatment Plan draft) must never silently strand that work
// - clinical save is disabled for the rest of the time this consultation is
// held, so Reload (the drift banner's own recovery path) is the only way
// back, and it discards exactly what the doctor was trying to protect. The
// drift banner above stays for the separate, genuine concurrent-edit case;
// this is a distinct guard that runs before a hold is ever requested.
const treatmentPlanPanelRef = ref<InstanceType<
    typeof TreatmentPlanPanel
> | null>(null);
// PKG-4a: Add package goes through the treatment plan draft, so the doctor saves it with the usual checks.
const addPackageToPlan = (card: ClinicalPackageSuggestion): string | null => {
    const panel = treatmentPlanPanelRef.value;

    // null means added; only a missing panel is reported as such.
    return panel
        ? panel.addPackage({
              publicId: card.publicId,
              name: card.name,
              medicines: card.medicines,
              services: card.services,
          })
        : 'Open Medicines and services first.';
};
// PKG-5: Iris's package picks join the rule-based ones in the same strip, each once; dismissing Iris removes them.
const packageSuggestions = computed(() => [
    ...props.clinical.packageSuggestions,
    ...(irisSuggestions.value?.packages ?? []).filter(
        (card) =>
            !props.clinical.packageSuggestions.some(
                (rule) => rule.publicId === card.publicId,
            ),
    ),
]);
const packagesInPlan = computed(() => [
    ...new Set(
        [
            ...props.clinical.treatmentPlan.medicines,
            ...props.clinical.treatmentPlan.services,
        ]
            .map((order) => order.packagePublicId)
            .filter((id): id is string => id !== null),
    ),
]);
const noteDirty = computed(
    () => form.clinical_note !== (props.clinical.encounter.clinicalNote ?? ''),
);
const vitalsDirty = computed(
    () => JSON.stringify(form.vitals) !== JSON.stringify(vitalsFromProps()),
);
const diagnosesDirty = computed(
    () =>
        JSON.stringify(form.diagnoses) !== JSON.stringify(diagnosesFromProps()),
);
const treatmentPlanDirty = computed(
    () => treatmentPlanPanelRef.value?.isDirty() ?? false,
);
const unsavedItems = computed(() => {
    const items: string[] = [];

    if (noteDirty.value) {
        items.push('clinical note');
    }

    if (vitalsDirty.value) {
        items.push('vitals');
    }

    if (diagnosesDirty.value) {
        items.push('diagnoses');
    }

    if (treatmentPlanDirty.value) {
        items.push('treatment plan');
    }

    return items;
});
const hasUnsavedWork = computed(() => form.isDirty || treatmentPlanDirty.value);
const unsavedWorkOpen = ref(false);
const unsavedWorkProcessing = ref(false);
const unsavedWorkAction = ref<'confirm' | 'secondary'>('confirm');
const unsavedWorkError = ref('');

const recallProcessing = ref(false);
/** Q-4b: a Call next request is being sent, so Hold, Resume and the room calls wait. */
const callNextProcessing = ref(false);
const recallError = ref('');
// Which call button the error belongs to, so a "Call again" error is not shown under the treatment room controls.
const recallErrorFor = ref<'recall' | 'treatment'>('recall');
const recallPatient = () => {
    recallProcessing.value = true;
    recallErrorFor.value = 'recall';
    recallError.value = '';
    router.patch(
        `/visits/${encodeURIComponent(props.clinical.visit.visitNumber)}/queue/recall`,
        {
            expected_branch_id: props.clinical.branch.id,
            queue_lock_version: props.clinical.queue.lockVersion,
            from: 'consultation',
        },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                recallError.value =
                    Object.values(errors)[0] ??
                    'This patient cannot be called again.';
            },
            onFinish: () => (recallProcessing.value = false),
        },
    );
};
// Calls the patient to a treatment room on the TV; the consultation stays with this doctor.
const treatmentRoomId = ref<string | number>(
    props.treatmentRooms?.length === 1 ? props.treatmentRooms[0].id : '',
);
// Choosing a room clears a treatment room error, so the red state does not outlive the fix.
watch(treatmentRoomId, () => {
    if (recallErrorFor.value === 'treatment') {
        recallError.value = '';
    }
});
// The error sits under the treatment room controls only when it came from the treatment room button and they are shown.
const treatmentError = computed(
    () =>
        recallError.value !== '' &&
        recallErrorFor.value === 'treatment' &&
        props.clinical.queue.canRecall &&
        (props.treatmentRooms?.length ?? 0) > 0,
);
const callToTreatment = () => {
    recallErrorFor.value = 'treatment';

    if (treatmentRoomId.value === '') {
        recallError.value = 'Choose a treatment room first.';

        return;
    }

    recallProcessing.value = true;
    recallError.value = '';
    router.patch(
        `/visits/${encodeURIComponent(props.clinical.visit.visitNumber)}/queue/treatment-call`,
        {
            expected_branch_id: props.clinical.branch.id,
            queue_lock_version: props.clinical.queue.lockVersion,
            branch_room_id: treatmentRoomId.value,
            from: 'consultation',
        },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                recallError.value =
                    Object.values(errors)[0] ??
                    'This patient cannot be called to the treatment room.';
            },
            onFinish: () => (recallProcessing.value = false),
        },
    );
};
const requestHold = () => {
    if (!hasUnsavedWork.value) {
        changeHoldState('hold');

        return;
    }

    unsavedWorkError.value = '';
    unsavedWorkOpen.value = true;
};
const saveAndHold = () => {
    unsavedWorkAction.value = 'confirm';
    unsavedWorkProcessing.value = true;
    unsavedWorkError.value = '';

    const proceedToHold = () => {
        unsavedWorkOpen.value = false;
        unsavedWorkProcessing.value = false;
        changeHoldState('hold');
    };
    // A dirty Treatment Plan draft would become unsavable the moment this
    // encounter is held (its own `canSave` excludes a held consultation), so
    // it must be saved here too - not just the clinical note/vitals/
    // diagnoses form - or "Save and hold" would strand exactly the work it
    // is meant to protect.
    const saveTreatmentPlanThenHold = () => {
        const panel = treatmentPlanPanelRef.value;

        if (!panel) {
            proceedToHold();

            return;
        }

        panel.saveForHold(proceedToHold, (message) => {
            unsavedWorkError.value = message;
            unsavedWorkProcessing.value = false;
        });
    };

    if (!form.isDirty) {
        saveTreatmentPlanThenHold();

        return;
    }

    form.patch(
        `/visits/${encodeURIComponent(props.clinical.visit.visitNumber)}/encounter`,
        {
            preserveScroll: true,
            onSuccess: () => {
                adoptLatestRecord();
                saveTreatmentPlanThenHold();
            },
            onError: () => {
                unsavedWorkError.value =
                    Object.values(form.errors)[0] ??
                    'The clinical record could not be saved. Review the latest information and try again.';
                unsavedWorkProcessing.value = false;
            },
        },
    );
};
const holdWithoutSaving = () => {
    unsavedWorkAction.value = 'secondary';
    form.reset();
    form.clearErrors();
    treatmentPlanPanelRef.value?.discardDraft();
    unsavedWorkOpen.value = false;
    changeHoldState('hold');
};

// Q-14 (owner decision 21 Nov 2026): Complete Consultation never goes ahead with unsaved clinical work. The panel's button only
// asks (request-complete); with nothing unsaved the existing "Complete consultation?" dialog opens as before, otherwise the doctor
// first chooses. Either choice ends in that same confirm dialog (so the service dispositions are still confirmed), never in a
// silent completion.
const continueOpen = ref(false);
const continueProcessing = ref(false);
const continueAction = ref<'confirm' | 'secondary'>('confirm');
const continueError = ref('');
const requestComplete = () => {
    if (form.processing || continueProcessing.value) {
        return;
    }

    if (!hasUnsavedWork.value) {
        treatmentPlanPanelRef.value?.openComplete();

        return;
    }

    continueError.value = '';
    continueOpen.value = true;
};
const saveAndContinue = () => {
    continueAction.value = 'confirm';
    continueProcessing.value = true;
    continueError.value = '';

    const proceed = () => {
        continueOpen.value = false;
        continueProcessing.value = false;
        treatmentPlanPanelRef.value?.openComplete();
    };
    const saveTreatmentPlanThenContinue = () => {
        const panel = treatmentPlanPanelRef.value;

        if (!panel) {
            proceed();

            return;
        }

        panel.saveDraft(proceed, (message) => {
            continueError.value = message;
            continueProcessing.value = false;
        });
    };

    if (!form.isDirty) {
        saveTreatmentPlanThenContinue();

        return;
    }

    form.patch(
        `/visits/${encodeURIComponent(props.clinical.visit.visitNumber)}/encounter`,
        {
            preserveScroll: true,
            onSuccess: () => {
                adoptLatestRecord();
                saveTreatmentPlanThenContinue();
            },
            onError: () => {
                continueError.value =
                    Object.values(form.errors)[0] ??
                    'The clinical record could not be saved. Review the latest information and try again.';
                continueProcessing.value = false;
            },
        },
    );
};
const continueWithoutSaving = () => {
    continueAction.value = 'secondary';
    form.reset();
    form.clearErrors();
    treatmentPlanPanelRef.value?.discardDraft();
    continueOpen.value = false;
    treatmentPlanPanelRef.value?.openComplete();
};

// Demo Consultation: the four vitals tiles, read from the same form values as before (unsaved edits show at once).
const vitalTiles = computed(() => [
    {
        label: 'BP',
        title: 'Blood pressure',
        value: `${form.vitals.systolic_bp || '—'}/${form.vitals.diastolic_bp || '—'}`,
        unit: '',
    },
    {
        label: 'Temperature',
        title: 'Temperature',
        value: `${form.vitals.temperature_celsius || '—'}`,
        unit: '°C',
    },
    {
        label: 'Pulse',
        title: 'Pulse',
        value: `${form.vitals.pulse_bpm || '—'}`,
        unit: 'bpm',
    },
    {
        label: 'SpO₂',
        title: 'Oxygen saturation',
        value: `${form.vitals.spo2_percent || '—'}`,
        unit: '%',
    },
]);
const bmi = computed(() => {
    const weight = Number(form.vitals.weight_kg);
    const height = Number(form.vitals.height_cm);

    return weight > 0 && height > 0
        ? (weight / (height / 100) ** 2).toFixed(1)
        : '—';
});
const stateError = computed(
    () =>
        form.errors.lock_version ||
        (form.errors as Record<string, string>).encounter ||
        form.errors.expected_branch_id,
);
const waitedMinutes = computed(() => {
    const queued = props.clinical.queue.queuedAt
        ? Date.parse(props.clinical.queue.queuedAt)
        : Number.NaN;
    const called = props.clinical.queue.calledAt
        ? Date.parse(props.clinical.queue.calledAt)
        : Number.NaN;

    return Number.isFinite(queued) && Number.isFinite(called)
        ? Math.max(0, Math.floor((called - queued) / 60_000))
        : null;
});
// The hero's tiles, as the prototype shows them: the vitals, then the triage zone and the wait (read only).
const heroTiles = computed(() => {
    const zone = props.clinical.visit.triage?.zone ?? null;
    const temperature = Number(form.vitals.temperature_celsius);

    return [
        ...vitalTiles.value.map((tile) => ({
            ...tile,
            tone:
                tile.label === 'Temperature' && temperature >= 37.5
                    ? 'text-warning-strong'
                    : '',
        })),
        {
            label: 'Weight',
            title: 'Weight',
            value: `${form.vitals.weight_kg || '—'}`,
            unit: 'kg',
            tone: '',
        },
        {
            label: 'Triage zone',
            title: 'Triage zone',
            value: zone
                ? { red: 'Red', yellow: 'Yellow', green: 'Green' }[zone]
                : '—',
            unit: '',
            tone: zone
                ? {
                      red: 'text-destructive',
                      yellow: 'text-warning-strong',
                      green: 'text-success',
                  }[zone]
                : '',
        },
        {
            label: 'Waited',
            title: 'Waited before the call',
            value:
                waitedMinutes.value === null ? '—' : `${waitedMinutes.value}`,
            unit: waitedMinutes.value === null ? '' : 'min',
            tone: '',
        },
    ];
});
// The vitals card (the boxes to type in) opens from "Record vital signs", or by itself when a reading has an error.
const vitalsSectionOpen = computed(
    () =>
        vitalsExpanded.value ||
        Object.keys(form.errors).some((key) => key.startsWith('vitals.')),
);
// Owner, 28 Dec 2026: the vitals are typed in the hero card itself. The cursor starts in BP, moves on when a reading is
// complete (as in Triage) or on Enter, and Enter in the last box saves. A reading that cannot be real is refused here
// and on the server.
type VitalField = keyof typeof form.vitals;
const vitalInput = (field: VitalField) =>
    document.querySelector<HTMLInputElement>(`[data-vitals-field="${field}"]`);
const focusVital = (field: VitalField) =>
    void nextTick(() => {
        vitalInput(field)?.focus();
        vitalInput(field)?.select();
    });
const vitalsLeft = ref<Partial<Record<VitalField, boolean>>>({});
let vitalsBefore = { ...form.vitals };
const openVitals = () => {
    if (!vitalsSectionOpen.value) {
        vitalsBefore = { ...form.vitals };
        vitalsLeft.value = {};
    }

    vitalsExpanded.value = true;
    focusVital('systolic_bp');
};
const clearVitalErrors = () =>
    form.clearErrors(...VITAL_ORDER.map((field) => `vitals.${field}` as const));
const cancelVitals = () => {
    form.vitals = { ...vitalsBefore };
    clearVitalErrors();
    vitalsExpanded.value = false;
};
const vitalProblem = (field: VitalField) =>
    vitalRangeProblem(field, form.vitals);
// Shown once the box is left or the server answered, not while the first digits are typed.
const vitalError = (field: VitalField) =>
    (vitalsLeft.value[field] && vitalProblem(field)) ||
    (form.errors as Record<string, string>)[`vitals.${field}`] ||
    '';
const nextVital = (field: VitalField) =>
    VITAL_ORDER[VITAL_ORDER.indexOf(field) + 1];
const typeVital = (field: VitalField, event: Event) => {
    const input = event.target as HTMLInputElement;
    const value = tidyReading(input.value, VITAL_RANGES[field]);
    input.value = value;
    form.vitals[field] = value;
    form.clearErrors(`vitals.${field}`);
};
const saveVitals = () => {
    vitalsLeft.value = Object.fromEntries(
        VITAL_ORDER.map((field) => [field, true]),
    );
    const wrong = VITAL_ORDER.find(vitalProblem);

    if (wrong) {
        vitalsExpanded.value = true;
        focusVital(wrong);

        return;
    }

    save();
};
const enterVital = (field: VitalField) => {
    const next = nextVital(field);

    if (vitalProblem(field)) {
        vitalsLeft.value[field] = true;
    } else if (next) {
        focusVital(next);
    } else {
        saveVitals();
    }
};
const vitalBox =
    'h-9 w-full min-w-0 rounded-[10px] border-0 !border-[1px] border-solid !border-[#c7c7cc] bg-card px-2.5 text-[14px] font-semibold tabular-nums outline-none focus:!border-primary focus:ring-2 focus:ring-primary/30 aria-invalid:!border-destructive dark:!border-white/20';

const choosePreset = (
    name: string,
    code: string | null = null,
    codeSystem = 'ICD-10',
) => {
    form.diagnoses = appendPresetDiagnosis(
        form.diagnoses,
        name,
        code,
        codeSystem,
    );
};
// Allergies design B (owner, 21 Dec 2026): Allergies, Conditions and Payment as pill tabs.
type SafetyTab = 'allergies' | 'problems' | 'payment';
const safetyTab = ref<SafetyTab>('allergies');
const safetyTabs = computed(() => {
    const allergies = props.clinical.allergies;
    const reviewed = allergies?.encounterReview?.isCurrent === true;

    return [
        {
            key: 'allergies' as SafetyTab,
            label: 'Allergies',
            ok: reviewed,
            count: null,
            warn: !reviewed,
        },
        {
            key: 'problems' as SafetyTab,
            label: 'Conditions',
            ok: false,
            count: props.clinical.problems?.active.length ?? null,
            warn: false,
        },
        {
            key: 'payment' as SafetyTab,
            label: 'Payment',
            ok: false,
            count: null,
            warn: props.clinical.visit.panelEstimate?.over === true,
        },
    ];
});
// Diagnosis design A: one-tap chips, and the last visit's primary diagnosis for follow-ups and refills.
const lastVisitDiagnosis = computed(
    // The newest earlier visit that has a diagnosis (a visit without one, for example a quick refill, is skipped).
    () =>
        props.clinical.history.find((visit) => visit.primaryDiagnosis)
            ?.primaryDiagnosis ?? null,
);
const hasDiagnosis = (text: string) =>
    form.diagnoses.some(
        (row) =>
            row.diagnosis_text.trim().toLowerCase() ===
            text.trim().toLowerCase(),
    );

// Iris slice 2 (docs/agents/AI-CONSULTATION-DESIGN.md): suggestions fill the doctor's own drafts only; nothing is kept.
const irisUnavailable = 'Iris is not available right now. Nothing was changed.';
const irisSuggestions = ref<IrisSuggestions | null>(null);
const irisBusy = ref(false);
const irisMessage = ref('');
const irisAddedDiagnoses = ref<string[]>([]);
const irisAddedMedicines = ref<string[]>([]);
const askIris = async () => {
    if (irisBusy.value || !form.clinical_note.trim()) {
        return;
    }

    irisBusy.value = true;
    irisMessage.value = '';

    try {
        const response = await fetch(
            `/visits/${encodeURIComponent(props.clinical.visit.visitNumber)}/encounter/iris-suggestions`,
            {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN':
                        document.querySelector<HTMLMetaElement>(
                            'meta[name="csrf-token"]',
                        )?.content ?? '',
                },
                body: JSON.stringify({
                    expected_branch_id: props.clinical.branch.id,
                    note: form.clinical_note,
                    key:
                        globalThis.crypto?.randomUUID?.() ??
                        `${Date.now()}-${Math.random().toString(36).slice(2)}`,
                }),
            },
        );
        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            irisMessage.value =
                typeof payload.message === 'string' && response.status < 500
                    ? payload.message
                    : (payload.message ?? irisUnavailable);

            return;
        }

        irisSuggestions.value = payload.data;
        irisAddedDiagnoses.value = [];
        irisAddedMedicines.value = [];
    } catch {
        irisMessage.value = irisUnavailable;
    } finally {
        irisBusy.value = false;
    }
};
const addIrisDiagnosis = (name: string) => {
    choosePreset(name);
    irisAddedDiagnoses.value.push(name);
};
const addIrisMedicine = (
    item: IrisSuggestions['medicines'][number]['item'],
) => {
    if (treatmentPlanPanelRef.value?.addSuggestedMedicine(item)) {
        irisAddedMedicines.value.push(item.publicId);
        irisMessage.value = '';
    } else {
        irisMessage.value =
            'Review the allergies in the Allergies card first, then add the medicine.';
    }
};
const dismissIris = () => {
    irisSuggestions.value = null;
    irisMessage.value = '';
};
const removeDiagnosis = (index: number) => {
    form.diagnoses.splice(index, 1);
    codeOpen.value = {};

    if (
        form.diagnoses.length &&
        !form.diagnoses.some((row) => row.is_primary)
    ) {
        form.diagnoses[0].is_primary = true;
    }
};
const setPrimary = (index: number) => {
    form.diagnoses.forEach((row, rowIndex) => {
        row.is_primary = rowIndex === index;
    });
};
const save = () => {
    if (consultationCompleted.value) {
        return;
    }

    if (VITAL_ORDER.some(vitalProblem)) {
        saveVitals();

        return;
    }

    form.patch(
        `/visits/${encodeURIComponent(props.clinical.visit.visitNumber)}/encounter`,
        {
            preserveScroll: true,
            onSuccess: () => {
                // The content just saved now matches the server; adopt the
                // fresh props (including the bumped lock_version) as one
                // atomic operation and re-baseline the form as clean.
                adoptLatestRecord();
                vitalsExpanded.value = false;
            },
        },
    );
};
const changeHoldState = (action: 'hold' | 'resume') => {
    holdProcessing.value = true;
    holdError.value = '';
    router.post(
        `/visits/${encodeURIComponent(props.clinical.visit.visitNumber)}/encounter/${action}`,
        {
            expected_branch_id: props.clinical.branch.id,
            visit_lock_version: props.clinical.visit.lockVersion,
            queue_lock_version: props.clinical.queue.lockVersion,
            encounter_lock_version: props.clinical.encounter.lockVersion,
            idempotency_key:
                action === 'hold'
                    ? props.clinical.hold.holdIdempotencyKey
                    : props.clinical.hold.resumeIdempotencyKey,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => {
                holdError.value =
                    Object.values(errors)[0] ??
                    'The consultation state could not be changed.';
            },
            onFinish: () => (holdProcessing.value = false),
        },
    );
};
</script>

<template>
    <Head title="Consultation" />
    <main
        class="consultation-workspace flex w-full flex-1 flex-col gap-3 bg-neutral-100 px-3 py-3 md:px-5 dark:bg-background"
    >
        <RedZoneAlertBanner
            v-if="
                page.props.auth.permissions.includes('queue.call.own') ||
                page.props.auth.permissions.includes(
                    'visits.triage.record.branch',
                )
            "
            :branch-id="clinical.branch.id"
            :from-visit="clinical.visit.visitNumber"
        />
        <!-- Prototype (owner, 21 Dec 2026): the page keeps the queue board's title, then a written link back to the board;
             the patient, the state and the buttons are in the blue card below. -->
        <!-- Rebuild page 9 (owner, 22 Dec 2026): the prototype's header, as on the Consultation queue page. -->
        <header
            class="flex flex-col gap-1 px-1 py-1"
            data-testid="consultation-header"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <p
                        class="m-0 text-[26px] leading-[1.15] font-bold text-foreground"
                        data-testid="consultation-page-title"
                    >
                        Consultation queue
                    </p>
                    <p
                        class="mt-0.5 text-[13px] text-[#6e6e73] dark:text-zinc-400"
                    >
                        A doctor sees only their own patients. Everyone else
                        sees all doctors.
                    </p>
                </div>
                <div class="w-40">
                    <OperationalSelect
                        label="Branch"
                        trigger-class="border-0 !h-[38px] !rounded-[10px] !border-[1px] border-solid !border-[#007aff] !bg-white font-bold shadow-[0_1px_4px_rgba(0,0,0,0.08)] dark:!bg-card"
                        :model-value="clinical.branch.id"
                        :options="[
                            {
                                value: clinical.branch.id,
                                label: clinical.branch.name,
                            },
                        ]"
                    />
                </div>
            </div>
            <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                <span
                    v-if="treatmentProgress?.state"
                    class="inline-flex max-w-full"
                >
                    <TreatmentProgressBadge
                        :progress="treatmentProgress"
                        live
                    />
                </span>
            </div>
            <Link
                href="/queue"
                class="mt-1 self-start text-[13px] font-bold text-primary hover:underline"
                data-testid="consultation-back-to-board"
                >← Back to the queue board</Link
            >
            <p
                v-if="consultationCompleted"
                class="text-xs text-muted-foreground"
            >
                Completed means the consultation was handed off, not that
                payment is finished.
            </p>
        </header>
        <section
            class="consultation-hero space-y-3 rounded-[20px] bg-[#dbeafe] p-4 sm:p-5 dark:bg-primary/15"
            data-testid="consultation-hero"
        >
            <div
                class="flex flex-wrap items-start justify-between gap-3"
                data-testid="consultation-patient-grid"
            >
                <div class="min-w-0">
                    <p
                        class="text-[13px] font-semibold text-primary"
                        data-testid="consultation-hero-line"
                    >
                        {{ clinical.queue.queueNumber }} ·
                        {{ clinical.visit.paymentMethodLabel
                        }}<template v-if="clinical.visit.registrationReason">
                            · {{ clinical.visit.registrationReason }}</template
                        >
                    </p>
                    <h1
                        class="text-[24px] leading-tight font-semibold break-words text-foreground"
                        :title="clinical.patient.name"
                    >
                        {{ clinical.patient.name }}
                    </h1>
                    <p class="text-[13px] text-muted-foreground">
                        {{ clinical.patient.patientNumber }} ·
                        {{ patientAge }} · {{ patientSex }}
                    </p>
                    <div
                        class="flex flex-wrap items-center gap-1.5 text-xs font-semibold"
                    >
                        <span
                            v-if="clinical.visit.priority === 'urgent'"
                            class="rounded-full bg-white px-2.5 py-0.5 text-destructive"
                            >Urgent</span
                        >
                        <!-- TRI-1c: the triage zone (the word always shown, never colour alone); hidden when there is no zone. -->
                        <span
                            v-if="clinical.visit.triage?.zone"
                            class="inline-flex items-center gap-1 rounded-full bg-white px-2.5 py-0.5"
                            :class="
                                clinical.visit.triage.zone === 'red'
                                    ? 'text-destructive'
                                    : clinical.visit.triage.zone === 'yellow'
                                      ? 'text-warning-strong'
                                      : 'text-success'
                            "
                            data-testid="consultation-triage-zone"
                            ><span
                                aria-hidden="true"
                                class="size-2 shrink-0 rounded-full"
                                :class="
                                    {
                                        red: 'bg-destructive',
                                        yellow: 'bg-warning',
                                        green: 'bg-success',
                                    }[clinical.visit.triage.zone]
                                "
                            />{{
                                {
                                    red: 'Red zone',
                                    yellow: 'Yellow zone',
                                    green: 'Green zone',
                                }[clinical.visit.triage.zone]
                            }}</span
                        >
                    </div>
                </div>
                <!-- Prototype (owner, 21 Dec 2026): white pill buttons in the prototype's order, Complete consultation last in blue. -->
                <div
                    class="flex flex-wrap items-center justify-end gap-2 max-sm:justify-start"
                    data-testid="consultation-hero-actions"
                >
                    <Button
                        type="submit"
                        form="consultation-record-form"
                        variant="outline"
                        class="hero-pill rounded-full border border-black/15 bg-card font-semibold text-foreground hover:bg-muted dark:border-white/15"
                        :disabled="
                            form.processing ||
                            clinical.hold.isHeld ||
                            consultationCompleted
                        "
                    >
                        <LoaderCircle
                            v-if="form.processing"
                            class="size-4 animate-spin"
                        />
                        {{
                            form.processing ? 'Saving…' : 'Save clinical record'
                        }}
                    </Button>
                    <Button
                        v-if="clinical.encounter.canAskIris"
                        type="button"
                        variant="outline"
                        class="hero-pill rounded-full border border-black/15 bg-card font-semibold text-foreground hover:bg-muted dark:border-white/15"
                        :disabled="irisBusy || !form.clinical_note.trim()"
                        data-testid="ask-iris"
                        @click="askIris"
                    >
                        <LoaderCircle
                            v-if="irisBusy"
                            class="size-4 animate-spin"
                        />
                        <IrisSparkle v-else :size="16" />
                        {{
                            irisBusy ? 'Iris is reading the note…' : 'Ask Iris'
                        }}
                    </Button>
                    <Button
                        v-if="clinical.hold.canHold"
                        type="button"
                        variant="outline"
                        class="hero-pill rounded-full border border-black/15 bg-card font-semibold text-foreground hover:bg-muted dark:border-white/15"
                        :disabled="holdProcessing || callNextProcessing"
                        @click="requestHold"
                    >
                        On Hold
                    </Button>
                    <Button
                        v-if="clinical.hold.canResume"
                        type="button"
                        variant="outline"
                        class="hero-pill rounded-full border border-black/15 bg-card font-semibold text-foreground hover:bg-muted dark:border-white/15"
                        :disabled="holdProcessing || callNextProcessing"
                        @click="changeHoldState('resume')"
                    >
                        Resume Consultation
                    </Button>
                    <Button
                        v-if="clinical.queue.canRecall"
                        type="button"
                        variant="outline"
                        class="hero-pill rounded-full border border-black/15 bg-card font-semibold text-foreground hover:bg-muted dark:border-white/15"
                        :disabled="recallProcessing || callNextProcessing"
                        data-testid="recall-patient"
                        @click="recallPatient"
                    >
                        Call again
                    </Button>
                    <Button
                        v-if="!consultationCompleted"
                        type="button"
                        class="hero-pill hero-pill-main rounded-full font-bold"
                        :disabled="
                            !clinical.treatmentPlan.canCompleteConsultation
                        "
                        data-testid="header-complete-consultation"
                        @click="requestComplete"
                        >Complete consultation</Button
                    >
                    <span
                        v-if="consultationCompleted"
                        class="text-[12.5px] font-medium text-muted-foreground"
                        >Consultation completed</span
                    >
                    <InputError
                        v-if="recallError && !treatmentError"
                        class="max-w-56 text-right"
                        :message="recallError"
                    />
                </div>
            </div>
            <p
                v-if="clinical.hold.isHeld || unsavedItems.length"
                class="text-right text-[12.5px] max-sm:text-left"
                data-testid="consultation-finish-bar"
            >
                <span
                    v-if="clinical.hold.isHeld"
                    class="block text-muted-foreground"
                    data-testid="held-notice"
                    >On Hold. The patient stays in Serving Now; resume the
                    consultation before saving or completing clinical
                    work.</span
                ><span
                    v-if="unsavedItems.length"
                    class="block text-warning-strong"
                    data-testid="finish-unsaved"
                    >Not saved yet: {{ unsavedItems.join(', ') }}</span
                >
            </p>
            <div
                v-if="!vitalsSectionOpen"
                class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7"
                data-testid="consultation-hero-vitals"
            >
                <div
                    v-for="tile in heroTiles"
                    :key="tile.label"
                    class="flex min-w-0 flex-col gap-0.5 rounded-[12px] bg-card px-3 py-2"
                >
                    <span
                        class="text-[12px] text-muted-foreground"
                        :title="tile.title"
                        >{{ tile.label }}</span
                    >
                    <strong
                        class="text-[15px] leading-6 font-bold tabular-nums"
                        :class="tile.tone"
                        >{{ tile.value
                        }}<span v-if="tile.unit" class="ml-0.5 font-bold">{{
                            tile.unit
                        }}</span></strong
                    >
                </div>
            </div>
            <div
                v-if="vitalsSectionOpen"
                id="consultation-vitals"
                class="space-y-2.5"
                data-testid="consultation-vitals-bar"
            >
                <fieldset :disabled="consultationCompleted" class="min-w-0">
                    <legend class="sr-only">Vital signs</legend>
                    <div
                        class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-8"
                    >
                        <div class="vital-tile col-span-2">
                            <span class="vital-label">BP (mmHg)</span>
                            <span class="flex items-center gap-1.5">
                                <input
                                    v-model="form.vitals.systolic_bp"
                                    data-vitals-field="systolic_bp"
                                    aria-label="Systolic BP"
                                    :aria-invalid="
                                        vitalError('systolic_bp')
                                            ? 'true'
                                            : undefined
                                    "
                                    inputmode="numeric"
                                    autocomplete="off"
                                    :class="vitalBox"
                                    @input="typeVital('systolic_bp', $event)"
                                    @blur="vitalsLeft.systolic_bp = true"
                                    @keydown.enter.prevent="
                                        enterVital('systolic_bp')
                                    "
                                /><strong aria-hidden="true">/</strong
                                ><input
                                    v-model="form.vitals.diastolic_bp"
                                    data-vitals-field="diastolic_bp"
                                    aria-label="Diastolic BP"
                                    :aria-invalid="
                                        vitalError('diastolic_bp')
                                            ? 'true'
                                            : undefined
                                    "
                                    inputmode="numeric"
                                    autocomplete="off"
                                    :class="vitalBox"
                                    @input="typeVital('diastolic_bp', $event)"
                                    @blur="vitalsLeft.diastolic_bp = true"
                                    @keydown.enter.prevent="
                                        enterVital('diastolic_bp')
                                    "
                                />
                            </span>
                            <InputError
                                :message="
                                    vitalError('systolic_bp') ||
                                    vitalError('diastolic_bp')
                                "
                            />
                        </div>
                        <div class="vital-tile">
                            <span class="vital-label">Temperature (°C)</span>
                            <input
                                v-model="form.vitals.temperature_celsius"
                                data-vitals-field="temperature_celsius"
                                aria-label="Temperature"
                                :aria-invalid="
                                    vitalError('temperature_celsius')
                                        ? 'true'
                                        : undefined
                                "
                                inputmode="decimal"
                                autocomplete="off"
                                :class="vitalBox"
                                @input="
                                    typeVital('temperature_celsius', $event)
                                "
                                @blur="vitalsLeft.temperature_celsius = true"
                                @keydown.enter.prevent="
                                    enterVital('temperature_celsius')
                                "
                            />
                            <InputError
                                :message="vitalError('temperature_celsius')"
                            />
                        </div>
                        <div class="vital-tile">
                            <span class="vital-label">Pulse (bpm)</span>
                            <input
                                v-model="form.vitals.pulse_bpm"
                                data-vitals-field="pulse_bpm"
                                aria-label="Pulse"
                                :aria-invalid="
                                    vitalError('pulse_bpm') ? 'true' : undefined
                                "
                                inputmode="numeric"
                                autocomplete="off"
                                :class="vitalBox"
                                @input="typeVital('pulse_bpm', $event)"
                                @blur="vitalsLeft.pulse_bpm = true"
                                @keydown.enter.prevent="enterVital('pulse_bpm')"
                            />
                            <InputError :message="vitalError('pulse_bpm')" />
                        </div>
                        <div class="vital-tile">
                            <span class="vital-label">SpO₂ (%)</span>
                            <input
                                v-model="form.vitals.spo2_percent"
                                data-vitals-field="spo2_percent"
                                aria-label="SpO₂"
                                :aria-invalid="
                                    vitalError('spo2_percent')
                                        ? 'true'
                                        : undefined
                                "
                                inputmode="decimal"
                                autocomplete="off"
                                :class="vitalBox"
                                @input="typeVital('spo2_percent', $event)"
                                @blur="vitalsLeft.spo2_percent = true"
                                @keydown.enter.prevent="
                                    enterVital('spo2_percent')
                                "
                            />
                            <InputError :message="vitalError('spo2_percent')" />
                        </div>
                        <div class="vital-tile">
                            <span class="vital-label">Weight (kg)</span>
                            <input
                                v-model="form.vitals.weight_kg"
                                data-vitals-field="weight_kg"
                                aria-label="Weight"
                                :aria-invalid="
                                    vitalError('weight_kg') ? 'true' : undefined
                                "
                                inputmode="decimal"
                                autocomplete="off"
                                :class="vitalBox"
                                @input="typeVital('weight_kg', $event)"
                                @blur="vitalsLeft.weight_kg = true"
                                @keydown.enter.prevent="enterVital('weight_kg')"
                            />
                            <InputError :message="vitalError('weight_kg')" />
                        </div>
                        <div class="vital-tile">
                            <span class="vital-label">Height (cm)</span>
                            <input
                                v-model="form.vitals.height_cm"
                                data-vitals-field="height_cm"
                                aria-label="Height"
                                :aria-invalid="
                                    vitalError('height_cm') ? 'true' : undefined
                                "
                                inputmode="decimal"
                                autocomplete="off"
                                :class="vitalBox"
                                @input="typeVital('height_cm', $event)"
                                @blur="vitalsLeft.height_cm = true"
                                @keydown.enter.prevent="enterVital('height_cm')"
                            />
                            <InputError :message="vitalError('height_cm')" />
                        </div>
                        <div class="vital-tile">
                            <span class="vital-label" title="Derived BMI"
                                >BMI</span
                            >
                            <strong
                                class="flex h-9 items-center text-[15px] font-bold tabular-nums"
                                >{{ bmi }}</strong
                            >
                        </div>
                    </div>
                </fieldset>
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1.5">
                    <Button
                        type="button"
                        class="hero-pill hero-pill-main rounded-full font-bold"
                        :disabled="
                            form.processing ||
                            consultationCompleted ||
                            clinical.hold.isHeld
                        "
                        data-testid="save-vitals"
                        @click="saveVitals"
                        >Save vital signs</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        class="hero-pill rounded-full border border-black/15 bg-card font-semibold text-foreground hover:bg-muted dark:border-white/15"
                        :disabled="form.processing"
                        data-testid="cancel-vitals"
                        @click="cancelVitals"
                        >Cancel</Button
                    >
                    <span
                        class="text-xs text-muted-foreground"
                        data-testid="vitals-save-hint"
                        >Press Enter for the next box.</span
                    >
                    <span class="text-xs text-muted-foreground"
                        >Vitals save with the clinical record.</span
                    >
                </div>
            </div>
            <!-- TRI-1c: the vitals were copied from triage when the consultation started. TRI-1d (Daniel): while the
                 doctor has unsaved changes the label stays, marked "(edited)"; saving a change clears the triage source
                 on the server, so the label goes. -->
            <p
                v-if="clinical.vitals.fromTriage"
                class="text-xs text-muted-foreground"
                data-testid="vitals-from-triage"
            >
                From triage, last taken by
                {{
                    clinical.vitals.fromTriage.recordedBy ??
                    'a clinic assistant'
                }}
                at {{ clinical.vitals.fromTriage.recordedAt
                }}<span
                    v-if="vitalsUnsaved"
                    class="font-medium text-warning-strong"
                    data-testid="vitals-from-triage-edited"
                >
                    (edited)</span
                >.
            </p>
            <span
                v-if="vitalsUnsaved && !vitalsSectionOpen"
                class="block text-xs font-medium text-warning-strong"
                data-testid="vitals-unsaved"
                >Not saved yet</span
            >
            <p
                v-if="allergyLine"
                class="flex items-start gap-2 rounded-[12px] px-3.5 py-2.5 text-[13px] font-semibold"
                :class="allergyLine.tone"
                role="status"
                data-testid="consultation-allergy-line"
            >
                <AlertTriangle
                    v-if="allergyLine.warn"
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <span class="min-w-0 break-words">{{ allergyLine.text }}</span>
            </p>
            <nav
                class="flex flex-wrap items-center gap-x-1 gap-y-1 text-[14px]"
                aria-label="Consultation links"
                data-testid="consultation-hero-links"
            >
                <button
                    type="button"
                    class="hero-link"
                    :aria-expanded="vitalsSectionOpen"
                    aria-controls="consultation-vitals"
                    title="Record vital signs"
                    :disabled="consultationCompleted"
                    @click="openVitals"
                >
                    Record vital signs
                </button>
                <button
                    v-if="bpTrend.length > 1"
                    type="button"
                    class="hero-link"
                    @click="scrollToSection('consultation-past-visits-card')"
                >
                    BP trend
                </button>
                <button
                    type="button"
                    class="hero-link"
                    @click="openPreviousConsultations"
                >
                    All past consultations
                </button>
                <Link
                    v-if="clinical.visit.triageViewUrl"
                    :href="`${clinical.visit.triageViewUrl}?from=consultation`"
                    class="hero-link"
                    data-testid="consultation-view-triage"
                    >View triage</Link
                >
                <Link
                    v-if="canViewPatient"
                    :href="`/patients/${encodeURIComponent(clinical.patient.patientNumber)}`"
                    class="hero-link"
                    >View profile</Link
                >
                <Link
                    v-if="billViewUrl"
                    :href="billViewUrl"
                    class="hero-link"
                    data-testid="consultation-view-bill"
                    >View bill</Link
                >
            </nav>
        </section>
        <div
            v-if="stateError"
            role="alert"
            class="flex items-start gap-2 rounded-lg border border-destructive/20 bg-destructive/5 p-3 text-sm text-destructive"
        >
            <AlertTriangle class="mt-0.5 size-4 shrink-0" />
            {{ stateError }}
        </div>
        <div
            v-if="holdError"
            role="alert"
            class="rounded-lg border border-destructive/20 bg-destructive/5 p-3 text-sm text-destructive"
        >
            {{ holdError }}
        </div>
        <div
            v-if="recordDrifted"
            role="alert"
            class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-warning/25 bg-warning/10 p-3 text-sm text-warning-strong"
        >
            <span class="flex items-start gap-2">
                <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                This record has changed elsewhere. Reload to see the latest
                version - your edits have not been saved.
            </span>
            <Button
                type="button"
                size="sm"
                variant="outline"
                @click="adoptLatestRecord"
            >
                Reload
            </Button>
        </div>

        <ReadOnlyBanner
            v-if="consultationCompleted"
            message="Consultation completed. The note, vitals, diagnoses and treatment plan are read only."
        />
        <div
            class="grid min-h-0 items-start gap-4 lg:grid-cols-2"
            data-testid="consultation-columns"
        >
            <div
                class="min-w-0 space-y-3"
                data-testid="consultation-record-column"
            >
                <div
                    id="consultation-record"
                    data-testid="consultation-note-card"
                    aria-label="Note and diagnoses"
                    class="scroll-mt-3 space-y-3 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                >
                    <form
                        id="consultation-record-form"
                        class="space-y-4"
                        data-testid="consultation-record-card"
                        @submit.prevent="save"
                    >
                        <!-- Prototype (owner, 21 Dec 2026): no help line or visit bar (the visit reason is in the blue card); the save
                             state shows only while there is something to say. -->
                        <p
                            v-if="
                                form.processing ||
                                form.recentlySuccessful ||
                                form.isDirty
                            "
                            class="text-right text-xs text-muted-foreground"
                            role="status"
                            data-testid="record-top-bar"
                        >
                            <template v-if="form.processing"
                                >Saving clinical record…</template
                            >
                            <template v-else-if="form.recentlySuccessful"
                                >Saved.</template
                            >
                            <template v-else>Unsaved changes</template>
                        </p>
                        <!-- UI-P0-2 (audit S-03): after Complete consultation the record is read only until it is reopened. -->
                        <fieldset
                            :disabled="consultationCompleted"
                            class="min-w-0 space-y-4"
                        >
                            <section class="space-y-2">
                                <div>
                                    <h2
                                        id="clinical-note-heading"
                                        class="font-semibold"
                                        title="Consultation findings only. This is separate from the Visit Reason."
                                    >
                                        Clinical note
                                    </h2>
                                </div>
                                <div
                                    class="overflow-hidden rounded-[10px] border border-[#c7c7cc] bg-card focus-within:border-[#007aff] dark:border-white/20"
                                >
                                    <textarea
                                        v-model="form.clinical_note"
                                        aria-labelledby="clinical-note-heading"
                                        maxlength="20000"
                                        rows="4"
                                        class="block min-h-24 w-full resize-y border-0 bg-card px-2.5 py-2 text-[15px] leading-relaxed outline-none"
                                        placeholder="Record the clinical consultation note…"
                                    />
                                    <InputError
                                        :message="form.errors.clinical_note"
                                    />
                                    <div
                                        v-if="
                                            showNoteVitals ||
                                            filledFromNote.length
                                        "
                                        role="status"
                                        aria-live="polite"
                                        data-testid="note-vitals-suggestion"
                                        class="space-y-2 border-t bg-card-quiet px-3 py-2 text-xs"
                                    >
                                        <div
                                            v-if="filledFromNote.length"
                                            class="flex flex-wrap items-center gap-x-3 gap-y-2"
                                        >
                                            <p
                                                class="min-w-0 basis-full sm:flex-1 sm:basis-0"
                                            >
                                                Filled from your note:
                                                {{
                                                    filledFromNote.join(' · ')
                                                }}. Check them, then save.
                                            </p>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                class="max-lg:h-11"
                                                data-testid="note-vitals-undo"
                                                @click="undoNoteVitals"
                                                >Undo</Button
                                            >
                                        </div>
                                        <p
                                            v-if="
                                                filledFromNote.length &&
                                                filledChecks.length
                                            "
                                            class="flex items-start gap-1.5 font-medium text-warning-strong"
                                            data-testid="note-vitals-check"
                                        >
                                            <AlertTriangle
                                                class="mt-0.5 size-3.5 shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span
                                                >Check:
                                                {{ filledChecks.join(', ') }}
                                                (at or past the clinic's red
                                                limit; is it a typo in the
                                                note?)
                                                <span
                                                    v-if="clinical.vitalLimits"
                                                    class="font-normal text-muted-foreground"
                                                    >{{
                                                        triageGuidelineLabel
                                                    }}</span
                                                ></span
                                            >
                                        </p>
                                        <p
                                            v-if="
                                                noteVitalsPlan.skippedDetails
                                                    .length
                                            "
                                            class="text-muted-foreground"
                                        >
                                            Not filled:
                                            {{
                                                noteVitalsPlan.skippedDetails
                                                    .map(
                                                        (item) =>
                                                            `${item.label} (box already has ${item.current})`,
                                                    )
                                                    .join(', ')
                                            }}.
                                        </p>
                                        <p
                                            v-if="
                                                showNoteVitals &&
                                                noteVitals.notRead.length
                                            "
                                            class="text-muted-foreground"
                                        >
                                            Not read:
                                            {{ noteVitals.notRead.join(', ') }}.
                                            Enter them in the vitals boxes in
                                            the units KPJaya takes.
                                        </p>
                                    </div>
                                    <!-- Rebuild page 9: the prototype shows no counter; it appears near the limit. -->
                                    <p
                                        v-if="form.clinical_note.length > 18000"
                                        class="px-4 pb-2 text-right text-xs text-muted-foreground tabular-nums"
                                    >
                                        {{
                                            form.clinical_note.length.toLocaleString()
                                        }}
                                        / 20,000
                                    </p>
                                </div>
                            </section>
                            <!-- Prototype (owner, 21 Dec 2026): quick phrases add a sentence to the note. -->
                            <div
                                class="flex flex-wrap items-center gap-1.5"
                                data-testid="quick-phrases"
                            >
                                <span class="text-xs text-muted-foreground"
                                    >Quick phrases:</span
                                >
                                <button
                                    v-for="phrase in QUICK_PHRASES"
                                    :key="phrase"
                                    type="button"
                                    class="quick-phrase rounded-full border border-black/10 text-xs hover:bg-muted dark:border-white/15"
                                    @click="addPhrase(phrase)"
                                >
                                    {{ phrase }}
                                </button>
                            </div>
                            <p
                                v-if="irisMessage"
                                role="status"
                                class="rounded-2xl bg-warning-wash px-4 py-2.5 text-sm text-warning-strong"
                                data-testid="iris-message"
                            >
                                {{ irisMessage }}
                            </p>
                            <IrisConsultationSuggestions
                                v-if="irisSuggestions"
                                :suggestions="irisSuggestions"
                                :added-diagnoses="irisAddedDiagnoses"
                                :added-medicines="irisAddedMedicines"
                                @add-diagnosis="addIrisDiagnosis"
                                @add-medicine="addIrisMedicine"
                                @dismiss="dismissIris"
                            />

                            <section class="space-y-2">
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <div>
                                        <h2
                                            class="font-semibold"
                                            title="Structured codes are optional in Phase 2A."
                                        >
                                            Diagnoses
                                        </h2>
                                    </div>
                                </div>
                                <InputError :message="form.errors.diagnoses" />
                                <!-- Prototype (owner, 21 Dec 2026): each diagnosis is a blue chip-like field with Primary and remove
                                     beside it, then a dashed "+ Add diagnosis" pill; the optional code opens from "+ Add code". -->
                                <div class="flex flex-col gap-2">
                                    <div
                                        v-for="(
                                            diagnosis, index
                                        ) in form.diagnoses"
                                        :key="index"
                                        class="grid gap-1"
                                        data-testid="diagnosis-row"
                                    >
                                        <div class="flex items-center gap-1.5">
                                            <label class="min-w-0 flex-1"
                                                ><span class="sr-only">{{
                                                    diagnosis.is_primary
                                                        ? 'Primary diagnosis'
                                                        : `Diagnosis ${index + 1}`
                                                }}</span>
                                                <input
                                                    v-model="
                                                        diagnosis.diagnosis_text
                                                    "
                                                    maxlength="500"
                                                    placeholder="Diagnosis"
                                                    class="diagnosis-chip h-8 w-full rounded-full border border-transparent bg-[#e8f0fe] px-3 text-[13px] font-semibold text-[#1a4fa0] outline-none placeholder:font-normal hover:border-primary/30 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40 dark:bg-primary/15 dark:text-primary"
                                                />
                                            </label>
                                            <label
                                                class="flex shrink-0 items-center gap-1 text-xs"
                                                :class="
                                                    diagnosis.is_primary
                                                        ? 'font-semibold text-primary'
                                                        : 'text-muted-foreground'
                                                "
                                            >
                                                <input
                                                    type="radio"
                                                    :checked="
                                                        diagnosis.is_primary
                                                    "
                                                    @change="setPrimary(index)"
                                                />
                                                Primary
                                            </label>
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                class="shrink-0 rounded-full"
                                                aria-label="Remove diagnosis"
                                                @click="removeDiagnosis(index)"
                                            >
                                                <Trash2 class="size-4" />
                                            </Button>
                                        </div>
                                        <InputError
                                            :message="
                                                form.errors[
                                                    `diagnoses.${index}.diagnosis_text`
                                                ]
                                            "
                                        />
                                        <div
                                            v-if="showCode(index)"
                                            class="grid gap-2 sm:grid-cols-2"
                                        >
                                            <label class="text-xs"
                                                ><span>Code</span>
                                                <input
                                                    v-model="
                                                        diagnosis.diagnosis_code
                                                    "
                                                    maxlength="50"
                                                    class="mt-1 h-10 w-full rounded-[10px] !border-[1px] border-0 border-solid !border-[#c7c7cc] border-input bg-card px-3 text-[14px] shadow-none outline-none focus-visible:!border-[#006ae0] focus-visible:ring-3 focus-visible:ring-[#006ae0]/20 dark:!border-white/20"
                                                />
                                                <InputError
                                                    :message="
                                                        form.errors[
                                                            `diagnoses.${index}.diagnosis_code`
                                                        ]
                                                    "
                                                />
                                            </label>
                                            <label class="text-xs"
                                                ><span>Code system</span>
                                                <input
                                                    v-model="
                                                        diagnosis.code_system
                                                    "
                                                    maxlength="50"
                                                    class="mt-1 h-10 w-full rounded-[10px] !border-[1px] border-0 border-solid !border-[#c7c7cc] border-input bg-card px-3 text-[14px] shadow-none outline-none focus-visible:!border-[#006ae0] focus-visible:ring-3 focus-visible:ring-[#006ae0]/20 dark:!border-white/20"
                                                />
                                                <InputError
                                                    :message="
                                                        form.errors[
                                                            `diagnoses.${index}.code_system`
                                                        ]
                                                    "
                                                />
                                            </label>
                                        </div>
                                        <button
                                            v-else
                                            type="button"
                                            class="code-link w-fit pl-3 text-xs font-medium text-link hover:underline"
                                            @click="codeOpen[index] = true"
                                        >
                                            + Add code
                                        </button>
                                    </div>
                                    <!-- Diagnosis design A (owner, 21 Dec 2026): one search box, then the doctor's most-used
                                         diagnoses and the last visit's diagnosis as one-tap chips. -->
                                    <DiagnosisPresetPicker
                                        data-testid="add-diagnosis-tile"
                                        :visit-number="
                                            clinical.visit.visitNumber
                                        "
                                        :branch-id="clinical.branch.id"
                                        :searchable="
                                            clinical.encounter
                                                .canChooseDiagnosisPreset
                                        "
                                        :disabled="
                                            clinical.hold.isHeld ||
                                            form.processing ||
                                            recordDrifted ||
                                            form.diagnoses.length >= 20
                                        "
                                        @select="choosePreset"
                                    />
                                    <div
                                        v-if="
                                            (frequentDiagnoses?.length ?? 0) >
                                                0 || lastVisitDiagnosis
                                        "
                                        class="flex flex-wrap items-center gap-1.5 text-[12.5px]"
                                        data-testid="diagnosis-quick-chips"
                                    >
                                        <span
                                            v-if="frequentDiagnoses?.length"
                                            class="w-full text-muted-foreground"
                                            >Your most used (one tap):</span
                                        >
                                        <button
                                            v-for="item in frequentDiagnoses ??
                                            []"
                                            :key="item.text"
                                            type="button"
                                            class="quick-phrase rounded-full border border-border bg-card px-2.5 hover:bg-muted disabled:opacity-50"
                                            :disabled="
                                                hasDiagnosis(item.text) ||
                                                form.diagnoses.length >= 20
                                            "
                                            @click="
                                                choosePreset(
                                                    item.text,
                                                    item.code,
                                                    item.codeSystem ?? 'ICD-10',
                                                )
                                            "
                                        >
                                            {{ item.text }}
                                        </button>
                                        <button
                                            v-if="lastVisitDiagnosis"
                                            type="button"
                                            class="quick-phrase rounded-full border border-primary px-2.5 text-primary hover:bg-primary/10 disabled:opacity-50"
                                            :disabled="
                                                hasDiagnosis(
                                                    lastVisitDiagnosis,
                                                ) || form.diagnoses.length >= 20
                                            "
                                            data-testid="diagnosis-same-as-last"
                                            @click="
                                                choosePreset(lastVisitDiagnosis)
                                            "
                                        >
                                            ↻ Same as last visit:
                                            {{ lastVisitDiagnosis }}
                                        </button>
                                    </div>
                                </div>
                            </section>
                        </fieldset>
                    </form>
                    <section
                        class="border-t border-border pt-3"
                        id="consultation-past-visits-card"
                        data-testid="consultation-past-visits"
                        aria-labelledby="past-visits-heading"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <h2
                                id="past-visits-heading"
                                class="text-[15px] font-semibold"
                            >
                                Past visits
                            </h2>
                        </div>
                        <p
                            v-if="!pastVisits.length"
                            class="mt-2 text-[13px] text-muted-foreground"
                        >
                            No earlier consultations recorded.
                        </p>
                        <ul v-else class="mt-2 divide-y">
                            <!-- Prototype (owner, 21 Dec 2026): one line per visit: date · doctor · diagnosis · BP. -->
                            <li
                                v-for="visit in pastVisits"
                                :key="visit.viewUrl"
                                class="py-1.5 text-[13px] break-words"
                            >
                                <strong class="font-semibold tabular-nums">{{
                                    formatDate(
                                        visit.startedAt,
                                        clinical.branch.timezone,
                                    )
                                }}</strong>
                                · {{ visit.attendingClinician }} ·
                                {{
                                    visit.primaryDiagnosis ??
                                    visit.visitReason ??
                                    'No reason recorded'
                                }}<template v-if="visit.bloodPressure">
                                    · BP {{ visit.bloodPressure.systolic }}/{{
                                        visit.bloodPressure.diastolic
                                    }}</template
                                >
                            </li>
                        </ul>
                        <div
                            v-if="bpTrend.length > 1"
                            class="mt-2 border-t pt-2 text-[13px]"
                            data-testid="consultation-bp-trend"
                        >
                            <p class="text-muted-foreground">
                                BP trend, newest first
                            </p>
                            <ul class="mt-1 space-y-0.5 tabular-nums">
                                <li
                                    v-for="visit in bpTrend"
                                    :key="visit.viewUrl"
                                    class="whitespace-nowrap"
                                >
                                    {{ visit.bloodPressure?.systolic }}/{{
                                        visit.bloodPressure?.diastolic
                                    }}
                                    <span class="text-muted-foreground"
                                        >({{
                                            formatDate(
                                                visit.startedAt,
                                                clinical.branch.timezone,
                                            )
                                        }})</span
                                    >
                                </li>
                            </ul>
                        </div>
                    </section>
                    <FollowUpPicker
                        :visit-number="clinical.visit.visitNumber"
                        :branch-id="clinical.branch.id"
                        :follow-up="followUp ?? null"
                    />
                    <!-- Rebuild page 9: Allergies, Conditions and Payment sit in the note card, as in the prototype. -->
                    <section
                        id="consultation-allergies"
                        class="border-t border-border pt-3"
                    >
                        <!-- Allergies design B (owner, 21 Dec 2026): pill tabs, one part open; the allergy line also stays in the
                             blue card, and a warning dot marks a tab that needs a look. -->
                        <div
                            role="tablist"
                            aria-label="Allergies, conditions and payment"
                            class="relative flex rounded-full bg-muted p-1"
                            data-testid="consultation-safety-tabs"
                        >
                            <SlidingPill />
                            <button
                                v-for="tab in safetyTabs"
                                :key="tab.key"
                                type="button"
                                role="tab"
                                :aria-selected="safetyTab === tab.key"
                                class="relative inline-flex flex-1 items-center justify-center gap-1.5 rounded-full text-[12.5px] font-semibold text-muted-foreground transition-colors aria-selected:text-foreground"
                                @click="safetyTab = tab.key"
                            >
                                {{ tab.label }}
                                <Check
                                    v-if="tab.ok"
                                    class="size-3.5 text-success"
                                    aria-label="reviewed"
                                />
                                <span
                                    v-if="tab.count !== null"
                                    class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                                    >{{ tab.count }}</span
                                >
                                <span
                                    v-if="tab.warn"
                                    class="size-2 rounded-full bg-warning"
                                    aria-label="needs a look"
                                />
                            </button>
                        </div>
                        <div>
                            <AllergyProblemPanel
                                :section="
                                    safetyTab === 'payment'
                                        ? undefined
                                        : safetyTab
                                "
                                v-show="safetyTab !== 'payment'"
                                :visit-number="clinical.visit.visitNumber"
                                :branch-id="clinical.branch.id"
                                :time-zone="clinical.branch.timezone"
                                :allergies="clinical.allergies"
                                :problems="clinical.problems"
                            />
                        </div>
                        <div
                            v-show="safetyTab === 'payment'"
                            class="min-w-0 space-y-2 p-4"
                            data-testid="consultation-payment-method"
                        >
                            <div class="text-xs font-medium">
                                Payment method
                            </div>
                            <span
                                class="inline-flex max-w-full rounded-md bg-muted px-2 py-1 text-xs break-words"
                                >{{ clinical.visit.paymentMethodLabel }}</span
                            >
                            <p
                                v-if="clinical.visit.panelEstimate?.over"
                                data-testid="consultation-panel-estimate"
                                class="flex items-start gap-2 text-xs text-warning-strong"
                            >
                                <span
                                    aria-hidden="true"
                                    class="mt-1 size-2 shrink-0 rounded-full bg-current"
                                />
                                <span>
                                    Estimated Panel total
                                    {{
                                        myrNoBreak(
                                            clinical.visit.panelEstimate
                                                .totalSen,
                                        )
                                    }}
                                    is over the
                                    {{
                                        myrNoBreak(
                                            clinical.visit.panelEstimate
                                                .limitSen,
                                        )
                                    }}
                                    limit. Estimate only<template
                                        v-if="
                                            clinical.visit.panelEstimate.partial
                                        "
                                        >: some items have no Panel price
                                        yet.</template
                                    ><template v-else>.</template>
                                </span>
                            </p>
                            <div
                                v-if="clinical.visit.isPanel && panelNote"
                                data-testid="consultation-panel-note"
                                class="space-y-1 text-xs text-muted-foreground"
                            >
                                <div>Panel note</div>
                                <div class="break-words whitespace-pre-wrap">
                                    {{ panelNote }}
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
                <FamilyWaitingCard
                    v-if="clinical.familyWaiting"
                    :family="clinical.familyWaiting"
                />

                <DispensaryAttentionPanel
                    :items="clinical.dispensaryAttention"
                />
            </div>
            <div
                class="min-w-0 space-y-3"
                data-testid="consultation-plan-column"
            >
                <!-- Prototype (owner, 21 Dec 2026): one card with the plan, then "Documents and next step" as pill buttons
                     and Send to treatment room; a document or the treatment room opens below the pills. -->
                <div
                    id="consultation-orders"
                    aria-label="Medicines and services"
                    class="scroll-mt-3 space-y-3 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                >
                    <PackageSuggestionsStrip
                        :suggestions="packageSuggestions"
                        :visit-number="clinical.visit.visitNumber"
                        :in-plan="packagesInPlan"
                        :add="addPackageToPlan"
                    />
                    <div data-testid="consultation-treatment-pane">
                        <TreatmentPlanPanel
                            ref="treatmentPlanPanelRef"
                            @request-complete="requestComplete"
                            :visit-number="clinical.visit.visitNumber"
                            :branch-id="clinical.branch.id"
                            :plan="clinical.treatmentPlan"
                            :visit-version="clinical.visit.lockVersion"
                            :queue-version="clinical.queue.lockVersion"
                            :encounter-version="clinical.encounter.lockVersion"
                            :allergies="clinical.allergies"
                        />
                    </div>
                    <section
                        v-if="hasDocuments || showTreatmentRoom"
                        class="space-y-2 border-t border-border pt-3"
                        aria-labelledby="documents-heading"
                    >
                        <h2
                            id="documents-heading"
                            class="text-[13px] font-semibold text-muted-foreground"
                        >
                            Documents and next step
                        </h2>
                        <!-- Documents design A (owner, 21 Dec 2026): one row per document and the treatment room, with its
                             status (green once issued) and one clear button on the right. -->
                        <div
                            aria-label="Documents"
                            class="flex flex-col"
                            data-testid="consultation-documents"
                        >
                            <article
                                v-if="
                                    page.props.auth.permissions.includes(
                                        'medical_certificates.view.own',
                                    )
                                "
                                class="doc-row"
                                data-testid="document-card-mc"
                            >
                                <span class="doc-icon" aria-hidden="true"
                                    >MC</span
                                >
                                <div class="min-w-0 flex-1">
                                    <h3 class="text-[13px] font-semibold">
                                        Medical certificate
                                    </h3>
                                    <p
                                        v-if="
                                            clinical.visit
                                                .currentMedicalCertificate
                                        "
                                        class="text-xs font-semibold text-success"
                                    >
                                        ✓ Issued ·
                                        {{
                                            clinical.visit
                                                .currentMedicalCertificate
                                                .number
                                        }}
                                    </p>
                                    <p
                                        v-else
                                        class="text-xs text-muted-foreground"
                                    >
                                        Sick leave for this visit · not issued
                                    </p>
                                </div>
                                <!-- Page review 20 (owner, 8 Dec 2026): the current copy prints in one click; the server sends it only to a viewer who may print it. -->
                                <a
                                    v-if="
                                        clinical.visit.currentMedicalCertificate
                                    "
                                    :href="`/visits/${clinical.visit.visitNumber}/medical-certificates/${clinical.visit.currentMedicalCertificate.id}?print=1`"
                                    target="_blank"
                                    rel="noopener"
                                    :title="
                                        clinical.visit.currentMedicalCertificate
                                            .number
                                    "
                                    class="doc-button"
                                    data-testid="consultation-print-mc"
                                    ><Printer
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />Print MC<span class="sr-only"
                                        >(opens in a new tab)</span
                                    ></a
                                >
                                <button
                                    type="button"
                                    class="doc-button aria-expanded:border-primary aria-expanded:bg-primary/5"
                                    :aria-expanded="
                                        documentPanel === 'certificates'
                                    "
                                    aria-controls="consultation-document-panel"
                                    data-testid="consultation-open-mc"
                                    @click="toggleDocument('certificates')"
                                >
                                    {{
                                        documentAction(
                                            'certificates',
                                            'medical_certificates.issue.own',
                                            'Issue',
                                            clinical.visit
                                                .currentMedicalCertificate,
                                        )
                                    }}<span class="sr-only">
                                        Medical certificates</span
                                    >
                                </button>
                            </article>
                            <article
                                v-if="
                                    page.props.auth.permissions.includes(
                                        'referrals.view.own',
                                    )
                                "
                                class="doc-row"
                                data-testid="document-card-referral"
                            >
                                <span class="doc-icon" aria-hidden="true"
                                    >RF</span
                                >
                                <div class="min-w-0 flex-1">
                                    <h3 class="text-[13px] font-semibold">
                                        Referral letter
                                    </h3>
                                    <p
                                        v-if="clinical.visit.currentReferral"
                                        class="text-xs font-semibold text-success"
                                    >
                                        ✓ Issued ·
                                        {{
                                            clinical.visit.currentReferral
                                                .number
                                        }}
                                    </p>
                                    <p
                                        v-else
                                        class="text-xs text-muted-foreground"
                                    >
                                        To a specialist or hospital · not
                                        written
                                    </p>
                                </div>
                                <!-- Page review 20 (owner, 8 Dec 2026): the current copy prints in one click; the server sends it only to a viewer who may print it. -->
                                <a
                                    v-if="clinical.visit.currentReferral"
                                    :href="`/visits/${clinical.visit.visitNumber}/referrals/${clinical.visit.currentReferral.id}`"
                                    target="_blank"
                                    rel="noopener"
                                    :title="
                                        clinical.visit.currentReferral.number
                                    "
                                    class="doc-button"
                                    data-testid="consultation-print-referral"
                                    ><Printer
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />Print referral<span class="sr-only"
                                        >(opens in a new tab)</span
                                    ></a
                                >
                                <button
                                    type="button"
                                    class="doc-button aria-expanded:border-primary aria-expanded:bg-primary/5"
                                    :aria-expanded="
                                        documentPanel === 'referrals'
                                    "
                                    aria-controls="consultation-document-panel"
                                    data-testid="consultation-open-referral"
                                    @click="toggleDocument('referrals')"
                                >
                                    {{
                                        documentAction(
                                            'referrals',
                                            'referrals.issue.own',
                                            'Write',
                                            clinical.visit.currentReferral,
                                        )
                                    }}<span class="sr-only">
                                        Referral letters</span
                                    >
                                </button>
                            </article>
                            <article
                                v-if="
                                    page.props.auth.permissions.includes(
                                        'attendance_documents.view.own',
                                    )
                                "
                                class="doc-row"
                                data-testid="document-card-attendance"
                            >
                                <span class="doc-icon" aria-hidden="true"
                                    >TS</span
                                >
                                <div class="min-w-0 flex-1">
                                    <h3 class="text-[13px] font-semibold">
                                        Time slip
                                    </h3>
                                    <p
                                        v-if="clinical.visit.currentAttendance"
                                        class="text-xs font-semibold text-success"
                                    >
                                        ✓ Issued ·
                                        {{
                                            clinical.visit.currentAttendance
                                                .number
                                        }}
                                    </p>
                                    <p
                                        v-else
                                        class="text-xs text-muted-foreground"
                                    >
                                        For work or school · not written
                                    </p>
                                </div>
                                <!-- Page review 20 (owner, 8 Dec 2026): the current copy prints in one click; the server sends it only to a viewer who may print it. -->
                                <a
                                    v-if="clinical.visit.currentAttendance"
                                    :href="`/visits/${clinical.visit.visitNumber}/attendance/${clinical.visit.currentAttendance.id}`"
                                    target="_blank"
                                    rel="noopener"
                                    :title="
                                        clinical.visit.currentAttendance.number
                                    "
                                    class="doc-button"
                                    data-testid="consultation-print-attendance"
                                    ><Printer
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />Print letter<span class="sr-only"
                                        >(opens in a new tab)</span
                                    ></a
                                >
                                <button
                                    type="button"
                                    class="doc-button aria-expanded:border-primary aria-expanded:bg-primary/5"
                                    :aria-expanded="
                                        documentPanel === 'attendance'
                                    "
                                    aria-controls="consultation-document-panel"
                                    data-testid="consultation-open-attendance"
                                    @click="toggleDocument('attendance')"
                                >
                                    {{
                                        documentAction(
                                            'attendance',
                                            'attendance_documents.issue.own',
                                            'Write',
                                            clinical.visit.currentAttendance,
                                        )
                                    }}<span class="sr-only"> time slip</span>
                                </button>
                            </article>
                            <article
                                v-if="showTreatmentRoom"
                                class="doc-row"
                                data-testid="document-card-treatment-room"
                            >
                                <span class="doc-icon" aria-hidden="true"
                                    >TR</span
                                >
                                <div class="min-w-0 flex-1">
                                    <h3 class="text-[13px] font-semibold">
                                        Treatment room
                                    </h3>
                                    <p class="text-xs text-muted-foreground">
                                        Nebuliser, dressing, injection
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="doc-button aria-expanded:border-primary aria-expanded:bg-primary/5"
                                    :aria-expanded="treatmentOpen"
                                    aria-controls="consultation-treatment-room"
                                    data-testid="consultation-open-treatment-room"
                                    @click="treatmentOpen = !treatmentOpen"
                                >
                                    Send<span class="sr-only">
                                        to treatment room</span
                                    >
                                </button>
                            </article>
                        </div>
                        <div
                            v-if="documentPanel"
                            id="consultation-document-panel"
                            class="min-w-0 pt-2"
                            data-testid="consultation-document-panel"
                        >
                            <div class="mb-3 flex items-center gap-2">
                                <h3 class="font-semibold">
                                    {{ documentTitles[documentPanel] }}
                                </h3>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="ml-auto min-h-11 rounded-full lg:min-h-9"
                                    @click="documentPanel = null"
                                    ><X
                                        class="size-4"
                                        aria-hidden="true"
                                    />Close</Button
                                >
                            </div>
                            <MedicalCertificatesIndex
                                v-if="
                                    documentPanel === 'certificates' &&
                                    certificates
                                "
                                :certificates="certificates"
                                embedded
                            />
                            <ReferralsIndex
                                v-else-if="
                                    documentPanel === 'referrals' && referrals
                                "
                                :referrals="referrals"
                                embedded
                            />
                            <AttendanceIndex
                                v-else-if="
                                    documentPanel === 'attendance' && attendance
                                "
                                :attendance="attendance"
                                embedded
                            />
                            <p
                                v-else-if="props[documentPanel] === null"
                                class="text-sm text-muted-foreground"
                            >
                                You cannot open these documents here.
                            </p>
                            <p v-else class="text-sm text-muted-foreground">
                                Loading…
                            </p>
                        </div>
                        <div
                            v-if="showTreatmentRoom && treatmentOpen"
                            id="consultation-treatment-room"
                            aria-label="Treatment room"
                            class="space-y-3 rounded-2xl bg-card-quiet p-4"
                            data-testid="consultation-treatment-room"
                        >
                            <!-- Owner, 21 Dec 2026: with one treatment room there is nothing to choose; the call goes there. -->
                            <p class="text-[12.5px] text-muted-foreground">
                                {{
                                    (treatmentRooms?.length ?? 0) === 1
                                        ? `The TV calls the patient to ${treatmentRooms![0].name}.`
                                        : 'Choose a room; the TV calls the patient there.'
                                }}
                                You can also record their treatment step. The
                                consultation stays with you.
                            </p>
                            <div
                                v-if="
                                    clinical.queue.canRecall &&
                                    (treatmentRooms?.length ?? 0) > 0
                                "
                                class="flex flex-col gap-1"
                            >
                                <div class="flex flex-col items-start gap-3">
                                    <template
                                        v-if="(treatmentRooms?.length ?? 0) > 1"
                                    >
                                        <!-- Page review 20 (owner, 8 Dec 2026, tab layout C): up to four rooms are cards to pick from;
                                             a longer list keeps the dropdown. -->
                                        <div
                                            v-if="
                                                (treatmentRooms?.length ?? 0) <=
                                                4
                                            "
                                            role="radiogroup"
                                            aria-label="Treatment room"
                                            :aria-describedby="
                                                treatmentError
                                                    ? 'recall-error'
                                                    : undefined
                                            "
                                            class="grid w-full grid-cols-2 gap-2"
                                            data-testid="treatment-room-cards"
                                        >
                                            <button
                                                v-for="room in treatmentRooms ??
                                                []"
                                                :key="room.id"
                                                type="button"
                                                role="radio"
                                                :aria-checked="
                                                    treatmentRoomId === room.id
                                                "
                                                class="flex min-h-14 items-center gap-2 rounded-2xl px-4 py-3 text-left text-sm font-medium transition-colors focus-visible:ring-3 focus-visible:ring-ring/40 focus-visible:outline-none"
                                                :class="
                                                    treatmentRoomId === room.id
                                                        ? 'bg-primary/10 text-primary ring-2 ring-primary'
                                                        : treatmentError
                                                          ? 'bg-destructive/10 hover:bg-destructive/15'
                                                          : 'bg-card-quiet hover:bg-muted'
                                                "
                                                @click="
                                                    treatmentRoomId = room.id
                                                "
                                            >
                                                <Check
                                                    v-if="
                                                        treatmentRoomId ===
                                                        room.id
                                                    "
                                                    class="size-4 shrink-0"
                                                    aria-hidden="true"
                                                />
                                                <span
                                                    class="min-w-0 truncate"
                                                    >{{ room.name }}</span
                                                >
                                            </button>
                                        </div>
                                        <OperationalSelect
                                            v-else
                                            v-model="treatmentRoomId"
                                            label="Treatment room"
                                            placeholder="Treatment room"
                                            trigger-class="h-8 w-40"
                                            :describedby="
                                                treatmentError
                                                    ? 'recall-error'
                                                    : undefined
                                            "
                                            :invalid="treatmentError"
                                            :options="
                                                (treatmentRooms ?? []).map(
                                                    (room) => ({
                                                        value: room.id,
                                                        label: room.name,
                                                    }),
                                                )
                                            "
                                        />
                                    </template>
                                    <!-- prettier-ignore -->
                                    <Button
                                    type="button"
                                    class="rounded-full"
                                    :disabled="recallProcessing || callNextProcessing"
                                    :aria-describedby="treatmentError ? 'recall-error' : undefined"
                                    data-testid="call-treatment"
                                    @click="callToTreatment"
                                >
                                    <Megaphone class="size-4" /> Call to treatment room
                                </Button>
                                </div>
                                <InputError
                                    v-if="treatmentError"
                                    id="recall-error"
                                    class="max-w-72"
                                    :message="recallError"
                                />
                            </div>
                            <TreatmentProgressActions
                                v-if="
                                    treatmentProgress?.canManage &&
                                    !consultationCompleted
                                "
                                :progress="treatmentProgress"
                                :visit-number="clinical.visit.visitNumber"
                                :branch-id="clinical.branch.id"
                                from="consultation"
                                inline="always"
                                compact
                                :subject="clinical.patient.name"
                            />
                        </div>
                    </section>
                </div>
                <div
                    v-show="showHistory"
                    id="consultation-history"
                    aria-label="Past consultations"
                    class="scroll-mt-3 space-y-3 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                    data-testid="consultation-history-pane"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-[15px] font-semibold">
                            Past consultations
                        </h2>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="rounded-full"
                            @click="showHistory = false"
                            >Hide</Button
                        >
                    </div>
                    <ClinicalHistoryPanel
                        :history="clinical.history"
                        :time-zone="clinical.branch.timezone"
                    />
                </div>
            </div>
        </div>

        <UnsavedClinicalWorkDialog
            :open="unsavedWorkOpen"
            :unsaved-items="unsavedItems"
            :processing="unsavedWorkProcessing"
            :processing-action="unsavedWorkAction"
            :error="unsavedWorkError"
            @update:open="unsavedWorkOpen = $event"
            @save-and-hold="saveAndHold"
            @hold-without-saving="holdWithoutSaving"
        />
        <UnsavedClinicalWorkContinueDialog
            :open="continueOpen"
            :unsaved-items="unsavedItems"
            :processing="continueProcessing"
            :processing-action="continueAction"
            :error="continueError"
            @update:open="continueOpen = $event"
            @save-and-continue="saveAndContinue"
            @continue-without-saving="continueWithoutSaving"
        />
    </main>
</template>

<style scoped>
.vital-tile {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 0.25rem;
    border-radius: 12px;
    background: var(--card);
    padding: 0.5rem 0.625rem;
}
.vital-label {
    font-size: 12px;
    color: var(--muted-foreground);
}
.hero-link {
    display: inline-flex;
    min-height: 2.75rem;
    align-items: center;
    border-radius: 9999px;
    padding: 0 0.5rem;
    font-size: 14px;
    font-weight: 600;
    color: var(--primary);
}
@media (min-width: 1024px) {
    .hero-link {
        min-height: 2.25rem;
    }
}
.hero-link:hover {
    background: color-mix(in oklab, var(--primary) 10%, transparent);
}
.consultation-workspace {
    font-size: 12.5px;
    line-height: 1.5;
}
.consultation-workspace :deep(.text-sm) {
    font-size: 12.5px;
}
.consultation-workspace :deep(.text-xs) {
    font-size: 12px;
}
.consultation-workspace :deep(h2),
.consultation-workspace :deep(h3) {
    font-size: 13px;
}
.consultation-workspace :deep(button),
.consultation-workspace :deep(button[class]) {
    height: 30px;
    font-size: 12px;
    padding-inline: 8px;
}
.consultation-workspace :deep(#clinical-safety button) {
    padding-inline: 4px;
}
/* Owner, 24 Dec 2026: the safety panel's action buttons look like the Documents buttons. */
.consultation-workspace :deep(#clinical-safety [data-slot='button']) {
    height: 2rem;
    border-radius: 8px;
    padding-inline: 0.75rem;
    font-size: 12.5px;
    font-weight: 600;
}
.consultation-workspace .consultation-hero button.hero-link {
    min-height: 2.25rem;
    height: auto;
    padding: 0 0.5rem;
    font-size: 14px;
}
/* Prototype (owner, 21 Dec 2026): document pills carry a caption line, so they grow. */
.consultation-workspace .consultation-hero button.hero-pill {
    height: auto;
    min-height: 34px;
    padding: 7px 12px;
    font-size: 13px;
}
.consultation-workspace .consultation-hero button.hero-pill-main {
    padding: 9px 16px;
}
.consultation-workspace button.quick-phrase {
    height: auto;
    padding: 3px 9px;
}
.doc-row {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    border-top: 1px solid var(--color-border);
    padding: 0.625rem 0;
}
.doc-icon {
    display: inline-flex;
    width: 2rem;
    height: 2rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: color-mix(in oklab, var(--color-primary) 10%, transparent);
    color: var(--color-primary);
    font-size: 12px;
    font-weight: 700;
}
.doc-button,
.consultation-workspace button.doc-button {
    display: inline-flex;
    height: 2rem;
    flex-shrink: 0;
    align-items: center;
    gap: 0.375rem;
    border-radius: 8px;
    border: 1px solid var(--color-border);
    background: var(--color-card);
    padding: 0 0.75rem;
    font-size: 12.5px;
    font-weight: 600;
}
.doc-button:hover {
    background: var(--color-muted);
}
.consultation-workspace button.code-link {
    height: auto;
}
.consultation-workspace :deep(button:not(:focus-visible)) {
    box-shadow: none;
}
/* Demo Consultation: Withdraw on a medicine or service row card is now a word, so it keeps its own width. */
.consultation-workspace :deep(button[aria-label^='Move ']),
.consultation-workspace :deep(button[aria-label='Remove diagnosis']) {
    width: 28px;
    padding-inline: 4px;
}
.consultation-workspace
    :deep(input:not([type='radio']):not([type='checkbox'])) {
    height: 30px;
    font-size: 12px;
}
.consultation-workspace :deep(textarea) {
    font-size: 12.5px;
}
</style>
