// When My day's live refresh must not run. Kept apart from the composable (no framework imports) so a test can run it with a
// fake document. The refresh never steals focus, scroll or a half-typed entry: it waits while the tab is hidden, while a text field
// or combobox has focus (the "Add to my routine" box, a search), and while a menu, dialog or list is open.
const OPEN_LAYER =
    '[role="menu"][data-state="open"], [role="dialog"]:not([data-state="closed"]), [role="alertdialog"]:not([data-state="closed"]), [role="listbox"][data-state="open"], dialog[open]';
const TEXT_FIELD =
    'input, textarea, select, [contenteditable]:not([contenteditable="false"]), [role="textbox"], [role="combobox"]';

type GuardDocument = {
    hidden: boolean;
    querySelector: (selector: string) => unknown;
    activeElement: { matches: (selector: string) => boolean } | null;
};

export const refreshBlocked = (doc: GuardDocument): boolean =>
    doc.hidden ||
    !!doc.querySelector(OPEN_LAYER) ||
    !!doc.activeElement?.matches(TEXT_FIELD);
