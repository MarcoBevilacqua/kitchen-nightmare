---
spec: 000
status: approved            # draft | approved
---

# Technical plan: Mobile app authentication

## 1. Approach summary
- **Session = one Sanctum personal access token** (`personal_access_tokens`, already migrated). Sign-in, registration and password reset each issue one token named after the device model. Sign-out deletes the current token. Tokens expire a **fixed 30 days after creation** (`sanctum.expiration = 43200` minutes, which Sanctum checks against `created_at`, plus `expires_at` set to the same instant for auditing and `sanctum:prune-expired`). Sanctum never extends a token, so R1 and AC-14 come for free.
- **Codes instead of links.** Verification codes and Password reset codes live in **one table `auth_codes`**, with at most one row per `(user_id, purpose)`. Sending a code upserts the row (new HMAC hash, attempts reset to 0, new expiry), so "an earlier code stops working" (AC-18) is enforced by the unique key. The row stores the **target email**, so the same mechanism handles verification at registration (target = current email) and email change (target = new email, AC-33/34). An email change is pending while a usable `email_verification` row points to another address. No `pending_email` column is needed.
- **Fortify is not used** by this design: its controllers, broker-token reset, 2FA and passkeys are all replaced or out of scope. We use plain Actions, Form Requests and Sanctum. Removing the package and the 2FA/passkey leftovers is task T1, which **needs the user's approval**. The rest of the plan works whether or not T1 is approved.
- **No web routes.** `routes/web.php` and the `web:` entry in `bootstrap/app.php` are deleted, because codes replace links.
- **Endpoints act only on `$request->user()`** (`/me`, `/auth/logout`). No route takes a user id, so AC-43 holds by construction and no Policy is needed.
- **Mobile** follows Expo Router's official auth pattern: a `SessionProvider` context (token in `expo-secure-store`, user from `GET /me` via TanStack Query), a splash screen kept up while the token loads, and `Stack.Protected` guards in the root layout that switch between the `(auth)` group, the `verify-email` screen and the `(app)` group. One hook in the API client turns any 401 on a request that carried a token into "forget the token and show Login with *session ended*".

## 2. Data model (PostgreSQL)
Designed with the db-designer rules and its review: explicit FK behaviour, **named** CHECK constraints for enum-like columns and invariants, timestamptz, and reversible migrations. `config('app.timezone')` is `UTC` (checked in `config/app.php`), so the `AT TIME ZONE 'UTC'` conversions below keep every instant unchanged.

| Table | Column | Type | Null | Default | Index / constraint | Notes |
|---|---|---|---|---|---|---|
| users | email | varchar(255) | no | — | existing `users_email_unique`; **new** `users_email_normalised_check`: `CHECK (email = lower(email) AND email !~ '\s' AND char_length(email) BETWEEN 3 AND 254)` | R4: stored normalised, so the plain unique index enforces case-insensitive uniqueness. Validation is restricted to ASCII (`ascii` rule, `max:254`), so PHP `mb_strtolower` and PostgreSQL `lower()` always agree, whatever the DB locale |
| users | email_verified_at, created_at, updated_at (and `two_factor_confirmed_at` if T1 is not approved) | **timestamptz** (was timestamp) | as before | — | — | raw `ALTER TABLE users ALTER COLUMN col TYPE timestamptz USING col AT TIME ZONE 'UTC'`; `down()` uses `TYPE timestamp USING col AT TIME ZONE 'UTC'` |
| users | terms_version | varchar(32) | no | — | — | AC-4. Added nullable, backfilled with `'pre-launch'`, then `SET NOT NULL` |
| users | terms_accepted_at | timestamptz | no | — | — | AC-4. Added nullable, backfilled with `created_at`, then `SET NOT NULL` |
| auth_codes | id | bigint identity | no | — | PK | |
| auth_codes | user_id | bigint | no | — | FK `users.id` **cascadeOnDelete**; `auth_codes_user_id_purpose_unique` `UNIQUE (user_id, purpose)` (it also serves as the FK index and as the `ON CONFLICT` target) | one live code per kind per user (R2) |
| auth_codes | purpose | varchar(32) | no | — | `auth_codes_purpose_check`: `CHECK (purpose IN ('email_verification','password_reset'))` | PHP enum `AuthCodePurpose` |
| auth_codes | email | varchar(255) | no | — | `auth_codes_email_normalised_check` (same expression as users) | the address the code was sent to (the new address during an email change) |
| auth_codes | code_hash | char(64) | no | — | `auth_codes_code_hash_check`: `CHECK (code_hash ~ '^[0-9a-f]{64}$')` | `hash_hmac('sha256', $code, config('app.key'))` (lowercase hex), compared with `hash_equals`. Never the plain code |
| auth_codes | failed_attempts | smallint | no | 0 | `auth_codes_failed_attempts_check`: `CHECK (failed_attempts BETWEEN 0 AND 5)` | AC-20, AC-28 |
| auth_codes | sent_at | timestamptz | no | — | — | 60-second resend limit (AC-22, AC-30), enforced atomically by the upsert |
| auth_codes | expires_at | timestamptz | no | — | `auth_codes_expiry_check`: `CHECK (expires_at > sent_at)` | `sent_at + 15 min` (AC-18) |
| auth_codes | used_at | timestamptz | yes | null | `auth_codes_used_at_check`: `CHECK (used_at IS NULL OR used_at >= sent_at)` | single use (R2) |
| auth_codes | created_at, updated_at | timestamptz | yes | — | — | `timestampsTz()` |
| personal_access_tokens | — | — | — | — | **new trigger** `users_delete_tokens` `AFTER DELETE ON users FOR EACH ROW` → function `delete_user_personal_access_tokens()` runs `DELETE FROM personal_access_tokens WHERE tokenable_type = 'App\Models\User' AND tokenable_id = OLD.id` | Sanctum's polymorphic `tokenable` cannot have an FK. The trigger guarantees that no token outlives its user, even when a user is deleted outside `DeleteAccount`. The string must match `User`'s morph class; if a morph map is added later, update the trigger in a new migration |

A code is **usable** when `used_at IS NULL AND failed_attempts < 5 AND expires_at > now()`.

### 2b. Code concurrency (SQL used by the Actions)
- **Issue (atomic resend limit + full reset).** One statement, no prior read:
  ```sql
  INSERT INTO auth_codes (user_id, purpose, email, code_hash, failed_attempts, sent_at, expires_at, used_at, created_at, updated_at)
  VALUES (:user, :purpose, :email, :hash, 0, now(), now() + interval '15 minutes', NULL, now(), now())
  ON CONFLICT (user_id, purpose) DO UPDATE
     SET email = EXCLUDED.email, code_hash = EXCLUDED.code_hash, failed_attempts = 0, used_at = NULL,
         sent_at = EXCLUDED.sent_at, expires_at = EXCLUDED.expires_at, updated_at = EXCLUDED.updated_at
   WHERE auth_codes.sent_at <= now() - interval '60 seconds'
  ```
  1 affected row means the code was issued. 0 rows means the last code is under 60 s old → `TooManyAttemptsException(60 - age)`, or silently nothing for the password reset (AC-30). Every column is reset, so a used, exhausted or expired row becomes a fresh code.
- **Check and consume.** Inside `DB::transaction`, `SELECT … FROM auth_codes WHERE user_id = ? AND purpose = ? FOR UPDATE` locks the row, so two concurrent submissions are serialised. The closure **returns a result object** (`AuthCodeCheck`: `status` = `ok|invalid|exhausted|expired`, `attemptsLeft`, the row), and the Action throws `InvalidAuthCodeException` **after** the transaction has committed, so the attempt increment is never rolled back.
  - Not usable (no row, used, expired or exhausted) → `expired`, with no write.
  - Wrong code → `UPDATE auth_codes SET failed_attempts = failed_attempts + 1, updated_at = now() WHERE id = ? AND failed_attempts < 5 AND used_at IS NULL RETURNING failed_attempts`. 0 rows, or a returned value of 5 → `exhausted`; otherwise `invalid` with `5 - failed_attempts` attempts left.
  - Right code → `UPDATE auth_codes SET used_at = now(), updated_at = now() WHERE id = ? AND used_at IS NULL AND failed_attempts < 5 AND expires_at > now()`. Exactly 1 affected row is required; 0 → `expired`. The follow-up write (verify the email, set the password, …) runs in the same transaction.

### 2c. Migrations (in order)
0. *(T1, needs approval; runs first if approved before T3, otherwise it simply gets a later timestamp)* `xxxx_drop_two_factor_passkeys_and_legacy_auth_tables`: drops `users.two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`, the `passkeys` table, `password_reset_tokens` and `sessions` (unused once the web routes are gone and `SESSION_DRIVER` becomes `array`). `down()` recreates the dropped schema **verbatim** from the original migrations, using `hasTable`/`hasColumn` guards:
   - `two_factor_secret` text null, `two_factor_recovery_codes` text null and `two_factor_confirmed_at` plain `timestamp` null;
   - `passkeys`: id, `user_id` FK `constrained()->cascadeOnDelete()` + `index('user_id')`, `name` string, `credential_id` string unique, `credential` **json** (not jsonb), `last_used_at` plain timestamp null, plain `timestamps()`;
   - `password_reset_tokens`: `email` string primary, `token` string, `created_at` timestamp null;
   - `sessions`: as in `0001_01_01_000000_create_users_table`.
   A docblock states that dropping 2FA, passkey, reset-token and session data is an accepted, irreversible loss before launch.
1. `xxxx_update_users_for_mobile_auth` (T3; it does not depend on T1):
   - `up()`: `UPDATE users SET email = lower(btrim(email)) WHERE email <> lower(btrim(email))`, then a guard query on the CHECK expression (`SELECT id FROM users WHERE NOT (email = lower(email) AND email !~ '\s' AND char_length(email) BETWEEN 3 AND 254)`) that aborts with a clear message if any row still fails. Then add `users_email_normalised_check`; convert the timestamps (including `two_factor_confirmed_at` only `if (Schema::hasColumn(...))`); add `terms_version` and `terms_accepted_at` nullable → backfill → `SET NOT NULL`. A docblock on the backfill says that it records consent that was never given, so it is for development rows only (production has no users).
   - `down()`, in this order: `DROP CONSTRAINT IF EXISTS users_email_normalised_check`; drop `terms_version` and `terms_accepted_at`; revert the timestamps to `timestamp` (same `hasColumn` guard). A comment says the email normalisation cannot be reversed.
2. `xxxx_create_auth_codes_table` (T3): the table above. All CHECKs are added with `DB::statement('ALTER TABLE auth_codes ADD CONSTRAINT <name> CHECK (…)')`. `down()` runs `DROP CONSTRAINT IF EXISTS` for each named CHECK, then drops the table.
3. `xxxx_add_delete_user_tokens_trigger` (T13): `CREATE OR REPLACE FUNCTION delete_user_personal_access_tokens() … LANGUAGE plpgsql` and `CREATE TRIGGER users_delete_tokens AFTER DELETE ON users FOR EACH ROW EXECUTE FUNCTION …`. `down()` runs `DROP TRIGGER IF EXISTS users_delete_tokens ON users` and `DROP FUNCTION IF EXISTS delete_user_personal_access_tokens()`.

- **Enum-like columns:** `auth_codes.purpose` uses a PHP backed enum `App\Enums\AuthCodePurpose` (`EmailVerification`, `PasswordReset`) plus the named CHECK.
- **Data migration / backfill:** only for existing development users (email normalisation and terms backfill). If normalisation creates a duplicate email in a developer's local DB, the unique index makes the migration fail loudly, which is the desired behaviour.
- **Sessions (`personal_access_tokens`)** need no column change. `tokenable_*` is already indexed (`morphs`), and `expires_at` is indexed. Only the delete trigger is added.
- **Config clean-up that goes with T1:** remove the `passwords` broker (`passwords.users`) and `defaults.passwords` from `config/auth.php`, and set `SESSION_DRIVER=array` in `.env.example` and as the default in `config/session.php`. There is no `auth:clear-resets` schedule to remove (checked `routes/console.php`). Before dropping `sessions`, confirm that nothing registered by a package (for example Boost's `_boost/browser-logs`) still starts a database session.
- **Not changed:** `remember_token`.

## 3. Domain layer
- **Models**
  - `User`: drops `PasskeyUser`, `TwoFactorAuthenticatable` and `PasskeyAuthenticatable` (T1). Adds `#[Fillable]` `terms_version` and `terms_accepted_at`, a cast `terms_accepted_at => datetime`, an `email` mutator (`Attribute::set` → `Str::lower(trim())`) as a second line of defence behind the Form Requests, `authCodes(): HasMany`, and a `pendingEmail(): ?string` helper (the target of a usable `email_verification` code whose email differs from `email`). Remove `initials()` if unused. Factory: add terms fields; keep `unverified()`; remove `withTwoFactor()` (T1).
  - `AuthCode`: belongs to `User`. Casts: `purpose => AuthCodePurpose`, timestamps as `datetime`. Constants `LENGTH = 6`, `TTL_MINUTES = 15`, `MAX_ATTEMPTS = 5`, `RESEND_SECONDS = 60`. Methods `isUsable()`, `attemptsLeft()` and `secondsUntilResend()`. Scope `usable()`. Factory states: `forPasswordReset()`, `forEmailChange(string $email)`, `expired()`, `used()`, `exhausted()`, `sentSecondsAgo(int)`.
- **Actions** (`app/Actions/Auth`, single-purpose invokable classes; they replace `app/Actions/Fortify/*`):
  - `IssueSession(User, string $deviceName): NewAccessToken`: `createToken($deviceName, ['*'], now()->addMinutes(config('sanctum.expiration')))`.
  - `IssueAuthCode(User, AuthCodePurpose, string $email): ?string`: generates `random_int(0, 999999)` zero-padded to 6 digits and runs the single `INSERT … ON CONFLICT (user_id, purpose) DO UPDATE … WHERE auth_codes.sent_at <= now() - interval '60 seconds'` from §2b. The upsert resets **every** column (email, hash, `failed_attempts = 0`, `used_at = NULL`, `sent_at`, `expires_at`), so a used or exhausted row becomes a fresh code. It returns the plain code (for the notification only), or `null` when 0 rows were affected (resend limit); callers turn `null` into `TooManyAttemptsException(seconds left)` or, for password reset, into silence.
  - `ConsumeAuthCode(User, AuthCodePurpose, string $code, Closure $onSuccess): AuthCodeCheck`: implements §2b. Inside `DB::transaction` it locks the `(user_id, purpose)` row `FOR UPDATE`, compares the HMAC, runs the guarded increment (`… RETURNING failed_attempts`) or the guarded consume (exactly 1 row required), and on success runs `$onSuccess($row)` in the same transaction. The closure **returns** an `AuthCodeCheck` result object (`status`, `attemptsLeft`) instead of throwing, so the increment commits; the calling Action throws `InvalidAuthCodeException` only after the transaction has returned.
  - `RegisterUser(array $validated, string $deviceName): NewAccessToken`: in a transaction, creates the user with `terms_version = config('auth.terms_version')` and `terms_accepted_at = now()`, issues a code (`IssueAuthCode`, target = email) and a session. The notification is sent after commit.
  - `SignIn(string $email, string $password, string $ip, string $deviceName): array{User, NewAccessToken}`: `RateLimiter` key `sha1(email|ip)`. If `tooManyAttempts(key, 5)`, it throws `TooManyAttemptsException(availableIn)`. If the credentials do not match (`Hash::check`, also run against a dummy hash when the email is unknown to keep timing similar), it calls `hit(key, 60)` and throws `ValidationException` on `email` with `auth.failed`. On success it calls `clear(key)` and issues a session (AC-6 to AC-8).
  - `SendVerificationCode(User)`: resends to the target of the current `email_verification` row, or to the user's email if they are unverified and have no row. Throws `NothingToVerifyException` (409) when the user is verified and has no pending change (AC-22).
  - `VerifyEmail(User, string $code): User`: calls `ConsumeAuthCode(EmailVerification)`. In a transaction it re-checks that the target email is not taken by another user (otherwise a 422 on `email`), then sets `email = target` and `email_verified_at = now()` (AC-19, AC-34).
  - `ChangeEmail(User, string $newEmail)`: if the user is **unverified**, it replaces `email` at once and issues a new code to the new address (AC-25). If **verified**, it keeps `email`, issues a code to the new address and notifies the old address with `EmailChangeRequestedNotification` (AC-33).
  - `SendPasswordResetCode(string $email)`: silently does nothing if no user has that email or the last reset code was sent under 60 s ago. Otherwise it issues a code and notifies (AC-26, AC-30).
  - `ResetPassword(string $email, string $code, string $password, string $deviceName): NewAccessToken`: a missing user is reported as `InvalidAuthCodeException('expired')`, the same as a dead code, so nothing is revealed. Then it calls `ConsumeAuthCode(PasswordReset)` and, in a transaction, sets the password, deletes **all** tokens, sets `email_verified_at` if null and issues a new session (AC-27).
  - `ChangePassword(User, PersonalAccessToken $current, string $password)`: saves the password and deletes every token except `$current` (AC-36).
  - `DeleteAccount(User)`: in a transaction, explicitly deletes the user's tokens and then the user. FK cascades remove `auth_codes` and, later, all spec 001–003 rows. The `users_delete_tokens` trigger (§2) is a second guarantee for tokens and for any deletion outside this Action. After commit it runs `Storage::disk('local')->deleteDirectory("users/{id}")` (AC-39).
  - Trivial operations stay in controllers: logout (`currentAccessToken()->delete()`) and the name update (`$user->update($validated)`).
- **Validation** (`app/Concerns`): `PasswordValidationRules::passwordRules()` becomes `['required','string', Password::default()]`, and a new `passwordConfirmationRules()` returns `['required','same:password']`, which is put on **`password_confirmation`**, not `confirmed` on `password`. Laravel's `confirmed` reports the error on `password`, but R12 and the UX notes require it on the confirmation field. `ProfileValidationRules::emailRules()` becomes `['required','string','email','ascii','max:254', unique]`, so every stored address passes the DB CHECK and `lower()` agrees with PHP regardless of the DB locale. Non-ASCII (internationalised) addresses are therefore refused in v1. A new trait `NormalizesEmail` for Form Requests trims and lowercases `email` in `prepareForValidation()` (AC-5).
- **Password rules (R5):** `AppServiceProvider` sets `Password::defaults(fn () => Password::min(8)->max(128)->uncompromised())` in **every** environment, replacing the production-only min-12/mixed-case rule that contradicts R5. `uncompromised()` uses the k-anonymity range API, so only the first 5 hex characters of the SHA-1 hash leave the server. `tests/TestCase.php` calls `Http::preventStrayRequests()` and fakes `api.pwnedpasswords.com/range/*` with an empty body by default. Tests that need a breached password fake a matching suffix.
- **Policies / gates:** none. Every endpoint acts on `$request->user()` (AC-43). Rejected alternative: `UserPolicy` with `/users/{user}` routes, which would add an attack surface without any use.
- **Middleware**
  - `App\Http\Middleware\EnsureEmailIsVerified`, registered as the `verified` alias in `bootstrap/app.php` (it replaces the framework alias). It returns `403 {"message": __('auth.unverified'), "code": "email_unverified"}` as JSON. The framework version redirects to `verification.notice` when `Accept: application/json` is missing, which would cause a 500 in an API-only app (AC-23).
  - Named rate limiter `auth-guest` (10 per minute per IP) in `AppServiceProvider`, applied to register, forgot-password and reset-password. This is hardening against email bombing and code spraying across addresses. It is not an AC.
- **Exceptions** (`app/Exceptions/Auth`, rendered in `bootstrap/app.php` → `withExceptions()->render(...)`):
  - `InvalidAuthCodeException(string $status, ?int $attemptsLeft)` → 422 (shape in §4).
  - `TooManyAttemptsException(int $retryAfter)` → 429 `{message, retry_after}` plus a `Retry-After` header.
  - `NothingToVerifyException` → 409 `{message, code: "nothing_to_verify"}`.
- **Events / jobs / notifications** (`app/Notifications/Auth`, all `ShouldQueue` + **`ShouldBeEncrypted`**, so the plain code is encrypted in the `jobs` table, plus `afterCommit()`; mail only; Italian; they name the app, contain no link that signs anyone in, and say what to do if the person did not ask, per R11):
  - `VerificationCodeNotification(string $code)`: sent to the target address via `Notification::route('mail', $email)`.
  - `PasswordResetCodeNotification(string $code)`.
  - `EmailChangeRequestedNotification(string $newEmail)`: sent to the old address (AC-33).
  - Schedule `sanctum:prune-expired --hours=24` daily in `routes/console.php` (housekeeping; expired tokens are already refused).
- **Config**
  - `config/sanctum.php`: `'guard' => []` (bearer tokens only, no cookie sessions) and `'expiration' => (int) env('SANCTUM_EXPIRATION', 60 * 24 * 30)`.
  - `config/auth.php`: `'terms_version' => env('AUTH_TERMS_VERSION', '2026-12-07')`.
  - `.env.example`: `APP_LOCALE=it`, `APP_FALLBACK_LOCALE=it`, `APP_FAKER_LOCALE=it_IT`, `AUTH_TERMS_VERSION=…`.
  - `lang/it/{validation,auth,passwords}.php` and `lang/it.json`, translated by hand (R13). Tests assert on `__('key')`, not on literal strings.
  - `bootstrap/app.php`: remove `web:` and delete `routes/web.php`. Rewrite the header comment in `routes/api.php`.

### 3a. Contract provided to specs 001–003
- **Routes:** every 001–003 endpoint goes inside the `Route::middleware(['auth:sanctum', 'verified'])` group in `routes/api.php` under `v1.`. Guests get `401 {"message": "Unauthenticated."}` (AC-11), and Unverified Users get `403 {"code": "email_unverified"}` (AC-23, spec 002 AC-7).
- **Data ownership:** every user-owned table has `user_id` → `constrained()->cascadeOnDelete()` (AC-39, AC-42). Shared tables (Reference prices) have **no** FK to users, or `nullOnDelete` (AC-40). User-scoped columns on `users`, such as spec 002 AC-50's consent, disappear with the row.
- **Files:** spec 002 stores original files on the private `local` disk under `users/{user_id}/…`. `DeleteAccount` removes that directory. Spec 002's plan must keep this prefix.
- **Tests:** each of 001–003 adds its own rows to `DeleteAccountTest` (AC-39/AC-40) when it adds user data.
- **Mobile:** 001–003 screens go in `mobile/src/app/(app)/…`. They are guarded automatically, and 401/403 handling is global.

## 4. API contract (`/api/v1`)
All requests and responses are JSON. Validation errors use Laravel's 422 shape `{message, errors: {field: [msg]}}`. All messages are in Italian. Emails are trimmed and lowercased before validation (AC-5). `device_name` is a required string of at most 255 characters (the device model).

| Method | URI | Name | Middleware | Controller@action | Request fields | Response (Resource) | Errors | ACs |
|---|---|---|---|---|---|---|---|---|
| POST | /auth/register | v1.auth.register | throttle:auth-guest | Auth\RegisteredUserController@store | name, email, password, password_confirmation, terms_accepted (accepted), device_name | 201 `NewSessionResource` | 422 (+`email_taken: true` when the email is already registered), 429 | 1–5, 42 |
| POST | /auth/login | v1.auth.login | — (limiter inside `SignIn`) | Auth\SessionController@store | email, password, device_name | 200 `NewSessionResource` | 422 `errors.email = auth.failed` (same for unknown email and wrong password), 429 `{retry_after}` | 5–10 |
| POST | /auth/logout | v1.auth.logout | auth:sanctum | Auth\SessionController@destroy | — | 204 | 401 | 16, 17 |
| POST | /auth/forgot-password | v1.auth.password.forgot | throttle:auth-guest | Auth\PasswordResetCodeController@store | email | 202 `{message: passwords.sent_if_exists}` (always the same) | 422 (missing or invalid email format only), 429 (IP limiter) | 5, 26, 30 |
| POST | /auth/reset-password | v1.auth.password.reset | throttle:auth-guest | Auth\NewPasswordController@store | email, code (6 digits), password, password_confirmation, device_name | 200 `NewSessionResource` | 422 password field errors (code untouched, AC-29), or 422 code error (below); 429 | 27–29 |
| GET | /me | v1.me.show | auth:sanctum | ProfileController@show | — | 200 `UserResource` | 401 | 11, 12, 24, 31 |
| PATCH | /me | v1.me.update | auth:sanctum, **verified** | ProfileController@update | name | 200 `UserResource` | 401, 403 `email_unverified`, 422 | 23, 32 |
| DELETE | /me | v1.me.destroy | auth:sanctum | ProfileController@destroy | current_password | 204 | 401, 422 `errors.current_password` | 38–42 |
| PUT | /me/email | v1.me.email.update | auth:sanctum | EmailController@update | email, current_password | 200 `UserResource` (unverified: new `email`; verified: `pending_email`) | 401, 422 per field | 25, 33, 35 |
| PUT | /me/password | v1.me.password.update | auth:sanctum, **verified** | PasswordController@update | current_password, password, password_confirmation | 204 | 401, 403, 422 | 36, 37 |
| POST | /email/verification-code | v1.email.verification-code.store | auth:sanctum | EmailVerificationCodeController@store | — | 202 `{message, resend_available_in: 60}` | 401, 409 `nothing_to_verify`, 429 `{retry_after}` | 18, 22, 34 |
| POST | /email/verify | v1.email.verify | auth:sanctum | EmailVerificationController@store | code | 200 `UserResource` | 401, 422 code error, 422 `errors.email` if the new address was taken meanwhile | 19–21, 34 |

**Verified email requirement:** only `PATCH /me` and `PUT /me/password` in this spec, plus every endpoint of specs 001–003. The other `auth:sanctum` endpoints stay open to Unverified Users because the Verify email screen needs them (AC-24): `GET /me`, `DELETE /me`, `PUT /me/email`, the two `/email/*` endpoints and logout.

Controllers live in `app/Http/Controllers/Api/V1` (auth ones in `Auth/`). Form Requests live in `app/Http/Requests/Api/V1/…` (`RegisterRequest`, `LoginRequest`, `ForgotPasswordRequest`, `ResetPasswordRequest`, `UpdateProfileRequest`, `ChangeEmailRequest`, `ChangePasswordRequest`, `DeleteAccountRequest`, `VerifyEmailRequest`). `current_password` uses the `current_password:sanctum` rule.

```jsonc
// UserResource (wrapped in "data")
{ "data": {
  "id": 1,
  "name": "Mario Rossi",
  "email": "mario.rossi@example.it",
  "email_verified": true,
  "email_verified_at": "2026-12-07T10:00:00+00:00",   // null while unverified
  "pending_email": null,                               // "new@example.it" during an email change (AC-33)
  "created_at": "2026-12-07T09:58:00+00:00"
} }

// NewSessionResource (register, login, reset-password), wrapping NewAccessToken + user
{ "data": {
  "token": "12|plain-text-token",
  "expires_at": "2027-01-06T10:00:00+00:00",
  "user": { /* UserResource fields */ }
} }

// 422 code error (InvalidAuthCodeException): standard shape plus two keys
{ "message": "Il codice non è corretto.",
  "errors": { "code": ["Il codice non è corretto. Tentativi rimasti: 3."] },
  "code_status": "invalid",        // invalid | exhausted (5th wrong attempt) | expired (expired, used, replaced, none)
  "attempts_left": 3 }             // null unless code_status = invalid

// 422 registration with a taken email (AC-3): RegisterRequest::failedValidation adds the flag
{ "message": "…", "errors": { "email": ["Questa email è già registrata."] }, "email_taken": true }

// 429 (sign-in throttle, resend too early)
{ "message": "Troppi tentativi. Riprova tra 42 secondi.", "retry_after": 42 }

// 403 unverified (custom verified middleware)
{ "message": "Devi verificare il tuo indirizzo email.", "code": "email_unverified" }

// 401 (missing, expired, revoked or deleted-account token): framework default
{ "message": "Unauthenticated." }
```

## 5. Mobile app (`mobile/`)
Conventional choices, each with a short reason:
- **Plain `fetch` client** (existing `src/api/client.ts`), extended rather than replaced with axios. It is already typed and tested, and adding one hook point for 401s is simpler than learning interceptors.
- **React context + TanStack Query for auth.** This is the pattern in Expo Router's authentication guide (`SessionProvider` / `useSession`). The token is client state (context) and the user is server state (`useMe`).
- **`Stack.Protected` guards** (Expo Router, documented for SDK 58): the root layout declares which route groups exist for which auth state. When the state changes, the router redirects and drops history automatically, so no manual `router.replace` calls are scattered around.
- **Forms use `useState` plus server-side validation**, with no react-hook-form or zod. The forms have 1 to 5 fields, the server is the source of truth for every rule (R5 needs the breach check anyway), and 422 field errors map directly to fields.
- **Strings** go in `src/i18n/it.ts`, a plain typed object (Italian only, R13). No i18n library.

**Files outside `src/app`:**
- `src/api/client.ts` (extended): reads the token from `tokenStore` when `token` is not passed; `setUnauthenticatedHandler(fn)` is called on a 401 **only if a token was sent**; a network failure becomes `ApiError(status 0)` with `isNetworkError`; `ApiError` gains `data` (raw body), `retryAfter`, `codeStatus`, `attemptsLeft` and `emailTaken` getters.
- `src/api/types.ts`: `User`, `NewSession`, `CodeStatus`, `CodeErrorBody`, `ThrottleBody` (mirrors §4).
- `src/api/auth.ts`: one typed function per endpoint (`register`, `login`, `logout`, `forgotPassword`, `resetPassword`, `getMe`, `updateName`, `changeEmail`, `changePassword`, `deleteAccount`, `sendVerificationCode`, `verifyEmail`).
- `src/auth/tokenStore.ts`: `expo-secure-store` `getItemAsync`, `setItemAsync` and `deleteItemAsync` (verified in the SDK 58 docs), key `auth.token`, with an in-memory copy so the client does not read the keychain on every request.
- `src/auth/SessionProvider.tsx`: exports `useSession()` → `{ status: 'loading'|'guest'|'unverified'|'verified'|'offline-unknown', user, notice: 'session-ended'|'account-deleted'|null, signIn(session), signOut(), endSession(notice) }`. `signOut()` calls `logout` only when online, ignores its failure, and always deletes the token and clears the query cache (AC-16, AC-46). The 401 handler calls `endSession('session-ended')` (AC-13). `offline-unknown` means a token is held but `/me` could not be reached at start-up. The `(app)` shell is shown with the offline banner and no data, and the guards resolve when the connection returns.
- `src/auth/hooks.ts`: `useMe()` (query `['me']`) and one `useMutation` per action (`useLogin`, `useRegister`, …). Success handlers call `signIn` or update the `['me']` cache.
- `src/auth/SplashScreenController.tsx`: `SplashScreen.preventAutoHideAsync()` / `hide()` from `expo-router`, while `status === 'loading'`.
- `src/network/online.ts` + `useIsOnline()`: TanStack `onlineManager.setEventListener` fed by `expo-network` `addNetworkStateListener` (online = `isConnected && isInternetReachable !== false`). Queries pause offline and refetch on reconnect (AC-45).
- `src/components/`: `OfflineBanner`, `TextField` (visible label, error text with `accessibilityLiveRegion="polite"` plus `AccessibilityInfo.announceForAccessibility`, never colour-only), `PasswordField` (show/hide toggle; `autoComplete` `current-password` or `new-password`, `textContentType` `password` or `newPassword`), `PasswordRulesHint`, `CodeField` (`keyboardType="number-pad"`, `autoComplete="one-time-code"`, `textContentType="oneTimeCode"`, `maxLength={6}`; paste works natively), `ConsentCheckbox` (`Pressable` with `accessibilityRole="checkbox"`; Terms and Privacy links open with the already installed `expo-web-browser`), `SubmitButton` (disabled while pending **or offline**, with the reason shown), `FormMessage`.
- `src/hooks/useCountdown.ts`: resend countdown (AC-22).
- `src/config/legal.ts`: `EXPO_PUBLIC_TERMS_URL` and `EXPO_PUBLIC_PRIVACY_URL` (added to `mobile/.env.example`).
- Device name: `Device.modelName ?? 'mobile'` from the installed `expo-device`. `deviceName` is not used because it can contain the owner's name (personal data).

**Route tree and guards** (root `_layout.tsx`: `QueryClientProvider` → `SessionProvider` → `SplashScreenController` + `OfflineBanner` + `Stack`):
```tsx
<Stack.Protected guard={status === 'guest'}>        <Stack.Screen name="(auth)" />        </Stack.Protected>
<Stack.Protected guard={status === 'unverified'}>   <Stack.Screen name="verify-email" />  </Stack.Protected>
<Stack.Protected guard={status === 'verified' || status === 'offline-unknown'}> <Stack.Screen name="(app)" /> </Stack.Protected>
<Stack.Protected guard={status === 'unverified' || status === 'verified'}>
  <Stack.Screen name="change-email" /> <Stack.Screen name="delete-account" />
</Stack.Protected>
```
QueryClient defaults: `retry` disabled for `ApiError` with a status below 500. A 403 `email_unverified` invalidates `['me']`, so the guard moves the user to Verify email (AC-23).

| Screen (expo-router path) | Hooks / API calls | States (loading/empty/error/success) | Native APIs | ACs |
|---|---|---|---|---|
| `src/app/(auth)/login.tsx` | `useLogin` | loading (button disabled); 422 "Email o password non corretti"; 429 "riprova tra N s"; notice banner *session ended* / *account deleted*; success → guard redirects; offline disabled | secure-store (via `signIn`), expo-device | 6, 7, 8, 13, 15, 39 |
| `src/app/(auth)/register.tsx` | `useRegister` | loading; per-field 422 (mismatch on confirmation); `email_taken` → message + "Accedi" / "Password dimenticata?" links; success → Verify email | expo-web-browser (Terms/Privacy) | 1, 2, 3 |
| `src/app/(auth)/forgot-password.tsx` | `useForgotPassword` | loading; 422 format; success → fixed message and navigate to reset-password with `email` param | — | 26, 30 |
| `src/app/(auth)/reset-password.tsx` | `useResetPassword`, `useForgotPassword` (new code) | loading; field errors; code error with attempts left; `exhausted`/`expired` → "Invia un nuovo codice"; success → signed in | — | 27, 28, 29 |
| `src/app/verify-email.tsx` | `useMe`, `useVerifyEmail`, `useSendVerificationCode`, `signOut` | shows `user.email`; loading; attempts left; expired → resend; 429 countdown; actions Change email, Sign out, Delete account; success → home | — | 19–22, 24 |
| `src/app/change-email.tsx` | `useChangeEmail` | loading; per-field errors; success unverified → back to Verify email with the new address; success verified → `(app)/profile/confirm-email` | — | 25, 33, 35 |
| `src/app/delete-account.tsx` | `useDeleteAccount` | explanation list (account, Receipts with files, Personal reference prices, Overrides, Learned prices; permanent); password; destructive button; 422 wrong password; success → `endSession('account-deleted')` | — | 38, 39, 41 |
| `src/app/(app)/index.tsx` (home, moved from `src/app/index.tsx`) | — | placeholder plus link to Profile; empty offline | — | 6, 12 |
| `src/app/(app)/profile/index.tsx` | `useMe`, `useUpdateName`, `signOut` | loading skeleton; error + retry; name edit inline with 422; pending email notice + "Inserisci codice"; actions | — | 16, 31, 32, 46 |
| `src/app/(app)/profile/confirm-email.tsx` | `useVerifyEmail`, `useSendVerificationCode` | same code states as Verify email; success → Profile with the new email | — | 34 |
| `src/app/(app)/profile/change-password.tsx` | `useChangePassword` | loading; field errors (mismatch on confirmation); success → Profile with a confirmation | — | 36, 37 |

- **New Expo packages** (installed with `npx expo install`, **need the user's approval**):
  - `expo-network`: offline detection (`addNetworkStateListener`, `useNetworkState`, checked in the SDK 58 docs). It is a first-party Expo module that ships in Expo Go, so it is preferred over `@react-native-community/netinfo` (rejected: third-party, same capability). It also connects to TanStack's `onlineManager`.

## 6. Test strategy
Backend tests live in `tests/Feature/Api/V1/Auth/` unless stated otherwise. Use `RefreshDatabase`, `Notification::fake()`, `Storage::fake('local')`, `$this->travel()`, and real tokens via `createToken()` + `withToken()` wherever token identity matters (`Sanctum::actingAs` uses a `TransientToken`, which cannot be revoked). Call `$this->app['auth']->forgetGuards()` between requests with different tokens in one test. Mobile tests live outside `src/app` (Expo Router rule) in `mobile/src/__tests__/…` or next to the module, with the API functions mocked. Routing tests use `renderRouter` from `expo-router/testing-library`.

| AC | Test (PHPUnit Class::method or Jest file › name) | Layer | Type |
|---|---|---|---|
| AC-1 | `RegisterTest::test_ac1_guest_registers_as_unverified_user_with_token_and_verification_code` · `__tests__/screens/register.test.tsx › AC-1 stores the session and shows Verify email` | api · mobile | feature · component |
| AC-2 | `RegisterTest::test_ac2_invalid_registration_is_rejected_per_field` (data provider: empty name, 256-char name, bad email, 7- and 129-char password, breached password, mismatch on `password_confirmation`, missing terms; asserts no user and no notification) · `register.test.tsx › AC-2 shows an error next to each invalid field` | api · mobile | feature · component |
| AC-3 | `RegisterTest::test_ac3_taken_email_is_rejected_with_email_taken_flag` · `register.test.tsx › AC-3 offers Sign in and Forgot password` | api · mobile | feature · component |
| AC-4 | `RegisterTest::test_ac4_terms_version_and_acceptance_time_are_recorded` | api | feature |
| AC-5 | `EmailNormalisationTest::test_ac5_register_stores_trimmed_lowercase_email`, `…_login_matches_mixed_case_email`, `…_forgot_password_matches_mixed_case_email`, `…_change_email_is_normalised`, `…_mixed_case_duplicate_is_rejected` · `tests/Unit/UserEmailMutatorTest::test_ac5_email_is_stored_normalised` | api | feature · unit |
| AC-6 | `LoginTest::test_ac6_verified_user_signs_in_with_new_token`, `…_unverified_user_signs_in_with_email_verified_false` · `__tests__/navigation.test.tsx › AC-6 routes to home or Verify email after sign-in` | api · mobile | feature · component |
| AC-7 | `LoginTest::test_ac7_unknown_email_and_wrong_password_get_identical_error_and_no_token` · `login.test.tsx › AC-7 shows Email or password is incorrect` | api · mobile | feature · component |
| AC-8 | `LoginTest::test_ac8_five_failures_block_same_email_and_ip_even_with_correct_password`, `…_block_lifts_after_a_minute`, `…_other_ip_is_not_blocked` · `login.test.tsx › AC-8 shows how long to wait on 429` | api · mobile | feature · component |
| AC-9 | `LoginTest::test_ac9_signing_in_on_a_second_device_keeps_the_first_session` | api | feature |
| AC-10 | `LoginTest::test_ac10_password_alone_signs_in_and_no_two_factor_passkey_or_social_routes_exist` | api | feature |
| AC-11 | `SessionTest::test_ac11_authenticated_endpoints_refuse_requests_without_token` (data provider over every `auth:sanctum` route; JSON 401, no data) · `src/api/client.test.ts › AC-11 a 401 on a request with a token calls the unauthenticated handler` | api · mobile | feature · unit |
| AC-12 | `SessionTest::test_ac12_valid_token_returns_the_user` · `navigation.test.tsx › AC-12 a stored valid token opens home, or Verify email if unverified` | api · mobile | feature · component |
| AC-13 | `__tests__/auth/SessionProvider.test.tsx › AC-13 a refused token is deleted and Login shows session ended` (server refusals covered by AC-14/AC-17) | mobile | component |
| AC-14 | `SessionTest::test_ac14_token_is_refused_30_days_after_sign_in_even_if_used_daily`, `…_token_expires_at_is_30_days_after_creation` | api | feature |
| AC-15 | `login.test.tsx › AC-15 shows Sign in, Create account and Forgot password` · `navigation.test.tsx › AC-15 a Guest lands on Login` | mobile | component |
| AC-16 | `LogoutTest::test_ac16_logout_revokes_only_the_current_token` · `__tests__/screens/profile.test.tsx › AC-16 Sign out forgets the token and shows Login` | api · mobile | feature · component |
| AC-17 | `LogoutTest::test_ac17_revoked_token_is_refused` | api | feature |
| AC-18 | `EmailVerificationTest::test_ac18_code_has_6_digits_expires_in_15_minutes_and_replaces_the_previous_one`, `…_r11_code_emails_are_italian_without_sign_in_links`, `…_used_code_then_new_request_gives_a_working_code` (upsert resets every column) · `tests/Feature/Models/AuthCodeTest::test_ac18_code_is_stored_hashed` | api | feature · unit |
| AC-19 | `EmailVerificationTest::test_ac19_correct_code_verifies_the_email` · `verify-email.test.tsx › AC-19 a correct code shows home` | api · mobile | feature · component |
| AC-20 | `EmailVerificationTest::test_ac20_wrong_code_reports_attempts_left_and_fifth_failure_kills_the_code`, `…_failed_attempt_is_committed_despite_the_422` · `tests/Feature/Actions/ConsumeAuthCodeTest::test_ac20_guarded_increment_never_exceeds_five_and_used_code_cannot_be_consumed_twice` · `verify-email.test.tsx › AC-20 shows attempts left` | api · mobile | feature · component |
| AC-21 | `EmailVerificationTest::test_ac21_expired_used_or_replaced_code_is_no_longer_valid` · `verify-email.test.tsx › AC-21 offers to send a new code` | api · mobile | feature · component |
| AC-22 | `EmailVerificationTest::test_ac22_resend_sends_a_new_code`, `…_resend_within_60_seconds_returns_429_and_sends_nothing` (the conditional upsert affects 0 rows) · `verify-email.test.tsx › AC-22 shows the countdown` | api · mobile | feature · component |
| AC-23 | `VerifiedAccessTest::test_ac23_unverified_user_gets_json_403_on_verified_routes` (PATCH /me, PUT /me/password, plus a test-only `auth:sanctum,verified` route standing in for specs 001–003) · `navigation.test.tsx › AC-23 an unverified user only reaches Verify email` | api · mobile | feature · component |
| AC-24 | `VerifiedAccessTest::test_ac24_unverified_user_can_use_verify_screen_endpoints` · `verify-email.test.tsx › AC-24 shows the address and all actions` | api · mobile | feature · component |
| AC-25 | `ChangeEmailTest::test_ac25_unverified_user_correction_replaces_email_and_sends_a_new_code`, `…_invalid_or_taken_correction_keeps_the_current_email` · `change-email.test.tsx › AC-25 returns to Verify email with the new address` | api · mobile | feature · component |
| AC-26 | `ForgotPasswordTest::test_ac26_same_response_for_known_and_unknown_email_and_code_only_to_known` · `forgot-password.test.tsx › AC-26 shows the neutral message` | api · mobile | feature · component |
| AC-27 | `ResetPasswordTest::test_ac27_valid_code_sets_password_ends_all_sessions_verifies_email_and_signs_in` · `reset-password.test.tsx › AC-27 signs in after reset` | api · mobile | feature · component |
| AC-28 | `ResetPasswordTest::test_ac28_wrong_code_counts_attempts`, `…_expired_used_or_exhausted_code_is_refused` · `reset-password.test.tsx › AC-28 offers a new code` | api · mobile | feature · component |
| AC-29 | `ResetPasswordTest::test_ac29_invalid_new_password_keeps_password_and_code_without_counting_an_attempt` · `reset-password.test.tsx › AC-29 shows mismatch on the confirmation field` | api · mobile | feature · component |
| AC-30 | `ForgotPasswordTest::test_ac30_second_request_within_60_seconds_sends_nothing_and_same_message` | api | feature |
| AC-31 | `ProfileTest::test_ac31_me_returns_name_and_email` · `profile.test.tsx › AC-31 shows name, email and actions` | api · mobile | feature · component |
| AC-32 | `ProfileTest::test_ac32_valid_name_is_saved`, `…_empty_or_too_long_name_is_rejected` · `profile.test.tsx › AC-32 shows the name error` | api · mobile | feature · component |
| AC-33 | `ChangeEmailTest::test_ac33_verified_user_change_sends_code_to_new_and_notice_to_old_and_keeps_old_for_sign_in` · `change-email.test.tsx › AC-33 goes to confirm-email` | api · mobile | feature · component |
| AC-34 | `ChangeEmailTest::test_ac34_code_replaces_email_and_keeps_it_verified`, `…_wrong_and_expired_codes_follow_ac20_to_ac22`, `…_new_address_taken_meanwhile_is_rejected` · `confirm-email.test.tsx › AC-34 shows the new address after confirmation` | api · mobile | feature · component |
| AC-35 | `ChangeEmailTest::test_ac35_wrong_password_invalid_or_taken_email_is_rejected_and_sends_nothing` · `change-email.test.tsx › AC-35 shows field errors` | api · mobile | feature · component |
| AC-36 | `ChangePasswordTest::test_ac36_password_changes_and_only_other_sessions_end` · `change-password.test.tsx › AC-36 returns to Profile` | api · mobile | feature · component |
| AC-37 | `ChangePasswordTest::test_ac37_invalid_input_changes_nothing_and_ends_no_session` (data provider) · `change-password.test.tsx › AC-37 shows mismatch on the confirmation field` | api · mobile | feature · component |
| AC-38 | `delete-account.test.tsx › AC-38 explains what is deleted and asks for the password` | mobile | component |
| AC-39 | `DeleteAccountTest::test_ac39_correct_password_deletes_user_sessions_codes_and_files` (asserts no `personal_access_tokens` and no `auth_codes` rows remain for the user), `…_trigger_removes_tokens_when_a_user_row_is_deleted_directly` · `delete-account.test.tsx › AC-39 shows Login with account deleted` | api · mobile | feature · component |
| AC-40 | `DeleteAccountTest::test_ac40_other_users_data_and_files_are_unchanged` (specs 001–003 extend it with shared Reference prices) | api | feature |
| AC-41 | `DeleteAccountTest::test_ac41_wrong_password_deletes_nothing` · `delete-account.test.tsx › AC-41 shows the password error` | api · mobile | feature · component |
| AC-42 | `DeleteAccountTest::test_ac42_email_of_deleted_account_registers_as_a_fresh_user` | api | feature |
| AC-43 | `AuthorizationTest::test_ac43_no_endpoint_addresses_another_user` (`/api/v1/users/{id}` routes return 404; A's logout, password change and deletion leave B's tokens and row intact) | api | feature |
| AC-44 | `__tests__/offline.test.tsx › AC-44 shows the offline banner and disables actions without clearing the token` | mobile | component |
| AC-45 | `offline.test.tsx › AC-45 hides the banner and re-enables actions on reconnect` | mobile | component |
| AC-46 | `SessionProvider.test.tsx › AC-46 sign-out while offline clears the token without calling the API` (server end covered by AC-14) | mobile | component |

## 7. Risks, trade-offs, alternatives considered
- **Breach check fails open.** `NotPwnedVerifier` treats a network error as "not breached" and calls `report()`. This is acceptable: R5 is best-effort, and blocking registration whenever the HIBP API is down would be worse. Tests must fake HTTP (`preventStrayRequests`).
- **Code brute force:** 5 attempts per code and a 60 s resend limit allow about 7,200 guesses per address per day (≈0.7 % chance of guessing a reset code per day). The spec accepts this. The `auth-guest` IP limiter slows spraying further.
- **Attempt counting must survive the failed request, and concurrent submissions must not double-spend a code.** The row is locked `FOR UPDATE`, the transaction returns a result object instead of throwing, and the increment and consume statements are guarded (§2b). Tests assert `failed_attempts` after a 422 and that a used code followed by a new request yields a working new code.
- **Queued notifications after deletion:** a code or notice queued just before an account is deleted can still be delivered to that address, because notifications are routed to the address and do not reload the user. This is accepted: the mail contains only a now-dead code and no personal data beyond the address.
- **ASCII-only email addresses** in v1 (§3 Validation). Internationalised addresses are rare in Italy; supporting them later means agreeing on a collation-independent lowercase rule.
- **Trigger and morph class:** the token trigger matches `tokenable_type = 'App\Models\User'`. Adding a morph map later requires a migration that updates the trigger.
- **Email change race:** the new address is not reserved until confirmation. `VerifyEmail` re-checks uniqueness, and the DB unique index is the final guard.
- **Offline start-up with a token** (`offline-unknown`): the app shows the `(app)` shell with no data until `/me` succeeds, so an Unverified User can briefly see the empty home while offline. This is accepted because no data or action is available offline anyway (AC-44).
- **Terms URLs** come from the mobile env and the version from the backend config, so the Operator must update both together and **must host the Terms and Privacy Policy somewhere public** (a precondition outside this spec).
- **Interpretation:** `PUT /me/email` requires `current_password` for Unverified Users too (AC-25 does not mention it, but R10 says changing the email requires the current password). Confirmed by the user on 2026-12-07: the current password is required for the correction too.
- **The 403 `email_unverified` code is deliberately not `verified`'s default text**, so the app can branch on a stable code rather than on Italian text.
- **Stale project docs:** after T1, `CLAUDE.md` still says "Fortify (actions only, its routes are disabled)" and "`routes/web.php` only holds links opened from emails". The user must update those lines (agents may not edit CLAUDE.md). `.claude/skills/fortify-development` also becomes obsolete.
- **Rejected alternatives**
  - Keeping Fortify for its contracts and login limiter: its pipelines assume session guards and broker links, so we would use only two interfaces and one limiter while it keeps advertising 2FA and passkeys.
  - Laravel's password broker plus `password_reset_tokens` with 6-digit tokens: it has no attempt counter, and a 64-char token is hashed with bcrypt per request.
  - Signed email links for verification: rejected by the spec (Q1).
  - Separate tables for verification and reset codes: identical columns and rules, so one table with `purpose` is simpler.
  - A `pending_email` column on `users`: duplicates `auth_codes.email`.
  - Unique index on `lower(email)`: stored values are already normalised and CHECK-enforced, so the plain unique index suffices.
  - Sliding token renewal: forbidden by R1.
  - Sanctum SPA cookie auth: there is no web client.
  - `@react-native-community/netinfo`: see §5.
  - axios: `fetch` is already wrapped and tested.
  - react-hook-form/zod: unnecessary for forms this small.
  - laravel-lang packages for Italian: a new dependency for about four files.
  - Bcrypt for code hashes: pointless against a 10⁶ keyspace, so a keyed HMAC is used.

## 8. Rollout
- Pre-launch, no production users: no feature flag. The migrations are small, and the users backfill only touches development data.
- **Order:** T1 (if approved; its migration then has the earliest timestamp) → `update_users_for_mobile_auth` and `create_auth_codes_table` (T3) → the other API slices, with the token trigger in T13 → `npx expo install expo-network` (if approved) → the mobile slices. T3 does not depend on T1: it converts `two_factor_confirmed_at` only if the column still exists, so T1 can also be approved later and simply get a later timestamp.
- **Ops:** the queue worker must run (`php artisan queue:work`) for code emails to arrive within 1 minute. The scheduler runs `sanctum:prune-expired` daily. Set `AUTH_TERMS_VERSION`, `APP_LOCALE=it` and real SMTP in production. Set `EXPO_PUBLIC_TERMS_URL` and `EXPO_PUBLIC_PRIVACY_URL` in `mobile/.env`.
- **Store review:** in-app deletion is reachable from both Profile and Verify email (Apple 5.1.1(v)).

## 9. Post-review changes (2026-12-08, after /spec-verify, see review.md)
Decided with the user: R7 wins over showing attempts left on reset; the Verification code limit stays per User (R2 updated); S4 included. Spec changelog 2026-12-08.
- **B1, pending email change (AC-34):** a pending change is the `email_verification` `auth_codes` row with `used_at IS NULL` and `email <> users.email`, whatever its expiry or attempts. `User::pendingEmail()` and `SendVerificationCode` use that definition, so a resend after an expired or exhausted code goes to the new address (202), not 409. The change ends when the code is consumed, or when `PUT /me/email` replaces the row.
- **Reset code errors (AC-28, R7):** for `password_reset`, every code rejection (invalid, exhausted, expired, used, replaced, unknown email) returns the same 422: `{message, errors: {code: [auth.code_rejected]}, code_status: "rejected"}` with no `attempts_left`. Wrong attempts are still counted and the code stops after 5. Email verification keeps `invalid`/`exhausted`/`expired` with `attempts_left`. New key `auth.code_rejected` = "Il codice non è valido o è scaduto. Richiedi un nuovo codice." Mobile `CodeStatus` adds `'rejected'`.
- **Sign-in timing (R7):** the dummy hash used for unknown emails is not computed per request (PHP-FPM keeps no state between requests, so a static property is not enough): `Cache::rememberForever` keyed by the hashing driver and its cost. Unknown and known emails then both cost exactly one `Hash::check`.
- **Change email wait (AC-25, R2):** the app shows the 429 `retry_after` on Change email as "try again in N seconds" and disables submit until it elapses.
- **Server errors (UX):** every screen shows `strings.common.serverError` for a 5xx or an unexpected error; Create account handles the IP limiter's 429; a failed `/me` at start-up (other than offline or 401) shows a retry screen. The Delete account button uses a destructive style.
