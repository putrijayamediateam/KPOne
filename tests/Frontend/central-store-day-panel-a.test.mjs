import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Side-panel review panel 3 (owner pick A, 9 Dec 2026): Store request day follows the Open shifts panel.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/CentralStore.vue',
        import.meta.url,
    ),
    'utf8',
);
const start = page.indexOf('data-testid="central-store-day-sheet"');
const sheet = page.slice(start, page.indexOf('</Sheet>', start));

test('the request day panel opens with a blue preview of the chosen day', () => {
    assert.match(sheet, /data-testid="central-store-day-preview"/);
    assert.match(sheet, /bg-\[linear-gradient\(135deg,#0a84ff/);
    assert.match(sheet, /Requests every[\s\S]{0,120}form\.weekday/);
    assert.match(sheet, />Never blocks</);
});

test('the seven days are sliding pills in one soft group', () => {
    assert.match(sheet, /rounded-\[18px\] bg-muted\/50/);
    assert.match(
        sheet,
        /data-testid="central-store-day-pills"\s*>\s*<SlidingPill \/>/,
    );
    assert.match(
        sheet,
        /type="radio"\s+name="request_weekday"\s+class="sr-only"/,
    );
    assert.match(sheet, /has-checked:bg-card/);
});

test('Cancel and Save sit in a sticky footer', () => {
    assert.match(
        sheet,
        /sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background[\s\S]{0,400}min-h-11 flex-1"[\s\S]{0,200}>Cancel<[\s\S]{0,200}form="central-store-day-form"\s+class="min-h-11 flex-\[2\]"/,
    );
});
