import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compileTemplate, parse } from '@vue/compiler-sfc';

// HR-7a payroll setup (TEAM.md decision 43; HR-PLAN 14.2 and 14.6, Daniel's early look folded in).
const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
const files = {
    page: 'resources/js/pages/HR/Payroll.vue',
    profile: 'resources/js/components/hr/payroll/ProfileSheet.vue',
    table: 'resources/js/components/hr/payroll/TableSheet.vue',
    rm: 'resources/js/components/hr/payroll/RmInput.vue',
    note: 'resources/js/components/hr/payroll/AccountantNote.vue',
};
// The page's script lives in its shared composable (V2 Payroll); the template is still read from the page.
// The sheets' scripts live in shared composables (V2 Payroll); their templates are still read from the .vue files.
const sheetComposables = {
    profile: 'resources/js/composables/hr/useProfileSheet.ts',
    table: 'resources/js/composables/hr/useTableSheet.ts',
    sheet: 'resources/js/composables/hr/useMtdScheduleSheet.ts',
};
const source = Object.fromEntries(
    Object.entries(files).map(([k, p]) => [
        k,
        k === 'page'
            ? `${read(p)}\n${read('resources/js/composables/hr/usePayrollPage.ts')}`
            : sheetComposables[k]
              ? `${read(p)}\n${read(sheetComposables[k])}`
              : read(p),
    ]),
);
const types = read('resources/js/components/hr/payroll/types.ts');
const template = (key) => parse(read(files[key])).descriptor.template.content;

test('the new page and components compile', () => {
    for (const [key, path] of Object.entries(files)) {
        assert.deepEqual(
            compileTemplate({ id: key, source: template(key), filename: path })
                .errors,
            [],
            path,
        );
    }
});

test('every payroll page carries the accountant line, and only the reject and end pop-ups are red', () => {
    assert.match(
        template('note'),
        /Statutory\s+figures\s+come\s+from\s+the\s+tables\s+the\s+clinic\s+entered\s+and\s+checked\s+in\s+KPJaya\.\s+Check\s+them\s+against\s+current\s+law\s+\(official\s+KWSP\/EPF,\s+PERKESO\/SOCSO,\s+HRD\s+Corp\s+and\s+LHDN\s+schedules\)\s+before\s+real\s+use\.\s+Synthetic\s+data\s+only\./,
    );
    assert.match(template('page'), /<AccountantNote \/>/);
    assert.match(
        types,
        /status === 'confirmed' \|\| status === 'checked' \? 'success' : 'neutral'/,
    );

    for (const key of Object.keys(files)) {
        assert.doesNotMatch(
            source[key],
            /tone="danger"|'danger'|text-red|bg-red/m,
            files[key],
        );
        // Owner, 28 Dec 2026 (confirm pop-ups, design E): the two confirm pop-ups on the page, nothing else.
        assert.equal(
            source[key].match(/destructive(?=\s*$|=")/gm)?.length ?? 0,
            key === 'page' ? 2 : 0,
            files[key],
        );
    }
});

test('money is shown with the shared myr() and typed with a fixed RM prefix', () => {
    assert.match(source.page, /import \{ myr \} from '@\/types\/billing';/);
    assert.match(template('rm'), /aria-hidden="true"\s*>RM<\/span/);
    assert.match(template('rm'), /inputmode="decimal"/);
    assert.match(template('profile'), /In RM\. For example 2,500\.00/);
    assert.match(types, /day: 'numeric',\s*month: 'short',\s*year: 'numeric'/);
});

test('the table sheet names each band, keeps its error under the row and ships no figure', () => {
    const t = template('table');
    assert.match(t, /:aria-label="`Remove band \$\{i \+ 1\}`"/);
    assert.match(
        t,
        /errors\.value\[`rows\.\$\{i\}\.\$\{field\}`\]|rowError\(i, 'from'\)/,
    );
    assert.match(t, /rowError\(i, 'employee'\)/);
    assert.match(t, /Leave\s+"To" empty on the last band for "and above"\./);
    assert.doesNotMatch(source.table, /\b(11|13|0\.5|0\.2)\s*%/);
});

test('a no is an outline button; the person who entered it sees why they cannot decide', () => {
    const page = template('page');

    // Confirm is the one main button of the person's pop-up (owner, 28 Dec 2026).
    assert.match(
        page,
        /variant="outline"[\s\S]{0,200}data-test="profile-reject"/,
    );
    assert.match(page, /data-test="profile-confirm"/);

    // A table is checked or rejected inside its pop-up (owner pick 2B, 28 Dec 2026).
    const tables = readFileSync(
        'resources/js/components/hr/payroll/TablesPolicy.vue',
        'utf8',
    );
    assert.match(
        tables,
        /variant="outline"[\s\S]{0,200}data-test="table-reject"/,
    );
    assert.match(tables, /data-test="table-check"/);
    assert.match(page, /\{\{ person\.waiting\.decideRefusal \}\}/);
    assert.match(tables, /\{\{ open\.row\.decideRefusal \}\}/);
    assert.match(
        page,
        /\(now\s+\{\{\s*money\(person\.current\.rateSen\)\s*\}\}\s*\)/,
    );
});
