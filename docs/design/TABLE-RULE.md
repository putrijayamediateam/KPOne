# Table rule: no sideways scroll at 1366 px

Owner decision, 30 Nov 2026.

## Rule

No table in KPOne may scroll sideways at a browser width of 1366 px. The design reviewer checks every new or changed table at 1366 px, and each port PR includes a 1366 px shot taken with the busiest realistic data.

## Patterns, in this order

1. **Combine related columns** into one two-line cell (patient name with KP number, date with time).
2. **Fold low-priority columns** into the row's details (expand or Details).
3. **Pin Actions on the right**, with an opaque cell, a soft left edge and a 44 px target.
4. **Truncate long text** with a tooltip, and keep the full value in the row details.
5. **Below 640 px**, show each row as a label/value card.

## Do not

- Pass the rule by wrapping the table in an `overflow-x-auto` scroller.
- Use text smaller than 12 px.
- Hide money, status or safety columns.

## How to check

Render the page at 1366 px with the busiest realistic data. Content width is about 1250 px without a right-hand panel and about 900 px with one.
