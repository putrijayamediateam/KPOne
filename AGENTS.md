# KPOne agent instructions

These rules apply to the entire repository.

Every tool (Claude Code, opencode, Copilot or a person) starts by reading `CLAUDE.md` (working rules, quality gate and
release flow; they apply to all tools) and the latest handover, `docs/HANDOVER-2026-12-03.md`.

## Non-negotiable boundaries

- KPOne is independent. Do not modify, import code from, or add a runtime dependency on `MiniWeb_KlinikPutrijaya_Fullstack`.
- Never create, read, print, or commit a real `.env`. Work from `.env.example` placeholders only.
- Never add real patient data, staff personal data, employee names, private email addresses, phone numbers, credentials, tokens, or operational secrets.
- Use fictional `.test` identities in tests and local-only seeders.
- Do not build patient, registration, queue, appointment, clinical, diagnosis, prescription, dispensary, billing, inventory, HR workflow, finance workflow, website integration, Yezza, WhatsApp, OTP, or data-migration features until their phase is explicitly authorised. Website content management is authorised in DRAFT-ONLY form (2026-10-22); publishing, public intake, feedback, analytics, Search Console, deployment, import and any use of the old website remain unauthorised (see docs/BASELINE.md). The owner-authorised WA-01 exception (2026-10-22) permits only a staff-initiated WhatsApp click-to-chat link using a patient's saved number; KPOne sends nothing and uses no WhatsApp integration or message storage. Apart from the KPOne HR exception below, WhatsApp messaging, OTP and all other messaging features remain unauthorised. KPOne HR (staff roster, leave, attendance and overtime, employee records and documents, staff credentials, staff claims, payroll and payslips, HR memos and reports) is owner-authorised from 2026-11-05 as a programme built slice by slice under docs/teams/hr/TEAM.md. The owner-authorised KPOne HR exception (2026-11-06) also permits, for staff and HR only: staff messages by WhatsApp, SMS and email, and OTP; a locum portal; a compulsory photo at clock-in and clock-out (HR-PHOTO, owner 2026-11-12/13), and an optional location check at clock-in; a link to the outside HR product; and a public job-application form. Each item needs its approved HR design note, the Lead UI/UX Designer's look and a ship-it; provider API keys live only in the environment's secrets, never in code or a `.env`; locum accounts are created only through `StaffProvisioningService` (no self-registration; unknown identities never create users); there is no continuous location tracking, only an inside, outside or unavailable result; and data stays synthetic until the owner provides the PDPA review (and, for payroll, the clinic's leave policy and the accountant's confirmation). Patient messaging and all other messaging features remain unauthorised. The owner-authorised inventory programme (2026-11-11) permits purchasing, supplier invoice matching (no payment in KPOne), replenishment suggestions, cycle counts, a controlled-drug register, cross-branch recall holds, stock valuation, COGS and a downloadable journal summary (no accounting integration), slice by slice under docs/teams/inventory/TEAM.md; valuation is labelled with the weighted average cost policy the clinic's accountant approved verbally on 25 Nov 2026, and new permissions need the owner's approval.
- The owner-authorised AI chatbox **Iris** (2026-11-24, revised and approved in writing 2026-12-03, docs/agents/AI-CHATBOX-DESIGN.md section 0) permits KPOne to send staff questions to one configured AI model, run locally on clinic-owned hardware over a private link (or, if the owner later chooses, one paid provider), slice by slice. It never sends patient names, identity numbers or contact details; it is switched on only by the owner, per server; any provider key lives only in environment secrets; it has a kill switch, limits and an audit trail without the text; each person gets answers only within the permissions and branches they already hold; free SQL is limited to the masked `ai_read` views for the Director and Finance Officer; and the AI never saves, orders or changes clinic data without a person's own action. The connector (Claude calls KPOne) is separate.
- Do not commit or push unless the user explicitly asks after reviewing the diff.

## Architecture

- Keep a modular monolith and normal Laravel conventions.
- Place business rules under `app/Domain/{Organisation,Identity,Access,Audit,Patient,Visit,Queue,Clinical,Shared}`.
- Do not add a modules framework, microservice, broker, Kubernetes configuration, or speculative infrastructure.
- Prefer Laravel first-party features. Add a dependency only when its value and security posture are clear.
- Use internal numeric primary keys. Add public identifiers separately only when an external contract requires them.
- Store timestamps in UTC; localise only at presentation boundaries.

## Access and security

- Treat roles and permissions as separate concepts.
- Name scoped permissions explicitly with `.own`, `.branch`, or `.organisation` suffixes.
- Enforce permissions and branch access in backend middleware, policies, and domain services. Frontend visibility is only a usability aid.
- Never grant a technical administrator clinical-content permission by implication. Future clinical permissions require an explicit role decision.
- Unknown Google identities must never create users. Social login may authenticate only an existing active account.
- Audit identity, access, activation, and branch-assignment changes without recording credentials, tokens, cookies, or secret fields.
- Preserve CSRF protection, session regeneration, rate limits, secure-cookie production settings, and inactive-session rejection.
- Internal account creation must use `StaffProvisioningService`; public registration must remain disabled.
- Staff role, branch-access, and status mutations must reject self-escalation and targets with greater effective administrative authority. The protected director authority may not be governed by a non-director account.
- Active staff must retain exactly one currently effective primary branch. Future-only primary access is not a Phase 0B employment lifecycle.
- Bootstrap passwords, when used, are one-time administrator inputs: hash immediately and never audit, log, return, flash, or persist them as plaintext.

## Data and migrations

- Multi-branch staff relationships belong in `staff_branch_assignments`; do not reduce them to a single `users.branch_id`.
- Runtime branch-assignment mutations must go through `BranchAssignmentService`. Controlled local/testing bootstrap seeders and test fixtures may write synthetic records directly when needed to establish initial state; that path is not an application mutation API.
- Add foreign keys and indexes deliberately. Avoid destructive cascades for organisation reference data.
- Keep audit records append-oriented; system-event state transitions must remain explicit and auditable.
- Reference staffing counts are documentation, not identities or generated user records.

## Worktrees

- The served tree at `C:\Users\User\Herd\KPOne` stays checked out on `main`, always. UAT runs from a detached
  checkout of the exact candidate SHA or a dedicated disposable UAT branch, never from the served tree switched
  onto a feature branch.
- A branch checked out in the served tree must never also be a worktree target for merge work elsewhere. Why:
  on 2026-09-28, the served tree was left on a feature branch for UAT while that same branch advanced from
  commits made in a sibling worktree; the served tree's index never refreshed, which blocked a plain
  `git checkout` and cost three rounds of investigation to characterise as safe. Nothing was lost, but the
  convention exists so it costs nothing next time.

## Quality gate

Before handoff, run backend tests, PHP formatting/static analysis, frontend type/lint/format checks, production build, migration/seed verification with dummy data, and `git diff --check`. Report failures honestly.
