import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Side-panel review panel 3 (owner pick A, 9 Dec 2026): Store request day follows the Open shifts panel. Owner, 29 Dec 2026: the blue card pop-up.
const page = readFileSync(
    new URL(
        '../../resources/js/pages/Inventory/CentralStore.vue',
        import.meta.url,
    ),
    'utf8',
);
const start = page.indexOf('data-testid="central-store-day-sheet"');
const sheet = page.slice(start, page.indexOf('</Dialog>', start));

test('the request day pop-up opens with the chosen day on the blue card', () => {
    assert.match(sheet, /data-testid="central-store-day-preview"/);
    assert.match(
        sheet,
        /<ConfirmHero\s+label="Requests every"[\s\S]{0,120}form\.weekday/,
    );
    assert.match(sheet, /it never blocks a request/);
});

test('the seven days are sliding pills in one bar', () => {
    assert.match(
        sheet,
        /data-testid="central-store-day-pills"\s*>\s*<SlidingPill \/>/,
    );
    assert.match(
        sheet,
        /type="radio"\s+name="request_weekday"\s+class="sr-only"/,
    );
});

test('Cancel and Save sit under the form', () => {
    assert.match(
        sheet,
        /confirm-actions[\s\S]{0,300}>Cancel<[\s\S]{0,200}form="central-store-day-form"/,
    );
});
