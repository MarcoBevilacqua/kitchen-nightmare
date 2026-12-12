---
id: 001
title: Reference prices
status: in-progress              # draft | approved | planned | in-progress | done | rejected
owner: TBD
created: 2026-12-07
updated: 2026-12-12
related: ["000", "002", "003"]  # other spec ids
---

# Reference prices

**Depends on:** 000 (Mobile app authentication): Guest, Verified User ("User (authenticated, email verified)"), Session, the Login screen, registration (spec 000 AC-1, AC-2), the Profile screen (spec 000 AC-31), sign-out and Account deletion.
**Extends:** spec 000 with a required Province: chosen at registration (AC-27 to AC-29), shown and changeable in the Profile (AC-30 to AC-32), and required before an existing account can use the app (AC-42 to AC-44).
**Used by:** 002 (Grocery receipt extraction) links receipt lines to Catalog products and uses the Effective reference price to estimate quantities. 003 (Learned prices) sets the User's Override on a Catalog product.

## 1. Problem & goal
Grocery receipts often leave out the quantity of an item (e.g. `patate gialle 1,50`). To estimate how much was bought, the application needs an average price per unit for each item, called a Reference price. Users should not have to type a list of prices before they can start, so the application ships with a Starter catalog imported from the public price survey of the Italian Ministry of Enterprises (MIMIT "Osservatorio prezzi e tariffe", consumer goods). That survey publishes, every month and for each province, the average, lowest and highest price of each product, so a User sees the prices of their own province. Where their province has no price for a product, the price of Roma is used instead and labelled as such. Prices still vary by shop, so each User can set their own price (an Override) for any catalog product without affecting other Users. Users do not add products of their own: the catalog is the same for everyone and changes only through the Operator's import. Every import is logged, so the Operator can see what each run changed or why it failed.

The original idea that led to this feature is quoted in spec 002, section 1.

## 2. Users & roles
- **User** (authenticated, email verified, with a Province): sees the Starter catalog with the Reference prices of their Province, sets, changes and removes their own Override on any Catalog product available to them, and changes their Province. A Verified User without a Province can only choose one, sign out or delete their account (AC-42 to AC-44). Users never see the import log (AC-54).
- **Guest** (not authenticated): has no access to the Reference prices. While registering, a Guest chooses a Province from the Province list (AC-27, AC-29).
- **Operator** (person who deploys and runs the application): runs the Starter catalog import from a dataset file and consults the log of Import runs (AC-49 to AC-53), outside the app through the Operator's command-line tools. This is not a role inside the application and has no screen.
- No admin role is introduced. The Starter catalog changes only through the Starter catalog import (R2). Users cannot create, edit or delete Catalog products or Reference prices. Every Override belongs to exactly one User.

## 3. User stories
- **US-1** As a User, I want a ready-made list of average prices for my province that I can override with my own, so that estimates work from day one and reflect the shops I use.
- **US-2** As a Guest registering, I want to choose my province, so that the prices I see are the ones of where I shop.
- **US-3** As a User who moved, I want to change my province without losing the prices I set or learned, so that estimates follow me.
- **US-4** As a User, I want to see the usual price range of a product and be warned when the price I type is outside it, so that I notice typing mistakes.
- **US-5** As the Operator, I want every import run recorded with its counts, skipped rows and failures, so that I can check what changed in the catalog and fix bad files.

## 4. Acceptance criteria

Delivery is split into an MVP and a phase 2 (decided 2026-12-12); the Phase column of section 10 says which phase delivers each AC. The wording of every AC is unchanged.

### Access
- **AC-1** When a Guest tries to reach any Reference price screen or feature, the system shall refuse the request as "not signed in" and return no data, and the app shall show the Login screen (spec 000 AC-11).

### Reference price list
- **AC-5** When a User opens the Reference price list, the system shall show every Catalog product available to them (AC-39) with its name, its unit and the price that applies: the Reference price of the User's Province, or the Roma price where there is none (AC-38). Each product on which the User has an Override shall be labelled "overridden" and show both the catalog price and the User's price.
- **AC-6** When a newly registered User opens the Reference price list for the first time, the system shall show the Catalog products available to them with the Reference prices of the Province chosen at registration (or the Roma price where that Province has none), with no further setup needed.
- **AC-9** When a User views a Catalog product, the system shall show, for the catalog price that applies to them (their Province's or the Roma price), "Fonte: " followed by its source name (e.g. "Fonte: MIMIT – Osservatorio prezzi e tariffe"), its reference date as month and year (e.g. "ottobre 2026") and, when available, its price range from lowest to highest price.
- ~~**AC-18**~~ Replaced 2026-12-11 by AC-38 (Roma price instead of a national average).
- **AC-19** While no Catalog product is available to the User, the system shall show the Reference price list empty, with a message that no reference prices are available yet.
- **AC-20** While a User has no Overrides, the system shall show, together with the list, a hint that they can set their own price on any product.
- **AC-38** If the User's Province has no Reference price for a Catalog product and Roma (ISTAT code 058) has one, then the system shall use Roma's Reference price for the User's estimates and shall label it "prezzo di Roma" wherever that price is shown.
- **AC-39** If neither the User's Province nor Roma has a Reference price for a Catalog product, then the system shall not show that product to the User, except as described in AC-45.
- **AC-46** When a User opens the Reference price list, the system shall group the products by category under fixed Italian names: "Ortofrutta" for source code `orto`, "Alimentari" for `altri_alim`, "Prodotti ittici" for `ittici`, and "Altro" for any other code.
- **AC-47** When a User types in the name filter of the Reference price list, the system shall show only the products whose name contains the typed text, ignoring upper and lower case. If no product matches, then the system shall show a "no product matches" message.

### Overrides
- ~~**AC-2**~~ Removed 2026-12-11: Personal reference prices no longer exist.
- **AC-3** If a User submits an Override with a price that is empty, zero, negative or not numeric, then the system shall reject it, show a validation message on the price, and keep the User's previous price for that product.
- ~~**AC-4**~~ Removed 2026-12-11: duplicate check for Personal reference prices no longer needed.
- **AC-7** When a User sets an Override with a price greater than zero on a Catalog product, the system shall use that price for all of that User's estimates linked to that product, whatever the User's Province, and shall not change the prices that other Users see.
- **AC-8** When a User removes their Override on a Catalog product, the system shall go back to using the Reference price of the User's Province for that product, or the Roma price where the Province has none (AC-38).
- **AC-21** If a User enters an Override price below the lowest or above the highest price of the range shown for that product (AC-9), then the app shall warn that the price is outside the usual range, show the range, and save the Override only if the User confirms. A price equal to the lowest or highest price is inside the range. If the product has no price range, then the app shall show no warning.

### Starter catalog import
- **AC-10** When the Operator runs the Starter catalog import with a file in the MIMIT "Osservatorio prezzi e tariffe" layout and a source name, the system shall, for each usable row, record the Catalog product (if it is new) with its category, and record that product's Reference price for the row's Province with the average, lowest and highest price, the reference date (the row's year and month) and the source name. The import shall use only the fields `year`, `month`, `category`, `province_istat`, `product`, `price_min`, `price_max` and `price_avg`, and ignore all other fields.
- **AC-11** When the import reads a product name that ends with a unit suffix in brackets with one of the accepted unit spellings (R4), e.g. "Patate Comuni Lunghe (1000 Gr)", the system shall record the product name without the suffix ("Patate Comuni Lunghe") and convert the average, lowest and highest prices so that they are per kg, per l or per piece. Examples: "(1000 Gr)" at 1,20 € gives 1,20 €/kg; "(500 Gr)" at 1,00 € gives 2,00 €/kg; "(1 Kg)" at 2,00 € gives 2,00 €/kg; "(750 Ml)" at 3,00 € gives 4,00 €/l; "(1 Lt)" at 0,90 € gives 0,90 €/l; "(6 Pz)" at 1,80 € gives 0,30 € per piece.
- **AC-12** The import shall skip a row and give the reason "unit not recognised" if the row has no unit suffix or uses a unit spelling that is not accepted (R4). It shall also skip a row if the average price is missing, not numeric or not positive, the product name is empty, the province code is not in the Province list, or the year and month do not form a valid month. It shall skip a row with the reason "price out of range" if its average price, converted per kg, per l or per piece (AC-11), rounds to zero at four decimals or reaches 100 000 €. At the end, it shall report the number of rows imported, imported with a warning (AC-24) and skipped, and list each skipped row with its line number, product, province code and reason. The report shown at the end of the run and the stored Import run record (AC-49, AC-50) shall contain the same counts and the same rows.
- **AC-13** When the import is run again with the same file, the system shall create no duplicate Catalog products and no second Reference price for the same product and Province, and shall leave every User's Overrides and Learned prices unchanged. Two products are the same when their units are equal and their names (without the unit suffix) are equal ignoring upper and lower case, spaces before, after or repeated inside the name, and how accented letters are encoded; "caffe" and "caffè" stay different (R5).
- **AC-14** When the import is run with a newer file, the system shall update the average, lowest and highest price, source name and reference date of each Reference price whose product and Province match a row; add the Catalog products and provincial Reference prices of rows with no match; keep unchanged, with their own older reference date, the Reference prices of products and Provinces that the file does not contain; and leave every User's Overrides and Learned prices unchanged.
- ~~**AC-15**~~ Removed 2026-12-11: no Personal reference prices to convert into Overrides.
- **AC-22** When the import reads a row whose reference date is older than that of the Reference price already held for the same product and Province, the system shall still replace that Reference price with the row's values (R8).
- **AC-23** If a file holds more than one row for the same product (R5) and Province, then the import shall apply only the row with the latest month, and among rows of that month only the first one, and shall skip the others with the reason "duplicate row" or "older month in the same file".
- **AC-24** If a row's lowest or highest price is missing, not numeric or not positive, or the lowest price is above the average or the highest price below it, then the import shall import the row's average price without a price range and list the row in the report as a warning.
- **AC-25** When the Operator runs the import with a source name other than the MIMIT one, the system shall import the file in the same way and record that source name on the Reference prices it creates or updates.
- ~~**AC-26**~~ Removed 2026-12-11: no national average is computed; the Roma price replaces it (AC-38, R11).
- ~~**AC-41**~~ Removed 2026-12-12: the fallback is always Roma and cannot be configured (AC-38, R11).

### Import log
- **AC-49** When a Starter catalog import run ends, whether it completed or failed, the system shall keep an Import run record with: start and end date and time, file name, source name, outcome (`completed` or `failed`, with the failure message for a failed run), total rows read, rows imported, rows imported with a warning, rows skipped, Catalog products created, and Reference prices created, updated and unchanged.
- **AC-50** When an import run skips a row or imports it with a warning, the system shall record that row in the Import run record with its line number, product, province code and reason, using the same reasons as AC-12, AC-23 and AC-24.
- **AC-51** If an import run cannot complete (e.g. the file is missing or unreadable, a required field is missing from the file, or an unexpected error occurs), then the system shall leave every Catalog product and Reference price exactly as it was before the run, and shall keep the run's record with outcome `failed`, the failure message, and no Catalog products or Reference prices created or updated.
- **AC-52** When the Operator asks for the list of Import runs, the system shall show every recorded run, most recent first, each with start date and time, file name, source name, outcome and the counts of AC-49. While no run has been recorded, the system shall show the message "no import runs yet".
- **AC-53** When the Operator asks for the detail of one Import run, the system shall show all of its data (AC-49) and every skipped or warning row (AC-50). If the requested run does not exist, then the system shall show a "run not found" message.
- **AC-54** If a User or a Guest tries to reach the Import runs, then the system shall refuse the request and reveal neither the runs nor whether any exist. The app shall have no screen for them.
- **AC-55** If the Operator starts the Starter catalog import while another import run is still running, then the system shall refuse the new run before reading its file, change no catalog data, and record it as an Import run with outcome `failed` and the message "another import is running".

### Province
- **AC-27** When a Guest registers as described in spec 000 AC-1 and chooses a Province from the Province list, the system shall create the User with that Province, in addition to everything spec 000 AC-1 does.
- **AC-28** If a Guest submits the registration with no Province, or with a Province that is not in the Province list, then the system shall reject it with a validation message on the Province (together with any other message of spec 000 AC-2), create no User and send no email.
- **AC-29** When the Create account screen, the Choose province screen or the change-Province action is opened, the system shall provide the Province list, each Province shown by name and identified by its ISTAT code, sorted by name, to a Guest as well as to a signed-in User.
- **AC-30** When a Verified User opens the Profile screen, the app shall show their Province with an action to change it.
- **AC-31** When a Verified User changes their Province to another Province in the Province list, the system shall save it without asking for the password, and from then on shall show the Reference prices of the new Province (or the Roma price where it has none) and use them for that User's estimates.
- **AC-32** If a Verified User submits a Province change with no Province, or with a Province that is not in the Province list, then the system shall reject it with a validation message and keep the current Province.
- **AC-33** When a User changes their Province, the system shall keep all their Overrides and Learned prices unchanged, still applying to the same Catalog products.
- **AC-34** When a User changes their Province, the system shall treat each resulting change of their Effective reference price like any other such change: Receipts in status `confirmed` stay unchanged, and estimated quantities on Receipts in status `to review` are recomputed (spec 002 AC-39, AC-40).
- ~~**AC-35**~~ Removed 2026-12-11: every account must have a Province (AC-42 to AC-44); there is no "no Province" state with national prices.
- ~~**AC-36**~~ Removed 2026-12-11: the skippable prompt is replaced by the required Choose province screen (AC-42).
- **AC-42** When a Verified User whose account has no Province (an account created before this change) signs in, opens the app with a Session, or verifies their email address, the app shall show only the Choose province screen, with no option to skip and with the actions to sign out and to delete the account.
- **AC-43** While a Verified User has no Province, the system shall refuse every feature of specs 001–003 and every profile change of spec 000 other than signing out and deleting the account, and the app shall show the Choose province screen.
- **AC-44** When a Verified User without a Province chooses a Province from the Province list on the Choose province screen, the system shall save it and the app shall show the home screen. If no Province or a Province not in the list is submitted, then the system shall reject it with a validation message and keep the User on the Choose province screen.

### Products not available to a User
- **AC-40** If a User tries to set an Override on, or link a receipt line to, a Catalog product that is not available to them (AC-39), then the system shall reject it as not found and save nothing.
- **AC-45** If a User already has an Override on a Catalog product that is no longer available to them after a Province change, then the system shall keep showing that product with the User's price and keep using that price for their estimates, and shall still let them change the Override. When they remove it, the product shall stop being shown (AC-39) (Q1).
- **AC-48** When a Catalog product without an Override becomes unavailable to a User after a Province change, the system shall set the lines linked to it on that User's Receipts in status `to review` whose Quantity source is `estimated` to Quantity source `unknown` with an empty quantity. It shall leave Receipts in status `confirmed` and lines with an `explicit` or `user-entered` quantity unchanged, and shall keep the User's remembered description links without applying them while the product is unavailable (Q1).

### Authorization
- **AC-16** If a User tries to view, set, change or remove another User's Override or Learned price, then the system shall deny access and shall not reveal whether it exists.
- **AC-17** If a User tries to create, edit or delete a Catalog product or a Reference price, then the system shall deny the change. The User may only set, change or remove their own Override on a Catalog product.
- **AC-37** If a User tries to set an Override on a product that is not in the Starter catalog, then the system shall reject it as not found and save nothing.

## 5. Business rules & data
**Entities (conceptual):**
- **Catalog product**: name (without the unit suffix, e.g. "Patate Comuni Lunghe"), unit (kg, l or piece) and category (source code, shown with a fixed Italian group name, AC-46). It belongs to the Starter catalog and is the same for every User.
- **Reference price**: the price of one Catalog product in one Province: average, lowest and highest price per unit in EUR (lowest and highest may be missing, AC-24), reference date (month and year) and source name.
- **Province**: an Italian province identified by its ISTAT code, with a name. Every User has exactly one; accounts created before this change must choose one before using the app (AC-42).
- **Override**: one User's own price for one Catalog product. It applies in every Province. It is either set by hand or produced as a Learned price (spec 003).
- **Import run**: one run of the Starter catalog import: start and end date and time, file name, source name, outcome (`completed` or `failed`, with failure message), row counts (read, imported, imported with a warning, skipped), counts of Catalog products created and of Reference prices created, updated and unchanged, and the list of skipped and warning rows (line number, product, province code, reason) (AC-49, AC-50).

**Rules:**
- R1. **Effective reference price** for a User and a Catalog product = their Override if one exists; otherwise the Reference price of the User's Province for that product; otherwise the Roma price (R11). If none of these exists, the product is not available to the User (AC-39, AC-40). Users cannot change Catalog products or Reference prices.
- R2. **Starter catalog source.** The Starter catalog is imported from files of the MIMIT "Osservatorio prezzi e tariffe", consumer goods ("beni e servizi di largo consumo", osservaprezzi.mise.gov.it). These files have one row per product, Province and month, with average consumer prices in EUR. Only the fields listed in AC-10 are used. Sources that only publish index numbers (relative price changes) are not allowed. The import is run by the Operator. It records the source name it is given and must not assume that MIMIT is the only source (AC-25), because a supplementary catalog file kept by the Operator will later go through the same import (section 8). Periodic refresh from the source belongs to the future external price API spec.
- ~~R3.~~ Removed 2026-12-11: Personal reference prices no longer exist.
- R4. **Units** are kg, l and piece. Quantities in g or hg are converted to kg, and quantities in cl or ml are converted to l. The import reads the unit from the bracketed suffix of the product name. The accepted spellings are "Gr", "G", "Hg" and "Kg" (weight), "Ml", "Cl", "Lt" and "L" (volume), and "Pz" and "Nr" (pieces), in any upper or lower case. Any other suffix makes the row skipped as "unit not recognised" (AC-11, AC-12). This rule is shared with specs 002 and 003.
- R5. **Product identity.** A Catalog product is identified by its name without the unit suffix together with its unit. Names are compared ignoring upper and lower case, spaces before, after or repeated inside the name, and how accented letters are encoded. Accented and unaccented letters stay different ("caffe" is not "caffè"). The import never removes a Catalog product.
- R6. **Province.** The Province list is the current official ISTAT list of Italian provinces, metropolitan cities and equivalent bodies, each identified by its ISTAT code (e.g. 072 Bari, 058 Roma). It is provided by the system and updated by the Operator when ISTAT changes it. Import rows whose province code is not in the list are skipped (AC-12). Every User must have a Province: it is required at registration (AC-27, AC-28), can be changed from the Profile without the password but never removed (AC-31, AC-32), and an account without one can do nothing but choose one, sign out or delete itself (AC-42 to AC-44). The User's own Province is the only Province that can be chosen, and Roma is the only fallback (R11). The Province only decides which catalog prices apply to the User. Overrides and Learned prices belong to the product, not to the Province (AC-33).
- ~~R7.~~ Removed 2026-12-11: no national average (replaced by R11).
- R8. **Import updates.** For each product and Province, the system holds one Reference price: the one from the last row applied, whether its month is newer or older than before (AC-14, AC-22). Products and Provinces that a file does not contain keep their Reference price and its own reference date, which is shown to the User (AC-9, AC-14). Within one file, the latest month wins and then the first row (AC-23). The import never changes Overrides or Learned prices, and it never removes a Reference price, so an import cannot make a product unavailable to a User. Earlier prices are not kept as a history. A run either applies all its usable rows or, if it fails, changes nothing (AC-51).
- R9. **Price range and plausibility.** The lowest and highest price of the applicable catalog price are shown as a range (AC-9). An Override strictly below the lowest or above the highest price triggers a warning that the User can confirm, and it is never blocked (AC-21). There is no extra margin. Learned prices (spec 003) never trigger this warning.
- R10. **Licence and attribution.** Every catalog price is shown with "Fonte: " and its source name and reference date, e.g. "Fonte: MIMIT – Osservatorio prezzi e tariffe, ottobre 2026" (AC-9). The Operator confirms the MIMIT licence before the first production import. This does not block the spec.
- R11. **Roma price.** Where the User's Province has no Reference price for a product, the Reference price of Roma (ISTAT 058) is used as it is (no averaging) and labelled "prezzo di Roma" (AC-38). Roma is fixed and cannot be changed by the Operator or by Users. A product priced neither in the User's Province nor in Roma is not available to that User: it is not shown and cannot be linked or overridden (AC-39, AC-40), except where the User already has an Override on it (AC-45).
- R12. **Import log.** Every import run is recorded, completed or failed (AC-49, AC-51). For each run, rows read = rows imported + rows imported with a warning + rows skipped, and Reference prices created + updated + unchanged = rows imported + rows imported with a warning. A Reference price counts as unchanged when the row's values equal those already held. The record and the report printed at the end of the run always agree (AC-12). Import run records are only for the Operator (AC-52 to AC-54) and are kept indefinitely in v1.

## 6. UX notes
- **Create account screen (spec 000):** a new required "Provincia" field: a searchable picker of the Province list by name (AC-27 to AC-29), with a validation message next to it (AC-28).
- **Choose province screen:** shown alone to a Verified User whose account has no Province (AC-42). It contains a short explanation ("Scegli la tua provincia per vedere i prezzi della tua zona"), the same searchable picker, a "Conferma" button, and the actions "Esci" (sign out) and "Elimina account". There is no skip and no back navigation into the app.
- **Profile screen (spec 000):** shows the Province with a "Cambia provincia" action, which opens the same picker. Before saving, the app explains that the catalog prices shown, and the estimates on Receipts still in review, will follow the new Province, and that the User's own prices are kept (AC-31, AC-33, AC-34).
- **Reference prices screen (mobile app):** a header with the User's Province and a name filter (AC-47), then the products grouped under "Ortofrutta", "Alimentari", "Prodotti ittici" and "Altro" (AC-46). Each entry shows the name, the unit, the price that applies with its range (e.g. "2,00 €/kg (1,40–3,00)"), the "prezzo di Roma" label when the Roma price applies (AC-38), and "Fonte: MIMIT – Osservatorio prezzi e tariffe, ottobre 2026" (AC-9). Overridden entries carry the "overridden" badge and show both prices. Spec 003 adds whether the User's price was entered by hand or learned. The only actions are to set, change or remove the Override. There are no actions to add, edit or delete products.
- **Override entry:** a price field per unit. If the price is out of range, a warning dialog shows the range and offers "Salva comunque" and "Correggi" (AC-21). Removing an Override asks for confirmation. If the product is only shown because of the Override (AC-45), the confirmation says that the product will disappear from the list.
- **Import log (Operator only, no app screen):** a list of runs, most recent first, with date and time, file, source, outcome and counts, and a detail view of one run with its skipped and warning rows (AC-52, AC-53).
- **States to design:** loading, empty catalog (AC-19), no Overrides hint (AC-20), filter with no match (AC-47), validation errors (AC-3, AC-28, AC-32, AC-44), out-of-range warning (AC-21), Choose province (AC-42), offline (spec 000 AC-44).
- Mobile screen patterns: a scrollable, grouped list with text badges and a filter field, a searchable picker for the Province, confirmation dialogs, and inline hints.
- The UI language follows the app's language (Italian only in v1, spec 000 R13). Product names are shown as in the source without the unit suffix (e.g. "Patate Comuni Lunghe").

## 7. Non-functional requirements
- **Security and privacy:** Overrides and Learned prices are visible only to their owner (AC-16). Users cannot change the Starter catalog (AC-17) and cannot reach the Import runs (AC-54). The Province is personal data of the User. It is shown only to them and is deleted with the account (spec 000 AC-39). Import run records hold no User data.
- **Auditability:** every Reference price records its source name and reference date (AC-10). Every import run, including failed ones, is recorded with its counts and its skipped and warning rows (AC-49 to AC-51, R12).
- **Reliability:** a failed import run leaves the catalog exactly as it was (AC-51).
- **Performance:** the Reference price list for the full catalog (a few hundred products) opens within 1 second in 95% of cases on a normal mobile connection, and the name filter updates as the User types.
- **Accessibility:** the "overridden" and "prezzo di Roma" labels are given as text, not only as colour. The out-of-range warning is announced to screen readers.
- **Localisation:** decimal commas and the € symbol are accepted on input and shown in Italian format (e.g. `1,50 €`). Reference dates are shown as Italian month and year.

## 8. Out of scope
- **Supplementary "house" catalog (future):** a file maintained by the Operator to fill products that MIMIT does not cover. It will go through the same import with its own source name (AC-25, R2). Its content and format are a later decision.
- Users adding products to the catalog, or keeping private products of their own. Items that are not in the catalog, or not available to the User, stay unlinked on receipts (spec 002 AC-14), and the User can type the quantity there.
- An average across provinces (national or regional), and any fallback Province other than Roma or a setting to change it (R11).
- Retention or clean-up of Import run records (kept indefinitely in v1, R12), and any app or web screen for the import log.
- Undoing an import run.
- Getting reference prices from an external price API, including periodic refresh of the Starter catalog from its source. This is deferred to a future spec, and will feed the Starter catalog only.
- A screen for editing the Starter catalog or for running the import. The catalog changes only through the Operator's file import (R2).
- Browsing or comparing the prices of other Provinces, and price history or trends over months.
- Detecting the Province automatically (e.g. from the phone's location).
- Prices per shop or chain.
- Uploading receipts, extracting lines and estimating quantities from Reference prices: see spec 002.
- Updating a User's prices automatically from their confirmed purchases (Learned prices): see spec 003.

## 9. Open questions
<!-- Must be empty before status = approved. -->

Resolved 2026-12-12 with the user: an import started while another is still running is refused before it reads the file, changes nothing, and is recorded as `failed` with the message "another import is running" (AC-55).

Resolved 2026-12-12 with the user: a product that becomes unavailable after a Province change stays visible and usable with the User's price while they have an Override on it; without one, estimated lines on Receipts in review become "quantity unknown", confirmed Receipts are unchanged and remembered links are kept but not applied (AC-45, AC-48).

Resolved 2026-12-11 with the user (former Q1–Q9): licence shown as "Fonte: …" with the date, and the Operator confirms the licence before the first production import (R10, AC-9). Province is mandatory for every account, with a required Choose province screen and no skip (AC-42 to AC-44, R6). An older provincial price is kept with its date (AC-14, R8). The fallback is Roma's price, not a national average, and products priced in neither Province are not available (AC-38 to AC-40, R11). Warning outside exactly the lowest–highest range (AC-21, R9). Accepted unit spellings are listed in R4, and other suffixes are skipped (AC-12). A missing or inconsistent range means the average is imported with a warning (AC-24). Fixed Italian category names and a name filter (AC-46, AC-47). Official ISTAT Province list maintained by the Operator (R6). Resolved 2026-12-12: the fallback is fixed to Roma, not configurable (AC-41 removed, R11). Every import run is logged (AC-49 to AC-54, R12).

## 10. Traceability
Original ids refer to the combined spec `001-grocery-receipt-extraction` before the split. The third column records the redesign of 2026-12-11 and 2026-12-12 (no Personal reference prices, MIMIT source, Province, Roma price, import log). The Phase column records the delivery split of 2026-12-12: the MVP (minimum working prototype) first, then phase 2 (plan.md, "MVP slice").

| AC | Original AC | 2026-12-11 / 2026-12-12 | Phase |
|---|---|---|---|
| AC-1 | AC-6 | unchanged | MVP |
| ~~AC-2~~ | AC-34 | removed (Personal reference prices) | — |
| AC-3 | AC-35 | reworded: Override price only | MVP |
| ~~AC-4~~ | AC-36 | removed (duplicate Personal reference prices) | — |
| AC-5 | AC-39 | reworded: available Catalog products with the Province price or the Roma price; hint moved to AC-20 | MVP |
| AC-6 | AC-51 | reworded: Province chosen at registration | MVP |
| AC-7 | AC-52 | reworded: Catalog product; applies in every Province | MVP |
| AC-8 | AC-53 | reworded: back to the Province price or the Roma price | MVP |
| AC-9 | AC-71 | extended: price range, "Fonte:" attribution | MVP (range shown; the out-of-range warning is AC-21) |
| AC-10 | AC-67 | reworded: MIMIT layout, per Province, fields used | MVP |
| AC-11 | AC-68 | reworded: unit from the name suffix, name without suffix, range converted too | MVP |
| AC-12 | AC-69 | extended: more skip reasons, warnings counted, report matches the Import run record | MVP (printed report); phase 2 (the stored Import run record it must match) |
| AC-13 | AC-70 | reworded: per product and Province; name matching from 2026-12-09 | MVP |
| AC-14 | AC-72 | reworded: per product and Province; no conversions; older prices keep their date | MVP |
| ~~AC-15~~ | AC-73 | removed (conversion of Personal reference prices) | — |
| AC-16 | AC-45 | reworded: Overrides and Learned prices only | MVP |
| AC-17 | AC-61 | reworded: no catalog changes, no new products | MVP |
| ~~AC-18~~ | — | new, then replaced by AC-38 (national average dropped) | — |
| AC-19 to AC-21 | — | new | phase 2 |
| AC-22 to AC-25 | — | new | MVP |
| ~~AC-26~~ | — | new, then removed (national average dropped) | — |
| AC-27 to AC-29 | — | new | MVP (AC-29: the Create account screen; the Choose province screen and the change-Province action come in phase 2) |
| AC-30 to AC-34 | — | new | phase 2 |
| ~~AC-35~~, ~~AC-36~~ | — | new, then replaced by AC-42 to AC-44 (Province mandatory) | — |
| AC-37 to AC-40 | — | new (AC-38, AC-39 reworded 2026-12-12: fixed Roma) | MVP |
| ~~AC-41~~ | — | new 2026-12-11, removed 2026-12-12 (no configurable fallback) | — |
| AC-42 to AC-46 | — | new (AC-45 reworded 2026-12-12: Province change only) | phase 2 |
| AC-47 | — | new | MVP |
| AC-48 | — | new (reworded 2026-12-12: Province change only) | phase 2 |
| AC-49 to AC-54 | — | new 2026-12-12 (import log) | phase 2 |
| AC-55 | — | new 2026-12-12 (import log) | MVP (refusal); phase 2 (the `failed` Import run record) |

| Rule | Original rule | 2026-12-11 / 2026-12-12 | Phase |
|---|---|---|---|
| R1 | R9 | reworded: Province price, then Roma price, else product not available | MVP |
| R2 | R9a (plus the "periodic refresh" sentence from R9b) | reworded: MIMIT, not the only source name | MVP |
| ~~R3~~ | R9b | removed | — |
| R4 | R12 | extended: hg, unit read from the name suffix, accepted spellings | MVP |
| R5 | — | new | MVP |
| R6 | — | new | MVP (Province required at registration); phase 2 (change, never removed, gate for accounts without one, official full list) |
| ~~R7~~ | — | new, then removed (national average dropped) | — |
| R8 | — | new (extended 2026-12-12: failed run changes nothing) | MVP |
| R9 | — | new | MVP (range shown); phase 2 (warning) |
| R10 | — | new | MVP |
| R11 | — | new; reworded 2026-12-12: fixed Roma, not configurable | MVP |
| R12 | — | new 2026-12-12 (import log) | phase 2 |

## 11. Changelog
- 2026-12-07: created as part of combined spec 001-grocery-receipt-extraction (Q1–Q32 clarified with user)
- 2026-12-07: Split from combined spec 001-grocery-receipt-extraction; approved by user.
- 2026-12-07: Wording-only amendment for the mobile client (see spec 000); no behaviour change
- 2026-12-08: Planned: plan.md and tasks.md written (status planned). Open technical questions Q1–Q5 in plan §9 (Q1 source dataset blocks only T11; Q2 own edit/delete of Personal reference prices).
- 2026-12-09: Plan questions answered by the user: Starter catalog = MIMIT Osservatorio prezzi e tariffe (licence and a real file to be confirmed before T11); Users can edit and delete their own Personal reference prices (UX notes); AC-4 name matching also ignores surrounding and repeated spaces and accent encoding; import keeps the first of duplicate rows in a file and applies files older than the stored reference date (plan §9).
- 2026-12-11: Redesign decided by the user; status back to draft (plan.md and tasks.md are obsolete). Personal reference prices removed (AC-2, AC-4, AC-15, R3); Users only set Overrides on Catalog products. Source fixed to MIMIT "Osservatorio prezzi e tariffe" files, one row per product, Province and month; unit read from the name suffix (AC-10, AC-11). Province chosen at registration and changeable in the Profile (extends spec 000); price range and out-of-range warning (AC-9, AC-21); import rules per product and Province (AC-12 to AC-14, AC-22 to AC-25). Specs 000, 002 and 003 amended accordingly.
- 2026-12-11: Open questions Q1–Q9 answered by the user (status stays draft). The Province is mandatory for every account: AC-35 and AC-36 are removed, a required Choose province screen is added for older accounts (AC-42 to AC-44), and AC-30 no longer has a "not set" state. The national average (AC-18, AC-26, R7) is replaced by a fallback Province price labelled "prezzo di Roma" (AC-38, AC-41, R11). Products priced in neither Province are not available to the User (AC-39, AC-40). Older provincial prices are kept with their date (AC-14, R8). Fixed Italian category names and a name filter (AC-46, AC-47). Accepted defaults applied to AC-9, AC-12, AC-21, AC-24, R4, R6, R9 and R10. New Q1 on products that become unavailable, with suggested default AC-45 and AC-48. Specs 000, 002, 003 and the glossary amended.
- 2026-12-12: Two more decisions by the user (status stays draft). (1) The fallback is always Roma (ISTAT 058), labelled "prezzo di Roma", and cannot be configured. AC-41 is removed. AC-17, AC-38, AC-39, AC-45, AC-48, R1 and R11 are reworded, and the "Fallback province" concept is dropped. (2) Import log: every import run, including failed ones, is recorded and can be consulted by the Operator only (AC-49 to AC-54, R12, Import run entity). AC-12 says the printed report matches the record, and R8 says a failed run changes nothing. Retention of the records is out of scope. New Q2 on concurrent runs. Specs 002, 003 and the glossary amended.
- 2026-12-12: Open question on products that become unavailable answered by the user: AC-45 and AC-48 confirmed as written.
- 2026-12-12: Concurrent imports answered by the user: a second run is refused and logged as failed (AC-55). No open questions left; awaiting the user's review and approval.
- 2026-12-12: Approved by the user.
- 2026-12-12: Planned for the redesign: plan.md (status draft) and tasks.md rewritten from scratch (T1–T24). Open technical questions Q1–Q8 in plan §9 (Q1 official ISTAT Province file blocks only T14; Q2 proposes a "price out of range" skip reason for AC-12; Q8 AC-34/AC-48 verified with spec 002).
- 2026-12-12: Plan approved by the user (plan.md status approved, db review folded in). AC-12 amended (plan Q2): a row whose converted average price rounds to zero or reaches 100 000 € is skipped with the reason "price out of range". A failed import run keeps only its failure message, with all counts 0 and no skipped or warning rows (plan Q3, consistent with AC-49 to AC-51). The official ISTAT Province list file will be provided by the user.
- 2026-12-12: Delivery split into an MVP and a phase 2, decided by the user (status stays planned; no AC reworded). MVP: AC-1, AC-3, AC-5 to AC-14, AC-16, AC-17, AC-22 to AC-25, AC-27 to AC-29, AC-37 to AC-40, AC-47, AC-55, and R1, R2, R4, R5, R8, R10, R11 (AC-9 and R9: range shown, no warning; AC-12: printed report without the stored record; AC-55: refusal without the record). Phase 2: AC-19 to AC-21, AC-30 to AC-34, AC-42 to AC-46, AC-48, AC-49 to AC-54, R12, and the remaining parts of AC-12, AC-29, AC-55, R6 and R9. Phase column added to section 10; plan.md "MVP slice" and tasks.md rewritten.
