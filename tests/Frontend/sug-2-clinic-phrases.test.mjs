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
    for (const kind of [
        'dosage',
        'frequency',
        'duration',
        'instruction',
        'route',
        'precaution',
    ]) {
        assert.equal(
            plan.match(new RegExp(`phrasesFor\\(\\s*'${kind}'`, 'g'))?.length,
            1,
            kind,
        );
    }

    assert.equal(plan.match(/<ClinicPhraseMenu/g)?.length, 6);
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

test("the pop-up uses the system's own words", () => {
    assert.doesNotMatch(plan, /How often|For how long|× a day|Once a day/);
    assert.match(menu, /'Prescribing phrases'/);
});

test('every order field has "Others" beside its choices, and a value that is not a choice is always in view', () => {
    const row = readFileSync(
        'resources/js/components/clinical/OrderChoiceRow.vue',
        'utf8',
    );
    assert.match(row, /Others\s*<\/button>/);

    for (const field of [
        'dosage',
        'frequency',
        'duration',
        'instruction',
        'route',
    ]) {
        assert.match(
            plan,
            new RegExp(`@others="\\s*openTyped\\(\\s*item,\\s*'${field}'`),
            field,
        );
    }

    const code = plan.slice(
        plan.indexOf('const fieldText ='),
        plan.indexOf('// Owner, 31 Dec 2026: what the doctor typed'),
    );
    const typing = runInNewContext(
        `const typed = { value: {} }, typedKey = () => '', isDose = (i, v) => i.dosage === v + ' tablet', isDays = (i, v) => i.duration === v + ' day';
        const DOSE_CHIPS = [{ value: 1 }], FREQUENCY_CHIPS = [{ value: 'Once daily' }], DAY_CHIPS = [{ value: 5 }], INSTRUCTION_OPTIONS = [{ value: 'After meals' }], routePresets = ['Oral'];
        const phrases = { value: [{ kind: 'instruction', en: 'After food', ms: 'Selepas makan' }] };
        ${ts.transpileModule(code.replace(/item: Pick<[^>]*>/, 'item: any'), { compilerOptions: { target: ts.ScriptTarget.ES2022 } }).outputText}\ntyping`,
    );
    const item = {
        dosage: '1 tablet',
        frequency: 'Once daily',
        duration: '5 day',
        administration_instruction: 'Selepas makan',
        route: '',
    };

    for (const field of [
        'dosage',
        'frequency',
        'duration',
        'instruction',
        'route',
    ]) {
        assert.equal(typing(item, field), false, field);
    }

    assert.equal(typing({ ...item, dosage: '3 tablet' }, 'dosage'), true);
    assert.equal(
        typing({ ...item, frequency: 'Every 6 hours' }, 'frequency'),
        true,
    );
    assert.equal(typing({ ...item, route: 'Rectal' }, 'route'), true);
});

test('only new words from "Others" are kept, after the order is saved, and deleting asks first', () => {
    const code = plan.slice(
        plan.indexOf('const newWords ='),
        plan.indexOf('// The list is a help: if it cannot'),
    );
    const item = {
        dosage: '1.5 tablet',
        frequency: 'Every 6 hours',
        duration: '10 days',
        instruction: 'x'.repeat(61),
        route: 'Oral',
    };
    const newWords = runInNewContext(
        `const orderKey = () => 'a', editSnapshots = { a: JSON.stringify({ dosage: '1 tablet', frequency: 'Every 6 hours', duration: '', instruction: '', route: '' }) };
        const fieldText = (i, f) => i[f], ownWords = (i, f) => i[f] !== 'Oral';
        ${ts.transpileModule(code, { compilerOptions: { target: ts.ScriptTarget.ES2022 } }).outputText}\nnewWords`,
    );
    // Not the unchanged frequency, the quick route, or a text too long for the drug label.
    assert.deepEqual(JSON.parse(JSON.stringify(newWords(item))), [
        { kind: 'dosage', text: '1.5 tablet' },
        { kind: 'duration', text: '10 days' },
    ]);
    assert.match(
        plan,
        /save\(\(\) => \{\s*expandedOrders[^;]*;\s*void changePhrases\('POST'/,
    );
    assert.match(menu, /v-if="phrase\.typed"[\s\S]*?emit\('delete', phrase\)/);
    assert.equal(plan.match(/@delete="askDelete"/g)?.length, 6);
    assert.match(plan, /title="Delete phrase\?"[\s\S]*?destructive/);
});
