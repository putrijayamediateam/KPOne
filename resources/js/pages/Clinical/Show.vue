<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Check,
    ClipboardCheck,
    Printer,
    LoaderCircle,
    Megaphone,
    Plus,
    PauseCircle,
    PlayCircle,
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
import BackLink from '@/components/BackLink.vue';
import BoardDialogFrame from '@/components/board/BoardDialogFrame.vue';
import DiagnosisPresetPicker from '@/components/clinical/DiagnosisPresetPicker.vue';
import FamilyWaitingCard from '@/components/clinical/FamilyWaitingCard.vue';
import UnsavedClinicalWorkContinueDialog from '@/components/clinical/UnsavedClinicalWorkContinueDialog.vue';
import UnsavedClinicalWorkDialog from '@/components/clinical/UnsavedClinicalWorkDialog.vue';
import WaitingPatientsButton from '@/components/clinical/WaitingPatientsButton.vue';
import SupervisorCheckNote from '@/components/dispensary/SupervisorCheckNote.vue';
import InputError from '@/components/InputError.vue';
import HeldCallNext from '@/components/queue/HeldCallNext.vue';
import HelpfulInfoPanel from '@/components/queue/HelpfulInfoPanel.vue';
import RedZoneAlertBanner from '@/components/queue/RedZoneAlertBanner.vue';
import TreatmentProgressActions from '@/components/queue/TreatmentProgressActions.vue';
import TreatmentProgressBadge from '@/components/queue/TreatmentProgressBadge.vue';
import ReadOnlyBanner from '@/components/ReadOnlyBanner.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { OperationalSelect } from '@/components/ui/select';
import { OperationalTabs } from '@/components/ui/tabs';
import UserMenuContent from '@/components/UserMenuContent.vue';
import WorkspaceBranchSwitcher from '@/components/workspace/WorkspaceBranchSwitcher.vue';
import { getInitials } from '@/composables/useInitials';
import { appendPresetDiagnosis } from '@/lib/diagnosis-draft';
import { formatDate, formatElapsedMinutes } from '@/lib/presentation';
import { waitedDurationLabel } from '@/lib/r1c2-presentation';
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
import DispensaryCheckPanel from '@/pages/Clinical/Partials/DispensaryCheckPanel.vue';
import PackageSuggestionsStrip from '@/pages/Clinical/Partials/PackageSuggestionsStrip.vue';
import TreatmentPlanPanel from '@/pages/Clinical/Partials/TreatmentPlanPanel.vue';
import type MedicalCertificatesPage from '@/pages/MedicalCertificates/Index.vue';
import type QueueBoardPage from '@/pages/Queue/Index.vue';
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
        focusMode: true,
        breadcrumbs: [{ title: 'Queue', href: '/queue' }],
    },
});

const props = defineProps<{
    clinical: ClinicalEncounterPage;
    /** The Consultation queue behind the pop-up (deferred). */
    queueBoard?: InstanceType<typeof QueueBoardPage>['$props'] | null;
    treatmentRooms?: Array<{ id: number; name: string }>;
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
const user = computed(() => page.props.auth.user!);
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
            tone: 'border border-warning/25 bg-warning/10 text-warning-strong',
            warn: true,
        };
    }

    const suffix = reviewed
        ? ' · reviewed for this consultation'
        : ' · review required';

    if (allergies.status === 'no_known_allergies') {
        return {
            text: `No known allergies${suffix}`,
            tone: reviewed
                ? 'bg-muted text-foreground'
                : 'border border-warning/25 bg-warning/10 text-warning-strong',
            warn: !reviewed,
        };
    }

    return {
        text: `Allergies: ${allergies.records.map((record) => record.allergen).join(', ')}${suffix}`,
        tone: 'border border-destructive/25 bg-destructive/10 text-destructive',
        warn: true,
    };
});
// Demo Consultation: the helpful-info panel, shown or hidden from the header (under the patient since page review 20).
const showHelpfulInfo = ref(true);
const triageGuidelineLabel = computed(
    () => `Triage guideline v${props.clinical.vitalLimits?.versionNumber}.`,
);
const consultationCompleted = computed(
    () => props.clinical.treatmentPlan.checkout !== null,
);
const clinical_initials = (name: string) =>
    name
        .replace(/^dr\.?\s+/i, '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase() ?? '')
        .join('');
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
// Page review 20 (owner, 8 Dec 2026, layout C): the work area is pill tabs. Panels use v-show, so the record form and
// the treatment plan draft stay mounted and Save, On Hold and Complete consultation still see unsaved work.
const workTab = ref('record');
const showTreatmentRoom = computed(
    () =>
        (props.clinical.queue.canRecall &&
            (props.treatmentRooms?.length ?? 0) > 0) ||
        (props.treatmentProgress?.canManage === true &&
            !consultationCompleted.value),
);
const orderCount = computed(
    () =>
        props.clinical.treatmentPlan.medicines.length +
        props.clinical.treatmentPlan.services.length,
);
const workTabs = computed(() => [
    { value: 'record', label: 'Note and diagnoses' },
    {
        value: 'orders',
        label: 'Medicines and services',
        count: orderCount.value,
    },
    ...(showTreatmentRoom.value
        ? [{ value: 'treatment', label: 'Treatment room' }]
        : []),
    ...(hasDocuments.value ? [{ value: 'documents', label: 'Documents' }] : []),
    {
        value: 'history',
        label: 'Past consultations',
        count: props.clinical.history.length,
    },
]);
const scrollToSection = (id: string) =>
    void nextTick(() =>
        document
            .getElementById(id)
            ?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }),
    );
const openTab = (tab: string) => {
    workTab.value = tab;
    scrollToSection('consultation-work');
};
const openPreviousConsultations = () => openTab('history');
// On a phone the tab row scrolls sideways: keep the open tab in view when the progress line or a link opens it.
watch(workTab, () =>
    nextTick(() =>
        document
            .querySelector(
                '#consultation-work [role="tab"][aria-selected="true"]',
            )
            ?.scrollIntoView({ block: 'nearest', inline: 'nearest' }),
    ),
);
// The progress line: saved facts only, so a step turns green once it is on the record. Display only; nothing is
// required by it (the existing rules for completing stay where they are).
const allergyReviewed = computed(
    () => props.clinical.allergies?.encounterReview?.isCurrent === true,
);
const progressSteps = computed(() => [
    {
        key: 'vitals',
        label: 'Vitals',
        done: Object.values(vitalsFromProps()).some(
            (value) => value !== null && value !== '',
        ),
        go: () => scrollToSection('consultation-vitals'),
    },
    {
        key: 'note',
        label: 'Note',
        done: (props.clinical.encounter.clinicalNote ?? '').trim() !== '',
        go: () => openTab('record'),
    },
    {
        key: 'diagnosis',
        label: 'Diagnosis',
        done: props.clinical.diagnoses.length > 0,
        go: () => openTab('record'),
    },
    {
        key: 'orders',
        label: 'Medicines',
        done: orderCount.value > 0,
        go: () => openTab('orders'),
    },
    ...(props.clinical.allergies
        ? [
              {
                  key: 'allergies',
                  label: 'Allergies',
                  done: allergyReviewed.value,
                  go: () => scrollToSection('consultation-allergies'),
              },
          ]
        : []),
]);
const currentStep = computed(
    () => progressSteps.value.find((step) => !step.done)?.key ?? null,
);
const counted = (count: number, one: string, many = `${one}s`) =>
    `${count} ${count === 1 ? one : many}`;
const finishSummary = computed(() => {
    const plan = props.clinical.treatmentPlan;
    const parts = [
        counted(props.clinical.diagnoses.length, 'diagnosis', 'diagnoses'),
        counted(plan.medicines.length, 'medicine'),
    ];

    if (plan.services.length) {
        parts.push(counted(plan.services.length, 'service'));
    }

    if (props.clinical.allergies) {
        parts.push(
            allergyReviewed.value
                ? 'allergies reviewed'
                : 'allergies not reviewed',
        );
    }

    return parts.join(' · ');
});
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
const patientInitials = computed(() =>
    clinical_initials(props.clinical.patient.name),
);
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
const hasVitals = computed(() =>
    Object.values(form.vitals).some((value) => value !== null && value !== ''),
);
const vitalsFromProps = () => ({
    systolic_bp: props.clinical.vitals.systolicBp as NumericInput,
    diastolic_bp: props.clinical.vitals.diastolicBp as NumericInput,
    pulse_bpm: props.clinical.vitals.pulseBpm as NumericInput,
    temperature_celsius: props.clinical.vitals
        .temperatureCelsius as NumericInput,
    spo2_percent: props.clinical.vitals.spo2Percent as NumericInput,
    weight_kg: props.clinical.vitals.weightKg as NumericInput,
    height_cm: props.clinical.vitals.heightCm as NumericInput,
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
    // Focus is never moved: the doctor is usually still typing in the note.
    vitalsExpanded.value = true;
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
/** Q-4b: Call next can be pressed now (the held notice only offers it then). */
const callNextAvailable = ref(false);
/** Q-4b: a Call next request is being sent, so Hold, Resume and the room calls wait. */
const callNextProcessing = ref(false);
// Q-4b: the doctor's own queue only; a branch caller uses the queue board.
const canCallNextWhileHeld = computed(
    () =>
        page.props.auth.permissions.includes('queue.call.own') &&
        !page.props.auth.permissions.includes('queue.view.branch'),
);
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

const addDiagnosis = () => {
    form.diagnoses.push({
        diagnosis_text: '',
        diagnosis_code: '',
        code_system: '',
        is_primary: form.diagnoses.length === 0,
    });
};
const choosePreset = (name: string) => {
    form.diagnoses = appendPresetDiagnosis(form.diagnoses, name);
};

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

    form.patch(
        `/visits/${encodeURIComponent(props.clinical.visit.visitNumber)}/encounter`,
        {
            preserveScroll: true,
            onSuccess: () => {
                // The content just saved now matches the server; adopt the
                // fresh props (including the bumped lock_version) as one
                // atomic operation and re-baseline the form as clean.
                adoptLatestRecord();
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
    <BoardDialogFrame
        :queue-board="queueBoard"
        close-href="/queue"
        width="1280px"
    >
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
            <!-- Page review 20 (owner, 8 Dec 2026, layout C): one header line with the waiting patients; the patient on the
             left; the work area as pill tabs under a progress line, closed by a finish bar with Complete consultation. -->
            <header
                class="flex flex-col gap-1 px-1 py-1"
                data-testid="consultation-header"
            >
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <BackLink href="/queue" label="My queue" />
                    <p
                        class="text-[26px] leading-tight font-semibold tracking-[-0.02em] text-foreground"
                        data-testid="consultation-page-title"
                    >
                        Consultation
                    </p>
                    <span
                        class="rounded-full bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary tabular-nums"
                        data-testid="consultation-serving-chip"
                        >{{ clinical.queue.queueNumber
                        }}<template
                            v-if="
                                clinical.queue.calledAt &&
                                !clinical.hold.isHeld &&
                                !consultationCompleted
                            "
                        >
                            · Serving
                            {{
                                formatElapsedMinutes(
                                    clinical.hold.activeMinutes,
                                )
                            }}</template
                        ></span
                    >
                    <span
                        v-if="treatmentProgress?.state"
                        class="inline-flex max-w-full"
                    >
                        <TreatmentProgressBadge
                            :progress="treatmentProgress"
                            live
                        />
                    </span>
                    <WaitingPatientsButton
                        v-if="
                            page.props.auth.permissions.some((permission) =>
                                [
                                    'queue.view.own',
                                    'queue.view.branch',
                                ].includes(permission),
                            )
                        "
                        :branch-id="clinical.branch.id"
                        :can-view-branch="
                            page.props.auth.permissions.includes(
                                'queue.view.branch',
                            )
                        "
                    />
                    <div
                        class="ml-auto flex flex-wrap items-center justify-end gap-2 max-sm:ml-0 max-sm:justify-start"
                    >
                        <!-- BIL-37 (Daniel): the doctor's read-only bill, same tab, so no external-link icon. -->
                        <Button
                            v-if="billViewUrl"
                            variant="outline"
                            size="sm"
                            class="h-9 text-[14px] max-lg:h-11"
                            as-child
                        >
                            <Link
                                :href="billViewUrl"
                                data-testid="consultation-view-bill"
                                >View bill</Link
                            ></Button
                        >
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            class="rounded-full bg-muted text-foreground hover:bg-muted/70"
                            :aria-expanded="showHelpfulInfo"
                            data-testid="consultation-helpful-info-toggle"
                            @click="showHelpfulInfo = !showHelpfulInfo"
                            >{{
                                showHelpfulInfo
                                    ? 'Hide helpful info'
                                    : 'Show helpful info'
                            }}</Button
                        >
                        <Button
                            v-if="clinical.hold.canHold"
                            type="button"
                            size="sm"
                            variant="outline"
                            :disabled="holdProcessing || callNextProcessing"
                            @click="requestHold"
                        >
                            <PauseCircle class="size-4" /> On Hold
                        </Button>
                        <Button
                            v-if="clinical.hold.canResume"
                            type="button"
                            size="sm"
                            variant="outline"
                            :disabled="holdProcessing || callNextProcessing"
                            @click="changeHoldState('resume')"
                        >
                            <PlayCircle class="size-4" /> Resume Consultation
                        </Button>
                        <Button
                            v-if="clinical.queue.canRecall"
                            type="button"
                            size="sm"
                            variant="outline"
                            :disabled="recallProcessing || callNextProcessing"
                            data-testid="recall-patient"
                            @click="recallPatient"
                        >
                            <Megaphone class="size-4" /> Call again
                        </Button>
                        <InputError
                            v-if="recallError && !treatmentError"
                            class="max-w-56 text-right"
                            :message="recallError"
                        />
                        <div
                            class="flex shrink-0 items-center gap-2"
                            data-testid="consultation-focus-controls"
                        >
                            <WorkspaceBranchSwitcher />
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="w-8 rounded-full px-0"
                                        aria-label="Open user menu"
                                    >
                                        <Avatar class="size-7"
                                            ><AvatarFallback
                                                class="bg-muted text-xs font-semibold"
                                                >{{
                                                    getInitials(user.name)
                                                }}</AvatarFallback
                                            ></Avatar
                                        >
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    class="w-60 rounded-xl border-border/70 p-1.5"
                                >
                                    <UserMenuContent :user="user" />
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </div>
                </div>
                <p
                    class="text-xs text-muted-foreground"
                    data-testid="consultation-meta-line"
                >
                    {{ clinical.visit.visitNumber }} ·
                    {{
                        consultationCompleted
                            ? 'Completed'
                            : clinical.hold.isHeld
                              ? 'On Hold'
                              : 'In progress'
                    }}
                    · {{ waitedDurationLabel(waitedMinutes)
                    }}<template v-if="clinical.hold.heldMinutes > 0">
                        · Held {{ clinical.hold.heldMinutes }} min</template
                    >
                </p>
                <p
                    v-if="consultationCompleted"
                    class="text-xs text-muted-foreground"
                >
                    Completed means the consultation was handed off, not that
                    payment is finished.
                </p>
            </header>
            <div
                class="grid min-h-0 gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] xl:grid-cols-[300px_minmax(0,1fr)] xl:items-start xl:gap-4"
            >
                <div
                    class="min-w-0 space-y-3 lg:contents"
                    data-testid="consultation-left"
                >
                    <div
                        class="min-w-0 space-y-3"
                        data-testid="consultation-patient-column"
                    >
                        <div class="overflow-hidden rounded-[14px] shadow-card">
                            <div
                                class="space-y-3 bg-gradient-to-br from-[#5ac8fa] via-[#007aff] to-[#0062cc] p-5 text-white"
                                data-testid="consultation-patient-grid"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <div
                                        aria-hidden="true"
                                        class="grid size-[50px] shrink-0 place-items-center rounded-[14px] bg-white/20 text-lg font-bold"
                                    >
                                        {{ patientInitials }}
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <h1
                                            class="text-xl leading-tight font-semibold break-words"
                                            :title="clinical.patient.name"
                                        >
                                            {{ clinical.patient.name }}
                                        </h1>
                                        <p class="text-[13px] opacity-90">
                                            {{
                                                clinical.patient.patientNumber
                                            }}
                                            · {{ patientAge }} ·
                                            {{ patientSex }}
                                        </p>
                                    </div>
                                </div>
                                <div
                                    class="flex flex-wrap items-center gap-1.5 text-xs font-semibold"
                                >
                                    <span
                                        class="rounded-full bg-white/20 px-2.5 py-0.5"
                                        >{{
                                            clinical.visit.paymentMethodLabel
                                        }}</span
                                    >
                                    <span
                                        v-if="
                                            clinical.visit.priority === 'urgent'
                                        "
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
                                                : clinical.visit.triage.zone ===
                                                    'yellow'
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
                                <!-- Page review 20: the queue number shows once, in the header. -->
                                <div
                                    class="flex flex-wrap items-center justify-end gap-2 text-xs"
                                >
                                    <span
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <!-- TRI-1e: the own doctor reads the whole triage record (view only, audited). -->
                                        <Link
                                            v-if="clinical.visit.triageViewUrl"
                                            :href="`${clinical.visit.triageViewUrl}?from=consultation`"
                                            class="inline-flex min-h-11 items-center rounded-full px-3 font-medium text-white transition-colors hover:bg-white/15 lg:min-h-9"
                                            data-testid="consultation-view-triage"
                                            >View triage</Link
                                        >
                                        <Button
                                            v-if="canViewPatient"
                                            variant="secondary"
                                            as-child
                                            class="h-11 lg:h-9"
                                        >
                                            <Link
                                                :href="`/patients/${encodeURIComponent(clinical.patient.patientNumber)}`"
                                                >View profile</Link
                                            >
                                        </Button>
                                    </span>
                                </div>
                            </div>
                        </div>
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
                            <span class="min-w-0 break-words">{{
                                allergyLine.text
                            }}</span>
                        </p>
                        <section
                            id="consultation-vitals"
                            class="space-y-2 rounded-[14px] border bg-card p-4 shadow-card"
                            data-testid="consultation-vitals-bar"
                        >
                            <div
                                class="flex flex-wrap items-center gap-x-3 gap-y-2"
                            >
                                <h2
                                    class="shrink-0 font-semibold"
                                    title="Enter the measurements available for this consultation."
                                >
                                    Vital signs
                                </h2>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    class="ml-auto shrink-0"
                                    title="Record vital signs"
                                    :aria-expanded="vitalsExpanded"
                                    @click="vitalsExpanded = !vitalsExpanded"
                                    >Record new</Button
                                >
                            </div>
                            <!-- TRI-1c: the vitals were copied from triage when the consultation started. TRI-1d (Daniel): while the
                         doctor has unsaved changes the label stays, marked "(edited)" ("Not saved yet" stays on the summary
                         line); saving a change clears the triage source on the server, so the label goes. -->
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
                            <!-- Demo Consultation: BP, temperature, pulse and SpO₂ as four tiles; weight, height and BMI on one line. -->
                            <div
                                v-if="hasVitals"
                                class="min-w-0 space-y-2"
                                data-testid="vitals-summary"
                            >
                                <span
                                    v-if="vitalsUnsaved"
                                    class="text-xs font-medium text-warning-strong"
                                    data-testid="vitals-unsaved"
                                    >Not saved yet</span
                                >
                                <div
                                    class="grid grid-cols-2 gap-2"
                                    data-testid="vitals-tiles"
                                >
                                    <div
                                        v-for="tile in vitalTiles"
                                        :key="tile.label"
                                        class="flex min-w-0 flex-col gap-0.5 rounded-[12px] bg-card-quiet px-3 py-2"
                                    >
                                        <span
                                            class="text-[12px] text-muted-foreground"
                                            :title="tile.title"
                                            >{{ tile.label }}</span
                                        >
                                        <strong
                                            class="text-[17px] leading-6 font-semibold tabular-nums"
                                            >{{ tile.value
                                            }}<span
                                                v-if="tile.unit"
                                                class="ml-0.5 text-xs font-normal text-muted-foreground"
                                                >{{ tile.unit }}</span
                                            ></strong
                                        >
                                    </div>
                                </div>
                                <div
                                    class="flex min-w-0 flex-wrap gap-x-3 gap-y-1 text-xs"
                                >
                                    <span
                                        class="inline-flex items-baseline gap-1"
                                        ><span class="text-muted-foreground"
                                            >Weight</span
                                        ><strong class="font-medium"
                                            >{{
                                                form.vitals.weight_kg || '—'
                                            }}
                                            kg</strong
                                        ></span
                                    >
                                    <span
                                        class="inline-flex items-baseline gap-1"
                                        ><span class="text-muted-foreground"
                                            >Height</span
                                        ><strong class="font-medium"
                                            >{{
                                                form.vitals.height_cm || '—'
                                            }}
                                            cm</strong
                                        ></span
                                    >
                                    <span
                                        class="inline-flex items-baseline gap-1"
                                        ><span
                                            class="text-muted-foreground"
                                            title="Derived BMI"
                                            >BMI</span
                                        ><strong class="font-medium">{{
                                            bmi
                                        }}</strong></span
                                    >
                                </div>
                            </div>
                            <p
                                class="text-xs text-muted-foreground"
                                data-testid="vitals-save-hint"
                            >
                                Vitals save with the clinical record.
                            </p>
                            <div
                                v-if="!hasVitals"
                                class="min-w-0 flex-1 text-xs text-muted-foreground"
                            >
                                No vital signs recorded.
                            </div>

                            <fieldset
                                :disabled="consultationCompleted"
                                class="min-w-0"
                            >
                                <div
                                    v-show="
                                        vitalsExpanded ||
                                        Object.keys(form.errors).some((key) =>
                                            key.startsWith('vitals.'),
                                        )
                                    "
                                    class="grid grid-cols-2 gap-2"
                                >
                                    <label class="text-sm"
                                        >Systolic BP
                                        <input
                                            v-model="form.vitals.systolic_bp"
                                            data-vitals-field="systolic_bp"
                                            inputmode="numeric"
                                            type="number"
                                            min="1"
                                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                                        />
                                        <InputError
                                            :message="
                                                form.errors[
                                                    'vitals.systolic_bp'
                                                ]
                                            "
                                        />
                                    </label>
                                    <label class="text-sm"
                                        >Diastolic BP
                                        <input
                                            v-model="form.vitals.diastolic_bp"
                                            data-vitals-field="diastolic_bp"
                                            inputmode="numeric"
                                            type="number"
                                            min="1"
                                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                                        />
                                        <InputError
                                            :message="
                                                form.errors[
                                                    'vitals.diastolic_bp'
                                                ]
                                            "
                                        />
                                    </label>
                                    <label class="text-sm"
                                        >Pulse (bpm)
                                        <input
                                            v-model="form.vitals.pulse_bpm"
                                            data-vitals-field="pulse_bpm"
                                            inputmode="numeric"
                                            type="number"
                                            min="1"
                                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                                        />
                                        <InputError
                                            :message="
                                                form.errors['vitals.pulse_bpm']
                                            "
                                        />
                                    </label>
                                    <label class="text-sm"
                                        >Temperature (°C)
                                        <input
                                            v-model="
                                                form.vitals.temperature_celsius
                                            "
                                            data-vitals-field="temperature_celsius"
                                            inputmode="decimal"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                                        />
                                        <InputError
                                            :message="
                                                form.errors[
                                                    'vitals.temperature_celsius'
                                                ]
                                            "
                                        />
                                    </label>
                                    <label class="text-sm"
                                        >SpO₂ (%)
                                        <input
                                            v-model="form.vitals.spo2_percent"
                                            data-vitals-field="spo2_percent"
                                            inputmode="decimal"
                                            type="number"
                                            min="0"
                                            max="100"
                                            step="0.01"
                                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                                        />
                                        <InputError
                                            :message="
                                                form.errors[
                                                    'vitals.spo2_percent'
                                                ]
                                            "
                                        />
                                    </label>
                                    <label class="text-sm"
                                        >Weight (kg)
                                        <input
                                            v-model="form.vitals.weight_kg"
                                            data-vitals-field="weight_kg"
                                            inputmode="decimal"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                                        />
                                        <InputError
                                            :message="
                                                form.errors['vitals.weight_kg']
                                            "
                                        />
                                    </label>
                                    <label class="text-sm"
                                        >Height (cm)
                                        <input
                                            v-model="form.vitals.height_cm"
                                            data-vitals-field="height_cm"
                                            inputmode="decimal"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                                        />
                                        <InputError
                                            :message="
                                                form.errors['vitals.height_cm']
                                            "
                                        />
                                    </label>
                                    <div
                                        class="rounded-md bg-card-quiet p-3 text-sm"
                                    >
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            Derived BMI
                                        </div>
                                        <div class="mt-1 text-lg font-semibold">
                                            {{ bmi }}
                                        </div>
                                    </div>
                                </div>
                            </fieldset>
                        </section>
                        <section
                            id="consultation-allergies"
                            class="overflow-hidden rounded-[14px] border bg-card shadow-card"
                        >
                            <div>
                                <AllergyProblemPanel
                                    :visit-number="clinical.visit.visitNumber"
                                    :branch-id="clinical.branch.id"
                                    :time-zone="clinical.branch.timezone"
                                    :allergies="clinical.allergies"
                                    :problems="clinical.problems"
                                />
                            </div>
                            <div
                                class="min-w-0 space-y-2 border-t p-4"
                                data-testid="consultation-payment-method"
                            >
                                <div class="text-xs font-medium">
                                    Payment method
                                </div>
                                <span
                                    class="inline-flex max-w-full rounded-md bg-muted px-2 py-1 text-xs break-words"
                                    >{{
                                        clinical.visit.paymentMethodLabel
                                    }}</span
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
                                                clinical.visit.panelEstimate
                                                    .partial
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
                                    <div
                                        class="break-words whitespace-pre-wrap"
                                    >
                                        {{ panelNote }}
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section
                            class="rounded-[14px] border bg-card p-4 shadow-card"
                            data-testid="consultation-past-visits"
                            aria-labelledby="past-visits-heading"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <h2
                                    id="past-visits-heading"
                                    class="text-[15px] font-semibold"
                                >
                                    Past visits
                                </h2>
                                <Button
                                    type="button"
                                    variant="link"
                                    size="sm"
                                    class="h-auto min-h-11 px-2 text-link lg:min-h-0"
                                    @click="openPreviousConsultations"
                                    >All past consultations</Button
                                >
                            </div>
                            <p
                                v-if="!pastVisits.length"
                                class="mt-2 text-[13px] text-muted-foreground"
                            >
                                No earlier consultations recorded.
                            </p>
                            <ul v-else class="mt-2 divide-y">
                                <li
                                    v-for="visit in pastVisits"
                                    :key="visit.viewUrl"
                                    class="flex items-baseline gap-3 py-2 text-[13px]"
                                >
                                    <span
                                        class="shrink-0 text-muted-foreground tabular-nums"
                                        >{{
                                            formatDate(
                                                visit.startedAt,
                                                clinical.branch.timezone,
                                            )
                                        }}</span
                                    >
                                    <span class="min-w-0 break-words">
                                        <span class="block font-medium">{{
                                            visit.primaryDiagnosis ??
                                            visit.visitReason ??
                                            'No reason recorded'
                                        }}</span>
                                        <span
                                            class="block text-muted-foreground"
                                            >{{
                                                visit.attendingClinician
                                            }}</span
                                        >
                                        <span
                                            v-if="visit.bloodPressure"
                                            class="block whitespace-nowrap text-muted-foreground tabular-nums"
                                            >BP
                                            {{
                                                visit.bloodPressure.systolic
                                            }}/{{
                                                visit.bloodPressure.diastolic
                                            }}</span
                                        >
                                    </span>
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

                        <FamilyWaitingCard
                            v-if="clinical.familyWaiting"
                            :family="clinical.familyWaiting"
                        />

                        <DispensaryAttentionPanel
                            :items="clinical.dispensaryAttention"
                        />

                        <DispensaryCheckPanel
                            v-if="clinical.dispensaryCheck"
                            :check="clinical.dispensaryCheck"
                        />
                        <SupervisorCheckNote
                            v-if="clinical.dispensaryCheckedInstead"
                            :check="clinical.dispensaryCheckedInstead"
                        />
                        <Transition name="helpful-panel">
                            <HelpfulInfoPanel
                                v-if="showHelpfulInfo"
                                class="flex"
                                about-title="About this page"
                                tab-label=""
                                note="The doctor's working page for the patient being served: the patient on the left, the note, medicines, documents and past consultations in the tabs, and Complete consultation at the bottom."
                                :glance="[]"
                                :related="[
                                    { href: '/queue', label: 'My queue' },
                                ]"
                                tip="New or changed medicines need a current allergy review for this consultation. Complete consultation sends the medicines to the Dispensary."
                            />
                        </Transition>
                    </div>
                    <div
                        class="min-w-0 space-y-3"
                        data-testid="consultation-record-column"
                    >
                        <!-- The progress line: where this consultation stands; each step opens its place. Display only. -->
                        <nav
                            aria-label="Consultation progress"
                            class="rounded-2xl bg-card px-4 py-3 shadow-card dark:ring-1 dark:ring-white/5"
                            data-testid="consultation-progress"
                        >
                            <ol
                                class="flex flex-wrap items-center gap-x-1 gap-y-2"
                            >
                                <li
                                    v-for="(step, index) in progressSteps"
                                    :key="step.key"
                                    class="flex items-center gap-1"
                                >
                                    <span
                                        v-if="index > 0"
                                        aria-hidden="true"
                                        class="h-px w-4 bg-border sm:w-6"
                                    />
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-2 text-[12.5px] transition-colors hover:bg-muted lg:min-h-8"
                                        :class="
                                            step.key === currentStep
                                                ? 'font-semibold text-foreground'
                                                : 'text-muted-foreground'
                                        "
                                        :aria-current="
                                            step.key === currentStep
                                                ? 'step'
                                                : undefined
                                        "
                                        @click="step.go()"
                                    >
                                        <span
                                            class="grid size-5 shrink-0 place-items-center rounded-full text-xs font-semibold"
                                            :class="
                                                step.done
                                                    ? 'bg-success text-white'
                                                    : step.key === currentStep
                                                      ? 'bg-primary text-primary-foreground'
                                                      : 'bg-muted text-muted-foreground'
                                            "
                                            aria-hidden="true"
                                            ><Check
                                                v-if="step.done"
                                                class="size-3"
                                                stroke-width="3"
                                            /><template v-else>{{
                                                index + 1
                                            }}</template></span
                                        >
                                        {{ step.label
                                        }}<span class="sr-only">{{
                                            step.done ? ' (done)' : ' (to do)'
                                        }}</span>
                                    </button>
                                </li>
                            </ol>
                        </nav>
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
                        <!-- Q-4b: while held, the doctor can call their next patient from here (Yasmin's sketch). -->
                        <div
                            v-if="clinical.hold.isHeld"
                            role="status"
                            class="flex flex-col gap-3 rounded-lg border border-warning/25 bg-warning/10 p-3 text-sm text-warning-strong sm:flex-row sm:items-center sm:justify-between"
                            data-testid="held-notice"
                        >
                            <p class="min-w-0">
                                This patient stays in Serving Now. Resume the
                                consultation before saving or completing
                                clinical work.
                                <template
                                    v-if="
                                        callNextAvailable &&
                                        !holdProcessing &&
                                        !recallProcessing
                                    "
                                    >You can call your next patient
                                    meanwhile.</template
                                >
                            </p>
                            <div
                                v-if="canCallNextWhileHeld"
                                class="shrink-0 sm:max-w-sm [&_#call-next-reason]:text-warning-strong"
                            >
                                <HeldCallNext
                                    :branch-id="clinical.branch.id"
                                    :visit-number="clinical.visit.visitNumber"
                                    :busy="holdProcessing || recallProcessing"
                                    @available="callNextAvailable = $event"
                                    @processing="callNextProcessing = $event"
                                />
                            </div>
                        </div>
                        <div
                            v-if="recordDrifted"
                            role="alert"
                            class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-warning/25 bg-warning/10 p-3 text-sm text-warning-strong"
                        >
                            <span class="flex items-start gap-2">
                                <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                                This record has changed elsewhere. Reload to see
                                the latest version - your edits have not been
                                saved.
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

                        <section
                            id="consultation-work"
                            class="scroll-mt-3 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                            data-testid="consultation-work-card"
                        >
                            <OperationalTabs
                                v-model="workTab"
                                :tabs="workTabs"
                                label="Consultation work"
                                variant="pill"
                            />
                            <ReadOnlyBanner
                                v-if="consultationCompleted"
                                class="mt-4"
                                message="Consultation completed. The note, vitals, diagnoses and treatment plan are read only."
                            />
                            <!-- v-show, never v-if: the record form and the treatment plan draft stay mounted, so Save, On Hold
                             and Complete consultation still see unsaved work in a tab that is not open. -->
                            <div
                                v-show="workTab === 'record'"
                                role="tabpanel"
                                aria-label="Note and diagnoses"
                                class="mt-4"
                            >
                                <form
                                    class="space-y-4"
                                    data-testid="consultation-record-card"
                                    @submit.prevent="save"
                                >
                                    <!-- Page review 20 (owner, 8 Dec 2026, tab layout C): the tab opens with its one line and its main button. -->
                                    <div
                                        class="flex flex-wrap items-center gap-x-3 gap-y-2"
                                        data-testid="record-top-bar"
                                    >
                                        <p
                                            class="min-w-0 basis-full text-[12.5px] text-muted-foreground sm:flex-1 sm:basis-0"
                                        >
                                            Write the note; vitals you type in
                                            it fill the empty boxes.
                                        </p>
                                        <span
                                            class="text-xs text-muted-foreground"
                                            role="status"
                                        >
                                            <template v-if="form.processing"
                                                >Saving clinical
                                                record…</template
                                            >
                                            <template
                                                v-else-if="
                                                    form.recentlySuccessful
                                                "
                                                >Saved.</template
                                            >
                                            <template v-else-if="form.isDirty"
                                                >Unsaved changes</template
                                            >
                                            <template v-else
                                                >Clinical record is up to
                                                date.</template
                                            >
                                        </span>
                                        <Button
                                            v-if="clinical.encounter.canAskIris"
                                            type="button"
                                            variant="ghost"
                                            class="rounded-full bg-primary/10 text-primary hover:bg-primary/15 dark:bg-primary/20 dark:hover:bg-primary/25"
                                            :disabled="
                                                irisBusy ||
                                                !form.clinical_note.trim()
                                            "
                                            data-testid="ask-iris"
                                            @click="askIris"
                                        >
                                            <LoaderCircle
                                                v-if="irisBusy"
                                                class="size-4 animate-spin"
                                            />
                                            <IrisSparkle v-else :size="16" />
                                            {{
                                                irisBusy
                                                    ? 'Iris is reading the note…'
                                                    : 'Ask Iris'
                                            }}
                                        </Button>
                                        <Button
                                            type="submit"
                                            class="rounded-full"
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
                                            <ClipboardCheck
                                                v-else
                                                class="size-4"
                                            />
                                            {{
                                                form.processing
                                                    ? 'Saving…'
                                                    : 'Save clinical record'
                                            }}
                                        </Button>
                                    </div>
                                    <div
                                        class="flex min-w-0 items-baseline gap-2 rounded-xl bg-card-quiet px-3 py-2"
                                        data-testid="consultation-visit-bar"
                                    >
                                        <span
                                            class="shrink-0 text-xs font-medium text-muted-foreground"
                                            >Visit note</span
                                        >
                                        <span>{{
                                            clinical.visit.registrationReason ??
                                            'No reason recorded'
                                        }}</span>
                                    </div>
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
                                                class="overflow-hidden rounded-2xl border border-input bg-card focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/40"
                                            >
                                                <textarea
                                                    v-model="form.clinical_note"
                                                    aria-labelledby="clinical-note-heading"
                                                    maxlength="20000"
                                                    rows="5"
                                                    class="block min-h-32 w-full resize-y border-0 bg-card p-4 text-sm leading-relaxed outline-none"
                                                    placeholder="Record the clinical consultation note…"
                                                />
                                                <InputError
                                                    :message="
                                                        form.errors
                                                            .clinical_note
                                                    "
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
                                                        v-if="
                                                            filledFromNote.length
                                                        "
                                                        class="flex flex-wrap items-center gap-x-3 gap-y-2"
                                                    >
                                                        <p
                                                            class="min-w-0 basis-full sm:flex-1 sm:basis-0"
                                                        >
                                                            Filled from your
                                                            note:
                                                            {{
                                                                filledFromNote.join(
                                                                    ' · ',
                                                                )
                                                            }}. Check them, then
                                                            save.
                                                        </p>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            class="max-lg:h-11"
                                                            data-testid="note-vitals-undo"
                                                            @click="
                                                                undoNoteVitals
                                                            "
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
                                                            {{
                                                                filledChecks.join(
                                                                    ', ',
                                                                )
                                                            }}
                                                            (at or past the
                                                            clinic's red limit;
                                                            is it a typo in the
                                                            note?)
                                                            <span
                                                                v-if="
                                                                    clinical.vitalLimits
                                                                "
                                                                class="font-normal text-muted-foreground"
                                                                >{{
                                                                    triageGuidelineLabel
                                                                }}</span
                                                            ></span
                                                        >
                                                    </p>
                                                    <p
                                                        v-if="
                                                            noteVitalsPlan
                                                                .skippedDetails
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
                                                            noteVitals.notRead
                                                                .length
                                                        "
                                                        class="text-muted-foreground"
                                                    >
                                                        Not read:
                                                        {{
                                                            noteVitals.notRead.join(
                                                                ', ',
                                                            )
                                                        }}. Enter them in the
                                                        vitals boxes in the
                                                        units KPJaya takes.
                                                    </p>
                                                </div>
                                                <p
                                                    class="px-4 pb-2 text-right text-xs text-muted-foreground tabular-nums"
                                                >
                                                    {{
                                                        form.clinical_note.length.toLocaleString()
                                                    }}
                                                    / 20,000
                                                </p>
                                            </div>
                                        </section>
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
                                            :added-diagnoses="
                                                irisAddedDiagnoses
                                            "
                                            :added-medicines="
                                                irisAddedMedicines
                                            "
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
                                                <div
                                                    class="flex flex-wrap justify-end gap-2"
                                                >
                                                    <DiagnosisPresetPicker
                                                        :visit-number="
                                                            clinical.visit
                                                                .visitNumber
                                                        "
                                                        :branch-id="
                                                            clinical.branch.id
                                                        "
                                                        :disabled="
                                                            !clinical.encounter
                                                                .canChooseDiagnosisPreset ||
                                                            clinical.hold
                                                                .isHeld ||
                                                            form.processing ||
                                                            recordDrifted ||
                                                            form.diagnoses
                                                                .length >= 20
                                                        "
                                                        @select="choosePreset"
                                                    />
                                                </div>
                                            </div>
                                            <InputError
                                                :message="form.errors.diagnoses"
                                            />
                                            <!-- Page review 20 (owner, 8 Dec 2026): each diagnosis is one soft row, no box inside a box; the optional
                                 code and code system open from "Add code" (and stay open when they hold a value or an error). -->
                                            <div
                                                class="grid gap-3 sm:grid-cols-2"
                                            >
                                                <div
                                                    v-for="(
                                                        diagnosis, index
                                                    ) in form.diagnoses"
                                                    :key="index"
                                                    class="grid content-start gap-2 rounded-2xl bg-card-quiet p-3.5"
                                                    data-testid="diagnosis-row"
                                                >
                                                    <div
                                                        class="flex items-center justify-between gap-2"
                                                    >
                                                        <span
                                                            class="text-xs font-medium"
                                                            :class="
                                                                diagnosis.is_primary
                                                                    ? 'text-primary'
                                                                    : 'text-muted-foreground'
                                                            "
                                                            >{{
                                                                diagnosis.is_primary
                                                                    ? 'Primary diagnosis'
                                                                    : `Diagnosis ${index + 1}`
                                                            }}</span
                                                        >
                                                        <div
                                                            class="flex items-center gap-1"
                                                        >
                                                            <label
                                                                class="flex min-h-11 items-center gap-1.5 text-xs lg:min-h-[30px]"
                                                            >
                                                                <input
                                                                    type="radio"
                                                                    :checked="
                                                                        diagnosis.is_primary
                                                                    "
                                                                    @change="
                                                                        setPrimary(
                                                                            index,
                                                                        )
                                                                    "
                                                                />
                                                                Primary
                                                            </label>
                                                            <Button
                                                                type="button"
                                                                size="icon"
                                                                variant="ghost"
                                                                class="rounded-full"
                                                                aria-label="Remove diagnosis"
                                                                @click="
                                                                    removeDiagnosis(
                                                                        index,
                                                                    )
                                                                "
                                                            >
                                                                <Trash2
                                                                    class="size-4"
                                                                />
                                                            </Button>
                                                        </div>
                                                    </div>
                                                    <div>
                                                        <label
                                                            class="block min-w-0 text-xs"
                                                            ><span
                                                                class="sr-only"
                                                                >Diagnosis</span
                                                            >
                                                            <input
                                                                v-model="
                                                                    diagnosis.diagnosis_text
                                                                "
                                                                maxlength="500"
                                                                placeholder="Diagnosis"
                                                                class="h-10 w-full rounded-full border border-input bg-card px-4 text-[15px] font-medium outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
                                                            />
                                                        </label>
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
                                                            >Code
                                                            <input
                                                                v-model="
                                                                    diagnosis.diagnosis_code
                                                                "
                                                                maxlength="50"
                                                                class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 text-sm outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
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
                                                            >Code system
                                                            <input
                                                                v-model="
                                                                    diagnosis.code_system
                                                                "
                                                                maxlength="50"
                                                                class="mt-1 h-9 w-full rounded-md border border-input bg-card px-3 text-sm outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40"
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
                                                        class="w-fit text-xs font-medium text-link hover:underline"
                                                        @click="
                                                            codeOpen[index] =
                                                                true
                                                        "
                                                    >
                                                        + Add code
                                                    </button>
                                                </div>
                                                <button
                                                    type="button"
                                                    class="flex min-h-24 items-center justify-center gap-2 rounded-2xl bg-muted/40 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted/70 hover:text-foreground focus-visible:ring-3 focus-visible:ring-ring/40 focus-visible:outline-none disabled:opacity-50"
                                                    :disabled="
                                                        form.diagnoses.length >=
                                                        20
                                                    "
                                                    data-testid="add-diagnosis-tile"
                                                    @click="addDiagnosis"
                                                >
                                                    <Plus class="size-4" />
                                                    <span>Add diagnosis</span>
                                                </button>
                                            </div>
                                        </section>
                                    </fieldset>
                                </form>
                            </div>
                            <div
                                v-show="workTab === 'orders'"
                                role="tabpanel"
                                aria-label="Medicines and services"
                                class="mt-4"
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
                                        :visit-number="
                                            clinical.visit.visitNumber
                                        "
                                        :branch-id="clinical.branch.id"
                                        :plan="clinical.treatmentPlan"
                                        :visit-version="
                                            clinical.visit.lockVersion
                                        "
                                        :queue-version="
                                            clinical.queue.lockVersion
                                        "
                                        :encounter-version="
                                            clinical.encounter.lockVersion
                                        "
                                        :allergies="clinical.allergies"
                                    />
                                </div>
                            </div>
                            <div
                                v-if="showTreatmentRoom"
                                v-show="workTab === 'treatment'"
                                role="tabpanel"
                                aria-label="Treatment room"
                                class="mt-4 space-y-3"
                                data-testid="consultation-treatment-room"
                            >
                                <p class="text-[12.5px] text-muted-foreground">
                                    Choose a room; the TV calls the patient
                                    there. You can also record their treatment
                                    step. The consultation stays with you.
                                </p>
                                <div
                                    v-if="
                                        clinical.queue.canRecall &&
                                        (treatmentRooms?.length ?? 0) > 0
                                    "
                                    class="flex flex-col gap-1"
                                >
                                    <div
                                        class="flex flex-col items-start gap-3"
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
                                            class="grid w-full grid-cols-2 gap-2 sm:grid-cols-4"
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
                            <!-- Page review 20 (owner, 8 Dec 2026, tab layout C): one card per document with its state and its actions. -->
                            <div
                                v-if="hasDocuments"
                                v-show="workTab === 'documents'"
                                role="tabpanel"
                                aria-label="Documents"
                                class="mt-4 grid gap-3 sm:grid-cols-3"
                                data-testid="consultation-documents"
                            >
                                <article
                                    v-if="
                                        page.props.auth.permissions.includes(
                                            'medical_certificates.view.own',
                                        )
                                    "
                                    class="flex min-w-0 flex-col gap-1 rounded-2xl p-4"
                                    :class="
                                        documentPanel === 'certificates'
                                            ? 'bg-primary/5 dark:bg-white/10'
                                            : 'bg-card-quiet'
                                    "
                                    data-testid="document-card-mc"
                                >
                                    <span
                                        v-if="
                                            clinical.visit
                                                .currentMedicalCertificate
                                        "
                                        class="w-fit rounded-full bg-success-wash px-2.5 py-0.5 text-xs font-medium text-success"
                                        >Issued</span
                                    >
                                    <h3 class="font-semibold">
                                        Medical certificates
                                    </h3>
                                    <p
                                        class="truncate text-xs text-muted-foreground"
                                    >
                                        {{
                                            clinical.visit
                                                .currentMedicalCertificate
                                                ?.number ??
                                            'Sick leave for this visit'
                                        }}
                                    </p>
                                    <div
                                        class="mt-auto flex flex-wrap gap-2 pt-3"
                                    >
                                        <!-- Page review 20 (owner, 8 Dec 2026): the visit's current MC prints in one click; the server sends it only to a viewer who may print it. -->
                                        <Button
                                            v-if="
                                                clinical.visit
                                                    .currentMedicalCertificate
                                            "
                                            size="sm"
                                            as-child
                                            class="rounded-full"
                                            data-testid="consultation-print-mc"
                                        >
                                            <a
                                                :href="`/visits/${clinical.visit.visitNumber}/medical-certificates/${clinical.visit.currentMedicalCertificate.id}?print=1`"
                                                target="_blank"
                                                rel="noopener"
                                                :title="
                                                    clinical.visit
                                                        .currentMedicalCertificate
                                                        .number
                                                "
                                                ><Printer
                                                    class="size-3.5"
                                                    aria-hidden="true"
                                                />Print MC<span class="sr-only"
                                                    >(opens in a new tab)</span
                                                ></a
                                            ></Button
                                        >
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            class="rounded-full"
                                            :aria-expanded="
                                                documentPanel === 'certificates'
                                            "
                                            aria-controls="consultation-document-panel"
                                            data-testid="consultation-open-mc"
                                            @click="
                                                toggleDocument('certificates')
                                            "
                                            >{{
                                                documentAction(
                                                    'certificates',
                                                    'medical_certificates.issue.own',
                                                    'Issue MC',
                                                    clinical.visit
                                                        .currentMedicalCertificate,
                                                )
                                            }}<span class="sr-only">
                                                medical certificates</span
                                            ></Button
                                        >
                                    </div>
                                </article>
                                <article
                                    v-if="
                                        page.props.auth.permissions.includes(
                                            'referrals.view.own',
                                        )
                                    "
                                    class="flex min-w-0 flex-col gap-1 rounded-2xl p-4"
                                    :class="
                                        documentPanel === 'referrals'
                                            ? 'bg-primary/5 dark:bg-white/10'
                                            : 'bg-card-quiet'
                                    "
                                    data-testid="document-card-referral"
                                >
                                    <span
                                        v-if="clinical.visit.currentReferral"
                                        class="w-fit rounded-full bg-success-wash px-2.5 py-0.5 text-xs font-medium text-success"
                                        >Issued</span
                                    >
                                    <h3 class="font-semibold">
                                        Referral letters
                                    </h3>
                                    <p
                                        class="truncate text-xs text-muted-foreground"
                                    >
                                        {{
                                            clinical.visit.currentReferral
                                                ?.number ??
                                            'To a specialist or hospital'
                                        }}
                                    </p>
                                    <div
                                        class="mt-auto flex flex-wrap gap-2 pt-3"
                                    >
                                        <!-- Page review 20 (owner, 8 Dec 2026): like Print MC, the current copy prints in one click; the server sends it only to a viewer who may print it. -->
                                        <Button
                                            v-if="
                                                clinical.visit.currentReferral
                                            "
                                            size="sm"
                                            as-child
                                            class="rounded-full"
                                            data-testid="consultation-print-referral"
                                        >
                                            <a
                                                :href="`/visits/${clinical.visit.visitNumber}/referrals/${clinical.visit.currentReferral.id}`"
                                                target="_blank"
                                                rel="noopener"
                                                :title="
                                                    clinical.visit
                                                        .currentReferral.number
                                                "
                                                ><Printer
                                                    class="size-3.5"
                                                    aria-hidden="true"
                                                />Print referral<span
                                                    class="sr-only"
                                                    >(opens in a new tab)</span
                                                ></a
                                            ></Button
                                        >
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            class="rounded-full"
                                            :aria-expanded="
                                                documentPanel === 'referrals'
                                            "
                                            aria-controls="consultation-document-panel"
                                            data-testid="consultation-open-referral"
                                            @click="toggleDocument('referrals')"
                                            >{{
                                                documentAction(
                                                    'referrals',
                                                    'referrals.issue.own',
                                                    'Write referral',
                                                    clinical.visit
                                                        .currentReferral,
                                                )
                                            }}<span class="sr-only">
                                                referral letters</span
                                            ></Button
                                        >
                                    </div>
                                </article>
                                <article
                                    v-if="
                                        page.props.auth.permissions.includes(
                                            'attendance_documents.view.own',
                                        )
                                    "
                                    class="flex min-w-0 flex-col gap-1 rounded-2xl p-4"
                                    :class="
                                        documentPanel === 'attendance'
                                            ? 'bg-primary/5 dark:bg-white/10'
                                            : 'bg-card-quiet'
                                    "
                                    data-testid="document-card-attendance"
                                >
                                    <span
                                        v-if="clinical.visit.currentAttendance"
                                        class="w-fit rounded-full bg-success-wash px-2.5 py-0.5 text-xs font-medium text-success"
                                        >Issued</span
                                    >
                                    <h3 class="font-semibold">Time slip</h3>
                                    <p
                                        class="truncate text-xs text-muted-foreground"
                                    >
                                        {{
                                            clinical.visit.currentAttendance
                                                ?.number ?? 'For work or school'
                                        }}
                                    </p>
                                    <div
                                        class="mt-auto flex flex-wrap gap-2 pt-3"
                                    >
                                        <!-- Page review 20 (owner, 8 Dec 2026): like Print MC, the current copy prints in one click; the server sends it only to a viewer who may print it. -->
                                        <Button
                                            v-if="
                                                clinical.visit.currentAttendance
                                            "
                                            size="sm"
                                            as-child
                                            class="rounded-full"
                                            data-testid="consultation-print-attendance"
                                        >
                                            <a
                                                :href="`/visits/${clinical.visit.visitNumber}/attendance/${clinical.visit.currentAttendance.id}`"
                                                target="_blank"
                                                rel="noopener"
                                                :title="
                                                    clinical.visit
                                                        .currentAttendance
                                                        .number
                                                "
                                                ><Printer
                                                    class="size-3.5"
                                                    aria-hidden="true"
                                                />Print letter<span
                                                    class="sr-only"
                                                    >(opens in a new tab)</span
                                                ></a
                                            ></Button
                                        >
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            class="rounded-full"
                                            :aria-expanded="
                                                documentPanel === 'attendance'
                                            "
                                            aria-controls="consultation-document-panel"
                                            data-testid="consultation-open-attendance"
                                            @click="
                                                toggleDocument('attendance')
                                            "
                                            >{{
                                                documentAction(
                                                    'attendance',
                                                    'attendance_documents.issue.own',
                                                    'Write letter',
                                                    clinical.visit
                                                        .currentAttendance,
                                                )
                                            }}<span class="sr-only">
                                                time slip</span
                                            ></Button
                                        >
                                    </div>
                                </article>
                                <div
                                    v-if="documentPanel"
                                    id="consultation-document-panel"
                                    class="min-w-0 pt-2 sm:col-span-3"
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
                                            documentPanel === 'referrals' &&
                                            referrals
                                        "
                                        :referrals="referrals"
                                        embedded
                                    />
                                    <AttendanceIndex
                                        v-else-if="
                                            documentPanel === 'attendance' &&
                                            attendance
                                        "
                                        :attendance="attendance"
                                        embedded
                                    />
                                    <p
                                        v-else-if="
                                            props[documentPanel] === null
                                        "
                                        class="text-sm text-muted-foreground"
                                    >
                                        You cannot open these documents here.
                                    </p>
                                    <p
                                        v-else
                                        class="text-sm text-muted-foreground"
                                    >
                                        Loading…
                                    </p>
                                </div>
                            </div>
                            <div
                                v-show="workTab === 'history'"
                                id="consultation-history"
                                role="tabpanel"
                                aria-label="Past consultations"
                                class="mt-4"
                                data-testid="consultation-history-pane"
                            >
                                <ClinicalHistoryPanel
                                    :history="clinical.history"
                                    :time-zone="clinical.branch.timezone"
                                />
                            </div>
                        </section>
                        <!-- The finish bar: one summary line beside the page's main button. -->
                        <div
                            class="sticky bottom-3 z-20 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-2xl bg-card px-4 py-3 shadow-[0_4px_20px_rgba(0,0,0,0.08)] dark:ring-1 dark:ring-white/10"
                            data-testid="consultation-finish-bar"
                        >
                            <p class="min-w-0 flex-1 text-[12.5px]">
                                <span class="text-foreground">{{
                                    finishSummary
                                }}</span>
                                <span
                                    v-if="unsavedItems.length"
                                    class="block text-warning-strong"
                                    data-testid="finish-unsaved"
                                    >Not saved yet:
                                    {{ unsavedItems.join(', ') }}</span
                                >
                            </p>
                            <span
                                v-if="consultationCompleted"
                                class="text-[12.5px] font-medium text-muted-foreground"
                                >Consultation completed</span
                            >
                            <Button
                                v-if="
                                    clinical.treatmentPlan
                                        .canCompleteConsultation &&
                                    !consultationCompleted
                                "
                                type="button"
                                size="sm"
                                class="h-11 lg:h-9"
                                data-testid="header-complete-consultation"
                                @click="requestComplete"
                                >Complete consultation</Button
                            >
                        </div>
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
    </BoardDialogFrame>
</template>

<style scoped>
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
.consultation-workspace :deep(button[aria-label='Open user menu']) {
    width: 30px;
    padding-inline: 0;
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
