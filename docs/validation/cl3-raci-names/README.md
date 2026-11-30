# RACI names: sidebar shots (PR #1568)

Real `WorkspaceRail.vue` mounted with the real `ShellMenu` output for a Director (one active branch), light mode.

- `sidebar-1440-*.png`: rail with the panel open for Front desk, Dispensing, Revenue & Collection, Procurement & Inventory, Human Capital, Business Analysis and Settings.
- `sidebar-390-*.png`: drawer at 390 px: area list, then Revenue & Collection, Procurement & Inventory, Business Analysis and Human Capital opened.

## Labels that got longer
| old | new | 1440 panel header | 390 drawer |
|---|---|---|---|
| Billing | Revenue & Collection | wraps to two lines, no clipping | one line |
| Inventory | Procurement & Inventory | wraps to two lines, no clipping | one line |
| Reports | Business Analysis | wraps to two lines, no clipping | one line |
| HR | Human Capital | one line | one line |
| Registration (link) | Patient Registration | one line | one line |
| Panel Claims (link) | Claim Management | one line | one line |
| Access Control (link) | User Access Management | one line | one line |
| Clinic compliance (link) | Compliance & Quality | one line | one line |

No label is cut off and there is no sideways scroll at 390. Tabs: no tab label was renamed.

## Things to look at
- In the Business Analysis panel the same words appear three times (area title, section title, and the Insights link). The Sales targets section in Settings is also headed "Business Analysis". Faithful to the instruction, but it reads repetitive.
- The Procurement & Inventory panel has a link also named "Procurement & Inventory".

## Update (Daniel's sub-link names, same day)
Re-shot: billing, inventory, reports, settings at 1440 (pointer moved off the rail so the tooltip no longer covers a link) and Business Analysis / Procurement & Inventory at 390.
- Business Analysis panel: the section heading is now "Reports" and the last link "Insights".
- Procurement & Inventory panel: the last link is now "Inventory".
- Settings: the section that held Sales targets is now "Sales targets".
