import type { PatientBoardRow } from '@/types';

// Rebuilt 21 Dec 2026 (owner: "same as the prototype, font to button"): the prototype's chip colours, each with a dark
// variant (DARK-2). Unknown words fall back to the Completed grey.
export const STATUS_CHIP: Record<string, string> = {
    Triage: 'bg-[#fff1e0] text-[#8a4a00] dark:bg-amber-500/15 dark:text-amber-300',
    Waiting:
        'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-blue-500/15 dark:text-blue-300',
    Registered:
        'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-blue-500/15 dark:text-blue-300',
    'Serving Now':
        'bg-[#e3f4e8] text-[#1d6b34] dark:bg-green-500/15 dark:text-green-300',
    'Treatment room':
        'bg-[#dff4f4] text-[#0f5f61] dark:bg-teal-500/15 dark:text-teal-300',
    Dispensing:
        'bg-[#efe8fb] text-[#4b2a8a] dark:bg-violet-500/15 dark:text-violet-300',
    Pending:
        'bg-[#efe8fb] text-[#4b2a8a] dark:bg-violet-500/15 dark:text-violet-300',
    "Waiting for doctor's check":
        'bg-[#efe8fb] text-[#4b2a8a] dark:bg-violet-500/15 dark:text-violet-300',
    'Awaiting billing':
        'bg-[#fff4dc] text-[#7a4f00] dark:bg-amber-500/15 dark:text-amber-300',
    'On Hold':
        'bg-[#fff4dc] text-[#7a4f00] dark:bg-amber-500/15 dark:text-amber-300',
    Completed:
        'bg-[#ececf0] text-[#48484a] dark:bg-white/10 dark:text-zinc-300',
};
export const statusChip = (row: PatientBoardRow) =>
    STATUS_CHIP[row.statusLabel] ??
    'bg-[#ececf0] text-[#6e6e73] dark:bg-white/10 dark:text-zinc-400';
