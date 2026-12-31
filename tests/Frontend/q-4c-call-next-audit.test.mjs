import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Q-4c: the Audit log shows where Call next was used (owner decisions 2026-11-06).
const page = readFileSync(
    new URL('../../resources/js/pages/AuditLogs/Index.vue', import.meta.url),
    'utf8',
);

test('the audit log shows a short detail line only when the server sends one', () => {
    assert.match(page, /detail\?: string \| null;/);
    // Settings rebuild (owner, 31 Dec 2026): the note is the Remarks line of the activity's pop-up.
    assert.match(
        page,
        /\.\.\.\(log\.value\.detail \? \[\['Remarks', log\.value\.detail\]\] : \[\]\)/,
    );
});
