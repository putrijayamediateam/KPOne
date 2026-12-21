import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Page review 20 (owner, 8 Dec 2026, layout C): the Consultation page in two panes, the work area as pill tabs under
// a progress line, closed by a finish bar with the one Complete consultation button.
const show = readFileSync(
    new URL('../../resources/js/pages/Clinical/Show.vue', import.meta.url),
    'utf8',
);

test('consultation like the prototype (owner, 20 Dec 2026): no tabs; the note on the left, the plan, documents, treatment room and history on the right, all mounted', () => {
    assert.doesNotMatch(show, /<OperationalTabs/);
    assert.doesNotMatch(show, /workTab/);
    const record = show.indexOf('data-testid="consultation-record-column"');
    const plan = show.indexOf('data-testid="consultation-plan-column"');
    assert.ok(record > 0 && plan > record);
    assert.ok(show.indexOf('data-testid="consultation-record-card"') > record);
    assert.ok(show.indexOf('data-testid="consultation-record-card"') < plan);

    for (const id of [
        'consultation-treatment-pane',
        'consultation-documents',
        'consultation-treatment-room',
        'consultation-history-pane',
    ]) {
        assert.ok(show.indexOf(`data-testid="${id}"`) > plan, id);
    }

    assert.match(show, /v-show="showHistory"/);
});

test('the hero card shows the vitals, the triage zone and the wait as tiles, the allergy line and the page links', () => {
    const hero = show.slice(
        show.indexOf('data-testid="consultation-hero"'),
        show.indexOf('data-testid="consultation-columns"'),
    );
    assert.match(hero, /v-for="tile in heroTiles"/);
    assert.match(show, /label: 'Triage zone'/);
    assert.match(show, /label: 'Waited'/);
    assert.match(hero, /data-testid="consultation-allergy-line"/);

    for (const text of [
        'Record vital signs',
        'All past consultations',
        'data-testid="consultation-view-triage"',
        'View profile',
        'data-testid="consultation-view-bill"',
    ]) {
        assert.ok(hero.includes(text), text);
    }

    assert.match(show, /encounterReview\?\.isCurrent === true/);
});

test('the hero card has the held line, the unsaved list and the only Complete consultation button', () => {
    const bar = show.slice(
        show.indexOf('data-testid="consultation-hero"'),
        show.indexOf('data-testid="consultation-columns"'),
    );
    // Prototype (owner, 21 Dec 2026): no summary line; the held line and the unsaved list stay.
    assert.match(bar, /data-testid="held-notice"/);
    assert.match(bar, /Not saved yet:/);
    assert.match(bar, /@click="requestComplete"/);
    assert.equal((show.match(/@click="requestComplete"/g) ?? []).length, 1);
});

test('small fixes: the queue number once, a capitalised sex, no meta line, codes behind Add code', () => {
    assert.doesNotMatch(show, /Queue No:/);
    assert.match(show, /sex\.charAt\(0\)\.toUpperCase\(\)/);
    // Prototype (owner, 21 Dec 2026): the header keeps only the board title; the state is in the blue card.
    assert.doesNotMatch(show, /data-testid="consultation-meta-line"/);
    assert.match(show, /v-if="showCode\(index\)"/);
    assert.match(show, /\+ Add code/);
    assert.doesNotMatch(
        show,
        /tracking-wide text-muted-foreground"\s*>\s*[A-Z ]{5,}\s*</,
    );
});

test('the Allergies card no longer repeats "not yet reviewed" and never claims recorded allergies for an unknown status', () => {
    const panel = readFileSync(
        new URL(
            '../../resources/js/pages/Clinical/Partials/AllergyProblemPanel.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.doesNotMatch(panel, />\s*Allergy status not yet reviewed\s*</);
    assert.match(panel, /v-else-if="allergies\.status === 'has_allergies'"/);
    assert.match(show, /'Allergy status not yet reviewed'/);
});

test('owner follow-ups on 8 Dec: Print MC, a soft waiting pill, a plain View triage link that Back returns from', () => {
    const loose = show.replace(/\s+/g, ' ');
    // Prototype (owner, 21 Dec 2026): Print MC is a blue pill link beside the Issue MC pill.
    assert.match(
        show.replace(/\s+/g, ''),
        /<av-if="clinical\.visit\.currentMedicalCertificate":href=/,
    );
    assert.match(show, /data-testid="consultation-print-mc"/);
    assert.match(
        loose,
        /medical-certificates\/\$\{clinical\.visit\.currentMedicalCertificate\.id\}\?print=1`" target="_blank" rel="noopener"/,
    );
    assert.match(loose, /triageViewUrl\}\?from=consultation`/);
    assert.match(show, /<Head title="Consultation" \/>/);
    const waiting = readFileSync(
        new URL(
            '../../resources/js/components/clinical/WaitingPatientsButton.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(waiting, /variant="ghost"\s+data-testid="patients-waiting"/);
    assert.doesNotMatch(
        waiting,
        /variant="outline"\s+data-testid="patients-waiting"/,
    );
});

test('tab layout C (owner, 8 Dec): Save clinical record is in the hero card, diagnoses are cards with an add tile, rooms and documents are cards', () => {
    const loose = show.replace(/\s+/g, ' ');
    // Save clinical record sits in the hero card and submits the note form by its id.
    assert.match(show, /<form\s+id="consultation-record-form"/);
    assert.match(show, /type="submit"\s+form="consultation-record-form"/);
    assert.ok(
        show.indexOf("'Save clinical record'") <
            show.indexOf('data-testid="record-top-bar"'),
    );
    assert.match(
        loose,
        /data-testid="add-diagnosis-tile"[\s\S]*?@select="choosePreset"/,
    );
    // Prototype (owner, 21 Dec 2026): diagnoses are a list of blue chip-like fields, then a dashed add pill.
    assert.match(
        loose,
        /<div class="flex flex-col gap-2"> <div v-for="\( diagnosis, index \) in form\.diagnoses"/,
    );
    assert.match(
        show.replace(/\s+/g, ''),
        /v-if="\(treatmentRooms\?\.length\?\?0\)<=4"role="radiogroup"aria-label="Treatmentroom"/,
    );
    assert.match(loose, /<OperationalSelect v-else v-model="treatmentRoomId"/);

    for (const id of [
        'document-card-mc',
        'document-card-referral',
        'document-card-attendance',
    ]) {
        assert.ok(show.includes(`data-testid="${id}"`), id);
    }

    const plan = readFileSync(
        new URL(
            '../../resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(plan, /data-testid="treatment-plan-add"/);
    assert.doesNotMatch(plan, /class="rounded border px-2 py-1 text-xs"/);
    const history = readFileSync(
        new URL(
            '../../resources/js/pages/Clinical/Partials/ClinicalHistoryPanel.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(history, /data-testid="history-card"/);
    assert.doesNotMatch(history, /divide-y border-y/);
});

test('tab layout C, Medicines (owner, 8 Dec): Add medicine sits in the top bar and the searches open only when adding', () => {
    const plan = readFileSync(
        new URL(
            '../../resources/js/pages/Clinical/Partials/TreatmentPlanPanel.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.ok(
        plan.indexOf('data-testid="add-medicine"') <
            plan.indexOf('Find medicine'),
    );
    assert.match(plan, /v-if="addingMedicine"\s+id="medicine-search"/);
    assert.match(plan, /v-if="addingService"\s+id="service-search"/);
    assert.match(plan, /addingMedicine\.value = false;/);
    assert.match(plan, /\.join\(', '\);/);
});

test('owner follow-up on 8 Dec: the referral and attendance cards print their current copy in one click, like Print MC', () => {
    const tight = show.replace(/\s+/g, '');
    const loose = show.replace(/\s+/g, ' ');

    for (const [key, testid, route, label] of [
        ['currentReferral', 'referral', 'referrals', 'Print referral'],
        ['currentAttendance', 'attendance', 'attendance', 'Print letter'],
    ]) {
        assert.match(
            tight,
            new RegExp(`<av-if="clinical\\.visit\\.${key}":href=`),
        );
        assert.ok(tight.includes(`data-testid="consultation-print-${testid}"`));
        assert.match(
            loose,
            new RegExp(
                `/${route}/\\$\\{clinical\\.visit\\.${key}\\.id\\}\`" target="_blank" rel="noopener"`,
            ),
        );
        assert.ok(
            tight.includes(
                `/>${label.replace(' ', '')}<spanclass="sr-only">(opensinanewtab)</span>`,
            ),
        );
        assert.match(
            tight,
            new RegExp(
                `v-if="clinical\\.visit\\.${key}"class="text-xsfont-semiboldtext-success">✓Issued·`,
            ),
        );
    }
});

test('build A (owner, 8 Dec): the MC and letters are issued inside the Documents tab through their own pages', () => {
    const tight = show.replace(/\s+/g, '');

    for (const [panel, testid, component] of [
        ['certificates', 'mc', 'MedicalCertificatesIndex'],
        ['referrals', 'referral', 'ReferralsIndex'],
        ['attendance', 'attendance', 'AttendanceIndex'],
    ]) {
        assert.ok(
            tight.includes(
                `aria-controls="consultation-document-panel"data-testid="consultation-open-${testid}"@click="toggleDocument('${panel}')"`,
            ),
            testid,
        );
        assert.ok(
            tight.includes(`:${panel}="${panel}"embedded/>`) &&
                tight.includes(`<${component}`),
            component,
        );
    }

    assert.match(
        show,
        /const MedicalCertificatesIndex = defineAsyncComponent\(/,
    );
    // Each history loads only on request, and again when a full reload (an MC save) drops it.
    assert.match(show, /router\.reload\(\{ only: \[panel\] \}\)/);
    assert.match(show, /value === undefined && documentPanel\.value === panel/);
    // No more new-tab trips to the document pages from the consultation.
    assert.doesNotMatch(
        show,
        /(medical-certificates|referrals|attendance)\?from=consultation/,
    );

    for (const [folder, prop] of [
        ['MedicalCertificates', 'certificates'],
        ['Referrals', 'referrals'],
        ['Attendance', 'attendance'],
    ]) {
        const page = readFileSync(
            new URL(
                `../../resources/js/pages/${folder}/Index.vue`,
                import.meta.url,
            ),
            'utf8',
        ).replace(/\s+/g, ' ');
        // Embedded, the page reloads only its own history and the consultation, so the note draft stays.
        assert.ok(
            page.includes(
                `props.embedded ? router.reload({ only: ['clinical', '${prop}'] }) : router.reload();`,
            ),
            folder,
        );
        assert.match(page, /<Head v-if="!embedded"/);
        assert.match(page, /:is="embedded \? 'div' : 'main'"/);
    }

    const mc = readFileSync(
        new URL(
            '../../resources/js/pages/MedicalCertificates/Index.vue',
            import.meta.url,
        ),
        'utf8',
    ).replace(/\s+/g, ' ');
    assert.match(mc, /headers: \{ 'X-Return-To': 'consultation' \}/);
    assert.match(mc, /\? \{ preserveState: true, headers:/);
    assert.ok(mc.includes('form.post(baseUrl.value, {'));
});
