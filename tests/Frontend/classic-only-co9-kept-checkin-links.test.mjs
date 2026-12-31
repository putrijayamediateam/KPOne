// Classic only, CO-9: the Classic half of v2-checkin-links, kept when its V2 page was removed.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
// Settings rebuild (owner, 31 Dec 2026): the cards are one component, shown on Registration settings and on their own address.
const classic = read('resources/js/components/settings/CheckInLinks.vue');
const tight = (s) => s.replace(/\s+/g, '');

test('Check-in QR links keeps its request, create, confirm, copy, download and print functions', () => {
    for (const name of [
        'request',
        'create',
        'confirm',
        'copy',
        'download',
        'print',
    ]) {
        assert.match(classic, new RegExp(`const ${name} = (async )?\\(`), name);
    }
});

test('Check-in QR links sends its requests: URLs, methods, body, partial reload and CSRF header', () => {
    for (const piece of [
        "'/public-checkin-links','POST',{branch_id:creating.value.id,label:label.value.trim(),}",
        "`/public-checkin-links/${link.publicId}${type==='rotate'?'/rotate':''}`",
        "type==='rotate'?'POST':'DELETE'",
        "only:['links','branches','checkIn']",
        "'X-CSRF-TOKEN':csrfToken()",
    ]) {
        assert.ok(tight(classic).includes(piece), `lacks ${piece}`);
    }
});

test('Check-in QR links keeps what each action does in words', () => {
    for (const text of [
        'This older QR cannot be shown again. Rotate the link to get a new QR.',
        'Rotate this check-in link?',
        'Revoke this check-in link?',
        'The QR in use stops working immediately. Print the new QR to replace it.',
        'The QR in use stops working immediately. The history is kept.',
        'The link could not be updated. Please try again.',
        'Create link',
        'Copy link',
        'Download',
        'Print poster',
        'Active',
        'Expired',
        'Revoked',
    ]) {
        assert.ok(tight(classic).includes(tight(text)), `lacks: ${text}`);
    }
});

test('the QR names its branch for screen readers', () => {
    assert.match(classic, /:alt="`Check-in QR for \$\{x\.name\}`"/);
    assert.match(classic, /:alt="`Check-in QR for \$\{g\.name\}`"/);
});

test('both pages show the same cards', () => {
    for (const page of ['PublicCheckInLinks', 'RegistrationSettings']) {
        assert.match(
            read(`resources/js/pages/${page}/Index.vue`),
            /<CheckInLinks/,
        );
    }
});
