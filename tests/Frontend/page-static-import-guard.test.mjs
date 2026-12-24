import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';

// Page review (4 Dec 2026): a routed page that another page imports statically loses its own Vite manifest
// entry, so a full page load of it fails with a 500. Backdrop pages must be loaded with defineAsyncComponent.
const pagesDir = 'resources/js/pages';
const walk = (dir) =>
    readdirSync(dir, { withFileTypes: true }).flatMap((entry) =>
        entry.isDirectory()
            ? walk(join(dir, entry.name))
            : [join(dir, entry.name)],
    );

test('no page statically imports another routed page', () => {
    for (const file of walk(pagesDir).filter((path) => path.endsWith('.vue'))) {
        const source = readFileSync(file, 'utf8');

        for (const [, path] of source.matchAll(
            /^import (?!type )[^;]*?from '@\/pages\/([^']+)'/gm,
        )) {
            assert.match(
                path,
                /\/Partials\//,
                `${file} statically imports the page ${path}`,
            );
        }
    }
});

test('backdrop pages are lazy components with type-only imports for their props', () => {
    for (const file of [
        'resources/js/pages/Registration/Create.vue',
        'resources/js/pages/Patient/Create.vue',
        // Patient/MergeRequests.vue left (owner, 22 Dec 2026, rebuild page 7): a Patients tab, no backdrop.
    ]) {
        const source = readFileSync(file, 'utf8');
        assert.match(
            source,
            /defineAsyncComponent\(\s*\(\) => import\('@\/pages\/(Registration|Patient)\/Index\.vue'\)/,
        );
        assert.match(
            source,
            /import type \w+Page from '@\/pages\/(Registration|Patient)\/Index\.vue';/,
        );
    }
});
