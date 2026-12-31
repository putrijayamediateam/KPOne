/**
 * Check people on a payroll run (owner, 29 Dec 2026): who needs a look, and why. Missing bank details are counted on
 * their own, because they hold most people and stop nothing.
 */
export type CheckedPerson = {
    errors: string[];
    warnings: string[];
    profileWaiting: boolean;
    bankWaiting: boolean;
    bankMissing: boolean;
    compare: { differenceSen: number; isNew: boolean; why: string } | null;
};
export type PersonState = {
    look: boolean;
    changed: boolean;
    chip: string | null;
    /** `money` shows the difference instead of words. */
    tone: 'red' | 'amber' | 'blue' | 'money' | null;
    why: string;
};

const BANK_WAITING = 'Bank details waiting for confirmation';
const PROFILE_WAITING = 'A pay profile change is waiting for confirmation';
const NO_BANK = 'No confirmed bank details';

export const personState = (p: CheckedPerson): PersonState => {
    const others = p.warnings.filter(
        (w) => ![BANK_WAITING, PROFILE_WAITING, NO_BANK].includes(w),
    );
    // A part can change and net stay the same, so the parts decide, not the difference.
    const changed = !!p.compare && (p.compare.isNew || p.compare.why !== '');
    const pick = (): [string | null, PersonState['tone'], string] => {
        if (p.errors.length) {
            return ['Fix', 'red', p.errors[0]];
        }

        if (p.profileWaiting) {
            return ['Confirm pay', 'amber', 'New pay waits for you'];
        }

        if (p.bankWaiting) {
            return ['Confirm bank', 'amber', 'Bank details wait for you'];
        }

        if (others.length) {
            return ['Check', 'amber', others[0]];
        }

        if (changed) {
            return p.compare?.isNew
                ? ['New', 'blue', p.compare.why]
                : [null, 'money', p.compare?.why ?? ''];
        }

        return [null, null, ''];
    };
    const [chip, tone, why] = pick();

    return { look: tone !== null, changed, chip, tone, why };
};
