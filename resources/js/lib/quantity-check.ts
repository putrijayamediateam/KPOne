// UI-P0-3 (audit S-02): the on-screen check for a typed quantity. It mirrors the server's rule for Dispensary
// quantities exactly (FormRequest regex `^\d{1,9}(?:\.\d{1,3})?$`, plus the service's own above-zero check), so a
// box never shows a problem the server would accept. An empty box shows nothing; the server asks for it.
const QUANTITY = /^\d{1,9}(?:\.\d{1,3})?$/;

export const QUANTITY_FORMAT_PROBLEM = 'Numbers only, up to 3 decimal places.';

/** Returns '' when the text is fine (or empty), else the message to show. Pass `zero` when 0 is not allowed. */
export const quantityProblem = (text: string, zero: string | null): string => {
    const value = text.trim();

    if (value === '') {
        return '';
    }

    if (!QUANTITY.test(value)) {
        return QUANTITY_FORMAT_PROBLEM;
    }

    return zero !== null && Number(value) === 0 ? zero : '';
};
