/** The Stock list look (owner, 18 and 28 Dec 2026), shared by the Inventory pages that show one white card with a table. */
export const tile = 'rounded-[18px] bg-card px-4 py-3.5 shadow-card';
export const card =
    'min-w-0 rounded-[18px] bg-card px-3 pt-3.5 pb-2.5 shadow-card dark:ring-1 dark:ring-white/5';
export const searchBox =
    'h-11 w-full rounded-[10px] !border-[1px] border-0 border-black/15 bg-card pr-3 pl-9 text-[13px] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:h-10 dark:border-white/15';
export const rowButton =
    'inline-flex min-h-11 items-center rounded-full border border-primary/35 bg-card px-3 text-xs font-semibold whitespace-nowrap text-primary hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50 lg:min-h-8';
export const row =
    'border-t border-border align-middle max-lg:flex max-lg:flex-wrap max-lg:items-center max-lg:gap-x-3 max-lg:gap-y-1 max-lg:py-3 lg:[&>td]:px-2 lg:[&>td]:py-2.5';
export const rowClick =
    'cursor-pointer hover:bg-black/[0.035] dark:hover:bg-white/5';
export const field =
    'h-11 w-full min-w-0 rounded-[10px] !border-[1px] border-0 border-[#8a8a93] bg-card px-2.5 text-[13px] text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:h-10 dark:border-white/25';
export const fieldLabel =
    'flex min-w-0 flex-col gap-1 text-xs text-muted-foreground';
export const dialog =
    'grid max-h-[92dvh] gap-3.5 overflow-y-auto rounded-[22px] p-5 sm:max-w-[520px]';
export const choice =
    'inline-flex min-h-11 items-center rounded-full border px-3.5 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
export const choiceOn =
    'border-primary bg-primary/10 font-semibold text-primary';
export const choiceOff = 'border-border bg-card hover:bg-muted';

const chipBase =
    'inline-block rounded-full px-[9px] py-0.5 text-xs font-semibold whitespace-nowrap ';
export const chip = {
    red: `${chipBase}bg-[#c7141f]/10 text-[#c7141f] dark:text-red-300`,
    amber: `${chipBase}bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-200`,
    green: `${chipBase}bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-200`,
    blue: `${chipBase}bg-primary/10 text-primary`,
    grey: `${chipBase}bg-muted text-muted-foreground`,
};
export const figure = {
    plain: '',
    red: 'text-[#c7141f] dark:text-red-400',
    amber: 'text-[#8a5a00] dark:text-amber-300',
    green: 'text-[#1d7a3a] dark:text-emerald-400',
};
