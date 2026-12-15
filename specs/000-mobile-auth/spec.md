---
id: 000
title: Mobile app authentication
status: done                    # draft | approved | planned | in-progress | done | rejected
owner: TBD
created: 2026-12-07
updated: 2026-12-15
related: ["001", "002", "003", "004"]  # other spec ids
---

# Mobile app authentication

**Depends on:** none.
**Used by:** 001 (Reference prices), 002 (Grocery receipt extraction) and 003 (Learned prices). All three are only for a signed-in User with a verified email, and all three refuse Guests. Section 5.1 lists the terms this spec provides to them.

## 1. Problem & goal
The application is now a mobile app (iOS and Android) backed by an API. The mobile app is the only client, and there is no website to sign in on. Specs 001–003 assume a "User (authenticated, email verified)" and a "Guest" who is "sent to the login page", but nothing yet defines how a person gets an account, proves they own their email address, signs in on a phone, stays signed in, signs out, recovers a forgotten password or deletes their account.

The goal is a complete, self-service account lifecycle inside the mobile app: registration, sign-in, staying signed in across app restarts, sign-out, email verification, password reset, profile changes and account deletion. It must be safe against password guessing, must not reveal other people's accounts, and must meet App Store and Google Play rules (in-app account deletion) and GDPR basics (acceptance of the Terms and Privacy Policy, deletion of personal data).

Original idea (verbatim, Italian):
> "autenticazione per l'app mobile: registrazione, login con token, logout, verifica email e reset password, usata dalle spec 001-003"

## 2. Users & roles
- **Guest**: a person using the app without a valid Session. Can register, sign in and reset a password. Has no access to any feature of specs 001–003.
- **Unverified User**: a User with a valid Session whose email address is not verified yet. Can only use the Verify email screen: enter a Verification code, ask for a new one, correct their email address, sign out or delete their account (AC-24). Has no access to any feature of specs 001–003 (AC-23).
- **Verified User**: a User with a valid Session and a verified email address. This is the "User (authenticated, email verified)" of specs 001–003. Can use every feature, edit their own profile and delete their own account.
- **Operator**: the person who runs the application (glossary). Has no in-app role here and no screen for managing accounts.
- No admin role is introduced. Each User can only see and change their own account.

## 3. User stories
- **US-1** As a Guest, I want to create an account from the app with my email and a password, so that my receipts and prices are kept for me.
- **US-2** As a Guest, I want to sign in on my phone and stay signed in when I reopen the app, so that I do not type my password every time.
- **US-3** As a new User, I want to confirm my email address from inside the app, so that I can start using it quickly and can recover my account later.
- **US-4** As a Guest who forgot my password, I want to set a new one from the app using my email, so that I do not lose my data.
- **US-5** As a User, I want to sign out of the app on this phone, so that someone else using it cannot see my data.
- **US-6** As a User, I want to change my name, email address and password, so that my account stays correct and secure.
- **US-7** As a User, I want to delete my account and all my data from the app, so that I stay in control of my personal data.
- **US-8** As a User, I want the app to tell me clearly when I am offline or my session has ended, so that I know why something does not work.

## 4. Acceptance criteria

### Registration
- **AC-1** When a Guest registers with a name, a valid email address that no User has, a password that meets the password rules (R5), the same password typed again in the confirmation field (R12) and the confirmation that they meet the minimum age and accept the Terms and Privacy Policy (R8), the system shall create an Unverified User, start a Session on that device, send a Verification code to that email address and show the Verify email screen.
- **AC-2** If a Guest submits the registration with an empty name, a name longer than 255 characters, an email address that is empty or not valid, a password that breaks the password rules (R5), a password confirmation that does not match the password (R12), or without the age and Terms confirmation, then the system shall reject it, show a validation message for each invalid field, create no User and send no email.
- **AC-3** If a Guest registers with an email address that already belongs to a User (R4), then the system shall reject it with the message that this email is already registered, offer "Sign in" and "Forgot password?", and create no User.
- **AC-4** When a User is created, the system shall record the date and time at which the Terms and Privacy Policy were accepted and the version that was accepted.
- **AC-5** When an email address is entered anywhere in this feature (registration, sign-in, password reset, email change), the system shall ignore spaces before and after it and treat upper and lower case as the same, so that ` Mario.Rossi@Example.it` and `mario.rossi@example.it` refer to the same account (R4).

### Sign-in
- **AC-6** When a Guest signs in with an email address and password that match a User, the system shall start a new Session on that device and show the home screen if the User is a Verified User, or the Verify email screen if the User is an Unverified User.
- **AC-7** If a Guest signs in with an email address that belongs to no User, or with a wrong password, then the system shall reject the attempt with the same message "Email or password is incorrect" in both cases and start no Session.
- **AC-8** If 5 sign-in attempts for the same email address from the same network address have failed within 1 minute, then the system shall refuse further attempts for that email address from that network address until the minute has passed, even with the correct password, and shall show how long to wait. Sign-in for that email address from other network addresses shall not be blocked.
- **AC-9** When a User signs in on a second device, the system shall keep the User's Sessions on other devices active.
- **AC-10** The system shall accept only email address and password as a way to sign in. It shall not ask any User for a second factor and shall not accept a passkey or a social account, even for a User who has two-factor or passkey data from before.

### Guests and Sessions
- **AC-11** If a request for any feature that requires sign-in (including every feature of specs 001–003 and the profile in this spec) is made without a valid Session, then the system shall refuse it as "not signed in", return no data, and the app shall show the Login screen. This is what specs 001–003 mean by "redirect them to the login page".
- **AC-12** When the app starts and holds a Session that the system still accepts (less than 30 days after sign-in, AC-14), the app shall open the home screen (or the Verify email screen for an Unverified User) without asking for the email address or password.
- **AC-13** If the system refuses the Session that the app holds because it has ended (30 days passed since sign-in, signed out, ended by a password change or reset, or the account was deleted), then the app shall forget that Session and show the Login screen with the message "Your session has ended. Please sign in again."
- **AC-14** When 30 days have passed since a Session was started, the system shall end it, whether or not it has been used in the meantime, and the User shall have to sign in again (AC-13). Using a Session shall not extend its lifetime.
- **AC-15** When a Guest opens the app, the app shall show the Login screen with the actions "Sign in", "Create account" and "Forgot password?".

### Sign-out
- **AC-16** When a User signs out, the system shall end the Session of that device only, and the app shall forget it and show the Login screen. The User's Sessions on other devices shall stay active.
- **AC-17** When a request is made with a Session that has been ended by sign-out, the system shall refuse it as described in AC-11.

### Email verification
- **AC-18** When the system sends a Verification code, the email shall contain a 6-digit code valid for 15 minutes, and any earlier Verification code of that User shall stop working.
- **AC-19** When an Unverified User enters their current Verification code before it expires, the system shall mark their email address as verified and show the home screen.
- **AC-20** If an Unverified User enters a wrong Verification code, then the system shall reject it and show how many attempts are left. After 5 wrong attempts on the same code, the system shall make that code stop working and ask the User to request a new one.
- **AC-21** If an Unverified User enters a Verification code that has expired or stopped working, then the system shall reject it with the message that the code is no longer valid and offer to send a new one.
- **AC-22** When an Unverified User asks for a new Verification code, the system shall send a new one (AC-18). If less than 60 seconds have passed since the last code was sent, then the system shall send nothing and show how long to wait.
- **AC-23** While a User is an Unverified User, the system shall refuse every feature of specs 001–003 and the profile changes of this spec, and the app shall show the Verify email screen. This is what specs 001–003 mean by "User (authenticated, email verified)", and it covers spec 002 AC-7.
- **AC-24** While a User is an Unverified User, the Verify email screen shall show the email address the code was sent to and let the User enter the code, ask for a new code, correct their email address, sign out and delete their account.
- **AC-25** When an Unverified User corrects their email address to a valid address that no other User has, the system shall replace the address, make the earlier Verification code stop working and send a new Verification code to the new address. If the new address is not valid, already belongs to another User or is the current address, then the system shall reject it with a validation message and keep the current address. If the last Verification code was sent less than 60 seconds ago (R2), then the system shall change nothing, send nothing and show how long to wait.

### Password reset
- **AC-26** When a Guest asks to reset the password for an email address, the system shall show the same message "If an account exists for this email, we have sent a code to it" whether or not a User has that address, and, only if one does, send a Password reset code to it.
- **AC-27** When a Guest enters a valid, unexpired Password reset code together with a new password that meets the password rules (R5) and the same new password typed again in the confirmation field (R12), the system shall set the new password, end all of that User's Sessions on every device, mark the email address as verified if it was not, and start a new Session on the current device.
- **AC-28** If a Guest enters a Password reset code that is wrong, expired (15 minutes), already used or no longer working, or enters any code for an email address that has no account, then the system shall reject it with the same message "The code is not valid or has expired" and offer to send a new one, without saying how many attempts are left (R7). After 5 wrong attempts on the same code, the code shall stop working.
- **AC-29** If the new password breaks the password rules (R5), or its confirmation does not match it (R12), then the system shall reject it with a validation message, keep the current password, and keep the Password reset code usable without counting a wrong attempt.
- **AC-30** If a password reset is requested again for the same email address less than 60 seconds after the last one, then the system shall send no new email and shall show the same message as in AC-26.

### Profile
- **AC-31** When a Verified User opens the Profile screen, the app shall show their name and email address, with actions to change the name, the email address and the password, to sign out and to delete the account.
- **AC-32** When a Verified User changes their name to a non-empty value of at most 255 characters, the system shall save it. If the name is empty or longer than 255 characters, then the system shall reject it with a validation message and keep the current name.
- **AC-33** When a Verified User asks to change their email address, giving their current password and a valid new address that no other User has, the system shall send a Verification code to the new address, keep the current address for sign-in until the new one is confirmed, and send a notice of the requested change to the current address.
- **AC-34** When a Verified User enters the correct, unexpired Verification code for their new email address, the system shall replace the address with the new one and keep it marked as verified. Wrong, expired and repeated codes shall be handled as in AC-20 to AC-22. The change stays pending until it is confirmed or replaced by another change: when its code has expired or stopped working, the User can ask for a new code, which is sent to the new address.
- **AC-35** If a Verified User asks to change their email address with a wrong current password, or a new address that is not valid, already belongs to another User or is their current address, then the system shall reject it with a validation message for each invalid field and send no email.
- **AC-36** When a Verified User changes their password, giving the correct current password, a new password that meets the password rules (R5) and the same new password typed again in the confirmation field (R12), the system shall save the new password, keep the Session of the current device and end all their other Sessions.
- **AC-37** If a Verified User gives a wrong current password, a new password that breaks the password rules (R5), or a confirmation that does not match the new password (R12), when changing their password, then the system shall reject it with a validation message, keep the current password and end no Session.

### Account deletion
- **AC-38** When a User (verified or not) chooses to delete their account, the app shall explain that their account, Receipts with their original files, Overrides and Learned prices will be deleted permanently and cannot be recovered, and shall ask for their current password to confirm.
- **AC-39** When a User confirms the deletion of their account with the correct current password, the system shall permanently delete the User and all their data from specs 001–004 (Receipts, Receipt lines, original files, Overrides, Learned prices, remembered description links, the acceptance of the external processing notice of spec 002 AC-50, and their Pantry with its Pantry items and their history of Pantry changes, spec 004 AC-33), end all their Sessions, and the app shall show the Login screen with the message "Your account has been deleted."
- **AC-40** When a User's account is deleted, the system shall leave the Starter catalog and every other User's data unchanged.
- **AC-41** If a User confirms the deletion of their account with a wrong password, then the system shall reject it with a validation message and delete nothing.
- **AC-42** When a Guest registers with the email address of a deleted account, the system shall treat it as an address that no User has (AC-1), and the new User shall start with no Receipts and no Overrides, like any newly registered User (spec 001 AC-6).

### Authorization
- **AC-43** If a User tries to view or change another User's profile, end another User's Sessions or delete another User's account, then the system shall deny it and shall not reveal whether that User exists.

### Offline
- **AC-44** While the device has no connection, the app shall show a "You are offline" notice and shall disable registration, sign-in, verification, password reset, profile changes and account deletion, without ending the Session it holds.
- **AC-45** When the connection comes back, the app shall hide the offline notice and enable those actions again without the app being restarted.
- **AC-46** If a User signs out while the device has no connection, then the app shall forget the Session on the device and show the Login screen. The Session shall then end on the server no later than 30 days after it was started (AC-14).

## 5. Business rules & data

### 5.1 Terms provided to specs 001–003
| Wording in specs 001–003 | Where | Meaning, defined here |
|---|---|---|
| "User (authenticated, email verified)" | 001 §2, 002 §2, 003 §2 | A Verified User: holds a valid Session (AC-6, AC-12) and has a verified email address (AC-19, AC-27, AC-34) |
| "Guest (not authenticated)" | 001 §2, 002 §2, 003 §2 | A person without a valid Session (AC-11, AC-13) |
| "redirect them to the login page" | 001 AC-1, 002 AC-6 | The system refuses the request as "not signed in" and returns no data; the app shows the Login screen (AC-11) |
| "While a User's email address is not verified, the system shall not allow them to upload a receipt" | 002 AC-7 | An Unverified User is refused every feature of specs 001–003, including upload (AC-23) |
| "newly registered User" | 001 AC-6 | A User created by registration (AC-1), including one registering again with the email of a deleted account (AC-42) |
| owner of a Receipt / Override | 001 §2, 002 §2 | The User's data is deleted with the account (AC-39); the Starter catalog is not (AC-40) |

### 5.2 Entities (conceptual)
- **User**: name, email address, password, whether and when the email address was verified, the version and date of the Terms and Privacy Policy accepted. Leftover two-factor and passkey data from the old starter kit is not used (AC-10).
- **Session**: one signed-in device of one User. It has a start date and lasts at most 30 days from it. A User can have several Sessions at once (AC-9).
- **Verification code**: a 6-digit code emailed to confirm an email address, either at registration or when changing the address.
- **Password reset code**: a 6-digit code emailed to set a new password without knowing the old one.

### 5.3 Rules
- R1. **Sessions.** Signing in or registering starts one Session for that device. A Session ends when the User signs out on that device (AC-16), 30 days after it was started, whether or not it was used (fixed lifetime; using it does not extend it) (AC-14), when the password is reset (all Sessions, AC-27), when the password is changed (all except the current one, AC-36), or when the account is deleted (all, AC-39). Signing out ends only the current device's Session (AC-16). There is no limit on the number of Sessions or devices per User (AC-9).
- R2. **Codes.** Verification codes and Password reset codes have 6 digits, are valid for 15 minutes, can be used once, and stop working after 5 wrong attempts or when a newer code of the same kind is sent. At most one code of each kind is sent every 60 seconds: per email address for Password reset codes, and per User for Verification codes, also when the User corrects or changes their address (AC-22, AC-25, AC-33). The app shows how long to wait.
- R3. **Verification.** An email address becomes verified by entering a Verification code (AC-19, AC-34) or by completing a password reset, which also proves ownership of the address (AC-27).
- R4. **Email addresses.** Email addresses are compared after removing surrounding spaces and ignoring case, and are stored and shown in lower case. One email address belongs to at most one User. The address of a deleted account is free again (AC-42).
- R5. **Password rules.** At least 8 and at most 128 characters; any characters are allowed, including spaces; the password must not be one that is known to have appeared in a data breach. The check must not send the password itself to anyone. No rules about upper case, digits or symbols.
- R6. **Guessing protection.** At most 5 failed sign-in attempts per email address and network address per minute (AC-8). Code attempts are limited by R2. Accounts are never locked as a whole, so nobody can lock another person out.
- R7. **No account discovery.** Sign-in (AC-7) and password reset (AC-26, AC-28, AC-30) never reveal whether an email address has an account, neither by their messages nor by noticeably different response times. Registration does (AC-3), as a usability trade-off accepted by the user.
- R8. **Sign-up consent.** Registration requires one confirmation that the person is at least 18 years old and accepts the Terms and Privacy Policy, with links to both. The version and time accepted are recorded (AC-4).
- R9. **Account deletion** is immediate and permanent and removes all of the User's own data from specs 001–004 (AC-39), including their Pantry, its Pantry items and their history of Pantry changes (spec 004). There is no grace period. The Starter catalog is never affected (AC-40). Deleted data may remain in backups until they are rotated out; the Privacy Policy states that period (e.g. 30 days).
- R10. **Sensitive actions** (changing the email address, changing the password, deleting the account) require the current password. Changing the name does not.
- R11. **Emails** sent by this feature (Verification code, Password reset code, notice of email change) are in Italian, name the app, contain no link that signs the person in, and say what to do if the person did not ask for them.
- R12. **Password confirmation.** Wherever a new password is set (registration AC-1, password reset AC-27, password change AC-36), the User types it twice. If the two do not match, the system rejects the request with a message on the confirmation field and changes nothing (AC-2, AC-29, AC-37).
- R13. **Language.** The app screens and the emails of this feature are in Italian only in v1.

## 6. UX notes
- **Screens:** Login (email, password, "Sign in", "Create account", "Forgot password?"); Create account (name, email, password, confirm password, age and Terms checkbox with links to the Terms and Privacy Policy); Verify email (address shown, 6-digit code entry, "Send a new code" with a countdown, "Change email address", "Sign out", "Delete account"); Forgot password (email) and Set new password (code, new password, confirm new password); Change password (current password, new password, confirm new password); Profile (name, email, change email, change password, sign out, delete account); Delete account confirmation (what will be deleted, current password, destructive "Delete my account" button).
- **Password fields:** wherever a new password is set, a "password" and a "confirm password" field, each with a show/hide toggle (R12). A mismatch is shown on the confirmation field. Password rules are shown under the field before the User types.
- **Code entry:** numeric keyboard, accepts a pasted code and the code suggested by the phone's keyboard from the email where the platform offers it.
- **States to design:** loading on every submit (button disabled to avoid double submission), validation errors next to each field, "too many attempts, try again in N seconds", "session ended", "account deleted", offline notice (AC-44), unexpected server error ("something went wrong, try again") on every screen, and a retry when the start-up check of a stored Session fails for a reason other than being offline, empty Profile is not possible because name and email are always present.
- **Offline:** a non-blocking banner; actions that need the server are disabled with the reason shown. No previously loaded data is shown offline. The app never signs a User out because it is offline; a sign-out while offline only forgets the Session on the device (AC-46).
- **Session end:** because Sessions last a fixed 30 days (R1), Users see the "session ended" message on the Login screen about once a month on each device.
- **Accessibility:** every field has a visible label; errors are announced to screen readers and are not shown by colour alone; the app supports the platform password managers' autofill for email, current password and new password.
- The UI language is Italian (R13).

## 7. Non-functional requirements
- **Security:** passwords are never stored or logged in readable form and never shown back. Sessions held by the app are kept in the device's secure storage, not in plain app storage. All traffic is encrypted. Ended Sessions are refused immediately on the next request (AC-13, AC-17).
- **Privacy (GDPR):** only name, email address, password and consent record are collected. Account deletion removes the User's personal data and their data from specs 001–003 (AC-39). Consent version and time are recorded (AC-4).
- **Store compliance:** account deletion is available inside the app (Apple App Store guideline 5.1.1(v), Google Play account deletion policy). No social sign-in is offered, so Sign in with Apple is not required.
- **Performance:** sign-in, registration and code checks respond within 1 second in 95% of cases, excluding email delivery. Codes should arrive within 1 minute in normal conditions.
- **Auditability:** the system keeps the start date of each Session and the date and version of Terms acceptance.
- **Localisation:** Italian only in v1 (R13).

## 8. Out of scope
- Two-factor authentication and passkeys, even though leftover data for them exists (AC-10).
- Sign in with Apple, Google or any other social account.
- A list of signed-in devices, or a "sign out of all devices" action (password change and reset already end other Sessions).
- Asking Users to accept new versions of the Terms and Privacy Policy after registration.
- A website or web pages for any account action; everything happens in the mobile app.
- Biometric unlock of the app (Face ID, fingerprint).
- Admin or Operator tools for managing, suspending or impersonating accounts.
- Exporting a User's data (GDPR data portability); may come in a later spec.
- Push notifications.
- Sharing an account between several people or households.
- Showing previously loaded data while offline (no offline cache).
- Extending a Session by using it; a Session always ends 30 days after sign-in (R1).
- A grace period or undo for account deletion.
- Languages other than Italian.

## 9. Open questions
<!-- Must be empty before status = approved. -->
None. Q1–Q24 were clarified with the user on 2026-12-07:
- Email verification and password reset use 6-digit codes typed in the app (Q1, Q3, Q4: R2, AC-18 to AC-30).
- An Unverified User can only use the Verify email screen (Q2: AC-23, AC-24).
- A password reset ends all Sessions and signs the User in on the current device (Q5: AC-27).
- A Session ends 30 days after sign-in, used or not (Q6: R1, AC-14, AC-46).
- Any number of devices; sign-out ends the current device only (Q7, Q8, Q23: R1, AC-9, AC-16, AC-46).
- Throttling of 5 failures per email and network address per minute, no account lock (Q9: R6, AC-8).
- Password rules: 8–128 characters, not a known breached password (Q10: R5).
- A new password is typed twice (Q11: R12, AC-1, AC-2, AC-27, AC-29, AC-36, AC-37).
- Registration says when an email is already registered (Q12: AC-3, R7).
- 2FA, passkeys and social sign-in are out of scope (Q13, Q14: AC-10, section 8).
- Account deletion in the app, immediate, password required; data may remain in backups until rotated out (Q15, Q16, Q18: R9, R10, AC-38 to AC-42).
- Email change verifies the new address first (Q17: AC-33 to AC-35).
- Minimum age 18, one Terms checkbox, no re-acceptance in v1 (Q19, Q20: R8, AC-4, section 8).
- Offline: banner, actions disabled, no cached data (Q21: AC-44 to AC-46).
- Italian only (Q22: R13).
- Specs 001, 002 and 003 amended (wording only) to point to this spec and to list it as a dependency (Q24).

## 10. Changelog
- 2026-12-07: created (draft)
- 2026-12-07: Clarified Q1–Q24 with user
- 2026-12-07: Approved by user.
- 2026-12-07: Planned (plan.md, tasks.md); plan awaiting user approval, incl. Fortify/2FA/passkeys removal and expo-network.
- 2026-12-08: After /spec-verify (review.md), with the user: AC-28 and R7 — password reset answers every rejected code with one neutral message and no attempts left (R7 wins over showing attempts); R7 also covers response times. R2 and AC-25 — the 60-second limit on Verification codes is per User, also for a corrected address; the app shows the wait. AC-34 — a pending email change survives an expired or exhausted code, and a new code can be requested for it. AC-25 and AC-35 — the current address is not accepted as a new address. UX — unexpected server errors get a generic message, and a failed start-up check offers a retry.
- 2026-12-08: Verified (review.md, Review 2 + resolution); status done.
- 2026-12-11: Amended by the spec 001 redesign (status unchanged). Spec 001 extends registration with a required Province (spec 001 AC-27 to AC-29, on top of AC-1 and AC-2 here) and adds the Province and a province change to the Profile (spec 001 AC-30 to AC-32, on top of AC-31 here). Personal reference prices no longer exist, so account deletion (AC-38, AC-39, AC-42, section 5.1) only mentions Overrides, and "shared Reference prices" now reads "Starter catalog" (AC-40, R9). No change to implemented behaviour, because spec 001 data does not exist yet.
- 2026-12-11: Amended by spec 001 (Q answers, status unchanged). Every account must have a Province. A Verified User whose account has none (created before spec 001) is shown only the required Choose province screen after sign-in (AC-6), on app start (AC-12) or after verifying the email (AC-19), instead of the home screen. Until they choose a Province, every feature of specs 001–003 and every profile change other than sign-out and account deletion is refused (spec 001 AC-42 to AC-44). The Profile always shows a Province (spec 001 AC-30).
- 2026-12-15: Amended by spec 004 (Pantry), approved by the user (status unchanged). Account deletion also deletes the User's Pantry, its Pantry items and their history of Pantry changes (AC-39, R9 now refer to specs 001–004). No change to implemented behaviour until spec 004 is implemented; its AC-33 test covers it.
