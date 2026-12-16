import { computed, shallowRef } from 'vue';

// Owner, 7 Dec 2026: the back button returns to the KPJaya page this tab came from, not a fixed parent.
// The trail lives in memory only, so a new tab, a bookmark or a refresh starts it empty and BackLink falls back to its own parent.
// title: the page's name, taken from the browser tab just before leaving it, so Back can say where it goes.
export type TrailEntry = { path: string; url: string; title?: string };

const LIMIT = 50;

// push: a normal link; back: the Back button or the browser's back and forward; replace: the page a sent form lands on.
export type TrailStep = 'push' | 'back' | 'replace';

export function nextTrail(
    trail: TrailEntry[],
    entry: TrailEntry,
    step: TrailStep = 'push',
): TrailEntry[] {
    // A reload, filter or page change on the same screen keeps one entry with its latest address.
    if (trail.at(-1)?.path === entry.path) {
        return [...trail.slice(0, -1), entry];
    }

    // Going back to the page before this one steps back instead of piling up, so Back never ping-pongs.
    if (step === 'back' && trail.at(-2)?.path === entry.path) {
        return [...trail.slice(0, -2), entry];
    }

    // After a form is sent, the page it lands on takes the form's place, so Back skips the form
    // (and Edit visit, saving back onto the visit page, leaves one visit entry).
    if (step === 'replace') {
        return nextTrail(trail.slice(0, -1), entry);
    }

    return [...trail, entry].slice(-LIMIT);
}

const trail = shallowRef<TrailEntry[]>([]);

let nextStep: TrailStep = 'push';

export const previousPage = computed(() => trail.value.at(-2) ?? null);

export function markGoingBack(): void {
    nextStep = 'back';
}

// The tab reads "<page> - <app name>"; Back shows only the page part, and nothing when a page sets no title.
export function pageName(
    documentTitle: string,
    appName: string,
): string | undefined {
    const name = documentTitle.endsWith(` - ${appName}`)
        ? documentTitle.slice(0, -` - ${appName}`.length)
        : documentTitle;

    return name && name !== appName ? name : undefined;
}

type TrailRouter = {
    on(
        event: 'before',
        callback: (event: { detail: { visit: { method: string } } }) => void,
    ): unknown;
    on(
        event: 'navigate',
        callback: (event: { detail: { page: { url: string } } }) => void,
    ): unknown;
};

export function entryFor(url: string, origin: string): TrailEntry {
    const parsed = new URL(url, origin);

    return { path: parsed.pathname, url: parsed.pathname + parsed.search };
}

export function installBackTrail(
    router: TrailRouter,
    initialUrl: string,
    appName: string,
): void {
    const origin = window.location.origin;
    const rememberTitle = () => {
        const top = trail.value.at(-1);

        if (top) {
            trail.value = [
                ...trail.value.slice(0, -1),
                { ...top, title: pageName(document.title, appName) },
            ];
        }
    };

    trail.value = [entryFor(initialUrl, origin)];
    // Added before Inertia starts, so it runs before Inertia restores the page and while the old title still shows.
    window.addEventListener('popstate', () => {
        rememberTitle();
        markGoingBack();
    });
    router.on('before', (event) => {
        rememberTitle();

        if (event.detail.visit.method !== 'get') {
            nextStep = 'replace';
        }
    });
    router.on('navigate', (event) => {
        trail.value = nextTrail(
            trail.value,
            entryFor(event.detail.page.url, origin),
            nextStep,
        );
        nextStep = 'push';
    });
}
