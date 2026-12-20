import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Iris slice 2, the consultation helper (docs/agents/AI-CONSULTATION-DESIGN.md, owner approval 8 Dec 2026): proposals only.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const loose = (text) => text.replace(/\s+/g, ' ');
const show = loose(read('resources/js/pages/Clinical/Show.vue'));
const card = loose(
    read('resources/js/components/agents/IrisConsultationSuggestions.vue'),
);
const plan = loose(
    read('resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue'),
);

test('"Ask Iris" shows only when the server offers it, and only with a note to read', () => {
    assert.match(
        show,
        /<Button v-if="clinical\.encounter\.canAskIris" type="button"[^>]*:disabled=" ?irisBusy \|\| !form\.clinical_note\.trim\(\) ?"[^>]*data-testid="ask-iris"/,
    );
    assert.match(show, /'Iris is reading the note…' : 'Ask Iris'/);
    assert.match(show, /\/encounter\/iris-suggestions`/);
});

test("Add fills the doctor's own drafts through the existing paths; nothing is saved by Iris", () => {
    assert.match(
        show,
        /const addIrisDiagnosis = \(name: string\) => \{ choosePreset\(name\);/,
    );
    assert.match(
        show,
        /treatmentPlanPanelRef\.value\?\.addSuggestedMedicine\(item\)/,
    );
    // The panel keeps its allergy rule: no medicine is added before the allergy review.
    assert.match(
        plan,
        /addSuggestedMedicine: \(item: MedicineSearch\): boolean => \{ if \(!medicineSearchOpen\.value\) \{ return false; \} addMedicine\(item\);/,
    );
    const helper = show.slice(
        show.indexOf('const askIris'),
        show.indexOf('const dismissIris'),
    );
    assert.doesNotMatch(
        helper,
        /form\.(post|patch|put|submit)\(|router\.(post|patch|put)/,
    );
});

test('the card says nothing is saved, and a medicine matching an allergy has no Add button', () => {
    assert.match(card, /Suggestions from Iris/);
    assert.match(card, /Check each one; nothing is saved until you save\./);
    assert.match(
        card,
        /<span v-if="row\.allergen"[^>]*>Allergy recorded: \{\{ row\.allergen \}\}<\/span > <span v-else-if="addedMedicines\.includes\(row\.item\.publicId\)"[^]*?<Button v-else/,
    );
    assert.match(
        card,
        /:class=" ?row\.allergen \? 'text-muted-foreground line-through' : '' ?"/,
    );
    assert.doesNotMatch(card, /border(?!-)/);
});
