import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/OpeningImport.vue',
        import.meta.url,
    ),
    'utf8',
);
const flat = page.replace(/\s+/g, ' ');

// Page 52 (owner pick C, 9 Dec 2026).
// Menu 8 (owner, 15 Dec 2026): Opening stock moved from the Catalogue hub to Setup.
test('Opening stock is a tab of the Setup hub', () => {
    assert.match(flat, /<PageHeader class="text-base" title="Inventory"/);
    assert.doesNotMatch(page, /<InventoryHubLinks/);
    assert.match(page, /<InventoryHubTabs hub="setup" current="opening" \/>/);
    assert.doesNotMatch(page, /BackLink/);
    assert.doesNotMatch(page, /Related pages/);
});

test('the blue card shows the three steps and holds the picker and one main button', () => {
    assert.match(page, /data-testid="opening-import-hero"/);
    assert.match(page, /'Choose a file', 'Check every row', 'Record openings'/);
    assert.match(
        flat,
        /:aria-current="step === index \+ 1 \? 'step' : undefined"/,
    );
    assert.match(flat, /v-if="ready && checked"/);
    assert.match(flat, /type="submit"/);
    assert.match(flat, /:aria-expanded="fileOpen"/);
    assert.match(flat, /v-show="fileOpen" id="opening-import-file-rules"/);
});

test('checked rows are one line at 1366, with problems under the row', () => {
    assert.match(page, /const resultColumns =\s+'lg:grid-cols-\[/);
    assert.match(flat, /lg:pl-\[76px\]/);
    assert.doesNotMatch(page, /break-words/);
});
