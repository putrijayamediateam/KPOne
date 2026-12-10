// Side panels (owner, 9 Dec 2026, playbook "Side panels"): the HR Open shifts "Post an open shift" panel is the model. A
// blue band at the top shows what will be saved, fields sit in soft rounded groups, and Cancel and the main action stay
// at the bottom.
export const panelContent = 'w-full gap-0 overflow-y-auto sm:max-w-lg';
export const panelForm = 'flex flex-1 flex-col gap-3 px-4 pb-4';
export const panelBand =
    'flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
// An out-of-range fridge reading: the band turns amber so the person sees it before saving.
export const panelBandWarn =
    'flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#c76a00_0%,#a85800_55%,#8a4700_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#8a4b00_0%,#6e3c00_55%,#522d00_100%)]';
export const panelGroup =
    'flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3';
export const panelLabel = 'text-sm leading-none font-medium select-none';
export const panelFoot =
    'sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3';
