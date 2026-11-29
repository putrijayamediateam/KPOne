import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const scan = readFileSync(
    new URL(
        '../../resources/js/components/inventory/ScanInput.vue',
        import.meta.url,
    ),
    'utf8',
);

// Daniel: "Look up" is outline, so it never competes with a page's main action. CL3 (29 Nov, Daniel and the
// coordinator): the default changed from solid to outline, once, in this shared component.
test('ScanInput: Look up is outline by default and still takes a variant', () => {
    assert.match(scan, /lookupVariant\?: 'default' \| 'outline';/);
    assert.match(scan, /:variant="lookupVariant \?\? 'outline'"/);
});
