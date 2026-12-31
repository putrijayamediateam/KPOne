import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const plan = readFileSync(
    'resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue',
    'utf8',
);
const menu = readFileSync(
    'resources/js/components/clinical/ClinicPhraseMenu.vue',
    'utf8',
);

test('each kind of clinic phrase has one menu, and it goes to the matching field', () => {
    for (const kind of ['frequency', 'duration', 'instruction', 'precaution']) {
        assert.equal(
            plan.match(new RegExp(`phrasesFor\\(\\s*'${kind}'`, 'g'))?.length,
            1,
            kind,
        );
    }

    assert.equal(plan.match(/<ClinicPhraseMenu/g)?.length, 4);
});

test('the menu hides when the clinic has no approved phrase, starts in Bahasa Melayu and writes nothing itself', () => {
    assert.match(menu, /<DropdownMenu v-if="phrases\.length">/);
    assert.match(menu, /@select="emit\('pick', phrase\[language\]\)"/);
    assert.doesNotMatch(menu, /requestJson|fetch\(|router\.|useForm|v-html/);
    assert.match(plan, /phraseLanguage = ref<PhraseLanguage>\('ms'\)/);
});

test('a precaution already on the order is kept, and the same one is not added twice', () => {
    const code = plan.slice(
        plan.indexOf('const addPrecaution ='),
        plan.indexOf('// Dose × times a day × days'),
    );
    const add = runInNewContext(
        `${ts.transpileModule(code.replaceAll('MedicineFormRow', 'any'), { compilerOptions: { target: ts.ScriptTarget.ES2022 } }).outputText}\naddPrecaution`,
    );
    const item = { precaution: '' };
    add(item, 'Mungkin mengantuk');
    assert.equal(item.precaution, 'Mungkin mengantuk');
    add(item, 'Elakkan alkohol');
    add(item, 'Elakkan alkohol');
    assert.equal(item.precaution, 'Mungkin mengantuk, Elakkan alkohol');
});
