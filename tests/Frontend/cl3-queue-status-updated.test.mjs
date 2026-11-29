import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const status = readFileSync(
    new URL(
        '../../resources/js/pages/PublicCheckIn/Status.vue',
        import.meta.url,
    ),
    'utf8',
);

test('the status header shows "Dikemas kini HH:MM" from the phone clock, set at load and after each successful refresh', () => {
    assert.match(status, /const updatedAt = ref\(new Date\(\)\)/);
    assert.match(
        status,
        /onSuccess: \(\) => \(updatedAt\.value = new Date\(\)\)/,
    );
    assert.match(status, /toLocaleTimeString\('ms-MY'/);
    assert.match(status, /Dikemas kini \{\{ updatedLabel \}\}/);
});

test('the updated time is not sent anywhere and not stored', () => {
    assert.doesNotMatch(status, /localStorage|sessionStorage|document\.cookie/);
    const block = status.slice(
        status.indexOf('const updatedAt'),
        status.indexOf('const updatedAt') + 400,
    );
    assert.doesNotMatch(block, /router\.|fetch\(|axios/);
});

test('the line is outside the screen-reader live region so a refresh does not re-announce it', () => {
    const live = status.match(
        /<p\s+class="sr-only"\s+role="status"[\s\S]*?<\/p>/,
    )[0];
    assert.doesNotMatch(live, /Dikemas kini/);
});
