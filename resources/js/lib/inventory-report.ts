/** Owner, 21 Dec 2026 (card A): shared formatting for the prototype-style inventory reports. */

/** Whole sen to "RM 1,234.50", with a real minus sign; "—" for no figure. */
export const money = (sen: number | null | undefined): string => {
    if (sen === null || sen === undefined) {
        return '—';
    }

    const abs = Math.abs(sen);
    const ringgit = String(Math.trunc(abs / 100)).replace(
        /\B(?=(\d{3})+(?!\d))/g,
        ',',
    );

    return `${sen < 0 ? '\u2212' : ''}RM\u00a0${ringgit}.${String(abs % 100).padStart(2, '0')}`;
};

/** An average per stock unit, in thousandths of a sen, to "RM 0.1234" (trailing zeros down to two places). */
export const perUnit = (milliSen: number | null | undefined): string =>
    milliSen === null || milliSen === undefined
        ? '—'
        : `RM\u00a0${(milliSen / 100_000).toFixed(4).replace(/(\.\d{2}\d*?)0+$/, '$1')}`;

/** "1,234" for a whole number or an exact decimal string. */
export const count = (value: number | string): string => {
    const [whole, part] = String(value).split('.');
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

    return part && Number(part) !== 0
        ? `${grouped}.${part.replace(/0+$/, '')}`
        : grouped;
};

/** The period query a report keeps when its page, branch or filter changes. */
export const periodQuery = (period: {
    key: string;
    from: string;
    to: string;
}): Record<string, string | undefined> => ({
    period: period.key,
    from: period.key === 'pick' ? period.from : undefined,
    to: period.key === 'pick' ? period.to : undefined,
});

/** "200 tablets", "1 tablet": a whole-word unit reads in the plural for any amount but one; "ml" stays as stored. */
export const qty = (amount: number | string, unit: string): string => {
    const one = Number(amount) === 1;
    const plural =
        one || !/^[a-z]{3,}$/i.test(unit) || /s$/i.test(unit)
            ? unit
            : /(x|ch|sh)$/i.test(unit)
              ? `${unit}es`
              : `${unit}s`;

    return `${count(amount)} ${plural}`;
};
