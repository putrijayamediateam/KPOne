import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Q-9 (Daniel, design debt): in the TV settings room rows, Edit and Deactivate/Activate are outline buttons
// (GUIDE 5: outline in table rows; destructive only for actions that void, remove, reverse or cancel).

const settings = readFileSync(
    new URL(
        '../../resources/js/pages/QueueDisplay/Settings.vue',
        import.meta.url,
    ),
    'utf8',
);

// Settings rebuild (owner, 31 Dec 2026): one outlined button per row; Deactivate is small text in the room's pop-up.
test('a room row has one outline button, and Deactivate or Activate sits in the pop-up', () => {
    assert.match(
        settings,
        /<Button\s+size="sm"\s+variant="outline"[^>]*@click="beginEdit\(room\)"/,
    );
    assert.match(
        settings,
        /class="form-more"[\s\S]*?toggleRoom\(editingRoom\)/,
    );
    assert.doesNotMatch(
        settings,
        /:variant="\s*room\.isActive\s*\?\s*'destructive'/,
    );
});

test('removing a poster is red text under its picture, 44 px on phones', () => {
    assert.match(
        settings,
        /class="[^"]*text-destructive[^"]*max-lg:min-h-11[^"]*"\s+@click="removePoster\(poster\.id\)"/,
    );
});
