import type { Row } from '@/composables/hr/useAttendancePage';
import type { HrTone } from '@/lib/hr-ui';

export const isLate = (r: Row) => r.flags.some((f) => f.code === 'late');

/** The one chip that says where a person is on a day: red needs HR, amber is worth a look. */
export const dayLook = (
    r: Row,
    today: boolean,
): { text: string; tone: HrTone } => {
    const early = r.flags.find((f) => f.code === 'left_early');
    const late = r.flags.find((f) => f.code === 'late');

    switch (r.state) {
        case 'no_clock_in':
            return { text: 'No clock-in', tone: 'red' };
        case 'no_clock_out':
            return { text: 'No clock-out', tone: 'red' };
        case 'on_leave':
            return { text: 'On leave', tone: 'grey' };
        case 'on_call':
            return { text: 'On call', tone: 'grey' };
        case 'later':
            return { text: today ? 'Not in yet' : 'Coming up', tone: 'grey' };
        case 'working':
            return late
                ? { text: late.label, tone: 'amber' }
                : { text: 'Working', tone: 'blue' };
        case 'done':
            return late || early
                ? { text: (late ?? early)!.label, tone: 'amber' }
                : { text: 'Done', tone: 'green' };
        default:
            return {
                text: today ? 'Not in yet' : 'No clock time',
                tone: 'grey',
            };
    }
};

/** Every other flag of the day, for the small grey line under the chip. */
export const otherFlags = (r: Row, today: boolean) =>
    r.flags
        .map((f) => f.label)
        .filter((label) => label !== dayLook(r, today).text)
        .filter((label) => !(r.state === 'on_leave' && /leave/i.test(label)));
