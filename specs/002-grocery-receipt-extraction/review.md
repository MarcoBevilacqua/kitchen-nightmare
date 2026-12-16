# Review: 002 Grocery receipt extraction

## Review 5 (2026-12-15), phase `mvp`

Scope: S4 after the fail-safe matcher (plan D13), a coverage review of the blind set, a regression pass over the MVP matrix, and the status of the open findings. Branch `feat/002-grocery-receipt-extraction` at `ce16ff0`, working tree clean. Since Review 4 (`2fd4674`) there is one commit. It touches only `ProductMatcher`, `MatchReason`, the three matcher fixtures, the three matcher test classes, `plan.md` and `review.md` (`git diff 2fd4674..HEAD --name-only`). Routes, controllers, Resources, migrations, config, `AppServiceProvider`, `mobile/` and dependencies are unchanged. Nothing outside `ProductMatcher` references `MatchReason::` except `ProductMatcherCalibrationTest` (`UnitMismatch`), so removing `ProcessedGood` breaks no `match`.

### Gates
| Gate | Result |
|---|---|
| `php artisan test --compact` (full suite) | 1036 passed, 1 skipped (`ImagickCapabilitiesTest` HEIC, P11 reason), 5269 assertions, 352 s, exit 0. Review 4 had 991; the new tests are mostly data-provider rows in `ProductMatcherTest` plus the 3 tests of `ProductMatcherBlindHoldoutTest`. The blind test prints `Blind coverage: 27/40 = 67.5% (links made: 27, wrong: 0)` |
| `pint --test` | pass (280 files) |
| `phpstan analyse` (level 7) | no errors |
| `route:list --path=api` | 25 routes, unchanged |
| mobile `npm test` / `lint` / `typecheck` | not re-run: `git diff 465e445..HEAD -- mobile` is empty. Review 3 results stand (48 suites, 508 tests, lint and types clean) |

### AC matrix (MVP), regression
Every row outside AC-51, AC-53, AC-70 and AC-71 is unchanged from Review 3/4 and its tests pass unchanged (AC-1 to AC-18, AC-20 to AC-22, AC-25, AC-26, AC-30 to AC-33, AC-35, AC-36, AC-42 to AC-44, AC-48 to AC-50, AC-52, AC-54, AC-56 to AC-58, AC-60 to AC-64, AC-68, AC-69, R1 to R8 (MVP parts), R11 to R16). See Review 3's table for their tests.

| AC | Test(s) | Implementation | Verdict | Note |
|---|---|---|---|---|
| AC-51 | Review 3 tests, `ProductMatcherTest::test_ac51_*` (incl. new `test_ac51_brand_word_is_not_harmless_and_blocks_the_link`), `ProductMatcherCalibrationTest` (tuning 37/37, floor 0.97; regression 22/23, floor 0.95), `ProductMatcherBlindHoldoutTest::test_ac51_blind_holdout_coverage_is_reported` (27/40, floor 0.67) | `ProductMatcher::match` | ✅ | The AC asks that a unique best match above the threshold is linked; that still holds and is proven. Coverage dropped by design (D13, accepted by the user); see the blind-miss classification |
| AC-53 | unchanged (`test_ac53_*`, calibration `UnitMismatch`) | unit check after the fail-safe checks | ✅ | A refused best candidate never reaches the unit check, and no other candidate is tried |
| AC-70 | Review 3 tests plus `test_ac70_unexplained_word_blocks_the_link` (8 rows), `…_even_against_a_single_candidate`, `test_ac70_harmless_words_do_not_block` (25 rows), `test_ac70_harmless_words_alone_never_link`, `test_ac70_first_word_of_the_product_must_match`, `test_ac70_three_letter_prefix_does_not_count`, `test_ac70_near_spelling_does_not_bridge_different_products`, `test_ac70_rejected_best_candidate_never_falls_back_to_a_qualifying_second_best`, the zero-wrong tests on all three fixtures | threshold, lead, `UnexplainedWord`, `FirstWordMissing`, unit; every refusal returns `null` at once (verified in the code) | ✅ | Threshold and lead behave as the AC asks. "Zero wrong links" holds on every fixture; out of sample one residual class remains (Levenshtein 1 inside a 4-letter word: `PEPE` → Pere, see S4). The tests assert `null`/not `Linked` but never the new reasons (N17) |
| AC-71 | unchanged, green | pure function, rounded scores, ties by id | ✅ | Deterministic |

Plan check: §12.3 (similarity, score, decision order, reasons), D13 (rules 1 to 4, `HARMLESS_WORDS` list word for word, no fallback) and D9 (0.55 / 0.1, the three coverage figures) match the code and the measured run. D9 now states the S4 result twice in one bullet (N19).

### Deferred to `later` (not marked ❌)
Unchanged from Review 4. Entirely later: AC-19, AC-23, AC-24, AC-27, AC-28, AC-29, AC-34, AC-37, AC-38, AC-39, AC-40, AC-45, AC-46, AC-47, AC-59, AC-65, AC-66, AC-67; R9, R10. The later parts of split ACs are as listed in Review 3 (HEIC in AC-1, AC-2 and R8; the edit, reopen, retry and delete parts of AC-20, AC-21, AC-25, AC-26, AC-33, AC-44, AC-48 and AC-49; R6/R11 warnings; R16 opt-out). AC-41 and AC-55 are removed.

### S4: is it closed?
**Closed except for one narrow residual class, which is cheap to fix.** All probes run against `catalog.php` (the 37-product Starter snapshot) at 0.55 / 0.1, line unit `null`.

**1. Review 3 probe (27 rows):** no links; the 6 historic wrong links stay unlinked.

**2. Review 4 batches (`descs.txt` 418 rows, `descs2.txt` 32 rows):** 61 links, every one of the Review 4 wrong links is gone: `PASTA`, `PASTA GIALLA` (`FirstWordMissing`), `FINOCCHIONA`, `FINOCCHIETTO`, `FAGIOLI`, `POMODORI PERINI`, `CIPOLLOTTO ROSSO` (`BelowThreshold`), `CIPOLLE ROSSE IN AGRODOLCE`, `CETRIOLI AGRODOLCE`, `ANANAS CANDITO`, `POMODORI CILIEGINI LATTINA`, `PESCHE PASTA BIANCA`, `CAROTE GRATTUGIATE`, `CAROTE JULIENNE`, `ANANAS FETTE`, `ANANAS DEL MONTE` (`UnexplainedWord`). No clear wrong link remains in these batches.

**3. Fresh adversarial batch (189 rows aimed at the new rules):** harmless words alone and combined with other products, every non-first word of every product name on its own (`ABATE`, `GOLDEN`, `TREVISO`, `MOSCATO`, `CORNETTI`, `ROMANO`, `FRESCO`, `ITALIA` …), consonant-ending prefixes (`PATAT`, `FAGIOL`, `CAVOL`, `FINOCCH`, `LATT`, `PEPERON`, `CIPOLL`, `LIMON`, `PESC`), and Levenshtein-1 neighbours of catalogue words (`PEPE`, `PERLE`, `MIELE`, `PESCE`, `TONNO`, `SECCHIO`, `CILIEGINE`, `PASTE`, `CAPPUCCIO`, `RICCIO`). The first-word rule refused every lone non-first word, and harmless words never linked on their own.

Clear wrong links:

| Description | Linked to | Score / second | Cause |
|---|---|---|---|
| `PEPE` | Pere Abate Fetel | 0.6833 / 0 | `pepe`/`pere` are Levenshtein 1 (a middle letter), both 4 letters; first word `pere` is "explained" by the same token |
| `PERLE` | Pere Abate Fetel | 0.6833 / 0 | `perle`/`pere`, one inserted letter in the middle. Rare as a whole line |

`MIELE` (vs `mele`) and `PESCE` (vs `pesche`) have the same defect but are saved only by a tie between two apple / two peach products (`NoLead`). With a catalogue that has one apple product, `MIELE` would link to it. `PEPE NERO`, `PEPE BIO` stay unlinked (unexplained word or below threshold), so the risk is the lone word.

Doubtful links (policy, not mechanism; consistent with the tuning set, which expects `PATATE` → Patate Comuni Lunghe):
- generic word to the only variety in the catalogue: `PERE`, `PERA` → Pere Abate Fetel; `KIWI` → Kiwi Verdi; `RADICCHIO` → Radicchio Rosso Di Treviso; `MELE ROSSE`, `MELA ROSSA` → Mele Delicious Rosse; `PEPERONI VERDI`, `PEPERONI LUNGHI` → Peperoni Lunghi Verdi; `POMODORI CILIEGINI`, `POMODORI CILIEGINO`, `POMODORI GRAPPOLO` → Ciliegini Rossi A Grappolo. The blind author's convention (`MELE (SFUSE)`, `LIMONI`, `CIPOLLE` → no link) is only applied when there are several varieties.
- a single truncated token: `PATAT` → Patate (could be `PATATINE`), `FAGIOL` → Fagiolini (could be `FAGIOLI`), `CAVOL` → Cavolfiori (could be `CAVOLO`), `FINOCCH` → Finocchi (could be `FINOCCHIONA`). Real receipts rarely cut a whole line to one 5-to-7-letter token, so the risk is low.
- `INSALATA BUSTA ROMANA` → Insalata Lattuga Romana: `busta` signals washed bagged salad (IV gamma); `CAROTE BUSTA` → Carote likewise. `SPINACI BUSTA` and `FAGIOLINI BUSTA` stay unlinked only because they fall below the threshold.

**Fix for the residual class (measured, not applied):** I ran a copy of the matcher outside the repo with near-spelling limited to the word ending (the two tokens share every letter except the last one or two positions, i.e. Levenshtein 1 with the difference at the end). Result: tuning 37/37, regression 22/23, blind 27/40, still 0 wrong on all three; on all four probe batches it removes exactly `PEPE` and `PERLE` and loses no other link (`banana/banane`, `aglio/agli`, `finocchio/finocchi`, `cavolfiore/cavolfiori`, `cetriolo/cetrioli`, `clementina/clementine`, `cipolla/cipolle`, `pera/pere` all still link). It also removes the latent `MIELE`/`PESCE` risk.

### Blind set: the 13 misses
| Description | Reason (score) | Class | Common on real receipts? |
|---|---|---|---|
| `BANANE CHIQUITA` | `UnexplainedWord` (0.625) | brand | yes, very (Chiquita, Dole, Del Monte on bananas and pineapples) |
| `ANANAS EXTRA SWEET` | `BelowThreshold` (0.50) | marketing/variety word (`sweet`) | fairly |
| `ANANAS COSTA RICA` | `BelowThreshold` (0.50) | origin not in the list | fairly (origin is often printed on produce) |
| `KIWI VERDE NZ` | `UnexplainedWord` (0.70) | origin not in the list (`nz`) | fairly |
| `LIM VERDELLI SICILIA` | `BelowThreshold` (0.375) | 3-letter abbreviation | yes |
| `POM DATTERINI` | `BelowThreshold` (0.4583) | 3-letter abbreviation (and a long name) | yes, very: `POM` is the usual cut of `POMODORI` |
| `POM SAN MARZANO` | `UnexplainedWord` (0.625) | 3-letter abbreviation | yes, very |
| `POM CILIEGINI GRAPPOLO` | `UnexplainedWord` (0.60) | 3-letter abbreviation | yes, very |
| `POM ROMA` | `BelowThreshold` (0.4583) | 3-letter abbreviation | yes, very |
| `LATTUGA ROMANA` | `FirstWordMissing` (0.9167) | first word | yes (`Insalata` is rarely printed before `LATTUGA`) |
| `LATTUGA CAPPUCCIA` | `FirstWordMissing` (0.9167) | first word | yes |
| `CAVOLFIORE BIANCO` | `BelowThreshold` (0.4375) | other: inflection `bianco`/`bianchi` is Levenshtein 2 | moderate |
| `AGLIO BIANCO SECCO` | `BelowThreshold` (0.3125) | other: `bianco`/`bianchi`, `secco`/`secchi` are Levenshtein 2 | moderate |

Totals: abbreviation 5, brand or unknown extra word 4 (1 brand, 1 marketing word, 2 origins), first word 2, other (inflection) 2. Long product names are never the only cause; `POM DATTERINI` and `POM ROMA` would also need the abbreviation to count.

What each loosening would reintroduce (same out-of-repo simulation, all fixtures and the four probe batches):
- **3-letter prefixes (cut on a consonant):** blind 27 → 32/40, no semantically wrong link in any fixture or probe. It does link `CAR` and `CAR BIO` → Carote, `CET BIO` → Cetrioli and `PAT` → Patate, where `CAR` can be carne, carciofi or carta and `PAT` can be patatine. The tuning rows rewritten to `null` by D13 (`PAT COMUNI`, `PES PERCOCHE`, `POM SAN MARZ`, `CIP BIANCHE` …) would have to go back to their real product. A narrower variant (a 3-letter prefix counts only when another, non-harmless token of the line is matched exactly or by a 4+ prefix) would avoid the single-token cases; not measured.
- **Drop the first-word rule:** blind 27 → 29/40, but reintroduces `PASTA`, `PASTA GIALLA`, `PASTE` → Pesche Pasta Gialla, `MOSCATO` → Uva Italia O Moscato, `CORNETTI` → Fagiolini, `CILIEGINE` → Pomodori Ciliegini, `TONNO` → Pomodori Tondo Rosso, `SECCHIO` → Agli, `ROMANO`, `FRESCO`, `ITALIA`, `RICCIO` and 20 more lone words. Do not do this. If `LATTUGA …` matters, add an explicit rule "a product whose first word is a category (`Insalata`) may be matched from its second word", or rename the catalogue product.
- **Levenshtein 2 at the word end (for `bianco`/`bianchi`):** blind 27 → 29/40, but reintroduces `FAGIOLI` → Fagiolini (a Review 4 wrong link) and links `CETRIOLINI` → Cetrioli (pickles), `PATATIN` → Patate. Do not do this. A targeted Italian inflection rule (`-co`/`-chi`, `-ca`/`-che`, `-go`/`-ghi`) would not have that side effect; not measured.
- **Brands and more origins:** adding origins (`costa`, `rica`, `nz`, `spagna`, `francia` …) to `HARMLESS_WORDS` is low risk. A brand list is not harmless: `ANANAS DEL MONTE` is very often canned pineapple, so `del monte` would bring back a Review 4 doubtful link.

### Cross-cutting checks
- Authorization, API contract (`types.ts` vs Resources), mobile secrets, mass assignment, DB constraints, input validation, empty/error UI states: no change since Review 3; conclusions stand.
- N+1: the matcher is pure; the commit adds no query.
- Scope: the fail-safe rules are inside R15's freedom over the algorithm and recorded in D13; no spec change needed.
- Fixture honesty: D13 removed or flipped to `null` the rows it can no longer link (`BANANE CHIQUITA`, `LATTUGA CAPPUCCIA`, `POM CILIEGINO`, `CIPOLLE ROSSE TROPEA`, `PATATE GIAL` in the tuning set; `LATTUGA ROMANA` in the regression set). So "tuning 37/37 = 100%" measures against the matcher's own reach, and a `null` now means either "must not link" or "accepted miss" (N18). The blind set, which was not edited, is the honest figure.

### Findings (by severity)
**Blocking:** none for the MVP phase. No AC is broken.

**Should fix**
- **S4 (essentially closed; one residual class).** The fail-safe rules remove every wrong link found by Reviews 3 and 4, and the fresh batch aimed at the new rules found only `PEPE` → Pere Abate Fetel and `PERLE` → Pere Abate Fetel, both from Levenshtein 1 in the middle of a 4-letter word (`MIELE`/`PESCE` are latent cases of the same thing). Restrict near-spelling to differences at the word end; measured above at zero coverage cost. Add `PEPE`, `PERLE`, `MIELE` (against a one-apple catalogue) as `null` rows. Once that is in, I would consider S4 closed for the MVP, still subject to S2's real descriptions.
- **S2 (open, release gate).** No live `receipts:extract-smoke` run is recorded in plan §4b. Its real descriptions are also the first real test of D13's coverage (the 67.5 % blind figure comes from synthetic lines).
- **S3 (open, release gate).** `AppServiceProvider` still sets only `timeout` and no `maxRetries`, with the job `$timeout` at 80 s.
- **S5 (open, before P14 and production).** `config/database.php` still sets no `timezone` on `pgsql`.

**Nits**
- N1, N2, N3, N5, N6, N10, N11, N12: open, unchanged. N4 partly closed (as in Review 3). N7 superseded, N8 closed, N9 informational (352 s).
- **N13 closed.** The guard is gone. 3-letter abbreviations now never count; that is a deliberate, accepted miss (D13), no longer a false block.
- **N14 closed.** `test_ac70_rejected_best_candidate_never_falls_back_to_a_qualifying_second_best` proves it with all preconditions asserted.
- **N15 closed.** The `PROCESSING_WORDS` docblock is gone and D12 is corrected.
- **N16 (new).** Stale names and comments: `test_normalisation_similar_spelling_counts_through_trigram_dice` and `test_normalisation_exact_token_scores_higher_than_prefix_and_trigram` (variable `$dice`) still say trigram Dice, which no longer exists; `ProductMatcherBlindHoldoutTest::BLIND_MIN_COVERAGE` says "Set to 0.0 on purpose" but is 0.67.
- **N17 (new).** No test asserts `MatchReason::UnexplainedWord` or `MatchReason::FirstWordMissing`; the tests check only `null` or "not `Linked`", so a refusal for the wrong reason (for example `BelowThreshold`) would also pass.
- **N18 (new).** The fixtures use `expected => null` both for "must not link" and for "accepted miss". Give accepted misses their real product and a separate flag (or count them apart), so the zero-wrong test does not fail when a later, correct loosening links them, and so coverage is measured against the human answer.
- **N19 (new).** Plan D9 repeats the S4 result twice in the same bullet.
- **N20 (new, coverage).** A harmless word earns 0, so it is only harmless for one-word names: `KIWI BIO` (0.50), `PERE BIO` (0.4583), `SPINACI BIO` (0.4375, the regression miss), `CAROTE BIO ITALIA` (0.50) fall below 0.55. Scoring harmless tokens out of `|D|` (ignoring them in the denominator) would fix this. It would also raise `INSALATA BUSTA ROMANA`-style lines, so check the IV-gamma doubtful cases above before doing it.

### Verdict
**Ready** for the MVP phase. Every MVP AC is covered by tests that assert the behaviour, and the four backend gates pass on `ce16ff0` (mobile unchanged). S4 is closed apart from the `PEPE`/`PERLE` near-spelling class, which has a measured fix with no coverage cost. S4's remainder, S2, S3 and S5 stay release gates before any real User's receipt is confirmed automatically.

**mvp verified** (2026-12-15, Review 5). The spec status stays `in-progress`.


## Review 4 (2026-12-15), phase `mvp`

Scope: Review 3's finding S4, then a regression pass over the MVP matrix. Branch `feat/002-grocery-receipt-extraction` at `2fd4674`, working tree clean. Since Review 3 (`465e445`) there is one commit. It changes `ProductMatcher` (`PROCESSING_WORDS`, `processingWords()`, a guard after the lead check), adds `MatchReason::ProcessedGood`, adds 18 negative rows to `descriptions.php` (now 71 rows), adds the new `holdout.php` (57 rows), adds 3 calibration tests and 1 unit test, and updates plan D9, D12 and §12.3. Routes, controllers, Resources, migrations, config, `AppServiceProvider`, `mobile/` and dependencies are unchanged (`git diff 465e445..HEAD --name-only`). Nothing else uses `MatchReason::`, so the new case cannot break a `match`.

### Gates
| Gate | Result |
|---|---|
| `php artisan test --compact` (full suite) | 991 passed, 1 skipped (`ImagickCapabilitiesTest` HEIC, P11 reason), 5103 assertions, 338 s, exit 0. Review 3 had 987, so 4 tests were added |
| `pint --test` | pass (278 files) |
| `phpstan analyse` (level 7) | no errors |
| `route:list --path=api` | 25 routes, unchanged. The 8 receipt routes still match plan §4 MVP rows |
| mobile `npm test` / `lint` / `typecheck` | not re-run: `git diff 465e445..HEAD -- mobile` is empty. Review 3 results stand (48 suites, 508 tests, lint and types clean) |

### AC matrix (MVP), regression
All Review 3 rows were re-checked against `2fd4674`. The commit touches only `ProductMatcher`, its enum, its fixtures and its tests, so every row outside AC-51, AC-70 and AC-71 is unchanged and its tests pass unchanged. Those rows are AC-1 to AC-18, AC-20 to AC-22, AC-25, AC-26, AC-30 to AC-33, AC-35, AC-36, AC-42 to AC-44, AC-48 to AC-50, AC-52 to AC-54, AC-56 to AC-58, AC-60 to AC-64, AC-68, AC-69, R1 to R8 (MVP parts), R11 to R16. See Review 3's table for their tests.

| AC | Test(s) | Implementation | Verdict | Note |
|---|---|---|---|---|
| AC-51 | Review 3 tests, plus `ProductMatcherCalibrationTest::test_ac51_holdout_coverage_stays_above_the_floor` (floor 0.95; 23/24) | `ProductMatcher::match` | ✅ | Coverage holds on both sets. The new guard wrongly blocks some 3-letter abbreviations (N13) |
| AC-53 | unchanged, still green | the unit check now runs after the guard | ✅ | A rejected best candidate never reaches the unit check, and no second candidate is tried |
| AC-70 | Review 3 tests, plus `ProductMatcherTest::test_ac70_processed_good_on_a_one_word_product_is_not_linked`, `ProductMatcherCalibrationTest::test_ac70_no_wrong_links_on_the_holdout_set`, `test_holdout_set_is_large_enough_and_disjoint_from_the_tuning_set` | threshold, then lead, then `ProcessedGood`, then unit. The guard returns `null` and never tries the second best (verified in the code) | ✅ | The behaviour the AC asks for (threshold and lead) is unchanged and proven. "Zero wrong links" still does not hold out of sample (S4, below). The new unit test asserts only `null`, not `MatchReason::ProcessedGood`, and has no case where the second best would qualify (N14) |
| AC-71 | unchanged, still green | the guard is a pure function of the tokens | ✅ | Deterministic |

### Deferred to `later` (not marked ❌)
Unchanged from Review 3. Entirely later: AC-19, AC-23, AC-24, AC-27, AC-28, AC-29, AC-34, AC-37, AC-38, AC-39, AC-40, AC-45, AC-46, AC-47, AC-59, AC-65, AC-66, AC-67; R9, R10. The later parts of split ACs are as listed in Review 3 (HEIC in AC-1, AC-2 and R8; the edit, reopen, retry and delete parts of AC-20, AC-21, AC-25, AC-26, AC-33, AC-44, AC-48 and AC-49; R6/R11 warnings; R16 opt-out). AC-41 and AC-55 are removed.

### S4: is it closed?
**Not fully.** The rows Review 3 reported are fixed, but the structural cause is still there, and a fresh batch still produces wrong links.

**1. Review 3 probe, re-run (27 descriptions, 0.55 / 0.1):** all 6 earlier wrong links are now unlinked with `ProcessedGood`: `SUCCO ANANAS`, `ANANAS SCIROPPATO`, `TORTA CAROTE`, `SUCCO CAROTE`, `CETRIOLI SOTTACETO`, `CLEMENTINE SUCCO`. The other 21 rows are unchanged and unlinked. There are no wrong links.

**2. Fresh batch (about 450 descriptions in neither fixture: processed goods, compound products, brands, bio/IGP labels, abbreviations, varieties, non-produce words).** These wrong or doubtful automatic links remain:

| Description | Linked to | Score / second | Why it is wrong |
|---|---|---|---|
| `PASTA` | Pesche Pasta Gialla | 0.8333 / 0 | A very common grocery word links to peaches. It matches a non-head token of a 3-word name exactly |
| `PASTA GIALLA` | Pesche Pasta Gialla | 0.9167 / 0.35 | Same cause |
| `FINOCCHIONA` | Finocchi Tondi | 0.6050 / 0 | A salami. Trigram Dice on a single token |
| `FINOCCHIETTO` | Finocchi Tondi | 0.5750 / 0 | Wild fennel, an herb. Same cause |
| `FAGIOLI` | Fagiolini Metis | 0.7375 / 0 | Beans (usually dried or canned), not green beans |
| `CIPOLLE ROSSE IN AGRODOLCE` | Cipolle Rosse | 0.75 / 0.375 | Preserve. `agrodolce` is not in the list |
| `CETRIOLI AGRODOLCE` | Cetrioli | 0.625 / 0 | Preserve. The holdout row `CETRIOLINI AGRODOLCE` passes only because Dice brings it to 0.5071 |
| `ANANAS CANDITO` | Ananas | 0.625 / 0.42 | Candied fruit |
| `POMODORI CILIEGINI LATTINA` | Pomodori … Ciliegini … | 0.60 / 0.33 | Canned. `lattina` is not in the list |
| `POMODORI PERINI` | Pomodori … Datterini | 0.7053 / 0.46 | Different variety (Dice perini/datterini) |
| `PESCHE PASTA BIANCA` | Pesche Pasta Gialla | 0.6667 / 0.375 | White-flesh peaches, not yellow |
| `CIPOLLOTTO ROSSO` | Cipolle Rosse | 0.6346 / 0.46 | Spring onion, not red onion |
| doubtful: `CAROTE GRATTUGIATE`, `CAROTE JULIENNE`, `CAROTE A RONDELLE`, `ANANAS FETTE`/`A FETTE`/`PEZZI`/`DEL MONTE` | Carote / Ananas | 0.625 / ≤0.42 | Cut or bagged (IV gamma) goods, or, for pineapple, usually canned |

The cause is the one Review 3 described. A one-word product name plus any unexplained word scores 0.625, and a description that contains any token of a product name exactly scores high. A blacklist of processing words cannot close an open vocabulary (`agrodolce`, `candito`, `lattina`, `grattugiate`, `trifolati`, `caramellate` …). A **whitelist** fails safe. For example, allow an unexplained description token only if it is a known benign qualifier (`bio`, `igp`, `dop`, an origin, a brand, a size), and leave the line unlinked otherwise. That costs coverage, never correctness. A second option is to require that the product name's head (first) token is matched, which would stop `PASTA` → Pesche Pasta Gialla. A third is a single-token Dice floor for one-token descriptions (`FAGIOLI`, `FINOCCHIONA`).

**3. False blocks by the guard (missed links, never wrong ones).** A receipt token of 3 or more letters matches a processing word when it is a prefix of that word. Three-letter abbreviations of catalogue head nouns therefore collide:

| Description | Collides with | Result |
|---|---|---|
| `PAT`, `PAT COMUNI`, `PAT COM LUNGHE` | `patatine` | `ProcessedGood` (score 0.95) |
| `PES PERCOCHE`, `PES PASTA GIALLA`, `PES GIALLE` | `pesto` | `ProcessedGood` (score 0.97) |
| `SPI FOGLIA` | `spiedini` | `ProcessedGood` |
| `POM SAN MAR` | `marmellata` | `ProcessedGood`. This is the only collision the plan documents |

`PAT` and `PES` are very common receipt abbreviations. Full words are not falsely blocked. `cotto`, `crema`, `estratto` and `arrosto` block only when they are in the description and missing from the product name (`CREMA DI CAROTE` and `VELLUTATA DI CAROTE` are correctly blocked). No catalogue product name contains a listed word except `sugo`, and `Pomodori Da Sugo …` keeps linking (`POMODORI SUGO ROMA` → Roma). `POM SAN MARZ` and `CIP BIANCHE` link correctly. A fix would be a minimum prefix of 4 letters, or to skip a prefix that is also a prefix of a catalogue token (N13).

**4. No fallback to the second best:** verified in the code. `ProcessedGood` returns `new MatchOutcome(null, …)` straight after the best candidate is checked, and no other candidate is examined. No test pins this down for the guard path (N14).

**5. Is the holdout independent?** **No, not for the guard.** Exactly 4 holdout rows depend on the guard (the other nulls are unlinked by threshold, lead or unit): `MARMELLATA CLEMENTINE`, `CAROTE SURGELATE`, `YOGURT ANANAS` and `CIPOLLE BIANCHE FRITTE`. That matches the 4 holdout failures the test-engineer saw before the fix was written, and `CIPOLLE BIANCHE FRITTE` was already in Review 3. The words that fix them (`marmellata`, `surgelate`, `yogurt`, `fritte`) are all in the list. So "green on the first run" is no out-of-sample evidence for the guard. Plan D12 also says the list was written "before the holdout was run", which contradicts what the coordinator reported. The holdout is still a useful regression set, but it is now tuning data. A real held-out set has to be written by someone who has not seen the matcher or its failures, after the list is frozen, and S2's real receipt descriptions are the natural source.

### Cross-cutting checks
- Authorization, API contract (`types.ts` vs Resources), mobile secrets, mass assignment, DB constraints and input validation: no change since Review 3, and Review 3's conclusions stand.
- N+1: the guard tokenises only the best candidate's name once per line, so there are no new queries (pure class).
- Scope: the guard is inside R15's "similarity score" freedom (the algorithm is chosen in the plan) and recorded as D12. No spec change is needed.
- Docblock nit: the `PROCESSING_WORDS` comment says "Agli Bianchi Secchi" keeps "secchi", but `secco`/`secchi` is not in the list. That is why `POMODORI SECCHI`, `FICHI SECCHI` and similar words are not guarded (they stay unlinked only because they score low against this catalogue). See N15.

### Findings (by severity)
**Blocking:** none for the MVP phase. No AC is broken.

**Should fix**
- **S4 (partly closed, still a release gate with S2).** The 6 reported wrong links are fixed, and the Review 3 probe is clean. A fresh out-of-sample batch still gives about 12 clear wrong links, including `PASTA` → Pesche Pasta Gialla, `FINOCCHIONA` → Finocchi Tondi, `FAGIOLI` → Fagiolini and `CETRIOLI AGRODOLCE` → Cetrioli (table above). The blacklist cannot cover the vocabulary. Prefer a fail-safe rule (a whitelist of benign unexplained tokens, a head-token requirement, a single-token Dice floor), re-measure on a holdout written independently of the matcher, and record the result in D12. With automatic confirmation and no reopening in the MVP (Q17), every one of these links is permanent.
- **S2 (open, release gate).** No live `receipts:extract-smoke` run is recorded in plan §4b.
- **S3 (open, release gate).** `AppServiceProvider` still sets only `timeout` (`receipts.claude.timeout_seconds`) and no `maxRetries`, with the job `$timeout` at 80 s.
- **S5 (open, before P14 and production).** `config/database.php` still sets no `timezone` on `pgsql`. The two `confirmed_at`/`extracted_at` write paths are unchanged.

**Nits**
- N1, N2, N3, N5 (Ghostscript stderr still printed in this run), N6, N10, N11 (float lead comparison), N12: open, unchanged. N4 partly closed as in Review 3. N7 superseded, N8 closed, N9 informational (338 s).
- **N13 (new).** The guard's 3-letter prefix rule falsely blocks `PAT…`, `PES…`, `SPI…` and `MAR`. This costs coverage only. Raise the minimum prefix to 4, or ignore a prefix that is also a prefix of a catalogue token. Add these rows to `descriptions.php`.
- **N14 (new).** No test asserts `MatchReason::ProcessedGood`, and no test has a guard-rejected best with a second candidate that would otherwise qualify (threshold and lead met). Such a test would pin down "never falls back" for the guard path, as `test_ac53_*` does for the unit path.
- **N15 (new).** The `PROCESSING_WORDS` docblock example ("Agli Bianchi Secchi keeps secchi") refers to a word that is not in the list. Plan D12's claim that the list was written before the holdout was run conflicts with the 4 pre-fix holdout failures. Correct both.

### Verdict
**Ready** for the MVP phase. Every MVP AC is still covered by tests that assert the behaviour, and the four backend gates pass on `2fd4674` (mobile unchanged). S4 is **not closed**. It is narrowed, and it stays a release gate together with S2, S3 and S5, to be cleared before any real User's receipt is confirmed automatically.

**mvp verified** (2026-12-15, Review 4). The spec status stays `in-progress`.


## Review 3 (2026-12-15), phase `mvp`

Scope: task V2. Every MVP AC of spec §10 as amended on 2026-12-15 (automatic matching and Automatic confirmation, plan §12, D7 to D11). That means the old MVP ACs, plus AC-51 to AC-54, AC-56 to AC-58, AC-60 to AC-64 and AC-68 to AC-71, R15, R16, the MVP parts of R6 and R11 (as R16 conditions), and the amended AC-8 and AC-30. AC-55 is removed. AC-27, AC-59 and AC-65 to AC-67 are later. Tasks A1 to A11, M1 to M8. Branch `feat/002-grocery-receipt-extraction` at `465e445`, working tree clean.

**Changes since Review 2 (`d90a015`):** four docs commits (`e786d72`, `3c400e4`, `187d53f`, `a796760`: Review 2, specs 000/004 amendments, the 002 amendment and plan §12) and one code commit, `465e445` (A9, A10, A11, M8). The code commit touches 33 files. New: `ProductMatcher`, `MatchCandidate`, `MatchOutcome`, `MatchReason`, `ConfirmationLineChecker`, `TotalMismatch`, `MarkReceiptConfirmed`, `ConfirmReceiptAutomatically`, the `matching` config block and the two `.env.example` keys, and the `ProductMatcher` binding. Changed: `ApplyExtraction` (item-only linking, matching, N8 guard, auto-confirm call), `ConfirmReceipt` (refactored onto the checker and `MarkReceiptConfirmed`), `Receipt` (`withComputedTotal`, `possibleDuplicatesOf`), and mobile `useReceipt` (list invalidation). There are no changes to routes, controllers, Resources, `types.ts`, migrations or dependencies (`git diff d90a015..HEAD -- routes app/Http database mobile/src/api composer.json` is empty apart from what is listed).

**Migrations of this spec:** `2026_12_13_162828_create_receipts_table`, `2026_12_13_162836_create_receipt_lines_table`, `2026_12_13_162845_create_receipt_description_links_table`, `2026_12_13_162854_add_receipt_consent_to_users_table`, all from A1. **None is new since Review 2**, as plan §12.2 says (no schema change).

### Gates
| Gate | Result |
|---|---|
| `php artisan test --compact` (full suite) | 987 passed, 1 skipped (`ImagickCapabilitiesTest` HEIC, P11 reason), 5007 assertions, 351 s, exit 0. Review 2 had 892 passed, so 95 tests were added |
| `pint --test` | pass (277 files) |
| `phpstan analyse` (level 7) | no errors |
| `route:list --path=api` | 25 routes. The 8 receipt routes are unchanged and match plan §4 MVP rows (consent GET/PUT, receipts GET/POST, show, file, lines DELETE, confirm). No new or later route |
| `npm test` (mobile) | 48 suites, 508 tests passed (Review 2: 503) |
| `npm run lint` (mobile) | clean |
| `npm run typecheck` (mobile) | clean |

### AC matrix (MVP)
Rows for ACs that this amendment did not touch were re-checked against the code in `465e445`. Their tests still pass unchanged. Every `ExtractReceiptTest`/`ApplyExtractionTest` case that asserts `to_review` now includes a reason for review (an unclear line), so it still tests what it tested before.

| AC | Test(s) | Implementation | Verdict | Note |
|---|---|---|---|---|
| AC-1 (no HEIC) | `ReceiptUploadTest::test_ac1_*`; `receipt-upload.test.tsx › AC-1`; `receipt-detail.test.tsx › AC-1`; `hooks.test.tsx` polling | `StoreReceiptRequest`, `UploadReceipt`, `ReceiptController@store`; `new.tsx`, `useReceipt` | ✅ | unchanged |
| AC-2 (HEIC rejected) | `ReceiptUploadTest::test_ac2_*` (3); `limits.test.ts`; `receipt-upload.test.tsx › AC-2` | content-sniffed mimetypes + stored-set check | ✅ | unchanged |
| AC-3 | `ReceiptUploadTest::test_ac3_*`; mobile AC-3 | `max:5120`; `receipts_file_size_check` | ✅ | unchanged |
| AC-4 | `ReceiptUploadTest::test_ac4_*`; `PdfPageCounterTest`; mobile AC-4 | `SinglePagePdf` | ✅ | unchanged |
| AC-5 | `ReceiptUploadTest::test_ac5_*`; mobile AC-5 | `bail|required|file` | ✅ | unchanged |
| AC-6 | `ReceiptAccessTest::test_ac6_*`; `RouteContractTest`; `navigation.test.tsx › AC-6 (spec 002)` | `auth:sanctum, verified` group | ✅ | unchanged |
| AC-7 | `ReceiptAccessTest::test_ac7_*` (2) | `verified` | ✅ | unchanged |
| AC-8 (amended) | `ExtractReceiptTest::test_ac8_success_sets_to_review_with_one_line_per_item` (now with an unclear line as the reason for review), `test_ac58_*`; `ReceiptShowTest::test_ac8_*`; `receipt-detail.test.tsx › AC-8 and AC-9`, `› AC-58 …` | `ApplyExtraction` → `to_review`, then `ConfirmReceiptAutomatically` | ✅ | `to_review` only when R16 fails |
| AC-9 | `ExtractReceiptTest::test_ac9_*` (unclear line added); normaliser `test_ac9_*` (4) | normaliser header rules | ✅ | |
| AC-10 | normaliser `test_ac10_*` (3); `format.test.ts › AC-10` | `::pack` | ✅ | unchanged |
| AC-11 | normaliser `test_ac11_*` (2) | `::multi` | ✅ | unchanged |
| AC-12 | normaliser `test_ac12_*` | `::weighed` | ✅ | unchanged |
| AC-13 | `QuantityEstimatorTest`; `LineQuantityResolverTest`; `ExtractReceiptTest::test_ac13_*` (2) | `QuantityEstimator`, `LineQuantityResolver`, `ApplyExtraction` | ✅ | Now reachable through AC-51/AC-54 (N7 superseded) |
| AC-14 | `ExtractReceiptTest::test_ac14_*`, `test_ac53_products_not_visible_are_never_candidates` (second half) | resolver → `unknown` | ✅ | |
| AC-15 | `ExtractReceiptTest::test_ac15_*`, `test_r13_*`; `ApplyExtractionTest::test_ac15_ac13_*` | `ApplyExtraction::rememberedLinks` (item drafts only) | ✅ | S1 closed (see AC-69). Still unreachable for real Users until P12 creates links |
| AC-16 | normaliser `test_ac16_*` (6); schema and listing net-price tests | normaliser; generated `net_price` | ✅ | unchanged |
| AC-17 | normaliser `test_ac17_*` (2) | normaliser | ✅ | unchanged |
| AC-18 | normaliser `test_ac18_*` (3); `ReceiptShowTest::test_ac18_*`; `receipt-detail.test.tsx › AC-18` | normaliser; `withComputedTotal` (items only) | ✅ | |
| AC-20 (status, message) | `ExtractReceiptTest::test_ac20_*`, `test_ac62_*`; `receipt-detail.test.tsx › AC-20` | `ApplyExtraction`; AC-62 guard | ✅ | |
| AC-21 (failed, message) | `ExtractReceiptTest::test_ac21_*` (4); `FailExtractionTest`; Claude classifier/mapper/extractor `test_ac21_*`; `receipt-detail.test.tsx › AC-21` (2) | `ExtractReceipt`, `FailExtraction`, `ClaudeErrorClassifier` | ✅ | S3 still open |
| AC-22 | normaliser `test_ac22_*`; `ExtractReceiptTest::test_ac69_*` (void line never linked) | normaliser `void_or_return` | ✅ | |
| AC-25 (delete a line) | `ReceiptLineTest::test_ac25_*` (2); `receipt-detail.test.tsx › AC-25` (3), `› 409 on delete` | `DeleteReceiptLine` | ✅ | unchanged |
| AC-26 (discard) | `ReceiptLineTest::test_ac26_*`; `receipt-detail.test.tsx › AC-26` | same | ✅ | unchanged |
| AC-30 (amended) | `ReceiptConfirmTest` (unchanged, green: `test_ac30_*` (3), twice → 409, processing/failed → 409); `MarkReceiptConfirmedTest::test_ac60_*` (3); `receipt-detail.test.tsx › AC-30` | `ConfirmReceipt` → `ConfirmationLineChecker` + `MarkReceiptConfirmed` | ✅ | Refactor without behaviour change, except the `confirmed_at` precision (N12) |
| AC-31 | `ReceiptConfirmTest::test_ac31_*`; `ConfirmReceiptAutomaticallyTest::test_ac58_*` (unrecognised, void); `receipt-detail.test.tsx › AC-31` | `ConfirmationLineChecker` | ✅ | The same rules apply to both paths |
| AC-32 | `ReceiptConfirmTest::test_ac32_*`; `ConfirmReceiptAutomaticallyTest::test_ac58_*` (empty description, null price, zero quantity); `confirmErrors.test.ts`; `receipt-detail.test.tsx › AC-32` | `ConfirmationLineChecker` (moved unchanged) | ✅ | |
| AC-33 (deletions kept) | `ReceiptLineTest::test_ac33_*` | each delete persists | ✅ | unchanged |
| AC-35 | `ReceiptShowTest::test_ac35_*`; `QuantityText.test.tsx` (2); `format.test.ts`; `receipt-detail.test.tsx › AC-35` | `ReceiptLineResource`; `QuantityText` | ✅ | unchanged |
| AC-36 | `ReceiptConfirmTest::test_ac36_*`; format, list and detail AC-36 | nullable date | ✅ | Automatic confirmation without a date is covered by `test_ac63_*` "this receipt has no date" → confirmed |
| AC-42 | `ReceiptListTest::test_ac42_*` (2); `ReceiptListingTest::test_ac42_*` (3); `receipts-list.test.tsx › AC-42` | `scopeForListing` → `withComputedTotal` | ✅ | The scope extraction is covered by the listing tests |
| AC-43 | `ReceiptListTest::test_ac43_*`; `receipts-list.test.tsx › AC-43` | `receipts/index.tsx` | ✅ | unchanged |
| AC-44 (lines, labels, file) | `ReceiptShowTest::test_ac44_*`; `ReceiptFileTest::test_ac44_*` (2); `receipt-file.test.tsx › AC-44` (2); `download.test.ts`; `receipt-detail.test.tsx › AC-57 …` (Vedi file originale) | `ReceiptFileController`; `file.tsx` | ✅ | |
| AC-48 (view, delete line, confirm, file) | `ReceiptAccessTest::test_ac48_*`; `ReceiptLineTest::test_ac48_*` (3); `ReceiptConfirmTest::test_ac48_*` | `ReceiptPolicy` `denyAsNotFound`; `authorize()` before every Action | ✅ | Controllers and policy unchanged |
| AC-49 (owner only) | `ReceiptFileTest::test_ac49_*` (2) | `downloadFile` policy; private disk | ✅ | N1 still open |
| AC-50 | `ReceiptConsentTest::test_ac50_*` (6); `ClaudeRequestBuilderTest::test_r14_*`, `test_ac50_*`; `ClaudeReceiptExtractorTest::test_r14_*`; `receipt-upload.test.tsx › AC-50` (2) | consent check; `ConsentNotice` | ✅ | The request builder has no catalogue input (R15.4) |
| AC-51 | `ProductMatcherTest::test_ac51_*` (5: unique best match, abbreviation, closer name preferred, brand word, empty candidate list); `ProductMatcherCalibrationTest::test_ac51_coverage_*` (floor 0.96); `ExtractReceiptTest::test_ac51_item_line_is_linked_by_text_matching`; `ApplyExtractionTest::test_ac51_automatic_links_use_one_query_for_links_candidates_and_prices` | `ProductMatcher::match`; `ApplyExtraction::candidatesFor` (one `visibleTo` query per job) | ✅ | Out-of-sample false positives exist (S4) |
| AC-52 | `ExtractReceiptTest::test_ac52_remembered_link_wins_over_text_matching`, `test_ac52_remembered_link_to_an_unavailable_product_falls_back_to_matching` | `$linked[...] ?? $automatic[...]`; links filtered by `visibleTo` | ✅ | Links are seeded directly, because nothing creates them in the MVP |
| AC-53 | `ProductMatcherTest::test_ac53_*` (6: incompatible unit, compatible unit, no unit, no fallback on a unit mismatch, non-candidate never linked, best visible candidate); `ExtractReceiptTest::test_ac53_products_not_visible_are_never_candidates`, `test_ac53_unit_incompatible_best_match_stays_unlinked`; calibration `test_ac53_*` | `UnitMismatch` after threshold and lead; candidates = `visibleTo($user)` (D8) | ✅ | D8 verified: a non-visible product with the exact name is never scored |
| AC-54 | `ExtractReceiptTest::test_ac54_automatically_linked_line_without_quantity_is_estimated` (Override as the effective price, kg and piece); `test_ac51_*` (Province price); `ApplyExtractionTest::test_n8_out_of_range_estimate_becomes_unknown` | one `withPricesFor` query; `LineQuantityResolver`; N8 guard | ✅ | |
| AC-56 | `ExtractReceiptTest::test_ac56_automatic_links_are_not_remembered` (`receipt_description_links` count 0) | `ApplyExtraction` never writes links (verified: no `ReceiptDescriptionLink` write anywhere in `app/`) | ✅ | |
| AC-57 | `ExtractReceiptTest::test_ac57_receipt_meeting_r16_is_confirmed_automatically` (whole row, `confirmed_at` equals `extracted_at`, listed as `confirmed`); `ConfirmReceiptAutomaticallyTest::test_ac57_*`; `hooks.test.tsx › AC-57 polling stops on confirmed and refreshes the list`; `receipt-detail.test.tsx › AC-57 …` | `ConfirmReceiptAutomatically` → `MarkReceiptConfirmed`; `useReceipt` `queryFn` invalidates `['receipts']` (exact) | ✅ | |
| AC-58 | `ExtractReceiptTest::test_ac58_receipt_failing_r16_goes_to_review` (unrecognised, void, empty description, mismatch, no items), `test_ac58_possible_duplicate_goes_to_review`; `ConfirmReceiptAutomaticallyTest::test_ac58_*` (5, including null price and zero quantity, which extraction cannot produce); `hooks.test.tsx › AC-58 …`; `receipt-detail.test.tsx › AC-58 …` | R16 conditions 1 to 5 in order | ✅ | |
| AC-60 | `ExtractReceiptTest::test_ac60_automatically_confirmed_receipt_is_read_only_and_listed` (delete a line and confirm → 409, listed, shown); `MarkReceiptConfirmedTest::test_ac60_manual_and_automatic_confirmation_write_the_same_row`, `test_ac60_writes_status_and_confirmed_at_in_one_update`, `test_ac60_a_receipt_not_in_to_review_is_refused_*` | `MarkReceiptConfirmed` is the only writer of `to_review → confirmed` (verified by grep) | ✅ | "Count it once" for specs 003 and 004 is structural (the single writer); those consumers do not exist yet |
| AC-61 | `ExtractReceiptTest::test_ac61_extraction_finishing_twice_confirms_once` (`ApplyExtraction` again, then the job again: 0 provider calls, timestamps and line ids unchanged) | `lockForUpdate` + "still `processing`?" guard; confirm in the same transaction | ✅ | |
| AC-62 | `ExtractReceiptTest::test_ac62_*` (zero lines, only unrecognised, only non-item); `ConfirmReceiptAutomaticallyTest::test_ac62_*` | `contains(kind === Item)` check | ✅ | |
| AC-63 | `ExtractReceiptTest::test_ac63_possible_duplicate_is_not_confirmed_automatically` (10 cases: other `to_review` with the store in another case, `confirmed`, `failed`, different date, store or total, any of the three empty, another User), `test_ac63_duplicate_check_runs_under_the_per_user_lock` (query log order and user binding) | `Receipt::scopePossibleDuplicatesOf`; `pg_advisory_xact_lock(hashtextextended(…))` first | ✅ | The lock is proven by ordering, not by a two-connection race. The analysis below finds the design sound |
| AC-64 | `ExtractReceiptTest::test_ac64_*` (±0.02 → review, ±0.01 → confirmed, null total, discount net); `TotalMismatchTest::test_ac64_*` | `TotalMismatch::exceeds` (BcMath); `withComputedTotal` | ✅ | |
| AC-68 | `ExtractReceiptTest::test_ac68_receipt_already_to_review_is_never_confirmed_automatically` (job and `ApplyExtraction`: row byte-identical, provider not called) | auto-confirm only inside `ApplyExtraction` after the `processing` guard; no backfill or command | ✅ | |
| AC-69 | `ExtractReceiptTest::test_ac69_unrecognised_and_void_lines_are_never_linked` (S1 regression: void `STORNO COCA COLA`, an invalid-price item and an unclear line, matching both a Remembered link and a catalogue name → `to_review`, all unlinked, `unknown`, provider called once) | `ApplyExtraction::isLinkable()` (kind Item, not void, non-empty description), used for keys, candidates and the final link | ✅ | **S1 closed** |
| AC-70 | `ProductMatcherTest::test_ac70_*` (8: below threshold, inclusive and configurable threshold, insufficient lead, tie, no fallback, configurable lead, no tokens, unrelated); `ProductMatcherCalibrationTest::test_ac70_no_wrong_links_on_the_fixture_set`; `test_container_builds_the_matcher_from_config` | threshold, then lead, in `ProductMatcher::match`; config `receipts.matching` (0.55 / 0.1) | ✅ | The behaviour is proven. The "zero wrong links" claim is in-sample only (S4). The lead boundary is a float comparison (N11) |
| AC-71 | `ProductMatcherTest::test_ac71_*` (3: repeated calls and fresh instances, shuffled candidate order, 4-decimal rounding) | pure class; rounded scores; ties broken by id | ✅ | |

**Rules (MVP)**
| Rule | Verdict | Note |
|---|---|---|
| R1 to R5, R7, R8, R12, R14 | ✅ | As in Review 1. R1 now has the N8 guard (out-of-range estimate → `unknown`, tested). R14/R15.4: the builder has no catalogue input, and nothing besides the file is sent |
| R6 (computed total; mismatch as R16 condition 4) | ✅ | `withComputedTotal` is shared by the listing and auto-confirmation. `TotalMismatch` uses > 0.01 |
| R11 (possible duplicate as R16 condition 5) | ✅ | `possibleDuplicatesOf`: all three present, not `failed`, same User, other id, store ignoring case (D10) |
| R13 | ✅ | Remembered links only on item drafts, filtered by `visibleTo` (S1 closed) |
| R15 | ✅ | Steps 1 to 5 verified in the code: Remembered link first, visible candidates only, threshold → lead → unit, deterministic, backend only, never remembered. Config values need a deploy (env + `config:cache`) |
| R16 | ✅ | Conditions 1 to 5 in `ConfirmReceiptAutomatically`. Unlinked `unknown` items pass (`test_r16_unlinked_items_do_not_block_automatic_confirmation`, `ConfirmReceiptAutomaticallyTest::test_r16_*`). At most once (AC-61). Not for Receipts already in `to_review` (AC-68) |

**NFRs:** Data integrity: at most once and never on a possible duplicate (✅, see the analysis below). Automatic links never on Unrecognised lines (✅, AC-69). Security: no catalogue data leaves the backend (✅). The accepted risk (Q17) is real and larger than the in-sample calibration suggests (S4). Performance: matching is one candidate query per job, plus O(lines × products × tokens) work in PHP over 37 products, which is negligible.

### Deferred to `later` (not marked ❌)
- Entirely later: AC-19, AC-23, AC-24, AC-27, AC-28, AC-29, AC-34, AC-37, AC-38, AC-39, AC-40, AC-45, AC-46, AC-47, AC-59, AC-65, AC-66, AC-67; R9, R10.
- Later parts of split ACs: HEIC in AC-1, AC-2 and R8 (P11); AC-20 add by hand and delete; AC-21 retry and delete; AC-25 edits and add a line; AC-26 convert; AC-33 all edits; AC-44 "Reopen" and "no longer available"; AC-48 edit, reopen, retry and delete; AC-49 not served after deletion; R6 mismatch warning (AC-19); R11 duplicate warning (AC-23); R16 opt-out (AC-67).
- AC-37 (price part), AC-39 and AC-40 wait for spec 001 phase 2. The accuracy NFR and the 30 s p95 belong to P6. AC-41 and AC-55 are removed.
- Later code the plan allows in the MVP is unchanged: the edit screens behind `REVIEW_EDITS_ENABLED = false`, the resolver branches, and the HEIC states. `TotalMismatch` and `possibleDuplicatesOf` are built now and reused by P4, as planned.

### Concurrency of Automatic confirmation and the per-User advisory lock
- **Order in one transaction:** `lockForUpdate` on the Receipt, then the `processing` guard, line inserts, the header + `to_review` UPDATE, then `pg_advisory_xact_lock(hashtextextended('receipts.auto-confirm.'||user_id, 0))`, then the line and total checks, the duplicate query, and `MarkReceiptConfirmed`. Commit releases both locks.
- **Two uploads of the same receipt in parallel (same User):** T1 and T2 each hold their own row lock. The second one to reach the advisory lock waits. Under READ COMMITTED, its duplicate query (a new statement snapshot taken after the lock is granted) sees T1's committed header. The result is a duplicate, so it goes to `to_review`. The race is closed. If T1 rolls back, T2 sees no duplicate and may confirm, which is correct.
- **Deadlocks:** none found. The lock holder never waits on another transaction's row lock (the duplicate SELECT takes no row locks, and `MarkReceiptConfirmed` updates its own already-locked row). Account deletion waits on the row lock, not on the advisory lock. A hash collision between two users only serialises them.
- **At most once:** a re-delivered job finds the Receipt no longer `processing` and exits before calling the provider (tested).
- **Limitation of the test:** `test_ac63_duplicate_check_runs_under_the_per_user_lock` proves the ordering and the per-User binding through the query log. It does not run a real two-connection race. This is acceptable for the MVP.

### The implementer's two divergences
1. **`MarkReceiptConfirmed` writes `confirmed_at` through the query builder, with microseconds** (`$at->format('Y-m-d H:i:s.uP')`), because the model's date format would drop them. Effects:
   - **Automatic confirmations:** `$at` is `now()->startOfSecond()`, so `confirmed_at = extracted_at` exactly (`extracted_at` goes through the model at second precision). `test_ac57_*` and `test_ac60_*` assert the equality.
   - **Manual confirmations now store microseconds.** Before `465e445`, `ConfirmReceipt` used `forceFill()->save()`, which stored whole seconds. `confirmed_at` is now the only receipt timestamp that has a fractional part (`created_at` and `extracted_at` are whole seconds). The P14 backfill (`confirmed_at = extracted_at`) is not at risk from this, because a manual confirmation is always seconds after extraction, and old rows are whole seconds anyway. But `MarkReceiptConfirmedTest::test_ac60_manual_and_automatic_confirmation_write_the_same_row` freezes time at `10:30:00.000000`, which hides the difference (N12).
   - **New finding (S5):** the two write paths now differ in time-zone handling. The query builder writes an explicit `+00:00` offset. The model writes a naive `Y-m-d H:i:s`, which PostgreSQL interprets in the session `TimeZone`. `config/database.php` sets no `timezone` for `pgsql`. Today both the app and the server use UTC, so the values are equal. On a server whose default zone is not UTC, every automatic Receipt would get `confirmed_at ≠ extracted_at` (off by the offset), so the P14 backfill would silently classify them as `owner`. No test can catch this, because the test DB uses UTC.
2. **`ApplyExtraction` uses `now()->startOfSecond()`** for `$now`. This is needed so that the model-written `extracted_at` and the builder-written `confirmed_at` hold the same instant. It is correct, but it couples the P14 backfill to two different write paths. A shared write path (both through the model, or both through the builder) would remove the coupling. I accept it for the MVP, with S5.

### Calibration and overfitting
- The fixture (`tests/Fixtures/Receipts/matching/`: 37 products, 53 descriptions) was written by the implementer and used both to choose the threshold and to measure it. Two expected rows (`AGLIO`, `PATATE GIAL`) were added during tuning. There is no held-out set. "0 wrong links / 32 of 33" is an in-sample number. The catalogue snapshot covers fresh produce only (the dev DB also has 37 products), and every expected-`null` row outside produce (dairy, coffee, oil) is trivially unlinked, because no such product exists.
- **Out-of-sample probe (this review, default config 0.55 / 0.1, same catalogue):** `SUCCO ANANAS` → Ananas, `ANANAS SCIROPPATO` → Ananas, `TORTA CAROTE` → Carote, `SUCCO CAROTE` → Carote, `CETRIOLI SOTTACETO` → Cetrioli, `CLEMENTINE SUCCO` → Clementine, all at 0.6250. These are wrong links. The cause is structural: any single-word product name plus one unexplained word scores 0.75 × ½ + 0.25 × 1 = 0.625. That is above the threshold, and with no competing product the lead is large. The fixture's positive rows `BANANE CHIQUITA` and `CAROTE BIO` have exactly this shape, so they pulled the threshold below 0.625. Other probes stayed correctly unlinked: `ACETO DI MELE`, `SUCCO PESCHE`, `PASSATA POMODORO`, `PATATINE`, `GELATO LIMONE` and `SPINACI SURGELATI`.
- With Automatic confirmation and no reopening in the MVP (Q17), such a Receipt is confirmed with a wrong link and a wrong estimated quantity (for example juice "estimated" in kg of pineapple). This will feed spec 003 and spec 004 and cannot be corrected. See S4.

### Cross-cutting checks
- **Authorization:** no controller, policy or route changed. Every receipt action still calls `authorize()` before its Action, and non-owners get 404. Matching candidates and Remembered links are scoped to the User (`visibleTo($user)`, `user_id`).
- **API contract:** no Resource or `types.ts` change. The `confirmed` status and `catalog_product` already existed. No drift.
- **Mobile secrets:** unchanged. The token is in expo-secure-store, there is no AI key in `mobile/`, and screens do not call `fetch`. The new code is only the `queryFn` wrapper in `useReceipt`.
- **Mass assignment:** `ReceiptLine::create` with server-built arrays. `forceFill` only on server values. Nothing comes from the request.
- **N+1:** `ApplyExtraction` makes one query each for links, candidates and prices (asserted). `ConfirmReceiptAutomatically` reads the lines once, plus one computed-total and one duplicate query.
- **DB constraints and indexes:** no schema change. The duplicate lookup filters on `receipts_user_id_index` (plan §12.2). `whereDate` on a `date` column adds a needless `::date` cast. That is harmless at this volume.
- **Input validation:** there is no new input. Matching runs on normalised model output, and the N8 guard keeps estimates inside the column range.
- **Empty and error states:** unchanged. A processing → confirmed transition shows the existing confirmed view (tested).
- **Scope:** nothing outside the spec. No labels, reasons, opt-out, re-match command or `link_source`/`confirmation_source` columns were added, as plan §12.1 requires.

### Findings (by severity)
**Blocking:** none.

**Should fix**
- **S1 (closed).** Remembered links on unrecognised lines. Fixed by `ApplyExtraction::isLinkable()` and proven by `test_ac69_unrecognised_and_void_lines_are_never_linked`.
- **S2 (release gate, still open).** No live `receipts:extract-smoke` run (JPG and PDF) is recorded in plan §4b. This must happen before any real User uploads. Add the real descriptions to the calibration fixture.
- **S3 (release gate, still open).** `AppServiceProvider` builds the Anthropic client with `timeout` 60 s and the SDK's default retries (no `maxRetries`), while the job `$timeout` is 80 s. This must be fixed before production.
- **S4 (new, release gate with S2). The calibration is in-sample, and simple out-of-sample descriptions are linked wrongly.** See "Calibration and overfitting". Before real Users: add negative rows for processed goods named after produce (juice, cake, pickles, canned or frozen goods) and a held-out set that is not used for tuning, then re-tune. One option is a threshold above 0.625, which costs `BANANE CHIQUITA` and `CAROTE BIO` (plan: 0.65 → 29/33). Another is a small "processed" stop-list that blocks the link (`succo`, `torta`, `sciroppato`, `sottaceto`, `surgelati`, …). Whatever is chosen, `MIN_COVERAGE` must not keep a threshold that only works in-sample. This does not break an AC (AC-70 behaviour is as specified), but the accepted risk of Q17 was weighed against a "zero wrong links" claim that does not hold out of sample.
- **S5 (new, low; before P14 and before production).** The P14 backfill rule `confirmed_at = extracted_at` depends on the PostgreSQL session time zone being the app's (UTC), because `extracted_at` is written naive through the model and `confirmed_at` is written with an offset through the builder. Set `'timezone' => 'UTC'` on the `pgsql` connection (or write both columns through the same path), and keep the equality assertion.

**Nits**
- N1 open (`config('receipts.disk', 'local')` tautology; `local` disk `'serve' => true`).
- N2 open (downloaded receipt files stay in `Paths.cache`).
- N3 open (edit screens reachable by deep link until P13).
- N4 partly closed: the spec front matter now says `updated: 2026-12-15`. The stale plan parts of §0, §0a, §6 and §10 and task V's "stays `planned`" are unchanged.
- N5 open (Ghostscript stderr noise in the suite output, still visible in this run).
- N6 open (`DescriptionKeyTest` not written).
- N7 superseded: automatic matching now links and estimates lines in the MVP.
- N8 closed: out-of-range estimate → `unknown`, tested by `ApplyExtractionTest::test_n8_out_of_range_estimate_becomes_unknown`.
- N9 informational: the suite now takes 351 s.
- N10 open (`GET /receipts` has no pagination).
- N11 (new). `ProductMatcher` compares `$bestScore - $secondScore < $minLead` in floating point on 4-decimal scores, so a lead of exactly `min_lead` can fall either way (for example 0.7 − 0.6 < 0.1 in IEEE 754). The result is deterministic, so AC-71 holds. Compare on integers (×10 000) or round the difference. There is no test at the exact lead boundary.
- N12 (new). Manual `confirmed_at` now has microseconds while every other receipt timestamp is whole seconds (divergence 1). `test_ac60_manual_and_automatic_confirmation_write_the_same_row` freezes time with zero microseconds, so it cannot see this. Either write the manual path at second precision too, or document the difference for P14.

### Verdict
**Ready.** Every MVP AC, old and new, is covered by tests that assert the behaviour, and all seven gates pass on `465e445`. S1 is closed. S2 and S3 remain release gates, not MVP blockers. The new S4 (calibration overfitting) is a release gate to clear together with S2, before any real User's receipt is confirmed automatically. S5 must be fixed before P14 and production.

**mvp verified** (2026-12-15, Review 3). The spec status stays `in-progress` (later phase pending).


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
