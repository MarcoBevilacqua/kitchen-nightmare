# Review: 002 Grocery receipt extraction

## Review 2 (2026-12-15), phase `mvp`

Scope: the same as Review 1. The MVP ACs from spec §10, as amended by the changelog of 2026-12-14 (HEIC later; review edits later except deleting a line) and 2026-12-15 (no `ReceiptConfirmed` event). Split ACs are judged on their MVP part only. Tasks A1 to A8 and M1 to M7. Branch `feat/002-grocery-receipt-extraction` at `d90a015`, working tree clean.

**Changes since Review 1 (`b4de26e`):** none to code or tests. `git diff b4de26e..d90a015` touches only `review.md`, `spec.md` (one changelog line) and `tasks.md` (V ticked). This run re-checked the code independently and re-ran every gate. I re-read `ApplyExtraction`, `ReceiptPolicy`, every receipt controller, `ReceiptFileController`, both Resources against `mobile/src/api/types.ts`, the routes, and the mobile secret storage. S1 and S3 are still present in the code, unchanged.

### Gates
| Gate | Result |
|---|---|
| `php artisan test --compact` (full suite) | 892 passed, 1 skipped (`ImagickCapabilitiesTest` HEIC, P11 reason), 4679 assertions, 303 s, exit 0 |
| `pint --test` | pass (262 files) |
| `phpstan analyse` (level 7) | no errors |
| `npm test` (mobile) | 48 suites, 503 tests passed |
| `npm run lint` (mobile) | clean |
| `npm run typecheck` (mobile) | clean |
| `route:list --path=api/v1/receipt` | 8 routes, matching plan §4 MVP rows (consent GET/PUT, receipts GET/POST, show, file, lines DELETE with scoped bindings, confirm). No later routes are registered |

### AC matrix (MVP)
| AC | Test(s) | Implementation | Verdict | Note |
|---|---|---|---|---|
| AC-1 (no HEIC) | `ReceiptUploadTest::test_ac1_accepted_formats_create_a_processing_receipt_and_queue_extraction`; `receipt-upload.test.tsx › AC-1`; `receipt-detail.test.tsx › AC-1`; `hooks.test.tsx` polling | `StoreReceiptRequest`, `UploadReceipt`, `ReceiptController@store`; `new.tsx`, `useReceipt` | ✅ | |
| AC-2 (HEIC rejected) | `ReceiptUploadTest::test_ac2_*` (3); `limits.test.ts`; `receipt-upload.test.tsx › AC-2` | content-sniffed `mimetypes` + stored-set check; `limits.ts` | ✅ | |
| AC-3 | `ReceiptUploadTest::test_ac3_files_over_5_mb_are_rejected`; mobile AC-3 tests | `max:5120`; `receipts_file_size_check` | ✅ | |
| AC-4 | `ReceiptUploadTest::test_ac4_multi_page_pdf_is_rejected`; `PdfPageCounterTest`; mobile AC-4 | `SinglePagePdf`, `PdfPageCounter` | ✅ | |
| AC-5 | `ReceiptUploadTest::test_ac5_missing_file_is_required`; mobile AC-5 | `bail|required|file` | ✅ | |
| AC-6 | `ReceiptAccessTest::test_ac6_guest_gets_401_and_no_data_on_every_receipt_route`; `RouteContractTest`; `navigation.test.tsx › AC-6 (spec 002)` | `auth:sanctum, verified` group; `(app)` guard | ✅ | |
| AC-7 | `ReceiptAccessTest::test_ac7_*` (2), `test_ac48_unverified_user_is_refused_on_the_read_routes` | `verified` middleware | ✅ | |
| AC-8 | `ExtractReceiptTest::test_ac8_*`; `ReceiptShowTest::test_ac8_*`; `receipt-detail.test.tsx › AC-8 and AC-9` | `ExtractReceipt` → `ApplyExtraction`; Resources | ✅ | |
| AC-9 | `ExtractReceiptTest::test_ac9_*`; `ExtractedReceiptNormalizerTest::test_ac9_*` (4) | normaliser header rules | ✅ | |
| AC-10 | `ExtractedReceiptNormalizerTest::test_ac10_*` (3); `format.test.ts › AC-10` | `::pack`, `PackSizeUnit::toBase` | ✅ | |
| AC-11 | `ExtractedReceiptNormalizerTest::test_ac11_*` (2) | `::multi` | ✅ | |
| AC-12 | `ExtractedReceiptNormalizerTest::test_ac12_*` | `::weighed` | ✅ | |
| AC-13 | `QuantityEstimatorTest::test_ac13_r1_*`; `LineQuantityResolverTest`; `ExtractReceiptTest::test_ac13_*` (2) | `QuantityEstimator`, `LineQuantityResolver`, `ApplyExtraction` | ✅ | Cannot happen for real Users in the MVP, because nothing creates links (changelog 2026-12-14) |
| AC-14 | `ExtractReceiptTest::test_ac14_*`; `LineQuantityResolverTest::test_ac14_*` | resolver → `unknown` | ✅ | |
| AC-15 | `ExtractReceiptTest::test_ac15_*`, `test_r13_*`; `ApplyExtractionTest::test_ac15_ac13_*` | `ApplyExtraction` auto-link | ⚠️ | S1 is still open: unrecognised drafts are also linked. Not reachable in the MVP |
| AC-16 | `ExtractedReceiptNormalizerTest::test_ac16_*` (6); `ReceiptSchemaConstraintsTest` net_price; `ReceiptListingTest::test_r5_*` | normaliser; generated STORED `net_price` | ✅ | |
| AC-17 | `ExtractedReceiptNormalizerTest::test_ac17_*` (2) | normaliser drops non-items | ✅ | |
| AC-18 | `ExtractedReceiptNormalizerTest::test_ac18_*` (3); `ReceiptShowTest::test_ac18_*`; `receipt-detail.test.tsx › AC-18` | normaliser; `forListing()` sums items only | ✅ | |
| AC-20 (status, message) | `ExtractReceiptTest::test_ac20_*`; `receipt-detail.test.tsx › AC-20` | `ApplyExtraction`; detail screen | ✅ | |
| AC-21 (failed, message) | `ExtractReceiptTest::test_ac21_*` (4); `FailExtractionTest`; Claude classifier, mapper and extractor `test_ac21_*`; `receipt-detail.test.tsx › AC-21` (2) | `ExtractReceipt`, `FailExtraction`, `ClaudeErrorClassifier` | ✅ | S3 (timeout budget) still open |
| AC-22 | `ExtractedReceiptNormalizerTest::test_ac22_*` | normaliser `void_or_return` | ✅ | |
| AC-25 (delete a line) | `ReceiptLineTest::test_ac25_*` (2); `receipt-detail.test.tsx › AC-25` (3), `› 409 on delete` | `DeleteReceiptLine`, `ReceiptLineController@destroy` | ✅ | |
| AC-26 (discard) | `ReceiptLineTest::test_ac26_*`; `receipt-detail.test.tsx › AC-26` | same | ✅ | |
| AC-30 | `ReceiptConfirmTest::test_ac30_*` (3), twice → 409, processing/failed → 409; `receipt-detail.test.tsx › AC-30` | `ConfirmReceipt`, `ReceiptConfirmationController` | ✅ | No event, as the plan requires |
| AC-31 | `ReceiptConfirmTest::test_ac31_*`; `receipt-detail.test.tsx › AC-31` | `ConfirmReceipt::lineErrors` | ✅ | |
| AC-32 | `ReceiptConfirmTest::test_ac32_*` (provider incl. null price with discount); `confirmErrors.test.ts`; `receipt-detail.test.tsx › AC-32` | `ConfirmReceipt::lineErrors` on `line_price` | ✅ | |
| AC-33 (deletions kept) | `ReceiptLineTest::test_ac33_*` | each delete persists | ✅ | |
| AC-35 | `ReceiptShowTest::test_ac35_*`; `QuantityText.test.tsx` (2); `format.test.ts`; `receipt-detail.test.tsx › AC-35` | `ReceiptLineResource`; `QuantityText` | ✅ | |
| AC-36 | `ReceiptConfirmTest::test_ac36_*`; `format.test.ts`; list and detail AC-36 | nullable date; `formatPurchaseDate` | ✅ | |
| AC-42 | `ReceiptListTest::test_ac42_*` (2); `ReceiptListingTest::test_ac42_*` (3); `receipts-list.test.tsx › AC-42` | `scopeForListing`, `index` scoped by `user_id` | ✅ | |
| AC-43 | `ReceiptListTest::test_ac43_*`; `receipts-list.test.tsx › AC-43` | `receipts/index.tsx` | ✅ | |
| AC-44 (lines, labels, file) | `ReceiptShowTest::test_ac44_*`; `ReceiptFileTest::test_ac44_*` (2); `receipt-file.test.tsx › AC-44` (2); `download.test.ts` | `ReceiptFileController`; `downloadReceiptFile`; `file.tsx` | ✅ | |
| AC-48 (view, delete line, confirm, file) | `ReceiptAccessTest::test_ac48_*` (provider: show, file, delete line, confirm; unknown id); `ReceiptLineTest::test_ac48_*` (3); `ReceiptConfirmTest::test_ac48_*` | `ReceiptPolicy` `denyAsNotFound`; `authorize()` in each action; `scopeBindings` | ✅ | Re-checked: all 4 receipt-bound actions call `authorize()` before any Action |
| AC-49 (owner only) | `ReceiptFileTest::test_ac49_*` (2); Guest 401 on file | `downloadFile` policy; private `local` disk | ✅ | N1 still open (one tautological assertion) |
| AC-50 | `ReceiptConsentTest::test_ac50_*` (6); `ClaudeRequestBuilderTest::test_r14_*`, `test_ac50_*`; `ClaudeReceiptExtractorTest::test_r14_*`; `receipt-upload.test.tsx › AC-50` (2) | `StoreReceiptRequest::authorize`, `AcceptReceiptConsent`, `ConsentNotice` | ✅ | |

**Rules:** R1 to R8, R12, R13 and R14 are covered as described in Review 1 (✅). R13 still has the S1 caveat. R14 has been verified up to the serialised HTTP request but never sent live (S2).

### Deferred to `later` (not marked ❌)
- Entirely later: AC-19, AC-23, AC-24, AC-27, AC-28, AC-29, AC-34, AC-37, AC-38, AC-39, AC-40, AC-45, AC-46, AC-47; R9, R10, R11.
- Later parts of split ACs: HEIC in AC-1, AC-2 and R8 (P11); AC-20 add by hand and delete; AC-21 retry and delete; AC-25 edits and add a line (P12/P13); AC-26 convert; AC-33 all edits; AC-44 "Reopen" and "no longer available"; AC-48 edit, reopen, retry and delete; AC-49 not served after deletion; R6 mismatch warning.
- AC-37 (price part), AC-39 and AC-40 wait for spec 001 phase 2. The accuracy NFR and the 30 s p95 measurement are in P6. AC-41 has been removed.
- Later-phase code the plan allows in the MVP is unchanged: the edit screens behind `REVIEW_EDITS_ENABLED = false`, the resolver branches, the `heic()` factory state and the HEIC mime values.

### Cross-cutting checks (re-verified)
- Authorization, the API contract (`types.ts` and the Resources match key by key), mobile secrets (token only in `tokenStore`/expo-secure-store, no AsyncStorage, no AI key, only `.env.example` committed, no `fetch` in screens), mass assignment, N+1, DB constraints, input validation, empty and error states, and scope: all unchanged from Review 1 and confirmed in the code.

### Findings (by severity)
**Blocking:** none.

**Should fix (carried over, still open)**
- **S1.** `app/Actions/Receipts/ApplyExtraction.php` still looks up remembered links for every draft whatever its `kind`: `$productId = $draft->description === '' ? null : ($linked[...] ?? null)`. An unrecognised or void draft whose description matches a link would break `receipt_lines_unrecognised_check` and fail the Receipt after 3 paid retries. It cannot happen in the MVP. Fix it before or with P12, with a regression test.
- **S2.** The live smoke run against Claude (`receipts:extract-smoke`, JPG and PDF) has still not been done or recorded. This is a release gate before real Users.
- **S3.** The timeout budget is unchanged: SDK `timeout_seconds` 60 with the default `maxRetries` 2, while the job `$timeout` is 80. Set `maxRetries: 0` or shrink the budget before production.

**Nits:** N1 to N9 from Review 1 are all still open. One new nit:
- N10. `GET /receipts` returns every Receipt of the User without pagination. That is fine for weekly receipts in the MVP, and the spec does not ask for paging. Revisit it before the history grows to hundreds of rows.
- The N4 reminder still applies: the spec front matter still says `updated: 2026-12-13`, although the changelog has entries from 2026-12-15.

### Verdict
**Ready.** Every MVP AC and rule is covered, and all six gates pass on `d90a015`. Nothing has regressed since Review 1. S1 to S3 are still open with the same deadlines.

**mvp verified** (2026-12-15, re-run). The spec status stays `in-progress`.


## Review 1 (2026-12-15), phase `mvp`

Scope: the ACs that spec §10 assigns to the MVP, as amended by the changelog of 2026-12-14 (HEIC later, task P11; review edits later except deleting a line, tasks P12/P13) and 2026-12-15 (no `ReceiptConfirmed` event in spec 002), and plan §0. Split ACs are judged on their MVP part only: AC-1/AC-2 (no HEIC), AC-20 (status and message), AC-21 (status `failed` and message), AC-25 (delete a line), AC-26 (discard), AC-33 (deletions kept), AC-44 (lines, labels, original file), AC-48 (view, delete a line, confirm, original file), AC-49 (only the owner downloads), R6 (computed total). Rules R1–R8, R12, R13, R14. Tasks A1–A8 and M1–M7. Branch `feat/002-grocery-receipt-extraction` at `b4de26e`.

### Gates
| Gate | Result |
|---|---|
| `php artisan test --compact` (full suite, incl. specs 000 and 001) | 892 passed, 1 skipped, 4679 assertions, 235 s, exit 0 |
| `pint --test` | pass (262 files) |
| `phpstan analyse` (level 7) | no errors |
| `npm test` (mobile) | 48 suites, 503 tests passed |
| `npm run lint` (mobile) | clean |
| `npm run typecheck` (mobile) | clean |
| `route:list --path=api` vs plan §4 (MVP rows) | match: 8 receipt routes (`receipt-consent` GET/PUT, `receipts` GET/POST with `throttle:receipt-uploads`, `receipts/{receipt}` GET, `…/file` GET, `…/lines/{line}` DELETE with scoped bindings, `…/confirm` POST), all in `auth:sanctum, verified`. `v1.receipts.update`, `lines.store`, `lines.update`, `retry`, `reopen`, `destroy` are not registered, as planned. `RouteContractTest` asserts the middleware of all 8 |

The skipped test is `ImagickCapabilitiesTest::test_imagick_decodes_a_heic_photo`. It is skipped with an explicit P11 reason (no HEVC decoder in libheif). This is right for the MVP, where HEIC is rejected with the AC-2 message.

### AC matrix (MVP)
| AC | Test(s) | Implementation | Verdict | Note |
|---|---|---|---|---|
| AC-1 (no HEIC) | `ReceiptUploadTest::test_ac1_accepted_formats_create_a_processing_receipt_and_queue_extraction` (jpg, png, webp, 1-page pdf: full JSON, row, path `users/{id}/receipts/{ulid}.{ext}`, stored bytes, one job pushed for that Receipt); `receipt-upload.test.tsx › AC-1 uploads the chosen photo and shows the processing state`; `receipt-detail.test.tsx › AC-1 shows the processing state`; `hooks.test.tsx › polls while processing and stops on to_review` | `StoreReceiptRequest`, `ReceiptValidationRules`, `UploadReceipt` (private `local` disk, `afterCommit` dispatch), `ReceiptController@store`; `new.tsx`, `[id]/index.tsx`, `useReceipt` polling | ✅ | |
| AC-2 (HEIC rejected) | `ReceiptUploadTest::test_ac2_heic_and_heif_are_rejected_in_the_mvp` (heic, heif, both `-sequence`), `test_ac2_other_formats_are_rejected_listing_the_accepted_ones` (gif, txt, text named `.jpg`, text named `.pdf`), `test_ac2_a_pdf_that_cannot_be_read_is_an_unsupported_format`; `limits.test.ts › AC-2 …` (incl. HEIC); `receipt-upload.test.tsx › AC-2 …` | `mimetypes` by content + `after()` check of the stored set (S6), `SinglePagePdf` unreadable → format message; `limits.ts` | ✅ | Each case asserts the exact message, no row, no file and no job |
| AC-3 | `ReceiptUploadTest::test_ac3_files_over_5_mb_are_rejected` (5 MB exactly accepted, +1 KB rejected); `limits.test.ts › AC-3`; `receipt-upload.test.tsx › AC-3` | `max:5120` from `config('receipts.max_upload_kb')`; DB `receipts_file_size_check` ceiling | ✅ | Container `upload_max_filesize`/`post_max_size` = 100M, so the 422 comes from the rule, not PHP |
| AC-4 | `ReceiptUploadTest::test_ac4_multi_page_pdf_is_rejected`; `PdfPageCounterTest`; `receipt-upload.test.tsx › AC-4` | `SinglePagePdf`, `PdfPageCounter` (`pdf:` coder forced, `pingImage`) | ✅ | |
| AC-5 | `ReceiptUploadTest::test_ac5_missing_file_is_required` (absent, and a string); `receipt-upload.test.tsx › AC-5 Carica without a file shows Seleziona un file` | `bail|required|file` | ✅ | |
| AC-6 | `ReceiptAccessTest::test_ac6_guest_gets_401_and_no_data_on_every_receipt_route` (show, file, delete line, confirm, list); `ReceiptConfirmTest::test_guest_gets_401`; `ReceiptLineTest::test_ac48_guest_gets_401_and_the_line_is_kept`; `RouteContractTest` (all 8 routes `auth:sanctum`); `navigation.test.tsx › AC-6 (spec 002) a Guest opening /receipts lands on Login` | `auth:sanctum, verified` group; `(app)` guard | ✅ | Guest 401 on upload and consent is proven by the route middleware assertion, not by a request |
| AC-7 | `ReceiptAccessTest::test_ac7_unverified_user_cannot_upload` (403 `email_unverified`, nothing stored or queued), `test_ac7_unverified_user_cannot_use_the_consent_routes`, `test_ac48_unverified_user_is_refused_on_the_read_routes`; `ReceiptLineTest::test_ac48_unverified_user_is_refused` | `verified` middleware | ✅ | |
| AC-8 | `ExtractReceiptTest::test_ac8_success_sets_to_review_with_one_line_per_item`; `ReceiptShowTest::test_ac8_extracted_receipt_shows_one_line_per_item_in_position_order`; `ReceiptResourceTest::test_receipt_shape_with_lines_in_position_order`; `ClaudeResponseMapperTest::test_ac8_not_a_receipt_is_mapped_not_failed`; `receipt-detail.test.tsx › AC-8 and AC-9 show the header and each line…` | `ExtractReceipt` → `ApplyExtraction`; `ReceiptResource`/`ReceiptLineResource`; `ReceiptLineRow`, `QuantityText` | ✅ | |
| AC-9 | `ExtractReceiptTest::test_ac9_store_date_and_total_are_filled_or_left_empty`; `ExtractedReceiptNormalizerTest::test_ac9_*` (4 tests: valid, invalid, boundaries, squish/200); `receipt-detail.test.tsx › AC-9 shows placeholders…` | `ExtractedReceiptNormalizer` header rules | ✅ | |
| AC-10 | `ExtractedReceiptNormalizerTest::test_ac10_pack_notation_keeps_count_and_size_and_totals_2_64_l`, `test_ac10_pack_totals_are_converted_to_kg_or_l`, `test_ac10_inconsistent_notation_numbers_are_ignored`; `format.test.ts › AC-10 formats 4 × 660 ml and 2,64 l` | `ExtractedReceiptNormalizer::pack`, `PackSizeUnit::toBase`; `format.ts` | ✅ | |
| AC-11 | `ExtractedReceiptNormalizerTest::test_ac11_multi_quantity_line_is_2_pieces_at_1_20_for_2_40`, `test_ac11_multi_line_price_is_count_times_unit_price_rounded_half_up` | `::multi` | ✅ | |
| AC-12 | `ExtractedReceiptNormalizerTest::test_ac12_weighed_line_keeps_weight_and_stated_price` (g converted) | `::weighed` | ✅ | |
| AC-13 | `QuantityEstimatorTest::test_ac13_r1_*` (5 tests); `LineQuantityResolverTest::test_ac13_*`; `ExtractReceiptTest::test_ac13_linked_line_without_quantity_is_estimated_from_the_effective_price` (Override, Province, Roma, pieces), `test_ac13_printed_quantity_is_never_overwritten_by_an_estimate` | `QuantityEstimator`, `LineQuantityResolver`, `ApplyExtraction` (`withPricesFor`) | ✅ | Not reachable by real Users in the MVP: lines are only linked through remembered links, and those are only created by manual linking (P12). This is acknowledged in the spec changelog of 2026-12-14 |
| AC-14 | `ExtractReceiptTest::test_ac14_unlinked_or_unavailable_line_has_unknown_quantity`; `LineQuantityResolverTest::test_ac14_*` | resolver rule 2 → `unknown` | ✅ | Typing a quantity (AC-29) is later |
| AC-15 | `ExtractReceiptTest::test_ac15_remembered_description_links_the_line` (case and spacing ignored; another User's link not applied), `test_r13_remembered_link_to_a_product_no_longer_available_is_ignored`; `ApplyExtractionTest::test_ac15_ac13_remembered_links_and_effective_prices_use_one_query_each` | `ApplyExtraction` auto-link by `ReceiptDescriptionLink::key()` = `CatalogProduct::nameKey()`, filtered by `visibleTo` | ⚠️ | The tests cover item lines only. `ApplyExtraction` also links **unrecognised** drafts whose description matches a link, which violates `receipt_lines_unrecognised_check` (finding S1). Not reachable in the MVP (no links can be created). Accent encoding is covered only through spec 001 `NameKeyTest`; plan §6 `DescriptionKeyTest` was not written |
| AC-16 | `ExtractedReceiptNormalizerTest::test_ac16_*` (6 tests: reduces the preceding item, two add up, leading discount → unrecognised, unparsable discount, larger than price); `ReceiptSchemaConstraintsTest` (generated STORED `net_price`, NULL without price, floored at 0); `ReceiptListingTest::test_r5_computed_total_uses_the_net_price_never_below_zero` | normaliser discount handling; generated column | ✅ | |
| AC-17 | `ExtractedReceiptNormalizerTest::test_ac17_non_item_lines_are_not_recorded`, `test_ac17_a_non_item_between_an_item_and_its_discount_does_not_break_the_chain` | normaliser drops `non_item` | ✅ | |
| AC-18 | `ExtractedReceiptNormalizerTest::test_ac18_*` (3 tests); `ReceiptShowTest::test_ac18_unrecognised_lines_are_left_out_of_the_computed_total`; `receipt-detail.test.tsx › AC-18 groups unrecognised lines under Righe da risolvere with their raw text` | normaliser → `unrecognised`; `forListing()` sums `kind = item` only | ✅ | |
| AC-20 (status, message) | `ExtractReceiptTest::test_ac20_no_items_found_sets_to_review_without_lines`; `receipt-detail.test.tsx › AC-20 empty receipt shows no Aggiungi riga` (asserts "Nessun articolo trovato su questo scontrino") | `ApplyExtraction` zero lines → `to_review`; detail screen | ✅ | |
| AC-21 (failed + message) | `ExtractReceiptTest::test_ac21_unreadable_file_sets_failed`, `test_ac21_permanent_error_sets_failed_and_reports`, `test_ac21_transient_errors_are_retried_then_fail`, `test_ac21_unexpected_error_in_failed_hook_sets_extraction_failed`; `FailExtractionTest` (S4 row); `ClaudeErrorClassifierTest`, `ClaudeResponseMapperTest::test_ac21_*`, `ClaudeReceiptExtractorTest::test_ac21_*` (through the SDK and a Guzzle MockHandler), `ReceiptImagePreparerTest::test_ac21_*`; `receipt-detail.test.tsx › AC-21 shows the failure message`, `› AC-21 shows the message for an extraction failure` | `ExtractReceipt` (tries 3, backoff 15/60, `failed()`), `FailExtraction`, `ClaudeErrorClassifier`, `ClaudeResponseMapper` | ✅ | Retry and delete are later |
| AC-22 | `ExtractedReceiptNormalizerTest::test_ac22_storno_and_reso_are_void_unrecognised_and_never_applied` | normaliser `void_or_return` → unrecognised with `is_void_or_return` | ✅ | |
| AC-25 (delete a line) | `ReceiptLineTest::test_ac25_owner_deletes_a_line` (response has the remaining lines), `test_ac25_confirmed_or_processing_receipt_is_not_editable` (409); `receipt-detail.test.tsx › AC-25 every line offers Elimina and no edit action`, `› AC-25 Elimina asks for confirmation and removes the line`, `› AC-25 cancelling the confirmation keeps the line`, `› 409 on delete shows the message and refreshes` | `DeleteReceiptLine` (row lock, 409), `ReceiptLineController@destroy` (`scopeBindings`); `REVIEW_EDITS_ENABLED = false` | ✅ | |
| AC-26 (discard) | `ReceiptLineTest::test_ac26_unrecognised_and_void_lines_can_be_discarded`; `receipt-detail.test.tsx › AC-26 Elimina discards an unrecognised line` | same | ✅ | "Converti" is hidden behind the flag |
| AC-30 | `ReceiptConfirmTest::test_ac30_valid_receipt_is_confirmed_and_listed` (row: status, `confirmed_at`, `failure_reason` null; list shows it), `test_ac30_receipt_without_lines_can_be_confirmed` (D4), `test_ac30_unknown_quantity_is_allowed`, `test_confirming_twice_is_409`, `test_processing_or_failed_receipt_cannot_be_confirmed`; `receipt-detail.test.tsx › AC-30 Conferma shows the confirmed receipt` | `ConfirmReceipt` (lock, one UPDATE), `ReceiptConfirmationController` | ✅ | No event raised, as the 2026-12-15 change requires |
| AC-31 | `ReceiptConfirmTest::test_ac31_unrecognised_lines_block_with_an_error_per_line`; `receipt-detail.test.tsx › AC-31 highlights the unresolved lines` | `ConfirmReceipt::lineErrors` (`lines.{id}.kind`, "Riga non riconosciuta: eliminala."); `confirmErrors.ts` | ✅ | |
| AC-32 | `ReceiptConfirmTest::test_ac32_invalid_item_lines_block_with_an_error_per_line` (provider incl. null price with a discount, B1); `confirmErrors.test.ts`; `receipt-detail.test.tsx › AC-32 shows the error on each invalid line` | `ConfirmReceipt::lineErrors` on `line_price`, not `net_price` | ✅ | Negative prices cannot be stored (CHECK) |
| AC-33 (deletions kept) | `ReceiptLineTest::test_ac33_deleted_line_stays_deleted_and_the_receipt_stays_to_review` | each delete persists at once | ✅ | |
| AC-35 | `ReceiptShowTest::test_ac35_quantity_source_is_returned_for_every_line`; `QuantityText.test.tsx › AC-35 …` (2 tests); `format.test.ts › AC-35 …`; `receipt-detail.test.tsx › AC-35 confirmed receipt keeps the labels` | `ReceiptLineResource.quantity_source`; `QuantityText` (text label, NFR accessibility) | ✅ | |
| AC-36 | `ReceiptConfirmTest::test_ac36_confirms_without_purchase_date`; `format.test.ts › AC-36 …`; `receipts-list.test.tsx › AC-36 …`; `receipt-detail.test.tsx › AC-36 …` | nullable `purchase_date`; `formatPurchaseDate` | ✅ | |
| AC-42 | `ReceiptListTest::test_ac42_lists_only_own_receipts_with_fields`, `test_ac42_sorted_by_purchase_date_then_upload_date`; `ReceiptListingTest::test_ac42_*` (3 tests, Europe/Rome upload day, ties); `receipts-list.test.tsx › AC-42 …` (fields, server order, home link) | `Receipt::scopeForListing` (sub-selects, no N+1), `ReceiptController@index` | ✅ | |
| AC-43 | `ReceiptListTest::test_ac43_no_receipts_returns_an_empty_list`; `receipts-list.test.tsx › AC-43 empty state offers Carica il primo scontrino` | `receipts/index.tsx` | ✅ | |
| AC-44 (lines, labels, file) | `ReceiptShowTest::test_ac44_confirmed_receipt_has_lines_and_file`; `ReceiptFileTest::test_ac44_owner_gets_the_original_bytes_and_type`, `test_ac44_pdf_is_served_with_its_stored_content_type`; `receipt-detail.test.tsx › AC-44 …`; `receipt-file.test.tsx › AC-44 shows a downloaded image`, `› AC-44 opens a PDF with the system viewer`; `download.test.ts` | `ReceiptFileController` (stream, stored type, `inline`, `private, no-store`); `downloadReceiptFile` (bearer, 401 → sign out); `file.tsx` | ✅ | "Reopen" and "no longer available" are later |
| AC-48 (view, delete line, confirm, file) | `ReceiptAccessTest::test_ac48_another_users_receipt_is_404_on_every_route` (show, file, delete line, confirm), `test_ac48_unknown_receipt_id_is_404_like_a_foreign_one`; `ReceiptLineTest::test_ac48_a_line_of_another_receipt_is_404`, `test_ac48_deleting_a_line_of_another_users_receipt_is_404`, `test_ac48_not_editable_status_is_not_revealed_to_a_non_owner`; `ReceiptConfirmTest::test_ac48_confirming_another_users_receipt_is_404` | `ReceiptPolicy` → `denyAsNotFound`; `authorize()` in every controller action before the Action's 409; `scopeBindings` | ✅ | The list is scoped by `user_id` (asserted in `test_ac42_lists_only_own_receipts_with_fields`) |
| AC-49 (owner only) | `ReceiptFileTest::test_ac49_only_the_owner_can_download` (404, bytes not in body), `test_ac49_files_are_not_on_a_public_disk`; `ReceiptAccessTest` (Guest 401 on file) | `ReceiptPolicy::downloadFile`; private `local` disk (`storage/app/private`) | ✅ | `test_ac49_files_are_not_on_a_public_disk` is partly tautological (nit N1), but the upload tests assert the `local` disk and path |
| AC-50 | `ReceiptConsentTest::test_ac50_*` (6 tests: upload 403 `receipt_consent_required` with nothing stored, records provider and time, `accepted` must be true, a different configured provider asks again); `ClaudeRequestBuilderTest::test_r14_*`, `test_ac50_instructions_are_a_fixed_non_empty_text_without_placeholders`; `ClaudeReceiptExtractorTest::test_r14_the_request_sent_has_only_the_jpeg_and_the_fixed_instructions`; `receipt-upload.test.tsx › AC-50 notice names Anthropic and must be accepted before uploading`, `› AC-50 a 403 receipt_consent_required shows the notice again` | `StoreReceiptRequest::authorize/failedAuthorization`, `AcceptReceiptConsent`, `User::hasReceiptConsent`, `ReceiptConsentResource`; `ConsentNotice` | ✅ | The notice text names the provider from the API and says that no personal data is sent |

**Rules (MVP)**
| Rule | Test(s) | Verdict | Note |
|---|---|---|---|
| R1 | `QuantityEstimatorTest` (rounding half-up, 3 dp for kg/l, pieces nearest with minimum 1, precise division) | ✅ | The estimate is not bounded by the `quantity < 1000000` CHECK (nit N8) |
| R2 | `ReceiptSchemaConstraintsTest` (`quantity_source` CHECK ties `unknown` to a null quantity); `LineQuantityResolverTest` | ✅ | |
| R3, R4 | AC-10, AC-11 tests | ✅ | |
| R5 | `ReceiptSchemaConstraintsTest::test_r5_net_price_is_generated_and_null_without_price`; `ReceiptListingTest::test_r5_…` | ✅ | |
| R6 (computed total) | `ReceiptListingTest::test_r6_line_without_price_adds_nothing_to_the_computed_total`, `test_r6_receipt_whose_only_line_has_no_price_has_a_zero_computed_total` | ✅ | The mismatch warning is later |
| R7 | normaliser 2-dp money and `numeric(10,2)` columns; `test_ac10_amount_accepts_italian_formats`; `format.test.ts` | ✅ | |
| R8 | AC-1 to AC-4 tests | ✅ | HEIC is later (P11) |
| R12 | `test_ac22_…`, `test_r12_item_prices_are_never_negative`, `test_r12_a_zero_price_item_is_valid`; `receipt_lines_line_price_check` | ✅ | |
| R13 | `test_ac15_…`, `test_r13_remembered_link_to_a_product_no_longer_available_is_ignored` | ✅ | See finding S1 for unrecognised lines |
| R14 | `ClaudeRequestBuilderTest` (only the file plus fixed instructions; no `thinking`, `system`, `metadata` or prefill; base64 without line breaks; closed schema); `ClaudeReceiptExtractorTest` (the HTTP body the SDK actually serialises: `model`, `max_tokens`, `output_config.effort`, `output_config.format`, JPEG re-encoding, PDF as a document); `ReceiptImagePreparerTest` (EXIF/GPS stripped, orientation, downscale); `ClaudeErrorClassifierTest::test_r14_the_exception_message_does_not_leak_the_api_key_or_the_file`; `ReceiptExtractorBindingTest` (replaceable binding, key and timeout from config); `ExtractSmokeCommandTest` (local only) | ✅ | Verified up to the HTTP request. **It has never been sent live** (finding S2). EU processing uses the global API by decision D1 (a) |

**NFRs (testable parts)**
- Performance, "never blocked": extraction runs in a queued job, and the app polls every 2 s (`hooks.test.tsx`). ✅. The 30 s p95 target cannot be measured without the live API (P6).
- Security and privacy: owner-only access, private disk, server-only key, consent first, metadata stripped, no User data in the request. ✅. See findings S2 and N2.
- Auditability: `quantity_source` is kept on confirmed lines (CHECK plus resource). ✅
- Accessibility: the labels are text (`QuantityText.test.tsx`). ✅
- Localisation: amounts and dates in Italian format (`format.test.ts`). ✅. Decimal-comma **input** arrives with the review edits (later).

### Deferred to `later` (not marked ❌)
- Entirely later: AC-19, AC-23, AC-24, AC-27, AC-28, AC-29, AC-34, AC-37, AC-38, AC-39, AC-40, AC-45, AC-46, AC-47; R9, R10, R11.
- Later parts of split ACs: HEIC/HEIF acceptance in AC-1, AC-2 and R8 (P11); AC-20 add by hand and delete; AC-21 retry and delete; AC-25 header and line edits, add a line (P12/P13); AC-26 convert to an item; AC-33 all edits; AC-44 "Reopen" and "no longer available"; AC-48 edit, reopen, retry, delete; AC-49 not served after deletion; R6 mismatch warning.
- AC-37 (price part), AC-39 and AC-40 wait for spec 001 phase 2 (P1, P3). The accuracy NFR and the 30 s p95 measurement belong to P6.
- AC-41 is removed (no task).
- Expected later-phase code that the plan and tasks allow in the MVP: `edit.tsx`, `lines/[lineId].tsx`, `lines/new.tsx`, `CatalogProductPicker`, and `updateReceipt`/`addReceiptLine`/`updateReceiptLine` in `api/receipts.ts`, kept for P13 behind `REVIEW_EDITS_ENABLED = false`. `LineQuantityResolver` keeps the AC-27/28/29 branches, unit-tested. The `heic()` factory state and the `image/heic`/`image/heif` values in the mime CHECK are kept for P11.

### Cross-cutting checks
- **Authorization:** every receipt controller action calls `$this->authorize()` before any Action. A non-owner gets 404 with the same body as an unknown id and never sees a 409. Lines use `scopeBindings()`. The list is scoped by `user_id`. Consent is enforced on the server (403), not only in the app.
- **API contract:** `mobile/src/api/types.ts` matches `ReceiptResource`, `ReceiptLineResource` and `ReceiptConsentResource` key by key: types, nullability, `lines` only on detail, `pack`, `catalog_product`, and `file {available, mime_type, size}`. No drift.
- **Mobile secrets:** the token is in expo-secure-store (`tokenStore`), with no AsyncStorage. There is no Anthropic key or AI code in `mobile/`, and no `.env` is committed. The server key comes from `ANTHROPIC_API_KEY` through `config/services.php`, and `.env.example` leaves it empty.
- **Mass assignment:** `#[Fillable]` is set on all three models. Every write builds its array on the server, and no `$request->all()` is used. `net_price` is generated and not fillable.
- **N+1:** list and detail go through `forListing()` (sub-selects) and `forDetail()` (`lines.catalogProduct`). `ApplyExtraction` makes one query for links and one for prices (asserted). `ConfirmReceipt` reads the lines once.
- **DB constraints:** the named CHECKs, unique keys, FKs (`cascadeOnDelete`, `nullOnDelete` on line products) and the deferrable position key all match plan §2. `ReceiptSchemaConstraintsTest` covers them. Account deletion removes Receipts, lines, links, files and consent (`DeleteAccountTest::test_ac39_receipts_…`). Other Users' data stays (`test_ac40_…`).
- **Input validation:** the only MVP inputs are `file` (content-sniffed and bailing) and `accepted`. Model output is untrusted and bounded by the normaliser (B2, one test per bound, plus `test_out_of_range_model_values_never_fail_the_receipt`).
- **Empty and error states:** the list has loading, error with Riprova, and empty. Upload has consent loading and error, local pre-checks, 422, 403 and server errors. Detail has loading, 404, server error, processing, failed (two messages), empty (AC-20) and 409 on delete. The file screen has an error with Riprova.
- **Scope:** nothing outside the spec. The 2026-12-15 change holds: no event class or dispatch exists. The upload limiter (20/hour, 60/day) is planned. I checked the two-limit setup: Laravel's `RateLimiter::limiter()` gives limits with the same key their own fallback keys, so both limits apply as intended.

### Findings (by severity)

**Blocking:** none.

**Should fix**
- **S1. Remembered links are applied to unrecognised lines, which crashes extraction (latent, AC-15/R13).** `app/Actions/Receipts/ApplyExtraction.php` looks up a product for every draft with a non-empty description, whatever its `kind`. An unrecognised draft keeps its squished description (`ExtractedReceiptNormalizer::unrecognised()`). This includes void lines, which usually repeat the item text (`STORNO COCA COLA` → description `COCA COLA`), and item lines with an invalid price. If that description matches a remembered link, the line is inserted with `catalog_product_id` and an estimated quantity. That violates `receipt_lines_unrecognised_check`, and the transaction fails. The job then retries 3 times, each time calling the paid API again, and ends `failed/extraction_failed`. Users cannot reach this in the MVP because nothing creates links yet. It becomes reachable as soon as P12 ships manual linking. Fix: link only `ReceiptLineKind::Item` drafts, and add a regression test (a void line and an invalid-price item whose descriptions match a link → `to_review`, both lines unlinked). Do it before or in P12.
- **S2. The Claude request has never been sent live (R14, the core of AC-8 to AC-18 in production).** The SDK-serialised body is verified through a Guzzle MockHandler, including `output_config.effort` and `output_config.format` with `anyOf`/`null` nullables. Whether the API accepts this schema and `effort` for `claude-opus-5-5` is not verified. If the API rejects the request, `ClaudeErrorClassifier` maps `invalid_request_error` to `unreadable`. Every receipt would then fail with "Non riusciamo a leggere lo scontrino. Prova con una foto più nitida.", which blames the User's photo for a server-side configuration error (the job does `report()` it). This is a release gate: run `php artisan receipts:extract-smoke <jpg>` and `<pdf>` once with a real key before any real User uploads, and record the result in plan §4b. Also consider treating an `invalid_request_error` that is not about the image as `extraction_failed`.
- **S3. The timeout budget is inconsistent (AC-21 robustness, NFR 30 s).** The SDK client has a 60 s timeout (`AppServiceProvider`) and the SDK default `maxRetries` of 2, so one `extract()` can last up to about 180 s plus backoff. The job `$timeout` is 80 s, so the worker kills the job mid-call (and the whole `queue:work` process with it), and the attempt is only recovered after `retry_after`. The plan assumed that "the SDK already retried twice" fits inside the job. Set `maxRetries: 0` (the job already retries with 15/60 s backoff) or keep `timeout × (retries + 1)` below 80 s. Related: an unexpected exception in `ApplyExtraction`, such as S1 or N8, also retries the paid call 3 times.

**Nits**
- N1. `ReceiptFileTest::test_ac49_files_are_not_on_a_public_disk` asserts `config('receipts.disk', 'local')`, but that key does not exist, so the assertion is always true. The `local` disk also has `'serve' => true`, which registers `GET|PUT storage/{path}`. Those routes require a valid signature, so files are not publicly reachable, but with no web UI, `'serve' => false` would remove that surface. No test covers the route.
- N2. `downloadReceiptFile` writes `receipt-{id}.{ext}` into `Paths.cache` and never deletes it on sign-out or account deletion. Original receipts stay on the device until the OS clears the cache.
- N3. The edit screens are not linked in the MVP but are still routable by deep link (`/receipts/{id}/edit`, `/lines/{lineId}`, `/lines/new`). Saving from them gets a 405/404 from the API. This is harmless and expected until P13.
- N4. Stale documents: the spec front matter says `updated: 2026-12-13`. Several parts of plan §0, §0a, §6 and §10 predate the 2026-12-14 scope change: the MVP Actions list includes `UpdateReceiptHeader`/`AddReceiptLine`/`UpdateReceiptLine`, the AC-48 partial includes "edit", the MVP AC list includes AC-27 to AC-29 and AC-38, the AC-1 test row includes HEIC, §10 says the Expo packages are "not approved yet", and §4b mentions guzzle `^7`. The banner at the top of §0 covers most of this. Task V says the status "stays `planned`", but it is `in-progress`.
- N5. `ReceiptUploadTest::test_ac2_a_pdf_that_cannot_be_read_is_an_unsupported_format` floods the test output with Ghostscript errors on stderr, which makes real failures harder to spot.
- N6. Plan §6 lists `DescriptionKeyTest::test_ac15_key_ignores_case_spacing_and_accent_encoding`, which was not written. `key()` delegates to `CatalogProduct::nameKey()`, which spec 001's `NameKeyTest` covers, and the AC-15 job test covers case and spacing.
- N7. Informational: in the MVP, every line without a printed notation ends up `unknown` (AC-13 and AC-15 cannot fire, because no links exist), and the owner cannot type a quantity (AC-29 is later). The spec accepts this (changelog 2026-12-14), but the first user tests will show "—" on most produce lines.
- N8. `QuantityEstimator`/`LineQuantityResolver` do not bound the estimate to `quantity < 1000000`. A tiny effective price, such as €0,0001/piece, with a large line price would violate `receipt_lines_quantity_check` and fail the job. This is unlikely with real reference prices. Mapping an out-of-range estimate to `unknown` would keep B2's promise that model output never fails a Receipt.
- N9. The extractor feature tests (`ClaudeReceiptExtractorTest`) are slow, as known. The full suite takes 235 s. I did not measure them separately.

### Verdict
**Ready.** Every MVP AC and MVP rule is covered by tests that assert the behaviour, and all six gates pass. The routes match plan §4 and the contract has not drifted. S1 is latent (unreachable until P12) and must be fixed before or with P12. S2 is a deployment gate: run the live smoke once before real Users upload. S3 should be fixed before production.

**mvp verified** (2026-12-15). The spec status stays `in-progress` because the later phase (P1–P13, PV) is pending.
