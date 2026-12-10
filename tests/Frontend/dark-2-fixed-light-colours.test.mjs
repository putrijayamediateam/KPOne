import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';

// DARK-2 (2 Dec 2026): a fixed light fill from the demo (#e…/#f… greys and pastel chips) must carry a dark variant
// in the same class list, so no pale surface is left in dark mode (the DARK-1 failure type). Light mode is unchanged.
// Exempt: screens that are white on purpose (the waiting-room TV, the clock photo camera, invoice prints).
const exempt = [
    'pages/QueueDisplay/Screen.vue',
    'components/hr/attendance/ClockPhotoDialog.vue',
    'pages/Billing/Print.vue',
];
const files = (dir) =>
    readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);

        return statSync(path).isDirectory()
            ? files(path)
            : path.endsWith('.vue')
              ? [path]
              : [];
    });
const root = new URL('../../resources/js/', import.meta.url).pathname;

test('every fixed light fill has a dark variant beside it', () => {
    const offenders = [];

    for (const path of [
        ...files(join(root, 'pages')),
        ...files(join(root, 'components')),
    ]) {
        if (exempt.some((name) => path.endsWith(name))) {
            continue;
        }

        const source = readFileSync(path, 'utf8');

        for (const match of source.matchAll(
            /bg-\[#[ef][0-9a-fA-F]{5}\][^'"`]*/g,
        )) {
            if (!/dark:bg-/.test(match[0])) {
                offenders.push(
                    `${path.replace(root, '')}: ${match[0].slice(0, 60)}`,
                );
            }
        }
    }

    assert.deepEqual(offenders, []);
});

test('the dark "inverse" buttons turn primary blue in dark mode instead of white', () => {
    for (const path of [
        // HR/Dashboard left this list on 2026-12-08 (page review, layout C): its roster button is white on the blue card.
        // Reports/BranchReport left this list on 2026-12-09 (owner approved, Reports hub layout A): Run report is the normal blue button.
        // Inventory/StockValue left this list on 2026-12-09 (owner approved): the journal download button is the normal blue button, like Run report.
    ]) {
        assert.match(
            readFileSync(join(root, path), 'utf8'),
            /bg-foreground[^"']*text-background[^"']*dark:bg-primary dark:text-primary-foreground/,
            path,
        );
    }
});
