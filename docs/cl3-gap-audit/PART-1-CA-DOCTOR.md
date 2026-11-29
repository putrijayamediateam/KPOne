# CL3 gap audit, part 1: CA, CA Supervisor and doctor flow

Author: Daniel (Lead UI/UX Designer), 29 Nov 2026. Committed by the coordinator.

Compared: demo artifact KUkn7hc8xW9k2REtRUCFbG (project/ pages) against main at 5e688c79d (#1390 merge).

Method and limit: real pages rendered locally at 1440 light as the demo CA, CA Supervisor and Resident Doctor accounts; demo pages read as text. The local database has no visits, queue, stock or bills, so data-only sections were checked in source (found or not found by name in resources/js; wording may differ). Column "How": seen = rendered, source = source search, not compared. Demo marks such as "Proposal: needs owner approval" are repeated; a proposal is not a gap to build.

## My day
| Demo → real | Still different or missing | How |
|---|---|---|
| HomeCA → My day (CA) | "For you" feed (SOP to read again, HR memo, credential renewal, staff claim waiting); real has only Credentials due + 4 tiles | seen + source |
| | Starter routine: demo has 6 items (opening checks, float, fridge AM/PM, shelf expiry, closing cash count); real starts empty | seen |
| | "Live, refreshes every 10 seconds"; real has "As of" + manual Refresh | seen |
| | Leave balance + Apply + leave dates line; real tile "Not set up yet" | seen |
| | Hero shortcuts: demo Registration board / Queue board / My attendance; real chips Front desk / Pharmacy / Billing + Shortcuts list | seen |
| | Right now, Waiting longest first, Your next things exist (NextThings.vue) but hide without data | source |
| HomeSup → My day (CA Supervisor) | "Approvals on your desk": per-item rows (medicine return, stock write-off, refund) with Check/Review; real has "Waiting for me" counts per area + link to Approvals | source |
| | "Cheras today" tiles: patients today (vs last Monday), average wait (vs target), waiting for my approval, yesterday's cash closing; only a waiting-for-approval count found | source |
| | "Branch watch": low stock, staff on shift, not ready to call; not found | source |
| | "Branch money and targets": cash differences this month, items below reorder, batches expiring in 60 days; not found on My day (stock watch exists on the Pharmacy space) | source |
| HomeDoctor → My day (doctor) | "Waiting for me, longest first" with triage zone on each row; NextThings shows no zone | source |
| | "My room today" in the hero; not there (room choice is on Queue) | seen |
| | "For you" feed and "My clinician credentials: MMC verified"; real shows Credentials due only | seen + source |
| | "My sales this month / % of target" exists | source |
| Me → Me | not compared | not compared |

## Registration and queue
| Demo → real | Still different or missing | How |
|---|---|---|
| Registration → Registration board | "Today by branch" all-branch table; not found. The CA view (tabs, search, filters, status tabs, side panel, QR Intake, Patients) is present | seen + source |
| | "Follow-up" list: demo marks it Proposal | demo mark |
| QueueBoard → Queue board | "ROOMS TODAY" panel: now PR #1417; "Visits today" + "Waiting-room TV" header links: now PR #1420 | now in review |
| | Demo puts Call next in the right column; real has it as a card above the list | seen |
| MyQueue → Queue (doctor) | Tiles and doctor chips done (#1344, #1378); demo "Patient journey map" not planned | status page |

## Consultation (source only)
Found in real: family waiting card, history tab ("Previous consultations"), treatment progress and rooms, Hold, Complete consultation, MC, referral, attendance. Past visits card: now PR #1418. Not found by name: dose check by age/weight, diagnosis templates row, "Show the patient" picture, "Transfer to treatment room" route, "My queue" mini card. BP trend and Package prompt are marked Proposal in the demo. Patient flow reports these as not built (demo proposals).

## Dispensary
| Demo → real | Still different or missing | How |
|---|---|---|
| PharmacyCase → case (#1403) | Owner kept current wording (title, Summary, Patient card, Complete dispensing). Still different: "Called to the dispensary 10:41 · on the TV as A-010" line and "Panggil semula" button; not found | source |
| | "Print labels (n)" is in the actions card in the demo; real has it in the header | seen |
| PharmacyCompleted → Completed (#1408) | "What the check does" card, "Labels" card with link to label preview, Panel name in header, quantity stepper on return form; not seen or not found | source |
| | "Follow-up": Proposal | demo mark |
| DoctorChecks → Doctor's check (#1407) | Demo has stats strip, Mine/All doctors switch, two side cards (How it works, Also shown); real is a plain table | seen |
| | In my data /dispensary/doctor-checks returned 403 for CA and Resident Doctor, 200 for CA Supervisor; may be by design (setting off by default), Dispensary to confirm | seen |
| ReturnsToCheck → Returns to check (#1409) | Demo shows an in-page check panel; the demo says real KPOne opens the case instead. By design | demo note |
| Pharmacy → list (#1406) | Demo list is script-generated; no static structure | not compared |

## Billing
| Demo → real | Still different or missing | How |
|---|---|---|
| PatientBilling → Visit billing | "Pay with" card and Family bill page exist; "Family bill available" is a Proposal in the demo; "Waiting to pay" and "Pay later to collect" lists not compared | source |
| ManagePayments → Manage payments (#1375) | "Rules on this page" card (receipt reversed never deleted; refund rules) not checked | not compared |
| Billing (demo hub) | script-generated; not matched to a real page | not compared |

Open items: rows marked "source" need data-filled shots from a team with a seeded database. Me, Consultation with data, the Billing hub/lists and Triage go in part 2.
