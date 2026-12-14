---
spec: 002
status: approved         # draft | approved
---

# Technical plan: Grocery receipt extraction

## 0. MVP slice

> **Scope change 2026-12-14 (user):** review edits leave the MVP except deleting a line (spec changelog). MVP routes: `v1.receipts.lines.destroy` only; `v1.receipts.update`, `v1.receipts.lines.store` and `v1.receipts.lines.update` move to the later phase (task P12, app task P13). The MVP AC-31 message is "Riga non riconosciuta: eliminala."; P12 restores "convertila in articolo o eliminala". HEIC is also later (task P11, see §7).
Delivery is split as in spec §4 (phase decisions) and §10: the **MVP** first, then the **later** phase (task ids P-, phase name `later`). Sections 1 to 9 are the full design; where they mention later-phase parts, §0d says what waits. `tasks.md` is the authoritative order.

**MVP flow:** a Verified User accepts the one-time notice (AC-50) → takes a photo or picks an image or a single-page PDF → the API stores the file privately, creates a Receipt `processing` and queues `ExtractReceipt` → the job sends only the file and a fixed instruction text to Claude, normalises the answer in PHP (pack, multi-quantity, weighed, discounts, non-item, void, unrecognised), links lines through remembered links, estimates quantities from the Effective reference price and sets `to_review` (or `failed`) → the app polls, the owner reviews (edit header, edit/add/delete lines, link to a Catalog product, convert or discard unrecognised lines) and confirms → the Receipt appears in the history with its original file.

**MVP ACs:** AC-1 to AC-18, AC-20 to AC-22, AC-25 to AC-33, AC-35, AC-36, AC-38, AC-42 to AC-44, AC-48 to AC-50; rules R1 to R8, R12 to R14. Partial: AC-20 (no "delete"), AC-21 (status `failed` and message; no retry, no delete), AC-44 (lines, labels, original file; no "Reopen", no "no longer available"), AC-48 (view, edit, confirm, original file), AC-49 (only the owner can download), R6 (computed total, no mismatch warning).
**Later ACs:** AC-19, AC-23, AC-24, AC-34, AC-37, AC-39, AC-40, AC-45, AC-46, AC-47, R9 to R11, and the rest of AC-20, AC-21, AC-44, AC-48, AC-49, R6. AC-41 is removed (no task). AC-37 (its AC-40 part), AC-39 and AC-40 wait for spec 001 phase 2 tasks P1 (`EffectivePricesChanged`) and P3 (`StarterCatalogImported`).

### 0a. What the MVP implements
- **Data model (§2):** migrations 1 `create_receipts_table` (already with the nullable `file_deleted_at`, S5), 2 `create_receipt_lines_table`, 3 `create_receipt_description_links_table` (with `description_key`, S1), 4 `add_receipt_consent_to_users_table`, exactly as in §2. Rollback proof `migrate:rollback --step=4`. The db-designer design review is folded in (§11); its review of the implemented migrations closes task A1.
- **Domain (§3):** enums, models, factories; pure classes `ExtractedReceiptNormalizer`, `QuantityEstimator`, `LineQuantityResolver`; contract `ReceiptExtractor` + `ClaudeReceiptExtractor` (+ `FakeReceiptExtractor` in tests); Actions `AcceptReceiptConsent`, `UploadReceipt`, `ApplyExtraction`, `FailExtraction`, `UpdateReceiptHeader`, `AddReceiptLine`, `UpdateReceiptLine`, `DeleteReceiptLine`, `ConfirmReceipt`; job `ExtractReceipt`; `ReceiptPolicy`; event `ReceiptConfirmed` (hook for spec 003, no listener).
- **API (§4):** every MVP route of the table in §4 (the rows marked *later* are not registered).
- **Extraction (§4b):** Claude via `anthropic-ai/sdk` (**dependency needing approval**, §10), model `claude-opus-5-5`, effort `medium`, first-party API (global processing; EU via Vertex decided for later, §9 D1).
- **Mobile (§5):** types, client (multipart upload, authenticated download), hooks with polling, screens list / upload / detail (processing, failed, review, confirmed) / line edit / add line / header edit / original file, components `QuantityText`, `QuantitySourceBadge`, `CatalogProductPicker`, `ReceiptStatusBadge`. **New Expo packages needing approval:** `expo-image-picker`, `expo-document-picker`, `expo-file-system` (already a transitive dependency, made direct), `expo-sharing`.

### 0b. MVP simplifications
- **No delete and no retry.** No `DELETE /receipts/{id}`, no `POST /receipts/{id}/retry`. A `failed` or empty Receipt stays in the list (spec §4 phase decisions). The failed screen shows the message only.
- **No reopen.** `POST /receipts/{id}/reopen` and the "Reopen" button come later. The data model needs nothing new for it.
- **No file retention.** Files are kept; `file_path` is never null and `file_deleted_at` always null in the MVP (both columns exist from migration 1, so the later phase adds only a CHECK, a partial index and the sweeper, no new column).
- **No warnings.** The `warnings` object (mismatch, possible duplicate) is not in the MVP Resource; it is added later as a new key (additive, no type change for existing keys).
- **No recomputation on price changes.** Estimates are computed at extraction, on linking and on price change only (spec phase decisions). Because the trigger rule of §3 already recomputes *only* on link or price change, AC-37 later needs no change.
- **List unpaginated** (a weekly receipt = ~50 per year).
- **No stuck-job sweeper.** A Receipt stays `processing` only if the worker dies mid-run; the database queue re-delivers the job after `retry_after` (90 s). A sweeper is listed in §7 as a later hardening.

### 0c. MVP test deltas
§6 is the full mapping. Not written in the MVP: every AC-19, AC-23, AC-24, AC-34, AC-37, AC-39, AC-40, AC-45 to AC-47 test, the retry/delete/reopen rows of `ReceiptAccessTest::test_ac48_…`, and the "deleted file is not served" case of AC-49.

### 0d. Later phase (design in §1–§8)
- Delete (AC-45, AC-20 and AC-21 delete), retry (AC-21 retry), add-by-hand on an expired failed Receipt (AC-24).
- 120-day retention: migration `add_file_retention_to_receipts_table` (CHECK + partial index only, §2b), command `receipts:prune-files` scheduled daily, `410` on the file route, "no longer available" (AC-46, AC-47, AC-49, R9). **Must ship before any real User's file is 120 days old.**
- Reopen (AC-34, AC-37 reopen part, R10).
- Warnings: total mismatch (AC-19, R6) and possible duplicate (AC-23, R11).
- Listeners on spec 001's `EffectivePricesChanged` and `StarterCatalogImported` (AC-37 price part, AC-39, AC-40) — **blocked** on spec 001 P1 and P3.
- Accuracy measurement on real receipts and the final model choice (NFR accuracy, §9 D2) — **blocked** on a sample from the user.

## 1. Approach summary
- **Upload → queue → poll.** `POST /receipts` (multipart `file`) validates format by content (MVP: JPG, PNG, WebP, PDF; HEIC/HEIF later, see §7), 5 MB and the PDF page count, stores the file on the private `local` disk under `users/{user_id}/receipts/{receipt_public_id}.{ext}` (so spec 000's `DeleteAccount`, which already deletes `users/{id}`, removes it), creates the Receipt `processing` and dispatches `ExtractReceipt` after commit. The app polls `GET /receipts/{id}` every 2 s while `processing`.
- **The model reads, PHP decides.** The extractor returns a provider-neutral `ExtractedReceipt` DTO: per line its kind (`item`, `discount`, `non_item`, `void_or_return`, `unclear`), raw text, description, printed amount and the notation it saw (pack, multi, weighed, none) with its numbers. All arithmetic and rules (R1 to R5, R12) live in pure PHP (`ExtractedReceiptNormalizer`, `QuantityEstimator`, BcMath `Number`, half-up), so they are unit-tested without the network and stay the same if the provider changes (R14).
- **Provider behind an interface.** `App\Contracts\ReceiptExtractor::extract(string $path, string $mimeType): ExtractedReceipt`, one implementation `ClaudeReceiptExtractor` (Anthropic PHP SDK, structured JSON output), bound in `AppServiceProvider` by `config('receipts.extractor')`. Only the file bytes and a fixed instruction text are sent; images are re-encoded to JPEG without metadata (also converts HEIC, which the Claude API does not accept).
- **Review = small PATCHes on lines.** Each edit is its own request that returns the whole Receipt, so the server computes estimates (AC-13, AC-27, AC-28), net prices and the computed total, and the app just renders. Edits persist immediately, which gives AC-33 for free.
- **Linking reuses spec 001.** `CatalogProduct::visibleTo($user)` validates links and remembered links (R13); `CatalogProduct::withPricesFor($user)` gives the Effective reference price for R1 in one query per batch. The product picker reuses `GET /catalog-products` (already cached in the app) with the existing `filterByName`.
- **Authorization:** `ReceiptPolicy` returns `denyAsNotFound` for anything not owned (AC-48, AC-49), and lines are bound with `scopeBindings()` so a line of another Receipt is a 404 too. Status conflicts (editing a confirmed Receipt) are `409 {code: "receipt_not_editable"}`.
- **Consent (AC-50)** is stored on `users` with the provider name it was given for; if the configured provider changes, the app asks again.

## 2. Data model (PostgreSQL)
House rules as spec 001 (§2 there): `id()` identity PKs, lowercase ULID `public_id` for entities in URLs, **named** CHECKs via `DB::statement`, explicit FK behaviour, `timestampsTz(6)`, `numeric` money, `down()` drops named CHECKs `IF EXISTS` then the table.

**Money and quantities.** Receipt amounts (line price, discount, net, totals) are `numeric(10,2)` EUR (R7); unit prices printed on the receipt `numeric(10,4)` (matches `reference_prices`); quantities `numeric(12,3)` in kg, l or piece (R1: 3 decimals). All travel as decimal strings. BcMath `Number` with half-up rounding (`round($scale)` as in `CatalogRowParser`).

| Table | Column | Type | Null | Default | Index / constraint | Notes |
|---|---|---|---|---|---|---|
| receipts | id | bigint identity | no | — | PK | |
| receipts | public_id | char(26) | no | — | `receipts_public_id_unique`; `receipts_public_id_check` `CHECK (public_id ~ '^[0-9a-z]{26}$')` | route key, API `id` |
| receipts | user_id | bigint | no | — | FK `users.id` **cascadeOnDelete**; index `receipts_user_id_index` | account deletion (spec 000 AC-39) |
| receipts | status | varchar(16) | no | `'processing'` | `receipts_status_check` `CHECK (status IN ('processing','to_review','confirmed','failed'))` | enum `ReceiptStatus`; spec "to review" = `to_review` |
| receipts | failure_reason | varchar(32) | yes | null | `receipts_failure_check` `CHECK ((status = 'failed') = (failure_reason IS NOT NULL) AND (failure_reason IS NULL OR failure_reason IN ('unreadable','extraction_failed')))` | enum `ReceiptFailureReason` (AC-21) |
| receipts | store_name | text | yes | null | `receipts_store_name_check` `CHECK (store_name IS NULL OR (store_name = btrim(store_name) AND char_length(store_name) BETWEEN 1 AND 200))` | AC-9 |
| receipts | purchase_date | date | yes | null | `receipts_purchase_date_check` `CHECK (purchase_date IS NULL OR purchase_date >= DATE '2000-01-01')` (no `now()` in a CHECK; the upper bound is validation only) | AC-9, AC-36 |
| receipts | printed_total | numeric(10,2) | yes | null | `receipts_printed_total_check` `CHECK (printed_total IS NULL OR (printed_total >= 0 AND printed_total < 100000))` | AC-9 |
| receipts | file_path | text | yes | null | `receipts_file_path_check` `CHECK (file_path IS NULL OR file_path <> '')` | path on the `local` disk; null only after retention (later) |
| receipts | file_mime_type | varchar(64) | no | — | `receipts_file_mime_type_check` `CHECK (file_mime_type IN ('image/jpeg','image/png','image/webp','image/heic','image/heif','application/pdf'))` | detected by content at upload |
| receipts | file_size | integer | no | — | `receipts_file_size_check` `CHECK (file_size > 0 AND file_size <= 5242880)` | bytes. Hard ceiling only; the real limit is `config('receipts.max_upload_kb')` checked by validation (R8) |
| receipts | file_deleted_at | timestamptz(6) | yes | null | MVP: none. Later (§2b 5): `receipts_file_deleted_check` `CHECK ((file_deleted_at IS NOT NULL) = (file_path IS NULL))` | shipped now to avoid a later `ALTER … ADD COLUMN` (S5); always null in the MVP |
| receipts | extracted_at | timestamptz(6) | yes | null | — | when the job finished (success or failure) |
| receipts | confirmed_at | timestamptz(6) | yes | null | `receipts_confirmed_check` `CHECK ((status = 'confirmed') = (confirmed_at IS NOT NULL))` | reopening (later) sets it back to null |
| receipts | created_at, updated_at | timestamptz(6) | yes | — | — | `created_at` = upload date (AC-42 sort, retention) |
| receipt_lines | id | bigint identity | no | — | PK | |
| receipt_lines | public_id | char(26) | no | — | `receipt_lines_public_id_unique` + lowercase ULID CHECK | route key (scoped binding) |
| receipt_lines | receipt_id | bigint | no | — | FK **cascadeOnDelete**; `receipt_lines_receipt_id_position_unique` `UNIQUE (receipt_id, position) DEFERRABLE INITIALLY IMMEDIATE` (`->deferrable()->initiallyImmediate()`; also the FK index and the order) | deferrable so a future reorder can swap positions in one transaction (S2) |
| receipt_lines | position | integer | no | — | `receipt_lines_position_check` `CHECK (position >= 1)` | receipt order; new lines get `max + 1` under the Receipt row lock. **Gaps are allowed** (deleted lines are not renumbered); always `ORDER BY position` |
| receipt_lines | kind | varchar(16) | no | — | `receipt_lines_kind_check` `CHECK (kind IN ('item','unrecognised'))` | enum `ReceiptLineKind`. Discount and Non-item lines are never stored (AC-16, AC-17) |
| receipt_lines | is_void_or_return | boolean | no | false | `receipt_lines_void_check` `CHECK (kind = 'unrecognised' OR NOT is_void_or_return)` | AC-22, AC-26, R12 |
| receipt_lines | raw_text | text | no | `''` | `receipt_lines_raw_text_check` `CHECK (char_length(raw_text) <= 500)` | line as printed (AC-18); the normaliser truncates to 500 (B3) |
| receipt_lines | description | text | no | `''` | `receipt_lines_description_check` `CHECK (char_length(description) <= 200)` | may be `''` while in review; confirm blocks (AC-32) |
| receipt_lines | quantity | numeric(12,3) | yes | null | `receipt_lines_quantity_check` `CHECK (quantity IS NULL OR (quantity >= 0 AND quantity < 1000000))` | 0 is storable while in review; confirm blocks (AC-32) |
| receipt_lines | unit | varchar(8) | yes | null | `receipt_lines_unit_check` `CHECK (unit IS NULL OR unit IN ('kg','l','piece'))`; `receipt_lines_quantity_unit_check` `CHECK ((quantity IS NULL) = (unit IS NULL))` | enum `CatalogUnit` (spec 001) |
| receipt_lines | quantity_source | varchar(16) | no | `'unknown'` | `receipt_lines_quantity_source_check` `CHECK (quantity_source IN ('explicit','estimated','user_entered','unknown') AND ((quantity_source = 'unknown') = (quantity IS NULL)))` | enum `QuantitySource` (R2; spec `user-entered` = `user_entered`) |
| receipt_lines | pack_count | integer | yes | null | `receipt_lines_pack_check` `CHECK ((pack_count IS NULL) = (pack_size IS NULL) AND (pack_size IS NULL) = (pack_size_unit IS NULL) AND (pack_count IS NULL OR (pack_count BETWEEN 1 AND 1000 AND pack_size > 0)))` | AC-10, R3 |
| receipt_lines | pack_size | numeric(10,3) | yes | null | (above) | as printed, e.g. `660` |
| receipt_lines | pack_size_unit | varchar(4) | yes | null | `receipt_lines_pack_size_unit_check` `CHECK (pack_size_unit IS NULL OR pack_size_unit IN ('g','hg','kg','ml','cl','l'))` | as printed, e.g. `ml` |
| receipt_lines | unit_price | numeric(10,4) | yes | null | `receipt_lines_unit_price_check` `CHECK (unit_price IS NULL OR (unit_price >= 0 AND unit_price < 100000))` | stated price per piece or per kg (AC-11, AC-12) |
| receipt_lines | line_price | numeric(10,2) | yes | null | `receipt_lines_line_price_check` `CHECK (line_price IS NULL OR (line_price >= 0 AND line_price < 100000))` | gross printed price; never negative (AC-38, R12) |
| receipt_lines | discount | numeric(10,2) | no | 0 | `receipt_lines_discount_check` `CHECK (discount >= 0 AND discount < 100000)` | sum of the following Discount lines (AC-16) |
| receipt_lines | net_price | numeric(10,2) | yes | — | **generated, explicitly STORED** `GENERATED ALWAYS AS (CASE WHEN line_price IS NULL THEN NULL ELSE GREATEST(line_price - discount, 0) END) STORED` | R5 (never below 0). **NULL when `line_price` is NULL** (B1: `GREATEST` ignores NULL arguments, so the bare expression would give 0 and hide a missing price). `STORED` must be written explicitly (PostgreSQL 18 defaults to VIRTUAL); stored so totals are a plain `SUM`, which skips NULLs |
| receipt_lines | catalog_product_id | bigint | yes | null | FK `catalog_products.id` **nullOnDelete**; index `receipt_lines_catalog_product_id_index` | AC-13, AC-27. **No CHECK may tie `estimated` to a non-null product**: `ON DELETE SET NULL` would then fail and silently behave like RESTRICT |
| receipt_lines | created_at, updated_at | timestamptz(6) | yes | — | — | |
| receipt_lines | — | — | — | — | `receipt_lines_unrecognised_check` `CHECK (kind = 'item' OR (catalog_product_id IS NULL AND quantity IS NULL AND pack_count IS NULL AND unit_price IS NULL AND discount = 0))` | unrecognised lines keep raw text, description and the amount read (prefill when converted), nothing else; the normaliser guarantees it (N3) |
| receipt_description_links | id | bigint identity | no | — | PK | Remembered link (AC-15, R13) |
| receipt_description_links | user_id | bigint | no | — | FK **cascadeOnDelete**; `receipt_description_links_user_id_description_key_unique` `UNIQUE (user_id, description_key)` | lookup key and upsert target |
| receipt_description_links | description_key | text | no | — | `receipt_description_links_description_key_check` `CHECK (description_key <> '' AND description_key = btrim(description_key))`; no length cap (normalisation can lengthen) | computed **only in PHP** by `ReceiptDescriptionLink::key()` (S1; `CatalogProduct::nameKey()`, §9 D6 b) |
| receipt_description_links | description | text | no | — | `receipt_description_links_description_check` `CHECK (description <> '' AND description = btrim(description) AND char_length(description) <= 200)` | the printed description as last linked, for display (squished) |
| receipt_description_links | catalog_product_id | bigint | no | — | FK **cascadeOnDelete**; index `receipt_description_links_catalog_product_id_index` | a removed product drops the link |
| receipt_description_links | created_at, updated_at | timestamptz(6) | yes | — | — | |
| users | receipt_consent_provider | text | yes | null | `users_receipt_consent_check` `CHECK ((receipt_consent_provider IS NULL) = (receipt_consent_at IS NULL))` | provider key accepted (AC-50), e.g. `anthropic` |
| users | receipt_consent_at | timestamptz(6) | yes | null | (above) | |

- **Indexes, why:** the list is `WHERE user_id = ?` (a few hundred rows per User, sorted in memory); lines are read by `receipt_id` (the unique index); the auto-link lookup is the unique `(user_id, description_key)`; both `catalog_product_id` indexes serve the FK actions and the later recompute listener (`WHERE catalog_product_id = ANY(...)`). No index on the sort expression and no trigram index (the picker filters the cached catalog in the app).
- **List order (AC-42):** `ORDER BY COALESCE(purchase_date, (created_at AT TIME ZONE 'Europe/Rome')::date) DESC, created_at DESC, id DESC` (R7: Italy only; the app timezone is UTC).
- **Computed total and item count** are not stored: `withSum` / `withCount` sub-selects over `kind = 'item'` (`net_price`), so they can never drift. A line with no price has `net_price` NULL, which `SUM` skips: it adds nothing to the computed total and is never counted as €0 (B1); `COALESCE(SUM(…), 0)` only for a Receipt with no priced lines.
- **Column bounds are the normaliser's bounds (B2):** every value written by `ApplyExtraction` is checked in PHP against exactly these scales and ranges first (§3), so model output can never violate a CHECK and fail the job.
- **Enum-like columns:** PHP backed enums + named CHECKs: `ReceiptStatus` (`Processing`, `ToReview`, `Confirmed`, `Failed`), `ReceiptFailureReason` (`Unreadable`, `ExtractionFailed`), `ReceiptLineKind` (`Item`, `Unrecognised`), `QuantitySource` (`Explicit`, `Estimated`, `UserEntered`, `Unknown`), `PackSizeUnit` (`G`, `Hg`, `Kg`, `Ml`, `Cl`, `L`, with `toBase(): array{CatalogUnit, string factor}`: g ×0.001 kg, hg ×0.1 kg, ml ×0.001 l, cl ×0.01 l, spec 001 R4); `CatalogUnit` reused.

### 2b. Migrations (in order)
1. `create_receipts_table` (FK users; includes the nullable `file_deleted_at`, no CHECK on it yet). 2. `create_receipt_lines_table` (FK receipts, catalog_products; `net_price` via `->storedAs('CASE WHEN line_price IS NULL THEN NULL ELSE GREATEST(line_price - discount, 0) END')` — `storedAs` emits `STORED`, verify the generated DDL says `STORED`, not virtual; unique `(receipt_id, position)` `->deferrable()->initiallyImmediate()`). 3. `create_receipt_description_links_table`. 4. `add_receipt_consent_to_users_table` (two nullable columns + CHECK; `down()`: `ALTER TABLE users DROP CONSTRAINT IF EXISTS users_receipt_consent_check`, then drop both columns, N4).
- Rollback proof on `testing` only: `docker compose exec -T -e DB_DATABASE=testing laravel.test php artisan migrate:rollback --step=4 --force`, then `migrate --force`.
- Later: 5. `add_file_retention_to_receipts_table`: only `receipts_file_deleted_check CHECK ((file_deleted_at IS NOT NULL) = (file_path IS NULL))` and the partial index `receipts_file_retention_index ON receipts (created_at) WHERE file_path IS NOT NULL` (the daily sweep). `down()`: `DROP INDEX IF EXISTS receipts_file_retention_index`, then `DROP CONSTRAINT IF EXISTS receipts_file_deleted_check` (S5).
- Later index options, only if measured as needed (N1): duplicates (AC-23) could use `(user_id, purchase_date) WHERE status <> 'failed' AND store_name IS NOT NULL AND purchase_date IS NOT NULL AND printed_total IS NOT NULL`; the stuck-job sweeper (P7) could use `(updated_at) WHERE status = 'processing'`. At a few hundred Receipts per User neither is needed in the MVP.
- No seed data.

## 3. Domain layer
- **Models**
  - `Receipt` (`HasUlids` on `public_id`, route key `public_id`): `#[Fillable([...])]`; casts `status => ReceiptStatus`, `failure_reason => ReceiptFailureReason`, `purchase_date => 'date'`, `printed_total => 'decimal:2'`, `extracted_at`/`confirmed_at => 'immutable_datetime'`; `user()`, `lines(): HasMany` ordered by `position`; scope `forListing()` (`withCount` items as `items_count`, `withSum` items `net_price` as `computed_total`, the AC-42 order); helpers `isEditable(): bool` (`to_review`), `hasFile(): bool`. Factory states: `processing()` (default), `toReview()`, `confirmed()`, `failed(ReceiptFailureReason)`, `pdf()`, `heic()`, `withoutDate()`, `withHeader(store, date, total)`.
  - `ReceiptLine` (`HasUlids` on `public_id`): casts `kind`, `quantity_source`, `unit => CatalogUnit`, `pack_size_unit => PackSizeUnit`, `quantity`/`pack_size => 'decimal:3'`, `unit_price => 'decimal:4'`, `line_price`/`discount`/`net_price => 'decimal:2'`; `receipt()`, `catalogProduct()`. `net_price` is never fillable. Factory states: `item()` (default), `unrecognised()`, `voidOrReturn()`, `pack(int, string, PackSizeUnit)`, `multi(int, string)`, `weighed(string kg, string)`, `estimated(CatalogProduct, string)`, `unknownQuantity()`, `userEntered(string, CatalogUnit)`, `linkedTo(CatalogProduct)`, `withDiscount(string)`.
  - `ReceiptDescriptionLink`: fillable `description`, `description_key`, `catalog_product_id`; `user()`, `catalogProduct()`; static `key(string $printed): string` is the **only** key function (S1). Decided (§9 D6 b): returns `CatalogProduct::nameKey($printed)` (squish → NFC → case fold → squish, accents kept), so `COCA COLA` = `Coca Cola` (spec R13 as amended 2026-12-13). Factory.
  - `User`: `receipts(): HasMany`, `receiptDescriptionLinks(): HasMany`, `hasReceiptConsent(): bool` (`receipt_consent_provider === config('receipts.provider.key')`); casts `receipt_consent_at`.
- **Extraction DTOs and pure logic** (`app/Receipts/Extraction/`, no framework calls):
  - `ExtractedReceipt` (readonly): `bool $isReceipt`, `bool $legible`, `?string $storeName`, `?string $purchaseDate` (`Y-m-d`), `?string $printedTotal`, `list<ExtractedLine> $lines`.
  - `ExtractedLine` (readonly): `ExtractedLineKind $kind` (`Item`, `Discount`, `NonItem`, `VoidOrReturn`, `Unclear`), `string $rawText`, `?string $description`, `?string $amount` (as printed, sign kept), `ExtractedNotation $notation` (`type` none|pack|multi|weighed; `?int count`, `?string size`, `?string sizeUnit`, `?string unitPrice`, `?string weight`, `?string weightUnit`).
  - `ExtractedReceiptNormalizer::normalize(ExtractedReceipt): NormalizedReceipt` → header + `list<LineDraft>` (the columns of `receipt_lines`, no product yet). Rules, in line order:
    - `non_item` → dropped (AC-17). `void_or_return` → unrecognised, `is_void_or_return = true`, never applied (AC-22, R12). `unclear` → unrecognised (AC-18).
    - `discount` → `abs(amount)` added to the **preceding item draft's** `discount` (AC-16, R5); with no preceding item, or an unparsable amount → unrecognised.
    - `item`: amount parsed with `NormalizesDecimalInput::normaliseDecimal`; a negative or unparsable amount → unrecognised (R12: item prices are never negative). Then by notation: **pack** `N × S unit` → `pack_*` as printed, `quantity = N × S` converted to kg or l (R3, R4 of 001), source `explicit`, line price = amount (AC-10: 4 × 660 ml = 2.640 l); **multi** `N × P` → quantity N `piece`, `unit_price = P`, `line_price = N × P` rounded half-up to cents (R4, AC-11); **weighed** → quantity = weight in kg (g ÷ 1000), `unit_price` = €/kg, `line_price` = amount (AC-12); **none** → quantity null, source `unknown` (estimated later). Inconsistent notation numbers (count < 1, size ≤ 0, unknown unit) → notation ignored (`none`).
    - Header: `store_name` squished and cut to 200; `purchase_date` kept only if a valid `Y-m-d` from 2000-01-01 to today (Europe/Rome) + 1 day; `printed_total` normalised, kept if `0 ≤ x < 100000` with at most 2 decimals (rounded half-up), else null.
    - **Bounds = the column bounds (B2).** A per-line value never fails the Receipt (§4b); the normaliser enforces exactly the DB scales and ranges:
      | Value | Bound | Out of range → |
      |---|---|---|
      | `raw_text` | ≤ 500 chars | truncated to 500 |
      | `description` | ≤ 200 chars after squish | line becomes unrecognised, `description` truncated to 200 (raw text kept) |
      | item `amount` → `line_price` | `0 ≤ x < 100000`, rounded half-up to 2 dp | line becomes unrecognised |
      | `unit_price` (multi, weighed) | `0 ≤ x < 100000`, 4 dp | notation → `none` |
      | `pack_count` | integer 1–1000 | notation → `none` |
      | `pack_size` | `0 < x`, numeric(10,3): `< 10000000`, 3 dp | notation → `none` |
      | weight (in kg after g ÷ 1000) | `0 < x < 1000000`, 3 dp | notation → `none` |
      | pack total `N × S` (converted) and multi `N` | `0 < q < 1000000`, 3 dp | notation → `none` |
      | multi `N × P` line price | `< 100000`, 2 dp | notation → `none` (amount used as printed) |
      | summed `discount` on one item | `< 100000` | that discount line becomes unrecognised, previous sum kept |
      Rounding before comparison, BcMath only. The normaliser also guarantees `receipt_lines_unrecognised_check` (an unrecognised draft has no product, quantity, pack, unit price, and discount 0; N3).
  - `QuantityEstimator::estimate(string $netPrice, string $effectivePrice, CatalogUnit $unit): string` (R1): `net / effective` with scale 12, then kg and l → `round(3)` half-up; piece → `round(0)` half-up with a minimum of 1. Pure, BcMath.
  - `LineQuantityResolver` (pure): given the line before and after an edit, and the effective price of its product (or null), decides `quantity`, `unit`, `quantity_source`:
    1. A quantity typed by the owner → `user_entered` (AC-29); typing `null` clears it and the line falls through to rules 2–3 (estimate when linked to a priced product, else `unknown`), as in §6 AC-29.
    2. Else, if the product **or** the line/discount price changed (or at extraction), and the source is `estimated` or `unknown`: linked, net price present and product visible with a price → `estimated` = `QuantityEstimator` in the product's unit (AC-13, AC-27, AC-28); otherwise → `unknown` (AC-14).
    3. Otherwise nothing changes (`explicit` and `user_entered` are never overwritten, AC-27; an edit of description or unit alone never re-estimates, which already satisfies AC-37 later).
- **Contract** `App\Contracts\ReceiptExtractor`: `extract(string $absolutePath, string $mimeType): ExtractedReceipt`; throws `App\Receipts\Extraction\Exceptions\TransientExtractionException` (retry later) or `PermanentExtractionException` (with `ReceiptFailureReason`). Implementations: `ClaudeReceiptExtractor` (§4b); tests bind `Tests\Fakes\FakeReceiptExtractor` (returns a canned `ExtractedReceipt` or throws; records calls).
- **Actions** (`app/Actions/Receipts`):
  - `AcceptReceiptConsent(User): User`: sets `receipt_consent_provider = config('receipts.provider.key')`, `receipt_consent_at = now()` (idempotent).
  - `UploadReceipt(User, UploadedFile, string $mimeType): Receipt`: receives the **normalised** mime from `StoreReceiptRequest` (S6: detected `image/heic-sequence` → `image/heic`, `image/heif-sequence` → `image/heif`; any other detected type outside the six allowed values is a 422 `errors.file` in validation, before any insert, so `receipts_file_mime_type_check` can never raise a 500); new ULID; `putFileAs('users/{id}/receipts', file, "{ulid}.{ext}")` on `local`; insert the Receipt in a transaction; if the insert fails, delete the file; `ExtractReceipt::dispatch($receipt)->afterCommit()`.
  - `ApplyExtraction(Receipt, ExtractedReceipt): void`: in a transaction, `lockForUpdate` the Receipt and return if it is no longer `processing`. Not a receipt or not legible → `failed`/`unreadable` (AC-21). Otherwise normalise, then **auto-link** (AC-15): one query `receipt_description_links` for the User and the drafts' `ReceiptDescriptionLink::key()` values (`description_key`), filtered by `CatalogProduct::visibleTo($user)` (R13: a link to a product no longer available is ignored); one `withPricesFor($user)->whereIn('catalog_products.id', …)` for effective prices; `LineQuantityResolver` per draft (AC-13, AC-14); insert lines with positions 1..n; set header, `status = to_review`, `extracted_at` (AC-8, AC-9; zero items → `to_review` with no lines, AC-20).
  - `FailExtraction(Receipt, ReceiptFailureReason): void`: only from `processing` → `failed`, reason, `extracted_at`.
  - `UpdateReceiptHeader(Receipt, array): Receipt` (store name, date, total; AC-25).
  - `AddReceiptLine(Receipt, array): Receipt`: item line at `max(position) + 1`; resolver as for an edit (a typed quantity → `user_entered`; linked without quantity → estimate) (AC-20, AC-25).
  - `UpdateReceiptLine(Receipt, ReceiptLine, array): Receipt`: converts an unrecognised line to an item when `kind = item` (refused for void lines, AC-26), applies the fields, links (validates visibility, sets the line's product, and upserts the remembered link `ON CONFLICT (user_id, description_key)` for `key(description ?: raw_text)` → product, AC-27) or unlinks (`catalog_product: null` removes the line link **and** the remembered link for that key, so a rejected match is not re-applied), then the resolver (AC-28, AC-29). **B3:** the remembered link is written only when the squished description is non-empty and ≤ 200 chars (the `description` column bound); otherwise the line is linked but nothing is remembered. **N3:** when the owner types a quantity on a pack line, `pack_count`, `pack_size` and `pack_size_unit` are cleared (the typed quantity replaces the printed notation, so `user_entered` never shows a stale "4 × 660 ml"); converting a line to `unrecognised` never happens, so no other clearing is needed.
  - `DeleteReceiptLine(Receipt, ReceiptLine): Receipt` (AC-25, AC-26 discard).
  - `ConfirmReceipt(Receipt): Receipt`: locks, validates every line (§4 confirm errors), sets `confirmed`, `confirmed_at`; dispatches `ReceiptConfirmed($receipt->id)` (`ShouldDispatchAfterCommit`, for spec 003; no listener here) (AC-30 to AC-32, AC-36).
  - Every mutating Action locks the Receipt row (`lockForUpdate`) and throws `ReceiptNotEditableException` (rendered `409 {"message", "code": "receipt_not_editable"}`) unless `to_review`.
  - **Status transitions (S4):** each transition is **one `UPDATE`** that writes `status` together with every column the CHECKs tie to it, so no intermediate row can violate `receipts_failure_check` or `receipts_confirmed_check`:
    | Transition | Action | Columns written in the same UPDATE | Phase |
    |---|---|---|---|
    | processing → to_review | `ApplyExtraction` | status, header, `extracted_at` (`failure_reason` stays null) | MVP |
    | processing → failed | `FailExtraction` | status, `failure_reason`, `extracted_at` | MVP |
    | to_review → confirmed | `ConfirmReceipt` | status, `confirmed_at = now()` | MVP |
    | failed → processing (retry) | `RetryExtraction` | status, `failure_reason = null`, `extracted_at = null` | later |
    | failed → to_review (AC-24, add by hand, no file) | `AddReceiptLine` | status, `failure_reason = null` | later |
    | confirmed → to_review (reopen) | `ReopenReceipt` | status, `confirmed_at = null` | later |
    Each has a transition test (§6) asserting the whole row after the change.
- **Job** `App\Jobs\ExtractReceipt` (`ShouldQueue`, default queue): `$tries = 3`, `backoff() = [15, 60]`, `$timeout = 80` (< `retry_after` 90), `$deleteWhenMissingModels = true` (account deleted meanwhile). `handle(ReceiptExtractor, ApplyExtraction, FailExtraction)`: returns unless `processing`; resolves the absolute path; `extract()`; `ApplyExtraction`. `TransientExtractionException` → rethrown (queue retries with backoff); `PermanentExtractionException` → `FailExtraction(reason)` and `report()`; `failed(Throwable)` (retries exhausted or unexpected) → `FailExtraction(extraction_failed)`. No DB transaction is open during the API call.
- **Policy** `ReceiptPolicy` (auto-discovered): `view`, `update`, `confirm`, `downloadFile` (later also `reopen`, `retry`, `delete`) → owner ? allow : `Response::denyAsNotFound()` (AC-48, AC-49). Status checks stay in Actions (409), so a non-owner never learns the status. `create` → `verified` middleware already refuses Unverified Users (AC-7); consent is checked in `StoreReceiptRequest::authorize()` with a custom `failedAuthorization()` returning `403 {"message", "code": "receipt_consent_required"}`.
- **Validation** (`app/Http/Requests/Api/V1/`, rules in `app/Concerns/ReceiptValidationRules`): `StoreReceiptRequest`, `UpdateReceiptRequest`, `StoreReceiptLineRequest`, `UpdateReceiptLineRequest`; decimal inputs go through `NormalizesDecimalInput::normaliseDecimal` in `prepareForValidation` (fields `printed_total`, `quantity`, `line_price`, `discount`). Custom rule `App\Rules\SinglePagePdf` (uses `PdfPageCounter`) and `App\Rules\VisibleCatalogProduct` (public id exists and `visibleTo($user)`). Messages in `lang/it/receipts.php`; attributes in `lang/it/validation.php` (`file` → "file", `store_name` → "negozio", `purchase_date` → "data di acquisto", `printed_total` → "totale", `description` → "descrizione", `quantity` → "quantità", `unit` → "unità", `line_price` → "prezzo", `discount` → "sconto", `catalog_product` → "prodotto").
- **Support** `App\Receipts\Files\PdfPageCounter` (Imagick `pingImage` + `getNumberImages()`, works in the container with Ghostscript 10 / ImageMagick 6.9; unreadable PDF → treated as invalid format) and `App\Receipts\Files\ReceiptImagePreparer` (Imagick: read, apply EXIF orientation, `stripImage()` (removes GPS and all metadata), downscale so the long edge ≤ `config('receipts.claude.max_image_edge')`, encode JPEG q85; PDFs pass through unchanged).
- **Config** `config/receipts.php`: `extractor` (`claude`), `provider` (`key` `anthropic`, `name` "Anthropic (Claude)" — shown in the AC-50 notice), `max_upload_kb` 5120, `claude` (`model` env `RECEIPT_EXTRACTION_MODEL` default `claude-opus-5-5`, `effort` env `RECEIPT_EXTRACTION_EFFORT` default `medium`, `max_tokens` 16000, `timeout_seconds` 60, `max_image_edge` 1568). `config/services.php`: `anthropic.key` = env `ANTHROPIC_API_KEY`. `.env.example` gains the three env keys (empty key).
- **Rate limiter** `receipt-uploads` in `AppServiceProvider`: `[Limit::perHour(20), Limit::perDay(60)]` by user id (cost protection; 429).
- **Account deletion (spec 000 AC-39):** no change to `DeleteAccount`: rows cascade from `users`, files live under `users/{id}`. Regression tests extended.

## 4. API contract (`/api/v1`)
JSON, Italian messages, standard 422 shape. Every route below is in the `auth:sanctum, verified` group: **401** `{"message":"Unauthenticated."}` for a Guest (AC-6), **403** `{"code":"email_unverified", …}` for an Unverified User (AC-7). **404** `{"message":"Non trovato."}` (the uniform body of `bootstrap/app.php`) for unknown ids **and** for other Users' Receipts and lines (AC-48, AC-49).

| Method | URI | Name | Middleware (+ group) | Controller@action | Request fields | Response | Errors | ACs | Phase |
|---|---|---|---|---|---|---|---|---|---|
| GET | /receipt-consent | v1.receipt-consent.show | — | ReceiptConsentController@show | — | 200 `ReceiptConsentResource` | 401, 403 | 50 | MVP |
| PUT | /receipt-consent | v1.receipt-consent.update | — | ReceiptConsentController@update | `accepted` (must be `true`) | 200 `ReceiptConsentResource` | 401, 403, 422 `errors.accepted` | 50 | MVP |
| GET | /receipts | v1.receipts.index | — | ReceiptController@index | — | 200 `ReceiptResource` collection without `lines`, AC-42 order, unpaginated | 401, 403 | 42, 43 | MVP |
| POST | /receipts | v1.receipts.store | throttle:receipt-uploads | ReceiptController@store | multipart `file` | 201 `ReceiptResource` (`processing`, `lines: []`) | 401, 403 `email_unverified` / `receipt_consent_required`, 422 `errors.file`, 429 | 1–5, 7, 50 | MVP |
| GET | /receipts/{receipt} | v1.receipts.show | — | ReceiptController@show | — | 200 `ReceiptResource` with `lines` | 401, 403, 404 | 8, 9, 18, 20, 21, 35, 44, 48 | MVP |
| PATCH | /receipts/{receipt} | v1.receipts.update | — | ReceiptController@update | any of `store_name`, `purchase_date`, `printed_total` | 200 `ReceiptResource` with `lines` | 401, 403, 404, 409, 422 | 25, 33 | later (2026-12-14) |
| POST | /receipts/{receipt}/lines | v1.receipts.lines.store | — | ReceiptLineController@store | `description`, `quantity`, `unit`, `line_price`, `discount`, `catalog_product` | 201 `ReceiptResource` with `lines` | 401, 403, 404, 409, 422 | 20, 25, 27, 29, 38 | later (2026-12-14) |
| PATCH | /receipts/{receipt}/lines/{line} | v1.receipts.lines.update | scopeBindings | ReceiptLineController@update | any of `kind`, `description`, `quantity`, `unit`, `line_price`, `discount`, `catalog_product` | 200 `ReceiptResource` with `lines` | 401, 403, 404, 409, 422 | 25–29, 38 | later (2026-12-14) |
| DELETE | /receipts/{receipt}/lines/{line} | v1.receipts.lines.destroy | scopeBindings | ReceiptLineController@destroy | — | 200 `ReceiptResource` with `lines` | 401, 403, 404, 409 | 25, 26 | MVP |
| POST | /receipts/{receipt}/confirm | v1.receipts.confirm | — | ReceiptConfirmationController@store | — | 200 `ReceiptResource` with `lines` (`confirmed`) | 401, 403, 404, 409, 422 (per line) | 30–32, 36 | MVP |
| GET | /receipts/{receipt}/file | v1.receipts.file.show | — | ReceiptFileController@show | — | 200 the original bytes, `Content-Type` = stored mime, `Content-Disposition: inline; filename="scontrino-{id}.{ext}"`, `Cache-Control: private, no-store` | 401, 403, 404; later 410 `{code: "file_deleted"}` | 44, 49 (47) | MVP |
| POST | /receipts/{receipt}/retry | v1.receipts.retry | — | ReceiptRetryController@store | — | 202 `ReceiptResource` (`processing`) | 401, 403, 404, 409 (not `failed` or no file) | 21, 24, 48 | later |
| POST | /receipts/{receipt}/reopen | v1.receipts.reopen | — | ReceiptReopenController@store | — | 200 `ReceiptResource` with `lines` (`to_review`) | 401, 403, 404, 409 (not `confirmed`) | 34, 37, 48 | later |
| DELETE | /receipts/{receipt} | v1.receipts.destroy | — | ReceiptController@destroy | — | 204 | 401, 403, 404 | 20, 21, 45, 48 | later |

Controllers in `app/Http/Controllers/Api/V1/` (`ReceiptConsentController`, `ReceiptController`, `ReceiptLineController`, `ReceiptConfirmationController`, `ReceiptFileController`; later `ReceiptRetryController`, `ReceiptReopenController`). Resources in `app/Http/Resources/Api/V1/`. Every write response re-reads the Receipt with `forListing()` and `lines.catalogProduct` (no N+1). Other methods on these URIs answer 405.

**Field rules (422 keys are the field names):**
- `file`: `required` ("Seleziona un file.", AC-5), `file`, `mimetypes:image/jpeg,image/png,image/webp,application/pdf` in the MVP (by content; "Formato non supportato. Formati accettati: JPG, PNG, WebP, PDF.", AC-2; HEIC/HEIF and their `-sequence` variants are added back by task P11), `max:5120` ("Il file supera il limite di 5 MB.", AC-3), `SinglePagePdf` ("Sono accettati solo PDF di una pagina.", AC-4). Rules stop at the first failure (`bail`). The detected mime is then normalised (`image/heic-sequence` → `image/heic`, `image/heif-sequence` → `image/heif`; both are also in the `mimetypes` list) and must be one of the six stored values, else the AC-2 message (S6).
- `accepted`: `required`, `accepted`.
- `store_name`: `sometimes|nullable|string|max:200` (squished; `''` → null). `purchase_date`: `sometimes|nullable|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:tomorrow` (S3; the lower bound is also `receipts_purchase_date_check`). `printed_total`: `sometimes|nullable|numeric|decimal:0,2|min:0|lt:100000`.
- `kind`: `sometimes|in:item` (only to convert an unrecognised line; on a void line → "Le righe di storno o reso possono solo essere eliminate.", AC-26). On an unrecognised line any other field without `kind: "item"` → 422 `errors.kind` "Converti la riga in articolo o eliminala.".
- `description`: `sometimes|nullable|string|max:200`. `quantity`: `sometimes|nullable|numeric|decimal:0,3|min:0|lt:1000000`. `unit`: `required_with:quantity|nullable|in:kg,l,piece` and `prohibited` when `quantity` is absent (unit only changes together with a quantity). `line_price`: `sometimes|nullable|numeric|decimal:0,2|min:0|lt:100000` with `min` message "I prezzi degli articoli non possono essere negativi." (AC-38). `discount`: `sometimes|numeric|decimal:0,2|min:0|lt:100000`. `catalog_product`: `sometimes|nullable|string|VisibleCatalogProduct` ("Prodotto non disponibile.", R13).
- Decimal fields accept `"1,50"`, `"1,50 €"`, numbers (normalised as in spec 001).

**Confirm errors (422, AC-31, AC-32):** `{"message": "Correggi le righe evidenziate.", "errors": { "lines.{line_id}.kind": ["Riga non riconosciuta: eliminala."], "lines.{line_id}.description": ["La descrizione è obbligatoria."], "lines.{line_id}.line_price": ["Il prezzo è obbligatorio."], "lines.{line_id}.quantity": ["La quantità deve essere maggiore di zero."] } }`. `{line_id}` is the line's public id. Rules per item line: description non-empty after trim; `line_price` not null — checked on `line_price`, never on `net_price`, and a NULL price is never read as €0 (B1; negative cannot be stored); `quantity` null (unknown, allowed: AC-35 shows it after confirmation) or > 0. Every unrecognised line (void included) gets a `kind` error. A Receipt with no lines can be confirmed (spec AC-30 as written; see §9 D4).

**Other bodies:** `409 {"message": "Lo scontrino non è modificabile in questo stato.", "code": "receipt_not_editable"}`; `403 {"message": "Accetta l'informativa sul trattamento degli scontrini prima di caricarne uno.", "code": "receipt_consent_required"}`; later `410 {"message": "File originale non più disponibile (eliminato 120 giorni dopo il caricamento).", "code": "file_deleted"}`.

```jsonc
// ReceiptConsentResource
{ "data": {
  "provider": "Anthropic (Claude)",          // config receipts.provider.name, named in the notice (AC-50, R14)
  "accepted": false,                          // true only if accepted for the current provider
  "accepted_at": null                         // ISO 8601 or null
} }

// ReceiptResource (index: "data": [ … ] without "lines"; every other route: with "lines")
{ "data": {
  "id": "01jf8z6q0t3w5y7a9c1e3g5j7k",        // public_id
  "status": "to_review",                      // processing | to_review | confirmed | failed
  "failure_reason": null,                     // null | unreadable | extraction_failed (only when failed)
  "store_name": "Esselunga",                  // null when not read (AC-9)
  "purchase_date": "2026-12-05",              // YYYY-MM-DD or null → "Data non disponibile" (AC-36)
  "printed_total": "23.40",                   // null when not read
  "computed_total": "23.40",                  // sum of net prices of item lines; "0.00" when none (R6)
  "items_count": 12,                          // item lines only (AC-42)
  "uploaded_at": "2026-12-06T10:15:00+00:00",
  "confirmed_at": null,
  "file": {
    "available": true,                        // later: false after the 120-day deletion (AC-47)
    "mime_type": "image/jpeg",
    "size": 1832211                           // bytes
  },
  "lines": [ /* ReceiptLineResource, ordered by position */ ]
} }

// ReceiptLineResource
{
  "id": "01jf8z7a2b3c4d5e6f7g8h9j0k",
  "position": 3,
  "kind": "item",                             // item | unrecognised
  "is_void_or_return": false,                 // true → only "discard" is offered (AC-26)
  "raw_text": "COCA COLA 4X660ML      3,96",
  "description": "COCA COLA 4X660ML",         // "" allowed while in review
  "quantity": "2.640",                        // 3 decimals, or null when unknown
  "unit": "l",                                // kg | l | piece | null
  "quantity_source": "explicit",              // explicit | estimated | user_entered | unknown
  "pack": { "count": 4, "size": "660.000", "size_unit": "ml" },   // or null (AC-10)
  "unit_price": null,                         // "1.2000" for "2 x 1,20" or €/kg for weighed lines
  "line_price": "3.96",                       // gross, or null
  "discount": "0.00",
  "net_price": "3.96",                        // max(line_price - discount, 0), or null
  "catalog_product": { "id": "01jf…", "name": "Coca Cola", "unit": "l" }   // or null
}
```
- **Later additions (additive keys, no change to existing ones):** `warnings: { "total_mismatch": { "printed": "23.40", "computed": "22.90", "difference": "0.50" } | null, "possible_duplicate_of": "01jf…" | null }` (AC-19, AC-23); `can_retry: boolean` (AC-21, AC-24); `file.deleted_at: string | null` (AC-47).

**`mobile/src/api/types.ts` (MVP):** `ReceiptStatus`, `ReceiptFailureReason`, `QuantitySource`, `ReceiptLineKind`, `PackSizeUnit`, `ReceiptPack`, `ReceiptLine`, `ReceiptFile`, `Receipt` (`lines?: ReceiptLine[]`, absent on the list), `ReceiptSummary` = `Omit<Receipt, 'lines'>`, `ReceiptConsent`, `UpdateReceiptPayload`, `ReceiptLinePayload` (all optional; decimal fields as `string`, `quantity`/`line_price`/`catalog_product` as `string | null`, `kind?: 'item'`), `ConsentPayload`, `ReceiptNotEditableBody`, `ReceiptConsentRequiredBody`. Later: `ReceiptWarnings`, `can_retry`, `file.deleted_at`, `FileDeletedBody`.

## 4b. Extraction service (R14)
- **Provider and model:** Anthropic Claude API (hosted vision model), called only from `ExtractReceipt` on the backend; the app never talks to it and holds no key. Model `claude-opus-5-5` (config/env `RECEIPT_EXTRACTION_MODEL`). A cheaper model such as `claude-haiku-5-5` is an option once accuracy is measured on real receipts (§9 D2); this plan does not pick it.
- **Integration:** official PHP SDK `anthropic-ai/sdk` (+ `guzzlehttp/guzzle:^7`, already installed transitively, made explicit). **New Composer dependency: needs the user's approval (§10).** `ClaudeReceiptExtractor` receives an `Anthropic\Client` from the container (constructed with `config('services.anthropic.key')`, request timeout `config('receipts.claude.timeout_seconds')` — option name to be checked in the installed SDK version), plus `ReceiptImagePreparer`, `ClaudeRequestBuilder` and `ClaudeResponseMapper`.
- **Request** (`ClaudeRequestBuilder::build(PreparedFile): array`, pure and unit-tested):
  ```php
  $client->messages->create(
      model: config('receipts.claude.model'),
      maxTokens: config('receipts.claude.max_tokens'),          // 16000
      messages: [['role' => 'user', 'content' => [
          $isPdf
              ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $b64]]
              : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => $b64]],
          ['type' => 'text', 'text' => $instructions],          // fixed text, resources/receipts/extraction-instructions.txt
      ]]],
      outputConfig: ['effort' => config('receipts.claude.effort'), 'format' => ['type' => 'json_schema', 'schema' => $schema]],
  );
  ```
  No `thinking` parameter (omitted; `disabled` or `budget_tokens` are refused by this model), no assistant prefill, no `system` text with User data, no `metadata`. `base64_encode` (no line breaks). Images: every JPEG/PNG/WebP/HEIC/HEIF upload is re-encoded by `ReceiptImagePreparer` to a metadata-free JPEG (HEIC is not accepted by the API; EXIF may hold GPS). PDFs: sent as a `document` block unchanged (single page guaranteed at upload).
- **Instructions (fixed, English, no identifiers):** "You read one Italian supermarket receipt (scontrino fiscale) in EUR. Return every printed line in order. Classify each: `item` (a purchase), `discount` (SCONTO, sconto, promo, negative amount that reduces the previous item), `non_item` (header, store address, VAT/IVA summary, subtotal, TOTALE, payment, change/resto, footer), `void_or_return` (STORNO, RESO, ANNULLO), `unclear` (anything else). Copy `raw_text` exactly as printed. `description`: the item text without quantity notation and price. `amount`: the printed amount with a dot decimal separator, sign kept. `notation`: `pack` for N×size (e.g. 4X660ML), `multi` for N × unit price (e.g. 2 x 1,20), `weighed` for weight × €/kg (e.g. 0,856 kg x 2,49 €/kg), else `none`. Never compute or invent values that are not printed. Set `is_receipt` false if the image is not a receipt, `legible` false if it cannot be read." (the A5 task finalises the wording).
- **Output schema** (`ClaudeRequestBuilder::schema()`), every object `additionalProperties: false` with all properties `required`, nullable values expressed as the structured-outputs feature supports (type arrays or `anyOf` with `null`, checked against the docs in A5), no `pattern` (formats are validated in PHP):
  `{ is_receipt: bool, legible: bool, store_name: string|null, purchase_date: string|null (YYYY-MM-DD), printed_total: string|null, lines: [ { kind: enum(item, discount, non_item, void_or_return, unclear), raw_text: string, description: string|null, amount: string|null, notation: { type: enum(none, pack, multi, weighed), count: integer|null, size: string|null, size_unit: enum(g, hg, kg, ml, cl, l)|null, unit_price: string|null, weight: string|null, weight_unit: enum(kg, g)|null } } ] }`.
- **Response** (`ClaudeResponseMapper::map(stopReason, string json): ExtractedReceipt`, pure): `stopReason` `refusal` → `PermanentExtractionException(unreadable)`; `max_tokens` → `PermanentExtractionException(extraction_failed)`; otherwise decode the first text block (`JSON_THROW_ON_ERROR`; invalid JSON or schema mismatch → `extraction_failed`). Per-line field errors never fail the Receipt: the normaliser turns them into unrecognised lines.
- **Errors:** `Anthropic\Core\Exceptions\APIStatusException::getType()`: `rate_limit_error`, `overloaded_error`, `api_error` (5xx) and the SDK's connection/timeout exceptions (class names checked in the installed version) → `TransientExtractionException` (the SDK already retried twice; the job retries with backoff 15 s, 60 s); `invalid_request_error` → `PermanentExtractionException(unreadable)` (e.g. an image the API refuses); `authentication_error`, `permission_error`, `not_found_error`, anything else → `PermanentExtractionException(extraction_failed)` and `report()` (operator problem, not the User's).
- **Privacy (R14) — to confirm against Anthropic's current commercial terms before production:** commercial API inputs are not used for training by default; standard retention of API inputs and outputs is limited (zero-data-retention is available by agreement). **EU processing:** the first-party Claude API's `inference_geo` offers only `global` or `us`, so EU-only processing is **not** offered there. EU regions exist through Claude on Google Vertex AI (`eu` multi-region) or Amazon Bedrock EU regions, reachable with the same SDK's Vertex/Bedrock clients. MVP uses the first-party API (R14: "EU where offered"); a `VertexClaudeReceiptExtractor` (same builder and mapper, different client) is the swap-in behind the interface. **Decision for the user: §9 D1.** The AC-50 notice names "Anthropic (Claude)" (from config, so a provider swap changes the notice and asks for consent again).
- **Cost (order of magnitude):** Opus 5.5 is $4 per million input tokens and $20 per million output tokens. A receipt photo is about 1.5–3k input tokens plus 0.5–2k output tokens → **about $0.02–0.05 per receipt** (≈ $1–2.5 per User per year at one receipt a week). Haiku 5.5 ($0.10 / $0.50 per million) would be well under $0.01. The upload limiter (20/hour, 60/day per User) caps abuse.
- **Latency:** NFR 30 s in 95% of cases. `effort: medium` and a JPEG ≤ 1568 px keep a single call well within it in normal conditions; the job timeout is 80 s. Measured in the later accuracy task; `effort: low` or Haiku are the levers.
- **Tests never hit the network:** feature tests bind `FakeReceiptExtractor`; `ClaudeReceiptExtractor` is tested by constructing it with an SDK client whose HTTP layer is a Guzzle `MockHandler` if the SDK accepts a custom PSR-18/Guzzle client, otherwise only the pure `ClaudeRequestBuilder`/`ClaudeResponseMapper` and the exception mapper (`ClaudeErrorClassifier`) are tested, and the thin `create()` call is covered by a manual smoke command (`receipts:extract-smoke {file}`, local only).

## 5. Mobile app (`mobile/`)
Conventional choices, one line each:
- **`expo-image-picker`** for the camera and the photo library: the standard Expo module, handles permissions on iOS and Android; `quality` below 1 keeps camera JPEGs well under 5 MB.
- **`expo-document-picker`** for PDFs and images from Files/Drive: the standard Expo module for picking arbitrary files.
- **`expo-file-system`** (`File.downloadFileAsync(url, destination, { headers, idempotent })`, checked in the installed 58.0.16 typings) to download the original file with the bearer token, because an `<Image>` URL cannot be protected by AC-49 otherwise.
- **`expo-sharing`** to open a downloaded PDF or HEIC in the system viewer (iOS Quick Look / Android "open with"): the conventional way to hand a local file to another app.
- **`expo-image`** (already installed) to show a downloaded image from its local `file://` uri.
- **No form or date library:** the date is a text field "gg/mm/aaaa" parsed by a small pure function; numbers use the existing decimal-string helpers.
- All new packages are installed with `npx expo install …` (SDK 58 versions). `app.json` gains the `expo-image-picker` config plugin with Italian `cameraPermission` / `photosPermission` texts. Exact option names of the pickers (`quality`, `mediaTypes`, asset `mimeType`, `fileName`, `fileSize`; document picker `type`, `assets[0].name/mimeType/size`) are checked against the SDK 58 docs in the M3 task, not assumed.
- **TS/RN idiom to explain in the PR:** React Native's `FormData` takes a file as `{ uri, name, type }` (not a browser `Blob`), so the client appends `{ uri, name, type } as unknown as Blob` with a comment; `fetch` then sets the multipart boundary itself, so the client must **not** set `Content-Type` for `FormData` bodies.

**Files outside `src/app`:**
- `src/api/types.ts` (§4 list). `src/api/client.ts`: `RequestOptions.body` accepts `FormData` (no JSON encoding, no `Content-Type`). `src/api/receipts.ts`: `listReceipts()`, `getReceipt(id)`, `uploadReceipt(file: PickedFile)`, `updateReceipt(id, payload)`, `addReceiptLine(id, payload)`, `updateReceiptLine(id, lineId, payload)`, `deleteReceiptLine(id, lineId)`, `confirmReceipt(id)`, `getReceiptConsent()`, `acceptReceiptConsent()`, `downloadReceiptFile(receipt): Promise<string /* local uri */>` (token from `tokenStore`, `Accept` header; a 401 calls the unauthenticated handler like `apiRequest`). Each unwraps `{data}`.
- `src/receipts/hooks.ts`: `useReceipts()` (`['receipts']`), `useReceipt(id)` (`['receipts', id]`, `initialData` from the list, `refetchInterval: (query) => query.state.data?.status === 'processing' ? 2000 : false`), `useReceiptConsent()`, `useAcceptReceiptConsent()`, `useUploadReceipt()` (on success `setQueryData(['receipts', id])`, invalidate list), and the review mutations `useUpdateReceipt`, `useAddReceiptLine`, `useUpdateReceiptLine`, `useDeleteReceiptLine`, `useConfirmReceipt` (each `setQueryData` with the returned Receipt and invalidates `['receipts']` exact; a 409 `receipt_not_editable` invalidates the detail).
- `src/receipts/pickFile.ts`: `takePhoto()`, `pickImage()`, `pickDocument()` → `PickedFile | null` (`{ uri, name, mimeType, size }`), the only module importing the picker libraries (mocked in tests). `src/receipts/limits.ts`: accepted mime types and 5 MB, used to pre-check before upload (the server stays authoritative).
- `src/receipts/format.ts`: `formatQuantity(quantity, unit)` (`"2.640","l"` → `"2,64 l"`, `"0.856","kg"` → `"0,856 kg"`, `"2.000","piece"` → `"2 pezzi"`), `formatPack(pack)` (`4 × 660 ml`), `quantitySourceLabel` (`estimated` → "stimata", `unknown` → "quantità sconosciuta", `user_entered` → "inserita da te", `explicit` → none), `formatPurchaseDate(date | null)` (`"05/12/2026"` or "Data non disponibile"), `parseItalianDate("05/12/2026")` → `"2026-12-05" | null`, `statusLabel`.
- `src/receipts/confirmErrors.ts`: `lineErrors(apiError) → Record<lineId, string[]>` from `lines.{id}.*` keys.
- Components (`src/components/receipts/`): `ReceiptStatusBadge`, `QuantityText` (quantity + `QuantitySourceBadge`; "—" + "quantità sconosciuta" for unknown; "stimata" as **text**, colour only extra — NFR accessibility, AC-35), `ReceiptLineRow` (description, quantity, net price, discount, linked product, error text, highlighted border + "Da risolvere" text for unrecognised), `ReceiptHeader` (store, date, printed and computed total), `CatalogProductPicker` (Modal + search over `useCatalogProducts()` + `filterByName`, like `ProvincePicker`), `ConsentNotice`.
- `src/i18n/it.ts`: new `receipts` section; home gains "Scontrini".

| Screen (expo-router path) | Hooks / API calls | States | Native APIs | ACs |
|---|---|---|---|---|
| `src/app/(app)/receipts/index.tsx` | `useReceipts` | loading; error + Riprova; empty: "Nessuno scontrino" + "Carica il primo scontrino" (AC-43); list newest first in server order with store (or "Negozio sconosciuto"), date or "Data non disponibile", total (printed, else computed), "N articoli", `ReceiptStatusBadge`; pull-to-refresh; header button "Carica" | — | 42, 43 |
| `src/app/(app)/receipts/new.tsx` | `useReceiptConsent`, `useAcceptReceiptConsent`, `useUploadReceipt` | consent loading/error; not accepted → `ConsentNotice` ("I file degli scontrini sono elaborati da un servizio esterno, Anthropic (Claude). Insieme al file non inviamo nessun tuo dato personale.") + "Accetto" (AC-50); accepted → formats and limits text, "Scatta foto", "Scegli dalla galleria", "Scegli un file", preview of the chosen file name, "Carica" (no file → "Seleziona un file", AC-5); local pre-check of type and size with the same texts as the server; uploading spinner; 422 `errors.file` under the buttons (AC-2–AC-4); 403 `receipt_consent_required` → shows the notice again; success → `router.replace('/receipts/{id}')` | camera, photo library, document picker | 1–5, 50 |
| `src/app/(app)/receipts/[id]/index.tsx` | `useReceipt` (polling), `useConfirmReceipt`, `useDeleteReceiptLine`, `useUpdateReceiptLine` | loading; 404 → "Scontrino non trovato"; **processing**: spinner "Stiamo leggendo lo scontrino…" (polls, screen stays usable, back allowed; AC-1); **failed**: reason text (unreadable: "Non riusciamo a leggere lo scontrino. Prova con una foto più nitida."; extraction_failed: "Lettura non riuscita. Riprova più tardi.") (AC-21); **to_review**: `ReceiptHeader` + "Modifica" → `edit`; zero lines → "Nessun articolo trovato su questo scontrino" + "Aggiungi riga" (AC-20); section "Righe da risolvere" (unrecognised, highlighted, "Converti in articolo" except void, "Elimina") then item rows → line screen; "Aggiungi riga"; "Conferma" → 422 shows per-line errors and scrolls to the first (AC-31, AC-32), success shows the confirmed state (AC-30); **confirmed**: read-only header and rows with labels (AC-35, AC-36), "Vedi file originale" → `file` (AC-44) | — | 8, 9, 18, 20, 21, 25, 26, 30–33, 35, 36, 44 |
| `src/app/(app)/receipts/[id]/edit.tsx` | `useReceipt`, `useUpdateReceipt` | store, date (gg/mm/aaaa), printed total; 422 per field; save → back | — | 25 |
| `src/app/(app)/receipts/[id]/lines/[lineId].tsx` | `useReceipt`, `useUpdateReceiptLine`, `useDeleteReceiptLine`, `useCatalogProducts` | raw text shown read-only; description; quantity + unit (segmented kg / l / pezzi; typing marks it "inserita da te", AC-29); price; discount; "Collega a un prodotto" → `CatalogProductPicker` / "Scollega" (AC-27); current quantity with its label updates from the server answer (AC-13, AC-28); 422 under each field (AC-38 text); "Elimina riga" with confirmation; 409 → message and back | — | 25, 27–29, 38 |
| `src/app/(app)/receipts/[id]/lines/new.tsx` | `useAddReceiptLine`, `useCatalogProducts` | same form, empty; save → back | — | 20, 25 |
| `src/app/(app)/receipts/[id]/file.tsx` | `downloadReceiptFile` via `useQuery(['receipts', id, 'file'])` | downloading; error + Riprova; image → `expo-image` from the local uri; PDF/HEIC → "Apri" (`Sharing.shareAsync`) | file system, sharing | 44 |
| `src/app/(app)/index.tsx` (changed) | — | link "Scontrini" → `/receipts` | — | 42 |

Guards: the receipt screens live in `(app)`, which the root layout mounts only for Verified Users, so a Guest lands on Login (AC-6) and an Unverified User on Verify email (AC-7), with no new guard code.

## 6. Test strategy
**Backend.** `RefreshDatabase` on PostgreSQL; `Sanctum::actingAs`; factories and states of §3; `Storage::fake('local')`; `$this->app->instance(ReceiptExtractor::class, $fake)`; `Queue::fake()` to assert dispatch on upload; the real job run with the fake extractor (`QUEUE_CONNECTION=sync` in `phpunit.xml`, or `(new ExtractReceipt($r))->handle(...)`) for status transitions; `Event::fake([ReceiptConfirmed::class])`. Fixtures in `tests/Fixtures/Receipts/`: tiny `receipt.jpg`, `receipt.png`, `receipt.webp`, `receipt.heic`, `receipt.gif`, `one-page.pdf`, `two-pages.pdf` (made with `gs` in the container), `not-a-receipt.txt`, `text-named.jpg`, plus `claude/*.json` canned model answers. Tests live in `tests/Feature/Api/V1/Receipt/`, `tests/Feature/Jobs/`, `tests/Unit/Receipt/`, fakes in `tests/Fakes/`.

**Mobile.** Tests in `mobile/src/__tests__/receipts/` and `…/screens/`; `jest.mock('../../api/receipts')`, `jest.mock('../../receipts/pickFile')`; `renderRouter` with a Verified User; RNTL 14 async APIs (`await render`, `await act`); fake timers for polling.

| AC | Test (PHPUnit Class::method or Jest file › name) | Layer | Type |
|---|---|---|---|
| AC-1 | `Receipt/ReceiptUploadTest::test_ac1_accepted_formats_create_a_processing_receipt_and_queue_extraction` (provider: jpg, png, webp, heic, 1-page pdf; file stored under `users/{id}/receipts`, `Queue::assertPushed`), `…::test_ac1_heic_sequence_is_stored_as_heic` (S6: detected `image/heic-sequence` / `image/heif-sequence` stored normalised; a detected type outside the list is a 422 and never a 500) · `screens/receipt-upload.test.tsx › AC-1 uploads the chosen photo and shows the processing state` | api · mobile | feature · component |
| AC-2 | `ReceiptUploadTest::test_ac2_other_formats_are_rejected_listing_the_accepted_ones` (gif, txt, text named `.jpg`; no Receipt, no file) · `receipt-upload.test.tsx › AC-2 shows the accepted formats` | api · mobile | feature · component |
| AC-3 | `ReceiptUploadTest::test_ac3_files_over_5_mb_are_rejected` (5 MB exactly accepted, 5 MB + 1 KB rejected) · `receipt-upload.test.tsx › AC-3 shows the 5 MB limit` | api · mobile | feature · component |
| AC-4 | `ReceiptUploadTest::test_ac4_multi_page_pdf_is_rejected`; `tests/Unit/Receipt/PdfPageCounterTest` · `receipt-upload.test.tsx › AC-4 shows the single-page message` | api · mobile | feature · unit · component |
| AC-5 | `ReceiptUploadTest::test_ac5_missing_file_is_required` · `receipt-upload.test.tsx › AC-5 Carica without a file shows Seleziona un file` | api · mobile | feature · component |
| AC-6 | `Receipt/ReceiptAccessTest::test_ac6_guest_gets_401_and_no_data_on_every_receipt_route` (provider: all MVP routes) · `navigation.test.tsx › AC-6 a Guest opening /receipts lands on Login` | api · mobile | feature · component |
| AC-7 | `ReceiptAccessTest::test_ac7_unverified_user_cannot_upload` (403 `email_unverified`, nothing stored or queued) | api | feature |
| AC-8 | `Jobs/ExtractReceiptTest::test_ac8_success_sets_to_review_with_one_line_per_item`; `ReceiptShowTest::test_ac8_lines_have_description_quantity_unit_source_and_price` · `screens/receipt-detail.test.tsx › AC-8 shows each line with description, quantity, unit, label and price` | api · mobile | feature · component |
| AC-9 | `ExtractReceiptTest::test_ac9_store_date_and_total_are_filled_or_left_empty`; `Unit/Receipt/ExtractedReceiptNormalizerTest::test_ac9_invalid_header_values_become_null` | api | feature · unit |
| AC-10 | `ExtractedReceiptNormalizerTest::test_ac10_pack_notation_keeps_count_and_size_and_totals_2_64_l` · `receipts/format.test.ts › AC-10 formats 4 × 660 ml and 2,64 l` | api · mobile | unit |
| AC-11 | `ExtractedReceiptNormalizerTest::test_ac11_multi_quantity_line_is_2_pieces_at_1_20_for_2_40` | api | unit |
| AC-12 | `ExtractedReceiptNormalizerTest::test_ac12_weighed_line_keeps_weight_and_stated_price` (g converted) | api | unit |
| AC-13 | `Unit/Receipt/QuantityEstimatorTest::test_ac13_r1_estimate_and_rounding` (1,50 / 1,00 kg = 1.500; 3 decimals half-up; pieces nearest, min 1); `ExtractReceiptTest::test_ac13_linked_line_without_quantity_is_estimated_from_the_effective_price` (Override, Province, Roma) | api | unit · feature |
| AC-14 | `ExtractReceiptTest::test_ac14_unlinked_or_unavailable_line_has_unknown_quantity` | api | feature |
| AC-15 | `ExtractReceiptTest::test_ac15_remembered_description_links_the_line` (not another User's link; not a product no longer visible; matched by `description_key`: extra spaces and decomposed accents match); `Unit/Receipt/DescriptionKeyTest::test_ac15_key_ignores_case_spacing_and_accent_encoding` | api | feature · unit |
| AC-16 | `ExtractedReceiptNormalizerTest::test_ac16_discount_reduces_the_preceding_item` (two discounts add up; net never below 0 R5; a leading discount becomes unrecognised); `ReceiptSchemaConstraintsTest::test_r5_net_price_is_generated_and_null_without_price` (NULL `line_price` → NULL `net_price`, not 0; discount larger than price → 0; column is STORED) | api | unit · feature |
| R6 / B1 | `Models/ReceiptListingTest::test_r6_line_without_price_adds_nothing_to_the_computed_total` (and a Receipt whose only line has no price has `computed_total` `"0.00"`, while confirm still blocks that line) | api | feature |
| B2 bounds | `ExtractedReceiptNormalizerTest::test_bound_*`, one test per bound of plan §3 table: `raw_text_is_truncated_to_500`, `long_description_makes_the_line_unrecognised_truncated_to_200`, `line_price_at_100000_makes_the_line_unrecognised`, `line_price_is_rounded_to_2_dp`, `unit_price_at_100000_drops_the_notation`, `pack_count_over_1000_drops_the_notation`, `pack_size_out_of_range_drops_the_notation`, `weight_out_of_range_drops_the_notation`, `pack_total_reaching_1000000_drops_the_notation`, `multi_line_price_reaching_100000_drops_the_notation`, `summed_discount_reaching_100000_makes_that_discount_unrecognised`; `ExtractReceiptTest::test_out_of_range_model_values_never_fail_the_receipt` (every bound at once → `to_review`, no exception) | api | unit · feature |
| AC-17 | `ExtractedReceiptNormalizerTest::test_ac17_non_item_lines_are_not_recorded` | api | unit |
| AC-18 | `ExtractedReceiptNormalizerTest::test_ac18_unclear_and_invalid_lines_are_unrecognised_with_raw_text`; `ReceiptShowTest::test_ac18_unrecognised_lines_are_left_out_of_the_computed_total` | api | unit · feature |
| AC-20 | `ExtractReceiptTest::test_ac20_no_items_found_sets_to_review_without_lines`; `ReceiptLineTest::test_ac20_owner_adds_a_line_by_hand` · `receipt-detail.test.tsx › AC-20 shows Nessun articolo trovato and Aggiungi riga` | api · mobile | feature · component |
| AC-21 | `ExtractReceiptTest::test_ac21_unreadable_file_sets_failed`, `…::test_ac21_permanent_error_sets_failed_and_reports`, `…::test_ac21_transient_errors_are_retried_then_fail`; `Unit/Receipt/ClaudeErrorClassifierTest`, `ClaudeResponseMapperTest::test_ac21_refusal_and_max_tokens_are_permanent` · `receipt-detail.test.tsx › AC-21 shows the failure message` | api · mobile | feature · unit · component |
| AC-22 | `ExtractedReceiptNormalizerTest::test_ac22_storno_and_reso_are_void_unrecognised_and_never_applied` | api | unit |
| AC-25 | `Receipt/ReceiptReviewTest::test_ac25_owner_edits_the_header` (purchase date before 2000-01-01 → 422, S3), `ReceiptLineTest::test_ac25_owner_edits_adds_and_deletes_lines`, `…::test_ac25_confirmed_or_processing_receipt_is_not_editable` (409) · `screens/receipt-line.test.tsx › AC-25 saves description, quantity and price`; `screens/receipt-edit.test.tsx › AC-25 saves store, date and total` | api · mobile | feature · component |
| AC-26 | `ReceiptLineTest::test_ac26_unrecognised_line_is_converted_or_discarded`, `…::test_ac26_void_line_can_only_be_discarded` · `receipt-detail.test.tsx › AC-26 void lines offer only Elimina` | api · mobile | feature · component |
| AC-27 | `ReceiptLineLinkTest::test_ac27_linking_estimates_and_remembers_the_description`, `…::test_ac27_explicit_or_typed_quantity_is_kept_when_linking`, `…::test_ac27_unavailable_product_is_rejected` (R13), `…::test_unlinking_forgets_the_remembered_link`, `…::test_b3_empty_or_over_200_char_description_links_without_remembering` · `receipt-line.test.tsx › AC-27 picking a product shows the estimated quantity` | api · mobile | feature · component |
| AC-28 | `ReceiptLineLinkTest::test_ac28_price_change_recomputes_an_estimated_quantity` (also discount change; explicit and user-entered unchanged); `Unit/Receipt/LineQuantityResolverTest` | api | feature · unit |
| AC-29 | `ReceiptLineTest::test_ac29_typed_quantity_is_user_entered` (also on add; clearing it returns to estimate or unknown), `…::test_ac29_typed_quantity_on_a_pack_line_clears_the_pack` (N3) · `receipt-line.test.tsx › AC-29 typed quantity shows inserita da te` | api · mobile | feature · component |
| AC-30 | `Receipt/ReceiptConfirmTest::test_ac30_valid_receipt_is_confirmed_listed_and_announced` (`ReceiptConfirmed` dispatched; transition test S4: `status`, `confirmed_at` set in one update, `failure_reason` null) · `receipt-detail.test.tsx › AC-30 Conferma shows the confirmed receipt` | api · mobile | feature · component |
| AC-31 | `ReceiptConfirmTest::test_ac31_unrecognised_lines_block_with_an_error_per_line` · `receipt-detail.test.tsx › AC-31 highlights the unresolved lines` | api · mobile | feature · component |
| AC-32 | `ReceiptConfirmTest::test_ac32_invalid_item_lines_block_with_an_error_per_line` (provider: empty description, null price — with a discount set, so `net_price` stays NULL and is not read as 0 (B1) —, quantity 0) · `receipt-detail.test.tsx › AC-32 shows the error on each invalid line`; `receipts/confirmErrors.test.ts` | api · mobile | feature · component · unit |
| AC-33 | `ReceiptReviewTest::test_ac33_edits_are_kept_and_the_receipt_stays_to_review` (re-GET after edits) | api | feature |
| AC-35 | `ReceiptShowTest::test_ac35_quantity_source_is_returned_for_every_line` · `components/QuantityText.test.tsx › AC-35 shows stimata as text and — with quantità sconosciuta`; `receipt-detail.test.tsx › AC-35 confirmed receipt keeps the labels` | api · mobile | feature · component |
| AC-36 | `ReceiptConfirmTest::test_ac36_confirms_without_purchase_date` · `receipts/format.test.ts › AC-36 null date is Data non disponibile`; `receipts-list.test.tsx › AC-36 shows Data non disponibile` | api · mobile | feature · unit · component |
| AC-38 | `ReceiptLineTest::test_ac38_negative_price_is_rejected_with_the_message` (`-1,50`, `-0.01`; line unchanged) · `receipt-line.test.tsx › AC-38 shows the negative price message` | api · mobile | feature · component |
| AC-42 | `Receipt/ReceiptListTest::test_ac42_lists_only_own_receipts_with_fields`, `…::test_ac42_sorted_by_purchase_date_then_upload_date` · `screens/receipts-list.test.tsx › AC-42 shows store, date, total, items and status` | api · mobile | feature · component |
| AC-43 | `ReceiptListTest::test_ac43_no_receipts_returns_an_empty_list` · `receipts-list.test.tsx › AC-43 empty state offers Carica il primo scontrino` | api · mobile | feature · component |
| AC-44 | `ReceiptShowTest::test_ac44_confirmed_receipt_has_lines_and_file`; `Receipt/ReceiptFileTest::test_ac44_owner_gets_the_original_bytes_and_type` · `receipt-detail.test.tsx › AC-44 confirmed receipt is read-only with Vedi file originale`; `screens/receipt-file.test.tsx › AC-44 shows a downloaded image`, `› AC-44 opens a PDF with the system viewer` | api · mobile | feature · component |
| AC-48 | `ReceiptAccessTest::test_ac48_another_users_receipt_is_404_on_every_route` (provider: show, update, lines store/update/destroy, confirm, file; body equals an unknown id's; nothing changed), `…::test_ac48_a_line_of_another_receipt_is_404` (scoped binding) | api | feature |
| AC-49 | `ReceiptFileTest::test_ac49_only_the_owner_can_download` (other User 404, Guest 401), `…::test_ac49_files_are_not_on_a_public_disk` | api | feature |
| AC-50 | `Receipt/ReceiptConsentTest::test_ac50_upload_requires_consent` (403 `receipt_consent_required`, nothing stored), `…::test_ac50_accepting_records_provider_and_time`, `…::test_ac50_consent_names_the_provider_and_is_asked_again_for_another`; `Unit/Receipt/ClaudeRequestBuilderTest::test_r14_request_has_only_the_file_and_fixed_instructions` (no name, email, id, Province; no `metadata`); `ReceiptImagePreparerTest::test_r14_metadata_is_stripped_and_heic_becomes_jpeg` · `receipt-upload.test.tsx › AC-50 notice names Anthropic and must be accepted before uploading` | api · mobile | feature · unit · component |
| AC-19 (later) | `ReceiptShowTest::test_ac19_total_mismatch_warning_over_one_cent` (0.01 no warning; null printed total no warning) · `receipt-detail.test.tsx › AC-19 shows both amounts and the difference` | api · mobile | feature · component |
| AC-23 (later) | `ReceiptShowTest::test_ac23_possible_duplicate_links_the_other_receipt` (not failed; any of the three empty → no warning) · `receipt-detail.test.tsx › AC-23 shows the warning with a link and still confirms` | api · mobile | feature · component |
| AC-24 (later) | `ReceiptRetryTest::test_ac24_no_retry_without_file`; `ReceiptLineTest::test_ac24_adding_a_line_to_an_expired_failed_receipt_moves_it_to_review` (transition S4: `failure_reason` null in the same update) · `receipt-detail.test.tsx › AC-24 offers add lines and delete instead of retry` | api · mobile | feature · component |
| AC-34 (later) | `ReceiptReopenTest::test_ac34_reopen_sets_to_review_and_allows_edits_and_confirm` (transition S4: `confirmed_at` null in the same update) · `receipt-detail.test.tsx › AC-34 Riapri moves to review` | api · mobile | feature · component |
| AC-37 (later) | `ReceiptReopenTest::test_ac37_reopen_does_not_recompute_estimates`; `RecomputeReceiptEstimatesTest::test_ac37_reopened_estimate_follows_price_and_effective_price_changes` (blocked) | api | feature |
| AC-39 (later) | `RecomputeReceiptEstimatesTest::test_ac39_confirmed_receipts_never_change` (blocked) | api | feature |
| AC-40 (later) | `RecomputeReceiptEstimatesTest::test_ac40_estimates_in_review_follow_override_province_and_import_changes`, `…::test_ac40_explicit_and_user_entered_are_kept`, `…::test_ac40_unavailable_product_follows_spec_001_ac48` (blocked) | api | feature |
| AC-45 (later) | `ReceiptDeleteTest::test_ac45_deletes_receipt_lines_and_file` · `receipt-detail.test.tsx › AC-45 asks for confirmation before deleting` | api · mobile | feature · component |
| AC-46 (later) | `Console/Receipt/PruneReceiptFilesTest::test_ac46_files_older_than_120_days_are_deleted_whatever_the_status` (119 days kept; lines unchanged) | api | feature |
| AC-47 (later) | `ReceiptShowTest::test_ac47_file_not_available_after_deletion` · `receipt-detail.test.tsx › AC-47 shows the no longer available message` | api · mobile | feature · component |
| AC-21, AC-48, AC-49 later parts | `ReceiptRetryTest::test_ac21_retry_requeues_a_failed_receipt` (transition S4: `failure_reason` and `extracted_at` null in the same update); `ReceiptAccessTest` provider gains retry, reopen, delete; `ReceiptFileTest::test_ac49_deleted_file_is_not_served_to_anyone` (410) | api | feature |

Cross-cutting: `tests/Feature/Database/ReceiptSchemaConstraintsTest` (every named CHECK incl. `receipts_purchase_date_check`, `file_size` 0 and 5242881, `pack_count` 1001, `raw_text` 501 chars, the extended unrecognised check, empty `description_key`; generated `net_price` incl. the NULL `line_price` case; the deferrable `(receipt_id, position)` unique key accepts a swap inside one transaction with `SET CONSTRAINTS … DEFERRED`; `nullOnDelete` on lines and cascade on links when a catalog product is deleted, cascade from users and receipts); `ExtractReceiptTest` transition tests for processing → to_review and processing → failed (S4: whole row asserted); `Auth/DeleteAccountTest::test_ac39_…` (Receipts, lines, links, files and consent gone) and `…::test_ac40_…` (other Users' Receipts and the catalog remain); `RouteContractTest` rows for every new route; `ClaudeReceiptExtractorTest` (request sent through a mocked HTTP layer, or the smoke command, §4b); mobile `receipts/hooks.test.tsx` (polling stops when not `processing`; mutations replace the detail cache), `api/client.test.ts` (FormData body: no JSON, no Content-Type), every new screen `› shows a generic message on a server error`.

## 7. Risks, trade-offs, alternatives considered
- **Production image must have Imagick with Ghostscript** (PDF page count, WebP/PNG conversion). **HEIC (2026-12-14, found in A3):** Imagick lists HEIC/HEIF, but the container's libheif has only the AOM (AV1) plugins and no HEVC decoder, so iPhone HEIC files fail with "Unsupported codec". Decision (user): HEIC is rejected in the MVP; task P11 adds `libheif-plugin-libde265` to the dev and production images and accepts HEIC again. The schema keeps `image/heic`/`image/heif` in `receipts_file_mime_type_check` for that.
- **Tall receipts and image downscaling.** A long receipt downscaled to 1568 px may become hard to read. `max_image_edge` is configurable; the later accuracy task measures it and may raise the edge or split the image into overlapping tiles.
- **Model output drift.** Structured outputs guarantee the shape, not correctness. PHP validates every value; invalid lines become unrecognised (the owner resolves them), never a silent wrong price.
- **EU processing (R14)** is not available on the first-party API (§4b). MVP processes globally under R14's "where offered"; Vertex `eu` is a contained swap (§9 D1).
- **Cost and abuse:** ≈ $0.02–0.05 per receipt; limiter 20/hour and 60/day per User.
- **Stuck `processing`** only if a worker dies; the queue re-delivers after `retry_after`. Later hardening: a scheduled sweeper that fails Receipts `processing` for more than 15 minutes.
- **Queue worker:** extraction needs a running worker (`php artisan queue:work`); dev adds a `queue` service to `compose.yaml` (same image, command `php artisan queue:work --tries=3 --timeout=85`); production needs a supervised worker.
- **Remembered link key:** "exact printed description" (R13) is implemented as `description_key` = `CatalogProduct::nameKey()` (D6 b): case, spacing and accent encoding are ignored, accents still distinguish, so `COCA COLA` and `Coca Cola` share a link. Unlinking forgets the link (§9 D3).
- **Unknown quantities on confirmation:** allowed (AC-35 shows "—" after confirmation); spec 003 ignores them (only `explicit`/`user_entered` learn).
- **Estimate of 0 kg** (tiny price) stays 0.000 and blocks confirmation (AC-32) until typed; R1 only sets a minimum for pieces.
- **Rejected alternatives**
  - Converting HEIC on the phone (expo-image-manipulator): one more dependency, and files picked from Files would still need a server path; Imagick already reads HEIC in the container.
  - Rejecting HEIC with 422: contradicts AC-1 and R8. Chosen anyway for the MVP on 2026-12-14 (see the HEIC risk above); P11 restores it.
  - Letting the model compute quantities and totals: not deterministic, not testable; PHP owns R1–R5.
  - A self-hosted OCR engine: excluded by spec §8.
  - Calling Claude synchronously in the upload request: violates the queue convention and the NFR "never blocked".
  - Storing `computed_total`/`items_count` on `receipts`: can drift; sub-selects are cheap at this size.
  - A `receipt_line_discounts` table: discounts only ever reduce the preceding item (R5); one `discount` column suffices.
  - Signed temporary URLs for the file: anyone holding the link could open it within its lifetime (AC-49); bearer-authenticated download instead.
  - A server-side product search endpoint: the catalog list is already cached in the app and small.
  - A whole-receipt `PUT` with all lines: harder 422 mapping and lost-update risk; per-line PATCH keeps AC-33 trivial.
  - Generic `status` CHECK on `estimated ⇒ product not null`: would turn `nullOnDelete` into a blocking FK.

## 8. Rollout
- Pre-launch, no feature flag. Migrations create empty tables and add two nullable columns to `users`.
- **Order:** A1 (schema, db review) → A2 (pure logic) → A3 (consent, upload) → A4 (job with the fake) → A5 (Claude, after dependency approval) → A6–A8; M-track in parallel from the contract (§4).
- **Env:** `ANTHROPIC_API_KEY` (server only, never in `mobile/.env`), `RECEIPT_EXTRACTION_MODEL`, `RECEIPT_EXTRACTION_EFFORT`. A queue worker must run.
- **Before production:** confirm Anthropic's commercial terms on training and retention (§4b) and decide D1; the later retention task (AC-46) must ship **before any real User's file is 120 days old**, with the scheduler (`schedule:run` every minute) running.

## 9. Open decisions for the user
- **D1 EU processing (R14).** (a) MVP on the first-party Claude API with global processing (R14 "where offered"; default), or (b) Claude on Google Vertex AI `eu` (needs a GCP project and Vertex credentials; same SDK, a second extractor class). **Decided 2026-12-13: (a)**; revisit before production.
- **D2 Model.** `claude-opus-5-5` (default, ≈ $0.02–0.05/receipt) vs `claude-haiku-5-5` (< $0.01) after measuring accuracy on a sample of real receipts (later task, needs the sample from the user). Only config changes.
- **D3 Unlinking forgets the remembered link** (default yes), so a wrong automatic match does not come back on the next receipt.
- **D4 Confirming a Receipt with no lines** is allowed (spec AC-30 as written). Alternative: require at least one Purchased item line (would need a spec change).
- **D5 Dev queue worker** as a new `queue` service in `compose.yaml` (default) vs running `queue:work` by hand.
- **D6 Remembered-link key (R13).** (a) squish + Unicode NFC: exactly R13's "exact printed description", case-sensitive (default, as the spec is written). (b) spec 001's `CatalogProduct::nameKey()`, which also case-folds, so `COCA COLA` and `Coca Cola` share one link — **recommended** (receipts of different stores print the same item in different case), but it changes R13's wording. **Decided 2026-12-13: (b)**; spec R13 amended. Either way `description_key` exists from migration 3; switching is a change to `ReceiptDescriptionLink::key()` only (plus re-keying existing rows if any exist by then).

## 10. Dependencies requiring approval
- **Composer:** `anthropic-ai/sdk` (official Anthropic PHP SDK) and `guzzlehttp/guzzle` as an explicit requirement (already installed transitively; constraint `^8.6` = the installed 8.6.4, corrected 2026-12-14 from a wrong `^7`). **Approved by the user 2026-12-13**; installed in task A5.
- **Expo (`npx expo install`):** `expo-image-picker`, `expo-document-picker`, `expo-file-system` (direct; already transitive at 58.0.16), `expo-sharing`. **Not approved yet** (2026-12-13): tasks M3 and M6 stay `blocked` until approved.
- **Runtime (no package change in the MVP):** Imagick and Ghostscript in the production image (present in the dev container). Later (P11): system package `libheif-plugin-libde265` in both images, to be approved with P11.

## 11. DB design review (2026-12-13), folded in
- **B1** `net_price` = `CASE WHEN line_price IS NULL THEN NULL ELSE GREATEST(line_price - discount, 0) END`, explicitly `STORED`, nullable; a missing price never counts as €0 in the computed total or in AC-32 (§2, §4, §6).
- **B2** the normaliser enforces exactly the column scales and ranges; out-of-range notation → `none`, out-of-range amount or description → unrecognised line with truncated text; `pack_count` ≤ 1000 CHECK; one test per bound (§2, §3, §6).
- **B3** remembered link only for a non-empty key ≤ 200 chars, else link without remembering; `raw_text` ≤ 500 CHECK, truncated by the normaliser (§2, §3).
- **S1** `receipt_description_links.description_key` (PHP-computed, unique per User, no length cap) next to `description` (display); D6 on the key function (§2, §3, §9).
- **S2** `(receipt_id, position)` unique deferrable initially immediate; gaps allowed (§2).
- **S3** `purchase_date ≥ 2000-01-01` in validation and as a named CHECK (§2, §4).
- **S4** every status transition is one UPDATE with its dependent columns; a transition test each, later ones included (§3, §6).
- **S5** `file_deleted_at` ships in migration 1; the retention migration only adds the CHECK and the partial index, with an explicit `down()` (§0, §2, §2b).
- **S6** `file_size` CHECK as a hard ceiling; mime normalised (`*-sequence`) and anything else refused with 422 before insert (§2, §3, §4, §6).
- **N1** later partial index options noted in §2b only. **N3** unrecognised CHECK extended (no pack, unit price, discount); typing a quantity on a pack line clears the pack. **N4** migration 4 `down()` drops the CHECK `IF EXISTS` then the columns.

## Change log
- 2026-12-13: Plan created (status draft): MVP slice §0, full design §1–§8, open decisions D1–D5, dependencies needing approval §10.
- 2026-12-13: db review folded (§11: B1–B3, S1–S6, N1, N3, N4); new open decision D6 (remembered-link key). Status stays draft.
- 2026-12-13: Approved by the user. D1 (a), D6 (b) decided; D2–D5 defaults accepted; Composer `anthropic-ai/sdk` + `guzzlehttp/guzzle:^7` approved; Expo packages not yet approved (M3, M6 blocked).
