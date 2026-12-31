/** App\Domain\Organisation\Services\BranchDirectory: a block is null when the person lacks the permission that guards it. */
export type BranchDirectory = {
    branches: Array<{
        id: number;
        code: string;
        name: string;
        timezone: string;
        isActive: boolean;
    }>;
    details: Record<
        number,
        {
            rooms: Array<{ id: number; name: string; kind: string }> | null;
            staffCounts: Array<{ role: string; count: number }> | null;
            contact: {
                address: string | null;
                phone: string | null;
                phoneSecondary: string | null;
                email: string | null;
                clinicName: string | null;
                footer: string | null;
            } | null;
            readiness: {
                status: 'ready' | 'needs_footer' | 'letters_blocked';
                missing: string[];
                blockedLetters: string[];
                hasFooter: boolean;
            } | null;
        }
    >;
    company: {
        name: string;
        registration: string | null;
        logoUrl: string | null;
    } | null;
    links: { businessDetails: boolean; report: boolean };
};
