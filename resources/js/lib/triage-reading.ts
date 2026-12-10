// Page review 15 (owner, 7 Dec 2026): how a triage reading may be typed. This shapes typing only; the server's own
// limits are unchanged.
export type ReadingShape = { max: number; places: number };

/** Keeps only digits (and one point where the reading has decimals), no longer than the reading can be. */
export const tidyReading = (raw: string, { max, places }: ReadingShape) => {
    const [typedWhole = '', ...afterPoint] = raw
        .replace(places ? /[^\d.]/g : /\D/g, '')
        .split('.');
    let whole = typedWhole;
    let decimals = afterPoint.join('');

    // Typed without the point (375 for 37.5): the digits the reading cannot hold go after the point.
    while (
        places &&
        !afterPoint.length &&
        whole.length > 1 &&
        Number(whole) > max
    ) {
        decimals = whole.slice(-1) + decimals;
        whole = whole.slice(0, -1);
    }

    whole = whole.slice(0, String(max).length);

    return places && (afterPoint.length || decimals)
        ? `${whole}.${decimals.slice(0, places)}`
        : whole;
};

/** Complete when one more digit could not make a sensible value: 120 and 80 for blood pressure, 36.8 for a temperature. */
export const readingComplete = (
    value: string,
    { max, places }: ReadingShape,
) =>
    places
        ? (value.split('.')[1] ?? '').length === places
        : value !== '' && Number(value) * 10 > max;
