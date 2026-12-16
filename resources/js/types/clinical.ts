import type { TriageZoneSummary } from './patientBoard';
import type { VisitReasonPresentation } from './visit';

export type ClinicalDiagnosis = {
    diagnosisText: string;
    diagnosisCode: string | null;
    codeSystem: string | null;
    isPrimary: boolean;
};

export type ClinicalHistorySummary = {
    startedAt: string;
    branch: string;
    attendingClinician: string;
    status: 'in_progress';
    visitReason: string | null;
    /** CL3: the saved primary diagnosis text and blood pressure of that consultation (owner decision 29 Nov). */
    primaryDiagnosis?: string | null;
    bloodPressure?: { systolic: number; diastolic: number } | null;
    viewUrl: string;
    invoiceUrl?: string | null;
};

export type ClinicalVitals = {
    observedAt: string | null;
    systolicBp: number | null;
    diastolicBp: number | null;
    pulseBpm: number | null;
    temperatureCelsius: string | null;
    spo2Percent: string | null;
    weightKg: string | null;
    heightCm: string | null;
    bmi: number | null;
    /** TRI-1c: set while the vitals are still the copy made from triage at consultation start (consultation page only). */
    fromTriage?: { recordedBy: string | null; recordedAt: string } | null;
};

export type ClinicalAllergyRecord = {
    publicId: string;
    allergen: string;
    category: 'medication' | 'food' | 'environmental' | 'other' | null;
    reaction: string | null;
    severity: 'mild' | 'moderate' | 'severe' | null;
    recordedAt: string;
};

export type ClinicalAllergySafety = {
    status: 'unknown' | 'no_known_allergies' | 'has_allergies';
    profileLockVersion: number | null;
    reviewedAt: string | null;
    records: ClinicalAllergyRecord[];
    encounterReview: {
        reviewedAt: string;
        reviewedVersion: number;
        isCurrent: boolean;
    } | null;
    canUpdate: boolean;
    canReview: boolean;
    // DSP-30: set while the doctor's check of prepared medicine is waiting; the list is then read only.
    readOnlyReason?: 'doctor_check';
};

export type ClinicalProblemRecord = {
    publicId: string;
    condition: string;
    conditionCode: string | null;
    codeSystem: string | null;
    status: 'active' | 'resolved';
    onsetDate: string | null;
    resolvedDate: string | null;
    lockVersion: number;
};

/** REG-5: a problem recorded on a record merged into this patient; read only. */
export type MergedClinicalProblem = {
    key: string;
    condition: string;
    status: 'active' | 'resolved';
    onsetDate: string | null;
    resolvedDate: string | null;
    fromPatientNumber: string | null;
};

export type ClinicalProblemList = {
    active: ClinicalProblemRecord[];
    resolved: ClinicalProblemRecord[];
    merged?: MergedClinicalProblem[];
    mergedTruncated?: boolean;
    canUpdate: boolean;
};

export type TreatmentPlanMedicine = {
    publicId: string;
    /** PNL-MED-3: the catalogue medicine, for the Panel medicine check. */
    medicinePublicId: string | null;
    packagePublicId: string | null;
    packageName: string | null;
    packageQuantity: string | null;
    code: string;
    displayName: string;
    strength: string | null;
    dosageForm: string | null;
    unit: string;
    quantityOrdered: string;
    dosage: string;
    frequency: string;
    duration: string | null;
    route: string | null;
    administrationInstruction: string | null;
    indication: string | null;
    precaution: string | null;
    allergyProfileVersionValidated: number;
};

export type TreatmentPlanService = {
    publicId: string;
    packagePublicId: string | null;
    packageName: string | null;
    packageQuantity: string | null;
    code: string;
    displayName: string;
    unit: string;
    quantityOrdered: string;
    clinicalInstruction: string | null;
};

export type TreatmentPlanPage = {
    present: boolean;
    status: 'in_progress' | 'ready_for_dispensing' | null;
    lockVersion: number | null;
    medicines: TreatmentPlanMedicine[];
    withdrawnMedicines: { displayName: string; withdrawnAt: string | null }[];
    services: TreatmentPlanService[];
    withdrawnServices: { displayName: string; withdrawnAt: string | null }[];
    canSave: boolean;
    canSendToDispensary: boolean;
    canCompleteConsultation: boolean;
    checkout: {
        route: 'billing' | 'dispensary';
        lockVersion: number;
        canReopen: boolean;
    } | null;
};

export type DoctorDispensaryAttention = {
    exceptionPublicId: string;
    medicineName: string;
    strength: string | null;
    unit: string;
    quantityOrdered: string;
    proposedQuantity: string;
    reason: string;
    status: 'awaiting_acknowledgement' | 'acknowledged';
    reviewAgain: boolean;
    caseLockVersion: number;
    itemLockVersion: number;
    acknowledgeUrl: string;
};

// DSP-23: a case waiting for the attending doctor's check (null when there is none).
export type DoctorDispensaryCheck = {
    caseLockVersion: number;
    expectedBranchId: number;
    sentAt: string | null;
    sentBy: string | null;
    allergies: { status: string; records: string[]; updatedOn: string | null };
    lines: Array<{
        name: string;
        strength: string | null;
        unit: string;
        changeState: 'unchanged' | 'edited' | 'added' | 'removed';
        source: 'doctor' | 'ca';
        ordered: {
            quantity: string;
            dosage: string | null;
            frequency: string | null;
            duration: string | null;
        };
        prepared: {
            quantity: string | null;
            // DSP-24: "2 bottles (120 ml)" for a line dispensed in whole packs.
            packText?: string | null;
            dosage: string | null;
            frequency: string | null;
            duration: string | null;
            instruction: string | null;
        };
        batches: Array<{
            batchNumber: string | null;
            expiryDate: string | null;
            quantity: string;
        }>;
        // DSP-29: allergen names this line may match (the CA warning's rule); empty for none or a removed line.
        allergyMatches?: string[];
    }>;
    reasons: string[];
    verifyUrl: string;
    // DSP-26: the Dispensary case page, view only (null when the doctor cannot view it).
    viewUrl?: string | null;
    sendBackUrl: string;
};

// DSP-23: a CA Supervisor checked the case instead of the attending doctor (owner answer 13 = B).
export type DispensarySupervisorCheck = {
    outcome: 'verified' | 'sent_back';
    by: string | null;
    doctor: string | null;
    at: string | null;
    overrideReason: 'doctor_off_shift' | 'doctor_emergency' | 'other' | null;
    overrideNote: string | null;
};

/** FAM-1 part 1: relatives waiting today; never their conditions. */
export type FamilyWaiting = {
    rows: Array<{
        roleLabel: string;
        name: string;
        patientNumber: string;
        queueLabel: string;
        url: string;
    }>;
    recordUrl: string;
};

export type ClinicalEncounterPage = {
    familyWaiting?: FamilyWaiting | null;
    branch: { id: number; code: string; name: string; timezone: string };
    patient: {
        patientNumber: string;
        name: string;
        dateOfBirth: string | null;
        sex: string;
    };
    visit: {
        visitNumber: string;
        priority: 'normal' | 'urgent';
        /** TRI-1c: the triage zone for the patient's own doctor; null when not visible. */
        triage?: TriageZoneSummary | null;
        /** TRI-1e: the own doctor's read-only triage view. */
        triageViewUrl?: string | null;
        currentMedicalCertificate?: { id: number; number: string } | null;
        currentReferral?: { id: number; number: string } | null;
        currentAttendance?: { id: number; number: string } | null;
        isPanel: boolean;
        panelNote: string | null;
        /** PNL-26c: the Panel total so far against the Panel's limit per visit; null when there is no limit. */
        panelEstimate?: {
            limitSen: number;
            totalSen: number;
            over: boolean;
            partial: boolean;
        } | null;
        paymentMethodLabel: string;
        registrationReason: string | null;
        registrationReasons: VisitReasonPresentation;
        registeredAt: string;
        lockVersion: number;
    };
    queue: {
        queueNumber: string;
        operationalDate: string;
        status: 'serving';
        queuedAt: string;
        calledAt: string | null;
        lockVersion: number;
        canRecall: boolean;
    };
    encounter: {
        status: 'in_progress';
        clinicalNote: string | null;
        startedAt: string;
        attendingClinician: string;
        canChooseDiagnosisPreset: boolean;
        // Iris slice 2: "Ask Iris" for the attending doctor while Iris is switched on.
        canAskIris?: boolean;
        lockVersion: number;
        updatedAt: string;
    };
    hold: {
        isHeld: boolean;
        startedAt: string | null;
        heldMinutes: number;
        activeMinutes: number;
        holdIdempotencyKey: string;
        resumeIdempotencyKey: string;
        canHold: boolean;
        canResume: boolean;
    };
    vitals: ClinicalVitals;
    /** Q-12: the triage guideline's red limits and the patient's age band; null when no guideline is in force. */
    vitalLimits: ClinicalVitalLimits | null;
    /** PKG-3: soft package suggestions for the attending doctor (rules only); empty when none match. */
    packageSuggestions: ClinicalPackageSuggestion[];
    diagnoses: ClinicalDiagnosis[];
    allergies: ClinicalAllergySafety | null;
    problems: ClinicalProblemList | null;
    treatmentPlan: TreatmentPlanPage;
    dispensaryAttention: DoctorDispensaryAttention[];
    dispensaryCheck?: DoctorDispensaryCheck | null;
    dispensaryCheckedInstead?: DispensarySupervisorCheck | null;
    history: ClinicalHistorySummary[];
};

export type ClinicalHistoryDetailPage = {
    patient: {
        patientNumber: string;
        name: string;
        dateOfBirth: string | null;
        sex: string;
    };
    visit: { visitNumber: string };
    branch: { name: string; timezone: string };
    encounter: {
        status: 'in_progress';
        clinicalNote: string | null;
        startedAt: string;
        attendingClinician: string;
    };
    vitals: ClinicalVitals;
    diagnoses: ClinicalDiagnosis[];
    navigation: {
        backLabel: string;
        backUrl: string;
    };
};

export type ClinicalVitalLimits = {
    versionNumber: number;
    ageBand: 'adult' | 'child' | 'unknown';
    limits: {
        reading: string;
        age_band: 'adult' | 'child';
        direction: 'very_low' | 'very_high';
        limit_value: string;
        zone: 'yellow' | 'red';
    }[];
};

/** Iris slice 2 (docs/agents/AI-CONSULTATION-DESIGN.md): suggestions only; medicines are catalogue rows. */
export type IrisConsultationSuggestions = {
    diagnoses: string[];
    medicines: {
        item: {
            publicId: string;
            code: string;
            displayName: string;
            strength: string | null;
            dosageForm: string | null;
            unit: string;
            usualQuantity?: string | null;
            defaultDosageAmount?: string | null;
            defaultDosageUnit?: string | null;
            defaultFrequency?: string | null;
            defaultDuration?: string | null;
            defaultInstruction?: string | null;
            defaultPrecaution?: string | null;
            defaultIndication?: string | null;
        };
        allergen: string | null;
    }[];
    missing: string[];
    /** PKG-5: packages Iris picked from this visit's orderable list; shown in the package strip. */
    packages?: ClinicalPackageSuggestion[];
};

/** PKG-3 (owner, 14 Dec 2026): one suggested package on the Consultation page. */
export type ClinicalPackageSuggestion = {
    publicId: string;
    code: string;
    name: string;
    doctorNote: string | null;
    contents: string[];
    priceSen: number;
    savingSen: number | null;
    reasons: string[];
    /** PKG-4a: what Add package puts into the treatment plan (medicines in the medicine search's shape). */
    medicines: ClinicalPackageMedicine[];
    services: Array<{
        publicId: string;
        code: string;
        displayName: string;
        unit: string;
        quantity: string;
    }>;
};

/** PKG-4a: a package medicine in the medicine search's shape, with the package's own quantity and directions first. */
export type ClinicalPackageMedicine = {
    publicId: string;
    code: string;
    displayName: string;
    strength: string | null;
    dosageForm: string | null;
    unit: string;
    usualQuantity?: string | null;
    defaultDosageAmount?: string | null;
    defaultDosageUnit?: string | null;
    defaultFrequency?: string | null;
    defaultDuration?: string | null;
    defaultInstruction?: string | null;
    defaultPrecaution?: string | null;
    defaultIndication?: string | null;
};
