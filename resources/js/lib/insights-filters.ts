import { reactive } from 'vue';
import { addDaysIso, todayIso } from './date-field';

export type Period = { from: string; to: string };

const monthStart = () => `${todayIso().slice(0, 7)}-01`;

// The periods of the report filter bar (owner, 28 Dec 2026, Reports ideas 2 and 6), on the clinic's own
// calendar: the same pills as Inventory's Reports.
export const PERIODS: { key: string; label: string; make: () => Period }[] = [
    {
        key: 'this-month',
        label: 'This month',
        make: () => ({ from: monthStart(), to: todayIso() }),
    },
    {
        key: 'last-month',
        label: 'Last month',
        make: () => {
            const to = addDaysIso(monthStart(), -1);

            return { from: `${to.slice(0, 7)}-01`, to };
        },
    },
    {
        key: 'last-30-days',
        label: 'Last 30 days',
        make: () => ({ from: addDaysIso(todayIso(), -29), to: todayIso() }),
    },
];

type InsightsChoice = {
    from: string;
    to: string;
    branch?: string;
    doctor?: string;
};

// What this person last chose on an Insights page, so the next tab opens with it. Kept in memory only, and only for the
// same person: signing in as someone else starts again from the server's own defaults.
const chosen = reactive<{
    userId: number | null;
    choice: InsightsChoice | null;
}>({ userId: null, choice: null });

export const rememberInsightsChoice = (
    userId: number,
    choice: InsightsChoice,
) => {
    chosen.userId = userId;
    chosen.choice = choice;
};

export const withInsightsChoice = (userId: number, href: string): string => {
    const choice = chosen.userId === userId ? chosen.choice : null;

    if (!choice) {
        return href;
    }

    const query = new URLSearchParams({ from: choice.from, to: choice.to });

    if (choice.branch) {
        query.set('branch', choice.branch);
    }

    // Inventory has no doctor filter.
    if (choice.doctor && !href.endsWith('/inventory')) {
        query.set('doctor', choice.doctor);
    }

    return `${href}?${query}`;
};

// Branch reports share one period the same way (idea 6): it starts at This month and follows the person from tab to tab.
const report = reactive<{ userId: number | null; period: Period | null }>({
    userId: null,
    period: null,
});

export const rememberReportPeriod = (userId: number, period: Period) => {
    report.userId = userId;
    report.period = { from: period.from, to: period.to };
};

export const reportPeriod = (userId: number): Period =>
    report.userId === userId && report.period
        ? { ...report.period }
        : PERIODS[0].make();

// Panel invoices and Stock value open with the period too, once the person has chosen one (they start on their own).
export const withReportPeriod = (userId: number, href: string): string => {
    const period = report.userId === userId ? report.period : null;

    if (!period || !href.includes('via=reports')) {
        return href;
    }

    const query = new URLSearchParams({ from: period.from, to: period.to });

    if (href.startsWith('/inventory/')) {
        query.set('period', 'pick');
    }

    return `${href}&${query}`;
};
