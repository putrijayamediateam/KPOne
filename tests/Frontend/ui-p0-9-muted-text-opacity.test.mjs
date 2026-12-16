import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';

// UI-P0-9 (audit A-01): grey text uses the theme's muted colour as it is. Fading it with opacity
// (text-muted-foreground/60) drops it below the contrast the Clean Look spec allows.
const root = new URL('../../resources/js/', import.meta.url).pathname;
const files = (dir) =>
    readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);

        return statSync(path).isDirectory()
            ? files(path)
            : /\.(vue|ts)$/.test(name)
              ? [path]
              : [];
    });

test('no faded muted text anywhere in the staff screens', () => {
    const found = files(root).filter((path) =>
        /text-muted-foreground\/\d+/.test(readFileSync(path, 'utf8')),
    );
    assert.deepEqual(found, []);
});
