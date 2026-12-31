// HR-5a credential register types (HR-PLAN 12.2 and 12.6).

export type StatusCode =
    | 'valid'
    | 'expiring'
    | 'expired'
    | 'no_expiry'
    | 'not_recorded'
    | 'not_required'
    | 'done'
    | 'not_done';

export type CredentialStatus = {
    code: StatusCode;
    words: string;
    short: string;
};

export type CredentialTypeHead = {
    typeId: string;
    code: string;
    name: string;
    expires: boolean;
    healthItem: boolean;
    workPermit: boolean;
    warnFromDays: number;
    roles: string[];
    version: number;
};

export type RecordView = {
    id: string;
    version: number;
    issuedOn: string | null;
    expiresOn: string | null;
    issuingBody: string | null;
    referenceLast4: string | null;
    healthDone: boolean | null;
    documentId: string | null;
    lockVersion: number;
};

export type Card = CredentialTypeHead & {
    required: boolean;
    status: CredentialStatus;
    inForce: RecordView | null;
    waiting: (RecordView & { enteredBy: string; enteredAt: string }) | null;
    rejected: { reason: string; at: string | null } | null;
};

export type Option = { value: string; label: string };

/** HR-21: a work permit that expires soon or has expired, in words. */
export type WorkPermitDue = {
    person: string;
    workerId: string;
    type: string;
    expired: boolean;
    expiresOn: string;
    line: string;
};
