import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { nextTrail, pageName } from '../../resources/js/lib/back-trail.ts';

// Owner, 7 Dec 2026: the back button goes to the KPOne page this tab came from, not a fixed parent.
const at = (url) => ({ path: url.split('?')[0], url });
const walk = (...steps) =>
    steps.reduce(
        (trail, step) =>
            typeof step === 'string'
                ? nextTrail(trail, at(step))
                : nextTrail(trail, at(step.url), step.step),
        [],
    );
const previous = (trail) => trail.at(-2)?.url ?? null;

test('Back returns to the page the tab came from', () => {
    assert.equal(
        previous(walk('/registration', '/visits/V1')),
        '/registration',
    );
    assert.equal(previous(walk('/patients/7', '/visits/V1')), '/patients/7');
});

test('a filter or reload keeps one entry with its latest address', () => {
    const trail = walk('/registration', '/registration?tab=done', '/visits/V1');
    assert.equal(previous(trail), '/registration?tab=done');
});

test('going back steps back instead of piling up; a normal link to an earlier page still adds it', () => {
    const back = { url: '/patients/7', step: 'back' };
    assert.equal(
        previous(walk('/patients', '/patients/7', '/visits/V1', back)),
        '/patients',
    );
    assert.equal(
        previous(walk('/patients', '/patients/7', '/visits/V1', '/patients/7')),
        '/visits/V1',
    );
    assert.equal(previous(walk('/patients/7')), null);
});

test('after a form is sent, Back skips the form page', () => {
    const trail = walk('/patients/7', '/visits/create?patient=7', {
        url: '/visits/V9',
        step: 'replace',
    });
    assert.equal(previous(trail), '/patients/7');
    // Edit visit saves back onto the visit page, which is the page before the form.
    assert.equal(
        previous(
            walk('/registration', '/visits/V1', '/visits/V1/edit', {
                url: '/visits/V1',
                step: 'replace',
            }),
        ),
        '/registration',
    );
});

test('the shared button uses the trail, keeps its own parent as the fallback, and starts with the app', () => {
    const link = readFileSync('resources/js/components/BackLink.vue', 'utf8');
    assert.match(link, /:href="previous\?\.url \?\? href"/);
    assert.match(
        link,
        /previous\.value\.title \? `Back to \$\{previous\.value\.title\}` : 'Back'/,
    );
    assert.match(link, /: `Back to \$\{props\.label\}`/);
    assert.match(link, /props\.plain \? null : previousPage\.value/);
    assert.match(link, /@click="previous && markGoingBack\(\)"/);
    assert.match(
        readFileSync('resources/js/app.ts', 'utf8'),
        /installBackTrail\(router, initialPage\.url, appName\)/,
    );
    assert.match(
        readFileSync('resources/js/pages/PublicCheckInLinks/Index.vue', 'utf8'),
        /<BackLink href="\/clinic-management" label="Clinic Management" \/>/,
    );
});

test('Back names the page by its tab title without the app name', () => {
    assert.equal(
        pageName('Patient Registration - KPOne', 'KPOne'),
        'Patient Registration',
    );
    assert.equal(pageName('KPOne', 'KPOne'), undefined);
    assert.equal(pageName('', 'KPOne'), undefined);
});
