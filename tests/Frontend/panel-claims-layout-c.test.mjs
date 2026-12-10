import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

// Page review 8 Dec 2026, page 106: the owner chose two Panel hubs and layout C for Panel claims.
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const read = (path) => readFileSync(resolve(root, path), 'utf8');
const index = read('resources/js/pages/PanelClaims/Index.vue');
// Page review 109 (8 Dec 2026): the stage line moved into a shared Panel component the claim page uses too.
const journey = read('resources/js/components/panel/ClaimJourney.vue');
const hub = read('resources/js/components/panel/PanelHubTabs.vue');

test('the Panel hub tabs are the shared page-tabs kind, one tab per page the viewer may open', () => {
    assert.match(hub, /<SlidingPill :remember="`panel-\$\{hub\}`" \/>/);
    assert.match(hub, /prefetch/);
    assert.match(
        hub,
        /:aria-current="tab\.key === current \? 'page' : undefined"/,
    );
    assert.match(hub, /\.filter\(\(tab\) => tab\.show\)/);

    for (const [href, permission] of [
        ['/panel-claims', 'panel.claims.manage.branch'],
        ['/panel-claims/follow-up', 'panel.claims.manage.branch'],
        ['/panel-invoices', 'panel.invoices.export.branch'],
        ['/panel-remittances', 'panel.remittances.record.branch'],
        ['/panel-payment-corrections', 'panel.claim_payments.reverse.branch'],
        ['/checkout-settings', 'panels.manage.organisation'],
    ]) {
        assert.match(
            hub,
            new RegExp(
                `href: '${href}',\\s*show: has\\('${permission.replaceAll('.', '\\.')}'\\)`,
            ),
        );
    }

    assert.match(
        hub,
        /'panel\.prices\.propose\.organisation',\s*'panel\.prices\.approve\.organisation'/,
    );
});

test('Panel claims has one header, the hub tabs and no header shortcut buttons', () => {
    assert.match(index, /<Head title="Panel claims" \/>/);
    assert.match(index, /<PanelHubTabs hub="claims" current="claims" \/>/);
    assert.doesNotMatch(index, />Follow-up list</);
    assert.doesNotMatch(index, />Record Panel payment</);
    assert.doesNotMatch(index, /#c2185b|#e0457f|#7a2bd1/);
});

test('the blue top card holds the money still to come, the tiles and the create-claims step', () => {
    const hero = index.slice(
        index.indexOf('data-testid="claims-hero"'),
        index.indexOf('<!-- Clean Look stage 3'),
    );
    assert.match(hero, /myr\(work\.summary\.outstanding\.amountSen\)/);
    assert.match(hero, /data-testid="claims-strip"/);
    assert.match(hero, /v-if="work\.waiting > 0"/);
    assert.match(hero, /@click="confirmingWaiting = true"/);
    assert.equal(
        (index.match(/data-testid="waiting-invoices"/g) ?? []).length,
        1,
    );
});

test('the chosen claim shows its stages, folds photos and logs, and keeps Open claim', () => {
    assert.match(index, /<ClaimJourney :status="work\.selected\.status" \/>/);
    assert.match(journey, /data-testid="claim-journey"/);
    assert.match(
        journey,
        /const journeyStages = \['Prepared', 'Submitted', 'Decision', 'Paid'\] as const;/,
    );
    assert.match(
        index,
        /Photos \(\{\{ work\.selected\.documents\.length \}\}\)/,
    );
    assert.match(index, /Logs \(\{\{ work\.selected\.events\.length \}\}\)/);
    assert.match(
        index,
        /<Link :href="work\.selected\.showUrl">Open claim<\/Link>/,
    );

    // Self-check of the stage map against the server's status labels (PanelClaimDirectoryService::statusLabel).
    const map = Object.fromEntries(
        [...journey.matchAll(/^\s+'?([A-Z][A-Za-z ]+?)'?: (\d),$/gm)].map(
            (m) => [m[1], Number(m[2])],
        ),
    );
    const service = read(
        'app/Domain/Visit/Billing/Services/PanelClaimDirectoryService.php',
    );
    const labels = [
        ...service.matchAll(/'[a-z_]+' => '([A-Z][A-Za-z ]+)',(?: \/\/.*)?$/gm),
    ]
        .map((m) => m[1])
        .filter((label) => label !== 'Unknown');

    for (const label of [
        'Prepared',
        'Submitted',
        'Panel query',
        'Accepted',
        'Rejected',
        'Partially paid',
        'Paid',
    ]) {
        assert.ok(labels.includes(label), `server label ${label}`);
        assert.ok(label in map, `stage for ${label}`);
    }

    assert.equal(map.Prepared, 0);
    assert.equal(map.Paid, 3);
});
