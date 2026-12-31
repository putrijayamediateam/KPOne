import type { HrTone } from '@/lib/hr-ui';
import type { StatusCode } from './types';

/**
 * The Credentials register as one list (owner, 28 Dec 2026, prototype Idea 24): one line for each certificate or permit a
 * person needs or holds, and one for a contract with an end date. Missing first, then the soonest to end.
 */
type Cell = {
    status: { code: StatusCode; words: string };
    waiting: boolean;
    expiresOn: string | null;
} | null;
type Row = {
    id: string;
    name: string;
    contractEndsOn: string | null;
    cells: Record<string, Cell>;
};
export type Group = 'expired' | 'soon' | 'missing' | 'waiting';
export type Line<R extends Row = Row> = {
    key: string;
    row: R;
    /** Null for a contract. */
    typeId: string | null;
    what: string;
    endsOn: string | null;
    daysLeft: number | null;
    groups: Group[];
    status: { text: string; tone: HrTone };
};

/** A contract is marked this many days before it ends, as on the staff file. */
export const CONTRACT_WARN_DAYS = 60;

const days = (from: string, to: string) =>
    Math.round((Date.parse(to) - Date.parse(from)) / 86_400_000);

const CELL: Record<StatusCode, { text: string; tone: HrTone; group?: Group }> =
    {
        not_recorded: { text: 'Missing', tone: 'red', group: 'missing' },
        not_done: { text: 'Not done', tone: 'red', group: 'missing' },
        expired: { text: 'Expired', tone: 'red', group: 'expired' },
        expiring: { text: 'Expiring soon', tone: 'amber', group: 'soon' },
        valid: { text: 'Valid', tone: 'green' },
        no_expiry: { text: 'Valid', tone: 'green' },
        done: { text: 'Done', tone: 'green' },
        not_required: { text: 'Not required', tone: 'grey' },
    };

export const credentialLines = <R extends Row>(
    rows: R[],
    types: { typeId: string; name: string }[],
    today: string,
    onlyType: string | null = null,
): Line<R>[] =>
    rows.flatMap((row) => {
        const lines: Line<R>[] = [];

        for (const type of types) {
            const cell = row.cells[type.typeId];

            if (!cell || (onlyType && type.typeId !== onlyType)) {
                continue;
            }

            const look = CELL[cell.status.code];
            const groups: Group[] = look.group ? [look.group] : [];

            lines.push({
                key: `${row.id}-${type.typeId}`,
                row,
                typeId: type.typeId,
                what: type.name,
                endsOn: cell.expiresOn,
                daysLeft: cell.expiresOn ? days(today, cell.expiresOn) : null,
                groups: cell.waiting ? [...groups, 'waiting'] : groups,
                status: cell.waiting
                    ? { text: 'Pending review', tone: 'blue' }
                    : { text: look.text, tone: look.tone },
            });
        }

        if (row.contractEndsOn && !onlyType) {
            const left = days(today, row.contractEndsOn);
            const soon = left <= CONTRACT_WARN_DAYS;

            lines.push({
                key: `${row.id}-contract`,
                row,
                typeId: null,
                what: 'Contract',
                endsOn: row.contractEndsOn,
                daysLeft: left,
                groups: soon ? ['soon'] : [],
                status: soon
                    ? { text: 'Expiring soon', tone: 'amber' }
                    : { text: 'Valid', tone: 'green' },
            });
        }

        return lines;
    });

const rank = (line: Line) =>
    line.groups.includes('missing')
        ? -Infinity
        : (line.daysLeft ??
          (line.groups.includes('waiting') ? -1e6 : Infinity));

export const sortLines = <L extends Line>(lines: L[], by: 'soonest' | 'name') =>
    [...lines].sort((a, b) => {
        const name = a.row.name.localeCompare(b.row.name);
        // Infinity minus Infinity is not a number, so equal ranks are settled first.
        const end = rank(a) === rank(b) ? 0 : rank(a) - rank(b);

        return by === 'name' ? name || end : end || name;
    });

/** The colour of the date, the bar and the words: how close the end is, whatever is waiting. */
export const endTone = (
    line: Pick<Line, 'groups'>,
): 'red' | 'amber' | 'green' =>
    line.groups.some((g) => g === 'expired' || g === 'missing')
        ? 'red'
        : line.groups.includes('soon')
          ? 'amber'
          : 'green';

export const daysLeftWords = (left: number) =>
    left < 0
        ? `Expired ${-left} ${left === -1 ? 'day' : 'days'} ago`
        : left === 0
          ? 'Expires today'
          : `${left} ${left === 1 ? 'day' : 'days'}`;
