export type MedicineLookupLine = {
    sheet: string;
    code: string | null;
    name: string;
    strength: string | null;
    unit: string | null;
    diagnosis: string | null;
    limits: string[];
    price: string | null;
    priceSen: number | null;
    qty: string | null;
    maxQty: string | null;
    perClaim: string | null;
    supplement: boolean;
};

export type MedicineLookup = {
    search: string;
    panels: { panel: string; month: string; effectiveFrom: string | null }[];
    medicines: {
        id: string;
        code: string;
        name: string;
        strength: string | null;
        panels: { panel: string; lines: MedicineLookupLine[] }[];
    }[];
    unmatched: (MedicineLookupLine & { panel: string })[];
};
