// The side panel's departments and hubs, as the server builds them (App\Domain\Access\ShellMenu).
export type ShellPill = {
    title: string;
    href: string;
    tabs: Array<{ title: string; href: string }>;
};

export type ShellHub = {
    title: string;
    href: string;
    // Hub pages that are not menu rows (the inventory hubs' tabs), so the hub still lights on them.
    match: string[];
    links: Array<{ title: string; href: string }>;
    // Settings only: the menu's pages as pills; a pill with several pages shows them as tabs.
    pills?: ShellPill[];
};

export type ShellArea = {
    key: string;
    title: string;
    icon: string;
    href: string;
    sections: ShellHub[];
};
