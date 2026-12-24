import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Q-15 (owner decision 21 Nov 2026; Daniel's note): "N to check" after the doctor's Consultation Completed tab label, only when
// N is above 0: a warning-token pill, visible text aria-hidden plus an sr-only sentence, not interactive.
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const tabs = read('resources/js/components/ui/tabs/OperationalTabs.vue');
const queue = read('resources/js/pages/Queue/Index.vue');
const types = read('resources/js/types/queue.ts');
const service = read('app/Domain/Queue/Services/QueueDirectoryService.php');
const template = tabs.slice(tabs.indexOf('<template>'));

test('the shared tabs render the pill only when a tab has a badge, after the count, with an sr-only sentence', () => {
    assert.match(tabs, /badge\?: \{ text: string; srLabel: string \}/);
    const pill = template.slice(template.indexOf('v-if="tab.badge"'));
    assert.ok(
        template.indexOf('v-if="tab.count !== undefined"') <
            template.indexOf('v-if="tab.badge"'),
    );
    assert.match(pill, /bg-warning-wash/);
    assert.match(pill, /text-warning/);
    assert.match(
        pill,
        /<span aria-hidden="true">\{\{ tab\.badge\.text \}\}<\/span>/,
    );
    assert.match(
        pill,
        /<span class="sr-only">\{\{ tab\.badge\.srLabel \}\}<\/span>/,
    );
    // not a second control: no button, link, handler or live region inside the pill
    const body = pill.slice(0, pill.indexOf('</button>'));

    for (const bad of [
        '<button',
        '<a ',
        '@click',
        'aria-live',
        'role="status"',
        'tabindex',
    ]) {
        assert.ok(!body.includes(bad), `${bad} must not be in the pill`);
    }

    // the existing tab classes the other tests pin stay as they are
    assert.match(
        tabs,
        /class="relative flex h-9 shrink-0 max-lg:h-11 max-sm:px-3/,
    );
    assert.match(tabs, /bg-primary\/10/);
});
