// HR-6 staff claims (HR-PLAN 13.6). Shared shapes for the page and its components.
import type { HrTone } from '@/lib/hr-ui';

export type Option = { value: string; label: string };

export type CategoryOption = Option & {
    needsReceipt: boolean;
    perClaimLimitSen: number | null;
    monthlyLimitSen: number | null;
};

export type Receipt = {
    id: string;
    kind: 'pdf' | 'jpeg' | 'png';
    url: string;
    label: string;
};

export type ClaimStatus =
    'waiting' | 'approved' | 'rejected' | 'withdrawn' | 'paid';

export type ClaimRow = {
    id: string;
    number: string;
    person: string;
    branch: string;
    category: string;
    spentOn: string;
    amountSen: number;
    amount: string;
    purpose: string | null;
    status: ClaimStatus;
    statusWords: string;
    rejectReason: string | null;
    rejectCode: string | null;
    rejectNote: string | null;
    sentOn: string;
    decidedOn: string | null;
    decidedBy: string | null;
    paid: {
        paidOn: string;
        method: string;
        last4: string | null;
        by: string;
    } | null;
    reversed: { reason: string; on: string } | null;
    waitingFor: string | null;
    canWithdraw: boolean;
    canResend: boolean;
    lockVersion: number;
    receipts: Receipt[];
};

export type ApprovalRow = ClaimRow & {
    warnings: string[];
    monthTotalSen: number;
    perClaimLimitSen: number | null;
    monthlyLimitSen: number | null;
    refusal: string | null;
};

export type PayRow = ClaimRow & { refusal: string | null };

/** Any claim of the page; the parts of a list it is not in are left out. */
export type AnyClaimRow = ClaimRow & Partial<ApprovalRow>;

/** The status chip of the approved prototype (owner, 28 Dec 2026); Approved and Paid are told apart by their words. */
export const STATUS: Record<ClaimStatus, { label: string; tone: HrTone }> = {
    waiting: { label: 'Waiting for approval', tone: 'amber' },
    approved: { label: 'Approved', tone: 'green' },
    paid: { label: 'Paid', tone: 'green' },
    rejected: { label: 'Rejected', tone: 'red' },
    withdrawn: { label: 'Cancelled', tone: 'grey' },
};

/** "Paid 6 Nov 2026 · Bank transfer · Ref •••• 4321" */
export const paidLine = (row: ClaimRow): string =>
    row.paid
        ? [
              `Paid ${row.paid.paidOn}`,
              row.paid.method,
              // Non-breaking spaces keep the masked reference on one line.
              row.paid.last4 ? `Ref\u00a0••••\u00a0${row.paid.last4}` : '',
          ]
              .filter((p) => p)
              .join(' · ')
        : '';
