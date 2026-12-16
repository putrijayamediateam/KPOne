# KPOne design standard

The one-page standard for building or changing a KPOne screen. It was derived on 15 Dec 2026 from the most-used pattern
in the code that is not broken (see `docs/design/UI-CONSISTENCY-AUDIT-2026-12-15.md`, section 3), not from taste.

**Precedence.** The owner's own words in a session win. Then `docs/design/PAGE-REVIEW-PLAYBOOK.md` (the owner's design
decisions). Then this file. Then `docs/design/CLEAN-LOOK-SPEC.md` and `docs/design/GUIDE.md` (older background). Table
layout follows `docs/design/TABLE-RULE.md`. Changing a shared component (`components/ui/*`, `PageHeader`, `app.css`)
follows the playbook, section 8.

**Marks.** ✅ exists today, use it. 🔜 target agreed in the audit but **not built yet**: do not invent your own version;
use the nearest existing piece and note the gap in your PR.

**Out of scope** (owner-approved looks, do not restyle): the waiting-room TV, the public website profile, and the invoice,
receipt, drug-label, MC, referral and attendance print layouts.

Paths are relative to `resources/js/` unless shown otherwise.

## 1. Tokens

Defined in `resources/css/app.css` (`:root` and `.dark`); contrast is pinned by `tests/Frontend/clean-look-tokens.test.mjs`.
Use the Tailwind name (`bg-primary`, `text-muted-foreground`), never the hex.

| Token | Light | Dark | Use |
|---|---|---|---|
| `primary` / `primary-foreground` | `#006ae0` / `#fff` | `#4d94ff` / `#0b0b0d` | Main button, selected state, count badge, blue fills and text |
| `accent-blue` | `#007aff` | `#4d94ff` | Graphics only (icons, indicators); never body text |
| `ring` | `#007aff` | `#6ba6ff` | Focus ring |
| `link` | `#006ae0` | `#6ba6ff` | Text links (instead of `text-[#0062cc]`) |
| `foreground` | `#1d1d1f` | `#f5f5f7` | What you read and act on |
| `muted-foreground` | `#6e6e73` | `#a1a1a6` | Secondary text and help. **Never** `#86868b` or `#8a8a93`, and no opacity on it (`/60` etc.) |
| `success`, `warning`, `destructive`, `info` | `#1d7a3a`, `#8a5a00`, `#c7141f`, `#1a4fa0` | see `app.css` | Status text |
| `success-wash`, `warning-wash`, `info-wash`, `destructive/10` | see `app.css` | see `app.css` | Status backgrounds (chips, banners, tints) |
| `background`, `card`, `card-quiet`, `muted` | `#f5f5f7`, `#fff`, `#fafafc`, `rgba(0,0,0,.06)` | see `app.css` | Page, card, well inside a card, track / hover wash |
| `border` / `input` | `rgba(0,0,0,.08)` / `#8a8a93` | see `app.css` | Decoration / the edge of a control |
| `brand` | `#c2185b` | `#ff6b9d` | **Logo only** |
| 🔜 `island` | `#1c1c1e` | `#2c2c2e` | The approved dark page island. Until it exists, copy the Registration board's island classes |

No raw Tailwind palette colours (`bg-amber-100`, `text-red-600`, `bg-emerald-50`) for meaning; use the semantic tokens.

## 2. Type

Font stack and self-hosted Geist/Inter are set in `resources/css/app.css`. Sentence case everywhere; no `uppercase` labels.

| Role | Classes |
|---|---|
| Page title | `text-[26px] font-semibold tracking-[-0.02em] lg:text-[30px]` (comes with `PageHeader`) |
| Dialog or popup-page title | `text-[19px] font-semibold tracking-[-0.01em]` |
| Section title | `text-[17px] font-semibold` |
| Card title | `text-[15px] font-semibold` |
| Body, rows | `text-sm` (14) |
| Secondary | `text-[13px] text-muted-foreground` |
| Metadata, help | `text-[12.5px]` or `text-xs` (12) `text-muted-foreground` |
| Big figures | 28 px and up, `font-bold tabular-nums` |
| Count badge on a pill | `text-[11px]` (the one exception to the floor, playbook section 3) |

- **Floor: 12 px.** No `text-[11px]`, `text-[11.5px]`, `text-[10px]` except the count badge.
- **Weights:** 400, 500, 600; 700 only for big figures. No `font-extrabold`, `font-black`, `font-light`.
- **Numbers:** `tabular-nums` on every amount, count and time; money right-aligned and never wrapped (`myrNoBreak`).

## 3. Space, radius, shadow

- **Spacing:** Tailwind's 4 px scale, half steps allowed. Arbitrary values only where the playbook names them
  (`p-[3px]` pill track). Gaps: 16 between cards, 24 between sections, 8 label to field.
- **Radius:** `rounded-full` for buttons, pills, single-line fields, search boxes, icon buttons; `rounded-2xl` for cards
  and text boxes; `rounded-[18px]` for side-panel field groups; `rounded-[26px]` for the island; `rounded-md` for small
  chips. No other arbitrary radii.
- **Card:** `rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5`. No border, no box inside a box. State is a
  tint (`bg-warning-wash`), never a thick outline. (Not `rounded-xl border bg-card`.)
- **Shadow:** `shadow-card` on cards, `shadow-pop` on menus and dialogs. No arbitrary `shadow-[…]`.

## 4. Buttons

Always `Button` from `components/ui/button` (or `ActionLink` for a link that looks like a button). No raw
`<button class="bg-primary …">`. A raw `<button>` is only for pill-tab items, calendar cells and list rows, and always has
`type="button"`.

| Variant | Use | Rule |
|---|---|---|
| `default` | The main action | **One per view**. Blue in light and dark. Never black |
| `outline` | Secondary and row actions | Most buttons are this |
| `ghost` | Toolbar, icon buttons, quiet actions | |
| `link` | Inline text action | |
| `destructive` | Only the confirm button of a destructive dialog | Outside a dialog, a destructive action is `ghost` with `text-destructive`, placed away from the main action (left side, or in a "More" menu) |
| `secondary`, `primary`, `accent` | Do not use in new work | `primary` duplicates `default`; `accent` is brand pink |

| Size | 1024 px and wider | Below 1024 px |
|---|---|---|
| `default` | 36 px | 44 px |
| `sm` | 32 px | 44 px |
| `lg` | 40 px | 44 px |
| `icon`, `icon-sm`, `icon-lg` | 36 / 32 / 40 px round | 44 px; **must** have `aria-label` |

The 44 px step-up is built into the component (`max-lg:`). Whether tablets held sideways (1024–1366 px) should also get
44 px is an open owner decision (audit U-03).

- **Busy state:** every writing button is `:disabled` while its request runs (`form.processing` or a busy ref).
- **Type:** `Button` sets no `type`, so inside a `<form>` it submits. Give every non-submit `Button` in a form `type="button"`.
- **Labels:** verb + object in sentence case ("Record payment", "Remove service"). "Cancel" closes a dialog without
  saving; "Close" closes a read-only panel. No bare "OK", "Yes" or "Confirm".

## 5. One component per element

| Element | Use | Source |
|---|---|---|
| Page header | ✅ `PageHeader`, `BackLink` in its `#back` slot | `components/ui/page-header/PageHeader.vue` (also shows the active branch: a safety feature, so do not build your own title row) |
| Page frame, sticky finish bar | ✅ `PageFrame`, `StickyActionBar` | `components/ui/page-frame/` |
| Tabs | ✅ `SlidingPill` + `OperationalTabs`; hub tabs copy `components/billing/CollectCloseTabs.vue` | playbook section 3 |
| Status chip | ✅ `StatusBadge`; 🔜 one status registry in `lib/presentation.ts` | `components/ui/status/StatusBadge.vue`. No local `statusClass` / `badgeClass` maps, no ad-hoc tinted spans |
| Table | ✅ `OperationalTable`; pass `fit` (🔜 to become the default) | `components/ui/table/OperationalTable.vue`, `docs/design/TABLE-RULE.md` |
| Row that opens a record | ✅ `openRow` with a real `Link` inside | `composables/useRowLink.ts` |
| Pagination | ✅ `CompactPagination` | `components/ui/pagination/` |
| Text field, text box | ✅ `Input`, `Textarea` | `components/ui/input`, `components/ui/textarea` |
| Select | ✅ `OperationalSelect` (not native `<select>`, not shadcn `Select`) | `components/ui/select/OperationalSelect.vue` |
| Date and time | ✅ `DateField`, `DateTimeField`, `MonthField` | `components/ui/date-field/` |
| Phone | ✅ `PhoneInput` | `components/patient/PhoneInput.vue` |
| IC or passport | 🔜 `IdentityInput` (numeric for NRIC, hint "900101-14-5678") | none yet |
| Field error | ✅ `InputError` | `components/InputError.vue` |
| Confirm | ✅ `OperationalConfirmDialog`; 🔜 a `destructive` mode that focuses Cancel | `components/ui/OperationalConfirmDialog.vue`. Never native `confirm()` |
| Dialog | ✅ `Dialog` | `components/ui/dialog` |
| Side panel | ✅ `Sheet` with the playbook recipe (blue preview band, `bg-muted/50 rounded-[18px]` field groups, sticky footer `sticky bottom-0 z-10 border-t bg-background`) | `pages/HR/OpenShifts.vue` |
| Fold a section | ✅ `SlideToggle` | `components/ui/slide/SlideToggle.vue` |
| Empty, error, loading | ✅ `EmptyState`, `ErrorState`, `LoadingState` / `Spinner` | `components/ui/state/` |
| Toast | ✅ server flash toast | `lib/flashToast.ts` |
| Error pages (403/404/419/500/503) | 🔜 one Inertia `Error` page | today: Laravel defaults and `resources/views/errors/403.blade.php` |
| Money | ✅ `myr`, `myrNoBreak` ("RM 1,234.50", "−RM 12.00"); 🔜 moved to `lib/money.ts` | `types/billing.ts:255`. No local copies, no `toFixed(2)` for display |
| Date, date and time | ✅ `formatDate`, `formatDateTime` in the branch time zone | `lib/presentation.ts`. One clock for the whole app is an open owner decision (audit F-02) |

## 6. Forms

- Every field has a visible label above it (`Label` / `<label for>`). A placeholder is an example, never the label;
  only search boxes may rely on `aria-label` plus a placeholder.
- **Required:** mark the optional fields "(optional)"; required fields get `required` (or `aria-required`) and no
  visible star. No `*` typed into label text, no "(required)".
- Errors appear under the field with `InputError`; the form keeps the user's input.
- Multi-field writes sit in a `<form @submit.prevent>` so Enter submits and `min`/`max` apply.
- Quantities, doses, days and amounts are checked on screen before sending (whole/decimal, above zero, a sensible
  maximum) with an inline error; the server rule decides what is valid.
- After a record is finalised, its fields are read-only (`<fieldset :disabled>` plus `ReadOnlyBanner`), not just its
  Save button.
- Long forms and side panels warn before leaving with unsaved changes (as `components/clinical/UnsavedClinicalWorkDialog.vue` does).

## 7. Feedback and safety

- **Every write** confirms success with a flash toast from the server; errors show inline.
- **Every destructive or irreversible action** (void, remove, refund, reject, reverse, dispose, reopen, turning a safety
  check off) opens `OperationalConfirmDialog` whose title names the item and the amount or patient ("Void invoice
  INV-0042 for RM 85.00?") and whose text says what is lost. The confirm button repeats the verb ("Void invoice").
- A destructive button never sits next to the main action in the same style.
- Writes that may be retried send an idempotency key made once per attempt and reset on success (the pattern in
  `components/dispensary/DoctorCheckActions.vue`).
- Every write keeps the backend rules from `CLAUDE.md` (permission and branch check, transaction, row lock,
  `lock_version`, audit record). The screen is only a usability aid.

## 8. Status colours

Status is never colour alone: a chip always has its word, a dot always has text beside it. Until the 🔜 registry exists,
use the defaults in `lib/presentation.ts` and do not override `tone` locally. Meaning of the tones:

| Tone | Meaning | Examples |
|---|---|---|
| `success` | Done, good outcome | completed, paid, accepted, approved, matched, posted |
| `warning` | Waiting for someone, needs attention soon | waiting, held, pending, overdue, expiring |
| `danger` | Stopped, refused or unsafe | cancelled, rejected, void, expired stock, urgent, red zone |
| `accent` (info) | In progress, being served | serving, in consultation |
| `neutral` | Draft or no longer relevant | draft, prepared, reversed, replaced, withdrawn |

## 9. Words and language

- Staff screens English; patient screens (QR check-in, status page) Bahasa Melayu, including every error message;
  printed documents keep their own wording. "Panggil semula" stays.
- Sentence case for titles, buttons, menus, tabs and chips.
- Plain words, no internal names or role lists (playbook section 5).

## 10. Accessibility and layout

- Contrast WCAG 2.1 AA: tokens only; text 4.5:1, graphics and focus rings 3:1.
- Focus: `focus-visible:ring-2 focus-visible:ring-ring` (offset 2 on filled buttons). No faded rings (`ring-ring/40`),
  no `outline-none` without a visible ring on the element or its tile.
- Clickable things are `Button`, `Link` or `<button>`; a clickable row uses `openRow` and contains a real link.
- No table scrolls sideways at 1366 px (`docs/design/TABLE-RULE.md`); rows become cards below 640 px.
- Check every new or changed screen at 1366 and 390 px, light and dark (playbook section 1).

## 11. Keeping this file true

Update this file in the same PR that changes a shared component, a token or a rule here, and turn a 🔜 into ✅ when it
is built. When the owner decides something new in a page review, it goes into the playbook first and then here.
