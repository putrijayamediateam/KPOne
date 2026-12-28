import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const show = readFileSync('resources/js/pages/Clinical/Show.vue', 'utf8');
const treatment = readFileSync(
    'resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue',
    'utf8',
);
const allergyBar = readFileSync(
    'resources/js/pages/Clinical/Partials/AllergyBar.vue',
    'utf8',
);
const safety = readFileSync(
    'resources/js/pages/Clinical/Partials/AllergyProblemPanel.vue',
    'utf8',
);
// Consultation like the prototype (owner, 20 Dec 2026): the hero card, then two columns; no tabs.
test('Consultation like the prototype (20 Dec 2026): the hero card on top, then two columns (note | treatment plan, documents, history)', () => {
    assert.ok(show.includes('data-testid="consultation-hero"'));
    assert.ok(show.includes('lg:grid-cols-2'));
    assert.doesNotMatch(show, /workspaceTab/);
    assert.doesNotMatch(show, /data-testid="consultation-right"/);
    const record = show.indexOf('data-testid="consultation-record-column"');
    const work = show.indexOf('data-testid="consultation-plan-column"');
    assert.ok(work > record);
    assert.ok(show.indexOf('<TreatmentPlanPanel') > work);
    assert.ok(show.indexOf('ref="treatmentPlanPanelRef"') > work);
    assert.ok(show.indexOf('<ClinicalHistoryPanel') > work);
    assert.ok(show.includes('data-testid="consultation-documents"'));
    assert.ok(show.indexOf('Clinical note') > record);
    assert.ok(show.indexOf('Clinical note') < work);
    assert.ok(
        treatment.includes('data-testid="consultation-treatment-actions"'),
    );
    const actions = treatment.slice(
        treatment.indexOf('data-testid="consultation-treatment-actions"'),
        treatment.indexOf('<Dialog v-model:open="sendOpen">'),
    );
    assert.ok(!actions.includes('Complete Consultation'));
    assert.ok(actions.includes('Save Treatment Plan'));
    assert.ok(treatment.includes('max-h-[calc(100dvh-15rem)]'));
    assert.doesNotMatch(show, /hidden lg:block/);
});
test('Compact safety and moved actions retain selectors, labels and existing guards', () => {
    for (const label of [
        'Choose preset',
        'Add diagnosis',
        'Save clinical record',
        'Call again',
        'Call to treatment room',
        'On Hold',
    ]) {
        assert.ok(
            label === 'Choose preset'
                ? show.includes('<DiagnosisPresetPicker')
                : show.includes(label),
        );
    }

    for (const id of ['recall-patient', 'call-treatment']) {
        assert.ok(show.includes(`data-testid="${id}"`));
    }

    for (const label of [
        'Underlying conditions',
        'Add problem',
        'Resolved problems',
    ]) {
        assert.ok(safety.includes(label));
    }

    // Owner, 28 Dec 2026: allergies are recorded in the blue card; one press records and reviews.
    for (const label of [
        'No known allergies',
        'Still correct',
        '+ Add allergy',
    ]) {
        assert.ok(allergyBar.includes(label), label);
    }

    assert.ok(show.includes('@save-and-hold="saveAndHold"'));
    assert.ok(show.includes('@hold-without-saving="holdWithoutSaving"'));
    assert.ok(show.includes('recordDrifted'));
    assert.ok(
        treatment.includes(
            'New or changed medicine instructions require a current Allergy',
        ),
    );
});

test('Compact orders and vitals retain mounted editors separate from draft state', () => {
    assert.match(
        treatment,
        /expandedOrders = ref<Record<string, boolean>>\(\{\}\)/,
    );
    assert.match(treatment, /item\.public_id \?\? item\.catalogue_public_id/);
    assert.equal(
        (treatment.match(/@click="toggleOrder\(item\)"/g) ?? []).length,
        2,
    );
    assert.equal(
        (
            treatment.match(
                /v-show="[\s\S]*?expandedOrders\[orderKey\(item\)\]/g,
            ) ?? []
        ).length,
        2,
    );
    // Prototype (owner, 21 Dec 2026): no item count; one empty line when the plan has nothing.
    assert.ok(
        treatment.includes('!form.medicines.length && !form.services.length'),
    );
    assert.ok(treatment.includes('item.administration_instruction'));
    assert.ok(show.includes('const vitalsExpanded = ref(false)'));
    // Owner, 28 Dec 2026: vitals are typed in the blue card, so its tiles are the summary (a dash when empty).
    assert.match(show, /Record\s+vital\s+signs/);
    assert.ok(show.includes('Vital signs'));
    assert.ok(show.includes('data-testid="consultation-hero-vitals"'));
    assert.ok(show.includes("key.startsWith('vitals.')"));
    assert.ok(safety.includes('Condition details'));
});

test('Patient card and small type use existing patient permission, with clinical save inside the note card', () => {
    assert.ok(show.includes('consultation-workspace'));
    assert.ok(show.includes('font-size: 12.5px'));
    assert.ok(
        show.includes(
            "page.props.auth.permissions.includes('patients.view.organisation')",
        ),
    );
    assert.ok(show.includes('View profile'));
    const left = show.indexOf('data-testid="consultation-left"');
    assert.ok(show.indexOf('{{ clinical.patient.name }}') > left);
    assert.ok(show.indexOf('<AllergyProblemPanel') > left);
    assert.ok(
        show.indexOf('Save clinical record') <
            show.search(/>\s*Diagnoses\s*<\/h2>/),
    );
});

test('Payment badge is read-only, Panel note is conditional, and visit metadata has a slim card', () => {
    assert.match(show, /\{\{\s*clinical\.visit\.paymentMethodLabel\s*\}\}/);
    assert.ok(show.includes('v-if="clinical.visit.isPanel && panelNote"'));
    assert.ok(show.includes('data-testid="consultation-payment-method"'));
    assert.ok(show.includes('data-testid="consultation-panel-note"'));
    // Prototype (owner, 21 Dec 2026): the visit reason is in the blue card's line, not a second bar.
    assert.ok(!show.includes('data-testid="consultation-visit-bar"'));
    assert.ok(show.includes('height: 30px'));
    assert.ok(show.includes(':deep(button[class])'));
    assert.ok(show.includes('font-size: 12px'));
    assert.equal(
        (treatment.match(/space-y-1 border-t border-border\/70 py-2/g) ?? [])
            .length,
        2,
    );
    assert.doesNotMatch(
        safety,
        />No active structured conditions recorded\.<\/span/,
    );
});

test('Yezza grid aligns patient halves and groups the full record into one card', () => {
    assert.ok(show.includes('data-testid="consultation-patient-grid"'));
    // Owner, 28 Dec 2026: the card below holds only the conditions, so it no longer splits in two halves.
    assert.ok(!safety.includes('allergies'));
    // Page review 20: the queue number shows once, in the header chip.
    assert.ok(!show.includes('Queue No:'));
    const card = show.slice(
        show.indexOf('data-testid="consultation-record-card"'),
        show.indexOf('</form>'),
    );

    for (const label of ['Clinical note', 'Diagnoses']) {
        assert.ok(card.includes(label));
    }

    // Owner, 28 Dec 2026: "Record vital signs" turns the blue card's tiles into boxes, above the columns.
    assert.ok(
        show.indexOf('data-testid="consultation-vitals-bar"') <
            show.indexOf('data-testid="consultation-columns"'),
    );

    assert.ok(
        show
            .slice(
                show.indexOf('data-testid="consultation-hero"'),
                show.indexOf('data-testid="consultation-columns"'),
            )
            .includes('Save clinical record'),
    );
    assert.doesNotMatch(card, />\s*Priority\s*</);
    assert.ok(
        show.includes('title="Structured codes are optional in Phase 2A."'),
    );
    assert.ok(treatment.includes('title="Clinical orders only.'));
});

test('Consultation keeps the side panel, a written back link and a one-line name while hiding an empty Panel note', () => {
    const layout = readFileSync(
        'resources/js/layouts/ClinicLayout.vue',
        'utf8',
    );
    assert.ok(layout.includes('focusMode: false'));
    assert.ok(layout.includes('v-if="!focusMode"'));
    // Owner, 21 Dec 2026: the consultation shows the side panel like the prototype.
    assert.ok(!show.includes('focusMode: true'));
    assert.ok(show.includes('data-testid="consultation-back-to-board"'));
    assert.ok(show.includes('← Back to the queue board'));
    assert.ok(
        show.includes(
            'class="text-[24px] leading-tight font-semibold break-words text-foreground"',
        ),
    );
    assert.ok(show.includes(':title="clinical.patient.name"'));
    assert.ok(
        show.includes(
            'const panelNote = computed(() => props.clinical.visit.panelNote)',
        ),
    );
    assert.ok(show.includes('data-testid="consultation-vitals-bar"'));
    assert.ok(show.includes('title="Record vital signs"'));
});

test('The conditions card keeps its title, summary and action rows', () => {
    assert.ok(safety.includes('data-testid="underlying-conditions-summary"'));
    const underlying = safety.slice(
        safety.indexOf('data-testid="underlying-conditions-summary"'),
        safety.indexOf('<details v-if="problems.active.length"'),
    );
    assert.ok(
        underlying.indexOf('Underlying conditions') <
            underlying.indexOf('problems.active.length'),
    );
    assert.ok(
        underlying.indexOf('problems.resolved.length') <
            underlying.indexOf('Add problem'),
    );
});
