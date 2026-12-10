# Iris slice 2: the consultation helper (design note)

Status: **approved by the owner as written on 8 Dec 2026 ("Approve as written"), built, not merged, not for real patients**
(see section 7). Written 8 Dec 2026 after the owner asked, during the page 20 (Consultation) review, to
"build the AI part". `AGENTS.md` lets Iris grow slice by slice, and each slice needs its approved design note, the
Lead UI/UX Designer's look and the owner's ship-it. This note is that design note for slice 2 of
[AI-CHATBOX-DESIGN.md](AI-CHATBOX-DESIGN.md) section 12: "clinical text without name or IC, note to fields and
medicine suggestions as proposals the doctor edits and confirms ... so the AI never writes anything itself."

## 1. What the doctor sees

On the consultation page, in the **Note and diagnoses** tab, beside "Save clinical record":

1. **"Ask Iris"** (a soft blue pill with the Iris mark). It is shown only when Iris is switched on for this server and the
   viewer is the consultation's own doctor.
2. Pressing it sends the note (see section 3 for what leaves KPOne) and shows "Iris is reading the note…". Nothing on
   the page changes while it works, and the doctor can keep typing.
3. A **Suggestions** card opens under the note, marked "Suggestions from Iris. Check each one; nothing is saved until you
   save." It holds up to three groups:
   - **Diagnoses**: up to 3, each with "Add". "Add" fills a new diagnosis card in the form, as "Choose preset" does today.
     The doctor still sets Primary and presses Save.
   - **Medicines**: up to 5, **only items found in KPOne's catalogue**. Iris names a medicine; KPOne looks it up with
     the existing medicine search, and a name with no catalogue match is not shown. "Add" puts it in the treatment plan
     draft with the catalogue's own default dosing (the existing prefill and its "Check the quantity, dosage and
     directions" note). Iris never chooses a dose. A medicine matching a recorded allergen is shown struck through, with
     "Allergy recorded: <allergen>", and has no Add button. The existing rule that a current allergy review is needed
     before new medicines are added stays as it is.
   - **Missing from the note** (optional): short prompts such as "No temperature in the note", only from the fields
     KPOne already has.
4. "Dismiss" closes the card. Suggestions are not kept: a reload or a new "Ask Iris" replaces them.

Iris never saves, orders or changes anything. Every change goes through the doctor's own existing action (Save clinical
record, Save treatment plan), with its existing permission, branch check, lock version and audit.

## 2. Who may use it

- Recommended: **no new permission.** Allowed when the person holds `ai_chat.use.own` (already granted to staff by the
  3 Dec Iris decision) **and** is the consultation's attending doctor with `encounters.view.own`. The Director's
  read-only consultation view does not get the button.
- If the owner prefers a separate switch for clinical use, the alternative is a new `ai_chat.consultation.own` for
  `resident_doctor` only. That is a new permission and needs the owner's approval.

## 3. What leaves KPOne, and what never does

Sent to the configured model (the local `gpt-oss:20b` on the owner's MacBook over the private Tailscale link, the same
path as Iris):

- the clinical note text, **after masking** (below);
- the patient's age band (child, adult or older adult) and sex, never the date of birth;
- the vitals as numbers, and the names of recorded allergens;
- no visit number, patient number, branch, staff name, Panel or price.

Masking, on the server, before anything is sent:

1. Every word of the patient's saved name, and of the attending doctor's name, is replaced with `[name]`.
2. The `PersonalText` patterns (IC, passport, phone, email, long digit runs) are replaced with `[number]` or `[email]`.
3. If anything still looks personal after masking, the request is **refused** with "Remove names and numbers from the note,
   then ask again." Nothing is sent.

Kept: an audit record with who, when, the consultation's internal id, the outcome (ok, refused, unavailable), the counts
of suggestions shown and added, and the time taken. **No note text, prompt or answer is stored**, in the audit or anywhere
else.

## 4. Limits, switch and failure

- It uses Iris's own switch (owner-only, per server), kill switch and limits (30 a day and 10 a minute per person, shared
  with the chatbox).
- When the MacBook is off or the link is down: "Iris is not available right now. Nothing was changed." The consultation
  page works as before.
- A 20-second timeout. The answer must be valid JSON in a fixed shape; anything else is dropped with "Iris could not read
  this note. Nothing was changed."

## 5. How it is built (for the reviewers)

- `app/Domain/Agents/Consultation/ConsultationHelper.php`: loads the encounter with the existing authority checks
  (attending doctor, branch, encounter in progress), masks, calls `ChatModel::complete()` with no tools and a fixed
  system prompt, validates the JSON, matches medicines through the existing catalogue search, marks allergen matches, and
  writes the audit row. Reads only, no writes to clinical tables.
- One POST route `visits/{visit}/encounter/iris-suggestions`, throttled, with an idempotency key so a double click
  sends once.
- `NoAiServiceGuardTest`: the new service file is added to its allowlist (needs the owner's approval, as in 0.9).
- Frontend: an `IrisSuggestions` card in `Clinical/Show.vue`; "Add" calls the existing `appendPresetDiagnosis` and the
  treatment plan's existing `addMedicine`.
- Tests: masking (names, IC, phone, email; refusal when something personal remains), no text in the audit, only catalogue
  medicines shown, allergen matches have no Add button, non-attending doctor and Director refused, switch off means no
  button, malformed model output is dropped, and nothing in the clinical tables changes (row counts and lock versions
  identical before and after).

## 6. Before it is built: decisions for the owner

1. **Approve this note** (scope as in section 1: diagnoses, catalogue medicines, missing-field prompts).
2. **Clinical note text may go to the local model after masking.** The verbal PDPA and legal review (REL-AG) covered the
   agent platform; clinical text is health data, so please confirm in writing that it may go to the MacBook model, on
   synthetic data until the written approval for real patients that REL-AG already requires.
3. **Permission**: reuse `ai_chat.use.own` plus attending doctor (recommended), or a new `ai_chat.consultation.own`.
4. **`NoAiServiceGuardTest` allowlist** change for the new service file.
5. **A doctor's review** (for example the doctor who signs the triage guideline) of the fixed prompt and of the
   "Suggestions from Iris" wording, before real patients.
6. **A small quality test first**: 10 fictional notes run through `gpt-oss:20b`, scored for right diagnoses, no invented
   medicines and no dose advice, in `docs/agents/local-ai-test/` like slice 0. Pass rule proposed: 8 of 10 useful, 0
   unsafe.

Not in this slice: dictation or voice (slice 4), photos (slice 3), writing the clinical note for the doctor, dose
calculation, prescriptions, and anything a patient reads.

## 7. Build record (8 Dec 2026)

The owner approved this note as written, which settles decisions 1, 3 (reuse `ai_chat.use.own`) and 4 (allowlist). Built:

- `app/Domain/Agents/Consultation/ConsultationHelper.php`, `ConsultationIrisController`, `AskIrisConsultationRequest` and the
  route `encounters.iris-suggestions` (`encounters.view.own` + `ai_chat.use.own`, throttle 10 a minute, a required request
  key held by a 60-second lock so a double click sends once).
- The authority check is the existing `CurrentClinicalCareService::lock()` (attending resident doctor, assigned today,
  consultation in progress), inside a short transaction that ends before the model is asked, so the doctor can keep saving.
- The note sent is the doctor's current draft, masked as in section 3; the visit and patient numbers are masked too.
- Medicines are matched against the active catalogue by display name or generic name; allergy flags use the Dispensary's
  own `DispensaryAllergyMatcher` (names, generic name, drug groups, other names), not a new rule.
- "Missing from the note" comes only from the fixed list in the prompt, worded by KPOne, and drops a reading already saved
  in the vitals boxes.
- The model call uses `ai_chat.consultation_timeout_seconds` (20) in place of the chatbox timeout.
- The page gets `encounter.canAskIris` (a hint; the server checks again). `NoAiServiceGuardTest` allows the chat classes
  in `app/Domain/Agents/Consultation/` and the new controller only; clinical code itself still never imports them.
- Not built: the count of suggestions **added** in the audit row (it would need a second request); the audit holds the
  counts shown, the outcome, tokens and time.

Tests: `tests/Feature/Agents/IrisConsultationTest.php` (masking, no text in the audit, catalogue only, allergy flag, refusals,
switch off, unreachable and malformed answers, clinical tables unchanged) and `tests/Frontend/iris-consultation-helper.test.mjs`.
Tried in the browser against a task-owned stand-in model; the real `gpt-oss:20b` was not called.

Still open before any real patient: decision 2 (written PDPA confirmation for clinical text), decision 5 (a doctor's review
of the prompt and wording), decision 6 (the 10-note quality test on `gpt-oss:20b`), and the Lead UI/UX Designer's look.
