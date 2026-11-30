# 1366 px table check (owner rule, 30 Nov 2026)

Measured in a browser (content width 1294 px, which is 1366 less the 72 px rail), looking for any element that scrolls sideways:
- Suppliers (mock rows with very long names and two contacts each): no sideways scroll at 1366 or 1440 (`suppliers-1366.png`).

Read from the code, not measured (needs real data to mount):
- Medicine details: the options table is `table-fixed` with three columns (Name, 11 rem Status, 6 rem Actions), min-width 0.
- Triage guideline: two 4-column tables with `min-w` 520 and 620 px inside an `overflow-x-auto` block, in a column about 950 px wide at 1366.
- Compliance fridge table: 4 columns, `min-w` 28 rem (448 px); the tab strip only scrolls below the `lg` breakpoint.
- Website media: cards in a grid and a short pill tab strip; no table.
No change was needed on these five pages.
