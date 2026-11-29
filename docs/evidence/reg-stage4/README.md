# REG-STAGE4 screenshots: Today by branch

Rendered from the real `BranchesTodayPanel.vue` with Vue's server renderer and the real built Tailwind CSS, with
synthetic numbers. These are not the live page (no demo data could be seeded).

- `registration-all-branches-*`: a full-page composite for Daniel's note 4: the page title, the Today / QR Intake tabs and
  the "My branch / All branches" toggle (with All branches selected), written with the same class strings as
  `Registration/Index.vue`, above the real panel. The header and toggle are a copy of the markup, not the live page.
- `today-by-branch-*`: the panel alone.
- 1440 and 390 px, light and dark. At 390 px each branch is a card with labelled numbers; Waiting and Longest wait are
  always visible. "Long wait" is a dot-and-word chip and the page states it means 60 minutes or more.
