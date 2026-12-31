import type { ShellArea, ShellHub, ShellPill } from '@/lib/shellMenu';

/** The Settings menu, pill and tab of the open page (owner, 29 Dec 2026: three menus, related pages as pills). */
export type SettingsTop = { menu: ShellHub; pill: ShellPill; at: string };

// The tab pages themselves, the website drafts below them and one staff member. Any other page below one keeps its own title and back
// button, and the HR pages keep the HR header.
export const settingsTopFor = (
    url: string,
    areas: ShellArea[],
): SettingsTop | null => {
    const at = url.split(/[?#]/)[0];

    for (const menu of areas.find((area) => area.key === 'settings')
        ?.sections ?? []) {
        for (const pill of menu.pills ?? []) {
            const tab = pill.tabs.find(
                ({ href }) =>
                    href === at ||
                    ((href.startsWith('/website/') || href === '/staff') &&
                        at.startsWith(`${href}/`)),
            );

            if (tab) {
                return { menu, pill, at: tab.href };
            }
        }
    }

    return null;
};
