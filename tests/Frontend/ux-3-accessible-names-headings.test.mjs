import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { baseParse } from '@vue/compiler-dom';
import { parse } from '@vue/compiler-sfc';

const template = (path) =>
    baseParse(
        parse(readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8'))
            .descriptor.template.content,
    );
const elements = (node) =>
    node.children?.flatMap((child) =>
        child.type === 1 ? [child, ...elements(child)] : [],
    ) ?? [];
const attr = (node, name) =>
    node.props.find((prop) => prop.type === 6 && prop.name === name)?.value
        ?.content;
const bound = (node, name) =>
    node.props.find((prop) => prop.type === 7 && prop.arg?.content === name)
        ?.exp?.content;
const text = (node) =>
    node.children
        .map((child) => (child.type === 2 ? child.content : ''))
        .join('')
        .replace(/\s+/g, ' ')
        .trim();

// SMOKE-1 S1-009 to S1-014: every staff page has exactly one h1, and a board may hide it
// visually with sr-only (design guide sections 4 and 12).
for (const [path, heading] of [
    // Clinic operation (owner, 19 Dec 2026): the page takes its menu name, Registration board.
    ['resources/js/pages/Registration/Index.vue', 'Registration board'],
    ['resources/js/pages/Queue/Index.vue', 'Consultation queue'],
    ['resources/js/pages/QueueDisplay/Screen.vue', 'Queue display'],
]) {
    test(`UX-3: ${path.split('pages/')[1]} has one h1 "${heading}" for screen readers`, () => {
        const nodes = elements(template(path));
        const h1s = nodes.filter((node) => node.tag === 'h1');

        assert.equal(h1s.length, 1);

        if (path.endsWith('Registration/Index.vue')) {
            // Rebuild page 5 (owner, 22 Dec 2026): the Check-in tab titles the page "Check-in requests" like the prototype.
            assert.match(
                readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8'),
                /<h1[^>]*>\s*\{\{\s*isQrIntake \? 'Check-in requests' : 'Registration board'\s*\}\}/,
            );
        } else {
            assert.equal(text(h1s[0]), heading);
        }

        if (
            path.endsWith('Registration/Index.vue') ||
            path.endsWith('Queue/Index.vue')
        ) {
            assert.ok(!attr(h1s[0], 'class')?.split(/\s+/).includes('sr-only'));
            assert.match(attr(h1s[0], 'class'), /text-foreground/);
        } else {
            assert.equal(attr(h1s[0], 'class'), 'sr-only');
        }

        const main = nodes.find((node) => node.tag === 'main');

        assert.ok(main, 'the page keeps its main landmark');
        const first = main.children.find((child) => child.type === 1);

        if (
            path.endsWith('Registration/Index.vue') ||
            path.endsWith('Queue/Index.vue')
        ) {
            assert.equal(first.tag, 'header');
            assert.equal(
                elements(first).find((node) => node.tag === 'h1'),
                h1s[0],
            );
        } else {
            assert.equal(
                first,
                h1s[0],
                'the h1 is the first thing inside main',
            );
        }
    });
}

// Icon-only search boxes: the label held only a magnifier icon, so the box had no name.
for (const [path, name, placeholder] of [
    [
        'resources/js/pages/Registration/Index.vue',
        'Search patients',
        'Patient name or exact Patient No.',
    ],
    [
        'resources/js/pages/Queue/Index.vue',
        'Search patients or queue numbers',
        'Patient or exact Queue number',
    ],
    // Rebuild page 7 (owner, 22 Dec 2026): the directory search moved to the left pane, with the prototype's hint.
    [
        'resources/js/components/patient/PatientDirectoryPane.vue',
        'Search patients',
        'Search name, IC or phone',
    ],
]) {
    test(`UX-3: the search box in ${path.split('pages/')[1]} is named "${name}"`, () => {
        const input = elements(template(path)).find(
            (node) =>
                node.tag === 'input' &&
                attr(node, 'placeholder') === placeholder,
        );
        const label = elements(template(path)).find(
            (node) =>
                node.tag === 'label' &&
                elements(node).some(
                    (child) =>
                        child.tag === 'input' &&
                        attr(child, 'placeholder') === placeholder,
                ),
        );

        assert.ok(input && label, 'the search input still sits in its label');
        const hidden = label.children.find(
            (child) => child.type === 1 && child.tag === 'span',
        );

        assert.equal(attr(hidden, 'class'), 'sr-only');
        assert.equal(text(hidden), name);
    });
}

test('UX-3: each Billing approval limit field is named by its column and the approver', () => {
    const inputs = elements(
        template('resources/js/pages/BillingApprovalLimits/Index.vue'),
    ).filter((node) => node.tag === 'input');

    assert.deepEqual(
        inputs.map((node) => bound(node, 'aria-label')),
        [
            '`Panel approval limit (RM) for ${editing.name}`',
            '`Pay later approval limit (RM) for ${editing.name}`',
        ],
    );
});

test('UX-3: the Panel claim due days field is named', () => {
    const input = elements(
        template('resources/js/pages/PanelSettings/Form.vue'),
    ).find(
        (node) =>
            node.tag === 'Input' &&
            node.props.some(
                (prop) => prop.exp?.content === 'form.claim_due_days',
            ),
    );

    assert.equal(attr(input, 'aria-label'), 'Claim due days after the visit');
});

test('UX-3: the Quick create patient list takes its name from its visible caption', () => {
    const nodes = elements(
        template('resources/js/pages/Registration/Create.vue'),
    );
    const list = nodes.find((node) => attr(node, 'id') === 'patient-results');
    const caption = nodes.find(
        (node) => attr(node, 'id') === 'patient-results-heading',
    );

    assert.equal(attr(list, 'role'), 'listbox');
    assert.equal(attr(list, 'aria-labelledby'), 'patient-results-heading');
    assert.equal(attr(list, 'aria-label'), undefined);
    // The caption says "Recent patients" or "Search results", so the name stays true.
    assert.equal(caption.tag, 'p');
    assert.match(
        caption.children
            .map((child) => child.content?.content ?? '')
            .join('')
            .replace(/\s+/g, ' '),
        /showingRecent \? 'Recent patients' : 'Search results'/,
    );
});

test('UX-3: the Patient identifier fields are named', () => {
    const nodes = elements(template('resources/js/pages/Patient/Show.vue'));
    const byModel = (model) =>
        nodes.find((node) =>
            // Rebuild page 7 (owner, 22 Dec 2026): a long v-model wraps over lines, so the expression is trimmed.
            node.props.some((prop) => prop.exp?.content.trim() === model),
        );

    // Page review (owner, 4 Dec 2026): the type is a chip group named by its visible label, and the number is
    // named by the visible label that wraps it.
    const group = nodes.find((node) => attr(node, 'role') === 'radiogroup');
    const groupLabel = nodes.find(
        (node) => attr(node, 'id') === attr(group, 'aria-labelledby'),
    );
    assert.equal(text(groupLabel), 'Identification type');
    assert.equal(
        attr(byModel('identifierForm.issuing_country_code'), 'aria-label'),
        'Issuing country',
    );
    const valueLabel = nodes.find(
        (node) =>
            node.tag === 'label' &&
            elements(node).includes(byModel('identifierForm.value')),
    );
    assert.ok(valueLabel, 'the identifier number sits inside a visible label');
});
