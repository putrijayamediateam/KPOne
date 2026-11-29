import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// The On Hold status chip on the shared PatientBoard (Registration and Queue) carries a small dot, like the other
// dot chips (Daniel, 29 Nov 2026). Only the held tone gets it; the chip's own classes are unchanged.
const board = readFileSync(
    new URL(
        '../../resources/js/components/patient-board/PatientBoard.vue',
        import.meta.url,
    ),
    'utf8',
);

test('only the held status chip gets a decorative dot', () => {
    assert.match(
        board,
        /<span\s+v-if="row\.statusTone === 'held'"\s+aria-hidden="true"\s+class="[^"]*size-1\.5[^"]*rounded-full bg-current"\s*\/>\{\{ row\.statusLabel \}\}/,
    );
});
