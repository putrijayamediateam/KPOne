import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

// Page review (owner, 7 Dec 2026): the patient QR form and status page in the light brand look (option C), with the page 10 fixes.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const form = read('resources/js/pages/PublicCheckIn/Show.vue');
const status = read('resources/js/pages/PublicCheckIn/Status.vue');
const css = read('resources/css/app.css');
const lib = { exports: {} };
runInNewContext(
    ts.transpileModule(read('resources/js/lib/public-intake-form.ts'), {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    }).outputText,
    { exports: lib.exports, module: lib, Date },
);

test('both patient pages wear the light brand theme (option C), also on <html> so the date picker matches', () => {
    assert.match(css, /\.kp-patient \{[\s\S]*?--background: #f8f4f2;/);
    // No navy and no pattern; a pink band behind the header and cards with a clear shadow.
    assert.doesNotMatch(css, /kp-midnight|#0e1626|kp-plus-pattern/);
    assert.match(css, /html\.kp-patient body \{[\s\S]*?var\(--primary\)/);
    assert.match(css, /--shadow-card:\s*0 1px 2px/);

    for (const page of [form, status]) {
        assert.match(page, /<main\s+class="kp-patient /);
        assert.match(
            page,
            /document\.documentElement\.classList\.add\('kp-patient'\)/,
        );
        assert.match(
            page,
            /document\.documentElement\.classList\.remove\('kp-patient'\)/,
        );
    }
});

test('the status page is the patient home: ticket, steps and big tiles, from data it already has', () => {
    assert.match(status, /Hai, \{\{ status\.firstName \}\}/);
    assert.match(status, /Nombor giliran anda/);
    assert.match(
        status,
        /<p class="text-base font-bold">Klinik Putrijaya<\/p>/,
    );
    assert.doesNotMatch(status, /KPOne · Klinik Putrijaya|Nombor queue/);
    assert.equal(status.match(/class="kp-tile/g)?.length, 3);
    assert.match(status, /Arah ke klinik/);
    assert.match(status, /currentBranch\?\.mapUrl/);
});

test('sex starts unchosen and must be picked; the review shows the birth date as dd/mm/yyyy', () => {
    assert.match(form, /sex: '',/);
    assert.match(form, /<option value="" disabled>Pilih<\/option>/);
    const base = {
        submission_type: 'patient',
        full_name: 'Synthetic Patient',
        date_of_birth: '1990-01-01',
        mobile_phone: '+60123456789',
        identifier_type: 'nric',
        identifier_value: 'SYN-1',
        identifier_issuing_country_code: 'MY',
        visit_kind: 'otc',
        visit_purpose: '',
        chief_complaint: '',
        complaint_duration: '',
    };
    const options = {
        minorAge: 18,
        today: new Date(Date.UTC(2026, 11, 7)),
        collectContactDetails: false,
    };
    const check = lib.exports.validateIntakeStep;
    assert.deepEqual(
        [...check(2, { ...base, sex: '' }, options).sex],
        ['Sila pilih jantina.'],
    );
    assert.equal(check(2, { ...base, sex: 'unknown' }, options).sex, undefined);
    const rows = lib.exports.reviewRows({ ...base, sex: 'female' }, [], false);
    assert.equal(
        rows.find((row) => row.label === 'Tarikh lahir').value,
        '01/01/1990',
    );
});

test('the page 10 fixes: plain header, Malay words, tap options, folded extras, sticky buttons and a dead-QR card', () => {
    assert.doesNotMatch(form, /KPOne · Klinik Putrijaya|Building2/);
    assert.match(form, /Cawangan \{\{ branch\.name \}\}/);
    assert.doesNotMatch(form, /Nombor queue|queue dicipta|>\s*Passport\s*</);
    assert.match(form, /Masa\s+berbaki/);
    assert.match(form, /Kewarganegaraan/);
    assert.equal(form.match(/class="kp-step-actions"/g)?.length, 5);
    assert.match(form, /v-for="purpose in purposeOptions"/);
    assert.match(form, /@click="form\.complaint_duration = since"/);
    assert.match(form, /value="self_pay"\s+class="sr-only"/);
    assert.match(form, /v-if="contactOpen"/);
    assert.match(form, /Tambah\s+e-mel dan alamat \(pilihan\)/);
    assert.match(form, /v-if="linkInactive"/);
    assert.match(form, /Kod QR ini sudah tidak aktif/);
    assert.match(
        read('resources/js/lib/public-intake-form.ts'),
        /scan: 'Imbasan',[\s\S]*medical_checkup: 'Pemeriksaan kesihatan'/,
    );
});

test('layout B: name, IC and phone come first, and the IC fills the birth date and gender', () => {
    const details = form
        .split('<section v-if="step === 2"')[1]
        .split('<section v-if="step === 3"')[0];
    const at = (text) => details.indexOf(text);
    assert.ok(at('id="full-name"') < at('v-model="form.identifier_value"'));
    assert.ok(at('v-model="form.identifier_value"') < at('id="phone"'));
    assert.ok(at('id="phone"') < at('id="dob"'));
    assert.match(
        form,
        /import \{ nricDetails \} from '@\/lib\/patient-registration'/,
    );
    // A value the patient chose is never overwritten.
    assert.match(form, /form\.sex === '' \|\| form\.sex === previous\?\.sex/);
    assert.match(details, /Diisi\s+daripada nombor IC\. Sila semak\./);
    assert.match(details, /class="kp-seg"/);
    assert.match(
        css,
        /\.kp-fl-wrap:has\(> input:placeholder-shown:not\(:focus\)\)/,
    );
});

test('scan or type the IC: the photo is read on the phone, from KPOne-served files, and fills only the fields', () => {
    const reader = { exports: {} };
    runInNewContext(
        ts.transpileModule(read('resources/js/lib/mykad-text.ts'), {
            compilerOptions: {
                module: ts.ModuleKind.CommonJS,
                target: ts.ScriptTarget.ES2022,
            },
        }).outputText,
        { exports: reader.exports, module: reader },
    );
    const card = [
        'KAD PENGENALAN',
        'MALAYSIA',
        'IDENTITY CARD',
        '900101 - 14 - 5678',
        'SITI SINTETIK',
        'BINTI UJIAN',
        'NO 12 JALAN UJIAN 3',
        'TAMAN CONTOH',
        '47100 PUCHONG',
        'SELANGOR',
        'WARGANEGARA',
        'PEREMPUAN',
    ].join('\n');
    assert.deepEqual(
        { ...reader.exports.readMyKadText(card) },
        {
            identifierValue: '900101-14-5678',
            fullName: 'SITI SINTETIK BINTI UJIAN',
            citizen: true,
            addressLine1: 'NO 12 JALAN UJIAN 3',
            addressLine2: 'TAMAN CONTOH',
            postcode: '47100',
            city: 'PUCHONG',
            state: 'SELANGOR',
        },
    );
    // No IC number read: nothing is filled. No postcode line: the address is not trusted.
    assert.equal(
        reader.exports.readMyKadText('blurry\nphoto').identifierValue,
        null,
    );
    assert.equal(
        reader.exports.readMyKadText('900101145678\nALI BIN UJIAN\nJALAN UJIAN')
            .addressLine1,
        null,
    );
    // A real phone photo: noise from the chip and photo between the IC number and the name, a stray mark
    // after the name, and a header line misread in mixed case.
    const noisy = reader.exports.readMyKadText(
        [
            'KAD PENGENALAN MALAYSIA',
            'MyKad iDENtity',
            '900101-14-5678',
            '| =',
            'ee Sa ae',
            '4 ;',
            'AHMAD SINTETIK BIN |',
            'UJIAN ~ i',
            '12 JALAN UJIAN 3',
            '47100 PUCHONG',
            'SELANGOR',
        ].join('\n'),
    );
    assert.equal(noisy.fullName, 'AHMAD SINTETIK BIN UJIAN');
    assert.equal(noisy.addressLine1, '12 JALAN UJIAN 3');
    // A one-letter misread in lower case does not lose the name line.
    assert.equal(
        reader.exports.readMyKadText('900101-14-5678\nABDULlAH SINTETIK')
            .fullName,
        'ABDULLAH SINTETIK',
    );

    // Owner's try, 7 Dec 2026: an address line went into the name. A digit misread in the name no longer drops
    // it, and a plain address line right above the postcode is never taken as the name.
    const misread = reader.exports.readMyKadText(
        [
            '900101-14-5678',
            'S1TI SINTETIK BINTI UJ1AN',
            'PUCHONG PERDANA',
            '47100 PUCHONG',
            'SELANGOR',
        ].join('\n'),
    );
    assert.equal(misread.fullName, 'SITI SINTETIK BINTI UJIAN');
    assert.equal(misread.addressLine1, 'PUCHONG PERDANA');
    assert.equal(
        reader.exports.readMyKadText(
            '900101-14-5678\nPUCHONG PERDANA\n47100 PUCHONG',
        ).fullName,
        null,
    );
    // Lines are read top to bottom as they sit on the card, and unsure words (photo noise) are dropped.
    const line = (x0, y, ...words) => ({
        bbox: { x0, y0: y, x1: x0 + 300, y1: y + 40 },
        words: words.map(([text, confidence]) => ({ text, confidence })),
    });
    assert.equal(
        reader.exports.linesTopToBottom(
            [
                line(120, 300, ['SITI', 90], ['SINTETIK', 88], ['@#', 12]),
                line(120, 100, ['900101-14-5678', 95]),
            ],
            2400,
        ),
        '900101-14-5678\nSITI SINTETIK',
    );
    // Owner's real card, 7 Dec 2026 (shape only, made-up words): the background pattern gives a fake word pair off
    // the left edge, WARGANEGARA sits on the right a little above the postcode, the reader splits the postcode from
    // the town, and the IC number's last digits are hidden. Only rows under the IC edge are kept, the split postcode
    // joins up, and the name and address are still read.
    const text = reader.exports.linesTopToBottom(
        [
            line(120, 370, ['900101-14-5', 90]),
            line(260, 690, ['NAL', 77], ['JY', 62]),
            line(
                135,
                1010,
                ['SITI', 91],
                ['SINTETIK', 91],
                ['BINTI', 93],
                ['UJIAN', 92],
            ),
            // A tall pattern shape beside the name must not join the name row.
            {
                bbox: { x0: 1667, y0: 1000, x1: 2212, y1: 1330 },
                words: [
                    { text: '=', confidence: 63 },
                    { text: 'hb,', confidence: 33 },
                ],
            },
            line(
                118,
                1190,
                ['12', 60],
                ['JALAN', 70],
                ['UJIAN', 91],
                ['3', 72],
            ),
            line(1560, 1300, ['WARGANEGARA', 90]),
            line(125, 1260, ['BANDAR', 88], ['CONTOH', 86]),
            line(120, 1320, ['08000', 85]),
            line(440, 1320, ['SUNGAI', 84], ['PETANI', 90]),
            line(1578, 1347, ['ISLAM', 96]),
            line(122, 1380, ['KEDAH', 95]),
        ],
        2400,
    );
    assert.doesNotMatch(text, /NAL JY|ISLAM/);
    assert.deepEqual(
        { ...reader.exports.readMyKadText(text) },
        {
            identifierValue: null,
            fullName: 'SITI SINTETIK BINTI UJIAN',
            citizen: true,
            addressLine1: '12 JALAN UJIAN 3',
            addressLine2: 'BANDAR CONTOH',
            postcode: '08000',
            city: 'SUNGAI PETANI',
            state: 'KEDAH',
        },
    );

    // Owner's uncovered card, 7 Dec 2026: the name read but the IC number did not. Digits misread as letters or
    // dashes, and a space inside a group, still give the IC number (made-up numbers).
    for (const misread of [
        '9OO1O1-14-5678',
        '900101-14-56 78',
        '900101—14—5678',
        '9001O1 14 S678',
    ]) {
        assert.equal(reader.exports.icIn(misread), '900101-14-5678', misread);
    }

    assert.equal(reader.exports.icIn('SITI SINTETIK'), null);
    // When the full number is missing, look again around the row where it starts, or else above the name.
    const area = reader.exports.icLookArea(
        [
            line(120, 370, ['900101-14-5', 90]),
            line(135, 1010, ['SITI', 91], ['SINTETIK', 91]),
        ],
        2400,
        1500,
    );
    assert.ok(area.x0 < 120 && area.y0 < 370 && area.y1 > 410 && area.x1 > 420);
    assert.deepEqual(
        {
            ...reader.exports.icLookArea(
                [line(135, 1010, ['SITI', 91], ['SINTETIK', 91])],
                2400,
                1500,
            ),
        },
        { x0: 0, y0: 0, x1: 435, y1: 1010 },
    );
    assert.match(
        read('resources/js/lib/mykad-scan.ts'),
        /tessedit_char_whitelist: '0123456789-'/,
    );
    // A pattern fragment alone is never taken as a name.
    assert.equal(
        reader.exports.readMyKadText('900101-14-5678\nNAL JY').fullName,
        null,
    );
    assert.match(
        form,
        /scanState\.value = reading\.identifierValue \? 'filled' : 'partial'/,
    );
    assert.match(form, /Sila taip nombor IC/);
    assert.match(form, /Gambar ini tidak dapat dibuka/);

    const scan = read('resources/js/lib/mykad-scan.ts');
    assert.doesNotMatch(scan, /https?:\/\/|fetch\(|axios/);
    assert.match(scan, /langPath: absolute\('\/vendor\/tesseract'\)/);
    assert.match(scan, /await import\('tesseract\.js'\)/);
    assert.match(form, /await import\('@\/lib\/mykad-scan'\)/);
    // The file input has no name, so it is never part of what the form sends.
    assert.match(
        form,
        /<input\s+type="file"\s+accept="image\/\*"\s+capture="environment"\s+class="sr-only"/,
    );
    assert.doesNotMatch(form, /type="file"[^>]*\bname=/);
    assert.match(form, /tidak dihantar atau disimpan/);
});
