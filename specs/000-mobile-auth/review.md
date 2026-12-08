# Review: spec 000, Mobile app authentication

## Resolution of Review 2 (2026-12-08): **ready**, status `done`

R2-B1 is fixed in `2b05dfb`, with test-only changes the user approved:
- RNTL `asyncUtilTimeout` raised to 5 s, in a `setupFilesAfterEnv` file
- Jest `testTimeout` raised to 20 s
- `maxWorkers` set to 50%
- the Login and Verify email countdown tests switched to fake timers
- R2-N4 and R2-N5 fixed

Cold-cache evidence: with all 13 workers, `npx jest --no-cache` failed 16 to 30 tests. The cause was the first screen render timing out while every worker compiled the app at once. With `--maxWorkers=50%` it passed twice in a row, 301/301 both times. A warm `npm test` with the final config also passed 301/301, with lint and typecheck clean. Backend: 273 tests passed, and Pint and PHPStan are clean at `d60b516`.

Deferred by the user, not blocking:
- S3: rate limit on `current_password` endpoints
- Review 1 nits N1, N2, N4–N8 and N10
- R2-N1, R2-N2, R2-N3 and R2-N6


## Review 2 (2026-12-08, T34)

Reviewer: independent re-verification on 2026-12-08, branch `feat/000-mobile-auth` at `d60b516`. It covers the spec update `0d86b15` and the fixes T29–T33 (`0715af2`, `4b3d8d8`, `d60b516`). No code was changed.

### Verdict: **changes required** (one item, test infrastructure only)

Every AC is now ✅ and named by at least one test. B1, B2, S1, S2 and S4 from Review 1 are fixed and tested on both sides. Backend tests, Pint, PHPStan, mobile lint and mobile typecheck are green.

The one thing that blocks `done` is the **mobile test suite, which is not deterministic** (R2-B1 below). The second of the two required `npm test` runs passed, but the first failed 2 tests. Every run with a cold Jest cache fails about 30 tests, and it did so before these fixes as well. The fix is small and does not touch production code. If the user accepts that risk instead, every AC is met and the spec could be marked `done` as it is. Until then `status` stays `in-progress`, and T28 and T34 stay unticked.

### Command results

| Gate | Command | Result |
|---|---|---|
| Backend tests | `php artisan test --compact` (container) | **273 passed** (1470 assertions), exit 0. It took 315 s because the mobile runs were using the host at the same time |
| Pint | `vendor/bin/pint --test` | **PASS**, 108 files |
| PHPStan (level 7) | `vendor/bin/phpstan analyse --no-progress` | **No errors** |
| Mobile tests, required runs | `npm test` ×2 | Run 1: **2 failed** / 301 (`register.test.tsx` › `AC-1 a valid form registers…` and `AC-1 the email is trimmed…`, both `waitFor` timeouts, while the backend suite ran in Docker). Run 2: **301 passed** |
| Mobile tests, extra warm runs | `npx jest` ×3 | 301 passed each time (13–15 s) |
| Mobile tests, cold cache | `npx jest --no-cache` ×3 | **30, 31 and 32 failed** / 301. Every failure is a 1 s `waitFor` or a 5 s test timeout on the first renders of a `renderRouter` suite (verify-email, login, register, …) |
| Mobile tests, cold cache, before the fixes | `npx jest --no-cache` at `207817b`, in a throw-away worktree | **30 failed** / 278: the problem already existed and was not caused by T32/T33 |
| Mobile lint | `npm run lint` | clean, exit 0 |
| Mobile types | `npm run typecheck` | clean, exit 0 |

### AC matrix: changes since Review 1

All 46 ACs are named by at least one backend or mobile test. No AC is left unnamed. The ACs that are not listed below are unchanged from Review 1 (✅).

| AC / rule | Test(s) | Implementation | Verdict | Note |
|---|---|---|---|---|
| AC-7, R7 (sign-in timing) | `LoginTest::test_r7_unknown_email_does_not_compute_a_new_hash` (Hash mock: `make` never, `check` twice) | `SignIn::dummyHash()` → `Cache::rememberForever` keyed by driver and cost | ✅ (was ✅ with S1) | S1 fixed. An unknown email now costs one `Hash::check`, the same as a known one |
| AC-12 + UX "retry at start-up" | `SessionProvider.test.tsx › AC-12 a server error (5xx) on /me gives status "error"…`, `› AC-12 a network failure stays offline-unknown…`; `navigation.test.tsx › AC-12 a start-up server error offers a retry` | `SessionProvider.deriveStatus` → `'error'`, `retry()`; `_layout.tsx` retry screen; `useMe` `retry: false` | ✅ | New. A 401 or a network error still leads to `offline-unknown` and the token is kept |
| AC-25, R2 | backend unchanged (`ChangeEmailTest::test_ac25_second_correction_within_60_seconds_returns_429_and_keeps_the_first`); `change-email.test.tsx › AC-25 (R2)…` ×4, with fake timers: the wait is shown and announced, submit is disabled, it counts down, and the user can submit again | `change-email.tsx` `onError` 429 → `useCountdown` | ⚠️ → ✅ | B2 fixed. Spec R2 now says "per User" |
| AC-28, R7 (reset) | `PasswordResetTest::assertCodeRejected` used by every `test_ac28_*`, `test_unknown_email_gets_the_same_response…`, `test_r7_unknown_email_and_wrong_code_get_identical_response`, `test_ac28_wrong_code_is_rejected_without_attempts_left_but_still_counted` (counter 1…5, then the correct code is refused); `reset-password.test.tsx › AC-28 …` ×4 + `useResetPassword › AC-28…` | `ResetPassword` always throws `Rejected`; `InvalidAuthCodeException` omits `attempts_left` for `Rejected`; `codeErrorMessage` `'rejected'` → `strings.resetPassword.codeRejected` | ✅ (S2 fixed) | The body keys are exactly `message, errors, code_status`, and they are identical for an unknown email and a wrong code |
| AC-34 | `ChangeEmailTest::test_ac34_dead_code_keeps_the_pending_email_and_resend_goes_to_the_new_address` (expired, exhausted), `…_code_sent_on_demand_after_expiry_confirms_the_change…`, `…_resend_with_a_dead_pending_code_still_respects_the_60_second_cooldown`, `…_consumed_change_is_not_pending_and_resend_is_409`; `confirm-email.test.tsx › AC-34 resend after the code expired keeps the pending address` ×2 | `AuthCode::scopePendingChange`, `User::pendingEmail()`, `SendVerificationCode` | ⚠️ → ✅ | B1 fixed. The backend tests are the real proof. The mobile tests mock `/me` so that it always returns `pending_email`, so they would also have passed before the fix |
| AC-38 + UX destructive button | `delete-account.test.tsx › AC-38 the delete button is destructive` | `SubmitButton variant="destructive"` (red) | ✅ | N9 fixed. The test checks the `testID`, not the colour, which is acceptable |
| UX "unexpected server error" | one `… shows a generic message on a server error` test on login, register, verify-email, confirm-email, change-email, forgot-password, reset-password, profile, change-password and delete-account; `register.test.tsx › 429 from the IP limiter` | `api/errors.ts formErrorMessage`, used on every form; `register.tsx` 429 countdown | ✅ | S4 fixed. Unexpected 4xx codes stay silent (R2-N3) |

Contract: `mobile/src/api/types.ts` `CodeStatus` now includes `'rejected'`, and `ApiError.codeStatus` accepts it. `UserResource`, `NewSessionResource`, the routes and the middleware did not change between `207817b` and `HEAD`. The new backend key `auth.code_rejected` and the mobile `strings.resetPassword.codeRejected` have the same Italian text. There is one small type inaccuracy (R2-N1).

Security re-check: the token is still only in `expo-secure-store`, and `mobile/src` has no AsyncStorage and no OCR or AI keys. No route, policy, mass-assignment surface or migration changed. `pendingEmail()` is still one query per `UserResource`, so there is no N+1.

### Findings, ranked

#### Blocking

**R2-B1. The mobile test suite is not deterministic (S5 is still open, and wider than Review 1 found).**
- The two countdown tests that T32 touched now use fake timers, as do the new ones (change-email AC-25, register 429, reset AC-27/28 countdowns). These real-timer races from Review 1 are **still in place**:
  - `screens/forgot-password.test.tsx:151` (`retry_after: 2`, must hit a 1 s window)
  - `screens/reset-password.test.tsx:233` (`retry_after: 2`; a fake-timer copy was added at :361, but the original real-timer test was kept)
  - `screens/login.test.tsx:219` (2 s of real waiting)
  - `screens/verify-email.test.tsx:288` (2 s of real waiting)
- The larger problem is not the countdowns. It is the first render of each `renderRouter` suite, which runs into RNTL's default 1 s `waitFor` and Jest's 5 s test timeout whenever transforms are cold or the host is busy. A fresh clone, CI, or a run after `jest --clearCache` fails about 30 tests every time (3 of 3 runs). This was the same at `207817b`. A warm run failed 2 tests while Docker was running the backend suite. "Done means … `npm test` clean" cannot be relied on.
- Fix (test-only, about 10 lines): in `mobile/jest.setup.ts`, call `configure({ asyncUtilTimeout: 5000 })` from `@testing-library/react-native`, and add `"testTimeout": 20000` to the `jest` block in `mobile/package.json`. Then move the four tests above to `jest.useFakeTimers()` + `act(() => jest.advanceTimersByTime(...))`, or use a large `retry_after` in the ones that only check static text. Success means `npx jest --no-cache` passes twice in a row.

#### Should-fix

None new.

#### Accepted / deferred by the user (not blocking)

- **S3.** There is still no rate limit on the `current_password` endpoints (`DELETE /me`, `PUT /me/email`, `PUT /me/password`).
- **N1** `User::initials()` is still unused. **N2** `implements MustVerifyEmail` is still there. **N4** the emails still say "… e: 123456" (should be "è"), and `lang/it.json` is still `{}`. **N5** and **N6** (limiter key and plan, `Retry-After` header) are unchanged. **N7** is plan naming drift. **N8** has the stale R8 test name "(…the current string says 16)" and the formatting of `login.tsx`. **N10** is the reset "sent" wording.
- N3 is now recorded in the spec (changelog 2026-12-08, AC-25 and AC-35). N9 is fixed.

#### Nits (new)

- **R2-N1.** `mobile/src/api/types.ts`: `CodeErrorBody.attempts_left` is typed as always present (`number | null`), but a `'rejected'` body has no such key. Make it optional. The `CodeStatus` doc comment does not list `rejected`. Nothing reads `CodeErrorBody` at run time, and `ApiError.attemptsLeft` handles the missing key, so this has no effect on behaviour.
- **R2-N2.** Some backend test names are out of date now that the responses are neutral: `PasswordResetTest::test_ac28_no_code_at_all_is_reported_as_expired` and `test_ac28_a_code_replaced_by_a_newer_one_is_invalid_with_the_old…`. Their bodies assert `rejected`.
- **R2-N3.** `api/errors.ts` `formErrorMessage` returns `null` for 4xx codes that no screen handles (for example 403, 404 or 409 outside their known flows), so those fail silently. The UX note asks for the generic message for any unexpected error. Today this cannot happen in practice.
- **R2-N4.** The comment on `navigation.test.tsx › AC-12 a start-up server error offers a retry` says the error surfaces after about 3 s because of the QueryClient retries, and the test uses an 8 s `findByText` and a 20 s timeout. But `useMe` now sets `retry: false`, so the error is shown at once, and the comment and timeouts are out of date. Also, the retry screen gives no loading feedback while `/me` is fetched again.
- **R2-N5.** The `describe` name `'AC-33Verified User asks for a change'` in `change-email.test.tsx:156` is missing a space.
- **R2-N6.** R7 on reset timing: for an unknown email, `ResetPassword` returns before any database work, while a known email with a wrong code takes a row lock and an update. The difference is milliseconds, not the bcrypt-sized gap that S1 had. Both paths pass the same password validation, including the breach check. This is acceptable.

### To reach "ready"

1. Fix R2-B1 (test timeouts and the four real-timer tests), then run `npx jest --no-cache` twice and `npm test` twice, all green.
2. Optional: R2-N1 to R2-N5.

When that is done, set `status: done` and tick T28 and T34.

---

## Review 1 (2026-12-08)


Reviewer: independent verification on 2026-12-08, branch `feat/000-mobile-auth` at `207817b`. No code was changed.

### Verdict: **changes required**

All gates are green. Every AC is named by at least one test. Two ACs are only partly met (AC-34, and AC-25 in the app), and the sign-in has a timing leak that breaks R7. The fixes are small. Until they are done, `status` stays `in-progress` and T28 stays unticked.

### Command results

| Gate | Command | Result |
|---|---|---|
| Backend tests | `php artisan test --compact` (container) | **265 passed** (1304 assertions), 94 s, exit 0 |
| Pint | `vendor/bin/pint --test` | **PASS**, 108 files |
| PHPStan (level 7) | `vendor/bin/phpstan analyse --no-progress` | **No errors** |
| Mobile tests | `npm test` | **25 suites, 278 tests passed**, 15.4 s, exit 0 (one run, no flake seen) |
| Mobile lint | `npm run lint` | clean, exit 0 |
| Mobile types | `npm run typecheck` | clean, exit 0 |

### AC traceability matrix

Backend test files are in `tests/Feature/Api/V1/Auth/` unless a path is given. Mobile test files are in `mobile/src/__tests__/` unless a path is given.

| AC | Test(s) | Implementation | Verdict | Note |
|---|---|---|---|---|
| AC-1 | `RegistrationTest::test_ac1_guest_registers_as_unverified_user_with_token_and_verification_code`, `test_ac1_the_issued_token_authenticates_against_me`; `screens/register.test.tsx › AC-1 a valid form registers … then shows Verify email` | `RegisterUser`, `RegisteredUserController@store`, `NewSessionResource`; `(auth)/register.tsx`, `useRegister` | ✅ covered | |
| AC-2 | `RegistrationTest::test_ac2_invalid_registration_is_rejected_per_field` (data provider), `…_mismatch_is_reported_on_the_confirmation_field_not_on_password`, `…_breached_password_…`, `…_every_invalid_field_gets_its_own_message`; `register.test.tsx › AC-2 …` (×5) | `RegisterRequest`, `PasswordValidationRules`, `ProfileValidationRules` | ✅ covered | |
| AC-3 | `RegistrationTest::test_ac3_taken_email_is_rejected_with_email_taken_flag` (+2); `register.test.tsx › AC-3 …` (×4); `api/client.test.ts › AC-3 …` | `RegisterRequest::failedValidation` (`email_taken`) | ✅ covered | |
| AC-4 | `RegistrationTest::test_ac4_terms_version_and_acceptance_time_are_recorded`; `Database/AuthSchemaConstraintsTest::test_ac4_*` (×3) | `RegisterUser`, migration `update_users_for_mobile_auth` | ✅ covered | |
| AC-5 | `EmailNormalisationTest::test_ac5_*` (×5); `Unit/UserEmailMutatorTest::test_ac5_*` (×2); `RegistrationTest::test_ac5_…`; DB CHECK tests | `NormalizesEmail`, `User::email()` mutator, `users_email_normalised_check` | ✅ covered | |
| AC-6 | `LoginTest::test_ac6_*` (×3); `navigation.test.tsx › AC-6 …` (×2); `login.test.tsx › AC-6 …` (×2) | `SignIn`, `SessionController@store`; `useLogin`, root guards | ✅ covered | |
| AC-7 | `LoginTest::test_ac7_unknown_email_and_wrong_password_get_identical_error_and_no_token`; `login.test.tsx › AC-7 …` (×5) | `SignIn` | ✅ covered | The response body is the same, but the response time is not (finding S1) |
| AC-8 | `LoginTest::test_ac8_*` (×8: block, 4 failures do not block, lifts after a minute, other IP, other email, case-insensitive, successes not counted, unknown emails); `login.test.tsx › AC-8 …` (×2); `client.test.ts › AC-8 …` | `SignIn` (RateLimiter on `email|ip`), `TooManyAttemptsException` | ✅ covered | One mobile test depends on real timers (see 4b) |
| AC-9 | `LoginTest::test_ac9_signing_in_on_a_second_device_keeps_the_first_session` | `IssueSession` | ✅ covered | |
| AC-10 | `LoginTest::test_ac10_*` (×3); `LegacyAuthRemovalTest::test_ac10_*` (×7) | T1 removal migration, `User` without 2FA/passkey traits | ✅ covered | |
| AC-11 | `SessionTest::test_ac11_*` (×2); 401 tests on every other `auth:sanctum` route (`ChangeEmailTest::test_ac35_guests_get_401`, `ChangePasswordTest::test_ac43_guest_is_refused…`, `DeleteAccountTest::test_ac43_guest_gets_401…`, `ProfileTest::test_ac43_guests_are_refused_on_patch_me`, `EmailVerificationTest::test_ac24_guests_get_401_on_both_endpoints`, `LogoutTest::test_ac16_sign_out_without_token_is_refused`); `client.test.ts › AC-11 …` (×4) | `auth:sanctum` groups in `routes/api.php`; `client.ts` 401 handler | ✅ covered | The plan's single data-provider test is split across files. All 8 routes are covered |
| AC-12 | `SessionTest::test_ac12_*` (×3); `navigation.test.tsx › AC-12 …` (×3); `auth/SessionProvider.test.tsx › AC-12 …` (×4); `auth/SplashScreenController.test.tsx` | `ProfileController@show`; `SessionProvider`, `SplashScreenController`, `_layout.tsx` | ✅ covered | |
| AC-13 | `auth/SessionProvider.test.tsx › AC-13 …` (×3); `navigation.test.tsx › AC-13 a 401 while signed in returns to Login…`; `login.test.tsx › AC-13 …` (notice `test.each`); `auth/tokenStore.test.ts › AC-13 …`. The server refusal is covered by AC-14/17/27/36/39 tests | `client.ts` `setUnauthenticatedHandler`, `SessionProvider.endSession` | ✅ covered | |
| AC-14 | `SessionTest::test_ac14_token_is_refused_30_days_after_sign_in_even_if_used`, `…_using_the_token_does_not_extend_it`; `LogoutTest::test_ac14_expired_tokens_are_pruned_by_the_scheduler` | `config/sanctum.php` expiration, `IssueSession`, `routes/console.php` | ✅ covered | |
| AC-15 | `login.test.tsx › AC-15 …` (×4); `navigation.test.tsx › AC-15 …` (×2) | `(auth)/login.tsx`, guards | ✅ covered | |
| AC-16 | `LogoutTest::test_ac16_*` (×2); `SessionProvider.test.tsx › AC-16 …`; `profile.test.tsx › AC-16 …`; `verify-email.test.tsx › AC-24 Sign out…` | `SessionController@destroy`; `SessionProvider.signOut` | ✅ covered | |
| AC-17 | `LogoutTest::test_ac17_signed_out_token_is_refused` | Sanctum | ✅ covered | |
| AC-18 | `EmailVerificationTest::test_ac18_*` (×4, incl. `r11` email content); `Actions/IssueAuthCodeTest::test_ac18_*` (×5); `Models/AuthCodeTest::test_ac18_*`; `RegistrationTest::test_ac18_…`; DB CHECK tests | `IssueAuthCode` (conditional upsert), `AuthCode`, `VerificationCodeNotification` | ✅ covered | Italian typo in the email (N4) |
| AC-19 | `EmailVerificationTest::test_ac19_*` (×3); `Actions/ConsumeAuthCodeTest::test_ac19_*` (×2); `verify-email.test.tsx › AC-19 …` (×4) | `ConsumeAuthCode`, `VerifyEmail`; `verify-email.tsx`, `useCodeVerification` | ✅ covered | |
| AC-20 | `EmailVerificationTest::test_ac20_*` (×3); `ConsumeAuthCodeTest::test_ac20_*` (×3, incl. guarded increment); `verify-email.test.tsx › AC-20 …` (×5) | `ConsumeAuthCode::countFailedAttempt` | ✅ covered | |
| AC-21 | `EmailVerificationTest::test_ac21_*` (×3); `ConsumeAuthCodeTest::test_ac21_*` (×4); `verify-email.test.tsx › AC-21 …` | `ConsumeAuthCode` | ✅ covered | |
| AC-22 | `EmailVerificationTest::test_ac22_*` (×4); `IssueAuthCodeTest::test_ac22_*` (×3); `verify-email.test.tsx › AC-22 …` (×7); `components/useCountdown.test.tsx` | `SendVerificationCode`, `EmailVerificationCodeController`; `useCountdown` | ✅ covered | One mobile test depends on real timers (see 4b) |
| AC-23 | `VerifiedAccessTest::test_ac23_*` (×4); `ProfileTest::test_ac23_…`; `ChangePasswordTest::test_ac23_…`; `navigation.test.tsx › AC-23 …` (×2); `auth/queryClient.test.ts › AC-23 …` (×5) | `EnsureEmailIsVerified` (`verified` alias); `queryClient.ts` | ✅ covered | |
| AC-24 | `EmailVerificationTest::test_ac24_*` (×3); `DeleteAccountTest::test_ac24_unverified_user_can_delete_the_account`; `navigation.test.tsx › AC-24 …`; `verify-email.test.tsx › AC-24 …` (×5) | route groups; `verify-email.tsx` | ✅ covered | |
| AC-25 | `ChangeEmailTest::test_ac25_*` (×4, incl. 429 within 60 s); `change-email.test.tsx › AC-25 …` (×4) | `ChangeEmail`, `ChangeEmailRequest`; `change-email.tsx` | ⚠️ partial | The backend returns 429 when the correction comes less than 60 s after the registration code. The app shows nothing for that 429 (finding B2) |
| AC-26 | `PasswordResetTest::test_ac26_*` (×4); `forgot-password.test.tsx › AC-26 …` (×8) | `SendPasswordResetCode`, `PasswordResetCodeController`; `forgot-password.tsx` | ✅ covered | |
| AC-27 | `PasswordResetTest::test_ac27_*` (×5); `reset-password.test.tsx › AC-27 …` (×6) | `ResetPassword`, `NewPasswordController` | ✅ covered | One mobile test depends on real timers (see 4b) |
| AC-28 | `PasswordResetTest::test_ac28_*` (×8); `test_unknown_email_*` (×2); `reset-password.test.tsx › AC-28 …` (×8) | `ResetPassword`, `ConsumeAuthCode` | ✅ covered | Enumeration through `code_status` (item 4a, S2) |
| AC-29 | `PasswordResetTest::test_ac29_*` (provider + 2); `reset-password.test.tsx › AC-29 …` (×5) | `ResetPasswordRequest` validates before the code check | ✅ covered | |
| AC-30 | `PasswordResetTest::test_ac30_*` (×3) | `IssueAuthCode` returns null, so nothing is sent | ✅ covered | Backend only. The app always shows its own neutral text |
| AC-31 | `ProfileTest::test_ac31_me_returns_name_and_email`; `profile.test.tsx › AC-31 …` (×5) | `UserResource`; `(app)/profile/index.tsx` | ✅ covered | |
| AC-32 | `ProfileTest::test_ac32_*` (×4); `profile.test.tsx › AC-32 …` (×6) | `UpdateProfileRequest`, `ProfileController@update`; `useUpdateName` | ✅ covered | |
| AC-33 | `ChangeEmailTest::test_ac33_*` (×2); `Models/AuthCodeTest::test_ac33_…`; `change-email.test.tsx › AC-33 …` (×2); `profile.test.tsx › AC-33 …` (×2) | `ChangeEmail`, `EmailChangeRequestedNotification`, `User::pendingEmail()` | ✅ covered | |
| AC-34 | `ChangeEmailTest::test_ac34_*` (×4); `confirm-email.test.tsx › AC-34 …` (×11) | `VerifyEmail`, `SendVerificationCode`; `confirm-email.tsx` | ⚠️ partial | **No new code can be requested once the change code has expired or is exhausted.** The API returns 409 and the app silently drops the pending address. No test covers this path (finding B1) |
| AC-35 | `ChangeEmailTest::test_ac35_*` (×3); `change-email.test.tsx › AC-35 …` (×6) | `ChangeEmailRequest` | ✅ covered | Also rejects the current address (item 4d) |
| AC-36 | `ChangePasswordTest::test_ac36_password_changes_and_only_other_sessions_end`; `change-password.test.tsx › AC-36 …` (×4) | `ChangePassword`, `PasswordController` | ✅ covered | |
| AC-37 | `ChangePasswordTest::test_ac37_*` (provider + 1); `change-password.test.tsx › AC-37 …` (×7) | `ChangePasswordRequest` | ✅ covered | |
| AC-38 | `delete-account.test.tsx › AC-38 …` (describe "explanation and password", Cancel ×2) | `delete-account.tsx`, `strings.deleteAccount` | ✅ covered | Mobile only, as planned |
| AC-39 | `DeleteAccountTest::test_ac39_*` (×2, incl. direct-delete trigger); `AuthSchemaConstraintsTest::test_ac39_*`; `delete-account.test.tsx › AC-39 …` (×4) | `DeleteAccount`, trigger migration; `useDeleteAccount` → `endSession('account-deleted')` | ✅ covered | Data from specs 001–003 does not exist yet; plan §3a makes those specs extend this test |
| AC-40 | `DeleteAccountTest::test_ac40_other_users_data_and_files_are_unchanged` | `DeleteAccount` | ✅ covered | |
| AC-41 | `DeleteAccountTest::test_ac41_*` (×2); `delete-account.test.tsx › AC-41 …` (×3) | `DeleteAccountRequest` (`current_password:sanctum`) | ✅ covered | |
| AC-42 | `DeleteAccountTest::test_ac42_email_of_deleted_account_registers_as_a_fresh_user` | FK cascade + unique index | ✅ covered | |
| AC-43 | `ProfileTest::test_ac43_*` (×3, incl. `/users/{id}` and `/me/{id}` → 404); `ChangePasswordTest::test_ac43_*` (×2); `DeleteAccountTest::test_ac43_*` (×2); `RouteContractTest::test_no_other_api_routes_exist` | no route takes a user id; every action uses `$request->user()` | ✅ covered | The planned `AuthorizationTest` class does not exist. The coverage is spread across the files above |
| AC-44 | `offline.test.tsx › AC-44 …` (×9); `components/SubmitButton.test.tsx › AC-44 …` (×2) | `network/online.ts`, `useIsOnline`, `OfflineBanner`, `SubmitButton` | ✅ covered | |
| AC-45 | `offline.test.tsx › AC-45 …` (×4) | same | ✅ covered | |
| AC-46 | `SessionProvider.test.tsx › AC-46 …` (×2); `profile.test.tsx › AC-46 …`; `offline.test.tsx › AC-44 keeps the token…` | `SessionProvider.signOut` (logout only when online) | ✅ covered | |

The rules have tests too: R5 and R12 in `PasswordRulesTest::test_r5_*` and `test_r12_*`, R13 in `PasswordRulesTest::test_r13_*`, R8 in the consent tests in `register.test.tsx` and `ConsentCheckbox.test.tsx`, and R11 in `EmailVerificationTest::test_ac18_r11_…`. R2 says the limit is "per email address", but it is enforced per user (see B2). R6 has no test of its own: there is no account lock, and the limit is per email|ip.

### Findings, ranked

#### Blocking

**B1. AC-34: after an email-change code expires or is exhausted, the user cannot ask for a new code.**
- `app/Actions/Auth/SendVerificationCode.php:24-29`: `$pendingTarget` needs `$row->isUsable()`. A Verified User whose change code expired (15 min) or reached 5 wrong attempts therefore gets `409 nothing_to_verify` from `POST /email/verification-code`. At the same time `pending_email` becomes `null` (`User::pendingEmail()` uses `usable()`).
- AC-34 requires "Wrong, expired and repeated codes shall be handled as in AC-20 to AC-22". AC-20 and AC-21 tell the user to request a new code, and AC-22 says that request sends one. The app does tell the user this (`confirm-email.tsx`, the exhausted and expired messages). But the resend then fails: `mobile/src/hooks/useCodeVerification.ts:71-73` only invalidates `['me']`, so the address disappears from the screen and no message explains why. The user has to go back to Profile and start the change again, with their password.
- No test covers this. `ChangeEmailTest::test_ac34_wrong_and_expired_codes_follow_ac20_to_ac22` stops after the refusals, and `EmailVerificationTest::test_ac22_resend_for_an_already_verified_user_returns_409` covers only the case with no row at all.
- Fix: in `SendVerificationCode`, use the target of the latest `email_verification` row when it differs from `email` and the row is not used, even if it has expired or is exhausted. Add `test_ac34_expired_or_exhausted_change_code_can_be_resent` and a mobile test.

**B2. AC-25 in the app: a correction made less than 60 s after registration fails silently.**
- `ChangeEmail` (`app/Actions/Auth/ChangeEmail.php:41`) throws a 429 when the last verification code is less than 60 s old. This is the usual case: the user registers, sees the typo on Verify email, and corrects it at once. `mobile/src/app/change-email.tsx:20-22` handles only 422 and the network error, so the button just stops spinning. No test covers a 429 on this screen.
- R2 says "At most one code of each kind is sent **per email address** every 60 seconds". A correction goes to a *different* address, so the spec would allow it. The implementation applies the limit per user and purpose. This divergence is not recorded in the spec.
- Fix: either allow the issue when the target email changes, or keep the limit, record it in the spec (R2) and show the throttle countdown on `change-email.tsx` like the other screens do. Add a test in either case.

#### Should-fix

**S1. Sign-in timing reveals whether an email has an account (R7, NFR performance).** `app/Actions/Auth/SignIn.php:39-41,52-54`: `dummyHash()` calls `Hash::make()` on every request. An unknown email therefore costs one bcrypt *make* plus one *check*, about twice the single *check* of a known email. With `BCRYPT_ROUNDS=12` that is roughly 0.5 s against 0.25 s, which is easy to measure. That defeats the purpose of the plan's "dummy-hash timing", and AC-7 and R7 say sign-in must not reveal accounts. Fix: compute the dummy hash once (a static or cached value) and only `Hash::check` it. Measuring it reliably in a test is hard, but a unit test can at least assert that `Hash::make` is not called on the login path.

**S2. (item 4a) Password reset enumeration through `code_status`.** See section 4a. R7 says password reset "never" reveals an account, and the code does. The trade-off was accepted, but only in conversation, never in `spec.md`. Record it (in R7 or in the changelog) or remove the leak.

**S3. Endpoints that check `current_password` have no rate limit.** `DELETE /me`, `PUT /me/email` and `PUT /me/password` (`routes/api.php:38,42,48`) let anyone holding a stolen token guess the password with no limit. R6 only covers sign-in, so this is not an AC violation. It is cheap to fix: add `throttle:` with a per-user limiter.

**S4. Error UI states missing.** No screen shows anything for a 5xx or an unexpected status. They show only 422, network and (on some screens) 429. `register.tsx` ignores the 429 from `throttle:auth-guest`, and `change-email.tsx` ignores 429 (B2). `SessionProvider` treats a 5xx on `/me` at start-up as `offline-unknown`, which shows an empty shell with no retry. Add a generic "Qualcosa è andato storto, riprova" message to the shared form pattern.

**S5. (item 4b) Mobile tests that depend on real timers (likely cause of the 2 flaky failures in about 10 runs).** These tests run real `setInterval` countdowns with very small windows:
- `mobile/src/__tests__/screens/forgot-password.test.tsx:150` `AC-26 a 429 shows how long to wait…` (`retry_after: 2`). `findByText(tryAgainIn(2))` must win a 1 s window, and `toBeDisabled()` a 2 s window.
- `mobile/src/__tests__/screens/reset-password.test.tsx:214` `AC-27 a 429 shows how long to wait…` (`retry_after: 2`). Same race.
- `mobile/src/__tests__/screens/login.test.tsx:206` `AC-8 the wait counts down and the button works again…`: 2 s of real waiting plus two `waitFor({timeout: 3000})`, close to Jest's 5 s default test timeout when the workers are loaded.
- `mobile/src/__tests__/screens/verify-email.test.tsx:277` `AC-22 the countdown ticks down and the button works again at zero`: same pattern.
- The most likely culprits are the first two, because their windows are tightest. Fix: use `jest.useFakeTimers()` with `act(() => jest.advanceTimersByTime(...))`, as `components/useCountdown.test.tsx` already does, or use a large `retry_after` in the tests that only check static text. The other 429 tests (`retry_after: 30/42/12`) are safe.

#### Nits

- **N1. (item 4e)** `User::initials()` (`app/Models/User.php:86-93`) is unused (grep finds no caller). Plan §3 says "Remove `initials()` if unused".
- **N2.** `User implements MustVerifyEmail` (`app/Models/User.php:33`) is not needed. If someone dispatches `Registered` later, Laravel's auto-listener would send a *link* email to a route that does not exist (R11 forbids links). Consider removing the interface; `email_verified_at` and the custom middleware do not need it.
- **N3. (item 4d)** `Rule::notIn([$user->email])` on `PUT /me/email` (`ChangeEmailRequest.php:28`, message `auth.email_unchanged`) is not in the spec or the plan. It is a sensible tightening of AC-35 and has tests (`ChangeEmailTest::test_ac35_current_address_is_rejected_as_new_address`, `change-email.test.tsx › AC-35 the current address…`). Record it in the spec changelog.
- **N4.** Italian in the emails: "… **e**: 123456" should be "**è**:" (`VerificationCodeNotification.php:34`, `PasswordResetCodeNotification.php:34`). The default mail layout footer `__('All rights reserved.')` stays in English because `lang/it.json` is `{}` (R11, R13).
- **N5.** `SignIn` does not call `RateLimiter::clear()` on success, unlike plan §3. This is closer to AC-8's wording ("5 attempts … have failed within 1 minute"), but the plan should be updated so the two agree. The limiter key is `email|ip` in plain text, not `sha1(...)` as the plan says.
- **N6.** The 429 from `throttle:auth-guest` has no `retry_after` in its body, only a `Retry-After` header, so the app falls back to 60 s. Either read the header in `client.ts` or note this in plan §4.
- **N7.** Plan drift in names: `RegisterTest`, `ForgotPasswordTest`, `ResetPasswordTest` and `AuthorizationTest` are actually `RegistrationTest`, `PasswordResetTest`, and the AC-43 tests spread over several files. Resources are in `app/Http/Resources/Api/V1`, while CLAUDE.md says `app/Http/Resources/V1`.
- **N8.** The test name `register.test.tsx › R8 the consent text states the minimum age of 18 (spec R8; the current string says 16)` is stale, because the string now says 18. `(auth)/login.tsx` uses double quotes and 4-space indentation, unlike every other screen (lint passes).
- **N9.** The "Delete my account" button uses the normal blue `SubmitButton`. The UX notes ask for a *destructive* button.
- **N10.** The app's neutral reset text (`strings.forgotPassword.sent`, "Se l'indirizzo è registrato…") differs from the server's `passwords.sent_if_exists` and from the AC-26 wording. Both are neutral; aligning them is optional.

#### Checks passed

- **Authorization:** no route takes a user id, and every action uses `$request->user()`. Unknown `/users/{id}` and `/me/{id}` return 404 (tested). `RouteContractTest` pins the full route list and the middleware of each route.
- **Token handling:** the token lives in `expo-secure-store` under `auth.token`, with an in-memory copy (`mobile/src/auth/tokenStore.ts`). There is no AsyncStorage. `mobile/.env` is git-ignored. No OCR or AI keys are in `mobile/`. A 401 ends the session only when the request carried a token.
- **API contract:** `mobile/src/api/types.ts` (`User`, `NewSession`, `CodeErrorBody`, `ThrottleBody`, payloads, `resend_available_in`) matches `UserResource`, `NewSessionResource`, the exception renderers and plan §4. No drift.
- **Mass assignment:** profile update writes only `['name' => …]`. Registration sets the terms fields on the server side. Sensitive fields are set with `forceFill` inside Actions.
- **DB:** all CHECKs are named, `timestamptz` is used, the `(user_id, purpose)` unique key is in place, there is an FK cascade, and the token trigger exists. Every migration has a working `down()`. I found no N+1 queries: `pendingEmail()` runs one query per response.
- **Codes:** HMAC-hashed, `hash_equals`, `FOR UPDATE`, guarded increment and consume, and the attempt counter is committed before the 422 is thrown.
- **Notifications:** queued, `ShouldBeEncrypted`, `afterCommit`.

### 4. Known items

- **(a) Reset-password `expired` for an unknown email, `invalid` for a known email with a wrong code. Acceptable only if the spec records it.** In practice it is a full oracle. An attacker calls forgot-password (always 202), then reset-password with any code: `invalid` means the account exists, `expired` means it does not. The cost is one email to the victim and one used attempt. The only brake is `auth-guest` at 10/min/IP. AC-28 (show attempts left) and R7 (never reveal) cannot both be fully met, so this is a spec-level trade-off. Recording it in `spec.md` (R7 note or changelog) is enough to accept it. Otherwise answer `invalid` with a fake attempt counter for unknown emails, or drop `attempts_left` on reset.
- **(b) Flaky mobile runs.** I saw no flake in this run (278/278). The likely culprits are the four real-timer countdown tests listed in S5, most likely `forgot-password.test.tsx:150` and `reset-password.test.tsx:214` (`retry_after: 2` with a 1 s window).
- **(c) `auth.failed` and `auth.email_taken` reworded. Acceptable.** `auth.failed` is now "Email o password non corretti." and `auth.email_taken` is "Questo indirizzo email è già registrato.". They match the app's `strings.login.invalidCredentials` and `strings.register.emailTaken` and the meaning of AC-7 and AC-3. The tests assert `trans('auth.failed')`, not literal text. The app never shows the server text for these two cases anyway.
- **(d) `PUT /me/email` rejects the current address. Acceptable** (N3). It is a tightening that has tests on both sides. Add a line to the spec changelog.
- **(e) `User::initials()` is unused. Confirmed.** Remove it (N1).

### To reach "ready"

1. Fix B1 (resending after an email-change code expires or is exhausted) with backend and mobile tests.
2. Fix B2: either let a correction issue a new code, or record the per-user limit in R2 and show the 429 on `change-email.tsx`. Add a test.
3. Fix S1 (dummy hash computed on every request).
4. Record item 4a and N3 in `spec.md`.
5. Recommended: S3 to S5 (the fake-timer fix removes the flakiness).
