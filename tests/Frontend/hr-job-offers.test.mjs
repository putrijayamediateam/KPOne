import assert from 'node:assert/strict';
import test from 'node:test';
import {
    hiringStep,
    nextStep,
} from '../../resources/js/components/hr/applications/offer.ts';

const row = (changes) => ({
    status: 'new',
    purged: false,
    closedAt: null,
    interview: null,
    autoRejectOn: null,
    autoRejectSoon: false,
    type: 'ca',
    offer: null,
    accountRequest: null,
    locumHire: null,
    ...changes,
});

test('the next action follows the step, then the offer and its reply', () => {
    const offer = (reply, late = false) =>
        row({
            status: 'passed',
            offer: { reply, late, replyBy: '5 Jan 2027' },
        });
    const pick = { past: false, taken: false };

    for (const [application, text, due] of [
        [row({}), 'Review application', false],
        [
            row({ autoRejectOn: 'Thu 31 Dec 2026', autoRejectSoon: true }),
            'Closes Thu 31 Dec 2026',
            true,
        ],
        [
            row({ status: 'scheduling', interview: { picks: [pick] } }),
            'Confirm interview time',
            true,
        ],
        [row({ status: 'passed' }), 'Issue offer letter', false],
        [offer(null), 'Offer reply by 5 Jan 2027', false],
        [offer(null, true), 'Offer reply by 5 Jan 2027', true],
        [offer('accepted'), 'Ask for staff account', false],
        [offer('declined'), 'Offer declined', false],
        [
            row({ status: 'passed', accountRequest: { status: 'open' } }),
            'Waiting for the staff account',
            false,
        ],
        [
            row({ status: 'failed', closedAt: '20 Dec 2026' }),
            'Closed 20 Dec 2026',
            false,
        ],
    ]) {
        assert.deepEqual(nextStep(application), { text, due });
    }
});

test('the step line shows where an application is, or where it stopped', () => {
    const at = (status, screening = null, offer = null) =>
        hiringStep({ status, screening, offer });

    assert.deepEqual(at('new'), { at: 0, closed: false });
    assert.deepEqual(at('scheduling'), { at: 2, closed: false });
    assert.deepEqual(at('passed'), { at: 3, closed: false });
    assert.deepEqual(at('passed', null, { reply: 'accepted' }), {
        at: 4,
        closed: false,
    });
    assert.deepEqual(at('passed', null, { reply: 'declined' }), {
        at: 3,
        closed: true,
    });
    assert.deepEqual(at('failed'), { at: 2, closed: true });
    assert.deepEqual(at('withdrawn'), { at: 0, closed: true });
    assert.deepEqual(at('not_taken_forward', { outcome: 'reject' }), {
        at: 1,
        closed: true,
    });
});
