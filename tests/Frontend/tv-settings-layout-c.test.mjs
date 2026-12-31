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

test('the TV preview always shows beside the settings and the page has no outlined cards', () => {
    // Settings rebuild (owner, 31 Dec 2026): Screen, Posters and Rooms on one page.
    assert.match(settings, /<aside\s[^>]*data-testid="tv-panel"/);
    assert.doesNotMatch(settings, /rounded-\[14px\] border/);
    assert.doesNotMatch(settings, /border-dashed/);
    assert.doesNotMatch(settings, /has-\[:checked\]:border-primary/);
});

test('the room type uses the app dropdown, not a native select whose arrow clips the round edge', () => {
    assert.doesNotMatch(settings, /<select\b/);
    assert.match(
        settings,
        /<OperationalSelect\s+:model-value="roomForm\.kind"/,
    );
});

test('rebuild page 12 (owner pick C): one screen card with one Save, Posters and Rooms side by side, rooms in pop-ups', () => {
    assert.match(settings, /<SettingsFrame\s+current="display"/);

    for (const title of ['Posters', 'Rooms']) {
        assert.match(
            settings,
            new RegExp(`font-semibold">${title}</h2>`),
            title,
        );
    }

    assert.match(settings, /data-testid="tv-today-line"/);
    assert.match(settings, /:open="addingRoom \|\| editingId !== null"/);
    // The call mode and the screen content share one form and one Save button.
    assert.match(settings, /<form\s+id="screen-content-form"/);
    assert.match(settings, /form="screen-content-form"/);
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
