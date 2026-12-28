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
/** The heading of a card. */
export const HR_H2 = 'text-[17px] font-semibold tracking-[-0.01em]';
