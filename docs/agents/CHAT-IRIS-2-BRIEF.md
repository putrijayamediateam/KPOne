# CHAT-IRIS-2 brief: one AI entry point (remove Ask KPJaya and the Space quick questions)

Status: **owner-approved scope (3 Dec 2026, design note [AI-CHATBOX-DESIGN.md](AI-CHATBOX-DESIGN.md) section 0.8). Ready to
build.** Written 4 Dec 2026 for the session that builds it. Read `CLAUDE.md`, `AGENTS.md`, the latest handover
(`docs/HANDOVER-2026-12-03.md` section 6) and design note section 0 first.

## 1. Why

The owner wants staff to see **one** place to ask questions: **Iris**. Iris slice 1 (PR #1656, merged 3 Dec 2026) put Iris on
every page:
- a sparkle button on the rail above Settings;
- a top-bar button below 1024 px;
- Cmd/Ctrl+J;
- the floating `IrisPanel`.

Two older "ask" surfaces are still on screen and must go, so the system does not look unplanned:

| Surface | What it is today | Decision |
|---|---|---|
| **Ask KPJaya** | Clinic management menu row and page `GET /agents/assistant` (`AgentAssistantController`, `resources/js/pages/Agents/Assistant.vue`, permission `ai_assistant.use.organisation`, Director). Preset questions with tables (`App\Domain\Agents\Assistant\QuickQuestions`, `DirectorAssistant`, `QuickAnswer`). | **Remove the page, its route and its menu row.** Its preset questions become **example questions inside Iris**. |
| **Quick questions** in each department Space | `SpaceAskPanel` on `resources/js/pages/Spaces/Show.vue`, `POST /spaces/{space}/ask` (`SpaceAskController`, `App\Domain\DepartmentSpace\SpaceAskService`, `SpaceQuestions`). Fixed questions, nothing typed. | **Remove the panel and its route.** In its place, show a few **example-question chips that open Iris with the question filled in**. Never send by themselves. |

## 2. Scope

**In scope**
1. Ask KPJaya:
   - Remove the route `agents.assistant`, `AgentAssistantController`, the page `Agents/Assistant.vue` and the menu row
     in `App\Domain\Access\ClinicManagementNavigation` ("Ask KPJaya").
   - Remove `App\Domain\Agents\Assistant\*` **only if nothing else uses it**. Check the agent registry, the Office, the
     daily summary and the tests first. The registered agent `director_assistant` (Dato' Arif) and its tool allowlist
     are agent-platform records: **keep them** unless they exist only for this page.
2. Space quick questions:
   - Remove `SpaceAskPanel.vue`, the route `spaces.ask`, `SpaceAskController` and the `$ask` wiring in
     `DepartmentSpaceController`.
   - Remove `SpaceAskService` and `SpaceQuestions` if nothing else uses them. Keep `SpaceAsOf.vue` if other Space
     cards use it.
3. Replacement chips:
   - In each Space, where the panel was, put a small "Ask Iris" block with **up to 3 example questions** for that Space.
     They are plain-language versions of the removed preset questions.
   - Clicking a chip calls `useIris().openIris(question)` (`resources/js/composables/useIris.ts`): Iris opens with the
     text in the box. It is never sent by itself.
   - Show the block only when `page.props.iris?.enabled` is true. When Iris is off, show nothing (no empty space).
4. Iris examples:
   - `AgentChatController::EXAMPLES` may take the best Ask KPJaya questions. Each example shows only when the person
     can ask the tool behind it (already built).
5. Tests:
   - Remove or rewrite the tests that pin the removed surfaces. Found with grep on 4 Dec:
     - `tests/Feature/Agents/DirectorAssistantTest.php`
     - `tests/Unit/Agents/QuickQuestionsTest.php`
     - `tests/Unit/SpaceQuestionsRegistryTest.php`
     - `tests/Feature/Agents/AgentMenuLinksTest.php`
     - `tests/Feature/ClinicManagementTest.php`
     - `tests/Feature/Agents/AgentRegistryTest.php`
     - `tests/Feature/Agents/AgentRunRecorderTest.php`
     - `tests/Feature/Agents/AgentToolGatewayTest.php`
     - frontend: `ag-5-director-quick-answers`, `cl3-quick-answers`, `ag-34-expiry-window-labels`,
       `classic-only-co8-kept-agents`, `ds-1-space-shell`, `ds-10-inactive-since`, `stk42b-expiring-soon-wording`
   - Add tests that prove:
     - the routes are gone (404);
     - the menu row is gone;
     - no Space page renders `SpaceAskPanel`;
     - the chips call `openIris` and render only when Iris is on.
   - Keep `tests/Frontend/chat-iris-panel.test.mjs` passing. It already checks that the old drawer is gone.
6. Docs, in the same PR:
   - design note section 0.8: mark the two removals done;
   - CONTRACT section 17: Ask KPJaya removed;
   - BASELINE item 38: one line;
   - the handover.

**Out of scope (do not do without the owner)**
- **Revoking or deleting the permission `ai_assistant.use.organisation`.** Leave it in place; unused permissions are
  retired only by a migration with the owner's approval. List it in the PR as "unused, to retire later".
- The "Ask through Claude" backend (`/agents/ask`, CHAT-2). It is already off the staff screens and stays behind its
  switch.
- Anything about the model, Ollama, Tailscale or kpjaya.com.
- Any new AI feature.

## 3. Rules to keep (from AGENTS.md and section 6 of the handover)

- **One AI entry point: Iris.** Add no other chat box, drawer, assistant page or "ask" panel.
- Permissions are enforced in the backend; hiding a button is not access control.
- Work in your own worktree (for example `KPOne.worktrees/chat-iris-2`), never in the served tree
  `/Users/klinikputrijaya/Herd/KPOne`.
- Never create, read or print a `.env`, and never run `php artisan serve` or `npm run dev` in the served tree.
  - Test database: your own PostgreSQL cluster, passed through environment variables (handover section 5).
  - Test server: the Laravel router script from `public/` in your worktree (`php -S 127.0.0.1:<port> ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`).
  - Stop the server when done, and make sure `public/hot` does not exist.
- Any new test class that extends `Tests\TestCase` and touches the app must `use RefreshDatabase;`. A plain TestCase
  rebuilds the committed schema and collides in a parallel CI shard (this broke PR #1656 once).
- Pinned role permission lists (`RoleOneRolesTest`, `MedicalAssistantRoleTest`) already include the Iris grants. Do
  not drop them.
- Quality gate before handoff:
  - backend: `php -d memory_limit=-1 artisan test --parallel --processes=8 --testsuite=Unit,Feature --passthru-php="-d memory_limit=-1"`;
  - backend checks: Pint, PHPStan;
  - frontend: lint, format, types, `node --test tests/Frontend/*.test.mjs`, build;
  - migrate and seed with dummy data;
  - `git diff --check`.

  Report failures honestly.
- Do not commit, push or open a PR until the owner asks after reviewing the diff. Rebase on `main` before the PR; CI's
  `attest` job refuses a stale base.

## 4. Done when

- No "Ask KPJaya" menu row, page or route.
- No Quick questions panel or route in any Space.
- Each Space shows at most 3 Iris example chips, only when Iris is on.
- Iris is the only place to ask.
- All checks pass, and the PR records the unused `ai_assistant.use.organisation` for later retirement.
