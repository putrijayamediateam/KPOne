import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// HR-21 foreign worker permits: a credential type flag, a row of the Credentials list (owner, 29 Dec 2026: it
// replaces the warning box), and a line on the staff file and the HR dashboard.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const composable = read('resources/js/composables/hr/useCredentialsPage.ts');

test('a new type sends work_permit only when it expires and is not a health item', () => {
    // Daniel: the permanent answer starts unpicked, and Save waits for it.
    assert.match(composable, /permit: '',/);
    assert.doesNotMatch(composable, /permit: 'no'/);
    assert.match(composable, /Pick Yes or No for Work permit to continue\./);
    assert.match(
        composable,
        /newType\.health !== 'yes' &&\s*newType\.expires === 'yes' &&\s*newType\.permit === 'yes'/,
    );
    assert.match(composable, /work_permit: isPermit\(\),/);
    // A work permit type is permanent, so it is asked once more before it is saved.
    assert.match(
        composable,
        /if \(isPermit\(\) && !permitConfirm\.value\) \{\s*permitConfirm\.value = true;/,
    );
    assert.match(composable, /permits: WorkPermitDue\[\];/);
});

for (const [name, path] of [
    ['Classic', 'resources/js/pages/HR/Credentials.vue'],
]) {
    test(`${name} Credentials: the Work permit choice and the register warnings`, () => {
        const page = read(path);
        assert.match(page, /v-model="newType\.permit"/);
        assert.match(page, /label="Work permit"/);
        assert.match(page, /errors\.work_permit/);
        assert.match(page, /credentialLines\(/);
        assert.match(
            page,
            /Work permit · warn from \$\{t\.warnFromDays\} days/,
        );
    });
}

for (const [name, path] of [
    ['Classic', 'resources/js/pages/HR/StaffFile.vue'],
]) {
    test(`${name} staff file shows its work permit lines`, () => {
        // Owner, 29 Dec 2026: under Needs attention on the blue card, each opening the Credentials tab.
        assert.match(read(path), /v-for="line in file\.workPermits"/);
    });
}

for (const [name, path] of [
    ['Classic', 'resources/js/pages/HR/Dashboard.vue'],
]) {
    test(`${name} dashboard shows the count only when there is one`, () => {
        const page = read(path);
        // Owner, 28 Dec 2026 (layout A): no count of its own; each permit is a To do line the server sends, and only to a
        // viewer who manages credentials.
        assert.match(page, /v-for="\(a, i\) in actions"/);
        assert.doesNotMatch(page, /Needs attention<\/h2>/);
        assert.match(page, /data-test="priority-actions"/);
    });
}
