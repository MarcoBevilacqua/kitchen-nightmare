# Glossary (ubiquitous language)

Terms used here must be used identically in specs, code (class/table names), and UI labels.
Agents: when a spec introduces a new domain term, add it here in the same change.

| Term | Definition | Code name | Notes |
|---|---|---|---|
| User | A person with a login to the application | `App\Models\User` / `users` | Provided by the starter kit (Fortify) |
| Receipt | An uploaded grocery receipt ("scontrino fiscale") owned by a User. It has a store name, an optional purchase date, a printed total and a status (`processing`, `to review`, `confirmed`, `failed`). A `confirmed` Receipt can be reopened, which sets it back to `to review`. Its original file is kept for 120 days | `Receipt` (proposed) | Spec 002 |
| Receipt line | A single line read from a Receipt, classified as a Purchased item line, Discount line, Non-item line or Unrecognised line | `ReceiptLine` (proposed) | Spec 002 |
| Purchased item line | A Receipt line that describes something bought, with a description, quantity, unit and price | — | Spec 002 |
| Discount line | A Receipt line that lowers the price of the preceding Purchased item line (e.g. `SCONTO -0,50`) | — | Spec 002 |
| Non-item line | A Receipt line that is not a purchase: subtotal, total, VAT summary, payment method, change, header or footer | — | Spec 002 |
| Unrecognised line | A Receipt line that could not be classified, or a void or return line (`STORNO`, `RESO`). The owner must resolve it before confirming | — | Spec 002 |
| Pack notation | A quantity written as packs × size, e.g. `coca-cola 4x660ml` (4 packs of 660 ml) | — | Spec 002 |
| Multi-quantity line | A line written as count × unit price, e.g. `2 x 1,20` | — | Spec 002 |
| Weighed line | A line stating a weight and a price per kg, e.g. `0,856 kg x 2,49 €/kg` | — | Spec 002 |
| Reference price | An average price per unit (kg, l or piece) for an item, used to estimate quantities that the receipt does not state. It is either shared (from the Starter catalog) or personal | `ReferencePrice` (proposed) | Spec 001 |
| Starter catalog | The shared Reference prices, visible to every User, imported by the Operator from a public Italian dataset file of average consumer prices in EUR per unit (sources that only publish index numbers are not allowed). Each entry records its source name and reference date. Re-running the import updates matching entries and never creates duplicates | — | Spec 001 |
| Operator | The person who deploys and runs the application and runs the Starter catalog import. Not a role inside the application | — | Spec 001 |
| Personal reference price | A Reference price created by one User and visible only to them | — | Spec 001 |
| Override | One User's own price for a shared Reference price. It applies only to that User, and is either entered by hand or a Learned price. A Personal reference price becomes an Override when an import creates a matching shared entry | — | Spec 001 |
| Effective reference price | The price used for a User's estimates: their Override if one exists, otherwise the shared price, or a Personal reference price's own price | — | Spec 001 |
| Learned price | A User's average unit price for a Reference price, computed as total net price / total quantity over their confirmed lines whose quantity is `explicit` or `user-entered` (never `estimated`). It updates only that User's Override or Personal reference price | — | Spec 003 |
| Estimated quantity | A quantity computed as line price / reference unit price, always labelled "estimated" | — | Spec 002 |
| Quantity source | Where a line's quantity comes from: `explicit`, `estimated`, `user-entered` or `unknown` | — | Spec 002 |
