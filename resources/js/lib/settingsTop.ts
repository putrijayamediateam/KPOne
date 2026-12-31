import type { ShellArea, ShellHub, ShellPill } from '@/lib/shellMenu';

/** The Settings menu, pill and tab of the open page (owner, 29 Dec 2026: three menus, related pages as pills). */
export type SettingsTop = { menu: ShellHub; pill: ShellPill; at: string };

// Only the tab pages themselves: a page below one (a staff file, one website draft) keeps its own title and back button,
// and the HR pages keep the HR header.
export const settingsTopFor = (
    url: string,
    areas: ShellArea[],
): SettingsTop | null => {
    const at = url.split(/[?#]/)[0];

    for (const menu of areas.find((area) => area.key === 'settings')
        ?.sections ?? []) {
        for (const pill of menu.pills ?? []) {
            if (pill.tabs.some((tab) => tab.href === at)) {
                return { menu, pill, at };
            }
        }
    }

    return null;
};
