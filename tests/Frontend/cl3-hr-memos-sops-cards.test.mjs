import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const memos = readFileSync('resources/js/pages/HR/Memos.vue', 'utf8');
const sops = readFileSync('resources/js/pages/HR/Sops.vue', 'utf8');
const disclosure = readFileSync(
    'resources/js/components/hr/InfoDisclosure.vue',
    'utf8',
);

test('memos explain how reading works, from the real rules', () => {
    assert.match(memos, /data-test="memo-how-reading-works"/);
    assert.match(memos, /Opening is recorded/);
    assert.match(memos, /Withdrawing a memo keeps every read\./);
    assert.match(memos, /<InfoDisclosure/);
});

test('SOPs explain the acknowledgement, from the real rules', () => {
    assert.match(sops, /data-test="sop-your-acknowledgement"/);
    assert.match(sops, /You acknowledge once for each version\./);
    assert.match(sops, /Withdrawing an SOP keeps every version/);
    assert.match(sops, /<InfoDisclosure/);
});

test('the rules card is a disclosure that starts closed below sm and has a 44 px target', () => {
    assert.match(disclosure, /<details/);
    assert.match(disclosure, /matchMedia\('\(min-width: 640px\)'\)/);
    assert.match(disclosure, /min-h-11/);
});

test('the memo line "Nothing is sent by email or message" stays true: memos and SOPs do not call the staff messenger', () => {
    // If this fails, memos now send messages (HR-14): update the lines on the Memos page before changing this test.
    for (const file of [
        'app/Domain/HR/Memos/Services/MemoService.php',
        'app/Domain/HR/Sops/Services/SopService.php',
    ]) {
        assert.doesNotMatch(
            readFileSync(file, 'utf8'),
            /StaffMessenger|Mail::|Notification::send/,
        );
    }

    assert.match(
        memos,
        /Nothing is sent by email or message: people see\s+it\s+here\./,
    );
});
