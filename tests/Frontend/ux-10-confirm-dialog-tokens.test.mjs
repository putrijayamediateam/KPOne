import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const dialog = readFileSync(
    new URL(
        '../../resources/js/components/ui/OperationalConfirmDialog.vue',
        import.meta.url,
    ),
    'utf8',
);

test('the shared confirm dialog uses theme tokens, not a fixed slate surface', () => {
    assert.match(dialog, /class="confirm-card sm:max-w-md"/);
    assert.doesNotMatch(dialog, /dark:bg-slate-\d+/);
});

// Owner, 28 Dec 2026 (design E): a big card names the record; it is blue, or red when the action takes something away.
test('the big card names the record and is red only for a destructive question', () => {
    const hero = readFileSync(
        new URL(
            '../../resources/js/components/ui/ConfirmHero.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(
        dialog,
        /<ConfirmHero v-if="hero" v-bind="hero" :destructive="destructive" \/>/,
    );
    assert.match(hero, /\{\{ label \}\}/);
    assert.match(hero, /\{\{ value \}\}/);
    assert.match(hero, /\{\{ detail \}\}/);
    assert.match(hero, /destructive\s*\?[\s\S]*#b8101b[\s\S]*:[\s\S]*#0a5fd6/);
    assert.doesNotMatch(dialog + hero, /pink-\d+|brand/);
});
