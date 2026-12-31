/** Shared looks of the rebuilt HR pages (owner, 28 Dec 2026, from the HR prototype): cards, plain tables and chips. */
export const HR_CARD =
    'rounded-[18px] bg-card shadow-card dark:ring-1 dark:ring-white/5';
/** For OperationalTable inside a card: no box of its own. */
export const HR_TABLE =
    '!rounded-none !border-0 !bg-transparent !shadow-none [&_thead]:!bg-transparent';

const CHIP =
    'inline-flex w-fit items-center rounded-full px-2.5 py-0.5 text-[12.5px] font-semibold whitespace-nowrap ';
export const HR_CHIP = {
    grey: `${CHIP}bg-muted text-foreground/80`,
    blue: `${CHIP}bg-info-wash text-info`,
    green: `${CHIP}bg-success-wash text-success`,
    amber: `${CHIP}bg-warning-wash text-warning`,
    red: `${CHIP}bg-destructive/10 text-destructive`,
    purple: `${CHIP}bg-[#efe6ff] text-[#5b2bb5] dark:bg-[#5b2bb5]/30 dark:text-[#d9c8ff]`,
} as const;
export type HrTone = keyof typeof HR_CHIP;

/** The chosen one of a black/grey pair, such as Week and Month. */
export const hrSwitch = (on: boolean) =>
    `min-h-11 rounded-full border-0 px-4 text-[13.5px] font-semibold lg:min-h-9 ${
        on
            ? 'bg-foreground text-background hover:bg-foreground hover:text-background dark:hover:bg-foreground'
            : 'bg-muted text-muted-foreground hover:text-foreground'
    }`;

const MONTHS = 'Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec'.split(' ');
/** "2026-12-28" as "28 Dec 2026". */
export const hrDate = (iso: string) => {
    const [y, m, d] = iso.split('-').map(Number);

    return y && m && d ? `${d} ${MONTHS[m - 1]} ${y}` : '';
};
/** "8:00 AM" as "8am", "2:30 PM" as "2:30pm". */
export const tightTime = (label: string) =>
    label.replace(':00', '').replace(' ', '').toLowerCase();

/** "08:00" and "16:30" as "8am to 4:30pm"; empty until both are filled in. */
export const timeSpan = (start: string, end: string) => {
    const one = (t: string) => {
        const [h, m] = t.split(':').map(Number);

        return `${h % 12 || 12}${m ? `:${String(m).padStart(2, '0')}` : ''}${h < 12 ? 'am' : 'pm'}`;
    };

    return start && end ? `${one(start)} to ${one(end)}` : '';
};
/** The parts that are filled in, with a dot between them. */
export const dots = (...parts: (string | null | undefined | false)[]) =>
    parts.filter(Boolean).join(' · ');

/** The chip for the status tones the pages already work out. */
export const toneChip = (
    tone: 'accent' | 'success' | 'warning' | 'neutral',
): string =>
    ({
        accent: HR_CHIP.blue,
        success: HR_CHIP.green,
        warning: HR_CHIP.amber,
        neutral: HR_CHIP.grey,
    })[tone];
/** The dark blue card with the main figure, and the tiles on it. */
export const HR_HERO =
    'flex flex-wrap items-center gap-x-6 gap-y-4 rounded-[24px] bg-[linear-gradient(135deg,#072a66,#0b4fb8_60%,#1b72ec)] px-5 py-5 text-white sm:px-6';
export const HR_HERO_TILE =
    'flex w-full items-baseline justify-between gap-3 rounded-[16px] bg-white/12 px-4 py-2.5 sm:block sm:w-auto sm:flex-1';
/** The heading of a card. */
export const HR_H2 = 'text-[17px] font-semibold tracking-[-0.01em]';

// ---- The roster week (owner pick A1 "premium", 28 Dec 2026) ----
export const SOFT_BUTTON =
    'border-border/80 bg-card shadow-[0_1px_2px_rgb(16_24_40/0.05)] hover:bg-muted';
const BLOCK =
    'flex min-h-9 w-full items-center justify-center gap-1.5 rounded-[11px] px-1 text-[12px] font-semibold ring-1 ring-inset transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none xl:text-[13px] ';
// Light blue for the day, dark blue for the evening or night (owner, 28 Dec 2026).
export const SHIFT_DAY =
    'bg-[#e6f0ff] text-[#0b4ea2] ring-transparent dark:bg-[#0a84ff]/22 dark:text-[#b5d6ff]';
export const SHIFT_NIGHT =
    'bg-[#153e7e] text-white ring-transparent dark:bg-[#2f66bd]';
export const shiftLook = (session: string) =>
    BLOCK +
    (session === 'on_call'
        ? 'bg-card text-foreground/80 ring-foreground/20'
        : ['evening', 'night'].includes(session)
          ? SHIFT_NIGHT
          : SHIFT_DAY);
export const SHIFT_LEAVE = `${BLOCK}bg-[repeating-linear-gradient(135deg,transparent_0_5px,rgb(120_120_128/0.09)_5px_10px)] bg-muted/40 !font-medium text-muted-foreground ring-foreground/[0.04]`;
/** A missing person on a day; pressing it finds cover. */
export const SHIFT_NEED =
    'inline-flex cursor-pointer items-center gap-0.5 rounded-full bg-warning-wash px-2 py-0.5 text-[12px] font-semibold text-warning hover:brightness-95 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

/** The initials in a person's grey circle, without the "Dr.". */
export const initials = (name: string) => {
    const words = name.replace(/^Dr\.?\s+/i, '').split(/\s+/);

    return `${words[0]?.[0] ?? ''}${words.length > 1 ? words[words.length - 1][0] : ''}`.toUpperCase();
};
const TEAMS = [
    {
        name: 'Doctors',
        usual: 'Resident Doctor',
        has: /doctor|locum/i,
    },
    {
        name: 'Clinic Assistants',
        usual: 'CA',
        has: /^CA\b/,
    },
    {
        name: 'Medical Assistants',
        usual: 'Medical Assistant',
        has: /^Medical Assistant/,
    },
    { name: 'Other staff', usual: '', has: /./ },
];
/** Rows under their team heading, on the roster and the leave calendar; empty teams are left out. */
export const hrTeams = <T extends { role: string }>(rows: T[]) =>
    TEAMS.map((team) => ({
        ...team,
        rows: rows.filter(
            (row) => TEAMS.find((t) => t.has.test(row.role || '-')) === team,
        ),
    })).filter((team) => team.rows.length > 0);

const ROLE_GROUPS: Record<string, string[]> = {
    Clinic: ['resident_doctor', 'ca', 'ca_supervisor', 'medical_assistant'],
    'Finance and Panel': [
        'finance_officer',
        'account_assistant',
        'panel_officer',
    ],
    Management: ['director', 'administrator', 'branch_manager', 'hr_manager'],
};
/** Roles as rows of the staff list (StaffPicker), under their group; a role added later goes under Other roles. */
export const roleRows = (roles: { value: string; label: string }[]) =>
    roles.map((r) => ({
        id: r.value,
        name: r.label,
        branch:
            Object.keys(ROLE_GROUPS).find((g) =>
                ROLE_GROUPS[g].includes(r.value),
            ) ?? 'Other roles',
        position: null,
    }));

// ---- HR Policies (owner, 28 Dec 2026) ----
/** The one button of a table row, as on Money setup (owner, 28 Dec 2026); anything else is a link in its pop-up. */
export const HR_ROW = 'h-11 rounded-full px-4 text-[13px] font-semibold sm:h-8';
/** A quiet word link inside a pop-up: saved versions (blue), archive or retire (red). */
const LINK =
    'inline-flex min-h-11 cursor-pointer items-center text-[13px] font-semibold hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50 sm:min-h-7 ';
export const HR_LINK = {
    blue: `${LINK}text-primary`,
    red: `${LINK}text-destructive`,
} as const;
/** A grey line under a table or tiles. */
export const HR_NOTE =
    'rounded-[10px] bg-muted/60 px-3.5 py-2 text-[12.5px] text-foreground/80';
