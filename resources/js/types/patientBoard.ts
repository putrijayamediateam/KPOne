export type CallReadiness = {
    id: number | null;
    lockVersion: number | null;
    active: boolean;
    overridden: boolean;
    reason: string | null;
    canSet: boolean;
    canClear: boolean;
    canOverride: boolean;
};

export type PatientBoardStatusTone =
    'neutral' | 'waiting' | 'serving' | 'held' | 'cancelled' | 'removed';

/** TRI-1c: the latest triage zone (null zone = readings only), or triaged false = "No triage yet". */
export type TriageZoneSummary = {
    zone: 'red' | 'yellow' | 'green' | null;
    triaged: boolean;
};

export type PatientBoardRow = {
    key: string;
    canWhatsapp: boolean;
    /** The doctor's room today for a waiting consultation, shown as "Call in to Room N"; null or absent when none. */
    callRoom?: string | null;
    /** Rebuild page 8: the Consultation queue's "Doctor and room" column. */
    doctorRoom?: string | null;
    /** The expanded row's read-only facts: the phone is masked by the server; the member reference is the Panel's own text. */
    details?: {
        phone: string | null;
        memberReference: string | null;
        timeline: Array<{ at: string; what: string }>;
        /** Rebuild page 3: the prototype's "Journey today" steps; `at` and `minutes` are null until reached. */
        journey?: Array<{
            what: string;
            at: string | null;
            minutes: number | null;
        }>;
    } | null;
    callHold?: CallReadiness | null;
    /** Q-13: the doctor's own row whose dispensary case waits for the doctor's check. */
    dispensaryCheckWaiting?: boolean;
    treatmentProgress?: TreatmentProgress | null;
    /** TRI-1c: only for CA, CA Supervisor and the patient's own doctor; null or absent for anyone else. */
    triage?: TriageZoneSummary | null;
    /** TRI-1e: the patient's own doctor's read-only triage view, when allowed. */
    triageViewUrl?: string | null;
    /** The triage form for a waiting consultation with no triage yet (CA and CA Supervisor only). */
    triageUrl?: string | null;
    /** Registered on an earlier day and still open (owner, 21 Dec 2026). */
    carryOver?: boolean;
    // Minutes since the open step started, or since it was marked done.
    treatmentMinutes?: number | null;
    patientName: string;
    patientNumber: string;
    /** Prototype row line: age in years and the sex initial, e.g. "45 M". */
    patientAgeSex?: string | null;
    /** consultation or otc (prototype "Visit type" tile). */
    visitType?: string;
    /** Minutes at the open step (registration board); null when unknown. */
    stepMinutes?: number | null;
    visitNumber: string;
    queueNumber: string | null;
    arrivedDate: string;
    arrivedTime: string;
    visitNotes: string | null;
    /** Rebuild page 3: the front desk's short visit note (prototype "Visit notes"). */
    visitNote?: string | null;
    doctorName: string | null;
    coverageLabel: string;
    panelNote?: string | null;
    durationLabel: string;
    // Q-1: minutes since joining the queue, set only for a waiting, not-held
    // row. The board turns the duration amber or red past the fixed limits.
    waitingMinutes?: number | null;
    priority: 'normal' | 'urgent';
    returnedFromDispensary?: boolean;
    dispensaryUrl?: string;
    billingUrl?: string | null;
    historyUrl?: string | null;
    /** DSP-PAY-1: the visit waits for its bill; a row click opens the payment page. */
    awaitingBilling?: boolean;
    completedAt?: string | null;
    statusLabel: string;
    statusTone: PatientBoardStatusTone;
    can: {
        viewPatient: boolean;
        update: boolean;
        cancel: boolean;
        sendToWaiting: boolean;
        call: boolean;
        recall?: boolean;
        callTreatment?: boolean;
        openConsultation: boolean;
        openDispensary?: boolean;
        openBilling?: boolean;
        dispense?: boolean;
        callDispensary?: boolean;
    };
    source: unknown;
};

// Q-2 treatment progress on a Serving consultation. Board and consultation page only; never the TV.
export type TreatmentProgress = {
    id: number | null;
    code: string | null;
    label: string | null;
    state: 'started' | 'done' | null;
    startedAt: string | null;
    doneAt: string | null;
    lockVersion: number | null;
    canManage: boolean;
    /** Q-2c: other finished steps still waiting for the doctor, oldest first; absent when there are none. */
    waiting?: Array<{ label: string; doneAt: string | null }>;
};
