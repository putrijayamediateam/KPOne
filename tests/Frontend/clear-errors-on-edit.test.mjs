import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(path, 'utf8');

// Page review (owner, 4 Dec 2026): a field's message clears when the field changes, not only on the next save.
test('Create and Edit patient clear a field message as soon as the field changes', () => {
    for (const page of [
        'resources/js/pages/Patient/Create.vue',
        'resources/js/pages/Patient/Edit.vue',
    ]) {
        assert.match(read(page), /useClearErrorsOnEdit\(form\);/, page);
    }

    const composable = read('resources/js/composables/useClearErrorsOnEdit.ts');
    assert.match(
        composable,
        /error === key \|\| error\.startsWith\(`\$\{key\}\.`\)/,
    );
    // A save that tidies a value while it sets messages must not wipe them in the same update.
    assert.match(
        composable,
        /if \(JSON\.stringify\(form\.errors\) !== previousErrors\)/,
    );
});
