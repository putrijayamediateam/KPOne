import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');

test('STK-39: every form that creates a stock request sends a retry key and renews it after a save', () => {
    for (const file of [
        'resources/js/components/inventory/InventoryOperationsPanel.vue',
    ]) {
        const source = read(file);
        assert.match(source, /key: crypto\.randomUUID\(\),/, file);
        assert.match(source, /retry_key: stockRequest\.key,/, file);
        assert.match(
            source,
            /stockRequest\.key = crypto\.randomUUID\(\);/,
            file,
        );
    }
    // Owner, 21 Dec 2026 (card A): Other branches is a read-only report now; stock is asked for on Transfer stock (above).
});
