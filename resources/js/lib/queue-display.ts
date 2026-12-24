import type { TvTheme, TvThemeChoice } from '@/lib/tv-themes';
export type DisplayCall = {
    id: number;
    number: string;
    /** Full registered name in name mode; the server-made short name in short_name mode (Q-3); else absent. */
    name?: string | null;
    room: string | null;
    service?: CallService;
    calledAt: string;
    isRecall: boolean;
};

export type CallDisplayMode = 'number' | 'name' | 'short_name';

export type CallService = 'consultation' | 'dispensary' | 'treatment';

export type DisplaySettings = {
    tickerText: string | null;
    youtubeVideoId: string | null;
    posterSeconds: number;
    callDisplayMode?: CallDisplayMode;
    // TV themes (owner, 23 Dec 2026): the branch's choice and the theme showing today.
    theme?: TvThemeChoice;
    activeTheme?: TvTheme;
    autoTheme?: TvTheme;
    posters: Array<{ id: string; url: string }>;
    lockVersion: number;
};

export type DisplayFeed = {
    branch: { id: number; name: string; timezone: string };
    serverTime: string;
    calls: DisplayCall[];
    settings: DisplaySettings;
};

export const POLL_MILLISECONDS = 5_000;
export const HIGHLIGHT_MILLISECONDS = 12_000;

/** Shown when a call has no room: the doctor did not choose one for today. */
export const ROOM_FALLBACK = 'Please go to the counter';

/** What the TV shows and says when a call has no room, per service. */
const SERVICE_FALLBACK: Record<
    CallService,
    { display: string; ms: string; en: string }
> = {
    consultation: { display: ROOM_FALLBACK, ms: 'Counter', en: 'Counter' },
    dispensary: { display: 'Pharmacy', ms: 'Pharmacy', en: 'Pharmacy' },
    treatment: {
        display: 'Treatment Room',
        ms: 'Treatment room',
        en: 'Treatment room',
    },
};

export const roomLabel = (
    room: string | null,
    service: CallService = 'consultation',
): string =>
    room && room.trim() !== '' ? room : SERVICE_FALLBACK[service].display;

/**
 * Calls the screen has not announced yet, oldest first. The first feed after the page opens only
 * marks what is already there as seen, so a reload never replays old calls.
 */
export const unannouncedCalls = (
    calls: DisplayCall[],
    seen: ReadonlySet<number>,
): DisplayCall[] =>
    calls.filter((call) => !seen.has(call.id)).sort((a, b) => a.id - b.id);

const YOUTUBE_ID = /^[A-Za-z0-9_-]{11}$/;

export const youtubeEmbedUrl = (videoId: string | null): string | null => {
    if (!videoId || !YOUTUBE_ID.test(videoId)) {
        return null;
    }

    const params = new URLSearchParams({
        autoplay: '1',
        mute: '1',
        loop: '1',
        playlist: videoId,
        controls: '0',
        rel: '0',
        playsinline: '1',
    });

    return `https://www.youtube-nocookie.com/embed/${videoId}?${params.toString()}`;
};

export const nextPosterIndex = (current: number, count: number): number =>
    count <= 0 ? 0 : (current + 1) % count;

export const formatDisplayDate = (now: Date, timeZone: string): string =>
    new Intl.DateTimeFormat('en-GB', {
        timeZone,
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(now);

export const formatDisplayTime = (now: Date, timeZone: string): string =>
    new Intl.DateTimeFormat('en-GB', {
        timeZone,
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    }).format(now);

export const formatCallTime = (iso: string, timeZone: string): string =>
    new Intl.DateTimeFormat('en-GB', {
        timeZone,
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).format(new Date(iso));

export type AnnouncementLanguage = 'ms' | 'en';

type VoiceLike = { lang: string; name: string };

/**
 * A Malay voice when the TV has one, otherwise English, otherwise the browser default (English text).
 */
export const pickAnnouncementVoice = <T extends VoiceLike>(
    voices: readonly T[],
): { voice: T | null; language: AnnouncementLanguage } => {
    const byLanguage = (prefix: string) =>
        voices.find((voice) => voice.lang.toLowerCase().startsWith(prefix)) ??
        null;
    const malay = byLanguage('ms');

    if (malay) {
        return { voice: malay, language: 'ms' };
    }

    return {
        voice: byLanguage('en-gb') ?? byLanguage('en') ?? null,
        language: 'en',
    };
};

const DIGIT_WORDS: Record<AnnouncementLanguage, readonly string[]> = {
    en: [
        'zero',
        'one',
        'two',
        'three',
        'four',
        'five',
        'six',
        'seven',
        'eight',
        'nine',
    ],
    ms: [
        'kosong',
        'satu',
        'dua',
        'tiga',
        'empat',
        'lima',
        'enam',
        'tujuh',
        'lapan',
        'sembilan',
    ],
};

/** "P082" is read one character at a time: "P, zero, eight, two". */
export const spokenQueueNumber = (
    number: string,
    language: AnnouncementLanguage,
): string =>
    [...number.replace(/[^A-Za-z0-9]/g, '')]
        .map((character) =>
            /\d/.test(character)
                ? DIGIT_WORDS[language][Number(character)]
                : character.toUpperCase(),
        )
        .join(', ');

/** What the TV shows for a call: the full name in name mode (number if no name), else the number. */
export const callLabel = (
    call: Pick<DisplayCall, 'number' | 'name'>,
): string =>
    call.name && call.name.trim() !== '' ? call.name.trim() : call.number;

/**
 * Q-3 (owner decision 2026-11-05): in short_name mode the TV shows the number and the server-made short name
 * ("A-012 · Ahmad Ismail"). Returns null in every other mode or without a usable name, so the existing
 * number and full-name rendering stays exactly as it was.
 */
export const shortNameParts = (
    call: Pick<DisplayCall, 'number' | 'name'>,
    mode: CallDisplayMode | undefined,
): { number: string; name: string } | null =>
    mode === 'short_name' && call.name && call.name.trim() !== ''
        ? { number: call.number, name: call.name.trim() }
        : null;

/** The number one character at a time (or the name as written), then the room exactly as named in settings.
 * In short_name mode: the number one character at a time, then the short name, then the room. */
export const announcementText = (
    call: Pick<DisplayCall, 'number' | 'name' | 'room' | 'service'>,
    language: AnnouncementLanguage,
    mode?: CallDisplayMode,
): string => {
    const room =
        call.room && call.room.trim() !== ''
            ? call.room.trim()
            : SERVICE_FALLBACK[call.service ?? 'consultation'][language];

    const short = shortNameParts(call, mode);

    if (short) {
        return `${spokenQueueNumber(short.number, language)}. ${short.name}. ${room}.`;
    }

    const who =
        call.name && call.name.trim() !== ''
            ? call.name.trim()
            : spokenQueueNumber(call.number, language);

    return `${who}. ${room}.`;
};
