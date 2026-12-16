// KPJaya's branches are all in Malaysia. A time shown to a patient is the clinic's time, never the device's zone,
// so a phone set to another zone (or a UTC test browser) still reads the branch clock.
export const CLINIC_TIME_ZONE = 'Asia/Kuala_Lumpur';

export const formatClinicHourMinute = (
    moment: Date,
    timeZone: string = CLINIC_TIME_ZONE,
): string =>
    new Intl.DateTimeFormat('en-GB', {
        timeZone,
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).format(moment);

/** "9 Nov, 10:00": the day, short month and 24-hour clock in the clinic's zone, for a "saved at" line. */
export const formatClinicDayTime = (
    value: string,
    timeZone: string = CLINIC_TIME_ZONE,
): string => {
    const moment = new Date(value);

    if (Number.isNaN(moment.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-MY', {
        timeZone,
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).format(moment);
};
