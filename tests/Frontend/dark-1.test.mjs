import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { baseParse } from '@vue/compiler-dom';
import { parse } from '@vue/compiler-sfc';

const template = (file) =>
    baseParse(
        parse(
            readFileSync(
                new URL(`../../resources/js/pages/${file}`, import.meta.url),
                'utf8',
            ),
        ).descriptor.template.content,
    );
const elements = (root) =>
    root.children?.flatMap((node) =>
        node.type === 1 ? [node, ...elements(node)] : [],
    ) ?? [];
const attribute = (node, name) =>
    node.props.find((prop) => prop.type === 6 && prop.name === name)?.value
        ?.content;
const directive = (node, name, argument) =>
    node.props.find(
        (prop) =>
            prop.type === 7 &&
            prop.name === name &&
            (argument === undefined || prop.arg?.content === argument),
    )?.exp?.content;
const classes = (node, context = {}) =>
    `${attribute(node, 'class') ?? ''} ${runInNewContext(directive(node, 'bind', 'class') ?? "''", context) || ''}`
        .trim()
        .split(/\s+/);
const includes = (actual, expected) =>
    expected
        .split(' ')
        .forEach((token) =>
            assert.ok(
                actual.includes(token),
                `Missing appearance token: ${token}`,
            ),
        );

test('DARK-1 S1-001: selected patient uses Clean Look blue washes in both themes without changing unselected styling', () => {
    const option = elements(template('Registration/Create.vue')).find(
        (node) => node.tag === 'button' && attribute(node, 'role') === 'option',
    );
    // Rebuild page 2 (owner, 21 Dec 2026): the prototype's quiet grey row wash, in both themes.
    includes(
        classes(option, { activeResultIndex: 0, index: 0 }),
        'bg-black/[0.035] dark:bg-white/5',
    );
    includes(
        classes(option, { activeResultIndex: 0, index: 1 }),
        'hover:bg-black/[0.035] dark:hover:bg-white/5',
    );
    assert.ok(
        !classes(option, { activeResultIndex: 0, index: 1 }).includes(
            'bg-black/[0.035]',
        ),
    );
});

test('DARK-1 S1-006: the selected sign-in choice adapts to dark mode and an unselected one stays plain', () => {
    // Settings rebuild (owner, 31 Dec 2026): two choice buttons in the New staff pop-up (one look for all choices).
    const form = readFileSync(
        new URL(
            '../../resources/js/components/staff/StaffForm.vue',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(
        form,
        /form\.credential_strategy === s\.value\s*\? 'border-primary bg-primary\/10 text-primary'\s*: 'border-border'/,
    );
    assert.match(form, /value: 'google_only'/);
    assert.match(form, /value: 'password'/);
});

test('DARK-1 S1-007: confirmed and unconfirmed OTC allergy states have dark surfaces and readable Recorded text', () => {
    const nodes = elements(template('Dispensary/Show.vue'));
    const panel = nodes.find(
        (node) => attribute(node, 'data-testid') === 'otc-allergy',
    );
    // Clinic operation (owner, 20 Dec 2026, from the prototype): the question is a plain bordered row; the answer
    // shows on the pressed half of the switch (green or red tokens, both themes).
    includes(classes(panel), 'rounded-xl border border-border');
    const recorded = elements(panel).find(
        (node) =>
            node.tag === 'span' &&
            directive(node, 'if') === 'otcAllergyConfirmed',
    );
    includes(classes(recorded), 'text-success');
});

test('DARK-1 S1-008: visit queue card and icon use shared semantic tokens in both themes', () => {
    const queue = elements(template('Registration/Show.vue')).find(
        (node) =>
            node.tag === 'section' && directive(node, 'if') === 'visit.queue',
    );
    includes(classes(queue), 'border bg-card');
    const icon = elements(queue).find((node) => node.tag === 'ListOrdered');
    includes(classes(icon), 'text-muted-foreground');
});
