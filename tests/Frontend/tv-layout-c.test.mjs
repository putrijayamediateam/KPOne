import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 18 (owner, 7 Dec 2026, layout C): the waiting-room TV. A floating header, sentence-case heading, round
// buttons and badges; dark mode is a deep navy screen with a glowing call card and glass panels.
const screen = readFileSync(
    new URL(
        '../../resources/js/pages/QueueDisplay/Screen.vue',
        import.meta.url,
    ),
    'utf8',
);

test('the header floats with no bar or line, and every button and badge is round', () => {
    assert.match(
        screen,
        /<header\s+class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 lg:px-10"\s*>/,
    );
    assert.doesNotMatch(screen, /\brounded-xl\b/);
    assert.doesNotMatch(screen, /class="rounded (?:bg|px)/);
    assert.match(screen, /rounded-full bg-red-600/);
});

test('the call heading is in sentence case', () => {
    assert.match(screen, /: 'Now calling';/);
    assert.doesNotMatch(screen, /\buppercase\b/);
});

test('dark mode: navy screen, glowing call card, glass panels and a glass ticker', () => {
    assert.match(screen, /bg-\[radial-gradient\(120%_120%_at_0%_0%,#14284d_0%/);
    assert.match(
        screen,
        /bg-\[linear-gradient\(160deg,rgba\(0,122,255,0\.55\)/,
    );
    assert.equal(
        screen.match(
            /bg-white\/\[0\.06\][^']*ring-1 ring-white\/10 ring-inset/g,
        )?.length,
        3,
    );
    assert.match(
        screen,
        /\? 'bg-white\/\[0\.06\] text-\[#dfe8f8\]'\s*: 'bg-\[#006ae0\] text-white'/,
    );
    // The old flat grey panels are gone (the light Full screen button keeps its dark fill).
    assert.doesNotMatch(screen, /'bg-zinc-900(?: text-zinc-300)?'/);
});
