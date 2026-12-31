// Permission codes in plain words, grouped by the app's own menus (Settings > User access).
const VERBS = new Set(
    'manage view use review update issue print add reverse build finalize retract switch approve perform record complete hold reopen propose create start clock pay submit request report publish read receive export prepare acknowledge adjust place release check enter verify edit lift dispatch cancel void confirm merge search reconcile call set clear override select triage void'.split(
        ' ',
    ),
);
const WORDS: Record<string, string> = {
    hr: 'HR',
    ai: 'AI',
    otc: 'OTC',
    qr: 'QR',
    sql: 'SQL',
    sops: 'SOPs',
    skus: 'SKUs',
    checkin: 'check-in',
    record_otc: 'Record OTC',
    view_readonly: 'View only',
    override_limit: 'Override limit',
    return_to_doctor: 'Return to doctor',
    send_to_dispensary: 'Send to Dispensary',
    acknowledge_partial: 'Acknowledge partial supply',
};
const PHRASE: Record<string, string> = {
    'ai_chat.sql': 'Ask about clinic data (SQL)',
    'ai_chat.history.metadata': 'View AI chat usage',
    'inventory.central_adjust': 'Adjust central store',
    'inventory.warehouse': 'Central store',
    'inventory.receiving': 'Receive stock',
    'inventory.stocktake': 'Stock take',
    'inventory.transfer': 'Transfer stock',
    'inventory.opening_balance': 'Enter opening stock',
    'inventory.opening.verify': 'Verify opening stock',
    'billing.summary': 'View billing summary',
    'panel.claims.clinical_filters': 'Filter claims by diagnosis and treatment',
    'panel.claims.patient_identity.view': 'View patient IC and phone on claims',
    'billing.print.patient_identity': 'Print patient IC on bills',
    'hr.locum_pay.finance': 'Record locum payment',
    'queue.display': 'Open TV display',
    'queue.enter': 'Add to queue',
    'queue.treatment_call': 'Call to treatment room',
    'queue.room.select': 'Choose own room',
    'inventory.stock.all_branches.view': 'View stock at all branches',
    'registration.auto_assign.manage': 'Manage doctor assignment',
    'visits.triage.record': 'Record triage',
    'visits.triage.view': 'View triage',
    'outstanding.request': 'Request pay later',
    'outstanding.approve': 'Approve pay later',
    'outstanding.view': 'View pay later',
    'coverage.approve': 'Approve Panel coverage',
    'coverage.propose': 'Propose Panel coverage',
};
const MODULES: [string, string[]][] = [
    [
        'Front desk',
        [
            'patients',
            'visits',
            'queue',
            'registration',
            'public_checkin_links',
            'public_intakes',
            'attendance_documents',
        ],
    ],
    [
        'Consultation',
        [
            'allergies',
            'clinical_suggestions',
            'consultations',
            'encounters',
            'medical_certificates',
            'problems',
            'referrals',
            'services',
            'treatment_plans',
            'treatment_room',
            'triage',
        ],
    ],
    ['Dispensary', ['dispensary']],
    [
        'Billing and Panel',
        [
            'billing',
            'coverage',
            'finance',
            'invoices',
            'outstanding',
            'panel',
            'panels',
            'payments',
            'payment_methods',
        ],
    ],
    [
        'Inventory',
        [
            'inventory',
            'medicines',
            'catalogue',
            'clinical_services',
            'prices',
            'pricing',
        ],
    ],
    ['HR', ['hr', 'clinician_credentials']],
    ['Reports', ['reports', 'insights', 'sales_targets']],
    [
        'Settings',
        [
            'business_details',
            'compliance',
            'queue_display',
            'branches',
            'staff',
            'access',
            'audit',
            'system_events',
        ],
    ],
    [
        'Website and AI',
        [
            'website',
            'ai_agents',
            'ai_assistant',
            'ai_chat',
            'ai_connector',
            'ai_daily_summary',
            'ai_proposals',
        ],
    ],
];
const SCOPE: Record<string, string> = {
    own: 'Own',
    branch: 'Branch',
    organisation: 'All branches',
};
const say = (w: string) =>
    WORDS[w] ??
    w
        .split('_')
        .map((x) => WORDS[x] ?? x)
        .join(' ');
const cap = (s: string) => s.charAt(0).toUpperCase() + s.slice(1);
const UMBRELLA = new Set([
    'inventory',
    'hr',
    'panel',
    'billing',
    'website',
    'reports',
    'compliance',
]);
export const moduleOf = (code: string) =>
    MODULES.find(([, a]) => a.includes(code.split('.')[0]))?.[0] ?? 'Home';
export const scopeOf = (code: string) => SCOPE[code.split('.').at(-1)!] ?? '';
export const plain = (code: string) => {
    const parts = code.split('.'),
        area = parts[0],
        rest = parts.slice(1, SCOPE[parts.at(-1)!] ? -1 : undefined),
        key = [area, ...rest].join('.');

    if (PHRASE[key]) {
        return PHRASE[key];
    }

    const last = rest.at(-1) ?? '',
        verb = VERBS.has(last) || WORDS[last]?.includes(' ');
    const things = verb ? rest.slice(0, -1) : rest;
    const object = [
        ...(things.length && UMBRELLA.has(area) ? [] : [area]),
        ...things,
    ]
        .map(say)
        .join(' ');

    return cap(verb ? `${say(last)} ${object}` : object);
};
export const MODULE_ORDER = [...MODULES.map(([m]) => m), 'Home'];
