import type { InvoiceAdjustmentSummary, BillingState } from '@/types/billing';

export type VisitHistoryChangeState =
    'unchanged' | 'edited' | 'added' | 'removed';

// The ordered side is what the doctor sent (all null for a line the CA added);
// the dispensed side is the CA's final line.
export type VisitHistoryMedicine = {
    name: string;
    strength: string | null;
    dosageForm: string | null;
    unit: string;
    quantityOrdered: string | null;
    dosage: string | null;
    frequency: string | null;
    duration: string | null;
    route: string | null;
    instruction: string | null;
    indication: string | null;
    precaution: string | null;
    source: 'doctor' | 'ca';
    changeState: VisitHistoryChangeState;
    dispensedQuantity: string | null;
    // DSP-24: "2 bottles (120 ml)" for a line dispensed in whole packs.
    dispensedPacks?: string | null;
    dispensedStatus: string | null;
    dispensed: {
        dosage: string | null;
        frequency: string | null;
        duration: string | null;
        route: string | null;
        instruction: string | null;
        precaution: string | null;
    } | null;
};

export type VisitHistoryService = {
    name: string;
    unit: string;
    quantityOrdered: string | null;
    instruction: string | null;
    source: 'doctor' | 'ca';
    changeState: VisitHistoryChangeState;
    disposition: string | null;
    quantityPerformed: string | null;
    doctorQuantityPerformed: string | null;
    finalInstruction: string | null;
    performedAt: string | null;
};

export type VisitHistoryConsultation = {
    status: string;
    startedAt: string;
    doctor: string | null;
    note: string | null;
    vitals: {
        systolicBp: number | null;
        diastolicBp: number | null;
        pulseBpm: number | null;
        temperatureCelsius: string | number | null;
        spo2Percent: number | null;
        weightKg: string | number | null;
        heightCm: string | number | null;
        bmi: number | null;
    };
    diagnoses: Array<{ text: string; code: string | null; isPrimary: boolean }>;
};

export type VisitHistoryFinancial = {
    invoiceNumber: string;
    status: string;
    currency: string;
    state: BillingState;
    adjustment: InvoiceAdjustmentSummary;
    refundCreditSen: number;
    lines: Array<{
        type: string;
        name: string;
        unit: string | null;
        quantity: string;
        unitPriceSen: number;
        totalSen: number;
        inPackage?: true;
    }>;
    payments: Array<{
        receiptNumber: string;
        amountSen: number;
        refundedSen: number;
        method: string;
        status: string;
        receivedAt: string;
        recordedBy: string;
        printUrl: string | null;
    }>;
    printUrl: string | null;
    /** PCA-1: the actor may print, but a Panel patient never gets a printed invoice. */
    panelNoInvoicePrint?: boolean;
};

export type VisitHistoryPage = {
    patient: {
        name: string;
        patientNumber: string;
        age: string | null;
        sex: string | null;
        profileUrl: string | null;
    };
    visit: {
        visitNumber: string;
        type: string;
        branch: string;
        doctor: string | null;
        coverage: string;
        reason: string | null;
        registeredAt: string;
        completedAt: string | null;
        // Page review 25: clock times in the branch's time zone, and whole minutes between them.
        timeline: {
            registered: string;
            seen: string | null;
            completed: string | null;
            waitedMinutes: number | null;
            seenToDoneMinutes: number | null;
            totalMinutes: number | null;
        };
    };
    consultation: VisitHistoryConsultation | null;
    // Page review 25: the visit's newest MC, only for people who may view it (each open is audited).
    medicalCertificate?: {
        number: string;
        status: 'current' | 'replaced' | 'void';
        days: number;
        startDate: string;
        endDate: string;
        printUrl: string | null;
        listUrl: string;
    } | null;
    medicines: VisitHistoryMedicine[];
    services: VisitHistoryService[];
    financial: VisitHistoryFinancial | null;
    canSeeFinancial: boolean;
    links: {
        back: string;
        backLabel: string;
        billing: string | null;
        consultation: string | null;
        // BIL-37: the Resident Doctor's read-only bill of their own patient.
        billView?: string | null;
    };
};
