import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const page = read('resources/js/pages/Inventory/OpeningImport.vue');

test('STK-35: the page says what it is and is not', () => {
    assert.match(page, /Synthetic data only\. Not a Yezza data migration\./);
    // REL-STK (owner-approved assertion change, 25 Nov 2026): the accountant approved the cost policy.
    assert.match(
        page,
        /uses the weighted average cost policy approved by the\s+clinic's accountant\./,
    );
    assert.match(
        page,
        /needs sign-off \(Sign off on this card\) by someone other than you\./,
    );
    assert.match(page, /Nothing is recorded until\s+every\s+row is OK\./);
});

test('STK-35: check first, then record the same file with its hash and one key', () => {
    assert.match(page, /'\/inventory\/opening-import\/check'/);
    assert.match(page, /file_hash: checked\.value\.hash,/);
    assert.match(page, /idempotency_key: importKey\.value,/);
    assert.match(page, /forceFormData: true,/);
    // Recording is only possible once every row is OK.
    assert.match(
        page,
        /checked\.value !== null && checked\.value\.errors === 0/,
    );
    assert.match(page, /:disabled="recording \|\| !ready"/);
    // A new file gets a new key and must be checked again.
    assert.match(
        page,
        /checked\.value = null;\s*fileError\.value = undefined;\s*importKey\.value = crypto\.randomUUID\(\);/,
    );
});

test('STK-35: Pilot readiness links to the import for CA Supervisors only', () => {
    const readiness = read('resources/js/pages/Inventory/Readiness.vue');
    assert.match(readiness, /v-if="readiness\.canImportOpening"/);
    assert.match(readiness, /href="\/inventory\/opening-import"/);
});

test('STK-35 (Daniel): shared file button, a confirm before recording, Problem on bad rows and a success panel', () => {
    assert.match(page, /<FileChooseButton/);
    assert.doesNotMatch(page, /<input\s+type="file"/);
    assert.match(page, /@click="askToRecord"/);
    assert.match(page, /<OperationalConfirmDialog/);
    assert.match(
        page,
        /They cannot be edited afterwards\. Each still needs sign-off by someone other than you\./,
    );
    assert.match(page, /processing-label="Recording…"/);
    assert.match(page, />Problem<\/span/);
    assert.match(page, /data-testid="opening-sign-dialog"/);
    const readiness = read('resources/js/pages/Inventory/Readiness.vue');
    assert.match(
        readiness,
        /Check each SKU and sign off openings\. Importing opening stock is a separate page\. No balance correction or pilot go-live approval\./,
    );
});
