import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// UX-12 (design debt DD-43): on the staff page a long work email ran into the Staff number
// column, and dates and times showed as "2026-01-01 through No end date" and "9:16 am".
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
// Settings rebuild (owner, 31 Dec 2026): one Staff page; the person's details are StaffBody.
const show = read('resources/js/components/staff/StaffBody.vue');

test('UX-12: staff page dates and times use the shared KPOne formats', () => {
    assert.match(
        show,
        /import \{ formatDate, formatDateTime \} from '@\/lib\/presentation';/,
    );
    assert.doesNotMatch(show, /Intl\.DateTimeFormat|dateStyle|timeStyle/);
    assert.doesNotMatch(show, /through/);
    assert.match(show, /formatDate\(a\.validFrom\)/);
    assert.match(show, /formatDate\(a\.validUntil\)/);
    // Daniel: a date and time never breaks between the time and "AM".
    assert.match(
        show,
        /whitespace-nowrap[^>]*>\s*\{\{ formatDateTime\(entry\.occurredAt\)/,
    );
});

test('UX-12: long work emails wrap inside their own column', () => {
    assert.match(show, /\['Work email', p\.email\]/);
    assert.match(show, /\[overflow-wrap:anywhere\]">\{\{ value \}\}/);
});
