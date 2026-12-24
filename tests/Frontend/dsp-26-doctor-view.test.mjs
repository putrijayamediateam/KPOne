import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8').replace(
        /\s+/g,
        ' ',
    );

const banner = read('resources/js/components/ReadOnlyBanner.vue');
const show = read('resources/js/pages/Dispensary/Show.vue');
const completed = read('resources/js/pages/Dispensary/Completed.vue');
const labels = read('resources/js/pages/Dispensary/Labels.vue');
const panel = read(
    'resources/js/pages/Clinical/Partials/DispensaryCheckPanel.vue',
);

test('DSP-26: the banner takes its own line and keeps the Director default', () => {
    assert.match(banner, /message: 'Read only\. Every view is recorded\.'/);
    assert.match(banner, /\{\{ message \}\}/);
});

test('DSP-26: the returns section hides the CA instructions for a viewer', () => {
    const returns = read(
        'resources/js/pages/Dispensary/Partials/MedicineReturnsSection.vue',
    );
    // Page review 29 (owner, 8 Dec 2026: "too many words"): the "Record medicine…" intro is gone for everyone;
    // the no-refund note below stays hidden from a viewer.
    assert.doesNotMatch(returns, /Record medicine the patient brings back/);
    assert.match(returns, /<p v-if="!viewOnly" role="note"/);
    assert.match(completed, /:view-only="dispensary\.viewOnly"/);
});

test('DSP-26: the case and Completed pages say "View only" and never "Every view is recorded"', () => {
    for (const page of [show, completed]) {
        assert.match(
            page,
            /<ReadOnlyBanner v-if="dispensary\.viewOnly" class="m[by]-4" message="View only\. You cannot change this case\."/,
        );
        assert.ok(!page.includes('Every view is recorded'));
        // Owner, 29 Nov 2026: the doctor's way back is the shared BackLink pill, top-left above the title.
        assert.match(page, /:label="dispensary\.backLink\.label"/);
    }
});

test('DSP-26: the case page removes the actions card and CA instructions for a viewer', () => {
    assert.match(
        show,
        // Page review 27 (owner, 8 Dec 2026, C): the actions sit in one finish card, still never shown to a viewer.
        // Clinic operation (owner, 19 Dec 2026): the finish card is one row under the medicines.
        // Clinic operation (owner, 20 Dec 2026, from the prototype): the call bar moved to the top, still never shown to a viewer.
        /<section v-if="\s*!dispensary\.viewOnly &&[\s\S]*?data-testid="dispensary-finish"/,
    );
    assert.match(
        show,
        /<div v-if="!dispensary\.viewOnly" class="flex min-w-0 flex-wrap items-center gap-2 rounded-xl bg-muted\/60 p-3 text-sm" data-testid="dispensary-actions"/,
    );
    // Clinic operation rebuild (owner, 22 Dec 2026, page 10): the counts are the "Save every line" chip, only for whoever can update.
    assert.match(
        show,
        /<p v-if="!dispensary\.viewOnly" class="text-xs"> Correct the case, then send it to the doctor again\./,
    );
    assert.match(
        show,
        // Page review 27 (C): the saved and scanned counts moved to "Ready to complete?", shown only to whoever can update.
        /\.\.\.\(props\.dispensary\.can\.update && progressSegments\.value\.length/,
    );
});

test('DSP-26: the CA\u2019s header is unchanged and the viewer gets its own', () => {
    assert.match(
        show,
        /<PageHeader v-if="dispensary\.viewOnly" class="mb-4 border-b pb-3" title="Dispensing" description="The medicine the CA prepared for this visit\."/,
    );
    assert.match(
        show,
        // Clinic operation rebuild (owner, 22 Dec 2026, page 10): the CA's head is the prototype's pop-up head.
        /<header v-else class="relative mb-4 pr-12" data-testid="dispensary-header"/,
    );
});

test('DSP-26: "View labels" follows canPreviewLabels and Print follows canPrintLabels', () => {
    assert.match(
        show,
        /v-if="visibleItems\.length && dispensary\.canPreviewLabels"/,
    );
    assert.match(show, /visibleItems\.length && dispensary\.canPrintLabels &&/);
    assert.match(show, /data-testid="view-labels"/);
    // Completed keeps its two outline buttons: for the doctor they read "View labels" and the back link.
    assert.match(
        completed,
        /dispensary\.viewOnly \? 'view-labels' : undefined/,
    );
    assert.match(
        completed,
        /<BackLink\s+v-else-if="dispensary\.backLink"\s+:href="dispensary\.backLink\.href"/,
    );
    assert.match(show, /canPreviewLabels\?: boolean;/);
});

test('DSP-26: the label preview shows no Print button or checklist for a viewer', () => {
    assert.match(labels, /labelCanPrint\?: boolean;/);
    assert.match(
        labels,
        /const canPrint = computed\(\(\) => props\.labelCanPrint !== false\);/,
    );
    assert.match(
        labels,
        /<p v-if="!canPrint" data-testid="label-view-only"> View only\. Printing is done by the CA\. <\/p>/,
    );
    assert.match(labels, /<Button v-if="canPrint" :disabled=/);
    assert.match(labels, /<p v-if="canPrint"> Label size/);
    assert.match(labels, /token: string \| null;/);
});

test('DSP-26: the doctor’s check panel links to the case in Dispensary', () => {
    // Daniel (DD-118 pattern): the link is underlined and 44 px tall below 640 px.
    assert.match(
        panel,
        /min-h-11 items-center text-xs font-medium text-brand-strong underline underline-offset-4 sm:min-h-0/,
    );
    assert.match(
        panel,
        /<Link v-if="check\.viewUrl" :href="check\.viewUrl"[^>]*data-testid="dispensary-check-view" >View in Dispensary<\/Link >/,
    );
});
