// The side panel's departments and hubs, as the server builds them (App\Domain\Access\ShellMenu).
export type ShellHub = {
    title: string;
    href: string;
    // Hub pages that are not menu rows (the inventory hubs' tabs), so the hub still lights on them.
    match: string[];
    links: Array<{ title: string; href: string }>;
};

export type ShellArea = {
    key: string;
    title: string;
    icon: string;
    href: string;
    sections: ShellHub[];
};
