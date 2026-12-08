/**
 * API types. They mirror the backend Resources (`app/Http/Resources/Api/V1`) and plan §4 of spec 000.
 * Change both sides in the same PR.
 */

/** Laravel wraps every Resource in `{ data: ... }`. `T` is the wrapped payload type. */
export type DataWrapper<T> = { data: T };

/** UserResource. */
export type User = {
  id: number;
  name: string;
  email: string;
  email_verified: boolean;
  email_verified_at: string | null; // ISO 8601, null while unverified
  pending_email: string | null; // set during an email change
  created_at: string;
};

/** NewSessionResource (register, login, reset-password). */
export type NewSession = {
  token: string;
  expires_at: string;
  user: User;
};

// ---- Error body shapes (what `ApiError.data` contains) ----

/** 422 code error: `invalid`, `exhausted` (5th wrong attempt) or `expired` (expired, used, replaced, none). */
export type CodeStatus = 'invalid' | 'exhausted' | 'expired' | 'rejected';

export type ValidationBody = {
  message: string;
  errors: Record<string, string[]>;
};

export type CodeErrorBody = ValidationBody & {
  code_status: CodeStatus;
  attempts_left: number | null; // null unless code_status is `invalid`
};

export type EmailTakenBody = ValidationBody & { email_taken: true };

/** 429 (sign-in throttle, resend too early). */
export type ThrottleBody = { message: string; retry_after: number };

/** 403 from the `verified` middleware. */
export type EmailUnverifiedBody = { message: string; code: 'email_unverified' };

/** 409 from POST /email/verification-code. */
export type NothingToVerifyBody = { message: string; code: 'nothing_to_verify' };

// ---- Request payloads ----

export type RegisterPayload = {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
  terms_accepted: boolean;
  device_name: string;
};

export type LoginPayload = {
  email: string;
  password: string;
  device_name: string;
};

export type ForgotPasswordPayload = { email: string };

export type ResetPasswordPayload = {
  email: string;
  code: string; // 6 digits
  password: string;
  password_confirmation: string;
  device_name: string;
};

export type UpdateNamePayload = { name: string };

export type DeleteAccountPayload = { current_password: string };

export type ChangeEmailPayload = { email: string; current_password: string };

export type ChangePasswordPayload = {
  current_password: string;
  password: string;
  password_confirmation: string;
};

export type VerifyEmailPayload = { code: string };

// ---- Simple responses ----

export type MessageResponse = { message: string };

export type VerificationCodeSentResponse = { message: string; resend_available_in: number };
