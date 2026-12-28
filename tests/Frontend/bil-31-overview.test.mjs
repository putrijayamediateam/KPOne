import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// BIL-31: the Management Overview tab (owner answers 1A and 8A).

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8').replace(
        /\s+/g,
        ' ',
    );

test('BIL-31: the Insights tabs show Overview only with its permission, after Today', () => {
    const tabs = read('resources/js/components/insights/InsightsTabs.vue');
    assert.match(
        tabs,
        /label: 'Overview', href: '\/insights\/overview', permission: 'insights\.overview\.view\.organisation'/,
    );
    assert.ok(tabs.indexOf("'Overview'") > tabs.indexOf("'Today'"));
    assert.match(tabs, /permissions\.includes\(tab\.permission\)/);
});

test('BIL-31: the overview shows counts and amounts only, with no red or green', () => {
    const page = read('resources/js/pages/Insights/Overview.vue');
    assert.doesNotMatch(page, /text-(red|green|destructive|success)/);
    assert.doesNotMatch(
        page,
        /patientName|patient_id|invoiceNumber|visitNumber|staffName/,
    );
    assert.match(page, /Nothing is waiting\./);
    assert.match(
        page,
        /All Panel bills to date\. The Panel summary report covers at most 31 days\./,
    );
});
