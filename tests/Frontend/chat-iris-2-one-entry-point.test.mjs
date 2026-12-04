// CHAT-IRIS-2 (docs/agents/CHAT-IRIS-2-BRIEF.md): Iris is the one place to ask. Ask KPJaya and the Space quick questions are
// gone; a Space shows a few example chips that only open Iris with the question typed.
import assert from 'node:assert/strict';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import test from 'node:test';

const url = (path) => new URL(`../../${path}`, import.meta.url);
const read = (path) => readFileSync(url(path), 'utf8');
const exists = (path) => existsSync(url(path));
const vueFiles = (dir) =>
    readdirSync(url(dir), { recursive: true })
        .filter((name) => String(name).endsWith('.vue'))
        .map((name) => `${dir}/${name}`);

test('the Ask KPJaya page, the Space ask panel and their routes are gone', () => {
    assert.equal(exists('resources/js/pages/Agents/Assistant.vue'), false);
    assert.equal(
        exists('resources/js/components/spaces/SpaceAskPanel.vue'),
        false,
    );

    const routes = read('routes/web.php');
    assert.doesNotMatch(routes, /agents\/assistant|agents\.assistant/);
    assert.doesNotMatch(routes, /spaces\/\{space\}\/ask|spaces\.ask/);
    assert.doesNotMatch(
        read('app/Domain/Access/ClinicManagementNavigation.php'),
        /Ask KPJaya/,
    );
    assert.doesNotMatch(
        read('resources/js/lib/clinic-hub-search.ts'),
        /Ask KPJaya/,
    );
});

test('no Space page renders the old ask panel or posts to a Space ask endpoint', () => {
    for (const file of [
        ...vueFiles('resources/js/pages/Spaces'),
        ...vueFiles('resources/js/components/spaces'),
    ]) {
        const source = read(file);
        assert.doesNotMatch(source, /SpaceAskPanel|Quick questions/, file);
        assert.doesNotMatch(source, /\/spaces\/\$\{[^}]+\}\/ask/, file);
    }

    assert.match(
        read('resources/js/pages/Spaces/Show.vue'),
        /<SpaceIrisExamples :examples="irisExamples \?\? \[\]" \/>/,
    );
});

test('the chips render only when Iris is on and open Iris with the question typed, never sending it', () => {
    const chips = read('resources/js/components/spaces/SpaceIrisExamples.vue');

    assert.match(chips, /page\.props\.iris\?\.enabled === true/);
    assert.match(chips, /props\.examples\.length > 0/);
    assert.match(chips, /<section\s+v-if="shown"/);
    assert.match(chips, /const \{ openIris \} = useIris\(\);/);
    assert.match(chips, /@click="openIris\(example\)"/);
    assert.match(chips, /examples\.slice\(0, 3\)/);
    assert.match(chips, /<Badge variant="outline">AI<\/Badge>/);
    assert.doesNotMatch(chips, /requestJson|fetch\(|router\.|axios|v-html/);

    // The panel takes a handed-over question whether it was closed or already open, and only types it.
    const panel = read('resources/js/components/agents/IrisPanel.vue');
    assert.match(panel, /watch\(\[open, draft\]/);
    assert.match(panel, /text\.value = draft\.value;/);
});
