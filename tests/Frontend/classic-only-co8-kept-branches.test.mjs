// Classic only, CO-8: the Classic half of v2-branches, kept when its V2 page was removed.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
// Settings page 2 (owner, 31 Dec 2026): the cards and the props type are shared with Business details.
const classic = [
    'resources/js/pages/Branches/Index.vue',
    'resources/js/components/settings/BranchCards.vue',
    'resources/js/types/branches.ts',
]
    .map(read)
    .join('\n');
const tight = (s) => s.replace(/\s+/g, '');

test('Classic Branches keeps its props and opens the branch in the address', () => {
    for (const piece of [
        'id: number;',
        'code: string;',
        'name: string;',
        'timezone: string;',
        'isActive: boolean;',
        'selectedBranchId: number | null;',
        ':open-branch-id="selectedBranchId"',
        'const show = ref(props.openBranchId != null);',
    ]) {
        assert.ok(
            tight(classic).includes(tight(piece)),
            `Classic lacks ${piece}`,
        );
    }
});

test('Classic Branches keeps its wording', () => {
    for (const text of ['Branches', 'Active', 'Inactive', 'Branch details']) {
        assert.ok(
            tight(classic).includes(tight(text)),
            `Classic lacks: ${text}`,
        );
    }
});
