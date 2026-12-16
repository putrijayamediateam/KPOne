# Packages and package suggestions for doctors (PKG): design note

Status: **approved by the owner on 14 Dec 2026** (after seeing the design drawn on the real Catalogue, Consultation and
Billing pages). Slices are built one PR at a time; nothing is built by this note.

## 0. Owner decisions (14 Dec 2026)

From the 4 to 10 Dec meeting summaries (Consultation: "above the treatment section, show soft suggestions of up to 5
packages based on age, BMI and condition") and the owner's answers on 14 Dec 2026:

| Question | Owner's answer |
|---|---|
| Who sees suggestions | The doctor only, never the patient. |
| What a package is | A named bundle of existing catalogue items (clinical services, and medicines too: "ni perlu set jugak dalam med/service inventory"). |
| Price | **One package price**, different from (lower than) the items bought one by one: "shud be in one package price, also shud be diff price sbb dia mcm bulk package". |
| How suggestions are chosen | Rules the clinic sets first; Iris reading the clinical notes in a later slice. |
| Who sets up packages | Director and Administrator. |

**Authorisation:** BASELINE section 4 lists "package billing" outside the approved scope. The owner's answer above
authorises packages with one package price, as described in this note, once this note is approved. The approval is
recorded in BASELINE in the PR that approves this note.

## 1. What the doctor sees (Consultation page)

- A quiet "Suggested packages" strip above the treatment section, at most 5 cards: package name, what is inside
  (for example "FBC · Lipid profile · HbA1c"), the package price and the saving against the items' own prices, and
  why it is suggested ("Age 45 · BMI 31 · Diagnosis: Type 2 diabetes").
- **Add package** puts the package into the treatment plan, with the usual confirmation. **Not now** hides that card for
  this visit only. Nothing is shown to the patient.
- The strip shows nothing when no package matches; it never blocks the consultation.

## 2. What a package is (Catalogue)

- A package has a code, a name, a short note for the doctor, active/archived, and its **contents**: catalogue clinical
  services and medicines, each with a quantity.
- Its **price** is published like every other catalogue price (per branch, Self-pay only; owner, 14 Dec 2026), with the same propose, check
  and publish steps and audit. A package with no published price at a branch is never suggested there.
- Its **rules** (all optional, all must match): age range, sex, BMI range, and a list of diagnoses (from the existing
  diagnosis presets). A package with no rules is never suggested automatically; the doctor can still search for it.
- Director and Administrator manage packages under one new permission (proposed:
  `catalogue.packages.manage.organisation`), for the owner's approval.

## 3. Billing, dispensing and stock

- Adding a package creates the normal treatment-plan orders for its contents, marked as belonging to that package.
  Dispensing, the treatment room and **stock work exactly as today**: every medicine still leaves stock line by line,
  with its batch and expiry.
- The bill shows **one line for the package at the package price**, with its contents listed under it at RM 0.00, so
  the patient sees what they got. Totals, payments, receipts and the daily close use the existing ledger.
- **All or nothing:** if the doctor or CA removes or changes an item of a package, the package price no longer
  applies; the items go back to their own prices, and the screen says so before it happens.

## 4. Matching rules (slice PKG-3) and Iris (PKG-5)

- PKG-3 matches on the patient's age and sex, the BMI from this visit's vitals, and the diagnoses ticked on this visit.
  Same inputs give the same answer; no AI. Up to 5 suggestions, most rules matched first.
- PKG-5 (later, only when Iris is switched on): Iris may also read this visit's clinical notes and propose packages from
  the active list, within the Iris rules (no patient identity sent, the doctor decides, nothing saved by the AI).

## 5. Slices (each its own branch and PR, each 🔴 Red)

| Slice | What | Needs from the owner |
|---|---|---|
| PKG-1 | Package catalogue: packages, contents, rules; the Packages page for Director and Administrator; new permission | The permission and the page design |
| PKG-2 | Package price: publish per branch like other prices | Price workflow confirmation |
| PKG-3 | Suggestions on the Consultation page (rules only) | The strip design |
| PKG-4 | Add package to the treatment plan; one package line on the bill; all-or-nothing rule | Money and billing check |
| PKG-5 | Iris reads the notes (only when Iris is on) | Built 16 Dec 2026 (owner's overnight go-ahead): the same Iris call as the consultation helper lists the names of the packages orderable at this Self-pay visit (at most 30); Iris may pick two; a pick counts only when it names one exactly, and joins the package strip with the reason "Suggested by Iris from the note". No new permission, migration or stored text; the audit adds a package count. |

## 6. Settled by the owner (14 Dec 2026)

1. **Panel:** packages are Self-pay only at first; Panel visits keep item-by-item billing.
2. **Discounts:** no discount on top of a package price.
3. **Changing an item:** all or nothing; removing or changing an item drops the package price, after a warning.
4. **Infographic / poster** from the meeting: left out (doctor only, not shown to patients).

Still open: whether Sales shows package sales as their own line (recommended later).
