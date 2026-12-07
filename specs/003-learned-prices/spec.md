---
id: 003
title: Learned prices
status: approved            # draft | approved | planned | in-progress | done | rejected
owner: TBD
created: 2026-12-07
updated: 2026-12-07
related: ["000", "001", "002"]  # other spec ids
---

# Learned prices

**Depends on:** 000 (Mobile app authentication): Guest, Verified User ("User (authenticated, email verified)") and Account deletion. 001 (Reference prices): Overrides, Personal reference prices, the Effective reference price (spec 001 R1) and units (spec 001 R4). 002 (Grocery receipt extraction): confirmed, reopened and deleted Receipts, Receipt lines and the Quantity source (spec 002 R2).

## 1. Problem & goal
Quantity estimates (spec 002) are only as good as the Reference prices behind them (spec 001). A shared catalog price is a national average, and a price the User typed once soon goes out of date. Each confirmed Receipt already holds real purchases with a known quantity and price. This feature uses those purchases to keep each User's own price for an item up to date automatically. Estimates then get more accurate over time without extra work, and the shared list and other Users' prices are never touched.

The original idea that led to this feature is quoted in spec 002, section 1.

## 2. Users & roles
- **User** (authenticated, email verified): their own Overrides and Personal reference prices are updated from the Receipts they confirm. There are no new screens or actions beyond those in specs 001 and 002.
- **Guest**: no access (see spec 000 AC-11, spec 001 AC-1 and spec 002 AC-6).

## 3. User stories
- **US-1** As a User, I want my own prices to update from the purchases I confirm, so that estimates get more accurate over time without extra work.

## 4. Acceptance criteria
- **AC-1** When a User confirms a Receipt, then for each Reference price linked to at least one of its lines with Quantity source `explicit` or `user-entered`, the system shall set that User's Learned price for the entry to the quantity-weighted average unit price (total net price / total quantity) over all of that User's confirmed lines linked to it with those Quantity sources. For a shared entry the Learned price becomes the User's Override; for a Personal reference price it replaces the entry's price, even if that price was entered by hand (AC-6). Example: confirmed `patate gialle` purchases of 2 kg for €3,00 and 1 kg for €1,20 give €4,20 / 3 kg = €1,40/kg.
- **AC-2** When computing a Learned price, the system shall leave out lines whose Quantity source is `estimated` or `unknown`, and lines whose unit (after converting g to kg and cl or ml to l) is not the Reference price's unit.
- **AC-3** When a Learned price is computed, the system shall not change any shared Reference price or any other User's prices.
- **AC-4** When a reopened Receipt is confirmed again, the system shall recompute the affected Learned prices using its lines as they are now, replacing what those lines contributed before. While the Receipt is reopened and not yet confirmed again, the system shall leave Learned prices unchanged.
- **AC-5** When a User deletes a Receipt in status `confirmed`, the system shall recompute the affected Learned prices without that Receipt's lines.
- **AC-6** When a User enters a price by hand for an Override or a Personal reference price, the system shall use that price until the next confirmation of a Receipt with a qualifying line (AC-1) for that entry, which replaces it with the Learned price.
- **AC-7** If, after a Receipt is deleted or a reopened Receipt is confirmed again, none of the User's qualifying lines remain for a Reference price, then the system shall remove the Learned value. For a shared entry it shall remove the User's Override so the shared price applies again. For a Personal reference price it shall go back to the last price the User entered by hand.
- **AC-8** When the Starter catalog import converts a User's Personal reference price into an Override (spec 001 AC-15), the system shall move its Learned price state, including the last price entered by hand, to the Override.

## 5. Business rules & data
**Rules from other specs used here:** Effective reference price (spec 001 R1), units and conversion (spec 001 R4), conversion of personal entries on import (spec 001 R3), Quantity source (spec 002 R2), reopening (spec 002 R10).

**Rules:**
- R1. **Learned price** = the average unit price of the User's confirmed lines linked to a Reference price, using only lines with Quantity source `explicit` or `user-entered` and a matching unit. Estimated lines are always left out, so estimates cannot feed back into the prices they come from. A Learned price only ever changes that User's own Override or Personal reference price, never a shared entry. It is weighted by quantity: total net price / total quantity.
- R2. The most recent event wins. A price entered by hand applies until the next confirmation with a qualifying line, and a Learned price applies until the User enters a price by hand. Reopening a Receipt changes nothing until it is confirmed again. Deleting a Receipt recomputes without its lines. If no qualifying lines remain, a shared entry falls back to the shared price and a personal entry falls back to the last price entered by hand.

## 6. UX notes
- **Reference prices list (spec 001):** overridden entries also say whether the User's price was entered by hand or learned.
- No new screens. Changes to Learned prices show up in the Reference price list (spec 001) and in recomputed estimates on Receipts still in review (spec 002 AC-40).

## 7. Non-functional requirements
- **Auditability:** the Reference price list shows whether a User's price was entered by hand or learned.
- **Privacy:** Learned prices are private to their User (spec 001 AC-16) and never change shared entries or other Users' prices (AC-3).

## 8. Out of scope
- Changing shared Reference prices from Users' purchases. The shared list changes only through the Starter catalog import (spec 001) and, later, the external price API spec.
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
| AC-8 | AC-73 | split: transfer of the Learned price state (conversion itself is spec 001 AC-15) |

| New rule | Original rule |
|---|---|
| R1 | R11 |
| R2 | R11a |

## 11. Changelog
- 2026-12-07: created as part of combined spec 001-grocery-receipt-extraction (Q1–Q32 clarified with user)
- 2026-12-07: Split from combined spec 001-grocery-receipt-extraction; approved by user.
- 2026-12-07: Wording-only amendment for the mobile client (see spec 000); no behaviour change
