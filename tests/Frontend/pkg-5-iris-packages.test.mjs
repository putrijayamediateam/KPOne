import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8').replace(
        /\s+/g,
        ' ',
    );

test('PKG-5: Iris package picks join the one package strip, each once', () => {
    const show = read('resources/js/pages/Clinical/Show.vue');
    assert.match(show, /:suggestions="packageSuggestions"/);
    assert.match(show, /irisSuggestions\.value\?\.packages \?\? \[\]/);
    assert.match(show, /rule\.publicId === card\.publicId/);
});

test('PKG-5: the Iris card points to the strip and is not empty when only a package came back', () => {
    const card = read(
        'resources/js/components/agents/IrisConsultationSuggestions.vue',
    );
    assert.match(card, /!suggestions\.packages\?\.length/);
    assert.ok(
        card.includes('with the package suggestions above the treatment plan'),
    );
});
