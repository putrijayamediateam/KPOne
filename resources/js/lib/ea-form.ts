/** EA forms (owner, 28 Dec 2026): the shape the server sends and what each status is called. */
export type EaKey =
    | 'salary'
    | 'bonus'
    | 'allowance'
    | 'benefits'
    | 'mtd'
    | 'cp38'
    | 'zakat'
    | 'epf'
    | 'socso'
    | 'exempt';
export type EaFigures = Record<EaKey, number>;
export type EaStatus =
    'earlier' | 'december' | 'check' | 'checked' | 'issued' | 'changed';
export type EaPerson = {
    id: string;
    name: string;
    role: string;
    status: EaStatus;
    figures: EaFigures;
    income: number;
    hash: string;
    typed: EaFigures | null;
    typedBy: string | null;
    checkedBy: string | null;
    issuedOn: string | null;
    formId: string | null;
    version: number;
    lockVersion: number;
    runMonths: string | null;
    missing: string | null;
    waitsFor: string | null;
    otherDeductions: number;
    noIdentity: boolean;
    selfRefusal: string | null;
    checkRefusal: string | null;
};

export const EA_WORDS = {
    earlier: 'Earlier months missing',
    december: 'Waits for payroll',
    check: 'Ready to check',
    checked: 'Checked',
    issued: 'Issued',
    changed: 'Changed after issue',
} as const satisfies Record<EaStatus, string>;
export const EA_TONE = {
    earlier: 'amber',
    december: 'grey',
    check: 'blue',
    checked: 'blue',
    issued: 'green',
    changed: 'red',
} as const satisfies Record<EaStatus, string>;

/** The parts of the form KPJaya fills in. A line marked `more` is left out on screen while it is zero. */
export const EA_PARTS: {
    title: string;
    lines: { key: EaKey; label: string; more?: boolean }[];
}[] = [
    {
        title: 'Income',
        lines: [
            { key: 'salary', label: 'Gross salary and overtime' },
            { key: 'allowance', label: 'Allowances' },
            { key: 'bonus', label: 'Fees, commission or bonus', more: true },
            { key: 'benefits', label: 'Benefits in kind', more: true },
        ],
    },
    {
        title: 'Deductions',
        lines: [
            { key: 'epf', label: 'EPF, employee share' },
            { key: 'socso', label: 'SOCSO and EIS, employee share' },
            { key: 'mtd', label: 'MTD (PCB)' },
            { key: 'cp38', label: 'CP38', more: true },
            { key: 'zakat', label: 'Zakat from salary', more: true },
        ],
    },
    {
        title: 'Not taxed',
        lines: [{ key: 'exempt', label: 'Tax-exempt allowances', more: true }],
    },
];
