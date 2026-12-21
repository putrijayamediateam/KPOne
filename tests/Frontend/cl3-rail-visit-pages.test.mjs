import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const rail = readFileSync(
    new URL(
        '../../resources/js/components/shell/WorkspaceRail.vue',
        import.meta.url,
    ),
    'utf8',
);
const pattern = new RegExp(
    rail.match(/const VISIT_FRONT_DESK_PAGE = \/(.+)\/;/)[1],
);

test('a visit page, its edit page and its triage page light the Registration area, not Home', () => {
    for (const path of [
        '/visits/KPV-00000006',
        '/visits/KPV-00000006/edit',
        '/visits/KPV-00000006/triage',
    ]) {
        assert.ok(pattern.test(path), path);
    }

    for (const path of [
        '/visits/KPV-00000006/billing',
        '/visits/KPV-00000006/encounter',
        '/visits',
        '/registration',
    ]) {
        assert.ok(!pattern.test(path), path);
    }

    assert.match(rail, /link\.href\.split\('\?'\)\[0\] === '\/registration'/);
    assert.match(
        rail,
        /visitFrontDesk && registrationAreaKey\.value\s*\?\s*registrationAreaKey\.value\s*:\s*visitEncounter && queueAreaKey\.value\s*\?\s*queueAreaKey\.value\s*:\s*'today'/,
    );
});

test('visit billing still lights Billing and the general link matching is unchanged', () => {
    assert.match(
        rail,
        /visitBilling && areas\.value\.some\(\(area\) => area\.key === 'billing'\)/,
    );
    assert.match(
        rail,
        /if \(path\.value !== linkPath && !path\.value\.startsWith\(`\$\{linkPath\}\/`\)\) \{/,
    );
});
