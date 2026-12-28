/** The time of a branch-local "2026-11-05 14:30:00" as "2:30 PM". It is already local, so no time zone is applied. */
export const localTime = (value: string): string => {
    const match = / (\d{2}):(\d{2})/.exec(value);

    if (!match) {
        return '';
    }

    const hour = Number(match[1]);

    return `${hour % 12 || 12}:${match[2]} ${hour < 12 ? 'AM' : 'PM'}`;
};
