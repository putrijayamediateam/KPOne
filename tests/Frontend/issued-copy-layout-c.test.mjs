import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 36 (owner, 8 Dec 2026): an issued invoice or receipt in layout C. The patient on the left, the paper in
// the middle, this copy and every issued copy of the visit on the right; only the paper prints.
const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const loose = (text) => text.replace(/\s+/g, ' ');
const frame = loose(read('resources/js/layouts/IssuedCopyLayout.vue'));
const print = read('resources/js/pages/Billing/Print.vue');
const app = read('resources/js/app.ts');

test('the copy page uses the issued-copy layout, three columns around the paper', () => {
    assert.match(
        app,
        /case name === 'Billing\/Print':\s*return IssuedCopyLayout;/,
    );
    assert.match(frame, /lg:grid-cols-\[250px_minmax\(0,1fr\)_300px\]/);
    assert.match(frame, /<slot \/>/);
    // The paper is a white sheet on screen and plain paper when printed.
    assert.match(
        print,
        /rounded-md bg-white p-4 text-sm text-black shadow-card/,
    );
    assert.match(print, /print:rounded-none print:bg-white/);
    assert.doesNotMatch(print, /data-testid="print-toolbar"/);
});

test('everything around the paper stays off the printed page', () => {
    for (const id of ['issued-header', 'issued-left', 'issued-right']) {
        assert.match(
            frame,
            new RegExp(`class="[^"]*print:hidden[^"]*" data-testid="${id}"`),
            id,
        );
    }
});

test('the documents of the visit are sliding pill links; opening a copy records nothing', () => {
    assert.match(
        frame,
        /data-testid="issued-document-tabs" > <SlidingPill remember="issued-documents" \/>/,
    );
    assert.match(
        frame,
        /`\$\{copy\.openUrl\}\?from=\$\{issued\.value\?\.from \?\? 'billing'\}`/,
    );
    // The copy on screen is marked, not linked.
    assert.match(frame, /:is="openHref\(copy\) \? Link : 'div'"/);
    // Our usual pill: an Inertia link that loads on hover, as Collect and close.
    assert.match(frame, /:is="tab\.href \? Link : 'span'"/);
    assert.match(frame, /:prefetch="tab\.href \? true : undefined"/);
    assert.match(frame, /rounded-full bg-muted p-\[3px\]/);
    assert.match(
        frame,
        /copy\.publicId === issued\.value\?\.documentId \|\| !copy\.openUrl/,
    );
});

test('Print prints this paper, never on a view-only Panel copy; figures are the frozen ones', () => {
    assert.match(
        frame,
        /<template v-if="!issued\.viewOnly"> <Button[^>]*data-testid="issued-print" @click="print"/,
    );
    assert.match(frame, /const print = \(\) => window\.print\(\);/);
    assert.match(frame, /As printed on this copy\./);
    assert.match(frame, /props\.value\.billing\.invoice\?\.state/);
});
