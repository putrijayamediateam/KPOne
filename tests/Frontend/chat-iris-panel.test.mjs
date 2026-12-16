// Iris (CHAT-1, docs/agents/AI-CHATBOX-DESIGN.md section 0): the one app-wide question panel (frontend only, source checks).
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const exists = (path) => existsSync(new URL(`../../${path}`, import.meta.url));
const panel = () => read('resources/js/components/agents/IrisPanel.vue');
const message = () =>
    read('resources/js/components/agents/AskKponeMessage.vue');
const lib = () => read('resources/js/lib/ask-kpone.ts');
const rail = () => read('resources/js/components/shell/WorkspaceRail.vue');

test('the panel talks only to the chat endpoints, renders only when the server turns Iris on, and loads on first open', () => {
    const source = lib();

    assert.match(source, /'\/agents\/chat'/);
    assert.match(source, /\/agents\/chat\/messages/);
    assert.match(source, /\/agents\/chat\/threads\/\$\{id\}/);
    assert.match(source, /\/agents\/chat\/threads\/\$\{id\}\/archive/);
    assert.match(source, /\/agents\/chat\/others\?refused=1/);
    assert.match(source, /X-XSRF-TOKEN/);
    assert.match(panel(), /page\.props\.iris\?\.enabled === true/);
    assert.match(panel(), /<Sheet v-if="enabled" v-model:open="open"/);
    assert.match(
        panel(),
        /if \(now && state\.value === null && !loading\.value\)/,
    );
});

test('one entry point: the rail button above Settings, the small-screen bar button, ⌘J, and no other ask surface', () => {
    const source = rail();

    // Side panel option C (owner, 11 Dec 2026): the Iris row sits in the panel's bottom block, right above Settings.
    assert.match(
        source,
        /<Tooltip v-if="irisEnabled">[\s\S]*data-iris-trigger="rail"[\s\S]*<\/Tooltip>\s*<ShellNav\s+v-if="settingsAreas\.length > 0"/,
    );
    assert.match(source, /data-iris-trigger="rail"/);
    assert.match(source, /data-iris-trigger="bar"/);
    assert.match(source, /<IrisPanel \/>/);
    assert.match(panel(), /event\.metaKey \|\| event\.ctrlKey/);
    assert.match(panel(), /event\.key\.toLowerCase\(\) === 'j'/);
    // The old drawer, its "Ask through Claude" mode and the overview mount are gone.
    assert.equal(
        exists('resources/js/components/agents/AskKponeDrawer.vue'),
        false,
    );
    assert.equal(
        exists('resources/js/components/agents/AskClaudePanel.vue'),
        false,
    );
    assert.doesNotMatch(
        read('resources/js/pages/Insights/Overview.vue'),
        /AskKponeDrawer|askKpone/,
    );
    assert.doesNotMatch(lib(), /agents\/ask'|Claude/);
});

test('the panel is named Iris with the AI chip and the intro line, and never renders answer text as HTML', () => {
    assert.match(panel(), /\{\{ view === 'chat' \? 'Iris' : 'History' \}\}/);
    assert.match(
        panel(),
        /<Badge v-if="view === 'chat'" variant="outline"\s*>AI<\/Badge\s*>/,
    );
    assert.match(lib(), /Iris is an AI\. Answers come from KPJaya's reports\./);

    for (const source of [panel(), message()]) {
        assert.doesNotMatch(source, /v-html/);
    }
});

test('a personal-data refusal shows the exact message and keeps the typed text', () => {
    assert.match(
        lib(),
        /Please don't type identity numbers, phone numbers or emails\./,
    );
    assert.match(panel(), /text\.value = body;/);
    assert.match(panel(), /role="alert"/);
});

test('when the model computer is off the panel says so and offers Try again', () => {
    assert.match(
        lib(),
        /Iris is not available right now\. Nothing was changed\./,
    );
    assert.match(
        lib(),
        /code === 'unavailable' \|\| code === 'agent_unavailable'/,
    );
    assert.match(panel(), /'Iris is not available'/);
    assert.match(panel(), /send\(true\)/);
    assert.match(lib(), /Couldn't answer\. Nothing was changed\. Try again\./);
});

test('the limit and switched-off states disable the box and name the reset date', () => {
    assert.match(panel(), /The monthly AI limit is reached\. It resets on/);
    assert.match(panel(), /v-if="hasInput"/);
    assert.match(panel(), /Iris is switched off\./);
    assert.match(lib(), /code === 'off' \|\| caught\.status === 404/);
});

test('answers show a Figures block, the report link and the AI chip line; a refused answer is a quiet note', () => {
    const source = message();

    assert.match(source, /Figures/);
    assert.match(source, /groupFigures/);
    assert.match(source, /formatDateTime\(g\.items\[0\]\.asOf\)/);
    assert.match(source, /message\.report\.url/);
    assert.match(source, /<Badge variant="outline">AI<\/Badge>/);
    assert.match(lib(), /AI answer\. Check the figures on the report page\./);
    assert.match(source, /v-else-if="message\.refused"/);
    assert.match(source, /data-ask-refused/);
    assert.equal((source.match(/As of \{\{/g) ?? []).length, 1);
});

test('history: own threads, other people (All or Refused), the recorded-view banner, and metadata-only never shows text', () => {
    const source = panel();

    assert.match(source, /View other people's history/);
    assert.match(source, /View refused questions/);
    assert.match(source, /state\?\.canViewOthers/);
    assert.match(
        source,
        /You are viewing someone else's questions\. Every view is\s+recorded\./,
    );
    assert.match(source, /You see who asked and when, never the text\./);
    assert.match(source, /:metadata-only="metadataOnly"/);
    assert.match(message(), /v-if="metadataOnly"/);
    assert.match(lib(), /Text not shown \(metadata only\)\./);
    assert.match(source, /Ask a new question/);
});

test('Enter sends, Shift+Enter makes a new line, one request key per send, and the panel is non-modal with 44 px targets', () => {
    const source = panel();

    assert.match(source, /event\.key === 'Enter' && !event\.shiftKey/);
    assert.match(source, /\{\{ text\.length \}\} \/ \{\{ maxChars \}\}/);
    assert.match(source, /newRequestKey\(\)/);
    assert.match(source, /!retry \|\| lastKey\.value === ''/);
    assert.match(source, /:modal="false"/);
    assert.match(source, /@interact-outside\.prevent/);
    assert.match(source, /aria-live="polite"/);
    assert.match(source, /min-h-11/);
    assert.match(source, /const fill = \(example: string\)/);
    assert.match(source, /text\.value\.trim\(\) === lastSent\.value/);
});
