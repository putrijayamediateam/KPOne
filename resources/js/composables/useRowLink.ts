import { router } from '@inertiajs/vue3';

/**
 * Owner, 9 Dec 2026: a row that opens a record opens it from anywhere in the row, not only from its name.
 * Put `class="cursor-pointer"` and `@click="openRow($event, href)"` on the row and keep the name as a real link,
 * so keyboard and screen reader users still reach it. Clicks on the row's own controls, a text selection and
 * Ctrl/Cmd-click (new tab) keep their usual behaviour. `newTab` is for rows whose own link opens a printable copy in a
 * new tab (MC, referral), so the row does the same. A row with no record page may pass a function instead of an href
 * (for example opening the row's edit form or dialog); it runs after the same checks, with no new tab.
 */
const OWN_CONTROLS =
    'a, button, input, select, textarea, label, summary, [role="button"], [role="checkbox"], [role="menu"], [role="menuitem"], [role="switch"], [role="tab"]';

export function openRow(
    event: MouseEvent,
    href: string | (() => void) | null | undefined,
    newTab = false,
) {
    if (!href) {
        return;
    }

    const target = event.target as HTMLElement | null;

    if (target?.closest(OWN_CONTROLS)) {
        return;
    }

    if (window.getSelection?.()?.toString()) {
        return;
    }

    if (typeof href === 'function') {
        href();

        return;
    }

    if (newTab || event.metaKey || event.ctrlKey || event.shiftKey) {
        window.open(href, '_blank', 'noopener');

        return;
    }

    router.visit(href);
}
