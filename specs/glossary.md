# Glossary (ubiquitous language)

Terms used here must be used identically in specs, code (class/table names), and UI labels.
Agents: when a spec introduces a new domain term, add it here in the same change.

| Term | Definition | Code name | Notes |
|---|---|---|---|
| User | A person with an account in the application: name, email address (unique, compared ignoring case and surrounding spaces) and password. Either an Unverified User or a Verified User | `App\Models\User` / `users` | Account lifecycle in spec 000 |
| Guest | A person using the mobile app without a valid Session. Has no access to specs 001–003; any such request is refused and the app shows the Login screen | — | Spec 000 |
| Unverified User | A signed-in User whose email address is not verified yet. Can only use the Verify email screen (enter or resend a code, correct the email, sign out, delete the account) | — | Spec 000 |
| Verified User | A signed-in User whose email address is verified. The "User (authenticated, email verified)" of specs 001–003 | — | Spec 000 |
| Session | One signed-in device of one User, started by signing in or registering. Ends on sign-out on that device, 30 days after it was started (fixed, whether used or not), on a password change (other devices) or reset (all devices), or on account deletion. A User can have several | Sanctum `PersonalAccessToken` / `personal_access_tokens` | Spec 000 |
| Verification code | A 6-digit code emailed to confirm an email address (at registration or on email change). Valid 15 minutes, single use, 5 wrong attempts | `AuthCode` (purpose `email_verification`) / `auth_codes` | Spec 000 |
| Password reset code | A 6-digit code emailed to set a new password without the old one. Same limits as a Verification code; using it also verifies the email address | `AuthCode` (purpose `password_reset`) / `auth_codes` | Spec 000 |
| Password confirmation | The second entry of a new password, required wherever a new password is set (registration, reset, change). It must match the first | — | Spec 000 |
| Login screen | The app screen shown to a Guest, with "Sign in", "Create account" and "Forgot password?". What specs 001–003 call "the login page" | — | Spec 000 |
| Account deletion | The User's permanent, immediate removal of their account and all their own data from specs 001–003, confirmed with their password. Shared Reference prices are not affected | — | Spec 000 |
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
