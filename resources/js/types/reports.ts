// One page of a Branch report, as the server sends it. Every cell and total is text; money is "12.50".
export type ReportResult = {
    generatedAt: string;
    count: number;
    page: number;
    pages: number;
    columns: string[];
    rows: string[][];
    totals: Record<string, string>;
    // Clean Look Stage 3: the breakdowns behind two Daily summary figures (each adds up to its total).
    breakdowns?: {
        panel?: { name: string; invoices: number; amount: string }[];
        due?: { label: string; bills: number; amount: string }[];
    };
};

// One page of Invoice detail. Money is in sen.
export type InvoiceMethod = {
    id: number;
    code: string;
    name: string;
    amountSen: number;
};
type InvoiceMoney = {
    netSen: number;
    receivedSen: number;
    panelSen: number;
    panelAdjustmentSen: number;
    deferredSen: number;
    dueSen: number;
};
export type InvoiceReportResult = {
    generatedAt: string;
    count: number;
    page: number;
    pages: number;
    totals: InvoiceMoney;
    methods: InvoiceMethod[];
    rows: (InvoiceMoney & {
        number: number;
        finalizedAt: string;
        patientNumber: string;
        patientName: string;
        visitNumber: string;
        invoiceNumber: string;
        methods: InvoiceMethod[];
    })[];
};
