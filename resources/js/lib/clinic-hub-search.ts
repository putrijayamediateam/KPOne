/**
 * The Clinic Management "Find a page" rule (Classic hub): narrow the links the server already listed. Every typed word
 * must be in the page's title, its description or its card's title (case does not matter), so "stock count", "refund"
 * or "panel" finds what it should. It only filters: it never adds a link, so a page the person's permissions hide
 * cannot appear.
 */
export type HubSearchLink = { title: string; description: string };

/**
 * Hidden extra words for the search, keyed by the page's title exactly as ClinicManagementNavigation.php sends it, so a
 * common term finds the right page ("refund" finds Billing Desk, "stock count" finds Inventory). They are never
 * shown. They ride on the links the server already filtered by permission: a page the person cannot open is not in the
 * list, so its words are never searched. Owner-approved list, 2026-11-16. A test fails if a key is not a real hub title.
 */
export const HUB_EXTRA_WORDS: Record<string, string[]> = {
    'Procurement & Inventory': [
        'stock count',
        'count',
        'cycle count',
        'write-off',
        'expiry',
        'expired',
        'receive',
        'receiving',
        'delivery',
        'transfer',
        'supplier return',
        'batch',
        'barcode',
        'scan',
        'opening balance',
        'reorder',
        'replenish',
        'controlled drug',
    ],
    'Billing Desk': [
        'refund',
        'invoice',
        'receipt',
        'payment',
        'reverse',
        'void',
        'discount',
        'adjustment',
        'surcharge',
        'pay later',
    ],
    'Bills to collect': [
        'owing',
        'owed',
        'unpaid',
        'debt',
        'overdue',
        'outstanding',
        'pay later',
    ],
    'Daily cash closing': [
        'cash count',
        'cash up',
        'close the day',
        'takings',
        'till',
    ],
    'Card Terminal Reconciliation': [
        'card terminal',
        'settlement',
        'card payment',
    ],
    'Payment methods': ['cash', 'card', 'QR pay', 'e-wallet', 'bank transfer'],
    'Approval Limits': ['discount limit', 'approval limit', 'pay later limit'],
    'Patient Registration': [
        'register',
        'walk-in',
        'front desk',
        'queue number',
        'new patient',
    ],
    Consultation: ['doctor', 'call in', 'hold', 'queue'],
    'Online Check-in Requests': ['check-in', 'QR', 'pending patients'],
    'Patient records': ['patient', 'search patient', 'duplicate', 'merge'],
    Catalogue: [
        'drug',
        'medicine',
        'controlled',
        'allergy',
        'barcode',
        'procedure',
        'treatment',
        'service',
        'tariff',
        'clinical service',
    ],
    Pricing: ['price list', 'price book', 'publish price', 'charge'],
    'Prescribing Options': [
        'dosage',
        'frequency',
        'route',
        'instruction',
        'precaution',
        'unit',
    ],
    Suppliers: ['vendor', 'supplier'],
    'Claim Management': ['insurance', 'TPA', 'claim', 'submit'],
    'Panel payments': ['remittance', 'payment advice', 'statement'],
    'Reverse a Panel Payment': ['reverse payment', 'wrong payment'],
    'Panel responsibility': ['guarantee letter', 'coverage', 'approval'],
    'Receipt Detail Report': ['receipts', 'transactions', 'payments report'],
    'Daily summary': ['sales', 'takings', 'cash', 'non-cash'],
    'Business Analysis': ['dashboard', 'analytics', 'sales', 'patients report'],
    Staff: ['employee', 'account', 'role', 'branch assignment', 'deactivate'],
    'User Access Management': ['permission', 'roles'],
    'Audit logs': ['history', 'who changed', 'activity'],
    Attendance: ['clock in', 'clock out', 'timesheet', 'overtime'],
    Leave: ['annual leave', 'sick leave', 'time off'],
    Roster: ['shift', 'schedule', 'rota'],
    Payroll: ['payslip', 'salary', 'EPF', 'SOCSO'],
    'Staff claims': ['expenses', 'reimbursement'],
    'Compliance & Quality': ['fridge', 'temperature', 'licence'],
    'Waiting-room Display': ['television', 'waiting room', 'display'],
    'Waiting-room Display Settings': [
        'television',
        'waiting room',
        'rooms',
        'posters',
    ],
    'AI Approval Inbox': ['AI', 'assistant', 'suggestions'],
    'All agents': ['AI', 'assistant', 'suggestions'],
    'Ask KPJaya': ['AI', 'assistant', 'suggestions'],
};

/** The hidden words for a page, or none. */
export const extraWordsFor = (title: string): string =>
    (HUB_EXTRA_WORDS[title] ?? []).join(' ');

export const searchWords = (query: string): string[] =>
    query.trim().toLowerCase().split(/\s+/).filter(Boolean);

export const hubLinkMatches = (
    words: string[],
    groupTitle: string,
    link: HubSearchLink,
): boolean => {
    const text =
        `${link.title} ${link.description} ${groupTitle} ${extraWordsFor(link.title)}`.toLowerCase();

    return words.every((word) => text.includes(word));
};
