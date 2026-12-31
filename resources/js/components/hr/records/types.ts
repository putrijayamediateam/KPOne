// HR-4a staff file shapes, matching RecordsPageService.
export type Option = { value: string; label: string };

export type RecordOptions = {
    types: Option[];
    endReasons: Option[];
    editReasons: Option[];
    correctionKinds: Option[];
    correctionReasons: Option[];
    correctionRejectReasons: Option[];
    bankRejectReasons: Option[];
    departments: { id: number; name: string }[];
    documentCategories: Option[];
    documentRemovalReasons: Option[];
};

export type WorkerHeader = {
    id: string;
    name: string;
    kind: 'staff' | 'locum';
    role: string;
    type: string | null;
    typeLabel: string | null;
    status: 'active' | 'probation' | 'ended' | 'none';
    statusLabel: string;
    probationEndsOn: string | null;
    hasLocumPhone: boolean;
};

export type Address = {
    line1: string;
    line2: string;
    city: string;
    state: string;
    postcode: string;
    country: string;
};

export type EmergencyContact = {
    name: string;
    relationship: string;
    phone: string;
};

export const statusTone = (status: WorkerHeader['status']) =>
    status === 'probation'
        ? 'warning'
        : status === 'active'
          ? 'success'
          : 'neutral';

const months = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];

/** "8 Mar 2027" from a Y-m-d date, without time zone drift. */
export const dateLabel = (value: string | null | undefined): string => {
    if (!value) {
        return '';
    }

    const [y, m, d] = value.slice(0, 10).split('-').map(Number);

    return `${d} ${months[m - 1]} ${y}`;
};

export const addressLine = (a: Address | null): string =>
    a
        ? [a.line1, a.line2, a.city, a.state, a.postcode, a.country]
              .filter((p) => p)
              .join(', ')
        : '';

export const csrf = (): string =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );

// HR-4b
export type StaffDocument = {
    id: string;
    category: string;
    categoryLabel: string;
    issuedOn: string | null;
    expiresOn: string | null;
    expiry: string | null;
    kind: 'pdf' | 'jpeg' | 'png';
    size: string;
    uploadedBy: string;
    uploadedAt: string;
    lockVersion: number;
};

export type ChecklistEntry = {
    id: string;
    label: string;
    aboutAccount: boolean;
    ticked: { by: string; at: string } | null;
};

export type ChecklistPeriod = {
    periodId: string;
    typeLabel: string;
    startsOn: string;
    endsOn: string | null;
    onboarding: ChecklistEntry[];
    offboarding: ChecklistEntry[] | null;
};

/** One line of the people on the left of Staff files. */
export type FileRow = WorkerHeader & {
    branchId: number | null;
    branch: string | null;
    attention: string[];
};

export type StaffFilesList = {
    filters: {
        q: string;
        branch: number | null;
        type: string | null;
        status: string | null;
    };
    rows: FileRow[];
    total: number;
    attentionCount: number;
    branches: { id: number; name: string }[];
    withoutFile: { id: number; name: string }[];
};

/** The Leave, Credentials, Pay, Letters and Locum pay tabs of a staff file, matching StaffFileOverview. */
export type StaffFileMore = {
    // leave, credentials, training and letters
    rows?: {
        id?: string;
        name?: string;
        code?: string;
        words?: string;
        expiresOn?: string | null;
        issuedOn?: string | null;
        dates?: string;
        type?: string;
        days?: string;
        status?: string;
        statusLabel?: string;
        reference?: string;
        title?: string;
        provider?: string;
        heldOn?: string;
        hours?: number;
        documentId?: string | null;
    }[];
    // pay
    outside?: boolean;
    profile?: string;
    changeWaiting?: boolean;
    payslips?: { id: string; period: string; kind: string; issuedOn: string }[];
    claims?: {
        id: string;
        number: string;
        category: string;
        spentOn: string;
        amount: string;
        status: string;
    }[];
    // locum pay
    month?: string;
    monthLabel?: string;
    rate?: string | null;
    total?: string | null;
    shifts?: number;
    paid?: boolean;
};
