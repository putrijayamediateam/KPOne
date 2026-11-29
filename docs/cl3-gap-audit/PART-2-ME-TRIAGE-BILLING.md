# CL3 gap audit, part 2: Me, Triage, Billing

Author: Daniel (Lead UI/UX Designer), 29 Nov 2026. Committed by the coordinator. Same method and limit as part 1 (main at 5e688c79d, local database with no visits or bills; "source" = searched in resources/js by name, wording may differ).

## Me
| Demo → real | Still different or missing | How |
|---|---|---|
| Me.dc.html → /spaces/me | Two different pages. The demo "Me" is a role overview ("Today"): greeting with role and branch, sales target ring, "Branch money and targets" card with a Reports link, role list cards, waiting rows per branch and group with their age. The real Me is the personal clock-in page: Clock in ring, This week strip, four tiles, clock-in photo link, Quick questions, Recent activity | seen |
| | The demo's overview content is the role-home gap of part 1; treat as one item | seen |
| | "Branch money and targets" with Reports link: not found | source |
| | "All branches (HQ view)": demo marks Proposal. Not a gap | demo mark |
| | "Status guide" and "Search or ask ⌘K" in the demo header: not found; real Me has Quick questions and the shell has its own search | source |

Coordinator note: owner approved building the role-overview cards into the real My day (Kavitha); the real Me stays.

## Triage
| Demo → real | Still different or missing | How |
|---|---|---|
| Triage.dc.html → Triage form (#1320, #1324) | Script-generated demo page; not compared | not compared |
| TriageGuideline.dc.html → Triage guideline (#1323) | "Changes from version 1 ..." line above the draft: not found | source |
| | "Open triage" link in the header: not found | source |
| | Two-person rule explanatory sentence: not found (Entered by / Approved by exist in the version list) | source |
| | "Discard draft" button: not found on the guideline page | source |
| | "Being built" tag: demo only | demo mark |

## Billing and finance
| Demo → real | Still different or missing | How |
|---|---|---|
| Billing.dc.html (hub) | Script-generated; not matched to one page | not compared |
| FinanceTasks.dc.html | Demo marks "Proposal · demo figures". Not a gap | demo mark |
| HomeFin.dc.html → My day (Finance) | Part of the role-home gap | not compared |
| PatientBilling → Visit billing | "Waiting to pay" and "Pay later to collect" lists not compared | not compared |
| ManagePayments → Manage payments | "Rules on this page" card not checked | not compared |

## Where this leaves the CA and doctor flow
1. The biggest gap is the role home (CA Supervisor, doctor, Finance). Everything else in the CA and doctor flow is merged and matching, in review (#1416 to #1420), or a demo proposal.
2. Rows marked "source" or "not compared" need data-filled shots from a team with a seeded database.
