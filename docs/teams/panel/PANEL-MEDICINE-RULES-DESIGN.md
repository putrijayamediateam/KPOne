# Panel medicine rules (PNL-MED): design note

Status: **approved by the owner on 15 Dec 2026, with the five recommended answers in section 8.** Nothing is built by
this note. Slices are built one PR at a time
by the Panel team (Syafiq, Lead; Priya, Reviewer), each with the owner's ship-it.

## 0. Why, and where it comes from

The owner shared the "Medicine Reference Hub" on 15 Dec 2026, a stand-alone page built from the November 2026
medicine lists of three Panels: PMCare Mediline, MiCare eClaims and AIA Medi-Connect. The owner asked which of its
functions KPJaya could take so the Panel team's work is easier. KPJaya already has a price per Panel (Panel price books,
proposed by the Panel Officer and approved by Finance) and the claims flow, but **no per-medicine Panel rules**. Today
the clinic learns that a medicine was not covered, or was over a Panel's limit, only when the claim comes back
rejected or partly paid.

What each Panel's list holds (from the hub's sheets):

| Panel | Rules per medicine |
|---|---|
| PMCare | Panel code (Kod MCD), maximum cost per unit, quantity limits for an ordinary or VIP member, each with chronic and non-chronic diagnosis; a separate supplement list |
| MiCare | Panel ID, HMO price per unit, HMO maximum quantity, the FFS list, the "View Drugs" list |
| AIA | Medicine code, price limit per unit, which medicines are allowed for each diagnosis, maximum quantity per diagnosis, maximum amount per claim |

**The hub's data is not complete:** each sheet loaded at most 997 rows where the source states more (PMCare's limits
sheet states 3,618). KPJaya must import the Panels' own files, never the hub's copy.

**Authorisation:** Panel Claims and Panel price books are delivered (BASELINE section 1, PC-01 and the Panel team rows).
This note adds rules beside them; the owner's approval on 15 Dec 2026 authorises them as described here.

## 1. What the Panel team gets

1. **Panel medicine lists** (Panel menu): one list per Panel per month. The Panel Officer uploads the Panel's monthly
   file; KPJaya shows **what changed** against the list in force (added, changed, removed; each changed field before
   and after); the Panel Officer sends it for approval; a Finance Officer or the Director approves it, and it applies
   from the date they choose. The old list stays as history. Non-medicine lines (delivery charges, tests, procedures) are set
   aside and shown in their own short list, as the hub does.
2. **Matching to our medicines:** each Panel line is matched once to one of our catalogue medicines and the match is
   remembered for later months (the same idea as STK-65a's supplier invoice name). KPJaya suggests matches by name and
   strength; a person confirms. Unmatched lines stay in a "To match" tab and simply give no warning.
3. **Lookup:** search one medicine and see each Panel's code, price limit, quantity limits and claim limit side by side
   (the hub's library and comparison).
4. **The Panel's own code** beside each medicine line on the claim page, so typing into the Panel portal is faster.

   As built in PNL-MED-4: `PanelMedicineCodes` reads the code at page load. A claim line keeps our charge code, which
   names our catalogue medicine; the PNL-MED-2 match gives the Panel line, and the Panel's list in force on the visit
   date gives its code. When several matched lines carry different codes, all are shown, separated by " / ". A line with
   no match, or a visit date before any approved list, shows no code. Nothing is stored on the claim, and the claim pack
   is unchanged.

## 2. Warnings for a Panel visit (never a block)

One domain service checks a Panel visit's medicines against that Panel's list in force on the visit date. Same rule as
the owner's decision of 20 Nov 2026 (item 16, Panel limit per visit): **it warns and never blocks.**

| Check | Example warning |
|---|---|
| Not on the Panel's list | "PMCare: Legalon 140mg is not on PMCare's list." |
| On the supplement list (PMCare) | "PMCare: Legalon 140mg is a supplement for PMCare." |
| Over the quantity limit | "PMCare: Paracetamol 500mg, 30 given, limit 20." |
| Our price over the Panel's price limit | "AIA: price RM 2.50 a unit, AIA pays up to RM 2.23." |
| Not allowed for the diagnosis (AIA) | "AIA: Acticoat Flex 3 is not listed for Acute bronchitis." |
| Over the amount per claim (AIA) | "AIA: this line is RM 70.00, AIA pays up to RM 55.00 a claim." |

Where it shows:
- **The doctor's treatment plan:** under the medicine row, before saving (beside the PKG-4b package warning).
- **The CA's Dispensary page:** live as the quantity is typed.
- **Billing:** on the draft bill, before Confirm bill.

The warning names the Panel and the rule only. It stores nothing on the visit; the claim flow is unchanged.

As built in PNL-MED-3: one service, `PanelMedicineWarnings`, checks the medicines against the Panel's approved list in
force on the visit's registration date (branch time), through the PNL-MED-2 matches. A medicine with no matched line on
that list reads as "not on the list". Lines tied to diagnoses (AIA) apply only when the visit has a matching diagnosis
(code or name). The quantity limit is the smallest ordinary, non-chronic or maximum quantity; the price and per-claim
limits compare our Panel price, the same choice billing makes. Following PNL-26b, the doctor never sees an item price,
so on the treatment plan the price and per-claim warnings name the rule without amounts; Dispensary shows amounts to
those who may see bill lines, and the draft bill always does. The doctor's plan and Dispensary check as quantities are
typed (POST endpoints, nothing saved, no audit row); the draft bill carries the warnings in its page data.

## 3. Data (Panel team migrations)

As built in PNL-MED-1 (migration `2026_12_15_300100`):
- `panel_medicine_lists`: Panel, month, status (draft, waiting, approved, rejected, discarded), effective from, who
  started, sent and decided it, a rejection reason (encrypted), an idempotency key and `lock_version`. One open list
  (draft or waiting) per Panel; one approved list per Panel and start date. A later list applies from a later date
  than the one in force; nothing is edited after approval.
- `panel_medicine_list_sheets`: one row per uploaded sheet with its file name, checksum, line count and who uploaded it.
  Uploading a sheet again replaces it while the list is a draft. A sheet not uploaded is not carried forward: the
  "what changed" view shows its lines as removed and warns before sending.
- `panel_medicine_rules`: one row per Panel line: the Panel code, name, generic name, strength, unit, diagnosis and
  diagnosis code (AIA's by-diagnosis sheets keep the diagnosis on the line, so no separate diagnoses table), price
  limit per unit (sen), maximum quantity, the four PMCare quantity limits, amount limit per claim (sen), a supplement
  flag, and the other columns as read-only JSON for display.
- As built in PNL-MED-2: `panel_medicine_matches`, one row per Panel and line key, kept across months. The key is the
  Panel's own code, or the line's name and strength in lower case when the sheet has no code (AIA by diagnosis). A row
  is either `medicine` (with our catalogue medicine) or `not_medicine` (dressings, devices: owner, 15 Dec 2026, "Keep,
  mark in slice 2"); a PostgreSQL check keeps the two consistent. A match may be changed (lock_version, audited with ids
  and the previous choice, never names) but never deleted. Saving the same choice again changes nothing, which is the
  retry guard. Suggestions are up to three active catalogue medicines whose name holds the first word of the line's
  generic or product name, the same strength first; a person always confirms. The Match page (from a list's page) has
  To match, Matched and Not medicines tabs; the lookup (`/panel-medicines`, a Panel claims tab) shows, for our
  medicines matching the words typed, each Panel's lines and limits from its list in force today, then Panel lines
  with those words that nobody has matched yet.
  Design (owner pick C for both, 16 Dec 2026, chosen on the real pages): the Match page has two panes (the Panel's
  lines on the left, the open line's suggestions, search and Not a medicine on the right; the next line opens after a
  save) with the dark progress island; the lookup is one table per medicine (Panel, Panel's line, price limit,
  ordinary quantity, per-claim limit) under a blue summary band, with a row for each Panel with no matched line.

Every save: permission and branch checks, `DB::transaction`, row locks, `lock_version`, an idempotency key on upload and
approve, and an audit record without file contents. PostgreSQL guards keep approved lists append-only.

## 4. Permissions (no new permission proposed)

Reuse the Panel price permissions, because a Panel's medicine list is the same kind of record:
- `panel.prices.propose.organisation` (Panel Officer): upload a list, match medicines, send for approval.
- `panel.prices.approve.organisation` (Finance Officer, Director): approve or reject a list, never one they uploaded.
- `panel.work.view.branch`: the lookup page.
- Doctors, CAs and Billing see only the warnings on their own pages, under the permissions they already hold.

## 5. File format

KPJaya has no Excel reader today (no PhpSpreadsheet or OpenSpout). **Slice 1 reads CSV** with English column headings
(owner, 15 Dec 2026: "make it all english"): each of the nine sheet types has a downloadable template, and a file whose
headings do not match the chosen sheet is refused with the reason. The clinic's own compiled workbooks are the first
source; the Panels' portal formats come later. The Panel Officer saves each
sheet of the Panel's file as CSV, as for the PNL-7 statement helper and the IMP imports, and picks the Panel and the sheet type. A later slice may add an Excel reader; that is a new dependency and needs the owner's approval.

## 6. Medicine sales (later)

Once the rules are in, the Medicine sales page can show, per medicine, sales split Self-pay and Panel, and flag medicines
whose **cost is above a Panel's price limit** (the clinic loses money on each Panel claim). This waits until the
inventory session's Cost and margin and Self pay vs panel work has merged, to avoid working on the same pages.

As built in PNL-MED-5: each medicine on Medicine sales carries its Self-pay and Panel sales and its cost a unit (only
when its cost is complete and every unit dispensed is one stock unit). `PanelMedicineLimits` reads each Panel's
approved list in force at the end of the chosen month (today for the current month) through the PNL-MED-2 matches,
taking the lowest limit when several matched lines carry one. A medicine whose cost a unit is above a Panel's limit is
listed under "Cost above a Panel's limit", largest gap first, up to 25. The Panel's limit is compared with our cost a
stock unit, so a Panel line priced per pack or bottle would need its unit checked. Read only; no new permission.

## 7. Slices (each its own branch and PR)

| Slice | What | Risk |
|---|---|---|
| PNL-MED-1 | Lists and rules tables, CSV upload for PMCare, MiCare and AIA, the "what changed" view, approve | 🔴 Red (migrations) |
| PNL-MED-2 | Matching to our medicines, the "To match" tab, the lookup page | 🔴 Red (migration) |
| PNL-MED-3 | Warnings on the treatment plan, Dispensary and the draft bill | 🔴 Red (new page data) |
| PNL-MED-4 | The Panel's code on the claim page | 🟡 Amber |
| PNL-MED-5 | Medicine sales: Panel split and cost above the Panel's limit | 🟡 Amber, after the inventory work |

## 8. Settled by the owner (15 Dec 2026: "Approve as recommended")

Each recommendation below is the owner's decision.

1. **Member type.** PMCare limits differ for ordinary and VIP members, and for chronic or non-chronic diagnoses. KPJaya
   does not record either today. Recommended: use the ordinary, non-chronic limit (the strictest) until the clinic asks
   for a member type on the visit.
2. **Who approves a list.** Recommended: the existing Panel price approvers (Finance Officer, Director), no new permission.
3. **CSV first.** Recommended: CSV in slice 1, an Excel reader only if saving CSVs is too slow for the Panel team.
4. **Which Panels first.** Recommended: PMCare, MiCare and AIA, the three in the hub.
5. **Warnings for the doctor.** Recommended: yes, on the treatment plan, because the doctor can change the medicine
   before the patient leaves.
