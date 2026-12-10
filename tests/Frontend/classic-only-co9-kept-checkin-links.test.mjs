// Classic only, CO-9: the Classic half of v2-checkin-links, kept when its V2 page was removed.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const classic = read('resources/js/pages/PublicCheckInLinks/Index.vue');
const tight = (s) => s.replace(/\s+/g, '');
const between = (s, from, to) => s.slice(s.indexOf(from), s.indexOf(to));

test('Classic Check-in QR Links keeps its request, create, confirm, copy, download and print functions', () => {
    for (const [from, to] of [
        ['const request = async (', 'const create = async'],
        ['const create = async', 'const confirmAction = async'],
        ['const confirmAction = async', 'const copyLink = async'],
        ['const copyLink = async', 'const downloadQr ='],
        ['const downloadQr =', 'const printQr ='],
        ['const printQr =', '</script>'],
    ]) {
        // Both markers must exist, in this order, with real code between them.
        assert.ok(classic.indexOf(from) >= 0, `classic lacks ${from}`);
        assert.ok(
            classic.indexOf(to) > classic.indexOf(from),
            `classic lacks ${to} after ${from}`,
        );
        assert.ok(
            tight(between(classic, from, to)).length > 40,
            `classic chunk ${from}`,
        );
    }
});

test('Classic Check-in QR Links sends its requests: URLs, methods, body, partial reload and CSRF header', () => {
    for (const piece of [
        "'/public-checkin-links','POST',form.data()",
        '`/public-checkin-links/${pending.value.link.publicId}`',
        "type==='rotate'?`${target}/rotate`:target",
        "type==='rotate'?'POST':'DELETE'",
        "only:['links','branches']",
        "'X-CSRF-TOKEN':csrfToken()",
    ]) {
        assert.ok(tight(classic).includes(piece), `Classic lacks ${piece}`);
    }
});

test('Classic Check-in QR Links keeps every wording string', () => {
    for (const text of [
        'Check-in QR Links',
        // Page review (owner, 7 Dec 2026): the intro in plain words; changed assertion listed for the owner's OK.
        'One QR per branch. Patients scan it to send their details; nothing becomes a patient or visit until a CA accepts it.',
        'Active QR ready',
        'The link is encrypted at rest and remains available to authorised staff after refresh.',
        'Branch public patient intake QR code',
        'Generated locally. No URL or token is sent to an external QR service.',
        'Create branch link',
        'Each branch can have one active link. Use Rotate to replace an existing link.',
        'Create link',
        'Current active QR',
        'Viewing, copying, downloading, or printing does not rotate this link.',
        'This older QR cannot be shown again because it was created before secure storage was added. Rotate it to make a new QR. The old QR stops working, so print the new one.',
        'Historical link retained for audit. It cannot be used.',
        'No public check-in links have been issued.',
        'Rotate this check-in link?',
        'Revoke this check-in link?',
        'The current public URL will stop working immediately. The replacement QR will remain securely available after refresh.',
        'The public URL will stop working immediately. This action does not delete its audit history.',
        'Rotate link',
        'Revoke link',
        'The link could not be updated. Please try again.',
        'Copy link',
        'Download',
        'Print',
        'Active',
        'Expired',
        'Revoked',
    ]) {
        assert.ok(
            tight(classic).includes(tight(text)),
            `Classic lacks: ${text}`,
        );
    }
});

test('DD-89: a just-created link shows its QR once, above, and the row keeps its buttons', () => {
    assert.match(
        tight(classic),
        /constshownAbove=\(link:LinkRow\)=>issuedLink\.value!==null&&issuedLink\.value\.publicId===link\.publicId/,
    );
    // Clean Look: the page shows one branch's current link, so the card reads `current` and the buttons are in the aside.
    const row = classic.slice(classic.indexOf('v-if="current.activeQr'));
    assert.ok(row.indexOf('!shownAbove(current)') >= 0);
    assert.ok(
        classic.indexOf('!shownAbove(current)') <
            classic.indexOf('copyLink(current.activeQr)'),
        'the card QR image is hidden when shown above, the Copy, Download and Print buttons stay',
    );
    assert.ok(classic.includes('downloadQr(current)'));
    assert.ok(classic.includes('printQr(current)'));
});

test('DD-89: the big QR names its branch for screen readers, with the old wording as the fallback', () => {
    const source = classic.replace(/\s+/g, ' ');

    assert.ok(source.includes(':alt="issuedAlt"'));
    assert.ok(source.includes('`Public intake QR for ${branch}`'));
    assert.ok(source.includes("'Branch public patient intake QR code'"));
});
