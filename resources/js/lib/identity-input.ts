/**
 * UI-P1-6 (audit R-03): typing help for an IC or passport box. An IC gets the number keypad, room for the two
 * dashes and an example; the server accepts an IC with or without dashes (PatientIdentityService).
 */
export const identityAttrs = (type: string | null | undefined) =>
    type === 'nric'
        ? ({
              inputmode: 'numeric',
              maxlength: 14,
              placeholder: '900101-14-5678',
          } as const)
        : ({
              inputmode: 'text',
              maxlength: 32,
              autocapitalize: 'characters',
              placeholder: 'Passport number',
          } as const);

/** "900101145678" becomes "900101-14-5678"; anything that is not 12 digits stays as typed. */
export const dashNric = (value: string): string => {
    const digits = value.replace(/[\s-]/g, '');

    return /^\d{12}$/.test(digits)
        ? `${digits.slice(0, 6)}-${digits.slice(6, 8)}-${digits.slice(8)}`
        : value;
};
