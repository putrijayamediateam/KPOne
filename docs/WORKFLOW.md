# KPOne working flow

One page that puts KPOne's existing way of working in the order of the "AI Coding Workflow" slide discussed on
10 Dec 2026. **It adds no rule.** Every rule below is quoted or pointed to where it already lives; if this page and
its source disagree, the source wins (precedence in `CLAUDE.md`). Section 6 lists habits from the 10 Dec meeting that
are suggestions only, not rules.

```
Ask ──► Fits in one session? ──yes──► Build ─────────────────────► Quality gate ──► Handover (Green/Yellow/Red) ──► Merge ──► Look back
            │                                                          ▲                     ▲                                │
            └──no──► Design note ──► Slices (job cards) ──► Build each ─┘                     └──── small issue ◄──────────────┤
                                                                                                                              │
Ask ◄──────────────────────────────────────────────────────── big issue ◄─────────────────────────────────────────────────────┘
```

## 1. Ask

- Read `CLAUDE.md`, `AGENTS.md`, `docs/BASELINE.md` and the latest handover first.
- "A module not marked delivered or authorised in `docs/BASELINE.md` is not authorised — ask before building it."
  (`CLAUDE.md`)
- Ask the owner until the request is clear. Owner decisions are recorded in BASELINE section 6, the team's
  `TEAM.md` and `docs/decisions/`.

## 2. Fits in one session?

- "One scoped change per branch: `feature/<id>-<slug>`, `fix/<id>-<slug>`, `validation/<id>-<slug>`." (`CLAUDE.md`)
- "One slice per team session, at most four team sessions at once (plus the Lead UI/UX Designer for reviews)."
  (BASELINE section 6, item 35)
- **No (bigger work):** write a design note first and get the owner's approval (examples: `docs/teams/hr/HR-PLAN.md`,
  `docs/agents/AI-CHATBOX-DESIGN.md`, `docs/design/CLASSIC-ONLY-PLAN.md`), then split it into numbered slices in the
  team's `TEAM.md` backlog (STK-46, HR-14, …). Each slice is its own branch and PR.

## 3. Build and quality gate

- The team Lead builds; the team Reviewer checks (BASELINE section 1, builder teams row).
- Business rules go in `app/Domain/*`; every state-changing operation has backend permission and branch scope,
  `DB::transaction`, row locks, `lock_version`, an idempotency key where retries are possible, and an audit record
  (`CLAUDE.md`).
- Run the full quality gate in `CLAUDE.md` before handing off. "Report failures honestly — never weaken a test to pass."

## 4. Handover: Green, Yellow or Red

Pick the highest colour any part of the PR reaches.

| Colour | What the PR contains | Who may approve and merge | Source |
|---|---|---|---|
| 🟢 **Green** | Gate passes; no existing test assertion changed; no migration, permission, money or payload change; no new screen or layout change | The agent merges its own PR "when CI is green on the current head and there is no conflict" | HANDOVER-2026-12-03 section 1 |
| 🟡 **Yellow** | A new or changed screen or layout | Lead UI/UX Designer's look; "a 'Not OK' from Daniel still holds a layout PR" unless the owner accepts it as debt | BASELINE section 6, item 23 (DES-2); `docs/teams/design/TEAM.md` |
| 🔴 **Red** | A changed existing test assertion; PHP, permissions, money, migrations or payloads; a new permission or role grant; anything not yet authorised | The owner, by tick box | HANDOVER-2026-12-03 section 1; BASELINE section 6, items 35 and 37; `AGENTS.md` (inventory: "new permissions need the owner's approval") |

**Settled by the owner (11 Dec 2026):** a frontend assertion that only locks an old layout or class is **Red** too.
The later 3 Dec rule (HANDOVER-2026-12-03, "every change to an existing test assertion still needs the owner's OK
first") replaces the 28 Nov standing approval in BASELINE section 6, item 35, which let such assertions change with
the Reviewer's and the Lead UI/UX Designer's OK.

Always, whatever the colour: list every changed assertion in the PR; merge one PR at a time, after green CI on each
exact head (BASELINE section 6, item 23); nothing reaches `main` without validation (release flow in `CLAUDE.md`).

## 5. Merge and look back

- After merge: post-merge CI on `main`, then record the slice in the team's `TEAM.md` and, in a docs PR, in
  `docs/BASELINE.md` (section 7 of BASELINE).
- **Complete:** nothing more to do.
- **Small issue** (a misplaced button, a gap, a clock-dependent test): a small fix PR, back through section 4
  (examples: CLOCK-2, CLOCK-5).
- **Big issue** (the design was wrong, a rule was missed): back to section 1 and ask the owner.

## 6. Suggested habits (from the 10 Dec 2026 meeting; not rules)

These need the owner's agreement before they become rules.

- **Focus area:** give a session only the files its slice needs. Keep a chat well under its context limit; before
  clearing, ask for a handover prompt and paste it into the fresh session.
- **Strong model to plan, smaller model to build:** plan and review with the strongest model; let a cheaper model
  carry out a slice whose plan is already written.
- **Renovation:** a regular check (for example weekly) for bugs, untidy code and design debt (`docs/design/DEBT.md`),
  each fix as its own small PR.
- **Teach me:** a short weekly quiz for the owner about how KPOne works, so problems are easier to spot.
- **Stay on track:** plain English, and always say why (already in `CLAUDE.md` for reports to the owner).
