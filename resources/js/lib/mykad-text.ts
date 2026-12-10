// Reads the front of a MyKad or MyKid from the text the phone's OCR returns. Nothing here leaves the phone;
// the patient checks every filled field before sending.
export type MyKadReading = {
    identifierValue: string | null;
    fullName: string | null;
    citizen: boolean;
    addressLine1: string | null;
    addressLine2: string | null;
    postcode: string | null;
    city: string | null;
    state: string | null;
};

const STATES = [
    'JOHOR',
    'KEDAH',
    'KELANTAN',
    'MELAKA',
    'NEGERI SEMBILAN',
    'PAHANG',
    'PERAK',
    'PERLIS',
    'PULAU PINANG',
    'SABAH',
    'SARAWAK',
    'SELANGOR',
    'TERENGGANU',
    'W.P. KUALA LUMPUR',
    'W.P. LABUAN',
    'W.P. PUTRAJAYA',
    'KUALA LUMPUR',
    'LABUAN',
    'PUTRAJAYA',
];
const HEADER = /KAD PENGENALAN|IDENTITY CARD|MYKAD|MYKID|^MALAYSIA$/;
const FOOTER = /^(WARGANEGARA|ISLAM|LELAKI|PEREMPUAN|PENDUDUK TETAP)\b/;
const ADDRESS_WORD =
    /\b(NO|LOT|JALAN|JLN|KG|KPG|KAMPUNG|KAMPONG|TAMAN|TMN|LORONG|LRG|BLOK|BLK|PERSIARAN|PSN|LEBUH|LENGKOK|PANGSAPURI|APARTMENT|APT|KONDOMINIUM|FLAT|PPR|RUMAH|FELDA|BANDAR|BDR|SEKSYEN|SEK|PERUMAHAN|DESA|PUSAT|SS|USJ|BATU)\b/;
// Letters the reader often sees as digits inside a name.
const DIGIT_AS_LETTER: Record<string, string> = {
    '0': 'O',
    '1': 'I',
    '2': 'Z',
    '5': 'S',
    '6': 'G',
    '8': 'B',
};

export type OcrLine = {
    words: { text: string; confidence: number }[];
    bbox: { x0: number; y0: number; x1: number; y1: number };
};

const POSTCODE = /^(\d{5})\s+(.+)$/;
// Letters and marks the reader often sees in place of the IC number's digits and dashes.
const LETTER_AS_DIGIT: Record<string, string> = {
    O: '0',
    D: '0',
    Q: '0',
    U: '0',
    I: '1',
    L: '1',
    '|': '1',
    '!': '1',
    Z: '2',
    A: '4',
    S: '5',
    G: '6',
    T: '7',
    B: '8',
    '–': '-',
    '—': '-',
    _: '-',
    '~': '-',
    '=': '-',
    '.': '-',
};

// Words that hold a digit are read as digits, and the spaces between them are dropped ("00 12" is "0012").
function digitsIn(line: string): string {
    return line
        .toUpperCase()
        .split(' ')
        .filter((word) => /\d/.test(word))
        .map((word) =>
            [...word].map((mark) => LETTER_AS_DIGIT[mark] ?? mark).join(''),
        )
        .join('');
}

function hasIcStart(line: string): boolean {
    return /\d{6}-*\d{2}/.test(digitsIn(line));
}

export function icIn(line: string): string | null {
    const ic = digitsIn(line).match(/(\d{6})-*(\d{2})-*(\d{4})/);

    return ic ? `${ic[1]}-${ic[2]}-${ic[3]}` : null;
}

type Box = { x0: number; y0: number; x1: number; y1: number };
type Row = Box & { text: string };

// Rows in the order they sit on the card, top to bottom. Pieces on one row that sit close together join up
// (the reader can split "47100" from "PUCHONG"); unsure words are dropped, but never a word with a digit, so the
// IC number survives a low score.
function cardRows(lines: OcrLine[]): Row[] {
    const middle = (box: Box) => (box.y0 + box.y1) / 2;
    const rows: (Box & {
        top: number;
        bottom: number;
        pieces: { x0: number; text: string }[];
    })[] = [];
    const pieces = lines
        .map((line) => ({
            ...line.bbox,
            text: line.words
                .filter((word) => word.confidence >= 30 || /\d/.test(word.text))
                .map((word) => word.text)
                .join(' '),
        }))
        .filter((piece) => piece.text !== '')
        .sort((a, b) => middle(a) - middle(b));

    for (const piece of pieces) {
        // Only pieces of about the same height join: a tall pattern shape beside the name is not part of it.
        const row = rows.find((candidate) => {
            const heights = [piece.y1 - piece.y0, candidate.y1 - candidate.y0];
            const height = Math.min(...heights);

            return (
                Math.max(...heights) <= height * 1.5 &&
                Math.abs(middle(candidate) - middle(piece)) < height / 2 &&
                Math.max(piece.x0 - candidate.x1, candidate.x0 - piece.x1) <
                    2 * height
            );
        });

        if (row) {
            row.pieces.push({ x0: piece.x0, text: piece.text });
            row.x0 = Math.min(row.x0, piece.x0);
            row.x1 = Math.max(row.x1, piece.x1);
            row.top = Math.min(row.top, piece.y0);
            row.bottom = Math.max(row.bottom, piece.y1);
        } else {
            rows.push({
                ...piece,
                top: piece.y0,
                bottom: piece.y1,
                pieces: [{ x0: piece.x0, text: piece.text }],
            });
        }
    }

    return rows.map((row) => ({
        x0: row.x0,
        x1: row.x1,
        y0: row.top,
        y1: row.bottom,
        text: row.pieces
            .sort((a, b) => a.x0 - b.x0)
            .map((part) => part.text)
            .join(' '),
    }));
}

// Once the IC number is found only rows lined up under it are kept: the name and address start at the same left
// edge, while the background pattern, the photo and WARGANEGARA, ISLAM and LELAKI on the right do not.
export function linesTopToBottom(lines: OcrLine[], imageWidth: number): string {
    const rows = cardRows(lines);
    const anchor = rows.find((row) => hasIcStart(row.text));

    return rows
        .filter(
            (row) =>
                !anchor ||
                Math.abs(row.x0 - anchor.x0) <= imageWidth * 0.04 ||
                /WARGANEGARA/i.test(row.text),
        )
        .map((row) => row.text)
        .join('\n');
}

// Where to look again, zoomed in and for digits only, when the full IC number was not read: around the row where
// it starts, or else everything above and left of the name's end, where the IC number is printed.
export function icLookArea(
    lines: OcrLine[],
    imageWidth: number,
    imageHeight: number,
): Box | null {
    const rows = cardRows(lines);
    const start = rows.find((row) => hasIcStart(row.text));

    if (start) {
        const height = start.y1 - start.y0;

        return {
            x0: Math.max(0, start.x0 - height),
            y0: Math.max(0, start.y0 - height / 2),
            x1: Math.min(imageWidth, start.x1 + (start.x1 - start.x0) * 0.4),
            y1: Math.min(imageHeight, start.y1 + height / 2),
        };
    }

    const name = rows.find(
        (row) =>
            nameIn(row.text.toUpperCase(), true) !== null &&
            row.y0 > imageHeight * 0.3,
    );

    return name ? { x0: 0, y0: 0, x1: name.x1, y1: name.y0 } : null;
}

// The name is in capitals with no digit pairs; stray symbols and single letters at the ends are OCR noise. A first
// name line needs two words of three letters or more, so a pattern fragment such as "NAL JY" is not a name.
function nameIn(line: string, first: boolean): string | null {
    if (/\d{2}/.test(line) || ADDRESS_WORD.test(line) || FOOTER.test(line)) {
        return null;
    }

    const name = line
        .replace(/[012568]/g, (digit) => DIGIT_AS_LETTER[digit] ?? digit)
        .replace(/[^A-Z @'./-]+/g, ' ')
        .replace(/\s+/g, ' ')
        .trim()
        .replace(/^(?:\S\s)+/, '')
        .replace(/(?:\s\S)+$/, '');
    const long = name.match(/[A-Z]{3,}/g)?.length ?? 0;

    return (first ? long >= 2 : long >= 1 || /[A-Z]{2} [A-Z]{2}/.test(name))
        ? name
        : null;
}

export function readMyKadText(text: string): MyKadReading {
    // A MyKad prints in capitals; mostly lower-case lines are noise from the chip, the photo or the hologram.
    const lines = text
        .split(/\r?\n/)
        .map((line) => line.replace(/\s+/g, ' ').trim())
        .filter(
            (line) =>
                line.length > 0 &&
                (line.match(/[a-z]/g)?.length ?? 0) <=
                    (line.match(/[A-Z]/g)?.length ?? 0) / 2,
        )
        .map((line) => line.toUpperCase())
        .filter((line) => /[A-Z]{3,}|[A-Z]{2} [A-Z]{2}|\d{2}/.test(line));
    const reading: MyKadReading = {
        identifierValue: null,
        fullName: null,
        citizen: lines.some((line) => /\bWARGANEGARA\b/.test(line)),
        addressLine1: null,
        addressLine2: null,
        postcode: null,
        city: null,
        state: null,
    };
    // The IC number line anchors the rest; when glare hides its last digits the name and address are still read.
    const icAt = lines.findIndex(hasIcStart);

    if (icAt === -1) {
        return reading;
    }

    reading.identifierValue = icIn(lines[icAt]);

    const rest = lines
        .slice(icAt + 1)
        .filter((line) => !HEADER.test(line) && !FOOTER.test(line));
    const names: string[] = [];
    let at = 0;

    // On the card the chip and the photo sit between the IC number and the name, so skip noise until the name.
    while (
        at < rest.length &&
        nameIn(rest[at], true) === null &&
        !ADDRESS_WORD.test(rest[at]) &&
        !POSTCODE.test(rest[at])
    ) {
        at++;
    }

    while (
        at < rest.length &&
        names.length < 3 &&
        nameIn(rest[at], names.length === 0) !== null
    ) {
        names.push(nameIn(rest[at], names.length === 0)!);
        at++;
    }

    // Every MyKad prints at least one address line above the postcode, so a "name" line right above it is address.
    if (names.length > 0 && POSTCODE.test(rest[at] ?? '')) {
        names.pop();
        at--;
    }

    if (names.length > 0) {
        reading.fullName = names.join(' ');
    }

    const address: string[] = [];

    for (; at < rest.length; at++) {
        const postcode = rest[at].match(POSTCODE);

        if (postcode) {
            reading.postcode = postcode[1];
            reading.city = postcode[2].slice(0, 100);
            const next = rest[at + 1] ?? '';
            reading.state =
                STATES.find((state) => next.includes(state)) ?? null;
            break;
        }

        if (rest[at].length >= 3) {
            address.push(rest[at]);
        }
    }

    // Without a postcode line the lines are not trusted as an address.
    if (reading.postcode !== null && address.length > 0) {
        reading.addressLine1 = address[0].slice(0, 255);
        reading.addressLine2 =
            address.length > 1
                ? address.slice(1).join(', ').slice(0, 255)
                : null;
    }

    return reading;
}
