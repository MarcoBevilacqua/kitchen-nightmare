---
spec: 000
---

# Tasks: Mobile app authentication

Rules: one task = one small, reviewable change, tagged `[api]` or `[mobile]`. Write the test first. API tasks come before the mobile tasks that consume them.
Tick `[api]` tasks only when tests, Pint and PHPStan are green, and `[mobile]` tasks only when `npm test`, lint and typecheck are green.
Backend tests live in `tests/Feature/Api/V1/Auth/` unless stated otherwise. Mobile tests live in `mobile/src/__tests__/` (never inside `src/app`), except `src/api/client.test.ts`.

## Backend API

- [x] T1 [api] **Approved by user 2026-12-07 (dependency + feature removal).** Remove Fortify, 2FA and passkeys: `composer remove laravel/fortify`; delete `app/Providers/FortifyServiceProvider.php` (and its entry in `bootstrap/providers.php`), `config/fortify.php` and `app/Actions/Fortify/*`; remove `PasskeyUser`, `TwoFactorAuthenticatable` and `PasskeyAuthenticatable` from `User`, the 2FA fields from `#[Hidden]` and `withTwoFactor()` from `UserFactory`; remove `passwords.users` and `defaults.passwords` from `config/auth.php`; set `SESSION_DRIVER=array` (`.env.example` and the `config/session.php` default) after confirming that no package route still needs a database session; add migration `drop_two_factor_passkeys_and_legacy_auth_tables` (plan §2c step 0). It drops the `two_factor_*` columns, `passkeys`, `password_reset_tokens` and `sessions`. Its `down()` recreates them **verbatim** behind `hasTable`/`hasColumn` guards: the 2FA columns as text, text and plain timestamp; `passkeys` with json (not jsonb), plain timestamps, the `user_id` index, the cascade FK and unique `credential_id`; `password_reset_tokens` with an `email` PK, `token` and a nullable `created_at`. A docblock records that the data loss is accepted before launch. There is no `auth:clear-resets` schedule to remove. Ask the user to update the stale lines in `CLAUDE.md`. If the user declines, skip this task; the rest of the plan does not depend on it. If it is approved before T3, its migration gets the earliest timestamp. (AC-10)
  - test: the full suite stays green; prove the migration applies and rolls back on the `testing` DB only (`docker compose exec -T -e DB_DATABASE=testing laravel.test php artisan migrate:fresh --force`, then `migrate:rollback --step=1 --force`, then compare `\d users`, `\d passkeys`, `\d password_reset_tokens` and `\d sessions` with the original migrations)
- [x] T2 [api] API skeleton: delete `routes/web.php` and the `web:` line in `bootstrap/app.php`; rewrite the header of `routes/api.php` with a `v1.` group, an `auth:sanctum` group and an `auth:sanctum` + `verified` group (commented as the home of specs 001–003); `config/sanctum.php` `guard => []` and `expiration` = 43200; custom `App\Http\Middleware\EnsureEmailIsVerified` aliased as `verified` (JSON 403 `code: email_unverified`); `UserResource`; `GET /me` (`ProfileController@show`). (AC-11, AC-12, AC-23)
  - test: `SessionTest::test_ac11_authenticated_endpoints_refuse_requests_without_token`, `SessionTest::test_ac12_valid_token_returns_the_user`, `VerifiedAccessTest::test_ac23_unverified_user_gets_json_403_on_verified_routes` (test-only route for now)
- [x] T3 [api] Data model (does **not** depend on T1). Migration `update_users_for_mobile_auth` (plan §2c step 1):
  - `up()`: normalise emails with `lower(btrim(email))`, then a guard query on the CHECK expression; add `users_email_normalised_check` (`email = lower(email) AND email !~ '\s' AND char_length(email) BETWEEN 3 AND 254`); convert the timestamps with raw `ALTER … TYPE timestamptz USING col AT TIME ZONE 'UTC'`, including `two_factor_confirmed_at` only if the column still exists; add `terms_version`/`terms_accepted_at` nullable → backfill → NOT NULL, with a docblock saying the backfill records consent never given (dev rows only).
  - `down()`, in this order: `DROP CONSTRAINT IF EXISTS`, drop the `terms_*` columns, revert the timestamps; a comment says the email normalisation is irreversible.

  Migration `create_auth_codes_table` with **named** CHECKs (`auth_codes_purpose_check`, `auth_codes_email_normalised_check`, `auth_codes_code_hash_check` `^[0-9a-f]{64}$`, `auth_codes_failed_attempts_check`, `auth_codes_expiry_check`, `auth_codes_used_at_check`); its `down()` drops each `IF EXISTS`, then the table. Also: enum `AuthCodePurpose`; model `AuthCode` (constants, `isUsable()`, `attemptsLeft()`, `secondsUntilResend()`, `usable()` scope) + factory states; `User` email mutator, `authCodes()`, `pendingEmail()`, terms fillable/casts and factory fields; `emailRules()` gains `ascii` and `max:254`. (AC-4, AC-5, AC-18)
  - test: `tests/Unit/UserEmailMutatorTest::test_ac5_email_is_stored_normalised`, `tests/Feature/Models/AuthCodeTest` (usable / expired / used / exhausted, `test_ac18_code_is_stored_hashed`); `tests/Feature/Database/AuthSchemaConstraintsTest` (each named CHECK rejects a bad row). Rollback proof on the `testing` DB only: `migrate:fresh --force`, seed mixed-case users (`' Mario@X.it'`) with tokens, run the two migrations, then `migrate:rollback --step=2 --force` and check that the schema is back and the rows and tokens survive (emails stay lowercase)
- [x] T4 [api] Locale and password rules: `APP_LOCALE=it` in `.env.example`, `lang/it/{validation,auth,passwords}.php` + `lang/it.json`; `Password::defaults(min 8, max 128, uncompromised)` in every environment; `PasswordValidationRules` with `password_confirmation => required|same:password`; `NormalizesEmail` Form Request trait; `TestCase` with `Http::preventStrayRequests()` and a default pwnedpasswords fake; the `auth-guest` rate limiter. (R5, R12, R13, AC-5)
  - test: `tests/Feature/Api/V1/Auth/PasswordRulesTest` (8/128 limits, breached password rejected via a faked suffix, mismatch reported on `password_confirmation`)
- [x] T5 [api] Registration: `IssueSession`, `IssueAuthCode` (the single conditional `INSERT … ON CONFLICT (user_id, purpose) DO UPDATE … WHERE auth_codes.sent_at <= now() - interval '60 seconds'` that resets every column, plan §2b; 0 rows → `null` → resend limit), `RegisterUser`; `VerificationCodeNotification` (queued, `ShouldBeEncrypted`, after commit, Italian); `RegisterRequest` (with `email_taken` flag on unique failure), `RegisteredUserController@store`, `NewSessionResource`; exception renderers for `TooManyAttemptsException`. (AC-1, AC-2, AC-3, AC-4)
  - test: `RegisterTest::test_ac1_…`, `test_ac2_…` (data provider), `test_ac3_…`, `test_ac4_…`; `tests/Feature/Actions/IssueAuthCodeTest` (an upsert on a used/exhausted/expired row resets `failed_attempts`, `used_at`, `email`, hash, `sent_at`, `expires_at`; a second issue within 60 s affects 0 rows)
- [x] T6 [api] Sign-in: `SignIn` action (failure-only rate limiter on email|ip, dummy-hash timing), `LoginRequest`, `SessionController@store`. (AC-6, AC-7, AC-8, AC-9, AC-10)
  - test: `LoginTest::test_ac6_…` (×2), `test_ac7_…`, `test_ac8_…` (×3, `withServerVariables(['REMOTE_ADDR' => …])`, `travel`), `test_ac9_…`, `test_ac10_…`
- [x] T7 [api] Sign-out and session lifetime: `SessionController@destroy`; schedule `sanctum:prune-expired --hours=24` in `routes/console.php`. (AC-14, AC-16, AC-17)
  - test: `LogoutTest::test_ac16_…`, `test_ac17_…`; `SessionTest::test_ac14_…` (×2) with real tokens and `forgetGuards()` between requests
- [x] T8 [api] Email verification: `ConsumeAuthCode` per plan §2b (`SELECT … FOR UPDATE` in a transaction; guarded increment `… WHERE id=? AND failed_attempts < 5 AND used_at IS NULL RETURNING failed_attempts`; guarded consume requiring 1 affected row; the closure returns an `AuthCodeCheck` result object and the exception is thrown only after commit), `SendVerificationCode`, `VerifyEmail`; `InvalidAuthCodeException` and `NothingToVerifyException` renderers; `EmailVerificationCodeController@store`, `EmailVerificationController@store`, `VerifyEmailRequest`. (AC-18, AC-19, AC-20, AC-21, AC-22, AC-24)
  - test: `EmailVerificationTest::test_ac18_…`, `test_ac18_r11_code_emails_are_italian_without_sign_in_links`, `test_ac18_used_code_then_new_request_gives_a_working_code`, `test_ac19_…`, `test_ac20_…`, `test_ac20_failed_attempt_is_committed_despite_the_422`, `test_ac21_…`, `test_ac22_…` (×2); `tests/Feature/Actions/ConsumeAuthCodeTest::test_ac20_guarded_increment_never_exceeds_five_and_used_code_cannot_be_consumed_twice`; `VerifiedAccessTest::test_ac24_unverified_user_can_use_verify_screen_endpoints` (completed in T10 and T13)
- [x] T9 [api] Profile name and authorization: `PATCH /me` (`UpdateProfileRequest`, `ProfileController@update`) behind `verified`. (AC-23, AC-31, AC-32, AC-43)
  - test: `ProfileTest::test_ac31_…`, `test_ac32_…` (×2); extend `VerifiedAccessTest::test_ac23_…` with PATCH /me; `AuthorizationTest::test_ac43_no_endpoint_addresses_another_user` (extended in T12 and T13)
- [x] T10 [api] Email change and correction: `ChangeEmail` action, `EmailChangeRequestedNotification`, `ChangeEmailRequest` (`email`, `current_password:sanctum`), `EmailController@update`; `pending_email` in `UserResource`; `VerifyEmail` handles a pending change (uniqueness re-check). (AC-25, AC-33, AC-34, AC-35)
  - test: `ChangeEmailTest::test_ac25_…` (×2), `test_ac33_…`, `test_ac34_…` (×3), `test_ac35_…`
- [x] T11 [api] Password reset: `SendPasswordResetCode`, `ResetPassword`, `PasswordResetCodeNotification`; `ForgotPasswordRequest`, `ResetPasswordRequest` (password rules validated before the code is checked); `PasswordResetCodeController@store`, `NewPasswordController@store`. (AC-26, AC-27, AC-28, AC-29, AC-30)
  - test: `ForgotPasswordTest::test_ac26_…`, `test_ac30_…`; `ResetPasswordTest::test_ac27_…`, `test_ac28_…` (×2), `test_ac29_…`
- [x] T12 [api] Change password: `ChangePassword` action, `ChangePasswordRequest`, `PasswordController@update` behind `verified`. (AC-23, AC-36, AC-37, AC-43)
  - test: `ChangePasswordTest::test_ac36_…`, `test_ac37_…` (data provider); extend `VerifiedAccessTest::test_ac23_…` and `AuthorizationTest::test_ac43_…`
- [x] T13 [api] Account deletion: migration `add_delete_user_tokens_trigger` (plan §2c step 3: `AFTER DELETE ON users` trigger + plpgsql function deleting `personal_access_tokens` where `tokenable_type = 'App\Models\User'`; `down()` drops the trigger and the function `IF EXISTS`); `DeleteAccount` action (explicit token delete + user delete in a transaction, then `Storage::disk('local')->deleteDirectory("users/{id}")` after commit), `DeleteAccountRequest`, `ProfileController@destroy`. (AC-39, AC-40, AC-41, AC-42, AC-43)
  - test: `DeleteAccountTest::test_ac39_…` (asserts no `personal_access_tokens` and no `auth_codes` rows remain for the user), `test_ac39_trigger_removes_tokens_when_a_user_row_is_deleted_directly`, `test_ac40_…`, `test_ac41_…`, `test_ac42_…` (`Storage::fake('local')`); extend `AuthorizationTest::test_ac43_…` and `VerifiedAccessTest::test_ac24_…` (unverified user can delete); prove the trigger migration applies and rolls back on the `testing` DB only (`migrate:rollback --step=1 --force`)
- [x] T14 [api] Cross-cutting checks: email normalisation on every entry point; `route:list --path=api` matches the plan §4 table; Larastan clean. (AC-5)
  - test: `EmailNormalisationTest::test_ac5_…` (×5)

## Mobile app

- [x] T15 [mobile] **Approved by user 2026-12-07 (new dependency).** `cd mobile && npx expo install expo-network`. Add `EXPO_PUBLIC_TERMS_URL` and `EXPO_PUBLIC_PRIVACY_URL` to `mobile/.env.example` and `src/config/legal.ts`. (AC-44, AC-45, R8)
  - test: `npm run typecheck` and `npx expo-doctor` clean
- [x] T16 [mobile] API layer: extend `src/api/client.ts` (token from `tokenStore`, `setUnauthenticatedHandler` only when a token was sent, network error → `ApiError(0)`, `data`/`retryAfter`/`codeStatus`/`attemptsLeft`/`emailTaken` getters); `src/api/types.ts` mirroring plan §4; `src/api/auth.ts` endpoint functions; `src/auth/tokenStore.ts` (expo-secure-store). (AC-11, AC-13)
  - test: `src/api/client.test.ts › AC-11 a 401 on a request with a token calls the unauthenticated handler` (+ network error, 422 code error, 429 retry_after); `src/__tests__/auth/tokenStore.test.ts`
- [x] T17 [mobile] Session and routing: `SessionProvider`/`useSession`, `useMe`, `SplashScreenController`; root `_layout.tsx` with `Stack.Protected` guards; route groups `(auth)/_layout.tsx` and `(app)/_layout.tsx`; move `src/app/index.tsx` to `src/app/(app)/index.tsx`; placeholder screens for later tasks; QueryClient defaults (no retry below 500, 403 `email_unverified` invalidates `['me']`). (AC-12, AC-13, AC-15, AC-23, AC-46)
  - test: `src/__tests__/navigation.test.tsx` (`renderRouter`) › AC-12, AC-15, AC-23; `src/__tests__/auth/SessionProvider.test.tsx` › AC-13, AC-46
- [x] T18 [mobile] Form components and strings: `src/i18n/it.ts`, `TextField`, `PasswordField`, `PasswordRulesHint`, `CodeField`, `ConsentCheckbox`, `SubmitButton`, `FormMessage`, `useCountdown`. Accessible labels, announced errors, autofill props. (R12, R13, UX notes)
  - test: `src/__tests__/components/*.test.tsx` (label present, error announced and not colour-only, show/hide toggle, code field accepts a pasted 6-digit code, countdown ticks)
- [x] T19 [mobile] Offline: `src/network/online.ts` (`onlineManager` + `addNetworkStateListener`), `useIsOnline`, `OfflineBanner` in the root layout, `SubmitButton` disabled offline with the reason shown. (AC-44, AC-45)
  - test: `src/__tests__/offline.test.tsx › AC-44 …`, `› AC-45 …` (mock `expo-network`)
- [x] T20 [mobile] Login screen `src/app/(auth)/login.tsx` + `useLogin`: notices for session ended and account deleted. (AC-6, AC-7, AC-8, AC-13, AC-15)
  - test: `src/__tests__/screens/login.test.tsx › AC-7, AC-8, AC-15`; `navigation.test.tsx › AC-6`
- [x] T21 [mobile] Create account screen `src/app/(auth)/register.tsx` + `useRegister` (consent checkbox with Terms and Privacy links via `expo-web-browser`, device name from `expo-device` `modelName`). (AC-1, AC-2, AC-3)
  - test: `src/__tests__/screens/register.test.tsx › AC-1, AC-2, AC-3`
- [x] T22 [mobile] Verify email screen `src/app/verify-email.tsx` + `useVerifyEmail`, `useSendVerificationCode`. (AC-19, AC-20, AC-21, AC-22, AC-24)
  - test: `src/__tests__/screens/verify-email.test.tsx › AC-19 … AC-24`
- [x] T23 [mobile] Change email `src/app/change-email.tsx` + confirm `src/app/(app)/profile/confirm-email.tsx` + `useChangeEmail`. (AC-25, AC-33, AC-34, AC-35)
  - test: `src/__tests__/screens/change-email.test.tsx › AC-25, AC-33, AC-35`; `confirm-email.test.tsx › AC-34`
- [x] T24 [mobile] Forgot password `src/app/(auth)/forgot-password.tsx` and Set new password `src/app/(auth)/reset-password.tsx` + `useForgotPassword`, `useResetPassword`. (AC-26, AC-27, AC-28, AC-29, AC-30)
  - test: `src/__tests__/screens/forgot-password.test.tsx › AC-26`; `reset-password.test.tsx › AC-27, AC-28, AC-29`
- [x] T25 [mobile] Profile `src/app/(app)/profile/index.tsx` + `useUpdateName` (inline name edit, pending email notice, sign out). (AC-16, AC-31, AC-32, AC-46)
  - test: `src/__tests__/screens/profile.test.tsx › AC-16, AC-31, AC-32`
- [x] T26 [mobile] Change password `src/app/(app)/profile/change-password.tsx` + `useChangePassword`. (AC-36, AC-37)
  - test: `src/__tests__/screens/change-password.test.tsx › AC-36, AC-37`
- [x] T27 [mobile] Delete account `src/app/delete-account.tsx` + `useDeleteAccount` (reachable from Profile and Verify email). (AC-38, AC-39, AC-41)
  - test: `src/__tests__/screens/delete-account.test.tsx › AC-38, AC-39, AC-41`

- [x] T28: Run `/spec-verify 000` → changes required (review.md, 2026-12-08); see T29–T34

## Post-review fixes (plan §9)
- [x] T29 [api] Pending email change survives an expired or exhausted code: `User::pendingEmail()` and `SendVerificationCode` treat an unused `email_verification` row for another address as pending. (AC-34)
  - test: `EmailVerificationTest` or `ChangeEmailTest › test_ac34_resend_after_expired_or_exhausted_change_code_goes_to_new_address` (+ `pending_email` still shown)
- [x] T30 [api] Neutral reset code errors: every rejection on `POST /auth/reset-password` returns 422 `code_status: "rejected"`, `errors.code = auth.code_rejected`, no `attempts_left`, also for an unknown email; attempts still counted. (AC-28, R7)
  - test: `PasswordResetTest › test_ac28_*` updated; `test_r7_unknown_email_and_wrong_code_get_identical_response`
- [x] T31 [api] Sign-in timing: dummy hash cached, never computed per request. (AC-7, R7)
  - test: `LoginTest › test_r7_unknown_email_does_not_compute_a_new_hash`
- [x] T32 [mobile] Change email shows the 429 wait with countdown (AC-25); reset screen shows the neutral `rejected` message without attempts left (AC-28); confirm-email resend after expiry keeps the pending address (AC-34); `CodeStatus` gains `'rejected'`.
  - test: `change-email.test.tsx › AC-25 …429…`; `reset-password.test.tsx › AC-28 …`; `confirm-email.test.tsx › AC-34 …`
- [x] T33 [mobile] Server errors and retry: `strings.common.serverError` on every screen for 5xx/unexpected errors; Create account handles 429; start-up `/me` failure shows a retry; destructive Delete account button. (UX notes)
  - test: one `… shows a generic message on a server error` per screen; `navigation.test.tsx › start-up server error offers a retry`; `register.test.tsx › 429`
- [x] T34: Re-run `/spec-verify 000` → ready after R2-B1 fix
