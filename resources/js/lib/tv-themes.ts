// TV themes (owner, 23 Dec 2026, drawing v2): calm, premium festival looks for the waiting-room TV. The queue number
// keeps its size and contrast in every theme; only the background, the call card's tint and the ticker change.
export type TvTheme =
    'normal' | 'raya' | 'cny' | 'deepavali' | 'christmas' | 'merdeka';
export type TvThemeChoice = 'auto' | TvTheme;

export type TvThemeLook = {
    label: string;
    background: string;
    card: string;
    accent: string;
    ticker: string;
    tickerText: string;
    greeting: string | null;
};

export const TV_THEMES: Record<TvTheme, TvThemeLook> = {
    normal: {
        label: 'Normal',
        background: 'linear-gradient(135deg,#0b1f3d,#0c2a4d 50%,#06142b)',
        card: 'linear-gradient(160deg,rgba(0,122,255,0.55),rgba(0,98,204,0.25))',
        accent: '#8cc8ff',
        ticker: 'rgba(255,255,255,0.08)',
        tickerText: '#e6eefb',
        greeting: null,
    },
    raya: {
        label: 'Hari Raya Aidilfitri',
        background: 'linear-gradient(135deg,#06301f,#0a3d28 50%,#031a11)',
        card: 'linear-gradient(160deg,rgba(216,182,90,0.32),rgba(10,61,40,0.35))',
        accent: '#e3c77a',
        ticker: 'linear-gradient(90deg,rgba(216,182,90,.25),rgba(216,182,90,.05))',
        tickerText: '#f3e3b0',
        greeting: 'Selamat Hari Raya Aidilfitri · Maaf Zahir dan Batin',
    },
    cny: {
        label: 'Chinese New Year',
        background: 'linear-gradient(135deg,#5c0a12,#7a0f1a 50%,#3a050a)',
        card: 'linear-gradient(160deg,rgba(240,201,107,0.30),rgba(122,15,26,0.35))',
        accent: '#f0c96b',
        ticker: 'linear-gradient(90deg,rgba(240,201,107,.28),rgba(240,201,107,.05))',
        tickerText: '#fbe7b5',
        greeting: 'Gong Xi Fa Cai · Selamat Tahun Baru Cina',
    },
    deepavali: {
        label: 'Deepavali',
        background: 'linear-gradient(135deg,#1f0b3a,#2b0f4d 50%,#12051f)',
        card: 'linear-gradient(160deg,rgba(244,184,96,0.30),rgba(255,107,154,0.18))',
        accent: '#f4b860',
        ticker: 'linear-gradient(90deg,rgba(244,184,96,.28),rgba(255,107,154,.10))',
        tickerText: '#ffe2b8',
        greeting: 'Selamat Hari Deepavali · Happy Deepavali',
    },
    christmas: {
        label: 'Christmas',
        background: 'linear-gradient(135deg,#071f19,#0b2e25 50%,#04130f)',
        card: 'linear-gradient(160deg,rgba(233,207,138,0.28),rgba(11,46,37,0.35))',
        accent: '#e9cf8a',
        ticker: 'linear-gradient(90deg,rgba(233,207,138,.25),rgba(255,255,255,.04))',
        tickerText: '#fbefcf',
        greeting: 'Merry Christmas · Selamat Hari Krismas',
    },
    merdeka: {
        label: 'Merdeka and Malaysia Day',
        background: 'linear-gradient(135deg,#071a4a,#0a2463 50%,#040f2e)',
        card: 'linear-gradient(160deg,rgba(255,204,77,0.26),rgba(204,0,1,0.22))',
        accent: '#ffcc4d',
        ticker: 'linear-gradient(90deg,rgba(204,0,1,.35),rgba(255,204,77,.12))',
        tickerText: '#fff1c9',
        greeting: 'Selamat Hari Kebangsaan · Selamat Hari Malaysia',
    },
};

export const TV_THEME_OPTIONS: Array<{ value: TvThemeChoice; label: string }> =
    [
        { value: 'auto', label: 'Automatic (follows festival dates)' },
        ...(Object.keys(TV_THEMES) as TvTheme[]).map((value) => ({
            value,
            label: TV_THEMES[value].label,
        })),
    ];
