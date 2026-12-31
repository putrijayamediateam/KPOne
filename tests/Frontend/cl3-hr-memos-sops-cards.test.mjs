import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const memos = readFileSync('resources/js/pages/HR/Memos.vue', 'utf8');
const sops = readFileSync('resources/js/pages/HR/Sops.vue', 'utf8');

test('Memos and SOPs carry no explanation card (owner, 28 Dec 2026)', () => {
    for (const page of [memos, sops]) {
        assert.doesNotMatch(page, /InfoDisclosure|HelpfulInfo|SyntheticNote/);
    }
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
        /Nothing is sent by email or message: people see memos here\./,
    );
});
