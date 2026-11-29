import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const status = read('resources/js/pages/PublicCheckIn/Status.vue');

const loadClock = () => {
    const js = ts.transpileModule(read('resources/js/lib/clinic-time.ts'), {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    }).outputText;
    const sandbox = { exports: {}, Intl, Date };
    runInNewContext(js, sandbox);

    return sandbox.exports;
};

test('the time is the clinic clock (Asia/Kuala_Lumpur), whatever zone the runtime or the phone is in', () => {
    const { CLINIC_TIME_ZONE, formatClinicHourMinute } = loadClock();
    assert.equal(CLINIC_TIME_ZONE, 'Asia/Kuala_Lumpur');
    // 05:07 UTC is 13:07 in Kuala Lumpur. A device-zone formatter would print 05:07 on a UTC runtime.
    assert.equal(
        formatClinicHourMinute(new Date('2026-11-29T05:07:00Z')),
        '13:07',
    );
    assert.equal(
        formatClinicHourMinute(new Date('2026-11-29T16:30:00Z')),
        '00:30',
    );
    // A branch zone can still be passed.
    assert.equal(
        formatClinicHourMinute(new Date('2026-11-29T05:07:00Z'), 'UTC'),
        '05:07',
    );
});

test('the status page uses the clinic clock formatter, never the device zone', () => {
    assert.match(
        status,
        /import \{ formatClinicHourMinute \} from '@\/lib\/clinic-time'/,
    );
    assert.match(status, /formatClinicHourMinute\(updatedAt\.value\)/);
    assert.doesNotMatch(status, /toLocaleTimeString|getHours\(/);
});

test('"Dikemas kini HH:MM" sits under the branch name, is set at load and after each successful refresh, and is not stored or sent', () => {
    assert.match(
        status,
        /\{\{ status\.branch \}\}\s*<\/p>\s*<p[\s\S]*?Dikemas kini \{\{ updatedLabel \}\}/,
    );
    assert.match(status, /const updatedAt = ref\(new Date\(\)\)/);
    assert.match(
        status,
        /onSuccess: \(\) => \(updatedAt\.value = new Date\(\)\)/,
    );
    assert.doesNotMatch(status, /localStorage|sessionStorage|document\.cookie/);
});

test('the line is outside the screen-reader live region so a refresh does not re-announce it', () => {
    const live = status.match(
        /<p\s+class="sr-only"\s+role="status"[\s\S]*?<\/p>/,
    )[0];
    assert.doesNotMatch(live, /Dikemas kini/);
});
