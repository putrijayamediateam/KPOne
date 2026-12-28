// Ctrl+K quick search (owner, 9 Dec 2026): jump to any page the person may open. The entries come only from the
// server's permission-filtered shell menu and account menu, so the search never offers a page someone cannot open.

export type QuickSearchArea = {
    key: string;
    title: string;
    href: string;
    sections: Array<{
        title: string;
        links: Array<{ title: string; href: string }>;
    }>;
};

export type QuickSearchEntry = {
    title: string;
    href: string;
    group: string;
};

export function buildEntries(
    areas: QuickSearchArea[],
    accountLinks: Array<{ title: string; href: string }> = [],
): QuickSearchEntry[] {
    const seen = new Set<string>();
    const entries: QuickSearchEntry[] = [];
    const add = (title: string, href: string, group: string) => {
        if (!href || seen.has(href)) {
            return;
        }

        seen.add(href);
        entries.push({ title, href, group });
    };

    for (const area of areas) {
        for (const section of area.sections) {
            for (const link of section.links) {
                add(link.title, link.href, area.title);
            }
        }

        add(area.title, area.href, area.title);
    }

    for (const link of accountLinks) {
        add(link.title, link.href, 'My account');
    }

    return entries;
}

// Every typed word must appear in the title or its area; a title that starts with the text ranks first, then a word
// in the title that starts with it, then any match. An empty search lists everything in menu order.
export function rankEntries(
    entries: QuickSearchEntry[],
    query: string,
    limit = 50,
): QuickSearchEntry[] {
    const text = query.trim().toLowerCase();

    if (text === '') {
        return entries.slice(0, limit);
    }

    const words = text.split(/\s+/);
    const scored: Array<{
        entry: QuickSearchEntry;
        score: number;
        index: number;
    }> = [];

    entries.forEach((entry, index) => {
        const title = entry.title.toLowerCase();
        const haystack = `${title} ${entry.group.toLowerCase()}`;

        if (!words.every((word) => haystack.includes(word))) {
            return;
        }

        const score = title.startsWith(text)
            ? 0
            : title.split(/[\s/&·-]+/).some((part) => part.startsWith(words[0]))
              ? 1
              : 2;
        scored.push({ entry, score, index });
    });

    return scored
        .sort((a, b) => a.score - b.score || a.index - b.index)
        .slice(0, limit)
        .map((item) => item.entry);
}

// Which existing patient search to use for the typed text: a KP number, an IC number, a phone number or a name.
// Shorter than 3 characters, nothing is sent (the search endpoint needs 3).
export function patientSearchType(
    query: string,
): 'patient_number' | 'nric' | 'phone' | 'name' | null {
    const text = query.trim();

    if (text.length < 3) {
        return null;
    }

    if (/^kp-/i.test(text)) {
        return 'patient_number';
    }

    if (/^\d{6}-?\d{2}-?\d{4}$/.test(text)) {
        return 'nric';
    }

    if (/^\+?[\d\s-]{7,}$/.test(text)) {
        return 'phone';
    }

    return /\d/.test(text) ? null : 'name';
}

// Bills and claims are searched from 3 characters, or from the first digit (a claim number can be short).
export function billingSearchable(query: string): boolean {
    const text = query.trim();

    return text.length >= 3 || /^\d+$/.test(text);
}
