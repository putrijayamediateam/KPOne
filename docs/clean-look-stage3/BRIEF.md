# Clean Look Stage 3: every page laid out exactly like the demo (owner decision, 28 Nov 2026)

The owner wants every KPOne page to look exactly like the demo before Monday 30 Nov 08:30 MYT. Stage 2 changed the look only (tokens, cards, spacing). Stage 3 changes the **layout and structure** of each page to match the demo page: the same header, tabs, filter chips, columns, row actions, side panels and order of blocks.

Demo: https://claude.ai/artifact/KUkn7hc8xW9k2REtRUCFbG. Its pages are the files under `project/<Name>.dc.html`. Read them with the Artifact tool (action "read", with `path`). Your Stage 2 brief (`docs/clean-look-stage2/<area>.md` on branch `claude/relaxed-edison-t8klk2`) lists your pages and their demo files.

## What you may change
- Page layout, structure and component choice in the Vue pages of your area, so each one matches its demo page as closely as you can.
- Things the demo shows that can be **computed in the browser from data the page already receives**, such as counts on doctor chips, status pills, a "waiting longest" list, or the main action button on each row. You may build these.
- Moving existing actions (for example from a row menu to a visible row button, as in the demo) **while calling the same routes with the same data**.
- Frontend test assertions that only lock the **old layout or class names**. The owner gave a standing approval for these on 28 Nov. Rules: the Reviewer confirms behaviour is unchanged, Daniel approves the look, and the PR body lists every changed frontend assertion as old to new. The coordinator records them for the owner to check after Monday.

## What you must NOT change (stop and ask the coordinator)
- PHP, routes, controllers, policies, permissions, migrations, validation, money logic and server payloads. If the demo needs data the page does not have, do not add it to the server. List it as "demo-only (needs server data)".
- PHP test assertions, and any frontend assertion that checks behaviour, permissions, money or wording.
- Wording, unless the demo changes only case or punctuation. Staff screens stay in English, and patient-facing pages in Malay. Do not copy demo sample names or data.
- Privacy: masked search, identity display, allergy and safety warnings and audit behaviour stay exactly as they are.
- Shared files (AppShell/layout, PageHeader, `components/ui`, `app.css` tokens): ask the coordinator first.

## Priority and order
1. The CA and doctor flow first: Registration, Consultation, Dispensary, Billing, Queue/TV, and every role home.
2. Then Panel, Stock, HR, Reports, Admin, Settings, Triage and Website.
3. Ship in pieces. Open a PR for the most-used page as soon as it is done; do not wait for the whole area.

## Process (each PR)
1. Branch `feature/cl3-<area>-<page>` from the newest main.
2. Run the frontend gate: `npm run types:check`, `lint:check`, `format:check`, `build`, and `node --test tests/Frontend/*.mjs` (with the php shim). Also run `php artisan test --filter` for the page's PHP tests. They must still pass unchanged.
3. Take screenshots with synthetic data at 1440 light, 1440 dark and 390 light, with the demo page beside them. Push them to `validation/cl3-<area>-shots`. Your guard may need the owner's OK to push. If it refuses, tell the coordinator the exact text.
4. Reviewer pass. Then open the PR as ready, subscribe, and send the coordinator the branch, SHA, the demo-only list and any changed frontend assertions. The coordinator sends the shots to Daniel and turns on auto-merge after his OK.
5. Do not merge main in repeatedly. The coordinator updates branches in turn.

Session rules are unchanged: no polling; never merge or push to main; no force-push; never read the real .env or connect to kpjaya.com; use a task-owned PostgreSQL 18 database checked before the first request. Keep messages to the coordinator short (session_01MHFmnXJkhBcSBRZ7VAPGDH).
