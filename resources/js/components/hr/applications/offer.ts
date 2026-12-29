import type { Application } from '@/composables/hr/useApplicationsPage';

/** The newest offer letter of a candidate who passed (owner, 28 Dec 2026, prototype idea 19). */
export type Offer = {
    id: string;
    reference: string;
    issuedOn: string;
    replyBy: string;
    /** The reply date has passed without a reply. */
    late: boolean;
    reply: 'accepted' | 'declined' | null;
    repliedOn: string | null;
    lockVersion: number;
};

export const OFFER_REPLY = {
    waiting: { label: 'Waiting for the reply', tone: 'amber' },
    accepted: { label: 'Accepted', tone: 'green' },
    declined: { label: 'Declined', tone: 'red' },
} as const;

/** What HR does next on an application, for the list; `due` marks the ones waiting for HR. */
export const nextStep = (
    a: Pick<
        Application,
        | 'status'
        | 'purged'
        | 'closedAt'
        | 'interview'
        | 'autoRejectOn'
        | 'autoRejectSoon'
        | 'type'
        | 'offer'
        | 'accountRequest'
        | 'locumHire'
    >,
): { text: string; due: boolean } => {
    const due = (text: string) => ({ text, due: true });
    const quiet = (text: string) => ({ text, due: false });

    if (a.status === 'passed' && !a.purged) {
        // Someone already asked for their account before an offer letter was made here.
        if (
            a.locumHire ||
            ['open', 'done'].includes(a.accountRequest?.status ?? '')
        ) {
            return quiet(
                a.locumHire?.signIn ??
                    (a.accountRequest?.status === 'done'
                        ? 'Staff account made'
                        : 'Waiting for the staff account'),
            );
        }

        if (!a.offer) {
            return quiet('Issue offer letter');
        }

        if (a.offer.reply === 'accepted') {
            return quiet(
                a.type === 'locum'
                    ? 'Make locum file'
                    : 'Ask for staff account',
            );
        }

        return a.offer.reply === 'declined'
            ? quiet('Offer declined')
            : { text: `Offer reply by ${a.offer.replyBy}`, due: a.offer.late };
    }

    if (a.interview?.confirmed) {
        return quiet(`Interview ${a.interview.confirmed}`);
    }

    if (a.interview?.picks.some((pick) => !pick.past && !pick.taken)) {
        return due('Confirm interview time');
    }

    if (a.autoRejectOn) {
        return { text: `Closes ${a.autoRejectOn}`, due: a.autoRejectSoon };
    }

    return quiet(
        a.closedAt
            ? `Closed ${a.closedAt}`
            : a.status === 'scheduling'
              ? 'Waiting for the candidate'
              : 'Review application',
    );
};

export const HIRING_STEPS = [
    'Applied',
    'Phone screening',
    'Interview',
    'Offer',
] as const;

/** Where an application stands on the four steps: `at` is the current one, `closed` when it stopped there. */
export const hiringStep = (
    a: Pick<Application, 'status' | 'screening' | 'offer'>,
): { at: number; closed: boolean } => {
    if (a.status === 'passed') {
        return {
            at: a.offer?.reply === 'accepted' ? 4 : 3,
            closed: a.offer?.reply === 'declined',
        };
    }

    const open = {
        new: 0,
        phone_screening: 1,
        scheduling: 2,
        interview: 2,
    }[a.status];

    // A closed one stopped at the interview when it failed there or had passed the phone call.
    return open === undefined
        ? {
              at:
                  a.status === 'failed' || a.screening?.outcome === 'pass'
                      ? 2
                      : a.screening
                        ? 1
                        : 0,
              closed: true,
          }
        : { at: open, closed: false };
};
