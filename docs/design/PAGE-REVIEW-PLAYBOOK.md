# Page review playbook

The owner's approved style from the page review of 4 to 8 December 2026 (batch 1: 43 clinic pages, 28 passed), written
down so that every department session builds pages the same way without the owner repeating a comment. When this file
and an older design note disagree, this file wins; the owner's own words in a session win over both.

## 1. How one page review runs

1. Open the page in KPOne at 1366 wide, signed in as a role that uses it, and its screen in the Clean Look demo if it
   has one (the demo's design, KPOne's words; demo items marked Proposal are not built).
2. In one message give the owner **the fix list** (bugs, clutter, wording) **and three desktop mockups** (show_widget,
   one at a time behind A/B/C tabs, each drawn full width at about 1366 × 760, with a Pick button each):
   A = today's layout with the fixes, B = modern, C = premium. Every mockup already follows sections 2 to 5. Never
   draw three narrow columns side by side and never a phone view unless asked.
3. Build the owner's pick. Run the checks (section 8), then look at it at 1366, on a phone (390) and in dark mode.
4. Set the tracker row to "Ready for your test" with a short note. **Only the owner passes a page.**
5. Before building, ask the owner about anything that changes a server payload, a permission, a migration, money, or
   an existing test assertion, and list each one in the tracker note for the PR.

The owner usually picks C (premium) or B. Liked so far: two panes (the record on the left, the work on the right),
a blue top card, pill tabs, a journey line for a record's stages, one finish bar.

## 2. The look

- **Soft cards, no boxes.** `rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5`. No border lines around
  cards, never a box inside a box. State is a tint (`bg-amber-500/10`), never a thick outline. Ticks are tinted chips.
- **The blue top card** holds the record and its key figures (patient, Due now, counts):
  `bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))]`, darker stops in dark mode, figures as small
  `bg-card/70` tiles with the number above a plain label. The main next step is the big button inside it.
- **Two or three columns** at desktop: the record on the left, the work in the middle, helpful info or history on the
  right. The right panel keeps a Show/Hide helpful info switch. On a phone: title, main action, then the work, then
  the rest (use `max-lg:order-*`).
- **Nothing bordered looks square.** Single-line fields, search boxes, lists of choices and icon buttons are pills
  (`rounded-full`); text boxes `rounded-2xl`. Fields and search boxes keep a clear visible border; search boxes have a
  magnifier icon.
- **Table-like rows** get hairlines between rows and a divider between columns, with padding. No table scrolls
  sideways at 1366 (`docs/design/TABLE-RULE.md`).
- **A row that opens a record opens from anywhere in the row** (owner, 9 Dec 2026: "like Staff files: hover and
  press anywhere"): `class="cursor-pointer hover:bg-muted/40"` and `@click="openRow($event, href)"` from
  `composables/useRowLink.ts` on the row, and the name stays a real `Link` for keyboard users. The helper leaves the
  row's own buttons, ticks and text selection alone; Ctrl/Cmd-click opens a new tab. Pass `true` as the third argument
  when the row's own link opens a printable copy in a new tab (MC, referral, attendance letter); pass a function
  instead of an href when the row opens a popup or a form in place (`openRow($event, () => (history.value = row))`).
  A timeline entry is not a record row.
- **Main buttons are blue** (`bg-primary`), in light and dark (owner, 9 Dec 2026: Run report on Branch reports and the
  journal download on Stock value). No black "inverse" buttons; the dark-2 inverse-buttons list is now empty.
- **Status tags** stay readable on their background in light and dark.
- **The chosen row in a list** has one look everywhere (owner, 9 Dec 2026, "option 2"): the `row-chosen` utility
  from `app.css` (a faint blue tint and a short rounded blue pill just inside the left edge) and a semibold name. No
  grey fill, edge bar, outline or ring of a page's own.
- **Opening and closing a section** uses the shared `SlideToggle` everywhere (owner, 9 Dec 2026, "too fast, slow it a
  little so it feels smooth": open 360 ms, close 280 ms). Don't add a page's own timing.
- **Page islands** (owner, 9 Dec 2026, Registration board and Consultation queue round 2): a page's live-status island
  is always dark (`bg-[#1c1c1e] dark:bg-[#2c2c2e] rounded-[26px] ring-1 ring-white/10`, 44 px tall) and sits at the
  right end of the first row under the title. Never a light island; two colours make KPOne look like two systems.
  Copy the Registration board's island. On boards, search, urgency pills and the helpful-info toggle come first and
  the status pills sit below them.
- **Side panels (Sheet slide-overs)** follow the HR Open shifts "Post an open shift" panel (owner, 9 Dec 2026: "nice
  side panel, its very smooth and good design"; `pages/HR/OpenShifts.vue`): a blue live-preview band at the top
  showing what will be saved, soft rounded field groups (`bg-muted/50 rounded-[18px]`, no borders), pills instead
  of dropdowns for short choices, and a sticky footer (`sticky bottom-0 z-10 border-t bg-background`; without `z-10` pills show through it; Cancel `flex-1`,
  the main action `flex-[2]`). The owner reviews all 56 panels one by one; apply this when each comes up.
- Big reading tiles may be the input themselves (borderless number, focus ring on the tile).

## 3. Pills: always the same three kinds

Every pill group puts the shared `<SlidingPill />` first, so the white pill slides (a test fails if a grey pill track
lacks it). The selected pill is `bg-card text-foreground shadow-card`, never bold (a bold label widens and the slide jumps; owner saw it on the queue urgency pills, 9 Dec 2026); others
`text-muted-foreground hover:text-foreground`.

| Kind | Use it for | How |
|---|---|---|
| **Page tabs** | Several pages that belong together (a hub) | Inertia `Link` per page with `prefetch` (loads on hover), `aria-current="page"` on the current one, and `<SlidingPill remember="<hub-key>" />` so the pill slides across page loads. Copy `components/billing/CollectCloseTabs.vue` exactly: track `flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]`, items `inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap lg:min-h-9`. |
| **Section tabs** | One long page split into sections | `OperationalTabs variant="pill"` with `v-show` panels, so forms stay mounted. Suggest this whenever a page needs scrolling. |
| **A choice of 2 to 4** | Filters, zones, Cash / Non-cash | `OperationalTabs` segmented, or a pill group with `<SlidingPill />`; applies at once. |

**Counts on pills are always solid blue** (owner, 8 Dec 2026: "selalu kita guna warna ni"): a filled brand-blue
round badge with a white number, exactly the Registration board tabs (`OperationalTabs variant="pill"`):
`rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold tabular-nums text-primary-foreground`, on the
selected and the unselected pill alike, also when the count is 0, and on the segmented variant too. The same goes for
count badges on filter tiles (owner, 9 Dec 2026: "B, blue always"): solid blue on every tile, chosen or not; the
white card and blue ring mark the chosen tile. Never a grey, pale-blue or outlined count on a pill tab;
a hub tab bar that shows counts uses the same badge.

Mistake to avoid (owner, 8 Dec, page 36): building page tabs as plain buttons or anchors with their own colours. If
you switch between pages, it is the page-tabs kind above, nothing else.

## 4. Fewer pages: merge what belongs together

The owner wants fewer, clearer pages. Prefer, in this order:

1. **A hub with page tabs** (cheapest, approved on Collect and close): pages that a person moves between in one job
   get one header (title + branch as the description) and one page-tabs bar; the routes, permissions and controllers
   stay as they are. Each page shows only the tabs the viewer may open. The header shortcut links that the tabs
   replace are removed.
2. **A popup over the page it belongs to** (approved on Create patient, Merge requests, Edit visit): a small form or
   list opens over the blurred parent instead of a page of its own.
3. **Section tabs inside one page** (approved on TV settings): sections of one record or one setting.
4. **A real merge into one route** changes routes and payloads: propose it with A/B/C and wait for the owner.

Hidden pages (Returns to check, Doctor checks, the Spaces) stay hidden; they are reviewed only if the owner asks.

## 5. Words and clutter

- Plain sentence-case words, never small grey uppercase labels. No jargon, no internal names, no "who can change this"
  role lists on settings screens.
- One summary line near the main button instead of a check list; secondary detail folds away (Show details).
- Show useful context where the work happens: previous visits, last date, counts.
- Links and buttons appear only when the server says this viewer may use them.
- Staff screens in English; patient screens in Bahasa Melayu; printed documents keep their own wording.

## 6. Back button

Every page that is not top-level has one. It is the shared `BackLink`: a round blue arrow on the title line (in
PageHeader's `#back` slot, or first in a custom title row, never above the title) with "Back to <page>" on hover. It
returns to **the KPOne page this tab came from** (`lib/back-trail`), not a fixed parent; the page's own href and label
are only the fallback after a refresh or in a new tab. `plain` only for the few places that must leave the
single-page app.

## 7. What stays the owner's call

Server payloads, permissions and role grants, migrations, money rules, changed test assertions (list each one), new
packages, and anything in a module that `docs/BASELINE.md` does not mark delivered or authorised. Website work is
draft only. KPOne HR items not built yet (staff messages, OTP, locum portal, photo and location checks, outside HR
link) are not built during a page review. Every state change keeps permission and branch checks, `DB::transaction`,
row locks, `lock_version`, idempotency and an audit record.

## 8. Working in the shared worktree (department sessions)

All review sessions work uncommitted in `/Users/klinikputrijaya/Herd/KPOne.worktrees/page-fixes`, never in the served
tree `/Users/klinikputrijaya/Herd/KPOne`. Nobody commits, stashes, resets, checks out or switches a branch there, and
nobody discards another session's changes.

- **Your files:** your department's pages and component folders. Before editing a shared file (`components/ui/*`,
  `PageHeader`, `BackLink`, `SlidingPill`, `app.css`, `app.ts`, `types/*`, a layout), message the clinic coordinator
  session first; keep shared edits small and additive.
- **Review server:** `http://<your-host>:8792` (one server for everyone; your own host name gives you your own
  sign-in cookie). Data is synthetic. Never restart the server; tell the coordinator if it is down. Sign yourself in
  with the review test password (owner, 9 Dec 2026), read from the scratchpad `review-test-password.txt` straight into
  the login field, never printed or copied anywhere, only on review hosts and `.test` accounts. If your own
  permission settings block the file, ask through your own permission prompt, never through another session.
- **Build:** run `npm run build` only through the lock, because the server serves `public/build` and two builds at
  once break it: `sh /private/tmp/claude-501/s/190109198988/scratchpad/build-locked.sh`.
- **PHP tests:** your own test database on the task-owned PostgreSQL (`. <scratchpad>/review-env.sh`, then
  `export APP_ENV=testing SESSION_DRIVER=array CACHE_STORE=array DB_DATABASE=<your db>`). Never the review database
  `kpone_page_review_test`, never another session's test database, never the owner's main PostgreSQL. Check the host,
  port and database before the first run; if anything points elsewhere, stop and report.
- **Checks before "Ready for your test":** the PHP tests for what you touched, `composer run lint:check`,
  `composer run types:check` (when PHP changed), `npm run types:check`, `npm run lint:check`, `npm run format:check`,
  `node --test tests/Frontend/*.mjs`, the locked build, `git diff --check`. Another session's half-finished edit can
  fail a check: say so instead of touching their file.
- **Tracker:** update only your own rows in the review tracker (sheet "Pages").

## 9. Departments and merge ideas

| Session | Host | Pages | Hub ideas to propose (owner decides) |
|---|---|---|---|
| Clinic (even pages) | `localhost` | batch 1, even | done in batch 1 |
| Clinic (odd pages) | `127.0.0.1` | batch 1, odd | done in batch 1 |
| Inventory & catalogue | `inventory.localhost` | `Inventory/*`, `InventoryServicesSettings/*`, `Medicine/Index`, `ClinicalService/Index` | Stock (health, review, value, reorder, replenishment, central store); Purchasing (requests, RFQs, supplier bills, returns, terms); Safety (batch holds, recalls, controlled register, governed stock); Catalogue (already `CatalogueTabs`) |
| HR | `hr.localhost` | `HR/*`, `Attendance/Index`, `Careers/*`, `ClinicianCredentials/Index` | Time (roster, open shifts, leave, attendance); Pay (payroll, payroll run, locum pay, labour cost, claims); People (records, staff file, credentials, letters, memos, SOPs); Conduct (incidents, discipline, appraisals) |
| Panel | `panel.localhost` | `PanelClaims/*`, `PanelInvoices`, `PanelRemittances`, `PanelPaymentCorrections`, `PanelPriceChanges`, `PanelSettings/*` | Panel claims (claims, follow-up, invoices, remittances, payment corrections); Panel setup (Panels, price changes) |
| Finance | `finance.localhost` | `FinancialWork`, `Approvals`, `PaymentMethods`, `BillingApprovalLimits`, `PaymentReconciliations`, `Reports/*`, `Insights/*`, `Pricing/*` | Reports & insights; Money setup (payment methods, approval limits); Prices (pricing, price check, history) |
| Website drafts | `website.localhost` | `Website/*` (draft only) | One Website hub over the content pages; releases and preview apart |
| Admin & settings | `admin.localhost` | `Staff/*`, `Branches`, `AccessControl`, `AuditLogs`, `BusinessDetails`, `ClinicCompliance`, `ClinicManagement`, `ConsultationSettings/*`, `RegistrationSettings`, `TriageGuideline`, `SuggestionReview`, `MedicalCertificateTemplates` | Staff & access (staff, access control, branches); Clinic settings (business details, registration, consultation, triage guideline) |
| AI, My day & sign-in | `ai.localhost` | `Agents/*`, `MyDay`, `Dashboard`, `Spaces/Show` (hidden), `Clinic/Placeholder`, `auth/*`, `settings/*` | AI agents hub (agents, office, daily summary, inbox, connected apps); Your settings (profile, security, appearance) |
