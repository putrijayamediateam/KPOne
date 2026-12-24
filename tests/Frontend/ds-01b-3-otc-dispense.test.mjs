import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const squash = (value) => value.replace(/\s+/g, ' ');
const board = squash(
    read('resources/js/components/patient-board/PatientBoard.vue'),
);
const registration = squash(read('resources/js/pages/Registration/Index.vue'));
const show = squash(read('resources/js/pages/Dispensary/Show.vue'));
const routes = read('routes/web.php');

test('an OTC row on the Registration board offers Dispense and posts to the dispense route', () => {
    assert.match(board, /v-if="row\.can\.dispense"/);
    assert.match(board, /data-action="dispense"/);
    assert.match(board, /\$emit\('dispense', row\)/);
    assert.match(board, />Dispense</);
    assert.match(registration, /@dispense="dispenseOtc"/);
    assert.match(
        registration,
        /\/visits\/\$\{encodeURIComponent\(row\.visitNumber\)\}\/dispense/,
    );
});

test('the OTC Dispensary page records the patient allergy statement before Complete', () => {
    assert.match(show, /data-testid="otc-allergy"/);
    // Clinic operation (20 Dec 2026): the two halves of the switch keep the field hooks.
    assert.match(show, /field: 'otc-allergy-none'/);
    assert.match(show, /field: 'otc-allergy-has'/);
    assert.match(show, /:data-field="option\.field"/);
    assert.match(show, /data-action="confirm-otc-allergy"/);
    assert.match(show, /caseAction\(\s*'otc-allergy'/);
    // Clinic operation (owner, 20 Dec 2026, from the prototype): the question is asked on every case where the
    // branch requires it; an OTC case always requires it.
    assert.match(show, /allergyRequired && !otcAllergyConfirmed/);
    assert.match(show, /allergyQuestion\?\.required \?\? isOtc\.value/);
    assert.match(show, /OTC · no doctor/);
});

test('the OTC page hides the doctor-only services panel', () => {
    assert.match(
        show,
        // Clinic operation rebuild (owner, 22 Dec 2026, page 10): also hidden when the visit has no service to show.
        /v-if="\s*!isOtc &&[\s\S]{0,120}?"\s+class="rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white\/5"\s+data-testid="dispensary-services"/,
    );
});

test('the OTC routes are permission-gated', () => {
    assert.match(
        routes,
        /Route::post\('visits\/\{visit\}\/dispense'[\s\S]*?permission:dispensary\.otc\.create\.branch/,
    );
    assert.match(
        routes,
        /Route::post\('dispensary\/\{dispensaryCase\}\/otc-allergy'[\s\S]*?permission:dispensary\.update\.branch/,
    );
});

test('an OTC row on the Registration board can be called to the dispensary on the TV', () => {
    assert.match(board, /v-if="row\.can\.callDispensary"/);
    assert.match(board, /data-action="call-dispensary"/);
    assert.match(board, />Call to Dispensary</);
    assert.match(registration, /@call-dispensary="callOtcToDispensary"/);
    assert.match(
        registration,
        /\/visits\/\$\{encodeURIComponent\(row\.visitNumber\)\}\/otc-queue\/call/,
    );
});
