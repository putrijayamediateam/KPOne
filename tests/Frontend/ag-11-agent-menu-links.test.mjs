import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('Clinic Management has an icon for the AI agents group', () => {
    const page = read('resources/js/pages/ClinicManagement/Index.vue');

    assert.match(page, /agents: Bot,/);
    assert.match(page, /\bBot,\n/);
});

test('the AI agents group lists the registry, the office and the inbox under their own permissions', () => {
    const nav = read('app/Domain/Access/ClinicManagementNavigation.php');

    assert.match(nav, /\$add\('AI agents', 'agents', \[/);
    assert.match(
        nav,
        /\[\$actor->can\('ai_agents\.view\.organisation'\), 'All agents', .*'agents\.index'\]/,
    );
    assert.match(
        nav,
        /\[\$actor->can\('ai_assistant\.use\.organisation'\), 'Ask KPJaya', .*'agents\.assistant'\]/,
    );
    assert.match(
        nav,
        /\[\$actor->can\('ai_agents\.view\.organisation'\), 'AI Agent Office', .*'agents\.office'\]/,
    );
    assert.match(
        nav,
        /\[\$actor->can\('ai_daily_summary\.view\.branch'\), 'AI daily summary', .*'agents\.daily-summary'\]/,
    );
    assert.match(
        nav,
        /\[\$activeBranch !== null && \$actor->can\('ai_proposals\.view\.branch'\) && \(! \$exact \|\| \$this->branches->hasEffectiveAssignment\(\$actor, \$activeBranch\)\), 'AI Approval Inbox', .*'agents\.inbox'\]/,
    );
});
