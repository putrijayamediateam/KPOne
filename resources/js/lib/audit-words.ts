// Audit event codes in plain words (Settings > Audit logs).
const AREA: Record<string, string> = {
    auth: 'Sign-in',
    staff: 'Staff',
    access: 'User access',
    hr: 'HR',
    billing: 'Billing',
    panel: 'Panel',
    inventory: 'Inventory',
    queue: 'Queue',
    visits: 'Visits',
    patients: 'Patients',
};
const PLAIN: Record<string, string> = {
    'auth.login.succeeded': 'Signed in',
    'auth.login.failed': 'Sign-in failed',
    'auth.logout': 'Signed out',
    'staff.created': 'Staff account created',
    'staff.updated': 'Staff profile updated',
    'staff.activated': 'Staff account activated',
    'staff.deactivated': 'Staff account deactivated',
    'staff.branch_assignment.created': 'Branch assignment added',
    'staff.branch_assignment.updated': 'Branch assignment updated',
    'staff.branch_assignment.primary.promoted': 'Primary branch changed',
    'access.role.attached': 'Role given',
    'access.role.detached': 'Role removed',
    'hr.attendance.clocked_in': 'Clocked in',
    'hr.attendance.clocked_out': 'Clocked out',
    'hr.records.value_shown': 'Staff record number viewed',
    'hr.records.file_opened': 'Staff file opened',
    'hr.records.position_added': 'Position added to staff file',
    'hr.records.period_added': 'Employment period added',
};
const cap = (s: string) => s.charAt(0).toUpperCase() + s.slice(1);
const words = (s: string) =>
    s
        .replaceAll('_', ' ')
        .replaceAll('.', ' ')
        .replace(/\bsops\b/g, 'SOPs')
        .replace(/\bhr\b/g, 'HR');
export const areaOf = (e: string) =>
    AREA[e.split('.')[0]] ?? cap(words(e.split('.')[0]));
export const plainEvent = (e: string) =>
    PLAIN[e] ??
    cap(
        words(
            ['hr', 'billing', 'inventory', 'panel'].includes(e.split('.')[0])
                ? e.split('.').slice(1).join('.')
                : e,
        ),
    );
export const isBad = (e: string) =>
    /(failed|denied|rejected|refused|void|revoked|locked_out)/.test(e);
export const subArea = (e: string) => {
    const p = e.split('.');

    return p[0] === 'hr' && p.length > 2 ? `hr.${p[1]}.` : null;
};
export const subLabel = (prefix: string) =>
    `HR · ${cap(words(prefix.split('.')[1]))}`;
