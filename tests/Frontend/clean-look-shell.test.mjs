import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (p) =>
    readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const rail = read('resources/js/components/shell/WorkspaceRail.vue');
const nav = read('resources/js/components/shell/ShellNav.vue');
const header = read('resources/js/components/ui/page-header/PageHeader.vue');
const sheet = read('resources/js/components/ui/sheet/SheetContent.vue');

test('the rail always shows the active branch: a 3-letter chip with the full name as its accessible name and tooltip', () => {
    assert.match(rail, /data-test="rail-branch"/);
    assert.match(rail, /Active branch: \$\{branch\.name\}/);
    assert.match(rail, /branch\.code\.slice\(0, 3\)/);
});

test('the folded panel gives every department icon a visible tooltip and the selected one uses the blue primary', () => {
    assert.match(
        nav,
        /<Tooltip v-if="collapsed">[\s\S]*?<TooltipContent side="right" class="text-\[12\.5px\]">\s*\{\{ area\.title \}\}/,
    );
    assert.match(nav, /\? 'bg-card text-primary shadow-/);
});

test('the open department slides its hubs down and up smoothly, and a closed list cannot be tabbed into', () => {
    // Side panel option C (owner, 11 Dec 2026: "more smooth animation of updown opening").
    assert.match(
        nav,
        /grid transition-\[grid-template-rows,opacity\] duration-300 ease-\[cubic-bezier\(0\.22,1,0\.36,1\)\] motion-reduce:transition-none/,
    );
    assert.match(
        nav,
        /\? 'grid-rows-\[1fr\] opacity-100'\s*: 'grid-rows-\[0fr\] opacity-0'/,
    );
    assert.match(nav, /:inert="!isOpen\(area\) \|\| undefined"/);
    assert.match(
        nav,
        /:aria-expanded="\s*area\.sections\.length > 1 \? isOpen\(area\) : undefined\s*"/,
    );
    // a click on the department you are in only opens or closes its list; another department opens its first hub page
    assert.match(
        nav,
        /props\.phone \? area\.sections\.length > 1 : area\.key === props\.currentKey/,
    );
    assert.match(
        nav,
        /emit\('open', props\.openKey === area\.key \? null : area\.key\)/,
    );
});

test('the page header shows the branch name as a quiet subline', () => {
    assert.match(header, /data-test="page-branch"/);
    assert.match(header, /branchContext\?\.active\?\.name/);
});

test('the drawer close button is a 44 px target', () => {
    assert.match(sheet, /flex size-11/);
});
