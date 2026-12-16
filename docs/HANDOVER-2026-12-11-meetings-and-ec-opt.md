# Handover — 11 Dec 2026: meeting transcripts and the optional emergency contact

Session of 10–11 Dec 2026 (Claude Code, MacBook). Read this first when you continue.
This file is **not committed** (untracked in the main checkout). Commit it in a docs PR or delete it once read.

> **Update 15 Dec 2026:** PR #1665 is **closed, not merged**. It was replaced by PR #1673 (EC-1, owner decision 14 Dec), merged into `main`: the emergency contact is a **Registration settings switch, ON (required) by default**. To get the 4 Dec meeting's behaviour (not required), turn the Emergency contact switch OFF on Registration settings, also on kpjaya.com once `2026_12_14_100100` is migrated. The `KPOne-ec-opt` worktree is removed; branch `fix/ec-opt-emergency-contact-optional` remains on GitHub at `bed116dd3`. Sections 1 and 2 below describe #1665 as it was and are history only.

## 1. State right now (as of 11 Dec, superseded)

| Item | State |
|---|---|
| PR [putrijayamediateam/KPOne#1665](https://github.com/putrijayamediateam/KPOne/pull/1665) "make the patient emergency contact optional on Create patient" | **Open, CI green (6/6), mergeable**, behind `main` by a few commits (not a conflict). Auto-fix is on in the old session only. **Not merged — merging is the owner's call.** |
| Branch / worktree | `fix/ec-opt-emergency-contact-optional`, head `bed116dd3` (commit `928e76700` + merge of `main`), worktree `/Users/klinikputrijaya/Herd/KPOne-ec-opt` |
| Main checkout `/Users/klinikputrijaya/Herd/KPOne` | On `main`, behind `origin/main` (run `git pull` before new work). Untracked: `.claude/launch.json`, `docs/agents/IRIS-KPJAYA-SETUP.md` (now on `main` too, via #1664), this file. |
| Meeting transcripts and summaries | `/Users/klinikputrijaya/Desktop/meeting/transcripts/` (see section 3) |

## 2. The emergency contact change (PR #1665)

Owner decision (10 Dec 2026), following the 4 Dec registration meeting: **emergency contact is not mandatory** on Create patient.

- `app/Domain/Patient/Services/PatientEmergencyContact.php`: `normalize()` lost its `required` flag. Still **all three or none** (name, relation, phone).
- `PatientAdministrationService::create()` / `createUsingPolicy()` lost `requireEmergencyContact`; `PatientController::store` no longer forces it.
- Patient **Edit unchanged**: a saved contact can change but not be removed. (Owner may want removal allowed — not asked yet.)
- `resources/js/pages/Patient/Create.vue`: client check only once any emergency field is typed; summary bar "no emergency contact".
- `resources/js/components/patient/PatientFormFields.vue`: no `*` on new patients.
- Changed assertion: `test_create_patient_requires_all_three_details` → `test_create_patient_allows_no_emergency_contact_but_never_half_of_one`.
- `docs/BASELINE.md` 4–10 Dec row updated.

Validation done locally: 4,604 PHP tests on a task-owned PostgreSQL 18.6 (all pass, incl. contention tests), 2,874 frontend tests, Pint, PHPStan, ESLint, Prettier, `migrate:fresh --seed`, `git diff --check`. **Not walked in a browser.** `npm run types:check` / `npm run build` fail locally only because `tesseract.js` is not installed (see section 5); CI passed them.

**Next for #1665:** owner reviews and merges (or asks for changes). After merge: `git worktree remove ../KPOne-ec-opt` and delete the branch.

## 3. Meeting recordings (transcribed and summarised)

Five WhatsApp recordings in `/Users/klinikputrijaya/Desktop/meeting/` were transcribed locally (whisper-cli + `~/whisper-models/ggml-large-v3-turbo.bin`, nothing uploaded). Output in `/Users/klinikputrijaya/Desktop/meeting/transcripts/`: per recording a `.txt`, `.srt` (timestamps) and `.summary.md`, plus **`ALL-MEETING-SUMMARIES.md`**.

| Recording | Length | What |
|---|---|---|
| 4 Dec 11.26.17 AM | 2h13m | Outside adviser reviews two in-house prototypes; advice: one system (merge prototype 2 into KPOne), web app, build in phases |
| 4 Dec 11.27.44 AM | 1h07m | Patient flow + consultation page: red-zone row and pop-up, vitals read from notes, photo gallery, simpler medicine rows, family billing |
| 4 Dec 11.27.57 AM | 3h16m | Screen-by-screen with Haziq: roles (Branch Manager, Inventory rename, no Administrator), On hold/Emergency replace treatment routes, 2-minute registration, merge dispense+payment, HR claims/approval, Puchong live-test plan |
| 4 Dec 11.27.57 AM (1) | 1h10m | Finance/billing/Panel with Adli: co-payment at registration, merge billing+dispensing, day-close discrepancy note, Panel dashboard, daily Panel receivable check |
| 10 Dec 2.58.30 PM | 1h28m | Encik Faiz on AI workflow + inventory: one "Product Matrix", dead stock ~90 days, daily low-stock → draft PO, receiving verified by Yaya |

Speaker names are Whisper guesses (Haziq/Aziz, Dr Amar/Ammar, Adli/Adelie) and were not checked against the audio.

## 4. Open follow-ups from the meetings (none started)

Each needs the owner's decision before building; several are **not authorised** in `AGENTS.md` / `docs/BASELINE.md` section 4:

- Not authorised yet: appointments / follow-up (TCA) booking, vaccine and antenatal schedules with reminders, AI approving leave or changing data on its own, auto-posted marketing, sending clinical notes to the AI beyond Iris's approved scope, using Yezza notes as AI training data.
- Possibly buildable but need a decision and a slice: red-zone row + sticky doctor pop-up; merge dispense and payment (conflicts with an earlier wish to confirm dispensing before payment); co-payment at registration; day-close discrepancy note; Panel dashboard tiles and daily receivable check; inventory "Product Matrix" merging stock review/health/ageing; role changes from the 4 Dec 11.27.57 meeting (Branch Manager as "Operation", Stock Admin → Inventory, drop Administrator, CA Supervisor without inventory, MA view-only); registration field order and "Who pays" → "Payment"; HR claim category and label changes.
- Check against what other sessions already built (e.g. stk-62a/62b/63 worktrees, inventory decisions of 11 Dec in memory) before proposing anything.

## 5. Local environment lessons (this Mac)

- **Test DB:** `phpunit.xml` defaults to SQLite, but migrations need PostgreSQL. The Homebrew PG18 on 5432 has `max_locks_per_transaction = 64`, too low for the full suite (`out of shared memory` when it drops ~300 tables). Without changing the user's server, start a task-owned one:
  ```bash
  export LC_ALL=en_US.UTF-8; P=<scratchpad>/pg; BIN=/opt/homebrew/opt/postgresql@18/bin
  $BIN/initdb -D $P -U kpone_test --auth=trust -E UTF8
  $BIN/pg_ctl -D $P -o "-p 55433 -k $P -c listen_addresses=127.0.0.1 -c max_locks_per_transaction=2048 -c fsync=off" -l $P.log -w start
  $BIN/createdb -h 127.0.0.1 -p 55433 -U kpone_test kpone_<task>_test
  ```
  then `APP_ENV=testing DB_CONNECTION=pgsql DB_URL= DB_HOST=127.0.0.1 DB_PORT=55433 DB_DATABASE=kpone_<task>_test DB_USERNAME=kpone_test DB_PASSWORD= DB_SSLMODE=disable`, verify with `php artisan tinker --execute 'echo DB::connection()->getDatabaseName();'` before running, and `pg_ctl stop` + delete the folder afterwards. `LC_ALL` is required (otherwise "postmaster became multithreaded").
- `config/database.php` defaults `sslmode` to `require`; local servers need `DB_SSLMODE=prefer` or `disable`.
- **Worktrees:** do **not** symlink `vendor` from the main checkout — Composer then loads `App\` classes from the main checkout, so tests run the old code. Clone it: `cp -Rc ../KPOne/vendor vendor`. Copy the git-ignored generated folders too: `resources/js/routes`, `resources/js/actions`, `resources/js/wayfinder`. A `node_modules` symlink is fine.
- Full suite: run `php -d memory_limit=4G vendor/bin/phpunit` (Herd's 128 MB is not enough), but `tests/Feature/Website/WebsiteArtifactBuildTest.php` refuses to build under a raised limit — rerun that file at the default limit (18/18 pass).
- `tesseract.js` (added 10 Dec for the IC scan) is **not installed** in the main checkout's `node_modules`, so `npm run types:check` and `npm run build` fail locally on `main` too. Fix: `npm install` in the main checkout (downloads from npm — ask the owner first). A kpjaya.com deploy needs it before `npm run build`.
- Local transcription: `whisper-cli -m ~/whisper-models/ggml-large-v3-turbo.bin -f <16 kHz mono wav> -l auto -t 8 -mc 0 -otxt -osrt -of <out>`; about 2 minutes per hour of audio on this M5 Pro. Convert other formats with `ffmpeg -i in.mp4 -ar 16000 -ac 1 out.wav`.
