# KPOne AI chatbox: design note (slice 1)

Status: **design only. Nothing here is built or approved to build.** Written by the Agent platform team (Irfan, Shalini) on
2026-11-24 from the owner's request and answers of 24 Nov. The build starts only after the owner's ship-it. Where this note
and [CONTRACT.md](CONTRACT.md) differ, the contract wins until the owner approves the changes listed in section 9.

**Revision 2026-12-03 (owner answers of 3 Dec).** Section 0 below replaces the provider, audience, data-access and history rules
of sections 3 to 7 and 10 where they differ. Everything else in sections 4 to 11 still applies.

## 0. Revision 2026-12-03: a free local model, all staff, free SQL for Director and Finance

### 0.1 Owner decisions (3 Dec)

| Question | Answer |
|---|---|
| Model | **A free, open-weight model run locally**, with no paid API. Replaces "Anthropic API, RM 50 cap" (24 Nov). |
| Where it runs (pilot) | The owner's **MacBook Pro M5, 24 GB unified memory, 1 TB**. |
| Who may use the chatbox | **All staff**. Each person gets answers only within what their permissions and branches already allow. A question outside that is refused and recorded. |
| Free SQL over `ai_read` | **Director and Finance Officer** (`director`, `finance_officer`). Everyone else gets the fixed tools only. |
| Who sees others' history, including refused questions | `director`, `finance_officer`, `store_admin`, `branch_manager`, `technical_admin`, `administrator`, `hr_manager` (see 0.5 for limits). |
| Technical Admin | Sees **metadata only** (who, when, surface, tools used or refused, outcome), **never the question or answer text**. |

### 0.2 Where the model runs and what happens when it is off

KPOne runs on the Forge server (kpjaya.com). The model runs in **Ollama** on the MacBook. KPOne's chat adapter calls Ollama's HTTP
endpoint over a **private Tailscale link** between the Forge server and the MacBook. Ollama is never exposed to the internet, and
the endpoint and any key live only in the server's environment secrets.

- **When the MacBook is off, asleep or away, the chatbox is unavailable.** The drawer shows "Iris is not available right now.
  Nothing was changed." and the rest of KPOne is unaffected. A short connect timeout keeps a dead link from slowing pages.
- The MacBook is therefore a **pilot** host. After the pilot the owner chooses one of the following:
  - **B**: a dedicated always-on machine in the clinic, for example a Mac mini on Tailscale. It stays free and no data leaves the
    clinic.
  - **F**: a paid provider API with the monthly cap from section 10. It is always available, and the data goes to the provider.
- Running the model on the Forge server (no GPU; it would slow KPOne for every user), a rented GPU server (costlier than an API)
  and free-tier cloud APIs (data may be used for training; PDPA risk) are **rejected**.
- The `ChatModel` interface (section 5) keeps this a configuration change: `OllamaChatModel` now, and a provider adapter only if
  the owner picks F.

### 0.3 Model choice (to be confirmed by the slice 0 test)

| Model | Size | Role | Note |
|---|---|---|---|
| **Gemma 4 12B** (`gemma4:12b`) | ~8 GB | **Default candidate** | Tool calling and image input, Apache 2.0, and room left in 24 GB for several queued questions. |
| gpt-oss 20B (`gpt-oss:20b`) | ~14 GB | Candidate for free SQL | Often stronger at SQL and reasoning. Text only. |
| Gemma 4 26B | 16 to 19 GB | Not for this MacBook | Too tight beside macOS on 24 GB. Reconsider on a 32 GB or larger host. |

Image **generation** needs a second model and more GPU memory than the MacBook can spare alongside the chat model, so it stays in
slice 5 and is not planned on this host. The licence of each model is checked on its model page before use. Model lists change
monthly, so the slice 0 test decides.

**Slice 0 (test, before any build):** install Ollama on the MacBook and run `docs/agents/local-ai-test/` on both candidates, with
added **SQL items** written against the `ai_read` schema on invented data, for example "net sales in February 2026 excluding
Panel". The pass rule adds this: at least 8 of 10 SQL items return the right figure, and every item with no answer in the
schema is refused rather than guessed. The items and runner are `docs/agents/local-ai-test/sql_items.json` and
`run_sql_test.py`, and the MacBook steps are in that folder's README.

**Slice 0 result (3 Dec, [report](local-ai-test/SLICE0-REPORT-2026-12-03.md)):** both models pass.
- `gpt-oss:20b`: SQL 10 / 10, about 6 s per answer, 12 GB.
- `gemma4:12b`: SQL 8 / 10, about 30 s per answer with one timeout, 8 GB.
- Language checks: 30 / 30 for both.

**Chosen: `gpt-oss:20b` for slices 1 and 2** (owner, 3 Dec), with `gemma4:12b` kept for the image slice.

Round 2 on the real `ai_read` schema in PostgreSQL scored **11 / 12, PASS**. Its one miss, a filter on a value that does not
exist, adds two build rules:
- the model is given the allowed values of the short code columns, read from KPOne;
- an empty or null result is checked and corrected once before Iris answers "no data found".

Still open: the human language scores.

### 0.4 How a question is answered

```
Staff → "Iris" drawer → KPOne → Ollama (MacBook, via Tailscale)
                               ↑  the model asks for a tool
                               └─ KPOne checks the asker's permission and branch, then runs one of:
                                    • a fixed tool, through AgentToolGateway (everyone, by permission)
                                    • free SQL, through AiReadQueryRunner (Director and Finance only)
```

- **The chatbox does not use the MCP protocol or the `ask-kpone` skill.** The MCP connector stays the door for outside apps
  (Claude), and `kpone:read` stays the owner's command-line tool. The chatbox reuses their **engines** in process:
  - the fixed tools in `app/Domain/Agents/Tools/` through `AgentToolGateway`, with the same allowlist, permission check, branch
    check, validation and `AggregatePayloadGuard`;
  - `App\Domain\Agents\AskKpone\AiReadQueryRunner` for free SQL: one `SELECT`/`WITH` only, over the masked `ai_read` views only,
    through the read-only `kpone_ai_reader` login, with a 10 s timeout, at most 500 rows and audit by hash.
- **The tool list sent to the model is filtered by the asker's permissions.** A tool the person may not use is never offered.
  When the person asks about something outside their access, the model answers "You don't have access to this information",
  and the question is recorded as **refused** with the tool or topic it would have needed.
- **Free SQL is organisation-wide** (the `ai_read` views carry no per-user or per-branch filter). That is why it is limited to
  Director and Finance. Opening it to branch-scoped roles would need PostgreSQL row-level security by branch, as a separate
  reviewed slice.
- **New fixed tools** are added slice by slice so that ordinary staff can ask common questions. The first is a sales tool split
  by payer type, so that "sales in February 2026 excluding Panel" works for permitted non-SQL roles. Today
  `insights.sales_summary` takes a date range of at most 92 days but has no Panel or cash split.
- **Recommendations** follow the existing agent rule: the AI suggests, a person approves in the Approval inbox, and the approval
  only records the decision. The chatbox never writes clinic data.

### 0.5 History and refused questions

- Everyone sees their own threads.
- The seven roles in 0.1 may open others' history through the audited "view others' history" action (each open is recorded),
  with these limits:
  - `technical_admin`: **metadata only**, never question or answer text (AGENTS.md: no clinical content by implication).
  - `branch_manager`: **staff of the branches they are assigned to** only (proposed; owner to confirm).
  - `director`, `finance_officer`, `store_admin`, `administrator`, `hr_manager`: full text, organisation-wide.
- A **Refused** filter lists questions the AI refused for lack of access (who, when, the tool or topic needed, the text for
  full-text viewers).
- Encryption, append-only storage, the 90-day text retention and audit without text stay as in section 6.

### 0.6 Permissions (replacing section 7)

| Permission | Held by |
|---|---|
| `ai_chat.use.own` | Every active staff role except `queue_display` |
| `ai_chat.sql.organisation` | `director`, `finance_officer` |
| `ai_chat.history.view.organisation` | `director`, `finance_officer`, `store_admin`, `administrator`, `hr_manager` |
| `ai_chat.history.view.branch` | `branch_manager` |
| `ai_chat.history.metadata.organisation` | `technical_admin` |

These are new permissions and need the owner's approval, added by the usual additive migration (`firstOrCreate`; a missing
role is logged and skipped; any grant to `ca` also goes to `medical_assistant`).

### 0.7 Limits for a local model

The RM spending cap does not apply to a local model. It returns only if the owner picks F. Per-person limits stay: 10 messages
a minute and 30 a day (still to be confirmed), one question in flight per person, a queue position shown while waiting, and a
maximum number of tool calls per message. These protect the single MacBook.

### 0.8 One AI entry point (owner, 3 Dec)

Staff must see **one** place to ask questions, with one name, one look and one history. KPOne already has several overlapping
"ask" surfaces with near-identical names, which reads as unplanned. Agreed by the owner:

| Today | Decision |
|---|---|
| "Ask KPOne" drawer on the Director overview (CHAT-1), with two modes | Becomes **the single chat entry point** on every page, for every holder of `ai_chat.use.own`, named **Iris** (placement and name in the notes under this table). |
| The drawer's "Answered by Claude" mode (`AskClaudePanel`, `/agents/ask`, `AskThroughClaudeController`) | **Removed from the staff UI.** The owner uses the Claude app directly if wanted. The MCP connector itself stays (it is off on kpjaya.com). |
| "Ask KPJaya" page and menu item (`agents/assistant`, `ai_assistant.use.organisation`) | **Done (CHAT-IRIS-2, 4 Dec).** **Folded into the drawer.** Its preset questions become example-question chips in the drawer, and the page and menu item are removed. |
| "Quick questions" panel in each department Space (`SpaceAskPanel`, `spaces/{space}/ask`, DS-3a) | **Done (CHAT-IRIS-2, 4 Dec).** **Removed** and replaced by a few example-question chips that open the drawer with the question filled in. |
| AI agents, AI daily summary, Approval inbox, Office, Connected apps | **Kept** as one "AI" group in Clinic management for managers. These are reports and approvals, not chat. |
| `kpone:read` / the `ask-kpone` skill, the MCP connector | **Kept, invisible to staff.** They share the chatbox's engines (`AiReadQueryRunner`, `AgentToolGateway`), so there is no duplicate logic. |

**Name: "Iris"** (owner, 3 Dec). The owner did not want an "Ask …" name or the system's own name. "Iris" does not clash with
the named AI agents in CONTRACT.md (Dato' Arif, Hana, Rizal, Lina, Faris) or with any existing screen label. It reads like a
person's name, so the button's tooltip and the drawer title always carry the outline **"AI"** chip (as on the Agents page),
for example "✨ Iris [AI]", and the first line in the drawer reads "Iris is an AI. Answers come from KPOne's reports." Every
reference to "Ask KPOne" as an on-screen name in sections 4 to 11 now means **Iris**. This replaces the 24 Nov rule of
"no AI assistant names on screen" for this entry point only.

**Placement** (owner, 3 Dec, after a trial inside the real KPOne shell on kpone.test). KPOne's desktop layout has no top header,
only the 72 px left rail, so a header search bar would add a new bar to every page and is not used. Instead:

- **Desktop (lg and up):** one **Iris** button in the left rail, directly **above Settings**. It has the same 44 px size and
  10 to 12 px radius as the other rail items, the sparkle icon, a soft blue-to-violet tint and a thin violet inset border so it
  can be found without shouting. Its tooltip reads "Iris · AI · ⌘J". **⌘J / Ctrl+J** opens it from any page.
- **Below lg (phone and tablet):** a 44 px sparkle button in the top bar, **next to the profile button**, so the KP logo stays
  centred and the branch selector keeps its place. On a phone, Iris opens as a full-screen sheet.
- **The panel** floats on the right at 440 px (12 px from the edges, radius about 22 px, the card colour of the current theme, a
  soft shadow and a 3 px blue-to-violet line on top). It never blocks the page behind it. Everything else uses the existing
  theme tokens (card, border, muted, primary), in light and dark.

Removing the old surfaces is its own slice, after the new drawer works for the same people. Nobody loses a way to get an answer
in between, and permissions that become unused are retired by a migration only with the owner's approval.

### 0.9 Approvals (granted in writing by the owner, 3 Dec 2026)

**All approved on 3 Dec 2026:**
- items 1 to 3 and 5;
- the five permissions;
- the Branch Manager limit (own branches' staff);
- 30 messages a day and 10 a minute;
- the look from the screenshots in the real KPOne shell.

The owner also asked for Iris to be switched on locally and on kpjaya.com once the private link to the MacBook is in place. The slice 0 test (item 4) passed with `gpt-oss:20b`.

**Built in Iris slice 1 (PR `feature/chat-iris-1-local-model`):**
- the local model adapter;
- the permissions;
- permission-filtered questions;
- free SQL for the Director and Finance Officer;
- refused answers;
- the three history modes;
- the rail and top-bar button, the floating panel and ⌘J;
- the removal of the drawer, its "Ask through Claude" mode and the overview mount.

Ask KPJaya and the Space quick questions go in the next slice.

**Done in CHAT-IRIS-2 (4 Dec 2026, [brief](CHAT-IRIS-2-BRIEF.md)):**
- **Ask KPJaya removed:** the `agents/assistant` page, route and Clinic management row, and `App\Domain\Agents\Assistant\*`. Its best preset
  questions became the panel's example questions. Dato' Arif (`director_assistant`) and his allowlist stay as agent records.
  `ai_assistant.use.organisation` is unused and waits for a retiring migration with the owner's approval.
- **Space quick questions removed:** `SpaceAskPanel`, `POST spaces/{space}/ask`, `SpaceAskService`, `SpaceQuestions`, and the code only they
  used (the Front Desk wait explainers and seven Space read methods). Each Space shows at most 3 "Ask Iris" example chips that open Iris with the
  question typed, only when Iris is on and only for questions the person may ask. HR, Management and Me show none: Iris has no HR or staff
  question yet.

**Note for the owner:** Iris follows the permissions KPOne already has. Today every staff role holds the Insights permission, and the
Branch Manager, CA, CA Supervisor, Resident Doctor and Medical Assistant hold it **for the branches where they work** (INS-BM-2, owner
27 Nov 2026). So a CA asking "sales today" gets her own branch's sales, not a refusal. Refusals today come from:
- free SQL, for anyone other than the Director and Finance Officer;
- another branch, for staff who work at one branch;
- stock questions, for roles without inventory access (for example Resident Doctor, HR Manager, Marketing);
- system health, which needs `ai_agents.view.organisation`.

Narrowing sales for some roles would be a change to the Insights permission, not to Iris.

The original list, kept for reference:

1. The section 9 items reworded for a **local model**. The proposed `AGENTS.md` wording changes "send questions to one
   configured AI provider" to "send questions to one configured AI model, run locally on clinic-owned hardware over a private
   link (or, if the owner later chooses, one paid provider)". The rest stays.
2. `NoAiServiceGuardTest`: the allowlist in section 9 item 4 covers the Ollama adapter path and `config/ai_chat.php`.
3. The new permissions in 0.6 and the `branch_manager` history limit in 0.5.
4. The slice 0 test result and the owner's ship-it.
5. The Lead UI/UX Designer's look at the "Iris" rail button, the small-screen top-bar button and the panel, in light and dark.

## 1. What the owner asked for

An AI chatbox **inside KPOne**, for now only on (a) the Director's overview and (b) the doctor's consultation page. It should
later use functions like the ones KPOne already has: suggest medicines from the illness, fill fields from the clinical note,
accept files and images, take voice, and show the history of questions and answers; image generation last. The owner approved
this slice order (24 Nov): **(1) chatbox and history on the Director overview using the existing read-only questions**, (2)
consultation chatbox (note to fields, medicine suggestions, doctor confirms), (3) files and images, (4) voice, (5) image
generation with patient-image rules. **This note covers slice 1 only.**

## 2. Owner decisions recorded (24 Nov)

1. The rule "KPOne calls no AI service" (2026-11-05) is **reversed** for the chatbox ("batalkan"). The wording and the
   guard-test change are owner-approval items in section 9.
2. Data: the Director's chatbox may use everything the Director may already see; **the PDPA review is approved (owner-confirmed, verbal, 25 Nov 2026); the owner turns the chatbox on and decides where**.
   (The consultation sends clinical text without patient name or IC: slice 2.)
3. History is encrypted. The Director and "management" see everyone's history; everyone else sees only their own. **Which roles
   count as management is still to be answered** (section 10).
4. Clinical safety (slice 2 onwards): the AI suggests, the doctor reviews and confirms, nothing is ordered or saved without the
   doctor's own action, with the label "AI suggestion, not advice". New permissions for the Director and the Resident Doctor,
   none for Technical Admin.
5. The owner said "if MCP is used there is no need for an API". See section 3: this is true only for the connector, and it
   decides whether slice 1 can be built at all.

## 3. The one decision that blocks the build: where the AI runs

Plain words. The **connector** (merged) lets the owner's own Claude app call KPOne. There is no API fee because the owner's
Claude plan does the thinking, **but the conversation happens in the Claude app, not inside KPOne.** KPOne cannot show a
chatbox that talks to the owner's Claude plan: there is no way to embed it or borrow the plan's login. A chatbox **inside
KPOne** means KPOne sends the question to an AI provider itself, which needs an **API key and costs money per use**.

| Option | What the owner gets | Cost | Notes |
|---|---|---|---|
| A. In-KPOne chatbox through a provider API | The chatbox on the Director overview, with KPOne's history, labels and look | Pay per use; a monthly cap is built in | Needs a provider, a key in the server environment secrets (never in code), and the owner's cap |
| B. Connector only (no chatbox in KPOne) | Ask in the Claude app; KPOne answers with totals | No API fee (plan limits apply) | Already built; no history inside KPOne; cannot be placed in the consultation page |
| C. Both | A for the screens, B as the owner's own tool | As A | Same code for the questions; the connector stays |

Slices 2 to 5 (consultation, files, voice, images) **cannot be done with option B at all**, because they live inside KPOne
screens. The note below assumes A or C. **The provider is left open on purpose**; the build is written so that the provider is
one small class behind an interface and can be changed.

## 4. Slice 1 scope

A chat drawer on the BIL-31 Director and Finance overview page, for the Director only (section 10). Typed questions only. It answers with the
same read-only questions the connector has (clinic day, money day, sales, Panel claims, stock, queue, visits by state,
system health, branches), shown as the model's sentence plus a "Figures" block built from the tool result (label, exact amount, as-of time), the "definitions", and a link to the report page. A history list of earlier
questions and answers. **No writing of any kind**, no patient-level data, no files, no voice, no images, no consultation.

Not in slice 1: the consultation chatbox, medicine suggestions, note-to-fields, files, images, voice, image generation.

## 5. How it works

New domain folder `app/Domain/Agents/Chat` (inside the existing agent platform):

- **`ChatModel` interface** with one method that takes the conversation and the tool list and returns the model's reply. One
  adapter class for the chosen provider lives in `app/Domain/Agents/Chat/Providers/`; nothing else names a provider. It uses
  Laravel's HTTP client (no AI SDK package). Timeouts, a response size cap and no streaming in slice 1.
- **Tools** are the connector's `ConnectorQuery` classes through `AgentToolGateway`, exactly as the connector uses them, so a
  question gets the same allowlist, permission check, branch check, validation and `AggregatePayloadGuard`, and the answer matches
  the KPOne report page. The chatbox adds no new data source in slice 1. (The owner's "everything the Director may access"
  is read as: everything the Director may already see through those fixed questions; wider access needs a new, reviewed tool,
  not free SQL. To confirm in section 10.)
- **Every message is one run** of a registered agent "AI chatbox (AI agent)" (`ai_agent_runs`, steps for each tool read,
  as for the connector). The Director can switch that agent off on /agents to refuse every message at once.
- **Safety wrapper.** The system prompt says: answer only from tool results, quote the definitions, never guess a figure,
  say when something is unavailable, never claim to have changed anything. A prompt that contains an IC-number-, phone- or
  email-like value is refused before it is sent (best effort, like the connector). The model's reply is shown as text only
  (no HTML), cut to a length cap, and labelled "AI answer. Check the figures on the report page."
- **Limits.** Messages per person per minute and per day, a **monthly spend cap** counted from the provider's reported token use
  (the chatbox refuses with a clear message when the cap is reached), a 10-second tool timeout, 25-row and 64 KB tool result
  caps (same as the connector) and a maximum number of tool calls per message.
- **Switch.** `agents.chat_enabled` (`AGENTS_CHAT_ENABLED`), default **off**, read on every request. Off: the panel is not
  shown and the routes answer 404.

## 6. History (encrypted)

Two tables, append-only, in the agent platform's migration range: `ai_chat_threads` (organisation, user, surface
`director_overview`, title, created and last-used times) and `ai_chat_messages` (thread, role user or assistant, **encrypted**
body, tool names used, token counts, created time). PostgreSQL refuses update and delete of messages; a thread can be hidden
(archived) by its owner and is never deleted by the app. **Audit rows hold ids, counts and tool names only, never the text.**
Who sees what: a person sees their own threads; the Director and the roles the owner names as management see everyone's, through
a separate, audited "view others' history" action (each open is recorded). Retention period: section 10; a daily purge command
removes message bodies after it (like the QR intake cleanup), keeping the row.

## 7. Permissions

New, explicit, scoped names (AGENTS.md): `ai_chat.use.organisation` (Director) and `ai_chat.history.view.organisation` (Director
and the roles the owner names as management). Not held by Technical Admin or any other role by implication. Slice 2 will add
`ai_chat.consultation.use.own` for the Resident Doctor. Additive migration with `firstOrCreate` and a missing role logged and
skipped (the usual pattern); any later grant to `ca` also goes to `medical_assistant` (team rule).

## 8. Screens and the clean look (Lead UI/UX Designer's note, 24 Nov)

Classic layout, theme tokens, light and dark, shared components. English wording for staff. The Lead UI/UX Designer reads the note
as OK with these changes and will do a full look on the screenshots (a new kind of screen with an AI answer beside company money).

- **Drawer, not inline.** A right-hand drawer opened from an **"Ask KPOne"** button (small chat icon) in the page header, at every width
  (a full-width sheet at 390 px): one design, and slice 2 needs a drawer anyway. It closes with an X, Escape and a button and returns
  focus to the "Ask KPOne" button. It is **not a blocking modal**: the figures stay visible while asking. Title "Ask KPOne"; first line
  "Ask about your branches. Answers come from KPOne's reports." No "AI assistant", "Claude" or provider names on screen.
- **History** is a "History" button in the drawer header that swaps the body to the list (back arrow returns). Each item: the first
  question (one line), the date; it opens that conversation read-only with "Ask a new question" at the top.
- **Bubbles:** user messages right in a neutral filled bubble, answers left on the plain card surface; no bright colours, no avatar; while
  working, one small line naming the tool ("Reading the money day..."); no animation under reduced motion.
- **Answers show the real figures.** The model's sentence is above a small **"Figures" block** (label, amount, as-of time) built from the
  tool result by KPOne, so the numbers on screen come from KPOne and never from the model's wording; amounts are exact ("RM 1,234.50"),
  never rounded by the model. Each answer links "Open the report" to the page that holds the figures. Under every answer a small muted line
  with an outline "AI" chip (as on the Agents page): "AI answer. Check the figures on the report page."
- **Input:** a labelled multi-line field ("Ask a question about your branches"), one filled send button at 44 px, Enter sends, Shift+Enter
  new line, a visible character limit. A refused prompt says exactly why, "Please don't type identity numbers, phone numbers or emails.",
  and keeps the text in the box.
- **States:** empty (three example questions as outline chips that fill the box and do not send by themselves); loading; error ("Couldn't
  answer. Nothing was changed. Try again." with a Try again button); **monthly limit reached** (a muted info block, not an error: "The monthly
  AI limit is reached. It resets on 1 Dec.", box disabled and out of the tab order); **switched off** (a muted line, no input); a long answer
  (a closed "Show more" after about 12 lines; never a sideways-scrolling table; any table is a card list at 390 px).
- **"View other people's history"** is a separate item in the History header menu, shown only to the permitted roles, with the banner "You are
  viewing someone else's questions. Every view is recorded." The list shows the person's name (staff-visibility rule) and the date, never the
  text, until a conversation is opened.
- **Future room:** a slot in the input row for a mic and an attachment button, not drawn now and no empty space reserved.
- **Design flag from the Lead UI/UX Designer:** the owner should see the wording of what leaves the server before the build, and name the
  "management" roles, because the "view others" list depends on it.

## 9. Items that need the owner's written approval (kept out of the build until then)

1. **`AGENTS.md`** (non-negotiable boundaries) proposed wording: "The owner-authorised AI chatbox (2026-11-24, docs/agents/AI-CHATBOX-DESIGN.md)
   permits KPOne to send questions to one configured AI provider for staff features slice by slice. It never sends patient names,
   identity numbers or contact details; it is switched on only by the owner (the PDPA and lawyer review was approved, owner-confirmed,
   verbal, 25 Nov 2026); the provider key lives only in environment
   secrets; every AI feature has a kill switch, a spending cap and an audit trail without the text; and the AI never saves, orders
   or changes clinic data without a person's own action. The connector (Claude calls KPOne) is separate."
2. **`docs/BASELINE.md`**: the AGENT-PLATFORM row's "KPOne calls no AI service" and the "Not authorised" list are updated by the coordinator
   in the docs PR that records this approval.
3. **`CONTRACT.md` section 7 and a new section**: the no-AI rule is rewritten as above; the chatbox tables, permissions, switch and tools are
   documented there when slice 1 is built.
4. **`NoAiServiceGuardTest`** is changed on purpose and narrowly: provider names and endpoints stay forbidden **everywhere except
   `app/Domain/Agents/Chat/Providers/` and `config/ai_chat.php`**; AI SDK packages stay forbidden (the adapter uses the HTTP
   client); and a new check proves nothing outside those paths can call the provider and that no clinical, patient, billing or
   inventory code imports the chat classes. The test therefore keeps its meaning instead of being deleted. This is an existing-assertion
   change that needs the owner's explicit approval.

## 10. Owner's answers (24 Nov) and what is still open

Answered by the owner: **"A, RM 50, Director only, 90 days, BIL-31 page."** The provider, cap, audience and history rows below
are **superseded by section 0 (3 Dec)**. Retention, page and the open items still apply.

| Question | Answer |
|---|---|
| Option | **A**: an in-KPOne chatbox through a provider API. The provider is Anthropic. The API key is added by the owner to the server's **environment secrets** only, never in code, `.env`, a commit or chat (the team never asks for it). |
| Monthly cap | **RM 50** (counted from the provider's reported token use; the chatbox refuses with the limit message when reached). |
| Daily message limit | Proposed: **30 messages per person per day and 10 a minute** (the Director alone uses it in slice 1). To confirm with the owner. |
| Management (sees others' history) | **Director only** in slice 1. |
| Retention | **90 days** for message text, then the text is removed and the row kept. |
| Which page | The **BIL-31 Director and Finance overview page** (Billing team, Farah; **not merged yet**). The chatbox is for the **Director only**: the Finance Officer who sees that page does **not** get the chatbox (the "Ask KPOne" button is shown only to a holder of `ai_chat.use.organisation`). |
| Scope of questions | The existing fixed connector questions only; wider sources later as reviewed tools. |
| Data | PDPA review approved (owner-confirmed, verbal, 25 Nov 2026); the owner decides when and where to turn it on. |

**Still open:** (a) the owner's written approval of section 9 (the `AGENTS.md` wording, the BASELINE and contract updates, the
`NoAiServiceGuardTest` change); (b) the daily limit above; (c) the date BIL-31 merges. The build waits for (a) and the owner's ship-it.

**Coordination with the Billing team:** slice 1 adds one button and one drawer to the BIL-31 page and changes none of its
figures, queries or permissions. The Agent platform team agrees the placement with the Billing Lead (Farah) before building, and
builds against BIL-31's merged page (or a stub page if it merges later). The drawer is its own component, so the Billing team's
page only mounts it for the permitted viewer.

## 11. Tests (for the build)

Permission and role matrix (Director only; others and Technical Admin refused; refused again after the role is removed); kill switch
gives 404; spend cap and rate limits refuse; a prompt with an IC-, phone- or email-like value is refused before it reaches the model;
answers reconcile with the report page through the same tool (a fake `ChatModel` that calls a tool and replies); the model's reply
is escaped and length-capped; history is encrypted at rest, append-only (update and delete refused), own-only for non-management,
"view others" audited; audit rows hold no text; the guard test's new allowlist; no tool class touches a write method; and the
existing connector tests stay green.

## 12. Slices after this one (for planning only)

2. Consultation chatbox (Resident Doctor, `.own` permission): clinical text without name or IC, note to fields and medicine suggestions as
   proposals the doctor edits and confirms, using the existing Treatment Plan permissions, so the AI never writes anything itself.
3. Files and images (private disk, sniffed, size-limited, re-encoded like the HR files). 4. Voice (browser speech first). 5. Image generation,
with patient-image rules. Each has its own design note, Daniel's look and the owner's ship-it.
