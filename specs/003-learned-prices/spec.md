---
id: 003
title: Learned prices
status: approved            # draft | approved | planned | in-progress | done | rejected
owner: TBD
created: 2026-12-07
updated: 2026-12-11
related: ["000", "001", "002"]  # other spec ids
---

# Learned prices

**Depends on:** 000 (Mobile app authentication): Guest, Verified User ("User (authenticated, email verified)") and Account deletion. 001 (Reference prices): Catalog products, Overrides, the Effective reference price (spec 001 R1) and units (spec 001 R4). 002 (Grocery receipt extraction): confirmed, reopened and deleted Receipts, Receipt lines and the Quantity source (spec 002 R2).

## 1. Problem & goal
Quantity estimates (spec 002) are only as good as the Reference prices behind them (spec 001). A catalog price is a monthly average for a whole Province (or, where the Province has none, the price of Roma), and a price the User typed once soon goes out of date. Each confirmed Receipt already holds real purchases with a known quantity and price. This feature uses those purchases to keep each User's own price for an item up to date automatically. Estimates then get more accurate over time without extra work, and the Starter catalog and other Users' prices are never touched.

The original idea that led to this feature is quoted in spec 002, section 1.

## 2. Users & roles
- **User** (authenticated, email verified): their own Overrides on Catalog products are set and updated from the Receipts they confirm. There are no new screens or actions beyond those in specs 001 and 002.
- **Guest**: no access (see spec 000 AC-11, spec 001 AC-1 and spec 002 AC-6).

## 3. User stories
- **US-1** As a User, I want my own prices to update from the purchases I confirm, so that estimates get more accurate over time without extra work.

## 4. Acceptance criteria
- **AC-1** When a User confirms a Receipt, then for each Catalog product linked to at least one of its lines with Quantity source `explicit` or `user-entered`, the system shall set that User's Learned price for the product to the quantity-weighted average unit price (total net price / total quantity) over all of that User's confirmed lines linked to it with those Quantity sources. The Learned price becomes the User's Override on that Catalog product, replacing an Override entered by hand (AC-6), and applies whatever the User's Province (spec 001 AC-33). Example: confirmed `patate gialle` purchases of 2 kg for €3,00 and 1 kg for €1,20 give €4,20 / 3 kg = €1,40/kg.
- **AC-2** When computing a Learned price, the system shall leave out lines whose Quantity source is `estimated` or `unknown`, and lines whose unit (after converting g or hg to kg and cl or ml to l) is not the Catalog product's unit.
- **AC-3** When a Learned price is computed, the system shall not change any Catalog product or Reference price of the Starter catalog, or any other User's prices.
- **AC-4** When a reopened Receipt is confirmed again, the system shall recompute the affected Learned prices using its lines as they are now, replacing what those lines contributed before. While the Receipt is reopened and not yet confirmed again, the system shall leave Learned prices unchanged.
- **AC-5** When a User deletes a Receipt in status `confirmed`, the system shall recompute the affected Learned prices without that Receipt's lines.
- **AC-6** When a User enters a price by hand for an Override, the system shall use that price until the next confirmation of a Receipt with a qualifying line (AC-1) for that Catalog product, which replaces it with the Learned price.
- **AC-7** If, after a Receipt is deleted or a reopened Receipt is confirmed again, none of the User's qualifying lines remain for a Catalog product, then the system shall remove the User's Override on that product, so that the Reference price of the User's Province, or the Roma price where the Province has none, applies again (spec 001 R1). If neither exists, the product stops being available to the User (spec 001 AC-39, AC-45).
- ~~**AC-8**~~ Removed 2026-12-11: Personal reference prices no longer exist, so there is no Learned price state to move on conversion (spec 001 AC-15 removed).

## 5. Business rules & data
**Rules from other specs used here:** Effective reference price (spec 001 R1), units and conversion (spec 001 R4), Overrides kept on a Province change (spec 001 R6, AC-33), Quantity source (spec 002 R2), reopening (spec 002 R10).

**Rules:**
- R1. **Learned price** = the average unit price of the User's confirmed lines linked to a Catalog product, using only lines with Quantity source `explicit` or `user-entered` and a matching unit. Estimated lines are always left out, so estimates cannot feed back into the prices they come from. A Learned price only ever becomes that User's own Override on the Catalog product. It never changes the Starter catalog. It is weighted by quantity: total net price / total quantity. It belongs to the product, not to the Province, so it is kept when the User changes Province (spec 001 AC-33).
- R2. The most recent event wins. A price entered by hand applies until the next confirmation with a qualifying line, and a Learned price applies until the User enters a price by hand. Reopening a Receipt changes nothing until it is confirmed again. Deleting a Receipt recomputes without its lines. If no qualifying lines remain, the Override is removed and the product falls back to the Reference price of the User's Province or the Roma price (AC-7).
- R3. A Learned price outside the catalog price range never triggers the out-of-range warning of spec 001 AC-21 (spec 001 R9).

## 6. UX notes
- **Reference prices list (spec 001):** overridden entries also say whether the User's price was entered by hand or learned.
- No new screens. Changes to Learned prices show up in the Reference price list (spec 001) and in recomputed estimates on Receipts still in review (spec 002 AC-40).

## 7. Non-functional requirements
- **Auditability:** the Reference price list shows whether a User's price was entered by hand or learned.
- **Privacy:** Learned prices are private to their User (spec 001 AC-16) and never change the Starter catalog or other Users' prices (AC-3).

## 8. Out of scope
- Changing the Starter catalog from Users' purchases. The catalog changes only through the Starter catalog import (spec 001) and, later, the external price API spec.
- Learning prices for items that are not in the Starter catalog. Those lines stay unlinked (spec 002 AC-14), so they never produce a Learned price.
- Pooling purchases across Users or households to compute prices.
- Managing Reference prices and Overrides by hand: see spec 001.
- Uploading, reviewing, confirming, reopening and deleting Receipts: see spec 002.

## 9. Open questions
<!-- Must be empty before status = approved. -->
None.

## 10. Traceability
Original ids refer to the combined spec `001-grocery-receipt-extraction` before the split.

| New AC | Original AC | Note |
|---|---|---|
| AC-1 | AC-54 | |
| AC-2 | AC-55 | |
| AC-3 | AC-56 | |
| AC-4 | AC-57 | |
| AC-5 | AC-58 | |
| AC-6 | AC-65 | |
| AC-7 | AC-66 | |
| ~~AC-8~~ | AC-73 | split: transfer of the Learned price state (conversion itself was spec 001 AC-15); removed 2026-12-11 |

| New rule | Original rule |
|---|---|
| R1 | R11 |
| R2 | R11a |
| R3 | — (new 2026-12-11) |

## 11. Changelog
- 2026-12-07: created as part of combined spec 001-grocery-receipt-extraction (Q1–Q32 clarified with user)
- 2026-12-07: Split from combined spec 001-grocery-receipt-extraction; approved by user.
- 2026-12-07: Wording-only amendment for the mobile client (see spec 000); no behaviour change
- 2026-12-11: Amended by the spec 001 redesign (status unchanged). A Learned price now always becomes the User's Override on a Catalog product (AC-1, AC-6, R1). AC-7 falls back to the Province price or the National average. Personal reference prices are removed everywhere, and AC-8 (conversion) is removed. Learned prices are kept on a Province change (R1). New R3: no out-of-range warning for Learned prices. Items not in the catalog never get a Learned price (section 8).
- 2026-12-11: Amended after the answers to spec 001's questions (status unchanged). "National average" is replaced by the Fallback province price (Roma by default) in section 1, AC-3, AC-7 and R2. AC-7 notes that a product with no price in either Province stops being available when its Override is removed (spec 001 AC-39, AC-45).
- 2026-12-12: Amended after spec 001's decisions of 2026-12-12 (status unchanged). The fallback is always Roma and cannot be configured: "Fallback province price" now reads "Roma price" in section 1, AC-7 and R2.
