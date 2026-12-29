import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// CAT-1 (Catalogue & settings team): labels, phone layout and row actions on
// the catalogue screens. Design debt DD-13 (Medicine).

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const template = (source) =>
    source.slice(
        source.indexOf('<template>'),
        source.lastIndexOf('</template>'),
    );

const medicine = template(read('resources/js/pages/Medicine/Index.vue'));
const service = template(read('resources/js/pages/ClinicalService/Index.vue'));

// Every opening tag of the given component, with its attributes.
const tags = (source, name) =>
    [...source.matchAll(new RegExp(`<${name}(?=[\\s>])[^>]*>`, 'g'))].map(
        (match) => match[0],
    );
const idOf = (tag) => tag.match(/\s(:?id)="([^"]+)"/);

// A field counts as labelled when it has an id and a <Label> or <label>
// points at that same id with for / :for (the same expression).
const assertEveryFieldLabelled = (source, name, component) => {
    const fields = tags(source, component);
    assert.ok(fields.length > 0, `${name}: expected ${component} fields`);

    for (const field of fields) {
        const id = idOf(field);
        assert.ok(id, `${name}: ${component} without an id: ${field}`);
        const attribute = id[1] === ':id' ? ':for' : 'for';
        assert.ok(
            source.includes(`${attribute}="${id[2]}"`),
            `${name}: no visible label points at ${id[1]}="${id[2]}"`,
        );
    }
};

// Prototype parity (owner, 18 Dec 2026): the list on the left only picks a product; Edit, Mark controlled and the
// named "..." menu sit on the selected product card.
test('DD-13: the selected medicine card has Edit and Mark controlled; status and allergy actions sit on their own card', () => {
    const panel = medicine.slice(
        medicine.indexOf('data-testid="medicine-panel"'),
    );
    assert.match(panel, /@click="openEdit\(selected\)"/);
    assert.match(
        panel,
        /data-action="toggle-controlled"[\s\S]*?@click="pendingControlled\.row = selected"/,
    );
    // Prototype parity (owner, 20 Dec 2026): the "..." menu left; Deactivate and Drug groups sit on the
    // Status and allergy check card, as in the prototype.
    const card = panel.slice(
        panel.indexOf('data-testid="medicine-status-allergy"'),
    );
    assert.match(card, /@click="requestToggle\(selected\)"/);
    assert.match(
        card,
        /data-action="edit-allergy-groups"[\s\S]*?@click="openGroups\(selected\)"/,
    );
});

test('DD-13: Medicine shows cards with prices, status and actions on a phone', () => {
    assert.match(
        medicine,
        /<section\s+class="grid gap-3 lg:hidden"\s+aria-label="Medicine catalogue"\s*>/,
    );
    assert.match(medicine, /data-testid="medicine-card"/);
    assert.match(medicine, /<div class="hidden min-w-0 gap-0\.5 lg:grid">/);

    const cards = medicine.slice(
        medicine.indexOf('data-testid="medicine-card"'),
        medicine.indexOf('<div class="hidden min-w-0 gap-0.5 lg:grid">'),
    );
    assert.match(cards, /<dl\s+v-if="setup\.canManagePrices"/);
    assert.match(cards, /Self-pay/);
    assert.match(cards, /<StatusBadge/);
    assert.match(cards, /v-if="row\.isControlled"/);
    assert.match(cards, /class="min-h-11 min-w-11"/);
    assert.match(cards, /@click="openEdit\(row\)"/);
    assert.match(cards, /@select="requestToggle\(row\)"/);
    assert.match(cards, /@select="openGroups\(row\)"/);
    // Up to three drug groups on a card; the rest are counted, and the full
    // list stays in the Drug groups dialog (Daniel's review).
    assert.match(cards, /row\.allergyGroups\.slice\(0, 3\)\.join\(', '\)/);
    assert.match(
        cards,
        /\+\s*\{\{\s*row\.allergyGroups\.length - 3\s*\}\}\s*more/,
    );
});

test('catalogue filters have connected labels and the lists follow the list width', () => {
    for (const [name, source] of [
        ['Medicine', medicine],
        ['Clinical Service', service],
    ]) {
        assertEveryFieldLabelled(
            source.slice(0, source.indexOf('</form>')),
            name,
            'Input',
        );
        // Prototype parity (owner, 18 Dec 2026): status is filtered with pills, not a select.
        assert.match(source, /role="group"\s+aria-label="Status"/);
        // Clean Look stage 3: Medicine and Clinical Service use PageFrame (which sets the page width) instead of their own max-w-7xl wrapper.
        assert.match(source, /<PageFrame width="wide">/);
        // Catalogue tabs (owner request 2026-11-29): the single Add button, with its Plus icon, is the shared menu.
        assert.match(
            source,
            /<CatalogueAddMenu\s+v-if="canEditItem"\s+current="(medicine|service)"\s+@add="openCreate"/,
        );
        // Page review C (owner, 9 Dec 2026): Medicine and Service sit in the one Catalogue hub, with the same header and tab row as SKUs.
        assert.match(
            source,
            /<InventoryHubTabs hub="setup" current="(medicine|service)" \/>/,
        );
        assert.doesNotMatch(source, /<InventoryHubLinks/);
    }
});

test('Clinical Service shows cards on a phone with Edit and Activate named per service', () => {
    assert.match(service, /data-testid="service-card"/);
    // Prototype parity (owner, 18 Dec 2026): a list on the left; Edit sits on the phone card and the selected card.
    assert.match(service, /<div class="hidden min-w-0 gap-0\.5 lg:grid">/);
    assert.equal(
        (service.match(/:aria-label="`Edit \$\{row\.displayName\}`"/g) ?? [])
            .length,
        1,
    );
    assert.match(service, /:aria-label="`Edit \$\{selected\.displayName\}`"/);
    assert.match(service, /<EmptyState/);
});
