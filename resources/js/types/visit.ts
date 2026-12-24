import type { CallReadiness, TriageZoneSummary } from './patientBoard';
export type VisitType = 'consultation' | 'otc';
export type VisitPriority = 'normal' | 'urgent';
export type VisitCoverage = 'self_pay' | 'panel';

export type VisitOptions = {
    branch: { id: number; code: string; name: string; timezone: string };
    idempotencyKey?: string;
    // AUTO-1: with automatic assignment on, each doctor also carries free and waiting (never sales or targets).
    doctors: Array<{
        id: number;
        name: string;
        free?: boolean;
        waiting?: number;
        room?: boolean;
    }>;
    autoAssign?: {
        available: boolean;
        enabled?: boolean;
        overrideReasons: string[];
    };
    panels: Array<{ id: number; name: string }>;
};

export type VisitReasonSelection = { publicId: string; name: string };
export type VisitReasonPresentation = {
    primary: string | null;
    additional: string[];
    legacy: string | null;
    structured: Array<{ publicId: string; label: string; position: number }>;
};

export type PatientRegistrationSummary = {
    canWhatsapp: boolean;
    patientNumber: string;
    fullName: string;
    dateOfBirth: string | null;
    sex: string;
    identifier: { type: string; maskedValue: string } | null;
    maskedPhone: string | null;
    mergedFrom?: string[];
    /** Page review (6 Dec 2026): the last visit at the viewer's active branch, or null. */
    lastVisitAt?: string | null;
};

export type VisitRow = {
    callHold?: CallReadiness | null;
    /** TRI-1c: the triage zone, or null for a viewer who may not see it. */
    triage?: TriageZoneSummary | null;
    canWhatsapp: boolean;
    /** The assigned doctor's room today, for a waiting consultation (Call in to Room N); null when none. */
    callRoom?: string | null;
    details?: {
        phone: string | null;
        memberReference: string | null;
        timeline: Array<{ at: string; what: string }>;
    } | null;
    visitNumber: string;
    patientNumber: string;
    patientName: string;
    visitType: VisitType;
    registeredAt: string;
    registeredAtDate: string;
    carryOver?: boolean;
    visitReasonExcerpt: string | null;
    visitNote?: string | null;
    patientAgeSex?: string | null;
    doctorName: string | null;
    coverageLabel: string;
    panelNote?: string | null;
    priority: VisitPriority;
    status: 'registered' | 'cancelled' | 'completed';
    queueNumber: string | null;
    queueStatus: 'waiting' | 'serving' | 'removed' | null;
    queueRemovalReason?: string | null;
    isHeld: boolean;
    holdStartedAt: string | null;
    durationMinutes: number | null;
    visitLockVersion: number;
    queueLockVersion: number | null;
    returnedFromDispensary?: boolean;
    dispensaryStatus?: 'pending' | 'dispensing' | 'awaiting_doctor_check';
    medicineCount?: number;
    dispensaryUrl?: string;
    billingUrl?: string | null;
    historyUrl?: string | null;
    awaitingBilling?: boolean;
    completedAt?: string | null;
    can: {
        viewPatient: boolean;
        update: boolean;
        cancel: boolean;
        sendToWaiting: boolean;
        call: boolean;
        openConsultation: boolean;
        openDispensary?: boolean;
        openBilling?: boolean;
        dispense?: boolean;
        callDispensary?: boolean;
    };
};

export type VisitDetail = {
    visitNumber: string;
    patient: {
        patientNumber: string;
        fullName: string;
        dateOfBirth: string | null;
        sex: string;
    };
    branch: { code: string; name: string; timezone: string };
    visitType: VisitType;
    status: 'registered' | 'cancelled' | 'completed';
    priority: VisitPriority;
    visitReason: string | null;
    visitReasons: VisitReasonPresentation;
    /** Rebuild page 3: the front desk's short visit note. */
    visitNote?: string | null;
    doctor: { id: number; name: string } | null;
    coverage: {
        type: VisitCoverage;
        panelId: number | null;
        panelName: string | null;
        memberReference: string | null;
        panelNote: string | null;
    };
    registeredAt: string;
    cancelledAt: string | null;
    cancellationReason: string | null;
    lockVersion: number;
    hasConsultation: boolean;
    /** DSP-25: the Director's read-only dispensary case, or null. */
    dispensaryReview: { url: string; status: string } | null;
    consultationReview: { url: string; status: string } | null;
    queue: {
        queueNumber: string;
        operationalDate: string;
        status: 'waiting' | 'serving' | 'removed';
        queuedAt: string;
        calledAt: string | null;
        /** Page review (7 Dec 2026): sent_to_dispensary, sent_to_billing, cancelled or null. */
        removalReason?: string | null;
        lockVersion: number;
    } | null;
    can: {
        update: boolean;
        cancel: boolean;
        sendToWaiting: boolean;
        triage?: boolean;
        viewPatient?: boolean;
        history?: boolean;
        openBilling?: boolean;
    };
};
