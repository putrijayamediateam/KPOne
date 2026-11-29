import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const page = readFileSync(
    new URL('../../resources/js/pages/Queue/Index.vue', import.meta.url),
    'utf8',
);

test('the queue header links to Visits today and the TV settings only for the permissions those pages require', () => {
    assert.match(
        page,
        /permissions\.includes\('visits\.view\.branch'\)\s*\?\s*\{ href: '\/registration', label: 'Visits today' \}/,
    );
    assert.match(
        page,
        /'queue_display\.manage\.organisation',\s*'queue_display\.manage\.branch'/,
    );
    assert.match(
        page,
        /href: '\/queue-display-settings', label: 'Waiting-room TV'/,
    );
    assert.match(page, /v-if="headerLinks\.length > 0"/);
});

test('the header links are plain navigation: no request, no state change', () => {
    const block = page.slice(
        page.indexOf('const headerLinks'),
        page.indexOf('const headerLinks') + 700,
    );
    assert.doesNotMatch(block, /router\.(post|put|patch|delete)/);
});
