# CL3 role homes E: starter routine suggestions for the CA (29 Nov 2026), updated after Daniel's notes

Updated for #1487 on top of #1484's final head (so the page shows "Branch money and stock", "Items to order" and a Branch watch without Low stock). The suggestions now sit in two columns and wrap their text (the routine card is about 397 px instead of about 580 px), and the hero stretches to the row so there is no gap under it. Chip heights measured in the browser: 44 px for every chip at 390; 36 to 47 px at 1440 (two-line chips are taller).

For `feature/cl3-role-homes-e` (stacked on #1484). Sizes: 1440 light, 1440 dark, 390 light. No sideways scroll in any shot.

- `ca-*`: the real My day for the demo CA. The demo CA has an empty routine, so under "Add to my routine" six suggestion chips are offered: Opening checks, Count the opening float, Fridge reading, morning, Check the shelf for items about to expire, Fridge reading, afternoon, Closing cash count. Nothing is added until the person taps a chip; a chip is a 44 px target on a phone.
- The wording is the Clean Look demo's CA routine without its times and figures. One change: the demo said "expiring in 60 days"; the app's stock review uses 90 days, so the suggestion says "about to expire" (the owner's wording call).
- The CA also sees the new Branch money and stock card here because the CA holds the Cash closing view and inventory view permissions.
