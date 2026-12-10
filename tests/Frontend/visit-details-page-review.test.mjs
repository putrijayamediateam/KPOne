import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review (owner, 7 Dec 2026): Visit details layout B.
const read = (path) => readFileSync(path, 'utf8');
const squash = (text) => text.replace(/\s+/g, ' ');
const page = squash(read('resources/js/pages/Registration/Show.vue'));

test('the patient leads the page and opens the profile only for someone who may open it', () => {
    assert.match(
        page,
        /<Link v-if="visit\.can\.viewPatient" :href="`\/patients\/\$\{encodeURIComponent\(visit\.patient\.patientNumber\)\}`"/,
    );
    assert.match(page, /Register another patient<\/Link/);
    assert.doesNotMatch(page, /bg-gradient-to-br/);
});

test('a journey line shows where the visit is, from the status the page already has', () => {
    assert.match(page, /data-testid="visit-journey"/);

    for (const label of [
        'Registered',
        'Waiting',
        'With doctor',
        'Billing',
        'Completed',
        'Cancelled',
        'Dispensary',
    ]) {
        assert.match(page, new RegExp(`label: '${label}'`));
    }

    assert.match(
        page,
        /:aria-current="step\.state === 'now' \? 'step' : undefined"/,
    );
    // On a phone the steps stack with a line down the side; from sm they sit in a row.
    assert.match(page, /class="mt-5 grid gap-3 sm:flex sm:gap-0"/);
});

test('Next for this visit links only where the server allows, and quick reasons fill the cancel box', () => {
    assert.match(page, /data-testid="visit-next"/);
    assert.match(page, /v-if="visit\.can\.openBilling"/);
    assert.match(page, /v-if="visit\.can\.history"/);
    assert.match(page, /@click="cancelForm\.cancellation_reason = reason"/);

    for (const reason of [
        'Patient left before consultation',
        'Registered twice',
        'Wrong branch',
    ]) {
        assert.ok(page.includes(`'${reason}'`), reason);
    }

    assert.doesNotMatch(page, /tracking-wide text-muted-foreground uppercase/);
});
