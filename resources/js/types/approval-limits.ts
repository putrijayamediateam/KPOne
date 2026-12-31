export type ApproverRow = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    canPanelApprove: boolean;
    canDefermentApprove: boolean;
    panelLimitSen: number | null;
    defermentLimitSen: number | null;
};

export type ApprovalLimitsPage = {
    branch: { id: number; name: string };
    approvers: ApproverRow[];
    adjustmentThreshold: {
        configured: boolean;
        limitSen: number | null;
        lockVersion: number;
    };
};
