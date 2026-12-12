---
id: 002
title: Grocery receipt extraction
status: approved            # draft | approved | planned | in-progress | done | rejected
owner: TBD
created: 2026-12-07
updated: 2026-12-11
related: ["000", "001", "003"]  # other spec ids
---

# Grocery receipt extraction

**Depends on:** 000 (Mobile app authentication): Guest, Verified User ("User (authenticated, email verified)"), Unverified User, Session, the Login screen and Account deletion. 001 (Reference prices): Catalog products, Reference prices, the Roma price, Overrides, the Effective reference price (spec 001 R1) and units (spec 001 R4).
**Used by:** 003 (Learned prices) learns from the Receipts confirmed here.

## 1. Problem & goal
Each week the user does the grocery shopping and gets a printed receipt ("scontrino fiscale"). Today, anyone who wants to know what was bought, in what quantity and at what price has to copy the receipt by hand. That is slow and error-prone, and it gets skipped. Receipts also often leave out the quantity: some lines use pack notation (e.g. `coca-cola 4x660ml`), while others only give a description and a price (e.g. `patate gialle 1,50`).

The goal is to let a User upload a photo or file of a receipt and get back a reviewed, saved list of purchased items, each with a quantity and a price. Where the receipt gives no quantity, the system estimates one from an average price (the User's own price or the Reference price of their Province, spec 001). The estimate is always clearly marked as an estimate.

Original idea (verbatim, Italian):
> "un servizio che legge il contenuto di una immagine o di un file, in particolare uno scontrino fiscale riguardante la spesa settimanale, ed estrae l'articolo comprato, la quantità e il prezzo. In alcuni articoli la quantità è descritta nella notazione tipica (es: coca-cola 4x660ml) mentre in altre non è esplicita. In quest'ultimo caso dovrebbe essere possibile fare una stima della quantità di articolo acquistato rispetto al prezzo medio (es: patate gialle -> costo 1,50 -> prezzo = prezzo medio patate gialle/costo articolo letto da file)"

The user has confirmed that the formula means **estimated quantity = line price / reference unit price** (e.g. €1,50 / €1,00 per kg = 1,5 kg). See R1.

## 2. Users & roles
- **User** (authenticated, email verified): uploads receipts, reviews, corrects, confirms and reopens their own Receipts. Views and deletes their own Receipts.
- **Guest** (not authenticated): has no access to any part of this feature.
- Every Receipt belongs to exactly one User.

## 3. User stories
- **US-1** As a User, I want to upload a photo or file of my grocery receipt so that I do not have to type its contents.
- **US-2** As a User, I want each purchased item extracted with its description, quantity and price so that I know exactly what I bought and what it cost.
- **US-3** As a User, I want quantities written in pack notation (e.g. `coca-cola 4x660ml`) or as multiples (e.g. `2 x 1,20`) read correctly so that I do not have to work them out myself.
- **US-4** As a User, I want the quantity estimated from an average price when the receipt does not state it (e.g. `patate gialle 1,50`) so that I still get a usable quantity.
- **US-5** As a User, I want to see clearly which quantities are estimated, so that I do not mistake them for exact values.
- **US-6** As a User, I want to review and correct the extracted lines before saving, and to reopen a saved receipt to fix it later, so that what is stored is correct.
- **US-7** As a User, I want to see my past receipts so that I can look back at my weekly shopping.

## 4. Acceptance criteria

### Upload and input validation
- **AC-1** When a User uploads a file in an accepted format (JPG, PNG, WebP, HEIC or PDF) that is within the size and page limits, the system shall accept it, create a Receipt in status `processing` owned by that User, and show a processing indicator.
- **AC-2** If the uploaded file is not JPG, PNG, WebP, HEIC or PDF, then the system shall reject it with a message listing the accepted formats, and shall not create a Receipt.
- **AC-3** If the uploaded file is larger than 5 MB, then the system shall reject it with a message stating the 5 MB limit, and shall not create a Receipt.
- **AC-4** If an uploaded PDF has more than 1 page, then the system shall reject it with a message stating that only single-page PDFs are accepted, and shall not create a Receipt.
- **AC-5** If the user submits the upload without selecting a file, then the system shall show a "file required" validation message.
- **AC-6** When a Guest tries to reach any receipt screen or feature, the system shall refuse the request as "not signed in" and return no data, and the app shall show the Login screen (spec 000 AC-11).
- **AC-7** While a User's email address is not verified (an Unverified User, spec 000 AC-23), the system shall not allow them to upload a receipt.

### Extraction
- **AC-8** When extraction of a Receipt finishes successfully, the system shall set the Receipt to status `to review` and show one Receipt line for each Purchased item line found. Each line shall show the description as printed, the quantity, the unit, the Quantity source and the line price.
- **AC-9** When extraction finishes, the system shall fill in the store name, the purchase date and the printed total of the Receipt where these can be read, and shall leave any that cannot be read empty.
- **AC-10** When a line uses Pack notation (e.g. `coca-cola 4x660ml`), the system shall record a pack count of 4 and a pack size of 660 ml, show the total content of 2,64 l, and set the Quantity source to `explicit`.
- **AC-11** When a line is a Multi-quantity line (e.g. `2 x 1,20`), the system shall record a quantity of 2 pieces, a unit price of €1,20 and a line price of €2,40, and set the Quantity source to `explicit`.
- **AC-12** When a line is a Weighed line (e.g. `0,856 kg x 2,49 €/kg`), the system shall record a quantity of 0,856 kg and the stated line price, and set the Quantity source to `explicit`.
- **AC-13** When a Purchased item line states no quantity and the line is linked to a Catalog product (spec 001), the system shall set the quantity to line net price / the User's Effective reference price for that product (R1), in that product's unit, and set the Quantity source to `estimated` (e.g. `patate gialle` at €1,50 with an Effective reference price of €1,00/kg gives 1,5 kg estimated).
- **AC-14** If a Purchased item line states no quantity and is not linked to any Catalog product, then the system shall leave the quantity empty and set the Quantity source to `unknown`. This includes items that are not in the Starter catalog or not available to the User (spec 001 AC-39): they stay unlinked, and the owner can type the quantity by hand (AC-29).
- **AC-15** When a line's printed description is the same as a description that the same User previously linked to a Catalog product, the system shall automatically link the line to that Catalog product.
- **AC-16** When a line is a Discount line (e.g. `SCONTO -0,50`), the system shall apply it to the preceding Purchased item line, reducing that line's net price, and shall not show the discount as a separate purchased item.
- **AC-17** When a line is a Non-item line (subtotal, total, VAT summary, payment method, change, header or footer text), the system shall not record it as a purchased item.
- **AC-18** If a line cannot be classified as a Purchased item line, a Discount line or a Non-item line, then the system shall show it as an Unrecognised line with its raw text, and shall leave it out of the receipt's computed total.
- **AC-19** When the printed total has been read and the sum of the net line prices differs from it by more than €0,01, the system shall show a warning giving both amounts and the difference.
- **AC-20** If the file can be read but no Purchased item line is found, then the system shall set the Receipt to status `to review` with no lines and show the message "No items found on this receipt", with options to add lines by hand or to delete the Receipt.
- **AC-21** If extraction fails (unreadable file or processing error), then the system shall set the Receipt to status `failed`, show an error message, and offer to retry extraction or delete the Receipt. Retry is offered only while the original file is still kept (AC-24).
- **AC-22** When a line is a void or return line (e.g. containing `STORNO` or `RESO`), the system shall show it as an Unrecognised line with its raw text and shall not apply it to any other line.
- **AC-23** When extraction finishes and the same User already has another Receipt (not `failed`) with the same store name, purchase date and printed total, the system shall show a "possible duplicate" warning with a link to the existing Receipt, and shall still allow review and confirmation. If any of the three values is empty, the system shall not show this warning.
- **AC-24** If a Receipt in status `failed` no longer has its original file (deleted after 120 days, AC-46), then the system shall not offer retry, and shall offer instead to add lines by hand (which moves the Receipt to `to review`) or to delete the Receipt.

### Review and confirmation
- **AC-25** While a Receipt is in status `to review`, the system shall let its owner edit the description, quantity, unit and price of any line, delete any line, add a new line, and edit the store name, purchase date and total.
- **AC-26** While a Receipt is in status `to review`, the system shall let its owner turn an Unrecognised line into a Purchased item line or discard it. Void or return lines (`STORNO`, `RESO`) can only be discarded (AC-38).
- **AC-27** When the owner links a Purchased item line that has no explicit quantity to a Catalog product during review, the system shall compute the estimated quantity as described in AC-13 and remember the link for future receipts of that User (AC-15).
- **AC-28** When the owner changes the price of a line whose Quantity source is `estimated`, the system shall recompute the estimated quantity.
- **AC-29** When the owner types a quantity by hand on any line, the system shall set that line's Quantity source to `user-entered`.
- **AC-30** When the owner confirms a Receipt in status `to review` and all lines are valid, the system shall save the Receipt with status `confirmed` and show it in the receipt history.
- **AC-31** If the owner tries to confirm a Receipt that still has Unrecognised lines (including void or return lines), then the system shall block confirmation and highlight those lines.
- **AC-32** If the owner tries to confirm a Receipt that has a Purchased item line with an empty description, a missing or negative price, or a quantity that is not positive, then the system shall block confirmation and show an error on each invalid line.
- **AC-33** When the owner leaves the review without confirming, the system shall keep the Receipt in status `to review` and keep the edits made so far, so that the owner can resume later.
- **AC-34** When the owner reopens a Receipt in status `confirmed`, the system shall set it back to status `to review`. From then on it shall behave like any Receipt in `to review` (AC-25 to AC-33, AC-36, AC-38) until it is confirmed again.
- **AC-35** Wherever a quantity is shown (during review and after confirmation), the system shall visibly label quantities whose Quantity source is `estimated` as "estimated", and show `unknown` quantities as "—" with the label "quantity unknown".
- **AC-36** If the purchase date is empty when the owner confirms an otherwise valid Receipt, then the system shall confirm it with no purchase date and show "date not available" wherever the date appears.
- **AC-37** When the owner reopens a confirmed Receipt, the system shall not recompute its estimated quantities. An estimated quantity on a reopened Receipt shall change only when that line's price changes (AC-28) or the User's Effective reference price for its linked Catalog product changes (AC-40).
- **AC-38** If the owner enters a negative price on a Purchased item line, then the system shall reject the value with the message that item prices cannot be negative. A void or return line (`STORNO`, `RESO`) can only be discarded (AC-26), and the cancelled item line is corrected or deleted by hand.

### Effect of Reference price changes on Receipts
- **AC-39** When a User's Effective reference price for a Catalog product changes for any reason (Override set, changed or removed, Learned price from spec 003, change of the User's Province, Starter catalog update, or a new Roma price after an import), the system shall not change the lines of any Receipt in status `confirmed`.
- **AC-40** When a User's Effective reference price for a Catalog product changes, the system shall recompute the estimated quantities of the lines linked to that product on that User's Receipts in status `to review`, including reopened ones. Lines with an `explicit` or `user-entered` quantity keep their quantity. When a linked Catalog product becomes unavailable to the User, spec 001 AC-48 applies (pending spec 001 Q1).
- ~~**AC-41**~~ Removed 2026-12-11: Personal reference prices no longer exist, so there is no conversion into Overrides whose links would have to move (spec 001 AC-15 removed).

### History
- **AC-42** When a User opens the receipt list, the system shall show only their own Receipts, each with store name, purchase date (or "date not available"), total, number of items and status. The list shall be sorted newest first by purchase date, using the upload date for Receipts with no purchase date.
- **AC-43** While a User has no Receipts, the system shall show an empty-state message with an action to upload the first receipt.
- **AC-44** When a User opens one of their confirmed Receipts, the system shall show its lines, including the Quantity source labels (AC-35), and give access to the original uploaded file for as long as it is kept (AC-46, AC-47). The screen shall also offer a "Reopen" action (AC-34).
- **AC-45** When a User deletes one of their Receipts after confirming the deletion, the system shall remove the Receipt, its lines and its original file (if still kept).
- **AC-46** When 120 days have passed since a Receipt's original file was uploaded, the system shall delete that file automatically, whatever the Receipt's status, and shall keep the Receipt and its lines unchanged.
- **AC-47** If a Receipt's original file has been deleted after 120 days, then the system shall show "Original file no longer available (deleted 120 days after upload)" where the file would appear.

### Authorization and privacy
- **AC-48** If a User tries to view, edit, confirm, reopen, retry or delete a Receipt owned by another User, then the system shall deny access and shall not reveal the Receipt's existence or contents.
- **AC-49** If anyone other than the owner tries to download the original file of a Receipt, then the system shall deny access. Once the file has been deleted (AC-46), the system shall not serve it to anyone, including the owner.
- **AC-50** Before a User's first upload, the system shall tell them that receipt files are processed by an external service and that no personal details are sent with them, and shall require them to accept this before uploading.

## 5. Business rules & data
**Entities (conceptual):**
- **Receipt**: owner (User), original file (kept for 120 days), store name, purchase date (optional), printed total, computed total (sum of net line prices), status, upload date.
- **Receipt line**: the Receipt it belongs to, kind (Purchased item / Discount / Non-item / Unrecognised), description as printed, raw text, quantity, unit, pack count and pack size (for Pack notation), unit price (where stated), line price, discount applied, net price, Quantity source, optional linked Catalog product (spec 001).
- **Remembered link**: for one User, a printed description mapped to the Catalog product it was linked to.

**Receipt statuses:** `processing` → `to review` → `confirmed`. A `confirmed` Receipt can be reopened, which takes it back to `to review`. `processing` → `failed` when extraction fails, `failed` → `processing` on retry, and `failed` → `to review` when the owner adds lines by hand after the original file has been deleted (AC-24).

**Rules from other specs used here:** Effective reference price (spec 001 R1: the User's Override, otherwise the Reference price of the User's Province, otherwise the Roma price, labelled "prezzo di Roma") and units with g or hg → kg and cl or ml → l conversion (spec 001 R4).

**Rules:**
- R1. Estimated quantity = line net price / the User's Effective reference price for the linked Catalog product (spec 001 R1), in that product's unit (confirmed by the user). Round to 3 decimals for kg and l. For pieces, round to the nearest whole number with a minimum of 1.
- R2. Quantity source is one of: `explicit` (read from the receipt), `estimated` (computed with R1), `user-entered` (typed by the owner), `unknown` (no quantity available).
- R3. Pack notation `N x S unit` (e.g. `4x660ml`) means N packs of size S. Both the pack count and the pack size are kept, and the total content N × S (2,64 l) is shown and used as the line's quantity in its unit.
- R4. Multi-quantity line `N x P` means N pieces at unit price P. Line price = N × P.
- R5. A discount reduces the net price of the preceding Purchased item line. A line's net price is never below zero.
- R6. The computed total counts only Purchased item lines (net). It is compared with the printed total to within €0,01. A mismatch is a warning and never blocks confirmation.
- R7. Only Italian receipts in EUR are supported. All amounts are in EUR with 2 decimals. VAT rates and VAT summaries are ignored.
- R8. One uploaded file holds exactly one Receipt. Accepted formats are JPG, PNG, WebP, HEIC and PDF, up to 5 MB, and a PDF may have only 1 page.
- R9. The original file is deleted automatically 120 days after upload, or earlier if the Receipt is deleted. The Receipt and its lines are kept. After the file is deleted, retry is no longer possible (AC-24).
- R10. Reopening a Receipt never recomputes its estimates by itself (AC-37).
- R11. Possible duplicate = another of the User's Receipts (not `failed`) with the same store name, purchase date and printed total, all three present. It is only a warning.
- R12. Void and return lines (`STORNO`, `RESO`) are never applied automatically. They are shown as Unrecognised lines. The User resolves them by discarding them and correcting or deleting the cancelled item line by hand. Item lines can never have a negative price.
- R13. Description-to-Catalog-product links are remembered per User and per exact printed description. Lines can only be linked to Catalog products of the Starter catalog that are available to the User (spec 001 AC-39, AC-40). Other items stay unlinked (AC-14).

## 6. UX notes
- **Upload screen (mobile app):** lets the User take a photo with the phone camera or pick an image or PDF from the phone, with accepted formats and limits shown next to it (JPG, PNG, WebP, HEIC, PDF; max 5 MB; PDF 1 page). The one-time notice about the external service (AC-50) appears before the first upload. After upload, a processing state with a progress indicator.
- **Review screen:** receipt header (store name, date or "date not available", printed total, computed total, mismatch warning, possible-duplicate warning) and below it an editable list of lines. Each line shows the description, quantity and unit, a Quantity source badge ("estimated" in a distinct colour; "quantity unknown" for unknown), and the price. Unrecognised lines, including STORNO and RESO, are grouped and highlighted. Each line has an action to link it to a Catalog product. Primary actions: "Confirm" and "Delete receipt".
- **Confirmed receipt screen:** read-only lines, a "Reopen" action, and the original file or the "no longer available" message.
- **Receipt list:** newest first, using the upload date when there is no purchase date (AC-42), with a status badge. Empty state per AC-43.
- **States to design:** empty, processing, failed (with retry, or "add lines by hand" once the file has expired), to review, confirmed, reopened, file expired.
- Mobile screen patterns: camera and file picker for upload, scrollable lists with text badges, a confirmation dialog before deleting, and inline warning notices.
- The UI language follows the app's language (Italian only in v1, spec 000 R13). Receipt text is always shown exactly as printed (Italian).

## 7. Non-functional requirements
- **Performance:** for a single-page receipt photo, extraction should finish within 30 seconds in 95% of cases. The user is never blocked on a frozen screen while it runs.
- **Accuracy (target, not a gate):** on a sample of typical Italian supermarket receipts, at least 90% of Purchased item lines should be extracted with the right price and no edits needed.
- **Security and privacy:** receipts and their files are visible only to their owner (AC-48, AC-49). Original files are never publicly reachable by URL. Receipt files are processed by an external service. The User is told about this once and must accept it (AC-50), and only the file is sent, with no User identifiers. Original files are deleted 120 days after upload (AC-46).
- **Auditability:** a confirmed Receipt keeps the Quantity source of each line, so it is always clear which values came from the receipt and which were estimated or entered by hand.
- **Accessibility:** the "estimated" and "unknown" labels are given as text, not only as colour.
- **Localisation:** decimal commas and the € symbol are accepted on input and shown in Italian format (e.g. `1,50 €`).

## 8. Out of scope
- Managing Overrides, the Starter catalog import and the User's Province: see spec 001. Adding products to the catalog is not possible (spec 001, section 8).
- Updating a User's prices automatically from confirmed Receipts (Learned prices): see spec 003.
- Linking purchased items to a pantry, ingredients, recipes or a stock level. This app has none of these yet.
- Recording VAT rates or VAT totals.
- Spending analytics, charts or budgets across receipts.
- Receipts in currencies other than EUR, or from outside Italy.
- Multi-page PDFs, and more than one receipt in a single file.
- Electronic invoices ("fattura elettronica" XML), supermarket loyalty-card imports and email receipt parsing.
- Automatic handling of void and return lines (`STORNO`, `RESO`).
- Sharing receipts between Users or households.

## 9. Open questions
<!-- Must be empty before status = approved. -->
None.

## 10. Traceability
Original ids refer to the combined spec `001-grocery-receipt-extraction` before the split. Original AC-30 had already been removed and is not carried over.

| New AC | Original AC | Note |
|---|---|---|
| AC-1 | AC-1 | |
| AC-2 | AC-2 | |
| AC-3 | AC-3 | |
| AC-4 | AC-4 | |
| AC-5 | AC-5 | |
| AC-6 | AC-6 | split: receipt screens only (Reference price screens are in spec 001 AC-1) |
| AC-7 | AC-7 | |
| AC-8 | AC-8 | |
| AC-9 | AC-9 | |
| AC-10 | AC-10 | |
| AC-11 | AC-11 | |
| AC-12 | AC-12 | |
| AC-13 | AC-13 | |
| AC-14 | AC-14 | |
| AC-15 | AC-15 | |
| AC-16 | AC-16 | |
| AC-17 | AC-17 | |
| AC-18 | AC-18 | |
| AC-19 | AC-19 | |
| AC-20 | AC-20 | |
| AC-21 | AC-21 | |
| AC-22 | AC-48 | |
| AC-23 | AC-49 | |
| AC-24 | AC-62 | |
| AC-25 | AC-22 | |
| AC-26 | AC-23 | |
| AC-27 | AC-24 | |
| AC-28 | AC-25 | |
| AC-29 | AC-26 | |
| AC-30 | AC-27 | |
| AC-31 | AC-28 | |
| AC-32 | AC-29 | |
| AC-33 | AC-31 | |
| AC-34 | AC-32 | |
| AC-35 | AC-33 | |
| AC-36 | AC-50 | |
| AC-37 | AC-63 | |
| AC-38 | AC-64 | |
| AC-39 | AC-37 | |
| AC-40 | AC-38 | |
| ~~AC-41~~ | AC-73 | split: transfer of remembered description links and receipt-line links (conversion itself was spec 001 AC-15); removed 2026-12-11 |
| AC-42 | AC-40 | |
| AC-43 | AC-41 | |
| AC-44 | AC-42 | |
| AC-45 | AC-43 | |
| AC-46 | AC-59 | |
| AC-47 | AC-60 | |
| AC-48 | AC-44 | |
| AC-49 | AC-46 | |
| AC-50 | AC-47 | |

| New rule | Original rule |
|---|---|
| R1–R8 | R1–R8 |
| R9 | R10 |
| R10 | R11b |
| R11 | R13 |
| R12 | R14 |
| R13 | R15 |

## 11. Changelog
- 2026-12-07: created as part of combined spec 001-grocery-receipt-extraction (Q1–Q32 clarified with user)
- 2026-12-07: Split from combined spec 001-grocery-receipt-extraction; approved by user.
- 2026-12-07: Wording-only amendment for the mobile client (see spec 000); no behaviour change
- 2026-12-11: Amended by the spec 001 redesign (status unchanged). Lines and remembered links now point to Catalog products (AC-13, AC-15, AC-27, AC-37, R1, R13, entities, UX). Effective reference price = Override, otherwise the Province price, otherwise the National average. AC-39 lists the new causes of change (Province change, new National average). AC-40 no longer covers deleting a Personal reference price. AC-41 removed (no conversion). AC-14 notes that items not in the catalog stay unlinked and their quantity can be typed (AC-29).
- 2026-12-11: Amended after the answers to spec 001's questions (status unchanged). "National average" is replaced by the Fallback province price (Roma by default) in the dependencies, AC-39 and the rules from other specs. Products not available to the User cannot be linked and stay unlinked (AC-14, R13, spec 001 AC-39, AC-40). AC-40 points to spec 001 AC-48 for linked products that become unavailable (pending spec 001 Q1).
- 2026-12-12: Amended after spec 001's decisions of 2026-12-12 (status unchanged). The fallback is always Roma and cannot be configured: "Fallback province price" now reads "Roma price" in the dependencies, AC-39 and the rules from other specs, and the "change of the Fallback province" cause is removed from AC-39.
