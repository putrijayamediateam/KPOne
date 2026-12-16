// STK-74: supplier claims on a bill (types and words shared by the Supplier bills page and its claims card).
export type ClaimReason =
    'short_delivery' | 'damaged' | 'wrong_item' | 'over_charged' | 'other';
export type ClaimStatus = 'open' | 'sent' | 'credit_note_received' | 'closed';
export type CloseReason =
    'supplier_refused' | 'settled_another_way' | 'opened_by_mistake';
export type Claim = {
    publicId: string;
    reason: ClaimReason;
    status: ClaimStatus;
    lockVersion: number;
    note: string | null;
    openedOn: string;
    openedIso: string;
    openedBy: string;
    sentOn: string | null;
    creditNoteReference: string | null;
    closedReason: CloseReason | null;
    claimedSen?: number;
    creditNoteSen?: number | null;
    lines: {
        item: string;
        stockUnit: string;
        quantity: string | null;
        amountSen?: number | null;
    }[];
};
export const claimStatusLabel: Record<ClaimStatus, string> = {
    open: 'Claim open',
    sent: 'Claim sent',
    credit_note_received: 'Credit note received',
    closed: 'Claim closed',
};
