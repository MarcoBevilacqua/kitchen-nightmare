---
id: 001
title: Reference prices
status: approved            # draft | approved | planned | in-progress | done | rejected
owner: TBD
created: 2026-12-07
updated: 2026-12-07
related: ["000", "002", "003"]  # other spec ids
---

# Reference prices

**Depends on:** 000 (Mobile app authentication): Guest, Verified User ("User (authenticated, email verified)"), Session and the Login screen.
**Used by:** 002 (Grocery receipt extraction) uses the Effective reference price to estimate quantities. 003 (Learned prices) updates Overrides and Personal reference prices.

## 1. Problem & goal
Grocery receipts often leave out the quantity of an item (e.g. `patate gialle 1,50`). To estimate how much was bought, the application needs an average price per unit for each item, called a Reference price. Users should not have to type a list of prices before they can start, so the application ships with a shared Starter catalog imported from a public Italian price source. Prices vary by shop and region, so each User can override any shared price for themselves, or add personal prices for items that are not in the catalog, without affecting other Users.

The original idea that led to this feature is quoted in spec 002, section 1.

## 2. Users & roles
- **User** (authenticated, email verified): sees the shared Reference prices, creates Personal reference prices and overrides shared ones for themselves.
- **Guest** (not authenticated): has no access to any part of this feature.
- **Operator** (person who deploys and runs the application): runs the Starter catalog import from a dataset file. This is not a role inside the application and has no screen.
- No admin role is introduced. The Starter catalog changes only through the Starter catalog import (R2). Every Personal reference price and Override belongs to exactly one User.

## 3. User stories
- **US-1** As a User, I want a ready-made list of average prices that I can override with my own, so that estimates work from day one and reflect the shops I use.

## 4. Acceptance criteria

### Access
- **AC-1** When a Guest tries to reach any Reference price screen or feature, the system shall refuse the request as "not signed in" and return no data, and the app shall show the Login screen (spec 000 AC-11).

### Personal reference prices and Overrides
- **AC-2** When a User creates a Personal reference price with a name, a unit (kg, l or piece) and an average price per unit greater than zero, the system shall save it as visible and usable only by that User.
- **AC-3** If a User submits a Personal reference price or an Override with an empty name (personal only), a unit not in the allowed list (personal only), or a price that is zero, negative or not numeric, then the system shall reject it and show a validation message for each invalid field.
- **AC-4** If a User submits a Personal reference price whose name and unit match one of their own Personal reference prices or a shared Reference price (case-insensitive), then the system shall reject it as a duplicate. For a matching shared entry, the message shall suggest overriding it instead.
- **AC-5** When a User opens the Reference price list, the system shall show every shared Reference price and every one of the User's Personal reference prices. Each entry shall be labelled "shared", "personal" or "overridden". Overridden entries shall show both the shared price and the User's price. While the User has no Personal reference prices or Overrides, the system shall also show a hint that they can add their own prices or override shared ones.
- **AC-6** When a newly registered User opens the Reference price list for the first time, the system shall show all the Starter catalog entries, with no setup needed.
- **AC-7** When a User sets an Override with a price greater than zero on a shared Reference price, the system shall use that price for all of that User's estimates linked to the entry, and shall not change the price that other Users see.
- **AC-8** When a User removes their Override on a shared Reference price, the system shall go back to using the shared price for that User's estimates.
- **AC-9** When a User views a shared Reference price, the system shall show its source name and reference date.

### Starter catalog import
- **AC-10** When the Operator runs the Starter catalog import with a dataset file from the chosen public Italian price source, the system shall create one shared Reference price per usable source row, each recording the source name and the source's reference date.
- **AC-11** When the Starter catalog import reads a row whose unit of measure is a variant of kg, l or piece (e.g. g, hg, cl, ml, "per 100 g", "cad."), the system shall convert both unit and price so the entry is stored per kg, per l or per piece.
- **AC-12** If a source row's unit of measure cannot be mapped to kg, l or piece, or its price is missing or not positive, then the Starter catalog import shall skip that row. At the end, it shall report the number of rows imported and skipped and list each skipped row with the reason.
- **AC-13** When the Starter catalog import is run again with the same file, the system shall not create duplicate shared Reference prices (same name and unit, case-insensitive), and shall leave every User's Overrides and Personal reference prices unchanged.
- **AC-14** When the Starter catalog import is run with a newer file, the system shall update the price, source name and reference date of each shared Reference price that matches a source row by name and unit (case-insensitive). It shall add rows with no match as new shared entries, keep shared entries missing from the new file unchanged, and leave every User's Overrides and Personal reference prices unchanged, except for the conversions described in AC-15.
- **AC-15** When the Starter catalog import (first run or later) creates a new shared Reference price with the same name and unit (case-insensitive) as a User's existing Personal reference price, the system shall convert that Personal reference price into the User's Override of the new shared entry. The price shall move to the Override, so the User's Effective reference price stays the same. The system shall not change any other User's prices, and the import report shall include the number of conversions. The links that also move with the conversion are covered by spec 002 AC-41 (remembered description links and links from receipt lines) and spec 003 AC-8 (Learned price state).

### Authorization
- **AC-16** If a User tries to view, edit or delete another User's Personal reference price, Override or Learned price, then the system shall deny access.
- **AC-17** If a User tries to edit or delete a shared Reference price, then the system shall deny the change. The User may only add, change or remove their own Override on it.

## 5. Business rules & data
**Entities (conceptual):**
- **Reference price**: name (e.g. "patate gialle"), unit (kg, l or piece) and average price per unit in EUR. It is either **shared** (from the Starter catalog, the same for everyone, with a source name and reference date) or **personal** (created by and visible to one User).
- **Override**: one User's own price for one shared Reference price. It is either set by hand or produced as a Learned price (spec 003).

**Rules:**
- R1. **Effective reference price** for a User = their Override if one exists, otherwise the shared price, or for a Personal reference price, its own price. Shared Reference prices come only from the Starter catalog. Users cannot edit or delete shared entries.
- R2. The **Starter catalog** is imported from a dataset file published by a public Italian price source. The source must publish average consumer prices in EUR per unit of measure (e.g. a public price observatory dataset), and its licence must allow reuse. Sources that only publish index numbers (relative price changes) are not allowed. The concrete source is chosen during planning. Each shared entry records the source name and the source's reference date. The import is run by the Operator. Running it again creates no duplicates (AC-13). A newer file updates matching entries and never touches existing Overrides (AC-14). Periodic refresh from the source belongs to the future external price API spec.
- R3. A shared entry and a Personal reference price of the same User never coexist with the same name and unit. Users are stopped from creating one (AC-4). If an import creates a shared entry that matches a User's Personal reference price, that personal entry is converted into the User's Override of the new shared entry, carrying over its price, Learned price state and links, so the User's Effective reference price does not change (AC-15, spec 002 AC-41, spec 003 AC-8).
- R4. Units are kg, l and piece. Quantities read in g are converted to kg, and quantities in cl or ml are converted to l. This rule is shared with specs 002 and 003.

## 6. UX notes
- **Reference prices screen (mobile app):** one list combining shared and personal entries with "shared", "personal" and "overridden" badges. Overridden entries show both prices. Spec 003 adds whether the User's price was entered by hand or learned. Shared entries show their source name and reference date (AC-9). Actions: add a personal price, set or remove an Override. There are no edit or delete actions on shared entries.
- Mobile screen patterns: a scrollable list with text badges, a confirmation dialog for removing an Override, and an inline hint for the empty state (AC-5).
- The UI language follows the app's language (Italian only in v1, spec 000 R13).

## 7. Non-functional requirements
- **Security and privacy:** Personal reference prices and Overrides are visible only to their owner (AC-16). Shared entries cannot be changed by Users (AC-17).
- **Auditability:** every shared entry records its source name and reference date (AC-10). The import reports what it imported, skipped and converted (AC-12, AC-15).
- **Accessibility:** the "shared", "personal" and "overridden" labels are given as text, not only as colour.
- **Localisation:** decimal commas and the € symbol are accepted on input and shown in Italian format (e.g. `1,50 €`).

## 8. Out of scope
- Getting reference prices from an external price API, including periodic refresh of the Starter catalog from its source. This is deferred to a future spec, and will feed the shared list only.
- A screen for editing the shared Starter catalog, or for running the import. The catalog changes only through the Operator's file import (R2).
- Uploading receipts, extracting lines and estimating quantities from Reference prices: see spec 002.
- Updating a User's prices automatically from their confirmed purchases (Learned prices): see spec 003.

## 9. Open questions
<!-- Must be empty before status = approved. -->
None.

## 10. Traceability
Original ids refer to the combined spec `001-grocery-receipt-extraction` before the split.

| New AC | Original AC | Note |
|---|---|---|
| AC-1 | AC-6 | split: Reference price screens only (receipt screens are in spec 002 AC-6) |
| AC-2 | AC-34 | |
| AC-3 | AC-35 | |
| AC-4 | AC-36 | |
| AC-5 | AC-39 | |
| AC-6 | AC-51 | |
| AC-7 | AC-52 | |
| AC-8 | AC-53 | |
| AC-9 | AC-71 | |
| AC-10 | AC-67 | |
| AC-11 | AC-68 | |
| AC-12 | AC-69 | |
| AC-13 | AC-70 | |
| AC-14 | AC-72 | |
| AC-15 | AC-73 | split: conversion, price and report here; link transfer in spec 002 AC-41; Learned price state in spec 003 AC-8 |
| AC-16 | AC-45 | |
| AC-17 | AC-61 | |

| New rule | Original rule |
|---|---|
| R1 | R9 |
| R2 | R9a (plus the "periodic refresh" sentence that had ended up in R9b) |
| R3 | R9b |
| R4 | R12 |

## 11. Changelog
- 2026-12-07: created as part of combined spec 001-grocery-receipt-extraction (Q1–Q32 clarified with user)
- 2026-12-07: Split from combined spec 001-grocery-receipt-extraction; approved by user.
- 2026-12-07: Wording-only amendment for the mobile client (see spec 000); no behaviour change
