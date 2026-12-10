// Page review 33 (owner, 8 Dec 2026, "Build B"): Dispensary settings is one blue card with the switch and the path a
// consultation case takes; a back button; no "who can change it" list; soft cards.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Dispensary/Settings.vue',
        import.meta.url,
    ),
    'utf8',
);
const template = page.slice(page.indexOf('<template>'));

test('the page has a back button to Clinic management', () => {
    assert.match(
        template,
        /<template #back>\s*<BackLink\s+href="\/clinic-management"\s+label="Clinic management"/,
    );
});

test('the switch sits in the blue card and still saves with the same payload', () => {
    assert.match(
        template,
        /bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.16\)[\s\S]*?data-testid="doctor-check-setting"/,
    );
    assert.match(page, /doctor_check_required: !on\.value/);
    assert.match(page, /lock_version: props\.settings\.lockVersion/);
    assert.match(template, /aria-labelledby="doctor-check-label"/);
    assert.match(template, /aria-describedby="doctor-check-help"/);
});

test('the three-step path lights the doctor step only when the check is on', () => {
    assert.match(template, /data-testid="doctor-check-flow"/);
    assert.match(page, /label: 'Doctor verifies'/);
    assert.match(
        page,
        /on\.value \? 'Stock comes out here' : 'Skipped while off'/,
    );
    assert.match(
        template,
        /step\.key === 'doctor' && on\s+\? 'bg-card font-semibold ring-2 ring-primary'/,
    );
});

test('no role list and no outlined cards', () => {
    assert.doesNotMatch(template, /Who can change it/);
    assert.doesNotMatch(template, /border-dashed|rounded-xl border bg-card/);
    assert.match(
        template,
        /Turning it off doesn't release cases already waiting for the doctor\./,
    );
});
