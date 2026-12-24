import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// REG-STAGE4: "Today by branch" on the Registration board. The server decides who gets the counts (visits.view.branch
// and branch_context.switch.organisation); the page only offers the toggle when it received them.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const index = read('resources/js/pages/Registration/Index.vue');
const panel = read(
    'resources/js/components/registration/BranchesTodayPanel.vue',
);
const controller = read('app/Http/Controllers/RegistrationController.php');

test('the toggle and the panel exist only when the server sent the counts', () => {
    assert.match(index, /branchesToday: BranchesToday \| null;/);
    // Rebuild page 1 (owner, 21 Dec 2026): "All branches" is an option in the prototype's branch box.
    assert.match(
        index,
        /\.\.\.\(branchesToday\s*\?\s*\[\{ value: 'all', label: 'All branches' \}\]/,
    );
    assert.match(
        index,
        /<BranchesTodayPanel\s+v-if="showAllBranches && branchesToday"/,
    );
    assert.match(index, /<QrIntakeTable\s+v-else-if="isQrIntake && qrIntakes"/);
    assert.match(index, /router\.reload\(\{ only: \['branchesToday'\] \}\)/);
    assert.match(index, /onBeforeUnmount\(stopBranchesTimer\)/);
});

test('the panel shows the demo columns, a Total row, the QR table and the counts-only note', () => {
    for (const label of [
        'Branch',
        'Registered',
        'Waiting',
        'With doctor',
        'Done',
        'Longest wait',
        'Long wait',
        'Total',
    ]) {
        assert.ok(panel.includes(label), label);
    }

    assert.match(panel, /QR check-ins waiting for review/);
    assert.ok(
        panel
            .replace(/\s+/g, ' ')
            .includes(
                'Counts only. Registering, calling and QR review still happen at each branch.',
            ),
    );
    assert.match(panel, /v-if="today\.qr"/);
    assert.match(panel, /WAITING_RED_MINUTES/);
});

test('the controller passes the counts from the directory service and nothing else changes', () => {
    assert.match(
        controller,
        /'branchesToday' => fn \(\) => \$directory->branchesToday\(\$request->user\(\)\)/,
    );
});

test('choosing Today or Online Check-in Requests leaves the all-branch counts', () => {
    assert.match(
        index,
        /const selectView = \(value: string\) => \{[^]*?branchScope\.value = 'mine';/,
    );
});

test('Long wait is a dot-and-word chip, the threshold is stated, and a phone gets cards', () => {
    assert.match(panel, /rounded-full bg-red-100/);
    assert.match(panel, /size-1\.5 rounded-full bg-current/);
    assert.ok(
        panel
            .replace(/\s+/g, ' ')
            .includes('waiting {{ WAITING_RED_MINUTES }} minutes or more'),
    );
    assert.match(panel, /<ul class="[^"]*sm:hidden"/);
    assert.match(panel, /class="hidden overflow-x-auto sm:block"/);
    assert.match(panel, /data-branch-card/);
});
