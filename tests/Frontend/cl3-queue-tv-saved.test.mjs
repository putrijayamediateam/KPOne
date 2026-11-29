import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/QueueDisplay/Settings.vue');
const controller = read(
    'app/Http/Controllers/QueueDisplaySettingsController.php',
);

test('the TV panel shows when and by whom the screen settings were last saved, or that they were never saved', () => {
    assert.match(
        page,
        /settingsSaved\?: \{ savedAt: string \| null; savedBy: string \| null \} \| null/,
    );
    assert.match(page, /Last saved/);
    assert.match(page, /by \{\{ settingsSaved\.savedBy \}\}/);
    assert.match(page, /Not saved yet/);
});

test('the saved-by read goes to the settings page only, never to the TV feed', () => {
    assert.match(
        controller,
        /'settingsSaved' => \$saved->forBranch\(\$request->user\(\), \$branch\)/,
    );
    assert.doesNotMatch(
        read('app/Domain/Queue/Display/QueueDisplayFeedService.php'),
        /settingsSaved|savedBy/,
    );
});
