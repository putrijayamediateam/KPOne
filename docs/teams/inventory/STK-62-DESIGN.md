# STK-62: delivery note check and delivery photos (job cards)

Owner request, 11 Dec 2026, from the 10 Dec meeting and the renovation review: one delivery must never be keyed in
twice, and every receipt should carry proof of what the supplier delivered. Split into two job cards so that one going
wrong does not hold the other back.

Owner answers (11 Dec 2026, in the coordinator session):

| Question | Answer |
|---|---|
| Must staff attach a photo of the delivery order or invoice when receiving? | **Required**: at least one photo before Receive |
| Who sees the photos? | **Receivers at that branch, Finance Officer and Account Assistant, and the Director** |
| How strict is the delivery note check? | **Ignore case, spaces and punctuation**: "DN-001", "DN 001", "dn.001" and "DN001" are the same |
| One supplier note covering two of our purchase orders? | **Allowed once per order**; still refused twice on the same order |

## Job card STK-62a: delivery note check (this PR)

**What changes for staff.** Typing the same delivery note number again on the same purchase order is refused even if
it is spelled differently ("DN-001" then "dn 001"). The same note number may now be used on a second purchase order
from the same supplier, because suppliers sometimes put two orders on one delivery note. A number made only of
punctuation ("--/--") is refused with "The delivery note number needs at least one letter or digit." No screen changes.

**How it works.**
- The typed number is kept exactly as typed. A separate matching key is the number with every character that is not a
  letter or digit removed, in capitals (`DN-0042/a` becomes `DN0042A`). PostgreSQL computes it in one place, and a
  database rule refuses a key that does not match the typed number.
- The key is unique per organisation, supplier, branch **and purchase order** (was: per supplier and branch).
- Receipts of the same note on two orders still wait for each other (one lock per supplier, branch and key), so two
  people receiving at the same moment never race.
- Unchanged: retry keys, the purchase order row lock and `lock_version`, the receiving cap, audit records, and the
  rule that delivery evidence can never be changed or deleted.

**Migration `2026_12_11_100100_match_delivery_notes_per_order`.** Adds `purchase_order_id` to the delivery evidence,
fills it from each receipt, recomputes the matching keys, then adds the new unique rule and the updated database guard.
If any recorded notes would clash or become empty under the new matching, the migration stops and changes nothing
(kpjaya.com was reset on 10 Dec, so it has no receipts yet). The `down` keeps all evidence (the approved no-op pattern).

**Permissions.** None new; no role changes.

**Changed existing assertion (needs the owner's OK).** `tests/Feature/Inventory/PostgresVerifiedReceivingTest.php`:
in the delivery note round, the second purchase order with the same note used to be refused (`REFUSED
delivery_reference`); it is now received, after waiting for the first. The lock_version round is unchanged.

## Job card STK-62b: delivery photos (built 11 Dec 2026)

**What changes for staff.** The Receive dialog gets a required "Delivery order photos" field: take a photo with the
phone camera or choose a file. Receive stays disabled until at least one photo is attached. The receipt list and the
supplier invoice page show "Photos (n)", which opens a viewer.

**Rules (reusing the Panel claim photo pattern, PNL):**
- JPG or PNG only, checked by content, not by file name; up to 5 MB each; 1 to 10 photos per receipt. A phone camera
  photo is sent as JPG by the browser.
- Stored on the private disk, never public; a photo cannot be changed or deleted once the receipt is posted.
- Uploaded in the same request as the receipt: if the receipt is refused, no photo is kept.
- The exception path (over-delivery, quarantine, rejection) carries the photos from the review request to the posted
  receipt.
- Viewing: anyone who can receive at that branch, the Finance Officer and Account Assistant (supplier invoice record and
  decide permissions), and the Director. Each view writes an audit row without the image.
- No new permission. Receipts recorded before STK-62b show "No photos (recorded before photos were required)".

**Needs before building:** the Lead UI/UX Designer's look at the Receive dialog and the viewer (screen change); a new
migration for the photo table (Red: the owner's OK at the PR).

**As built (11 Dec 2026), where it differs from the plan above:**
- The photo field is on both receiving forms (Quick receipt, Split lots and exceptions) and beside "Post approved
  delivery". The browser asks for a file before Quick receipt and Split lots submit; the server refuses a receipt with
  no photo either way ("Add at least one photo of the delivery order.").
- The exception path: an exception request carries no photos; the receiver attaches them when posting the approved
  delivery, so every posted receipt still has its photos.
- The viewer is a "Photos (n)" line of links on the receipt list and on the supplier invoice; each link opens one photo
  in a new tab, private and not cached. Receipts recorded before STK-62b show no photo line.
- The rule sits in `ReceiptPhotoService::receive()`, which the Receive endpoint calls. `ProcurementService::receive()`
  itself does not require photos, so the synthetic trial data and the older service-level tests still post receipts
  without them; a new caller that posts receipts must go through `ReceiptPhotoService`.
- Table `inventory_receipt_photos` (migration `2026_12_11_100200`): append-only by trigger, at most 10 per receipt,
  scoped to the receipt's organisation and branch. Audit events `inventory.goods_receipt.photos_added` (count only)
  and `inventory.receipt_photo.viewed` (photo id only).
