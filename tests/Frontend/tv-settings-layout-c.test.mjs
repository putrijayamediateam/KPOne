import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 19 (owner, 7 Dec 2026, layout C): TV settings with a live TV preview beside them.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const settings = read('resources/js/pages/QueueDisplay/Settings.vue');
const preview = read('resources/js/components/queue-display/TvLivePreview.vue');

test('the live preview follows the unsaved form and the active rooms', () => {
    assert.match(
        settings,
        /<TvLivePreview\s+:branch-name="branch\.name"\s+:mode="settingsForm\.call_display_mode"\s+:rooms="previewRooms"\s+:ticker-text="settingsForm\.ticker_text"/,
    );
    assert.match(settings, /\.filter\(\(room\) => room\.isActive\)/);
    assert.match(
        preview,
        /short_name: `\$\{sample\.number\} · \$\{sample\.short\}`/,
    );
    assert.match(preview, /roomLabel\(/);
});

test('the preview uses fictional sample calls only, never feed or patient data', () => {
    assert.doesNotMatch(preview, /requestJson|feedUrl|fetch\(/);
    assert.match(preview, /fictional sample calls only/);
});

test('the right panel keeps a Show/Hide switch and the page has no outlined cards', () => {
    assert.match(settings, /@click="showSide = !showSide"/);
    assert.match(settings, /<aside\s+v-if="showSide"/);
    assert.doesNotMatch(settings, /rounded-\[14px\] border/);
    assert.doesNotMatch(settings, /border-dashed/);
    assert.doesNotMatch(settings, /rounded-\[10px\]/);
    assert.match(
        settings,
        /has-\[:checked\]:bg-primary\/10 has-\[:checked\]:ring-\[1\.5px\]/,
    );
    assert.doesNotMatch(settings, /has-\[:checked\]:border-primary/);
});

test('the room type uses the app dropdown, not a native select whose arrow clips the round edge', () => {
    assert.doesNotMatch(settings, /<select\b/);
    assert.match(
        settings,
        /<OperationalSelect\s+:model-value="roomForm\.kind"/,
    );
});

test('Rooms, Screen content and Posters are sliding pill tabs; the screen content form stays on the page', () => {
    // The shared tab strip: sliding pill, arrow keys, and a sideways scroll on a phone.
    assert.match(
        settings,
        /<OperationalTabs\s+v-model="tab"\s+:tabs="tabs"\s+label="TV settings"\s+variant="pill"/,
    );

    for (const value of ['rooms', 'content', 'posters']) {
        assert.match(
            settings,
            new RegExp(
                `v-show="tab === '${value}'"\\s*id="tv-panel-${value}"\\s*role="tabpanel"`,
            ),
            value,
        );
    }

    // v-if would take the form away from the call-mode radios and the top Save button.
    assert.doesNotMatch(settings, /v-if="tab ===/);
    assert.match(settings, /tab\.value = 'content';/);
});

test('the TV panel no longer lists who can change the screen', () => {
    assert.doesNotMatch(settings, /Who can change this/);
});

test('a poster is added from a tile beside the posters: choose or drop, see it, then upload', () => {
    assert.match(settings, /data-testid="poster-add-tile"/);
    assert.match(settings, /@drop\.prevent="dropPoster"/);
    assert.match(settings, /URL\.createObjectURL\(file\)/);
    assert.match(settings, /URL\.revokeObjectURL\(posterPreview\.value\)/);
    assert.match(settings, /type="file"[^>]*class="sr-only"/);
    assert.doesNotMatch(settings, /file:mr-3/);
});
