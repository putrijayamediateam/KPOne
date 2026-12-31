import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// One Clock in, step 1 (owner, 18 Nov 2026): the Me press runs the branch's location check inside the camera dialog
// (consent once, then one location read), so nobody is sent to the Attendance page to clock in.
const read = (path) => readFileSync(path, 'utf8');
const photo = read('resources/js/composables/useClockPhoto.ts');
const dialog = read(
    'resources/js/components/hr/attendance/ClockPhotoDialog.vue',
);
const consent = read(
    'resources/js/components/hr/attendance/ClockLocationConsent.vue',
);
const shortcut = read('resources/js/composables/useClockShortcut.ts');
const me = read('app/Domain/DepartmentSpace/MeSpace.php');

test('the clock state sends the location check instead of a page to visit', () => {
    assert.match(me, /'location' => is_array\(\$my\['location'\] \?\? null\)/);
    assert.match(me, /'consentNeeded' => \(bool\)/);
    // The ring never carries the last result or a position.
    assert.doesNotMatch(me, /needsAttendancePage/);
    assert.doesNotMatch(
        me.slice(me.indexOf("'location' =>")),
        /^\s*'lastResult'/m,
    );
    assert.doesNotMatch(shortcut, /needsAttendancePage/);
    assert.match(shortcut, /clock\.location = data\.location \?\? null/);
});

test('the press reads the state fresh, so a consent or press made elsewhere counts', () => {
    assert.match(shortcut, /void pressFresh\(returnFocusTo\)/);
    assert.match(shortcut, /const pressFresh = async/);
    assert.match(shortcut, /await load\(\);/);
});

test('open() starts with consent when it is still needed, else with one location read, else the camera', () => {
    assert.match(photo, /\| 'consent'\s*\| 'locating'/);
    assert.match(
        photo,
        /state\.step = state\.location\s*\? state\.location\.consentNeeded\s*\? 'consent'\s*: 'locating'\s*: 'starting'/,
    );
    // The reset clears the location with the rest of the flow.
    assert.match(photo, /state\.extra = \{\};\s*state\.location = null;/);
});

test('the location is read once, at the press, never cached, and a clock-in without it stops before the camera', () => {
    assert.equal(photo.match(/getCurrentPosition/g)?.length, 1);
    assert.match(photo, /maximumAge: 0/);
    assert.match(photo, /consent\s*\? \{ location_consent: true \}/);
    assert.match(photo, /location_unavailable: 'failed'/);
    assert.match(photo, /error\.code === 1 \? 'denied' : 'failed'/);
    assert.match(
        photo,
        /WITHOUT_LOCATION = \{ location_unavailable: 'declined' \}/,
    );
    // Owner, 31 Dec 2026: clock in needs location turned on; clock out is never stopped.
    assert.match(
        dialog,
        /if \(state\.kind === 'in' && extra\.location_unavailable\) \{[\s\S]*?state\.step = 'blocked';\s*return;/,
    );
    assert.match(dialog, /data-test="clock-location-blocked"/);
    assert.match(dialog, /data-test="clock-location-again"/);
    assert.match(dialog, /How to turn on location/);
    // Nothing about the reading is kept in the browser.
    assert.doesNotMatch(photo, /localStorage|sessionStorage/);
});

test('the dialog runs consent, then the read, then the camera, and ignores a read for a closed flow', () => {
    assert.match(dialog, /<ClockLocationConsent/);
    assert.match(dialog, /@agree="checkLocation\(true\)"/);
    assert.match(dialog, /@without="withoutLocation"/);
    assert.match(dialog, /@cancel="close"/);
    assert.match(dialog, /data-test="clock-location-checking"/);
    assert.match(dialog, /Checking your location…/);
    assert.match(
        dialog,
        /if \(state\.key !== key \|\| state\.step !== 'locating'\) \{\s*return;/,
    );
    assert.match(
        dialog,
        /state\.extra = \{ \.\.\.state\.extra, \.\.\.extra \};[\s\S]*?state\.step = 'starting';\s*await begin\(\);/,
    );
    assert.match(dialog, /void checkLocation\(false\)/);
});

test('consent: the branch wording word for word, in English and Malay, with outline choices', () => {
    assert.match(consent, /Location check at this branch/);
    assert.match(consent, /Read this once\. Location must be on to clock in\./);
    assert.match(
        consent,
        /Read this once\. You can clock \{\{ word \}\} without it\./,
    );
    assert.match(
        consent,
        /Draft wording until the clinic's PDPA review\. Synthetic data only\./,
    );
    assert.match(consent, /\{\{ location\.consentEn \}\}/);
    assert.match(consent, /lang="ms"[\s\S]*\{\{ location\.consentBm \}\}/);
    assert.match(consent, /I understand, check my location/);
    assert.match(consent, /Clock \{\{ word \}\} without location/);
    // Neither choice is filled or preselected; both use the same outline class.
    assert.equal(consent.match(/:class="choice"/g)?.length, 2);
    assert.doesNotMatch(consent, /bg-primary/);
    assert.match(consent, /min-h-12/);
    assert.match(consent, /aria-label="Close"/);
});

test('Suresh m1-m3: no stale consent, a way out while locating, no camera when no press is possible', () => {
    assert.match(
        shortcut,
        /if \(!hadState \|\| known\.location !== null\) \{\s*return;/,
    );
    assert.match(
        shortcut,
        /if \(!clock\.canPress \|\| clock\.state === 'done'\) \{\s*router\.reload\(\);\s*return;/,
    );
    assert.match(
        dialog,
        /data-test="clock-location-checking-close"[\s\S]*?@click="close"/,
    );
});

test('Daniel: title takes focus, closing says what it does, a failed read says so in words', () => {
    assert.match(consent, /ref="heading"\s+tabindex="-1"/);
    assert.match(consent, /heading\.value\?\.\$el\?\.focus\(\)/);
    assert.doesNotMatch(consent, /autofocus/);
    assert.match(consent, /Closing does not clock you \{\{ word \}\}\./);
    // Agree comes first, as on the Attendance page.
    assert.ok(
        consent.indexOf('clock-location-agree') <
            consent.indexOf('clock-location-without'),
    );
    assert.match(
        dialog,
        /@open-auto-focus="\s*\(e: Event\) => state\.step === 'consent' && e\.preventDefault\(\)/,
    );
    assert.match(dialog, /so this is recorded without it\./);
    assert.match(dialog, /v-if="cameraNote && state\.step === 'camera'"/);
});

test('Daniel: the two choices stack at every width, and the read says it can take 10 seconds', () => {
    assert.match(consent, /class="mt-auto flex flex-col gap-3"/);
    assert.doesNotMatch(consent, /sm:flex-row/);
    assert.match(dialog, /This can take up to 10 seconds\./);
    assert.match(dialog, /Checking your location\u2026/);
});
