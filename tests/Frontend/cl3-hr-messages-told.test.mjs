import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/HR/Messages.vue', 'utf8');

test('managers see what staff can be told, from the fixed templates', () => {
    assert.match(page, /data-test="what-staff-can-be-told"/);
    assert.match(page, /'Messages staff receive'/);
    assert.match(
        readFileSync(
            'resources/js/components/hr/notices/MessageSamples.vue',
            'utf8',
        ),
        /Nobody types message text/,
    );
});

test('the claim matches the template rule: a fixed template file with no free text', () => {
    const source = readFileSync(
        'app/Domain/HR/Messages/MessageTemplates.php',
        'utf8',
    );

    assert.match(source, /No free text from any KPJaya user/);
});
