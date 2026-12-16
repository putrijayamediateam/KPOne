# KPOne — instructions for Claude

**KPOne is now called KPJaya** (owner, 9 Dec 2026). Every screen, message, print and download says KPJaya; code names keep `kpone` (commands, databases, functions, cookies, salts, classes and this repository).

KPOne is Klinik Putrijaya's internal digital operating platform (PHP 8.4, Laravel 13, Inertia 3 + Vue 3 + TypeScript, Tailwind 4, PostgreSQL 18).
The repository rules below were written for Codex and apply unchanged to Claude.

@AGENTS.md
@docs/BASELINE.md

`PROJECT.md` (vision, roadmap and the merge list up to PR #208) is not loaded at session start, to save context;
open it when a task needs it.

## Precedence

1. The user's explicit instruction in the current session.
2. `AGENTS.md` (non-negotiable boundaries, security, data rules).
3. `docs/BASELINE.md` (current delivery status — newer than `PROJECT.md`).
4. `PROJECT.md` and `docs/PHASE_*.md` (phase history and design detail).

If `PROJECT.md` and `docs/BASELINE.md` disagree about what is delivered, trust `docs/BASELINE.md` and point out the drift.

## Working rules for Claude

- Never open, print, or edit `.env`. Use `.env.example` only.
- KPOne's rules always win over any coding-style plugin or skill (for example a "smallest change" or "lazy" mode):
  permission and branch checks, `DB::transaction`, row locks, `lock_version`, idempotency keys, audit records,
  the full quality gate and the team review steps are part of every change, never optional extras.
- Do not commit, push, rebase, or open a PR unless the user asks after reviewing the diff.
- One scoped change per branch: `feature/<id>-<slug>`, `fix/<id>-<slug>`, `validation/<id>-<slug>`.
- A module not marked delivered or authorised in `docs/BASELINE.md` is not authorised — ask before building it.
- Business rules go in `app/Domain/*` services and policies, never only in controllers or Vue.
- Every state-changing operation: backend permission + branch scope, `DB::transaction`, row locks,
  optimistic `lock_version`, idempotency key where retries are possible, and an audit record.
- Staff screens are in English. Patient-facing screens (the public QR check-in form and status page, and anything a patient reads) are in Bahasa Melayu. "Panggil semula" stays. Printed documents follow their own wording (the medical certificate, referral and attendance letters are bilingual; the drug label marker is "Ubat Terkawal/Controlled Medicine"). The Malay staff guides stay in Malay.
- Explain findings, plans and reports to the user in English; code, commits and docs stay in English.
- Test/preview servers: never use a command that loads the real `.env` (e.g. plain `php artisan serve`).
  Start servers with explicit DB env for a task-owned database, and verify the effective DB host/port/name
  BEFORE the first HTTP request. If a process ever connects to a database or port you did not create
  for the task, stop immediately and report (treat as a PAUSE, not a self-fix).

## Quality gate (run before handing off)

```bash
php artisan test
composer run lint:check      # Pint
composer run types:check     # PHPStan / Larastan
npm run types:check
npm run lint:check
npm run format:check
npm run build
node --test tests/Frontend/*.mjs
php artisan migrate:fresh --seed   # local/test database only
git diff --check
```

PostgreSQL contention tests must run against a disposable database named for testing; a skipped
PostgreSQL test is not release evidence. Report failures honestly — never weaken a test to pass.

## Release flow

implementation → independent review → UAT → freeze candidate SHA → PostgreSQL 18 validation →
PR to `main` (putrijayamediateam/KPOne) → GitHub Actions → merge → post-merge CI.
Nothing reaches `main` without validation.

## Environment notes

- Developer laptop repo: `C:\Users\User\Herd\KPOne` (Laravel Herd, Windows). `main` on
  `github.com/putrijayamediateam/KPOne` is canonical. Every machine — this laptop, the office PC, the MacBook
  being set up — holds a working copy, not the source of truth.
- Sibling folders `KPOne-*` are UAT/evidence worktrees — do not edit them unless asked.
- The served tree at `C:\Users\User\Herd\KPOne` stays checked out on `main`, always. UAT runs from a detached
  checkout of the exact candidate SHA or a dedicated disposable UAT branch, never from the served tree switched
  onto a feature branch. A branch checked out in the served tree must never also be a worktree target for merge
  work elsewhere. Why: on 2026-09-28, the served tree was left on a feature branch for UAT while the same
  branch advanced from commits made in a sibling worktree; the served tree's index never refreshed, which
  blocked a plain `git checkout` and cost three rounds of investigation to characterise as safe. Nothing was
  lost, but the convention exists so it costs nothing next time.
