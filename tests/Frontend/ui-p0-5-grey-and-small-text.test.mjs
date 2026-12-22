import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';

// UI-P0-5 (UI consistency audit 15 Dec 2026, items C-01 and Y-01; DESIGN.md): no text in the forbidden greys
// #86868b or #8a8a93, and no text below the 12 px floor. Kept on purpose: the owner-approved 11 px pill count badge
// (PAGE-REVIEW-PLAYBOOK section 3), printed documents with their own budgets, and the two miniature drawings.
const root = new URL('../../', import.meta.url).pathname;
const kept = new Set([
    'resources/js/pages/Billing/Print.vue',
    'resources/js/pages/Dispensary/Labels.vue',
    'resources/js/components/queue-display/TvLivePreview.vue',
    'resources/js/components/agents/office/AgentFigure.vue',
    'resources/js/components/agents/office/OfficeScene.vue',
    // Rebuild page 1 (owner, 21 Dec 2026): the Registration board copies the prototype's 11 px chips and counts.
    'resources/js/components/patient-board/RegistrationBoardRows.vue',
    'resources/js/pages/Registration/Index.vue',
    // Rebuild page 2 (owner, 21 Dec 2026): Register visit copies the prototype's 11 px chips, counts and hints.
    'resources/js/pages/Registration/Create.vue',
    'resources/js/pages/Patient/Create.vue',
]);
const generated = /\/(routes|actions|wayfinder)\//;

const files = (dir) =>
    readdirSync(join(root, dir)).flatMap((name) => {
        const path = `${dir}/${name}`;

        if (statSync(join(root, path)).isDirectory()) {
            return generated.test(`${path}/`) ? [] : files(path);
        }

        return /\.(vue|ts|css)$/.test(name) ? [path] : [];
    });
const sources = [...files('resources/js'), ...files('resources/css')].filter(
    (path) => !kept.has(path),
);

test('no text uses the forbidden greys', () => {
    for (const path of sources) {
        const source = readFileSync(join(root, path), 'utf8');
        assert.doesNotMatch(source, /text-\[#(86868b|8a8a93)\]/i, path);
        assert.doesNotMatch(
            source,
            /(?<![-\w])color:\s*#(86868b|8a8a93)/i,
            path,
        );
        assert.doesNotMatch(source, /--muted-2:\s*#86868b/i, path);
    }
});

test('no text below 12 px, except the approved pill count badge', () => {
    for (const path of sources) {
        const source = readFileSync(join(root, path), 'utf8');

        for (const match of source.matchAll(
            /text-\[(?:9|10|10\.5|11|11\.5)px\]/g,
        )) {
            const before = source.slice(match.index - 80, match.index);
            // Rebuild page 5 (owner, 22 Dec 2026, "sama mcm prototype"): the review pop-up's tile labels and
            // Same IC / Match tags are 11px, as in the prototype.
            const reviewTileLabel =
                match[0] === 'text-[11px]' &&
                path.endsWith('RegistrationReview/Show.vue');
            assert.ok(
                reviewTileLabel ||
                    (match[0] === 'text-[11px]' &&
                        /(?:rounded-full bg-primary px-1\.5 py-px |bg-primary! py-px! )$/.test(
                            before,
                        )),
                `${path}: ${match[0]}`,
            );
        }

        assert.doesNotMatch(
            source,
            /font-size:\s*(?:9|10|10\.5|11|11\.5)px/,
            path,
        );
    }
});
