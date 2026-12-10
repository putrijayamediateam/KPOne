// Insights charts (owner pick, 9 Dec 2026): one blue family, darkest first. Tailwind needs whole class names, so
// each shade is spelled out for fills, strokes and the legend squares. Grey takes the sixth series onwards.
export const FILLS = [
    'fill-primary',
    'fill-primary/70',
    'fill-primary/45',
    'fill-primary/25',
    'fill-primary/12',
    'fill-muted-foreground/35',
];
export const STROKES = [
    'stroke-primary',
    'stroke-primary/70',
    'stroke-primary/45',
    'stroke-primary/25',
    'stroke-primary/12',
    'stroke-muted-foreground/35',
];
export const SWATCHES = [
    'bg-primary',
    'bg-primary/70',
    'bg-primary/45',
    'bg-primary/25',
    'bg-primary/12',
    'bg-muted-foreground/35',
];

export const shade = <T>(list: T[], index: number): T =>
    list[Math.min(index, list.length - 1)];

// Under a long run of bars only every 2nd or 5th label is shown, so they never run together.
export const labelStep = (count: number) =>
    count > 24 ? 5 : count > 12 ? 2 : 1;
