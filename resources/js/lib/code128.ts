/**
 * Inventory build, slice 5 (owner, 18 Dec 2026: "guna la jenis barcode sesuai kita"): Code 128, code set B, for SKU
 * labels. SKU codes hold letters, so EAN-13 (digits only) cannot carry them. Returns the bar and space widths in modules,
 * starting with a bar; a scanner reads it with a quiet zone of 10 modules each side.
 */
const PATTERNS =
    '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112'.split(
        ' ',
    );

const START_B = 104;
const STOP = 106;

/** True when every character is printable ASCII, which code set B carries. */
export const code128Encodable = (text: string): boolean =>
    text.length > 0 && /^[\x20-\x7e]+$/.test(text);

/** The module widths (bar, space, bar, ...) of `text`, with start, check symbol and stop. */
export function code128Widths(text: string): number[] {
    if (!code128Encodable(text)) {
        throw new Error('Code 128 B carries printable ASCII only.');
    }

    const values = [
        START_B,
        ...[...text].map((character) => character.charCodeAt(0) - 32),
    ];
    const check =
        values.reduce((sum, value, index) => sum + value * (index || 1), 0) %
        103;

    return [...values, check, STOP]
        .map((value) => PATTERNS[value])
        .join('')
        .split('')
        .map(Number);
}

/** The bars as SVG rectangles in module units, after a 10-module quiet zone; `width` includes both quiet zones. */
export function code128Bars(text: string): {
    bars: Array<{ x: number; w: number }>;
    width: number;
} {
    let x = 10;
    const bars: Array<{ x: number; w: number }> = [];
    code128Widths(text).forEach((w, index) => {
        if (index % 2 === 0) {
            bars.push({ x, w });
        }

        x += w;
    });

    return { bars, width: x + 10 };
}
