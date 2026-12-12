---
spec: 001
status: approved         # draft | approved
---

# Technical plan: Reference prices

Replaces the plan of 2026-12-08 (shared and personal reference prices, catalog lock, conversion into Overrides), which the redesign of 2026-12-11/12 made obsolete.

## 0. MVP slice (2026-12-12)
The user split delivery into an **MVP** (minimum working prototype) and a **phase 2**. This section says what the MVP builds and how it differs from the full design. Sections 1 to 10 below remain the **full design and the phase 2 reference**; where they disagree with this section, this section wins for the MVP. `tasks.md` (A-, M- and P-tasks) is the authoritative order and supersedes the task numbers (T1–T24) and the order in §8.

**MVP flow:** a Guest registers with a Province → sees the Reference price list priced by their Province, then Roma, else hidden → sets or removes their own Override. The Operator imports a MIMIT file with `catalog:import`.

**MVP ACs:** AC-1, AC-3, AC-5 to AC-14, AC-16, AC-17, AC-22 to AC-25, AC-27 to AC-29, AC-37 to AC-40, AC-47, AC-55; rules R1, R2, R4, R5, R8, R10, R11. Partial: AC-9 and R9 (range shown, no warning), AC-12 (printed report only, no stored record), AC-29 (Create account picker only), AC-55 (refusal only, nothing recorded), R6 (Province required at registration only).
**Phase 2 ACs:** AC-19, AC-20, AC-21, AC-30 to AC-34, AC-42 to AC-46, AC-48, AC-49 to AC-54, R12, and the rest of AC-12, AC-29, AC-55, R6, R9.

### 0a. What the MVP implements
- **Data model (§2), migrations in this order:** 1 `create_provinces_table`, 2 `add_province_to_users_table` (nullable, as in §2), 3 `create_catalog_products_table`, 4 `create_reference_prices_table` **without `import_run_id`**, 5 `create_price_overrides_table`. Every other column, CHECK, index and FK of §2 for these tables is unchanged. Rollback proof: `migrate:rollback --step=5`. A db-designer review of these five migrations closes task A2.
- **Domain (§3):** models `Province`, `User` changes, `CatalogProduct` (with `nameKey()` NFC, `withPricesFor`, `visibleTo`, `isVisibleTo`), `ReferencePrice` (no `fromRun` state), `PriceOverride`; enum `CatalogUnit`; `NormalizesDecimalInput`, `PriceValidationRules`, `ProvinceValidationRules`; `CatalogProductPolicy` (404 for products not visible); uniform 404 body. Actions `SetPriceOverride` and `RemovePriceOverride` **without events** (same upsert and delete). The scopes keep the "Override exists" term of §2, so phase 2 needs no scope change for AC-45.
- **API (§4), MVP endpoints only:**

| Method | URI | Name | Middleware | Request | Response | Errors | ACs |
|---|---|---|---|---|---|---|---|
| GET | /provinces | v1.provinces.index | throttle:60,1 | — | 200 `ProvinceResource` collection (`it-x-icu` order) | 429 | 29 |
| POST | /auth/register (changed) | v1.auth.register | throttle:auth-guest | + `province` (ISTAT code, required, exists) | 201 `NewSessionResource`, user with `province` | 422 `errors.province`, 429 | 27, 28 |
| GET | /me (changed) | v1.me.show | auth:sanctum | — | 200 `UserResource` + `province` (`{code, name}` or null) | 401 | (supports the list header) |
| GET | /catalog-products | v1.catalog-products.index | auth:sanctum, verified | — | 200 `CatalogProductResource` collection, flat, `name_key COLLATE "it-x-icu", unit, id` | 401, 403 `email_unverified` | 1, 5, 6, 9, 38, 39 |
| GET | /catalog-products/{catalogProduct} | v1.catalog-products.show | auth:sanctum, verified | — | 200 `CatalogProductResource` | 401, 403, 404 | 9, 37, 39 |
| PUT | /catalog-products/{catalogProduct}/override | v1.catalog-products.override.update | auth:sanctum, verified | `price` | 200 `CatalogProductResource` | 401, 403, 404, 422 `errors.price` | 3, 7, 16, 37, 40 |
| DELETE | /catalog-products/{catalogProduct}/override | v1.catalog-products.override.destroy | auth:sanctum, verified | — | 204 | 401, 403, 404 | 8, 16 |

  Resource shapes are those of §4 (`catalog_price` stays nullable in the contract and in `types.ts`, so phase 2's AC-45 changes nothing). No `province` middleware and no `province_required` body in the MVP. Other methods on `/catalog-products[/{id}]` answer 405 (AC-17).
- **`mobile/src/api/types.ts` (MVP):** `Province`, `CatalogUnit`, `CatalogPrice`, `CatalogProduct`, `SetOverridePayload`; `User.province: Province | null`; `RegisterPayload.province: string`. Not yet: `ProvinceRequiredBody`, `ChangeProvincePayload`.
- **Mobile (§5):** `src/api/provinces.ts` (`listProvinces` only), `src/api/catalog.ts`, `useProvinces`, `useCatalogProducts`, `useCatalogProduct`, `useSetOverride`, `useRemoveOverride`; `src/format/money.ts` (`formatPrice`, `formatUnitPrice`, `formatRange`, `formatReferenceMonth`, `unitLabel`); `src/catalog/filter.ts` (`filterByName` only); `ProvincePicker`; Create account Provincia field; `PriceRow`, `SourceLine`; screens `(app)/reference-prices/index.tsx` and `[id].tsx`; home link; delete-account text (T23). No new dependencies.

### 0b. MVP simplifications
- **Import (replaces §3b steps 0–2, 7 and 8 for the MVP).** `ImportStarterCatalog(string $path, string $sourceName): ImportResult` (an in-memory readonly result: counts and the list of skipped and warning rows, or a failure message). The whole run is **one DB transaction** on the default connection:
  1. Begin the transaction and run `SELECT pg_try_advisory_xact_lock(hashtextextended('starter_catalog_import', 0))` as its first statement. If it returns `false`, roll back and return a refused result **before opening the file** (AC-55): the command prints "another import is running" (`catalog.import.another_running`) and exits 1. Nothing is recorded, because there is no log in the MVP. The lock is released automatically at commit or rollback, so there is no unlock call, no session lock, no pid or `pg_locks` check, and no `import_connection` setting (a transaction-level lock also stays correct behind a transaction-pooling proxy).
  2. Read and parse (§3b steps 3–5, unchanged: `CatalogCsvReader`, `CatalogRowParser`, `UnitSuffixParser`, `RowSelection`, every AC-12/23/24 reason).
  3. Upsert products and prices (§3b step 6, unchanged except that `import_run_id` is not written and not compared). `RETURNING (old.id IS NULL)` still yields created, updated and unchanged counts for the report.
  4. Commit. On any exception (missing or unreadable file, missing required field, unexpected error) the transaction rolls back, the catalog is exactly as before (R8), the error is `report()`ed when unexpected, and the command prints the message and exits 1.
  - No `import_runs` or `import_run_rows` tables, no `reference_prices.import_run_id`, no `running` state, no interrupted-run clean-up, no `ImportRunPrinter` from a stored record, no `catalog:import-runs`. The command prints the report **from the in-memory result**: counts (rows imported, imported with a warning, skipped; products created; prices created, updated, unchanged), then a table of skipped and warning rows (line, product, province code, reason). Exit 0 when completed.
  - Tests run inside `RefreshDatabase`'s transaction, so `DB::transaction` becomes a savepoint and the xact lock is held until the test ends. That is harmless: advisory locks are re-entrant for the same session (an AC-13 re-run in the same test acquires it again), and the AC-55 test holds the lock from a second connection (`pgsql_lock_holder`, §6).
  - `config/catalog.php`: `default_source_name`, `import_chunk_size`.
- **No Province gate.** No `province` middleware, no `403 province_required`, no Choose province screen, no `needs-province` session status. Registration requires a Province (AC-27, AC-28), so only development accounts created before 001 have `province_id = null`.
  - **MVP behaviour for a User with a null Province (temporary, until phase 2's gate):** no special code. In `withPricesFor`/`visibleTo` the join `up.province_id = :province` with a null `:province` matches nothing, so such a User sees **Roma prices only** (flagged `is_roma_price`, labelled "prezzo di Roma") plus their own Overrides, and products without a Roma price are hidden. Every endpoint works for them; `GET /me` returns `province: null` and the list header omits the Province name. Pinned by `CatalogProductListTest::test_mvp_user_without_province_sees_roma_prices_only`, which phase 2 replaces with the AC-43 refusal.
- **No Province change and no events.** No `PUT /me/province`, no `ChangeProvince` Action, no change-province screen, no `EffectivePricesChanged` or `StarterCatalogImported` (spec 002 has not started; phase 2 adds both and their dispatch points of §3 and §3b).
- **List (AC-5, AC-47):** a flat `FlatList` in the server's Italian order (`it-x-icu`), a header with the Province name (when not null) and the name filter. No category grouping (AC-46) and no empty-state hints (AC-19, AC-20): the one `ListEmptyComponent` shows the AC-47 "no product matches" text whether the filter or the catalog is empty. States: loading, error with Riprova, empty, success, pull-to-refresh.
- **Detail (AC-9, AC-3, AC-7, AC-8):** name, unit, catalog price with "prezzo di Roma" when it applies, "Fonte: …, ottobre 2026", the range when present; "Il tuo prezzo" field with Save (422 under the field) and "Rimuovi il mio prezzo" with a plain confirmation; 404 state. No out-of-range warning (AC-21) and no "the product will disappear" wording (AC-45).
- **Provinces seeder:** in the MVP the user supplies `database/fixtures/Provinces/istat_provinces.csv` with at least `058 Roma` and `072 Bari`; the full official ISTAT list comes in phase 2. `ProvinceSeeder` upserts by code and never deletes; the duplicate-name and missing-code warnings come in phase 2. It skips the header line and reads the first two columns as code and name, so the header may be `istat_code,name` or `Codice,Provincia` (the file now in the working tree uses the latter, with CRLF line ends, which the reader must accept). Tests use `Province::factory()` and `tests/Fixtures/Provinces/provinces.csv`, never the real file.

### 0c. MVP test strategy deltas (§6)
§6 stays the full mapping. In the MVP:
- Not written yet (phase 2): every AC-19, AC-20, AC-21, AC-30 to AC-34, AC-42 to AC-46, AC-48 to AC-54 test; `CatalogImportLockTest`; `test_interrupted_running_run_is_marked_failed_by_the_next_run`; the `import_runs`/`import_run_rows` and `import_run_id` parts of `CatalogSchemaConstraintsTest`; the `ChangeProvince` part of `hooks.test.tsx`; `queryClient.test.ts › AC-43`.
- Changed for the MVP: `test_ac12_printed_report_matches_the_stored_run` → `test_ac12_printed_report_lists_counts_and_skipped_and_warning_rows`; `test_ac55_second_run_is_refused_before_reading_and_recorded_failed` → `test_ac55_second_run_is_refused_before_reading` (exit 1, message printed, catalog unchanged, missing file path not reported); `test_ac7_override_applies_after_a_province_change` → `test_ac7_override_applies_whatever_the_province` (the test sets `province_id` directly); `test_ac14_…` no longer checks `import_run_id`; `Auth/ProfileTest::test_ac30_me_includes_the_province` → `test_me_includes_the_province_or_null` (AC-30 is the Profile screen, phase 2).
- New for the MVP: `ImportStarterCatalogTest::test_r8_failed_run_changes_nothing_and_exits_non_zero` (provider: missing file, missing required field, unexpected error via the temporary `reference_prices` trigger); `CatalogProductListTest::test_mvp_user_without_province_sees_roma_prices_only`.

### 0d. Deferred to phase 2 (design in §1–§10 unchanged)
- Province gate: `EnsureUserHasProvince` (`province` middleware, 403 `province_required`), `needs-province` status, Choose province screen, `queryClient` handling (AC-42, AC-43, AC-44).
- Province change: `PUT /me/province`, `ChangeProvince`, Profile "Cambia provincia" and its screen (AC-30 to AC-34, AC-45, AC-48 hook) and the events `EffectivePricesChanged` (also dispatched by `SetPriceOverride`/`RemovePriceOverride`) and `StarterCatalogImported`.
- Import log: migrations `create_import_runs_table` and `add_import_run_id_to_reference_prices_table` (nullable, `nullOnDelete`, index, as in §2), run recording, `catalog:import-runs` (AC-12 stored record, AC-49 to AC-54, AC-55 record). **Lock decision at the start of that task:** the MVP xact lock is likely still sufficient if the `completed` record is written inside the data transaction (as §3b 7a already does) and a refused or failed run's record is written in autocommit after the rollback; then no `running` state is needed. Switch to the session lock of §3b (S2 hardening) only if the Operator must see runs that were killed mid-way (Q5).
- Out-of-range warning (AC-21: `parseDecimalInput`, `compareDecimals`, `Alert.alert`), category grouping with `SectionList` and `categories.ts` (AC-46), empty-catalog message and no-Override hint (AC-19, AC-20).
- Full official ISTAT Province file and the seeder's warnings (R6, old T14).

## 1. Approach summary
- **Catalog only, shared by everyone.** Three catalog tables: `provinces` (official ISTAT list), `catalog_products` (name without unit suffix + unit + category) and `reference_prices` (one row per product and Province: average, optional min/max, reference month, source name). Users own exactly one kind of row: `price_overrides` (one per User and product). Nothing a User does ever writes to the catalog, so no catalog lock between Users and the import is needed.
- **Effective reference price (R1) has one source of truth:** the query scope `CatalogProduct::withPricesFor(User)`. A single statement `LEFT JOIN`s the caller's Override, the Reference price of the caller's Province and the Roma one (ISTAT `058`, a constant, R11), and selects `effective_price = COALESCE(override, province, roma)`, the applicable catalog price and an `is_roma_price` flag. `CatalogProduct::visibleTo(User)` = "Override exists OR Province price exists OR Roma price exists" (AC-39, AC-45). The list, the show endpoint, the Override endpoints, spec 002's estimates/linking and spec 003 all use these two scopes.
- **Province is a nullable `users.province_id`** (existing accounts have none). A new middleware `province` returns `403 {code: "province_required"}` to a Verified User without a Province on every 001 route and every spec 000 profile change except sign-out and account deletion (AC-43). Registration requires it (AC-27, AC-28). `PUT /me/province` sets or changes it without a password (AC-31, AC-44). `GET /provinces` is public (AC-29).
- **Overrides are a singleton sub-resource** `/catalog-products/{id}/override` (PUT set, DELETE remove) that always acts on `$request->user()`: no Override id ever appears in a URL, so AC-16 holds by construction. The Policy returns 404 for a product that is not visible to the caller (AC-37, AC-40). Products and Reference prices have no write routes at all (AC-17).
- **Import = Artisan command `catalog:import {file} {--source=}`** running the Action `ImportStarterCatalog`: session advisory lock `pg_try_advisory_lock(hashtextextended('starter_catalog_import', 0))` taken **before reading the file** (AC-55) → `import_runs` row written in autocommit (outcome `running`) → pure-PHP parsing and row selection (R4 units, R5 name key, AC-12/23/24 reasons) → **one transaction** with set-based upserts (`INSERT … ON CONFLICT … DO UPDATE … WHERE … IS DISTINCT FROM … RETURNING (old.id IS NULL)`, verified on PostgreSQL 18.7 `testing`) **and** the run's `completed` update and its `import_run_rows`, so a completed record and the catalog change commit together. Only a failure record is written outside, after the rollback (AC-49 to AC-51). The printed report is rendered from the stored record, so both always agree (AC-12, R12). `catalog:import-runs {id?}` lists or shows runs (AC-52, AC-53); there is no HTTP route for them (AC-54).
- **Hooks for spec 002:** two events dispatched after commit, with no listener in 001: `EffectivePricesChanged(userId, ?catalogProductIds)` (Override set/changed/removed, Province change) and `StarterCatalogImported(importRunId)` (each changed Reference price carries `import_run_id`). Spec 002 listens to them for its AC-39/AC-40 and for 001 AC-34/AC-48.
- **Mobile:** a required `choose-province` screen driven by a new session status `needs-province`; a Provincia picker on Create account and in the Profile; two screens `(app)/reference-prices/index.tsx` (grouped `SectionList` with name filter, AC-46/AC-47) and `[id].tsx` (source, range, set/remove Override, out-of-range warning with `Alert.alert`, AC-21). **No new dependencies** on either side (`intl` and `bcmath` are loaded in the PHP 8.5.13 container; RN core `Modal`, `SectionList`, `FlatList` and `Alert` cover the UI).

## 2. Data model (PostgreSQL)
House rules (db-designer, spec 000 migrations): `id()` bigint identity PKs, a lowercase ULID `public_id` only for entities in URLs, **named** CHECKs added with `DB::statement`, explicit FK behaviour, `timestampsTz(6)`, `numeric` money, reversible migrations that `DROP CONSTRAINT IF EXISTS` each named constraint before dropping the table.

**Money and units.** Unit prices are `numeric(10,4)` EUR per kg, per l or per piece, with `0 < price < 100000` (validation and import use the same bounds). Four decimals keep conversions exact enough (a €0,99 `(750 Ml)` bottle is €1,3200/l). Units are `kg`, `l`, `piece` (PHP enum `CatalogUnit`, shared with specs 002 and 003, R4). Amounts travel as decimal strings (`"1.2000"`), never floats.

| Table | Column | Type | Null | Default | Index / constraint | Notes |
|---|---|---|---|---|---|---|
| provinces | id | bigint identity | no | — | PK | internal; API uses `istat_code` |
| provinces | istat_code | char(3) | no | — | `provinces_istat_code_unique`; `provinces_istat_code_check`: `CHECK (istat_code ~ '^[0-9]{3}$')` | R6; Roma = `'058'` (`Province::ROMA_ISTAT_CODE`) |
| provinces | name | text | no | — | `provinces_name_check`: `CHECK (name <> '' AND name = btrim(name))`; **not unique** (`istat_code` is the only key; the seeder warns on duplicate names) | ISTAT Italian name (e.g. `Bolzano/Bozen`); list ordered `name COLLATE "it-x-icu", istat_code` |
| provinces | created_at, updated_at | timestamptz(6) | yes | — | — | |
| users | province_id | bigint | **yes** | null | FK `provinces.id` **restrictOnDelete**; index `users_province_id_index` | null only for accounts created before 001 (AC-42). Never set back to null by the app (R6). RESTRICT: removing a Province that Users have must fail loudly; the Operator remaps them first |
| import_runs | id | bigint identity | no | — | PK | shown to the Operator as the run number |
| import_runs | outcome | varchar(16) | no | `'running'` | `import_runs_outcome_check`: `CHECK (outcome IN ('running','completed','failed'))` | enum `ImportRunOutcome`. `running` is internal (see §3, interrupted runs) |
| import_runs | started_at | timestamptz(6) | no | — | index `import_runs_started_at_index` | AC-52 order `started_at DESC, id DESC` |
| import_runs | ended_at | timestamptz(6) | yes | null | `import_runs_ended_check`: `CHECK ((outcome = 'running') = (ended_at IS NULL) AND (ended_at IS NULL OR ended_at >= started_at))` | |
| import_runs | file_name | text | no | — | `import_runs_file_name_check`: `CHECK (file_name <> '')` | the path as given to the command |
| import_runs | source_name | text | no | — | `import_runs_source_name_check`: `CHECK (source_name = btrim(source_name) AND char_length(source_name) BETWEEN 1 AND 200)` | |
| import_runs | failure_message | text | yes | null | `import_runs_failure_check`: `CHECK ((outcome = 'failed') = (failure_message IS NOT NULL))` | AC-49, AC-51, AC-55 |
| import_runs | rows_read, rows_imported, rows_with_warning, rows_skipped | integer | no | 0 | `import_runs_row_counts_check`: `CHECK (rows_imported >= 0 AND rows_with_warning >= 0 AND rows_skipped >= 0 AND rows_read = rows_imported + rows_with_warning + rows_skipped)` | R12, first identity |
| import_runs | products_created, prices_created, prices_updated, prices_unchanged | integer | no | 0 | `import_runs_catalog_counts_check`: `CHECK (products_created >= 0 AND prices_created >= 0 AND prices_updated >= 0 AND prices_unchanged >= 0 AND (outcome <> 'completed' OR prices_created + prices_updated + prices_unchanged = rows_imported + rows_with_warning) AND (outcome = 'completed' OR products_created + prices_created + prices_updated + prices_unchanged = 0))` | R12, second identity; AC-51 (failed run created and updated nothing) |
| import_runs | — | — | — | — | `import_runs_failed_counts_check`: `CHECK (outcome = 'completed' OR rows_read + rows_imported + rows_with_warning + rows_skipped = 0)` | Q3 (option B): a `running` or `failed` record has every count 0 and no `import_run_rows`; the reason is only in `failure_message` |
| import_runs | created_at, updated_at | timestamptz(6) | yes | — | — | |
| import_run_rows | id | bigint identity | no | — | PK | |
| import_run_rows | import_run_id | bigint | no | — | FK `import_runs.id` **cascadeOnDelete**; `import_run_rows_import_run_id_line_number_unique` `UNIQUE (import_run_id, line_number)` (also the FK index and the detail order) | AC-50 |
| import_run_rows | line_number | integer | no | — | `import_run_rows_line_number_check`: `CHECK (line_number >= 2)` | line 1 is the header |
| import_run_rows | kind | varchar(16) | no | — | `import_run_rows_kind_check`: `CHECK (kind IN ('skipped','warning') AND (kind = 'warning') = (reason IN ('price_range_missing','price_range_inconsistent')))` | enum `ImportRowKind` |
| import_run_rows | reason | varchar(32) | no | — | `import_run_rows_reason_check`: `CHECK (reason IN ('invalid_month','unknown_province','empty_product_name','unit_not_recognised','invalid_average_price','price_out_of_range','duplicate_row','older_month_in_file','price_range_missing','price_range_inconsistent'))` | enum `ImportRowReason` (labels in `lang/it/catalog.php`); `price_out_of_range` added to spec AC-12 (Q2) |
| import_run_rows | product, province_code | text | no | `''` | — | raw values as read (may be empty or invalid) |
| catalog_products | id | bigint identity | no | — | PK | FKs from 002/003 point here |
| catalog_products | public_id | char(26) (`ulid`) | no | — | `catalog_products_public_id_unique`; `catalog_products_public_id_check`: `CHECK (public_id ~ '^[0-9a-z]{26}$')` | route key and API `id`; `HasUlids::newUniqueId()` is lowercase |
| catalog_products | name | text | no | — | `catalog_products_name_check`: `CHECK (name <> '' AND name = btrim(name))` | squished; spelling of the first row that created it (never updated) |
| catalog_products | name_key | text | no | — | `catalog_products_name_key_check`: `CHECK (name_key <> '' AND name_key = btrim(name_key))`; no length bound (case folding can lengthen: `ß` → `ss`) | computed **only in PHP** by `CatalogProduct::nameKey()` (R5) |
| catalog_products | unit | varchar(8) | no | — | `catalog_products_unit_check`: `CHECK (unit IN ('kg','l','piece'))`; `catalog_products_name_key_unit_unique` `UNIQUE (name_key, unit)` | product identity (R5) and the `ON CONFLICT` target |
| catalog_products | category | text | yes | null | `catalog_products_category_check`: `CHECK (category IS NULL OR (category <> '' AND category = btrim(category)))` | source code lowercased (`orto`, `altri_alim`, `ittici`, …); set at creation (Q4) |
| catalog_products | created_at, updated_at | timestamptz(6) | yes | — | — | |
| reference_prices | id | bigint identity | no | — | PK | never exposed |
| reference_prices | catalog_product_id | bigint | no | — | FK **restrictOnDelete**; `reference_prices_catalog_product_id_province_id_unique` `UNIQUE (catalog_product_id, province_id)` (FK index, list-query probe, `ON CONFLICT` target) | one Reference price per product and Province (R8) |
| reference_prices | province_id | bigint | no | — | FK `provinces.id` **restrictOnDelete**; index `reference_prices_province_id_index` | |
| reference_prices | price_avg | numeric(10,4) | no | — | `reference_prices_price_avg_check`: `CHECK (price_avg > 0 AND price_avg < 100000)` | per kg / l / piece (AC-11) |
| reference_prices | price_min, price_max | numeric(10,4) | yes | null | `reference_prices_range_check`: `CHECK ((price_min IS NULL) = (price_max IS NULL) AND (price_min IS NULL OR (price_min > 0 AND price_min <= price_avg AND price_avg <= price_max AND price_max < 100000)))` | both or neither (AC-24) |
| reference_prices | reference_month | date | no | — | `reference_prices_reference_month_check`: `CHECK (extract(day FROM reference_month) = 1)` | first day of the row's month (AC-9, AC-10) |
| reference_prices | source_name | text | no | — | `reference_prices_source_name_check` (same expression as `import_runs`) | AC-10, AC-25 |
| reference_prices | import_run_id | bigint | **yes** | null | FK `import_runs.id` **nullOnDelete**; index `reference_prices_import_run_id_index` | audit: last run that created or changed the row. Deleting old run records never blocks and never touches prices. A hint for spec 002, not a guarantee (§3a) |
| reference_prices | created_at, updated_at | timestamptz(6) | yes | — | — | `updated_at` changes only when values change |
| price_overrides | id | bigint identity | no | — | PK | never exposed |
| price_overrides | user_id | bigint | no | — | FK **cascadeOnDelete**; `price_overrides_user_id_catalog_product_id_unique` `UNIQUE (user_id, catalog_product_id)` (FK index, list-query probe, `ON CONFLICT` target) | account deletion removes Overrides only (spec 000 AC-39, AC-40) |
| price_overrides | catalog_product_id | bigint | no | — | FK **restrictOnDelete**; index `price_overrides_catalog_product_id_index` | products are never deleted by the app; a manual delete must not silently drop Users' prices |
| price_overrides | price | numeric(10,4) | no | — | `price_overrides_price_check`: `CHECK (price > 0 AND price < 100000)` | AC-3, AC-7 |
| price_overrides | created_at, updated_at | timestamptz(6) | yes | — | — | |

**List query** (AC-5, AC-38, AC-39, AC-45), one statement, `:roma` resolved by a sub-select on `istat_code = '058'`:

```sql
SELECT cp.id, cp.public_id, cp.name, cp.unit, cp.category,
       o.price                                   AS override_price,
       COALESCE(up.price_avg, rr.price_avg)      AS catalog_price,
       CASE WHEN up.id IS NOT NULL THEN up.price_min       ELSE rr.price_min       END AS catalog_price_min,
       CASE WHEN up.id IS NOT NULL THEN up.price_max       ELSE rr.price_max       END AS catalog_price_max,
       CASE WHEN up.id IS NOT NULL THEN up.reference_month ELSE rr.reference_month END AS catalog_reference_month,
       CASE WHEN up.id IS NOT NULL THEN up.source_name     ELSE rr.source_name     END AS catalog_source_name,
       (up.id IS NULL AND rr.id IS NOT NULL)     AS is_roma_price,
       COALESCE(o.price, up.price_avg, rr.price_avg) AS effective_price
  FROM catalog_products cp
  LEFT JOIN price_overrides  o  ON o.catalog_product_id  = cp.id AND o.user_id = :user
  LEFT JOIN reference_prices up ON up.catalog_product_id = cp.id AND up.province_id = :province
  LEFT JOIN reference_prices rr ON rr.catalog_product_id = cp.id
                               AND rr.province_id = (SELECT id FROM provinces WHERE istat_code = '058')
 WHERE o.id IS NOT NULL OR up.id IS NOT NULL OR rr.id IS NOT NULL
 ORDER BY cp.name_key COLLATE "it-x-icu", cp.unit, cp.id
```

The database is libc `en_US.utf8` on musl, which orders by code point (`caffe | caffettiera | caffè`). The explicit ICU collation gives Italian order (`caffe | caffè | caffettiera`, checked on `testing`). No index serves this order: the list is a few hundred rows sorted in memory. If no Roma row exists (`provinces` without `058`), the sub-select yields NULL, `rr` never matches and only Province prices and Overrides apply.

A User whose Province is Roma gets `up` = `rr`, so `is_roma_price` is false (it is their own Province). `show` and every Override response use the same scope with `whereKey($id)`. Overrides apply whatever the Province (AC-7, AC-33) because they join on product and User only.

**Left for specs 002 and 003 (not created here; target shape they must follow):**
- **Spec 003** (nothing added in 001): 003's own migration adds to `price_overrides` `price_source varchar(16) NOT NULL DEFAULT 'manual'` with `price_overrides_price_source_check` `CHECK (price_source IN ('manual','learned'))`, and changes `SetPriceOverride`'s upsert to write `'manual'` with `… WHERE (price_overrides.price, price_overrides.price_source) IS DISTINCT FROM (EXCLUDED.price, EXCLUDED.price_source)`, so a hand-entered price equal to a learned one still flips the source. 003's learner writes `'learned'` through the same `ON CONFLICT (user_id, catalog_product_id)` upsert. No `manual_price` column is needed: 003 AC-7 removes the Override instead of reverting to a hand-entered price. `CatalogProductResource` then gains `user_price_source`.
- **Spec 002** FKs to `catalog_products.id` must be `nullOnDelete` (receipt lines) or `cascadeOnDelete` (remembered description links), **never** `restrictOnDelete`, so a manual Operator clean-up is only blocked by the catalog's own FKs. Its line search (product picker) adds its own index (`pg_trgm` on `name_key`, or `text_pattern_ops`) in 002's plan. Linking uses `CatalogProduct::visibleTo($user)` (AC-40, R13 of 002).

### 2b. Migrations (in order)
1. `xxxx_create_provinces_table`: columns, unique keys and the two CHECKs. `down()`: drop the CHECKs `IF EXISTS`, `Schema::dropIfExists('provinces')`.
2. `xxxx_add_province_to_users_table`: `foreignId('province_id')->nullable()->constrained()->restrictOnDelete()` + `index`. No backfill: existing accounts stay null and get the Choose province screen (AC-42). `down()`: `dropConstrainedForeignId('province_id')` (drops FK, index and column). Pre-launch the `users` table is tiny, so a plain `CREATE INDEX` is fine; on a large table this would be a separate migration with `CREATE INDEX CONCURRENTLY` (`$withinTransaction = false`) and the FK added `NOT VALID` then `VALIDATE CONSTRAINT`.
3. `xxxx_create_import_runs_table`: `import_runs` and `import_run_rows` with their CHECKs. `down()`: drop `import_run_rows` then `import_runs` (CHECKs dropped first, `IF EXISTS`).
4. `xxxx_create_catalog_products_table`.
5. `xxxx_create_reference_prices_table` (FKs to 4, 1 and 3).
6. `xxxx_create_price_overrides_table` (FKs to users and 4).

- Rollback proof on the `testing` DB only: `docker compose exec -T -e DB_DATABASE=testing laravel.test php artisan migrate:fresh --force`, then `migrate:rollback --step=6 --force`, then `migrate --force`.
- **Enum-like columns:** PHP backed enums plus named CHECKs: `CatalogUnit` (`Kg='kg'`, `L='l'`, `Piece='piece'`), `ImportRunOutcome` (`Running`, `Completed`, `Failed`), `ImportRowKind` (`Skipped`, `Warning`), `ImportRowReason` (the ten codes above, with `kind()` and `label()` from `lang/it/catalog.php`).
- **Seed data:** the Province list is **not** inserted by a migration. `Database\Seeders\ProvinceSeeder` reads `database/fixtures/Provinces/istat_provinces.csv` (header `istat_code,name`, UTF-8, one row per Province, committed to the repo; **provided by the user, pending (§9)**) and upserts by `istat_code` (`INSERT … ON CONFLICT (istat_code) DO UPDATE SET name … WHERE name IS DISTINCT FROM`). It never deletes; codes present in the DB but missing from the file, and names that appear under more than one code, are printed as warnings for the Operator (R6: the Operator updates the list). `DatabaseSeeder` calls it. Tests do not depend on it: they use `Province::factory()`. The Starter catalog is never seeded: it comes only from `catalog:import` (R2).

## 3. Domain layer
- **Models**
  - `Province`: `#[Fillable(['istat_code', 'name'])]`, `const ROMA_ISTAT_CODE = '058'`, `users(): HasMany`, `referencePrices(): HasMany`, static `roma(): ?self`. Factory: unique random code in `200`–`999` (never `058`, so it cannot clash), Italian city name; states `roma()` (`058`, `Roma`) and `bari()` (`072`, `Bari`). Tests get Roma through a small `tests/Concerns/CreatesProvinces` trait (`firstOrCreate`) so several factories can share it.
  - `User`: `province_id` fillable, `province(): BelongsTo`, `priceOverrides(): HasMany`, `hasProvince(): bool`. Factory: default `province_id => Province::factory()`, new state `withoutProvince()` (legacy accounts, AC-42).
  - `CatalogProduct` (`HasUlids` with `uniqueIds(): ['public_id']`, `getRouteKeyName(): 'public_id'`): `#[Fillable(['name', 'unit', 'category'])]`; the `name` mutator stores `Str::squish` and sets `name_key`. Casts: `unit => CatalogUnit`, and for the scope's computed columns `override_price`, `catalog_price`, `catalog_price_min`, `catalog_price_max`, `effective_price` → `'decimal:4'`, `catalog_reference_month => 'date'`, `is_roma_price => 'boolean'`. Relations `referencePrices(): HasMany`, `priceOverrides(): HasMany`.
    - **`CatalogProduct::nameKey(string $name): string`** is the only normalisation function (R5, AC-13); the import uses it too: `Str::squish` → `Normalizer::normalize(…, Normalizer::FORM_C)` → `mb_convert_case(…, MB_CASE_FOLD, 'UTF-8')` → `Str::squish`. NFC, not NFKC: R5 asks only for case, spaces and accent **encoding**, so compatibility folding (`²` → `2`, `½` → `1⁄2`) is not applied (case folding itself still maps the ligature `ﬁ` to `fi`). Decomposed `caffe` + U+0300 becomes composed `caffè`, `Straße` folds to `strasse`; accents are kept, so `caffe` ≠ `caffè`. Equality is byte equality of `name_key`, so it never depends on the DB collation.
    - Scopes **`withPricesFor(User)`** (the §2 statement; the single source of truth for R1) and **`visibleTo(User)`** (the same `WHERE`, usable on its own by spec 002). Helpers `isVisibleTo(User): bool` (EXISTS query), `hasCatalogPrice(): bool`, `isOutsideCatalogRange(string $price): bool` (not used by the API; documents R9 for 002/003 tests).
    - Factory states: `kg()`, `litre()`, `piece()`, `category(string)`.
  - `ReferencePrice`: `#[Fillable([...])]`, casts `price_avg/min/max => 'decimal:4'`, `reference_month => 'date'`. Factory: `for` a product and a Province, `import_run_id` null by default (nullable FK); states `fromRun(ImportRun)`, `withoutRange()`, `inProvince(Province)`, `month(int $year, int $month)`, `source(string)`.
  - `PriceOverride`: `#[Fillable(['price'])]`, casts `price => 'decimal:4'`, `user()`, `catalogProduct()`. Factory: `for` a User and a product. (Not `Override`: PHP has a global `\Override` attribute class, which would be confusing next to `#[\Override]`.)
  - `ImportRun`: casts (`outcome => ImportRunOutcome`, timestamps, integer counts), `rows(): HasMany` ordered by `line_number`, scope `latestFirst()` (`started_at DESC, id DESC`). Factory states `running()`, `completed()`, `failed(string $message)`.
  - `ImportRunRow`: `$timestamps = false` (immutable child rows), casts `kind`, `reason`.
- **Effective price contract for 002/003 (§3a).**
- **Actions** (`app/Actions/Catalog`, single-purpose invokable classes):
  - `ChangeProvince(User, Province): User`: updates `province_id`; when it actually changed, dispatches `EffectivePricesChanged($user->id, null)` (null = "any product", 002 recomputes all the User's lines in review, AC-34, AC-48). Used by `PUT /me/province` for both the Choose province screen (AC-44) and the Profile change (AC-31). Overrides are untouched (AC-33).
  - `SetPriceOverride(User, CatalogProduct, string $price): CatalogProduct`: in a transaction, `INSERT INTO price_overrides … ON CONFLICT (user_id, catalog_product_id) DO UPDATE SET price = EXCLUDED.price, updated_at = EXCLUDED.updated_at WHERE price_overrides.price IS DISTINCT FROM EXCLUDED.price RETURNING id`. If a row is returned, dispatch `EffectivePricesChanged($user->id, [$product->id])`. Returns the product re-read through `withPricesFor`.
  - `RemovePriceOverride(User, CatalogProduct): void`: deletes the caller's row (idempotent); dispatches the event if a row was deleted.
  - `ImportStarterCatalog(string $path, string $sourceName): ImportRun`, see §3b.
- **Validation**
  - `app/Concerns/NormalizesDecimalInput.php`: static `normaliseDecimal(?string): ?string` (trim; drop `€` and spaces; if a comma is present, drop `.` thousands separators and turn `,` into `.`; return `null` unless the result matches `^-?\d+(\.\d+)?$`) and a `prepareForValidation()` that normalises `price` when it is a string. The importer uses the same function for CSV prices.
  - `app/Concerns/PriceValidationRules::priceRules()` = `['required', 'numeric', 'decimal:0,4', 'gt:0', 'lt:100000']` (AC-3).
  - `app/Concerns/ProvinceValidationRules::provinceRules()` = `['required', 'string', Rule::exists(Province::class, 'istat_code')]` (AC-28, AC-32, AC-44).
  - Form Requests (`app/Http/Requests/Api/V1/`): `RegisterRequest` gains `province`; new `ChangeProvinceRequest` (`province`) and `SetPriceOverrideRequest` (`price`). `lang/it/validation.php` attributes: `province` → "provincia", `price` → "prezzo". Feature messages in a new `lang/it/catalog.php`.
- **Middleware** `App\Http\Middleware\EnsureUserHasProvince`, alias `province` in `bootstrap/app.php`: if the user is verified and `province_id` is null, return `403 {"message": __('catalog.province_required'), "code": "province_required"}`. Unverified users pass (they are handled by `verified` or by the Verify email screen, and see Choose province right after verifying, AC-42).
- **Policies:** `App\Policies\CatalogProductPolicy` (auto-discovered): `view` and `manageOverride` → allow when `$product->isVisibleTo($user)`, otherwise `Response::denyAsNotFound()` (AC-37, AC-39, AC-40, AC-45). There are no `create`/`update`/`delete` abilities and no routes for them (AC-17).
- **Not-found body:** `bootstrap/app.php` renders every `NotFoundHttpException` on `api/*` as `{"message": __('catalog.not_found')}`, so an unknown id (route binding: "No query results for model …") and a product hidden by the Policy get the same body (AC-39, AC-40).
- **Events** (`app/Events`, both `ShouldDispatchAfterCommit`, no listeners in 001):
  - `EffectivePricesChanged(int $userId, ?array $catalogProductIds)`: Override set, changed or removed (`[id]`), Province change (`null`). Spec 003 dispatches it for Learned prices.
  - `StarterCatalogImported(int $importRunId)`: after a completed run that created or updated at least one Reference price. Changed rows carry `reference_prices.import_run_id = :run` (a hint, §3a). A changed provincial price can change the Effective price of every User of that Province without an Override, and a changed Roma price that of every User whose Province lacks that product (spec 002 AC-39, AC-40). The import never removes a price, so it never makes a product unavailable (R8).
- **Commands** (`app/Console/Commands`):
  - `catalog:import {file : CSV file in the MIMIT "Osservatorio prezzi e tariffe" layout} {--source= : Source name recorded on each Reference price}`. `--source` defaults to `config('catalog.default_source_name')` = `MIMIT – Osservatorio prezzi e tariffe` (Q6). Calls the Action, then prints the run from the stored record (`ImportRunPrinter`): counts table, then a table of skipped and warning rows (line, product, province code, reason). Exit 0 if completed, 1 if failed.
  - `catalog:import-runs {id?}`: without `id`, a table of all runs (`latestFirst`): id, started and ended (Europe/Rome), file, source, outcome, the AC-49 counts; with no runs, prints `catalog.import.no_runs` ("Nessuna importazione registrata", AC-52). With `id`, the full record and every row via `ImportRunPrinter`; unknown id prints `catalog.import.run_not_found` and exits 1 (AC-53).
- **Config** `config/catalog.php`: `default_source_name`, `import_chunk_size` (500), `import_connection` (default `pgsql`; must be a direct, non-pooled connection, §3b step 0).

### 3a. Contract provided to specs 002 and 003
- `CatalogProduct::withPricesFor($user)` → `effective_price` (R1) for estimates (002 AC-13, AC-27, AC-28) and the applicable catalog range (003 R3 never warns). `CatalogProduct::visibleTo($user)` for linking and auto-linking (002 AC-14, AC-15, R13; 001 AC-40, AC-48).
- Events `EffectivePricesChanged` and `StarterCatalogImported` (above); 002 adds queued listeners that recompute `to review` Receipts (002 AC-39, AC-40) and set `estimated` lines on products that became unavailable to `unknown` (001 AC-48). An event with `null` products (Province change) carries no "before" state, so 002 re-evaluates every `to review` line of that User against `visibleTo` and `withPricesFor`. For `StarterCatalogImported`, `reference_prices.import_run_id = :run` is only a **hint** (a later run overwrites it, and a deleted run nulls it): for correctness 002's listener re-evaluates all `to review` lines linked to catalog products, using the hint only to skip work when nothing changed.
- `price_overrides` upsert on `(user_id, catalog_product_id)` for 003; target columns in §2.
- `DeleteAccountTest` (spec 000) gains the Override rows here; 002 adds receipt lines.

### 3b. Starter catalog import (`ImportStarterCatalog`)
Support classes live beside the Action in `app/Actions/Catalog/Import/` (precedent: `app/Actions/Auth/AuthCodeCheck.php`).

0. **Connection.** Every statement of the run (lock, run record, data) uses one **direct, non-pooled** connection, `config('catalog.import_connection')` (default `pgsql`, which connects straight to PostgreSQL in this stack). A session advisory lock is meaningless behind a transaction-pooling proxy (PgBouncer), so if one is introduced later this setting must point to a direct connection. Documented in `config/catalog.php`.
1. **Lock first (AC-55), exactly once per run.** `CatalogImportLock::tryAcquire()` runs `SELECT pg_try_advisory_lock(hashtextextended('starter_catalog_import', 0)), pg_backend_pid()` (64-bit key; checked on the `testing` DB) and records the backend pid. If `false`: create an `ImportRun` with `outcome = failed`, `started_at = ended_at = now()`, the file name and source name, `failure_message = __('catalog.import.another_running')` ("un'altra importazione è in corso"), and return **without opening the file** (no unlock, nothing was acquired). The lock is session-level (it must span several statements) and a crashed process releases it when its connection closes.
   - `CatalogImportLock::assertHeld()` checks that the current session is still the recorded pid **and** still holds the lock: `SELECT pg_backend_pid() = :pid AND EXISTS (SELECT 1 FROM pg_locks WHERE locktype = 'advisory' AND granted AND pid = :pid AND objsubid = 1 AND ((classid::bigint << 32) | objid::bigint) = hashtextextended('starter_catalog_import', 0))`. It runs right before the data transaction and right before unlocking. If it fails (e.g. the connection was silently re-established by a reconnect), the run fails with `catalog.import.lock_lost` and nothing is applied.
2. **Run record (autocommit, outside any data transaction).** Insert `ImportRun` `running`. Then `UPDATE import_runs SET outcome = 'failed', failure_message = :interrupted, ended_at = now() WHERE outcome = 'running' AND id <> :current`: while we hold the lock, no other run can be alive (Q5). The current run is excluded explicitly.
3. **Read** with `CatalogCsvReader`: file missing or unreadable → failure `catalog.import.file_unreadable`. Strips a UTF-8 BOM; delimiter `,` or `;` detected from the header line; a line that is not valid UTF-8 is converted from Windows-1252 (Q7). Header names are trimmed and lowercased; any of `year, month, category, province_istat, product, price_min, price_max, price_avg` missing → failure `catalog.import.missing_field` naming it (AC-51). All other fields are ignored (AC-10). Blank lines are ignored and not counted. `line_number` = physical record number, header = 1.
4. **Parse each row** (`CatalogRowParser`, pure PHP) into an applicable row or a skip, checking in this order (the first failure is the reason):
   1. `invalid_month`: `year` 4 digits, `month` 1–12 (`checkdate`).
   2. `unknown_province`: `province_istat` trimmed, left-padded to 3 digits when it has 1–2 digits (`58` → `058`), and present in the `provinces` map (one query).
   3. `empty_product_name`: `product` blank.
   4. `unit_not_recognised`: `UnitSuffixParser` (below) finds no trailing suffix or an unaccepted spelling (AC-12, R4).
   5. `empty_product_name`: the name without the suffix is blank (e.g. `"(1000 Gr)"`).
   6. `invalid_average_price`: `price_avg` missing, not numeric (`normaliseDecimal`) or ≤ 0.
   7. `price_out_of_range` (Q2): the converted average rounds to 0 or is ≥ 100000.
   - **Range (AC-24, warnings):** `price_min`/`price_max` missing, not numeric, ≤ 0 or converted ≥ 100000 → `price_range_missing`; `min > avg` or `max < avg` (after conversion) → `price_range_inconsistent`. Either way the row is imported with `min = max = null` and listed as a warning.
   - **Conversion (AC-11):** per-unit price = price / (amount × factor) with `BcMath\Number`, rounded half-up to 4 decimals, applied to avg, min and max.
   - **Category:** trimmed, lowercased, null when empty.
5. **Select rows within the file (AC-23, R8)** (`RowSelection`): group the applicable rows by `(name_key, unit, province_id)`. The winner has the latest `(year, month)`; among those, the smallest line number. Losers with an older month → `older_month_in_file`; losers with the same month → `duplicate_row`. Skipped rows never take part. Counts: `rows_imported` = winners without warning, `rows_with_warning` = winners with warning, `rows_skipped` = everything else; `rows_read` = their sum (R12).
6. **Apply and complete in one transaction** (`DB::connection($import)->transaction`, no retries; the import is atomic and idempotent, R8, AC-51). `assertHeld()` runs just before it. The transaction contains the catalog upserts below **and** the completion of the run (step 7a), so the catalog change and the `completed` record commit or roll back together:
   - Products: dedupe winners by `(name_key, unit)` (first line wins for `name` and `category`), then `DB::table('catalog_products')->insertOrIgnore($chunk)` per chunk of 500 with new lowercase ULIDs. The sum of affected rows = `products_created`. Then load the `name_key|unit → id` map in one query. Names and categories of existing products are never changed (Q4).
   - Prices, per chunk of 500 (10 bindings per row):
     ```sql
     INSERT INTO reference_prices (catalog_product_id, province_id, price_avg, price_min, price_max,
                                   reference_month, source_name, import_run_id, created_at, updated_at)
     VALUES …
     ON CONFLICT (catalog_product_id, province_id) DO UPDATE
        SET price_avg = EXCLUDED.price_avg, price_min = EXCLUDED.price_min, price_max = EXCLUDED.price_max,
            reference_month = EXCLUDED.reference_month, source_name = EXCLUDED.source_name,
            import_run_id = EXCLUDED.import_run_id, updated_at = EXCLUDED.updated_at
      WHERE (reference_prices.price_avg, reference_prices.price_min, reference_prices.price_max,
             reference_prices.reference_month, reference_prices.source_name)
            IS DISTINCT FROM
            (EXCLUDED.price_avg, EXCLUDED.price_min, EXCLUDED.price_max, EXCLUDED.reference_month, EXCLUDED.source_name)
     RETURNING (old.id IS NULL) AS inserted
     ```
     Returned `inserted = true` → created; `false` → updated; rows not returned → unchanged (all five values equal, R12). An older month still replaces the stored row (AC-22); prices not in the file are untouched (AC-14). Verified on PostgreSQL 18.7: a conflicting row with equal values is not returned, and `old.id IS NULL` distinguishes inserts.
   - Overrides are never read or written (AC-13, AC-14).
7. **Finish.**
   - a. **Success, inside the step 6 transaction (last statements):** `UPDATE import_runs SET outcome = 'completed', ended_at = now(), <all counts> WHERE id = :current AND outcome = 'running'` (exactly 1 row required, otherwise throw) and the set-based insert of its `import_run_rows` (skipped and warning rows). If any of these fails (CHECK, trigger, connection), the whole transaction rolls back: no catalog change and no `completed` record, and the failure path below records the run.
   - b. **Failure, outside and after the rollback:** on any exception in steps 3–7a (or a failed `assertHeld()`), update the run in autocommit to `failed` with `ended_at` and the message (`catalog.import.unexpected_error` + exception message for an unexpected error, which is also `report()`ed). A failed record keeps **all counts 0 and no `import_run_rows`** (Q3, option B, enforced by `import_runs_failed_counts_check`): skipped and warning rows parsed before the failure are discarded, and the reason is only in `failure_message`. The printed report of a failed run therefore shows zero counts and the message.
   - c. **Unlock last, after the run record is final** (completed by 7a's commit, or failed by 7b): in a `finally`, `assertHeld()` then `SELECT pg_advisory_unlock(…)`, called exactly once, and it must return `true`. A `false` result, a failed `assertHeld()` at this point or an exception while unlocking is `report()`ed (logged with the run id) and **never thrown from the `finally`**, so it cannot mask the original exception or change the recorded outcome.
8. Dispatch `StarterCatalogImported` if completed and `prices_created + prices_updated > 0` (`ShouldDispatchAfterCommit`; the transaction has already committed here).

**Unit suffix parser (`UnitSuffixParser`, AC-11, R4):** match only the **last** bracketed group at the end of the trimmed name: `/^(?<name>.*?)\s*\(\s*(?:(?<amount>\d+(?:[.,]\d+)?)\s*)?(?<token>[\p{L}]+)\.?\s*\)\s*$/u`. Inner brackets stay in the name (`Cicoria Witlof (belga) (1000 Gr)` → `Cicoria Witlof (belga)`, `Fagiolini Metis (filiformi, Cornetti) (1000 Gr)` → `Fagiolini Metis (filiformi, Cornetti)`, both in the sample files). The token is compared case-insensitively; the amount defaults to 1 and must be > 0.

| Token (any case) | Unit | Factor |
|---|---|---|
| `Gr`, `G` | kg | 0.001 |
| `Hg` | kg | 0.1 |
| `Kg` | kg | 1 |
| `Ml` | l | 0.001 |
| `Cl` | l | 0.01 |
| `Lt`, `L` | l | 1 |
| `Pz`, `Nr` | piece | 1 |

Anything else (`(Conf)`, `(belga)` at the end, no brackets, `(0 Gr)`) → `null` → `unit_not_recognised`.

## 4. API contract (`/api/v1`)
JSON only; Italian messages; standard 422 shape. Every authenticated route can answer **401** `{"message":"Unauthenticated."}` (Guest, AC-1) and **403** `{"code":"email_unverified"}` (Unverified User). Routes with the `province` middleware can answer **403** `{"code":"province_required"}` (AC-43).

| Method | URI | Name | Middleware | Controller@action | Request fields | Response (Resource) | Errors | ACs |
|---|---|---|---|---|---|---|---|---|
| GET | /provinces | v1.provinces.index | throttle:60,1 | ProvinceController@index | — | 200 `ProvinceResource` collection, `ORDER BY name COLLATE "it-x-icu", istat_code` | 429 | 29 |
| POST | /auth/register | v1.auth.register (changed) | throttle:auth-guest | Auth\RegisteredUserController@store | + `province` (ISTAT code, required, must exist) | 201 `NewSessionResource` (user with `province`) | 422 (`errors.province`), 429 | 27, 28 |
| GET | /me | v1.me.show (changed) | auth:sanctum | ProfileController@show | — | 200 `UserResource` + `province` (null for legacy accounts) | 401 | 30, 42 |
| PUT | /me/province | v1.me.province.update | auth:sanctum, verified | UserProvinceController@update | `province` | 200 `UserResource` | 401, 403 `email_unverified`, 422 `errors.province` | 31, 32, 33, 34, 44 |
| PATCH | /me | v1.me.update (changed) | auth:sanctum, verified, **province** | ProfileController@update | name | 200 | + 403 `province_required` | 43 |
| PUT | /me/password | v1.me.password.update (changed) | auth:sanctum, verified, **province** | PasswordController@update | as spec 000 | 204 | + 403 `province_required` | 43 |
| PUT | /me/email | v1.me.email.update (changed) | auth:sanctum, **province** | EmailController@update | as spec 000 | 200 | + 403 `province_required` (verified only) | 43 |
| POST | /email/verification-code | (changed) | auth:sanctum, **province** | as spec 000 | — | 202 | + 403 `province_required` (verified only) | 43 |
| POST | /email/verify | (changed) | auth:sanctum, **province** | as spec 000 | code | 200 | + 403 `province_required` (verified only) | 42, 43 |
| GET | /catalog-products | v1.catalog-products.index | auth:sanctum, verified, province | CatalogProductController@index | — | 200 `CatalogProductResource` collection (visible products, unpaginated, ordered by `name_key, unit, id`) | 401, 403 | 1, 5, 6, 9, 19, 20, 38, 39, 45, 46 |
| GET | /catalog-products/{catalogProduct} | v1.catalog-products.show | auth:sanctum, verified, province | CatalogProductController@show | — | 200 `CatalogProductResource` | 401, 403, 404 (unknown or not visible) | 9, 37, 39, 45 |
| PUT | /catalog-products/{catalogProduct}/override | v1.catalog-products.override.update | auth:sanctum, verified, province | PriceOverrideController@update | `price` (number or string; `1,50 €` accepted) | 200 `CatalogProductResource` | 401, 403, 404, 422 `errors.price` | 3, 7, 16, 21, 33, 37, 40, 45 |
| DELETE | /catalog-products/{catalogProduct}/override | v1.catalog-products.override.destroy | auth:sanctum, verified, province | PriceOverrideController@destroy | — | 204 (also when there was no Override) | 401, 403, 404 (not visible) | 8, 16, 45 |

Unchanged and **not** behind `province` (AC-42, AC-43): `GET /me`, `DELETE /me`, `POST /auth/logout`, `PUT /me/province`. No route creates, edits or deletes Catalog products or Reference prices (AC-17: other methods on these URIs answer 405), and no route exposes Import runs (AC-54).

Controllers in `app/Http/Controllers/Api/V1/` (`ProvinceController`, `UserProvinceController`, `CatalogProductController`, `PriceOverrideController`); Resources in `app/Http/Resources/Api/V1/` (the real location; CLAUDE.md's `app/Http/Resources/V1` is stale). `show`, `update` and the Resource never run extra queries: they read the scope's computed columns.

```jsonc
// ProvinceResource (index returns "data": [ … ])
{ "code": "058", "name": "Roma" }

// UserResource gains (spec 000 shape otherwise unchanged)
{ "data": { "id": 1, "name": "Mario Rossi", /* … */ "province": { "code": "072", "name": "Bari" } } } // null: legacy account

// CatalogProductResource (wrapped in "data"; index returns "data": [ … ])
{ "data": {
  "id": "01jf8z6q0t3w5y7a9c1e3g5j7k",     // public_id
  "name": "Patate Comuni Lunghe",
  "unit": "kg",                            // kg | l | piece
  "category": "orto",                      // source code or null; the app maps it to a fixed group name (AC-46)
  "price": "1.2000",                       // Effective reference price for the caller (R1)
  "user_price": "1.2000",                  // the caller's Override, or null
  "is_overridden": true,
  "catalog_price": {                       // null only when the product is shown because of the Override (AC-45)
    "average": "1.0000",
    "min": "0.8000",                       // min and max are both null when there is no range (AC-24)
    "max": "1.5000",
    "reference_month": "2026-10",          // YYYY-MM; the app shows "ottobre 2026" (AC-9)
    "source_name": "MIMIT – Osservatorio prezzi e tariffe",
    "is_roma_price": false                 // true → "prezzo di Roma" (AC-38)
  }
} }

// 403 Verified User without a Province (AC-43)
{ "message": "Scegli la tua provincia per continuare.", "code": "province_required" }

// 404 unknown or not visible product (AC-37, AC-39, AC-40): identical bodies
{ "message": "Non trovato." }
```

`mobile/src/api/types.ts` adds `Province`, `CatalogUnit`, `CatalogPrice`, `CatalogProduct`, `ProvinceRequiredBody`, `ChangeProvincePayload`, `SetOverridePayload`; `User` gains `province: Province | null`; `RegisterPayload` gains `province: string`.

## 5. Mobile app (`mobile/`)
Conventional choices, each with a short reason:
- **`SectionList`** (RN core) for the grouped price list: it renders only visible rows and takes `sections` (one per category group) directly (AC-46). Filtering and grouping are pure functions over the cached list, so the filter updates on every keystroke without a request (AC-47, NFR performance).
- **`Modal` + `TextInput` + `FlatList`** (RN core) for the searchable Province picker: about 110 entries need no picker library, and it works the same on iOS and Android.
- **`Alert.alert`** (RN core) for the out-of-range confirmation ("Salva comunque" / "Correggi", AC-21) and the remove confirmation: native dialogs are announced by screen readers (NFR accessibility) and tests can press their buttons.
- **Formatting and parsing with plain string functions** (`src/format/money.ts`), no `Intl`, so Hermes and Jest give identical output: `formatPrice("1.5000")` → `"1,50 €"`; `formatUnitPrice("0.3000", "piece")` → `"0,30 €/pezzo"`; `formatRange("1.4000","3.0000")` → `"1,40–3,00"`; `formatReferenceMonth("2026-10")` → `"ottobre 2026"`; `parseDecimalInput("1,50 €")` → `"1.50"` or `null` (mirrors the server's `normaliseDecimal`, only used for the AC-21 comparison; the server still validates); `compareDecimals(a, b)` compares scaled integers (no float rounding).
- **Category groups** in `src/catalog/categories.ts`: `orto` → "Ortofrutta", `altri_alim` → "Alimentari", `ittici` → "Prodotti ittici", anything else or null → "Altro", in that fixed order.
- **Session status `needs-province`:** `deriveStatus` returns it for a verified user with `province === null`. The guards show only `choose-province` (and `delete-account`) for it (AC-42). `createQueryClient` invalidates `['me']` on a 403 `province_required` from **any query or mutation** (new `MutationCache` `onError`, like `email_unverified`), so a stale app moves to Choose province (AC-43).

**Files outside `src/app`:**
- `src/api/types.ts` (above); `src/api/provinces.ts`: `listProvinces()`, `changeProvince({province})`; `src/api/catalog.ts`: `listCatalogProducts()`, `getCatalogProduct(id)`, `setOverride(id, {price})`, `removeOverride(id)`. Each unwraps `{data}`.
- `src/provinces/hooks.ts`: `useProvinces()` (key `['provinces']`, `staleTime` 24 h; works for Guests: no token → no header), `useChangeProvince()` (on success `setQueryData(['me'], user)` and `removeQueries(['catalog-products'])`, so prices of the new Province are fetched, AC-31).
- `src/catalog/hooks.ts`: `useCatalogProducts()` (`['catalog-products']`), `useCatalogProduct(id)` (`['catalog-products', id]`, `initialData` from the list cache), `useSetOverride(id)` (`setQueryData` on detail, invalidate list), `useRemoveOverride(id)` (invalidate list and detail).
- `src/catalog/categories.ts`, `src/catalog/filter.ts` (`filterByName(products, text)`: trimmed, `toLowerCase()` contains, AC-47; `groupByCategory(products)` → sections, AC-46), `src/format/money.ts`.
- `src/auth/SessionProvider.tsx` (`needs-province`), `src/api/queryClient.ts` (`province_required`).
- `src/components/ProvincePicker.tsx` (field with visible label "Provincia", selected name or placeholder, error text announced like `TextField`; opens the modal with a search field and the list as received from the API, already sorted, AC-29); `src/components/catalog/PriceRow.tsx` (name, unit price with range, "prezzo di Roma", "personalizzato" badge with both prices, "Fonte: …, ottobre 2026"; labels are text, colour is only extra); `src/components/catalog/SourceLine.tsx`.
- `src/i18n/it.ts`: new `province`, `catalog` sections; `register.province`; `profile.province`, `profile.changeProvince`; `deleteAccount.consequences` drops "I tuoi prezzi di riferimento personali" (spec 000 AC-38 as amended).

**Route tree and guards** (root `_layout.tsx`):
```tsx
<Stack.Protected guard={isGuest}>                         <Stack.Screen name="(auth)" />           </Stack.Protected>
<Stack.Protected guard={isUnverified}>                    <Stack.Screen name="verify-email" />     </Stack.Protected>
<Stack.Protected guard={needsProvince}>                   <Stack.Screen name="choose-province" />  </Stack.Protected>
<Stack.Protected guard={showsApp} redirectTo={appRedirect}><Stack.Screen name="(app)" />           </Stack.Protected>
<Stack.Protected guard={isUnverified || isVerified}>      <Stack.Screen name="change-email" />     </Stack.Protected>
<Stack.Protected guard={isUnverified || isVerified || needsProvince}> <Stack.Screen name="delete-account" /> </Stack.Protected>
```
`appRedirect` and the `(auth)` `redirectTo` point to `/choose-province` when `needsProvince`.

| Screen (expo-router path) | Hooks / API calls | States (loading/empty/error/success) | Native APIs | ACs |
|---|---|---|---|---|
| `src/app/choose-province.tsx` (new, outside `(app)`) | `useProvinces`, `useChangeProvince`, `useSession().signOut` | explanation "Scegli la tua provincia per vedere i prezzi della tua zona"; provinces loading / error + Riprova; 422 on the picker; "Conferma" (disabled while pending or offline); "Esci"; "Elimina account" → `/delete-account`; no back, no skip; success → guard shows home | — | 42, 43, 44 |
| `src/app/(auth)/register.tsx` (changed) | `useRegister` (+ `province`), `useProvinces` | Provincia picker required; 422 `errors.province` next to it; provinces load error + retry | — | 27, 28, 29 |
| `src/app/(app)/profile/index.tsx` (changed) | `useSession` | shows the Province name and "Cambia provincia" → `/profile/province` | — | 30 |
| `src/app/(app)/profile/province.tsx` (new) | `useProvinces`, `useChangeProvince` | explanation (catalog prices and estimates on Receipts in review follow the new Province; own prices are kept); picker prefilled; 422; server/network error; success → back to Profile with the new name | — | 31, 32, 33 |
| `src/app/(app)/reference-prices/index.tsx` (new) | `useCatalogProducts`, `useSession` (Province name) | loading; error + Riprova; empty catalog message (AC-19); header with Province and filter; no-match message (AC-47); hint while no product `is_overridden` (AC-20); `SectionList` of `PriceRow` grouped (AC-46); pull-to-refresh; row → `[id]` | — | 1, 5, 6, 9, 19, 20, 38, 46, 47 |
| `src/app/(app)/reference-prices/[id].tsx` (new) | `useCatalogProduct`, `useSetOverride`, `useRemoveOverride` | loading; 404 → "Prodotto non trovato" + back; name, unit, catalog price, range, "prezzo di Roma", "Fonte: …, ottobre 2026" (AC-9); "Il tuo prezzo" field (`keyboardType="decimal-pad"`, prefilled) + "Salva il mio prezzo"; 422 under the field (AC-3); out of range → `Alert.alert` with the range, "Salva comunque" saves, "Correggi" keeps editing (AC-21); "Rimuovi il mio prezzo" → confirmation (says the product will disappear when `catalog_price` is null, AC-45) → back to the list | — | 3, 7, 8, 9, 21, 45 |
| `src/app/(app)/index.tsx` (changed) | — | link "Prezzi di riferimento" → `/reference-prices` | — | 5 |
| `src/app/delete-account.tsx` (changed strings only) | — | consequences list without Personal reference prices | — | (000 AC-38) |

- **New Expo packages:** none.

## 6. Test strategy
**Backend.** `RefreshDatabase` on PostgreSQL; `Sanctum::actingAs` (token identity does not matter here); factories with the states of §3; assert JSON **and** the database. Catalog API tests in `tests/Feature/Api/V1/Catalog/`, Province tests in `tests/Feature/Api/V1/Province/`, import tests in `tests/Feature/Console/Catalog/` with small hand-made CSVs in `tests/Fixtures/Catalog/` (`v1.csv`, `v2-newer.csv`, `older.csv`, `units.csv`, `bad-rows.csv`, `duplicates.csv`, `ranges.csv`, `missing-column.csv`) plus the real sample `database/fixtures/Catalog/ortofrutta.csv`. `Event::fake([...])` for the two events. AC-55 uses a second connection (cloned at run time from `database.connections.pgsql` as `pgsql_lock_holder`) that holds `pg_advisory_lock` on the same key; this works inside `RefreshDatabase` because advisory locks are per session, not per transaction. AC-51's "unexpected error" creates, inside the test transaction, a temporary `BEFORE INSERT` trigger on `reference_prices` that raises for one product (DDL is transactional in PostgreSQL, so it disappears with the test).

**Mobile.** Tests in `mobile/src/__tests__/…`, never in `src/app`; `jest.mock('../api/catalog')`, `jest.mock('../api/provinces')`; `renderRouter` with a Verified User; RNTL async APIs; spy on `Alert.alert` to press buttons. Every `makeUser` helper in existing tests gains `province` (type change).

| AC | Test (PHPUnit Class::method or Jest file › name) | Layer | Type |
|---|---|---|---|
| AC-1 | `Catalog/CatalogAccessTest::test_ac1_guest_gets_401_and_no_data_on_every_catalog_route` (data provider, 4 routes) · `__tests__/navigation.test.tsx › AC-1 a Guest opening /reference-prices lands on Login` | api · mobile | feature · component |
| AC-3 | `Catalog/PriceOverrideTest::test_ac3_invalid_price_is_rejected_and_previous_price_kept` (provider: missing, `''`, `0`, `-1`, `abc`, `1,23456`, `100000`) · `__tests__/screens/reference-price-detail.test.tsx › AC-3 shows the price error under the field` | api · mobile | feature · component |
| AC-5 | `Catalog/CatalogProductListTest::test_ac5_lists_visible_products_with_province_price_unit_and_override_labels`, `…::test_ac5_list_runs_one_query_and_is_ordered` (query log with 1 and 50 products), `…::test_ac5_list_uses_italian_order` (`caffe`, `caffè`, `caffettiera` in that order; plain code-point order would put `caffè` last) · `__tests__/screens/reference-prices.test.tsx › AC-5 shows name, unit, price and the overridden badge with both prices`, `› shows a loading indicator`, `› shows a generic message on a server error` | api · mobile | feature · component |
| AC-6 | `Catalog/CatalogProductListTest::test_ac6_new_user_sees_prices_of_the_province_chosen_at_registration` (register via API → verify → list) | api | feature |
| AC-7 | `Catalog/PriceOverrideTest::test_ac7_override_is_the_users_effective_price_only`, `…::test_ac7_override_applies_after_a_province_change`; `tests/Feature/Models/CatalogProductPricesTest::test_r1_override_wins` · `reference-price-detail.test.tsx › AC-7 saving shows the entry as overridden` | api · mobile | feature · component |
| AC-8 | `Catalog/PriceOverrideTest::test_ac8_removing_restores_the_province_price`, `…::test_ac8_removing_restores_the_roma_price_when_the_province_has_none`, `…::test_ac8_removing_a_missing_override_is_harmless` · `reference-price-detail.test.tsx › AC-8 remove asks for confirmation then shows the catalog price`, `› AC-8 cancelling keeps my price` | api · mobile | feature · component |
| AC-9 | `Catalog/CatalogProductListTest::test_ac9_catalog_price_has_source_month_and_range` (index and show) · `reference-price-detail.test.tsx › AC-9 shows Fonte, ottobre 2026 and the range`; `__tests__/format/money.test.ts › formats prices, ranges and Italian months` | api · mobile | feature · component · unit |
| AC-10 | `Console/Catalog/ImportStarterCatalogTest::test_ac10_imports_products_and_provincial_prices_from_the_mimit_layout` (`v1.csv`), `…::test_ac10_real_sample_file_imports_every_row` (`ortofrutta.csv`: 37 products, inner brackets kept), `…::test_ac10_extra_fields_are_ignored` | api | feature |
| AC-11 | `tests/Unit/Catalog/UnitSuffixParserTest::test_ac11_accepted_spellings_map_to_unit_and_factor` (provider: every R4 spelling in mixed case, decimal amounts, inner brackets) · `ImportStarterCatalogTest::test_ac11_prices_are_converted_per_kg_l_or_piece` (the six spec examples, min and max too) | api | unit · feature |
| AC-12 | `UnitSuffixParserTest::test_ac12_unaccepted_or_missing_suffix_is_not_recognised` · `ImportStarterCatalogTest::test_ac12_bad_rows_are_skipped_with_reasons` (`bad-rows.csv`: each reason once), `…::test_ac12_printed_report_matches_the_stored_run` (counts and rows) · `tests/Unit/Catalog/CatalogRowParserTest::test_ac12_reason_order` | api | unit · feature |
| AC-13 | `ImportStarterCatalogTest::test_ac13_rerun_creates_nothing_and_reports_unchanged`, `…::test_ac13_names_match_ignoring_case_spaces_and_encoding`, `…::test_ac13_overrides_are_untouched` · `tests/Unit/Catalog/NameKeyTest::test_ac13_name_key_normalises_case_space_and_encoding_but_keeps_accents` (NFC: decomposed and composed `caffè` are equal; `m²` and `½` are kept, i.e. no NFKC) · `tests/Feature/Actions/Catalog/ImportProductRowsTest::test_ac13_inserted_products_use_name_key` (the rows given to `insertOrIgnore` carry `nameKey($name)`, so import and model never diverge) | api | feature · unit |
| AC-14 | `ImportStarterCatalogTest::test_ac14_newer_file_updates_matches_adds_new_and_keeps_missing_with_their_date` (`public_id`, first `name` spelling and `import_run_id` of untouched rows kept), `…::test_ac14_overrides_are_untouched` | api | feature |
| AC-16 | `Catalog/PriceOverrideTest::test_ac16_overrides_are_per_user` (B sets and removes on the same product; A's row unchanged; B's list never shows A's price); `RouteContractTest` (no route carries an Override id) | api | feature |
| AC-17 | `Catalog/CatalogAccessTest::test_ac17_catalog_products_and_reference_prices_cannot_be_written` (POST/PUT/PATCH/DELETE on `/catalog-products[/{id}]` → 405, rows unchanged) · `reference-price-detail.test.tsx › AC-17 offers no edit or delete of the product` | api · mobile | feature · component |
| AC-19 | `Catalog/CatalogProductListTest::test_ac19_empty_catalog_returns_an_empty_list` · `reference-prices.test.tsx › AC-19 shows that no reference prices are available yet` | api · mobile | feature · component |
| AC-20 | `Catalog/CatalogProductListTest::test_ac20_no_override_means_no_entry_is_overridden` · `reference-prices.test.tsx › AC-20 shows the hint without overrides`, `› AC-20 hides the hint once one product is overridden` | api · mobile | feature · component |
| AC-21 | `Catalog/PriceOverrideTest::test_ac21_out_of_range_price_is_saved_by_the_server` · `reference-price-detail.test.tsx › AC-21 below min or above max warns with the range and saves only on Salva comunque`, `› AC-21 equal to min or max does not warn`, `› AC-21 no range means no warning`, `› AC-21 Correggi saves nothing`; `money.test.ts › compareDecimals and parseDecimalInput` | api · mobile | feature · component · unit |
| AC-22 | `ImportStarterCatalogTest::test_ac22_older_row_replaces_the_stored_price_and_month` (`older.csv` after `v2-newer.csv`) | api | feature |
| AC-23 | `ImportStarterCatalogTest::test_ac23_latest_month_then_first_row_wins` (`duplicates.csv`: reasons `older_month_in_file` and `duplicate_row`) · `tests/Unit/Catalog/RowSelectionTest::test_ac23_selection_rules` | api | feature · unit |
| AC-24 | `ImportStarterCatalogTest::test_ac24_missing_or_inconsistent_range_imports_the_average_with_a_warning` (`ranges.csv`; min=avg and max=avg are consistent) | api | feature |
| AC-25 | `ImportStarterCatalogTest::test_ac25_other_source_name_is_recorded_on_created_and_updated_prices` | api | feature |
| AC-27 | `Auth/RegistrationTest::test_ac27_registration_stores_the_chosen_province` · `__tests__/screens/register.test.tsx › AC-27 sends the chosen province` | api · mobile | feature · component |
| AC-28 | `Auth/RegistrationTest::test_ac28_missing_or_unknown_province_is_rejected_without_user_or_email` (also with other field errors) · `register.test.tsx › AC-28 shows the province error next to the picker` | api · mobile | feature · component |
| AC-29 | `Province/ProvinceListTest::test_ac29_guest_and_user_get_the_list_sorted_by_name_with_codes` (`it-x-icu`: `Forlì-Cesena` before `Frosinone`, `L'Aquila` before `La Spezia`) · `__tests__/components/ProvincePicker.test.tsx › AC-29 searches by name and returns the code` | api · mobile | feature · component |
| AC-30 | `Auth/ProfileTest::test_ac30_me_includes_the_province` · `__tests__/screens/profile.test.tsx › AC-30 shows the province and Cambia provincia` | api · mobile | feature · component |
| AC-31 | `Province/ChangeProvinceTest::test_ac31_province_changes_without_password_and_prices_follow` · `__tests__/screens/change-province.test.tsx › AC-31 saves and shows the new province` | api · mobile | feature · component |
| AC-32 | `Province/ChangeProvinceTest::test_ac32_missing_or_unknown_province_is_rejected_and_kept` · `change-province.test.tsx › AC-32 shows the error` | api · mobile | feature · component |
| AC-33 | `Province/ChangeProvinceTest::test_ac33_overrides_are_kept_on_the_same_products` · `change-province.test.tsx › AC-33 explains that own prices are kept` | api · mobile | feature · component |
| AC-34 | `Province/ChangeProvinceTest::test_ac34_a_change_dispatches_effective_prices_changed_for_all_products`, `…::test_ac34_same_province_dispatches_nothing` (receipt recomputation is tested by spec 002, Q8) | api | feature |
| AC-37 | `Catalog/PriceOverrideTest::test_ac37_unknown_product_id_is_404_and_nothing_saved` (same body as AC-40) | api | feature |
| AC-38 | `Catalog/CatalogProductListTest::test_ac38_roma_price_is_used_and_flagged_when_the_province_has_none`, `…::test_ac38_a_roma_user_sees_no_roma_label`; `Models/CatalogProductPricesTest::test_r1_roma_fallback`, `…::test_r1_no_roma_province_row_means_only_province_prices_and_overrides` · `reference-prices.test.tsx › AC-38 shows prezzo di Roma as text` | api · mobile | feature · component |
| AC-39 | `Catalog/CatalogProductListTest::test_ac39_products_priced_in_neither_province_are_hidden`; `Catalog/CatalogProductShowTest::test_ac39_hidden_product_is_404`; `Models/CatalogProductPricesTest::test_r1_unavailable_without_any_price` | api | feature |
| AC-40 | `Catalog/PriceOverrideTest::test_ac40_override_on_an_unavailable_product_is_404_and_nothing_saved` (linking: spec 002) | api | feature |
| AC-42 | `Province/ProvinceRequiredTest::test_ac42_legacy_account_has_null_province_in_me` · `navigation.test.tsx › AC-42 a verified user without province sees only Choose province on start`, `› AC-42 … after sign-in`, `› AC-42 … after verifying the email` · `__tests__/screens/choose-province.test.tsx › AC-42 has no skip and offers Esci and Elimina account` | api · mobile | feature · component |
| AC-43 | `Province/ProvinceRequiredTest::test_ac43_routes_refuse_a_verified_user_without_province` (provider: catalog routes, PATCH /me, PUT /me/password, PUT /me/email, both /email routes), `…::test_ac43_sign_out_account_deletion_me_and_province_choice_stay_open`, `…::test_ac43_unverified_users_are_not_blocked_by_the_province_middleware`; `RouteContractTest` · `__tests__/auth/queryClient.test.ts › AC-43 a 403 province_required from a query or mutation invalidates ["me"]` | api · mobile | feature · unit |
| AC-44 | `Province/ChangeProvinceTest::test_ac44_user_without_province_chooses_one_and_can_use_the_catalog`, `…::test_ac44_invalid_choice_keeps_no_province` · `choose-province.test.tsx › AC-44 Conferma shows home`, `› AC-44 shows the validation error and stays` | api · mobile | feature · component |
| AC-45 | `Catalog/PriceOverrideTest::test_ac45_overridden_product_stays_visible_and_editable_after_a_province_change`, `…::test_ac45_removing_it_hides_the_product`; `CatalogProductListTest::test_ac45_override_only_product_has_null_catalog_price` · `reference-price-detail.test.tsx › AC-45 remove confirmation says the product will disappear` | api · mobile | feature · component |
| AC-46 | `Catalog/CatalogProductListTest::test_ac46_category_code_is_returned` · `__tests__/catalog/filter.test.ts › AC-46 groups under the fixed names in order, other and null codes under Altro`; `reference-prices.test.tsx › AC-46 shows the group headers` | api · mobile | feature · unit · component |
| AC-47 | `filter.test.ts › AC-47 filters by name ignoring case` · `reference-prices.test.tsx › AC-47 typing filters the list`, `› AC-47 shows no product matches` | mobile | unit · component |
| AC-48 | `Province/ChangeProvinceTest::test_ac34_a_change_dispatches_effective_prices_changed_for_all_products` provides the hook; the line behaviour is tested by spec 002 (Q8) | api | feature |
| AC-49 | `ImportStarterCatalogTest::test_ac49_completed_run_records_every_field_and_r12_identities_hold` | api | feature |
| AC-50 | `ImportStarterCatalogTest::test_ac50_skipped_and_warning_rows_are_recorded_with_line_product_province_and_reason` | api | feature |
| AC-51 | `ImportStarterCatalogTest::test_ac51_missing_file_fails_and_is_recorded`, `…::test_ac51_missing_required_field_fails_and_is_recorded`, `…::test_ac51_failed_run_after_parsing_keeps_no_counts_or_rows` (a file with skipped rows plus the `reference_prices` trigger: `rows_*` all 0, no `import_run_rows`), `…::test_ac51_unexpected_error_rolls_back_every_product_and_price` (temporary trigger on `reference_prices`; products and prices of the run are absent, previous prices unchanged, record `failed` with message, every count 0 and no `import_run_rows`), `…::test_ac51_error_while_completing_the_run_rolls_back_the_catalog` (B1: temporary `BEFORE UPDATE` trigger on `import_runs` raising when `NEW.outcome = 'completed'`; catalog exactly as before, run recorded `failed` with every count 0 and no rows, no `completed` record) | api | feature |
| AC-52 | `Console/Catalog/ImportRunsCommandTest::test_ac52_lists_runs_most_recent_first_with_counts`, `…::test_ac52_no_runs_message` | api | feature |
| AC-53 | `ImportRunsCommandTest::test_ac53_detail_shows_all_data_and_rows`, `…::test_ac53_unknown_run_is_not_found` | api | feature |
| AC-54 | `Catalog/CatalogAccessTest::test_ac54_no_route_exposes_import_runs` (no `api/*` route mentions import; `RouteContractTest::test_no_other_api_routes_exist`) | api | feature |
| AC-55 | `ImportStarterCatalogTest::test_ac55_second_run_is_refused_before_reading_and_recorded_failed` (lock held by `pgsql_lock_holder`; the file path does not even exist, the message is "another import is running"; catalog unchanged), `…::test_interrupted_running_run_is_marked_failed_by_the_next_run` (the current run is not touched) · `tests/Feature/Actions/Catalog/CatalogImportLockTest` (S2: one acquire and one unlock per run, unlock returns true and the lock is gone from `pg_locks` afterwards; `assertHeld()` fails after the lock was released behind its back and the run is recorded `failed` with `lock_lost` and no catalog change; the run record is final before unlock; an unlock error in `finally` is reported and the original exception still propagates) | api | feature |

Cross-cutting coverage:
- `tests/Feature/Database/CatalogSchemaConstraintsTest`: each named CHECK rejects a bad row (istat code `58`, blank name, unit `g`, price 0 and 100000, min without max, min > avg, day ≠ 1, blank source, outcome `done`, ended before started, failed without message, R12 identities, warning kind with a skip reason, line 1, uppercase `public_id`, empty `name_key`); the unique keys (and that two Provinces may share a name); RESTRICT on deleting a product with prices or Overrides and a Province with Users; cascade of Overrides and run rows; deleting an import run sets `reference_prices.import_run_id` to null and leaves the price unchanged (S4).
- Spec 000 regressions: `DeleteAccountTest::test_ac39_…` (the user's Overrides are gone) and `…::test_ac40_…` (catalog, Reference prices, Import runs and other Users' Overrides remain); `RouteContractTest` contract table updated with every new or changed route and the `province` middleware.
- `tests/Unit/Catalog/DecimalInputTest` (`1,50 €`, `1.234,5`, ` 2 `, `abc`, `-1`).
- Mobile: `__tests__/catalog/hooks.test.tsx` (setOverride updates the detail cache and invalidates the list; changeProvince replaces `['me']` and drops the catalog cache), `__tests__/format/money.test.ts`, `ProvincePicker.test.tsx` (label, error announced, search), every new screen `… shows a generic message on a server error`.

## 7. Risks, trade-offs, alternatives considered
- **Official Province list (external input, Q1).** The user provides the file; it could not be derived reliably here (Sardinia's provinces were reorganised recently, and bilingual names must match ISTAT). Only the seeder's real-file test (T14) and production depend on the file; everything else uses factories.
- **Two spec ACs are only half-testable in 001 (Q8):** AC-34 and AC-48 describe effects on Receipts, which spec 002 creates. 001 delivers and tests the hook (`EffectivePricesChanged` with `null` products after a Province change); 002 adds the listener and the receipt tests.
- **Interrupted runs (Q5):** a killed process leaves a `running` record until the next run marks it `failed` ("interrupted"). The spec lists only `completed`/`failed`; `running` is an internal, transient value.
- **Failed run counts (Q3, option B):** a failed run keeps only its failure message; all counts are 0 and no rows are stored, even when parsing had finished. To fix a bad file the Operator reruns it after correcting the error (a run that completes lists every skipped and warning row). Enforced by `import_runs_failed_counts_check`.
- **Run record vs catalog atomicity (db review B1):** a `completed` record is written in the same transaction as the catalog change, so a crash or error between "catalog committed" and "run completed" cannot happen. Only failure records are written after a rollback, in autocommit.
- **Price bounds (Q2):** a converted price that rounds to 0 or reaches €100000 cannot be stored. It is skipped with a new reason `price_out_of_range` rather than failing the whole run; AC-12 now lists this reason (spec amended 2026-12-12).
- **Single big transaction:** a full MIMIT month (about 100 Provinces × 150 products ≈ 15k rows) is 30 statements of 500 rows; User reads are never blocked (MVCC), and Users never write catalog rows. Parsing the whole file in memory is fine at this size.
- **Unpaginated list:** a Province has at most a few hundred visible products (~250 bytes each in JSON). If the catalog grows past ~2,000, add cursor pagination in a follow-up.
- **Locale:** the DB is libc `en_US.utf8` on musl, which compares by code point. Equality never depends on it: `name_key` and `istat_code` are compared byte by byte, and the unique indexes are on those columns. Only **ordering** depends on collation, and both user-facing orders use an explicit `COLLATE "it-x-icu"` (checked on `testing`: `caffe | caffè | caffettiera`, `Forlì-Cesena | Frosinone | L'Aquila | La Spezia`). No index uses the ICU collation, so an ICU or base-image upgrade needs no `REINDEX` for this feature.
- **Product name and category stay as first imported (Q4).** A later file with another spelling or category does not rename; acceptable because identity is the key, and it keeps imports idempotent.
- **Stale project doc:** CLAUDE.md says `app/Http/Resources/V1`; the code uses `app/Http/Resources/Api/V1`. The user should update CLAUDE.md (agents may not).
- **Rejected alternatives**
  - `istat_code` as the primary key of `provinces`: simpler joins, but the house rule is `id()` PKs; one lookup map per import is cheap.
  - `users.province_id NOT NULL` with a backfill: there is no correct value to backfill; the spec requires legacy accounts to choose (AC-42).
  - Storing a "fallback" Province or a national average: removed by the spec (R11).
  - A catalog advisory lock shared with User writes (old plan): Users no longer write catalog rows, so there is nothing to serialise.
  - Finalising a completed run outside the data transaction (first draft): a failure between the two commits would leave changed prices with a `running` or `failed` record (db review B1). The completion now commits with the catalog change; only failure records are written after the rollback.
  - Writing the run record from a second DB connection: not needed once completion is inside the transaction and failures are written after the rollback on the same direct connection.
  - Sorting Provinces with PHP `Collator('it_IT')`: replaced by `COLLATE "it-x-icu"` in SQL, so list and Province ordering use the same mechanism.
  - A unique index on `provinces.name`: ISTAT guarantees unique codes, not names across reorganisations; the seeder warns instead.
  - A queued job for the import: no User waits on it, and the Operator wants the report in the terminal.
  - Server-side name filter (`?search=`): the list is small and cached; client filtering updates on every keystroke.
  - Out-of-range check on the server: AC-21 is an app confirmation and R9 says it is never blocked; the server just accepts the price.
  - An `/overrides/{id}` resource: another id to authorise; the singleton sub-resource has none.
  - `Intl.NumberFormat`/`toLocaleString` for formatting, react-hook-form/zod, a picker library: unnecessary and less deterministic in Jest.
  - `xmax = 0` to tell inserts from updates: implementation detail; PostgreSQL 18 `RETURNING old/new` is documented.

## 8. Rollout
- Pre-launch, no feature flag. Migration 2 only adds a nullable column; the others create empty tables.
- **Order:** T1–T4 (Provinces, Province on users, registration, middleware and change) → T5–T10 (catalog schema, scope, endpoints, Overrides) → T11–T13 (import, run log) → T14 (real Province list, after Q1) → mobile T15–T23.
- **Operator runbook** (also in `catalog:import --help`):
  1. `docker compose exec -T laravel.test php artisan db:seed --class=ProvinceSeeder --force` on every deploy that changes `istat_provinces.csv` (idempotent).
  2. Confirm the MIMIT licence before the first production import (R10).
  3. `docker compose exec -T laravel.test php artisan catalog:import storage/app/private/imports/<file>.csv` (add `--source="…"` for another source, AC-25). Exit code 1 means the run failed and nothing changed.
  4. `php artisan catalog:import-runs` and `catalog:import-runs <id>` to review runs.
- Existing accounts (development only) see Choose province on next start.
- Until the first import, every User sees the empty catalog message (AC-19).

## 9. Resolved 2026-12-12 (answered by the user)
**Pending external input (not a question):** the user provides `database/fixtures/Provinces/istat_provinces.csv` (`istat_code,name`, one row per Province, metropolitan city or equivalent body, Italian name as ISTAT writes it, e.g. `021,Bolzano/Bozen`). T14 stays blocked until it is committed; every other task uses factories.

- **Q1 Official Province list:** supplied by the user (above).
- **Q2 Converted price out of storable bounds:** default accepted. The row is skipped with reason "price out of range" (`price_out_of_range`); spec AC-12 amended.
- **Q3 Counts of a failed run:** option B. A failed run stores all counts 0 and no `import_run_rows`; the reason is in `failure_message`; `import_runs_failed_counts_check` enforces it (§2, §3b step 7b).
- **Q4 Name and category of an existing product:** default accepted. Kept as first imported; never updated by later files.
- **Q5 Interrupted runs:** default accepted. Stored as `running` until the next run marks them `failed` with "importazione interrotta".
- **Q6 Default source name:** default accepted. `--source` may be omitted and then records "MIMIT – Osservatorio prezzi e tariffe".
- **Q7 File encoding and delimiter:** default accepted. UTF-8 (BOM allowed), `,` or `;` detected from the header; lines that are not valid UTF-8 are read as Windows-1252.
- **Q8 AC-34 and AC-48 coverage:** default accepted. `/spec-verify 001` accepts them as covered by the `EffectivePricesChanged` hook test; their receipt behaviour is verified with spec 002.

## 10. DB review (2026-12-12), folded in
- **B1** completion of a run (`completed` update + `import_run_rows`) is inside the catalog transaction; only failure records are written after the rollback (§3b step 7, §7). New test: error in the finalising UPDATE (trigger on `import_runs`) leaves the catalog unchanged and the run `failed`.
- **S1** Italian ordering with `COLLATE "it-x-icu"` for the list and the Provinces (PHP `Collator` dropped); equality stays byte-based (§2, §4, §7). New test: `caffe`, `caffè`, `caffettiera`.
- **S2** advisory lock hardening: direct non-pooled connection, one acquire and one unlock, pid recorded and `pg_locks` checked before the data transaction and at unlock, run finalised before unlock, unlock errors reported but never thrown from `finally`, interrupted-run clean-up excludes the current id (§3b steps 0–2, 7c).
- **S3** option B chosen by the user (Q3): failed runs store all counts 0 and no rows.
- **S4** `reference_prices.import_run_id` nullable, `nullOnDelete`; spec 002 treats it as a hint (§2, §3a).
- **S5** `price_source` not added in 001; 003's migration and upsert change described in §2.
- **S6** `provinces.name` not unique; the seeder warns on duplicates.
- **Nits** `nameKey()` uses NFC; unit test that imported product rows use `nameKey()`; test with no Roma row; no `REINDEX` advice; note on `CREATE INDEX CONCURRENTLY` for large `users` tables (§2b).

## Change log
- 2026-12-12: Delivery split into an MVP and a phase 2, approved by the user (status stays approved). New §0 "MVP slice": MVP scope, a one-transaction import guarded by `pg_try_advisory_xact_lock` with a printed report and no import log, no Province gate or change (a null Province gets Roma prices only until phase 2), no events, flat list and simple detail, minimal Provinces file. §1–§10 kept unchanged as the phase 2 reference; `tasks.md` rewritten as A-, M- and P-tasks.
