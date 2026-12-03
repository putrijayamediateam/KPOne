# KPOne: instructions for GitHub Copilot

KPOne is Klinik Putrijaya's internal clinic system: PHP 8.4, Laravel 13, Inertia 3, Vue 3 with TypeScript, Tailwind 4 and PostgreSQL 18.
These rules come from `AGENTS.md` and `CLAUDE.md`, which apply in full. If this file and `AGENTS.md` disagree, `AGENTS.md` wins.
Read `docs/HANDOVER-2026-12-03.md` (the latest handover) before you start any work; `docs/HANDOVER-2026-12-02.md` and `docs/HANDOVER-2026-12-01.md` hold the earlier history.

## Never
- Never open, print, create, edit or commit a real `.env` file. Use `.env.example` only.
- Never add real patient or staff data, names, phone numbers, emails, credentials or tokens. Tests and seeders use fictional `.test` identities only.
- Never run `migrate:fresh`, `migrate:reset` or `db:seed` against a real server (kpjaya.com).
- Never deploy.
- Never force-push.
- Never rewrite or delete someone else's branch.
- Never merge without the owner's say-so.
- Never switch branches in the served tree (`C:\Users\User\Herd\KPOne` on the owner's laptop). Always work in your own worktree or clone. This happened once on 3 Nov.
- Never weaken, skip or delete a test to get CI green. Fix the cause.
- Never loosen a permission or a security rule. Never grant clinical access to admin roles by implication.
- Never build a module that `docs/BASELINE.md` does not mark as delivered or authorised. Ask the owner first.

## Every change that writes data
Every state-changing operation needs all of these:
- a backend permission and branch-scope check;
- `DB::transaction`;
- row locks;
- an optimistic `lock_version`;
- an idempotency key where a retry is possible;
- an audit record without secrets.

Business rules live in `app/Domain/*` services and policies, never only in controllers or Vue.
New permissions and role grants need the owner's approval. They are added through `app/Domain/Access/PermissionCatalogue.php` plus a permission migration, following the existing pattern.

## Screens
- Staff screens are in English.
- Patient-facing screens (the public QR form and status page) are in Bahasa Melayu.
- The look follows the demo files in `docs/demo/project/*.dc.html`, the owner's chosen design. Port them 1:1, layout only, and keep every handler, route, idempotency key, lock field and money figure.
- Table rule (`docs/design/TABLE-RULE.md`):
  - no table scrolls sideways at 1366 px;
  - below 640 px, rows become label/value cards;
  - money, status and safety columns are never hidden;
  - money is never clipped, and every quantity shows its unit.
- One filled (primary) button per view. Search-then-select uses the shared `InventorySearchSelect` combobox.
- Build test dates from the branch time zone (`Asia/Kuala_Lumpur`), never from the UTC clock. Several CI failures came from this (CLOCK-1 to CLOCK-4).

## Before you hand off (quality gate)
Run all of these before you hand off:

```bash
php artisan test
composer run lint:check
composer run types:check
npm run types:check
npm run lint:check
npm run format:check
npm run build
node --test tests/Frontend/*.mjs
git diff --check
```

- PHP tests need a disposable PostgreSQL test database. Check its host, port and name before the first run.
- `nav-02-top-bar.test.mjs` fails only where the system PHP is older than 8.4. CI uses 8.4.
- Report failures honestly.

## Pull requests
- Use one scoped change per branch: `feature/<id>-<slug>`, `fix/<id>-<slug>` or `docs/<slug>`.
- The PR body says what changed and why, lists every test assertion changed (old → new), and states the checks that ran.
- Required CI checks: attest, static, backend shards 1 to 3, and ci. A branch that is behind `main` fails `attest`. Update the branch from `main`; do not rebase or force-push.
