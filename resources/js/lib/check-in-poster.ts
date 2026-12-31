// The A4 check-in poster (owner pick P2, 29 Dec 2026): the clinic's medicine envelope, filled in by pen. Patients read it, so it is in Malay.
import ari from '../../fonts/poster/arimo-latin-400-normal.woff2?inline';
import ariBold from '../../fonts/poster/arimo-latin-700-normal.woff2?inline';
import pen_ from '../../fonts/poster/reenie-beanie-latin-400-normal.woff2?inline';

const esc = (s: string) =>
    s.replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
const t = (x: number, y: number, css: string, h: string) =>
    `<div style="left:${x}mm;top:${y}mm;${css}">${h}</div>`;
const svg = (h: string, e = '') =>
    `<svg style="left:0;top:0;${e}" width="210mm" height="296mm" viewBox="0 0 210 296">${h}</svg>`;
const ln = (d: string, c: string, w: number) =>
    `<path d="${d}" fill="none" stroke="${c}" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round"/>`;
const grain = (o: number) =>
    `<svg style="left:0;top:0;opacity:${o};mix-blend-mode:multiply" width="210mm" height="296mm"><filter id="gr"><feTurbulence type="fractalNoise" baseFrequency=".85" numOctaves="2" seed="3"/><feColorMatrix type="saturate" values="0"/></filter><rect width="100%" height="100%" filter="url(#gr)"/></svg>`;
const page = (
    b: string,
    body: string,
) => `<!doctype html><html lang="ms"><head><meta charset="utf-8"><title>Poster QR ${esc(b)}</title><style>
@font-face{font-family:Ari;src:url(${ari});font-weight:400}@font-face{font-family:Ari;src:url(${ariBold});font-weight:700}@font-face{font-family:Pen;src:url(${pen_})}
*{box-sizing:border-box;margin:0;padding:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}@page{size:A4;margin:0}main{position:relative;width:210mm;height:296mm;overflow:hidden;margin:auto}main>*{position:absolute}svg{overflow:visible}</style></head><body><main>${body}</main></body></html>`;

export const posterHtml = (b: string, q: string) => {
    const I = '#1b3f94',
        pen = '#16181d';
    const lab = (x: number, y: number, h: string, s = 15) =>
        t(x, y, `font:400 ${s}pt Ari;color:${I};white-space:nowrap`, h);
    const hw = (x: number, y: number, h: string, s = 44, r = -2) =>
        t(
            x,
            y,
            `font:400 ${s}pt/.9 Pen;color:${pen};white-space:nowrap;transform:rotate(${r}deg);transform-origin:0 100%`,
            h,
        );

    return page(
        b,
        `<div style="inset:0;background:#f4f1e8"></div>
${svg(`<g stroke="${I}" fill="none"><rect x="13" y="13" width="184" height="270" stroke-width="1"/><path d="M13 52H197M13 253H197" stroke-width="1"/><path d="M42 76H190M42 96H190" stroke-width=".45" stroke-dasharray=".9 1.300"/><rect x="21" y="106" width="25" height="20" stroke-width=".8"/><rect x="21" y="136" width="7.500" height="7.500" stroke-width=".7"/><rect x="21" y="149" width="7.500" height="7.500" stroke-width=".7"/><rect x="93" y="104" width="97" height="97" stroke-width=".8"/></g>`)}
<div style="left:20mm;top:19mm;display:flex;gap:5mm;align-items:center;color:${I}"><img src="${location.origin}/kp-mark.png" style="width:25mm"><div><div style="font:700 29pt/1.05 Ari;letter-spacing:-.02em">KLINIK PUTRIJAYA</div><div style="font:400 14pt/1.5 Ari">Cawangan ${esc(b)}</div></div></div>
${lab(21, 69.5, 'Nama:')}${lab(21, 89.5, 'Ubat:')}${hw(48, 59, 'Anda la, siapa lagi', 46)}${hw(48, 79.5, 'Daftar guna telefon', 46, -1)}
${hw(28, 98, '1', 104, 3)}${lab(49, 113, 'kali imbas')}${lab(32, 136.5, 'Selepas')}${lab(32, 149.5, 'Sebelum')}${lab(59, 143, 'jumpa doktor')}
${svg(ln('M20.500 151.500c2 1.200 3 3 4 5.500 2-6 5-10 10-14', pen, 1.1))}
<div style="left:97mm;top:108mm;width:89mm"><img src="${q}" style="width:100%;display:block;mix-blend-mode:multiply"></div>
${t(93, 203, `width:97mm;text-align:center;font:400 13pt Ari;color:${I}`, 'Halakan kamera telefon ke kotak ini')}
${lab(21, 169, 'Arahan:')}${hw(21, 178, 'Imbas,', 42, -3)}${hw(21, 192, 'isi borang,', 42, -2)}${hw(21, 206, 'lepas tu duduk.', 42, -2)}${hw(21, 227, 'Nombor giliran keluar di telefon.', 41, -1)}
${t(13, 259, `width:184mm;text-align:center;font:700 17pt/1.3 Ari;color:${I}`, 'TIADA TELEFON? DAFTAR DI KAUNTER SEPERTI BIASA.')}${grain(0.16)}`,
    );
};
