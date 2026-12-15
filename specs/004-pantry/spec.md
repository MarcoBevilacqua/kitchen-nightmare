---
id: 004
title: Pantry
status: approved         # draft | approved | planned | in-progress | done | rejected
owner: TBD
created: 2026-12-15
updated: 2026-12-15
related: ["000", "001", "002", "003"]  # other spec ids
---

# Pantry

**Depends on:** 000 (Mobile app authentication): Guest, Verified User ("User (authenticated, email verified)"), Unverified User, the Login screen and Account deletion. 001 (Reference prices): Catalog products, their unit (kg, l or piece) and category, units and conversion (spec 001 R4), availability of a product to a User (spec 001 AC-39). 002 (Grocery receipt extraction): Receipts confirmed by the owner (spec 002 AC-30) or automatically (spec 002 AC-57, AC-60, AC-61), Purchased item lines linked to Catalog products (automatically, spec 002 AC-51, R15; by hand from spec 002's later phase, AC-27), quantities and their Quantity source (spec 002 AC-10 to AC-14, R2, R3), and, from spec 002's later phase, reopening (spec 002 AC-34) and deleting (spec 002 AC-45) a Receipt.
**Used by:** the future weekly meal plan feature (not yet specified), which will take quantities out of the Pantry.

## 1. Problem & goal
After the weekly shopping, a User knows what they bought (spec 002) but not what they still have at home. Keeping a list of household stock by hand is tedious and is soon out of date, so nobody does it. The confirmed Receipts already hold most of what enters the house, with a product and a quantity.

The goal is a Pantry ("dispensa"): a per-User stock of household goods, one entry per Catalog product, with a quantity that goes up when a Receipt is confirmed and, in later phases, goes down when goods are used (by hand, or by the future weekly meal plan). In the MVP the Pantry is filled only automatically, from the Purchased item lines of confirmed Receipts that are linked to a Catalog product. The User cannot change it by hand yet.

Original idea (verbatim, Italian):
> "crea una dispensa di prodotti a partire dalle cose registrate con la lettura dello scontrino. La dispensa deve funzionare come un "magazzino" delle risorse casalinghe, con quantità aggiornabili e detraibili ogni volta che viene registrato uno scontrino o utilizzate per il piano alimentare settimanale (feature futura). Per la versione MVP la dispensa sarà aggiornabile solo tramite la lettura dello scontrino, in automatico, su alimenti in catalogo originati dalla lettura di uno scontrino valido."

**MVP dependency on spec 002 (decided by the user, 2026-12-15):** this spec's MVP can ship only after spec 002's automatic matching (spec 002 AC-51 to AC-54, AC-56, AC-69 to AC-71, R15: the backend links each Purchased item line to the Catalog product its description matches) and Automatic confirmation (spec 002 AC-57, AC-58, AC-60 to AC-64, R16: a Receipt with nothing to fix is confirmed without the owner) are delivered. Without automatic matching nothing links a Receipt line to a Catalog product in spec 002's MVP (spec 002 changelog 2026-12-14, review N7), and the Pantry would stay empty for every real User. The Pantry is filled when a Receipt is confirmed automatically, as when the owner confirms it (AC-34 to AC-36). Manual linking (spec 002 AC-27) is not needed and stays in spec 002's later phase. (An earlier decision the same day had made manual linking the prerequisite instead; it was replaced at the user's request.)

## 2. Users & roles
- **User** (authenticated, email verified): has exactly one Pantry, filled from their confirmed Receipts (confirmed by them or automatically). In the MVP they can only view it. In later phases they can also decrease, correct and remove Pantry items.
- **Guest** (not authenticated): has no access to any part of this feature.
- **Unverified User**: has no access to the Pantry.
- Every Pantry item belongs to exactly one User. There is no sharing between Users or households.

## 3. User stories
- **US-1** As a User, I want the products I buy to be added to my pantry automatically when I confirm a receipt, so that I know what I have at home without typing it.
- **US-2** As a User, I want to see my pantry with the quantity of each product, and to know which quantities are partly estimated, so that I can trust what I see.
- **US-3** As a User, I want to take quantities out of my pantry when I use them, and to correct mistakes, so that the pantry stays close to reality. (later)
- **US-4** As a User, I want my pantry to follow my corrections when I reopen or delete a receipt, so that a wrong receipt does not leave wrong stock behind. (later)

## 4. Acceptance criteria

Delivery is split into an MVP and a later phase (proposed and confirmed by the user on 2026-12-15). Each AC carries its phase after its text. The MVP is the thinnest flow: confirming a Receipt adds its linked lines to the Pantry exactly once, and the User can see the Pantry. Behaviour on reopening and deleting a Receipt is later because those actions only arrive in spec 002's later phase; it must ship together with them, before any User can reopen or delete a confirmed Receipt.

### Access and authorization
- **AC-1** When a Guest tries to reach the Pantry screen or any Pantry feature, the system shall refuse the request as "not signed in" and return no data, and the app shall show the Login screen (spec 000 AC-11). [MVP]
- **AC-2** While a User's email address is not verified (an Unverified User), the system shall not let them view or change a Pantry. [MVP]
- **AC-3** When a User opens the Pantry, the system shall show only their own Pantry items. [MVP]
- **AC-4** If a User tries to view or change a Pantry item owned by another User, then the system shall deny access and shall not reveal whether that Pantry item exists. [MVP: view; later: change, as the change actions of AC-24 to AC-26 arrive]
- **AC-5** While a Verified User has no Province, the system shall refuse every Pantry feature and the app shall show the Choose province screen (spec 001 AC-43). [later, with spec 001 phase 2]

### Adding from confirmed Receipts
- **AC-6** When the owner confirms a Receipt (spec 002 AC-30) *(amended 2026-12-15: or it is confirmed automatically, AC-34)*, the system shall add, for each Purchased item line linked to a Catalog product and having a quantity in that product's unit, the line's quantity to the owner's Pantry item for that product, and shall create that Pantry item if it does not exist yet (e.g. a line linked to "Patate Comuni Lunghe" with 1,5 kg and an existing Pantry item of 2 kg give 3,5 kg). [MVP]
- **AC-7** When a confirmed Receipt has several lines linked to the same Catalog product, the system shall add the sum of their quantities to that product's Pantry item (e.g. two lines of 1 l each of "Latte Fresco Intero" add 2 l). [MVP]
- **AC-8** When a line uses Pack notation (e.g. `coca-cola 4x660ml`), the system shall add its total content (2,64 l, spec 002 R3), not the pack count. [MVP]
- **AC-9** If a confirmed line is not linked to any Catalog product (including items not in the Starter catalog or not available to the User, spec 002 AC-14), then the system shall not add it to the Pantry. [MVP]
- **AC-10** If a confirmed line linked to a Catalog product has Quantity source `unknown` (no quantity), then the system shall not add it to the Pantry. [MVP]
- **AC-11** If a confirmed line linked to a Catalog product has a quantity whose unit, after converting g or hg to kg and cl or ml to l (spec 001 R4), is not that product's unit, then the system shall not add it to the Pantry. [MVP]
- **AC-12** When a line whose Quantity source is `estimated` is added to a Pantry item, the system shall add its quantity and label that Pantry item "include quantità stimate" (includes estimated quantities) as text wherever its quantity is shown. [MVP]
- **AC-13** When the same Receipt is confirmed more than once by repeated or simultaneous requests (e.g. a double tap or a retry after a network error), the system shall add its lines to the Pantry only once. [MVP]
- **AC-14** If the Pantry cannot be updated when the owner confirms a Receipt, then the system shall not confirm the Receipt, shall leave it in status `to review` with the Pantry unchanged, and shall show an error asking the owner to try again. [MVP]
- **AC-15** While a Receipt is in status `processing`, `to review` or `failed`, the system shall not add any of its lines to the Pantry, and changes made during review (such as deleting a line) shall not change the Pantry. [MVP]
- **AC-16** When this feature is released, the system shall not add the lines of Receipts confirmed before the release to any Pantry. [MVP]
- **AC-17** When a User's Effective reference price for a Catalog product changes for any reason, the system shall not change the quantities already added to their Pantry. [MVP]

### Viewing the Pantry
- **AC-18** When a User opens the Pantry, the system shall show each of their Pantry items with the Catalog product name, the quantity in the product's unit in Italian format (e.g. `3,5 kg`, `2,64 l`, `6 pz`) and, where it applies, the label of AC-12, sorted by product name, and the quantities shall include every Receipt confirmed before the Pantry was opened. [MVP]
- **AC-19** While a User has no Pantry items, the system shall show an empty-state message explaining that the Pantry fills up automatically with the products of confirmed receipts. [MVP]
- **AC-20** While a User has no Pantry items, the system shall also offer an action to upload a receipt (spec 002 AC-1). [later]
- **AC-21** When a User opens the Pantry, the system shall group the items by the category of their Catalog product, with the names of spec 001 AC-46, and shall offer a name filter with a "no product matches" message when nothing matches. [later]
- **AC-22** When a User opens one of their Pantry items, the system shall show its history: every change with its date, quantity and cause (a confirmed Receipt, with store name and purchase date and a link to it, or a manual change). [later]
- **AC-23** When a User opens one of their confirmed Receipts, the system shall show, for each Purchased item line, whether it was added to the Pantry and, if not, why (not linked, quantity unknown, unit different from the product's). [later]

### Manual changes
- **AC-24** When the owner takes a quantity out of a Pantry item (e.g. "used 0,5 kg"), the system shall subtract it from that item's quantity. If the amount is greater than the quantity held, then the system shall set the quantity to 0. [later]
- **AC-25** When the owner sets the quantity of a Pantry item by hand, the system shall save that quantity and remove the label of AC-12 from the item. [later]
- **AC-26** When the owner removes a Pantry item after confirming the removal, the system shall delete it and its history. A later confirmed Receipt with a line linked to the same product creates it again (AC-6). [later]
- **AC-27** If the owner submits a quantity to take out or to set that is empty, not numeric or negative, or zero when taking out, or a fraction for a product measured in pieces, then the system shall reject it with a validation message and keep the item's quantity unchanged. [later]
- **AC-28** While a Pantry item's quantity is 0, the system shall keep showing it with the label "esaurito" (finished). [later]

### Reopened and deleted Receipts
- **AC-29** When the owner reopens a confirmed Receipt (spec 002 AC-34), the system shall leave the Pantry unchanged until the Receipt is confirmed again. [later, with spec 002 AC-34]
- **AC-30** When a reopened Receipt is confirmed again, the system shall replace what that Receipt added to the Pantry before with what its lines add now, changing each affected Pantry item by the difference, and shall never take a quantity below 0. [later, with spec 002 AC-34]
- **AC-31** When the owner deletes a confirmed Receipt (spec 002 AC-45), the system shall subtract from each affected Pantry item what that Receipt added, and shall never take a quantity below 0. [later, with spec 002 AC-45]

### Catalog and account changes
- **AC-32** When a Catalog product becomes unavailable to a User after a Province change (spec 001 AC-39, AC-48), the system shall keep that User's Pantry item for it unchanged and keep showing it. [later, with spec 001 phase 2]
- **AC-33** When a User deletes their account (spec 000 AC-39), the system shall permanently delete their Pantry and all its items and history. [MVP]

### Automatic confirmation (added 2026-12-15)
- **AC-34** When a Receipt is confirmed automatically (spec 002 AC-57), the system shall add its qualifying lines to the owner's Pantry exactly as AC-6 to AC-12 describe for a Receipt confirmed by its owner, in the same operation as the confirmation. [MVP]
- **AC-35** If the Pantry cannot be updated when a Receipt would be confirmed automatically, then the system shall not confirm it, shall set it to `to review` with the Pantry unchanged, so that the owner can confirm it by hand (AC-14 then applies). [MVP]
- **AC-36** If extraction of the same Receipt finishes more than once (e.g. after an automatic retry), then the system shall add its lines to the Pantry only once (spec 002 AC-61). [MVP]

## 5. Business rules & data
**Entities (conceptual):**
- **Pantry**: the stock of one User. Every User has exactly one; it is empty until a Receipt adds something to it. It is not a separate object the User creates.
- **Pantry item**: one Catalog product in one User's Pantry: the product (name, unit and category from spec 001), the quantity held in the product's unit, and whether the quantity includes estimated quantities (AC-12).
- **Pantry change** (history, shown from the later phase, AC-22): one change to a Pantry item: date, quantity added or taken out, and cause (a confirmed Receipt or a manual change by the owner). What each confirmed Receipt added must be known from the MVP, because AC-13, AC-30 and AC-31 depend on it.

**Rules from other specs used here:** units and conversion (spec 001 R4), product identity (spec 001 R5), availability (spec 001 R11), Quantity source (spec 002 R2), Pack notation total content (spec 002 R3), rounding of estimated quantities (spec 002 R1), Account deletion (spec 000 R9).

**Rules:**
- R1. **One item per product.** A User has at most one Pantry item per Catalog product. Its quantity is in the product's unit (kg, l or piece). Quantities in kg and l have up to 3 decimals; quantities in pieces are whole numbers.
- R2. **Qualifying line.** A Receipt line adds to the Pantry only if all of these hold: it is a Purchased item line of a Receipt that is being confirmed; it is linked to a Catalog product; its Quantity source is `explicit`, `estimated` or `user-entered` (not `unknown`); and its unit, after spec 001 R4 conversion, is the product's unit (AC-6 to AC-11). Estimated quantities count, and are labelled (R6). A line that does not qualify is left out without blocking or warning during review; from the later phase the confirmed Receipt shows why it was not added (AC-23).
- R3. **Contribution of a Receipt.** What a Receipt adds is, for each Catalog product, the sum of the quantities of its qualifying lines. It is added once per confirmation (AC-13). Reopening changes nothing until the Receipt is confirmed again, which replaces the old contribution with the new one; deleting a confirmed Receipt removes its contribution (AC-29 to AC-31, later).
- R4. **Confirmation and Pantry together.** A Receipt is never `confirmed` without its contribution in the Pantry, and the Pantry never holds a contribution of a Receipt that is not `confirmed` (AC-14, AC-15). Confirming and updating the Pantry succeed or fail together: there is no background update that could lag behind. This holds for Automatic confirmation too: if the Pantry cannot be updated, the Receipt goes to `to review` instead of `confirmed`, with the Pantry unchanged (AC-34 to AC-36).
- R5. **Never negative.** No action makes a Pantry item's quantity lower than 0. A subtraction larger than the quantity held sets it to 0 (AC-24, AC-30, AC-31).
- R6. **Estimated label.** A Pantry item carries the "include quantità stimate" label from the first time an estimated quantity is added to it, until the owner sets its quantity by hand (AC-12, AC-25). In the MVP, where quantities only grow, the label stays once set.
- R7. **Only catalog products.** Only Catalog products of the Starter catalog can be in a Pantry. Items that are not in the catalog never enter it (spec 002 AC-14, spec 001 section 8).
- R8. **Independence.** The Pantry never changes Receipts, Receipt lines, Overrides, Learned prices or the Starter catalog, and price changes never change the Pantry (AC-17). A Pantry is private to its User.
- R9. **No backfill.** Only Receipts confirmed after this feature is released add to the Pantry (AC-16).
- R10. **Finished items.** A Pantry item that reaches 0 is kept and labelled "esaurito"; it is never removed automatically, only by the owner (AC-26, AC-28). An item whose Catalog product becomes unavailable to the User stays unchanged and visible (AC-32).

## 6. UX notes
- **Pantry screen ("Dispensa", mobile app):** reached from the home screen next to "Scontrini". A scrollable list sorted by product name; each row shows the product name, the quantity with its unit (`3,5 kg`, `2,64 l`, `6 pz`) and, where it applies, the text label "include quantità stimate". MVP: read-only, no actions on the rows.
- **After a Receipt is confirmed (by the owner or automatically):** the Pantry reflects the Receipt the next time it is opened or refreshed (pull to refresh). No extra confirmation step or message is required in the MVP.
- **Confirmation error (AC-14):** the existing confirmation error notice of the Receipt screen, with a message such as "Non è stato possibile aggiornare la dispensa. Riprova."
- **Empty state (AC-19):** "La tua dispensa è vuota. Si riempie automaticamente con i prodotti degli scontrini confermati." Later: a button to upload a receipt (AC-20).
- **Later screens:** grouping by category and name filter (AC-21); Pantry item detail with history and actions "Usa" (take out), "Correggi quantità" (set) and "Rimuovi" with a confirmation dialog (AC-22, AC-24 to AC-26); per-line "aggiunto alla dispensa" / reason not added on the confirmed Receipt screen (AC-23); "esaurito" label (AC-28).
- **States to design:** loading, empty, list, error loading, offline (spec 000 AC-44). Later: zero quantity, validation errors on manual changes.
- The UI language is Italian (spec 000 R13). Product names are shown as in the Starter catalog (spec 001).

## 7. Non-functional requirements
- **Data integrity:** a confirmed Receipt is reflected in the Pantry exactly once (AC-13, AC-14, AC-34 to AC-36, R4), including under repeated or simultaneous confirmation requests and repeated extractions.
- **Accepted risk (user, 2026-12-15, spec 002 Q17):** in the MVP an automatically confirmed Receipt cannot be reopened, so a wrong automatic link or quantity stays in the Pantry until reopening (AC-29, AC-30) and manual changes (AC-24 to AC-26) arrive in the later phase.
- **Performance:** the Pantry list (up to a few hundred items) opens within 1 second in 95% of cases on a normal mobile connection. Confirming a Receipt is not noticeably slower than before this feature.
- **Security and privacy:** a Pantry is visible only to its owner (AC-3, AC-4) and is deleted with the account (AC-33). No Pantry data is sent to external services.
- **Auditability:** from the MVP the system knows what each confirmed Receipt added (needed by AC-13, AC-30, AC-31); it is shown to the User from the later phase (AC-22).
- **Accessibility:** the "include quantità stimate" and "esaurito" labels are given as text, not only as colour.
- **Localisation:** quantities are shown in Italian format with a decimal comma (`1,5 kg`).

## 8. Out of scope
- **Weekly meal plan** and taking quantities out of the Pantry for planned meals: a future spec. It will reuse the "take out" behaviour of AC-24 and R5.
- Expiry dates, best-before alerts and FIFO by purchase date.
- Low-stock alerts, minimum quantities and shopping lists generated from the Pantry.
- Adding to the Pantry items that are not Catalog products, or adding products by hand without a Receipt.
- Converting between units that cannot be converted by spec 001 R4 (e.g. pieces to kg, kg to l).
- Several pantries per User (e.g. fridge, cellar, second home) and sharing a Pantry between Users or households.
- Barcode scanning.
- Linking Receipt lines to Catalog products, automatically or by hand, and confirming Receipts automatically: these belong to spec 002 (AC-13, AC-15, AC-27, AC-51 to AC-71, R15, R16). This spec only uses the links and the confirmations; its MVP depends on spec 002's automatic matching and Automatic confirmation (section 1, section 10).
- Retrying the Pantry update in the background when an Automatic confirmation cannot update it (AC-35: the Receipt goes to `to review` instead).
- Adding Receipts confirmed before this feature's release (no backfill, R9).
- Blocking or warning during review about lines that will not be added to the Pantry (e.g. a unit different from the product's). They are left out silently (R2, AC-11); the later phase only explains it on the confirmed Receipt (AC-23).
- Updating the Pantry in the background after confirmation (R4).
- Removing finished items automatically, or hiding them behind a filter (R10).

## 9. Open questions
<!-- Must be empty before status = approved. -->
None.

Resolved 2026-12-15 with the user (the suggested default each time): Q1, first answered as "spec 002 AC-27 (manual linking) moves into spec 002's MVP as a prerequisite", then replaced by Q12 below. Q2, estimated quantities are added and labelled (AC-12, R2, R6). Q3, confirmation and the Pantry update are all or nothing (AC-14, R4). Q4, no backfill (AC-16, R9). Q5, lines with a unit different from the product's are left out silently, explained on the Receipt in the later phase (AC-11, AC-23, R2). Q6, reopening leaves the Pantry unchanged until the Receipt is confirmed again, which applies the difference (AC-29, AC-30, R3). Q7, deleting a confirmed Receipt subtracts what it added, never below 0 (AC-31, R5). Q8, an item at 0 is kept as "esaurito" (AC-28, R10). Q9, the MVP / later split is confirmed as proposed (section 4, section 10). Q10, an item whose product becomes unavailable stays unchanged and visible (AC-32, R10). Section 8 lists the options not chosen.

Resolved 2026-12-15 with the user, after the request for automatic matching and Automatic confirmation in spec 002 (spec 002 Q10 to Q19): Q11, if the Pantry cannot be updated at an Automatic confirmation, the Receipt goes to `to review` with the Pantry unchanged (AC-35, R4). Q12, this spec's MVP depends on spec 002's automatic matching and Automatic confirmation, and manual linking (spec 002 AC-27) is later (section 1, section 10). The status stays `draft` until the user approves the spec again.

## 10. Traceability
The Phase column records the delivery split confirmed by the user on 2026-12-15.

**MVP dependency (blocking):** spec 002's automatic matching (AC-51 to AC-54, AC-56, AC-69 to AC-71, R15) and Automatic confirmation (AC-57, AC-58, AC-60 to AC-64, R16) must be delivered before this spec's MVP can ship. Without automatic matching no line is linked and AC-6 to AC-12 never add anything. Spec 002 AC-27 (manual linking) is not a dependency of this MVP (Q12).

| AC | Phase | Depends on |
|---|---|---|
| AC-1 to AC-3 | MVP | spec 000 AC-11, spec 002 AC-6, AC-7 |
| AC-4 | MVP (view); later (change, with AC-24 to AC-26) | |
| AC-5 | later | spec 001 AC-43 (phase 2) |
| AC-6 to AC-17 | MVP | spec 002 AC-30; spec 002 automatic matching (blocking, see above) |
| AC-18, AC-19 | MVP | |
| AC-20 to AC-28 | later | AC-23: spec 002 AC-44 |
| AC-29, AC-30 | later | spec 002 AC-34 |
| AC-31 | later | spec 002 AC-45 |
| AC-32 | later | spec 001 AC-48 (phase 2) |
| AC-33 | MVP | spec 000 AC-39 (extends the data it deletes) |
| AC-34 to AC-36 | MVP (added 2026-12-15) | spec 002 AC-57, AC-60, AC-61 |

| Rule | Phase |
|---|---|
| R1, R2, R4, R6, R7, R8, R9 | MVP |
| R3 | MVP (added once per confirmation); later (reopen, delete) |
| R5 | MVP (no quantity is ever negative); later (subtractions) |
| R10 | later (with AC-28 and AC-32) |

**Effect on other specs (amended 2026-12-15, on approval):** spec 000 AC-39 and R9 must list the Pantry among the data deleted with the account. Spec 002 section 8 lists "linking purchased items to a pantry" as out of scope and should point to this spec. Spec 002 AC-27 moved into spec 002's MVP; on the same day, spec 002 was amended again with automatic matching and Automatic confirmation, and AC-27 went back to later (spec 002 changelog 2026-12-15).

## 11. Changelog
- 2026-12-15: created (draft) from the user's idea; MVP/later split proposed; open questions Q1 to Q10.
- 2026-12-15: Open questions Q1 to Q10 answered by the user, each with the suggested default (status stays draft for the user's review; no AC reworded or renumbered). Section 1 and section 10 record the blocking MVP dependency on spec 002 AC-27 moving into spec 002's MVP. R2 and R4 state the answers to Q2, Q3 and Q5, and new R10 states those to Q8 and Q10. Section 4 records the split as confirmed, and section 8 lists the options not chosen. Section 9 emptied. Specs 000 and 002 will be amended after this spec is approved.
- 2026-12-15: Approved by the user. Spec 000 (AC-39, R9: the Pantry is deleted with the account) and spec 002 (AC-27 moved into the MVP; section 8 points to this spec) amended the same day.
- 2026-12-15: Back to draft after the user's request for automatic matching and Automatic confirmation in spec 002 (proposed there as AC-51 to AC-68, Q10 to Q19). Proposed: new AC-34 to AC-36 (the Pantry is filled on Automatic confirmation too, all or nothing, only once), notes on AC-6, R4, section 1, section 8 (automatic matching no longer out of scope of the product) and section 10 (MVP dependency moves from spec 002 AC-27 to automatic matching). Open questions Q11 and Q12 added; Q1's resolution marked as proposed to change. No AC renumbered.
- 2026-12-15: Q11 and Q12 answered by the user (suggested defaults), together with spec 002 Q10 to Q19; "proposed" markers dropped (status stays draft until the user approves the spec again). The MVP depends on spec 002's automatic matching (backend text matching) and Automatic confirmation instead of manual linking (spec 002 AC-27, now later): section 1, Depends on, section 10 and Q1's resolution updated. AC-34 to AC-36 decided (AC-35: the Receipt goes to `to review` if the Pantry cannot be updated at an Automatic confirmation); R4, section 2, section 6 and section 8 updated; accepted risk recorded in section 7 (no reopening of automatically confirmed Receipts in the MVP). Section 9 emptied.
- 2026-12-15: Approved again by the user, with the MVP depending on spec 002's automatic matching and Automatic confirmation.
