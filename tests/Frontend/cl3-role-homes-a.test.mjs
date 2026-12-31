import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync('resources/js/pages/MyDay/Index.vue', 'utf8');

const live = readFileSync('resources/js/composables/useLiveRefresh.ts', 'utf8');
const guard = readFileSync('resources/js/lib/liveRefreshGuard.ts', 'utf8');

test('role homes B: My day refreshes itself about every 10 seconds with the Registration board care', () => {
    assert.match(page, /useLiveRefresh\(\[/);
    assert.doesNotMatch(page, /<SpaceAsOf/);
    assert.match(live, /PERIOD = 10_000/);
    assert.match(live, /document\.hidden/);
    assert.match(guard, /role="menu"/);
    assert.match(guard, /input, textarea, select/);
    assert.match(live, /Math\.min\(60_000/);
    assert.match(live, /MAX_FAILURES = 3/);
    assert.match(live, /Live refresh paused/);
});

test('role homes B: a refresh that Inertia cancels is not counted as a failure', () => {
    assert.match(live, /onCancel: \(\) => \{\s*cancelled = true;/);
    assert.match(live, /if \(cancelled\) \{[\s\S]*?\} else if \(succeeded\)/);
    assert.match(
        live,
        /\} else if \(succeeded\) \{[\s\S]*?\} else \{[\s\S]*?failures/,
    );
});
