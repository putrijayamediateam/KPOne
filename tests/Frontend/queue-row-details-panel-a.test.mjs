import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Side-panel review panel 4 (owner pick A, 9 Dec 2026): the read-only queue row details follow the Open shifts panel.
const dialog = readFileSync(
    new URL(
        '../../resources/js/components/queue/QueueRowDetailsDialog.vue',
        import.meta.url,
    ),
    'utf8',
);

test('a blue summary band leads, and the panel stays read only and recorded', () => {
    assert.match(dialog, /data-testid="details-summary"/);
    assert.match(dialog, /bg-\[linear-gradient\(135deg,#0a84ff/);
    assert.match(dialog, /Read only\. Opening this is recorded\./);
    assert.doesNotMatch(dialog, /<form|<input|<Input|router\./);
});

test('the fields sit in three soft groups and the vitals are four tiles', () => {
    assert.equal(
        [...dialog.matchAll(/rounded-\[18px\] bg-muted\/50/g)].length,
        3,
    );

    for (const heading of [
        'Watch for',
        'Vitals (triage)',
        'This visit and before',
    ]) {
        assert.ok(dialog.includes(heading), heading);
    }

    assert.match(dialog, /v-for="tile in vitalTiles\(details\)"/);

    for (const label of ['BP mmHg', 'Pulse bpm', 'Temp °C', 'SpO₂ %']) {
        assert.ok(dialog.includes(label), label);
    }
});

test('Close sits in a sticky footer', () => {
    assert.match(
        dialog,
        /sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background[\s\S]{0,300}variant="secondary"\s+class="min-h-11 flex-1"[\s\S]{0,160}Close/,
    );
});
