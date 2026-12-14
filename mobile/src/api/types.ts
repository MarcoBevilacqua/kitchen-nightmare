/**
 * API types. They mirror the backend Resources (`app/Http/Resources/Api/V1`) and plan §4 of spec 000.
 * Change both sides in the same PR.
 */

/** Laravel wraps every Resource in `{ data: ... }`. `T` is the wrapped payload type. */
export type DataWrapper<T> = { data: T };

/** ProvinceResource (spec 001). `code` is the ISTAT code, e.g. "058". */
export type Province = { code: string; name: string };

/** UserResource. */
export type User = {
  id: number;
  name: string;
  email: string;
  email_verified: boolean;
  email_verified_at: string | null; // ISO 8601, null while unverified
  pending_email: string | null; // set during an email change
  created_at: string;
  province: Province | null; // null for accounts created before spec 001
};

/** NewSessionResource (register, login, reset-password). */
export type NewSession = {
  token: string;
  expires_at: string;
  user: User;
};

// ---- Catalog (spec 001, CatalogProductResource) ----

export type CatalogUnit = 'kg' | 'l' | 'piece';

/** Prices are decimal strings with 4 decimals ("1.2000"), never numbers. */
export type CatalogPrice = {
  average: string;
  min: string | null; // min and max are both null when there is no range
  max: string | null;
  reference_month: string; // YYYY-MM
  source_name: string;
  is_roma_price: boolean; // true: the price is Roma's, shown as "prezzo di Roma"
};

export type CatalogProduct = {
  id: string; // public id (ULID), not a number
  name: string;
  unit: CatalogUnit;
  category: string | null;
  price: string; // effective reference price for the caller
  user_price: string | null; // the caller's own price (Override)
  is_overridden: boolean;
  catalog_price: CatalogPrice | null; // null only when shown because of the Override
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
  province: string; // ISTAT code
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

export type SetOverridePayload = { price: string };

export type VerifyEmailPayload = { code: string };

// ---- Simple responses ----

export type MessageResponse = { message: string };

export type VerificationCodeSentResponse = { message: string; resend_available_in: number };

// ---- Receipts (spec 002, plan §4: ReceiptResource, ReceiptLineResource, ReceiptConsentResource) ----

export type ReceiptStatus = 'processing' | 'to_review' | 'confirmed' | 'failed';
export type ReceiptFailureReason = 'unreadable' | 'extraction_failed';
export type QuantitySource = 'explicit' | 'estimated' | 'user_entered' | 'unknown';
export type ReceiptLineKind = 'item' | 'unrecognised';
export type PackSizeUnit = 'g' | 'hg' | 'kg' | 'ml' | 'cl' | 'l';

export type ReceiptPack = {
  count: number;
  size: string; // 3 decimals, "660.000"
  size_unit: PackSizeUnit;
};

export type ReceiptLine = {
  id: string; // public id (ULID)
  position: number;
  kind: ReceiptLineKind;
  is_void_or_return: boolean; // true: only "discard" is offered
  raw_text: string;
  description: string; // "" allowed while in review
  quantity: string | null; // 3 decimals, null when unknown
  unit: CatalogUnit | null;
  quantity_source: QuantitySource;
  pack: ReceiptPack | null;
  unit_price: string | null; // 4 decimals
  line_price: string | null; // gross, 2 decimals
  discount: string; // 2 decimals
  net_price: string | null; // max(line_price - discount, 0)
  catalog_product: { id: string; name: string; unit: CatalogUnit } | null;
};

export type ReceiptFile = {
  available: boolean;
  mime_type: string;
  size: number; // bytes
};

export type Receipt = {
  id: string; // public id (ULID)
  status: ReceiptStatus;
  failure_reason: ReceiptFailureReason | null; // only when failed
  store_name: string | null;
  purchase_date: string | null; // YYYY-MM-DD
  printed_total: string | null;
  computed_total: string; // "0.00" when no item lines
  items_count: number;
  uploaded_at: string; // ISO 8601
  confirmed_at: string | null;
  file: ReceiptFile;
  lines?: ReceiptLine[]; // absent on the list endpoint
};

/** A row of GET /receipts: no `lines`. */
export type ReceiptSummary = Omit<Receipt, 'lines'>;

/** ReceiptConsentResource. */
export type ReceiptConsent = {
  provider: string;
  accepted: boolean; // true only for the current provider
  accepted_at: string | null;
};

/** What a picker returns; the upload turns it into multipart `file`. */
export type PickedFile = {
  uri: string;
  name: string;
  mimeType: string;
  size: number; // bytes
};

export type ConsentPayload = { accepted: true };

/** PATCH /receipts/{id}: send only the fields that change. */
export type UpdateReceiptPayload = {
  store_name?: string | null;
  purchase_date?: string | null; // YYYY-MM-DD
  printed_total?: string | null;
};

/** POST and PATCH of a line: all optional, decimals as strings ("1,50" is accepted too). */
export type ReceiptLinePayload = {
  kind?: 'item'; // converts an unrecognised line
  description?: string | null;
  quantity?: string | null;
  unit?: CatalogUnit | null; // required together with `quantity`
  line_price?: string | null;
  discount?: string;
  catalog_product?: string | null; // CatalogProduct id, null to unlink
};

/** 409 when the Receipt is not in `to_review`. */
export type ReceiptNotEditableBody = { message: string; code: 'receipt_not_editable' };

/** 403 on upload before the consent is accepted. */
export type ReceiptConsentRequiredBody = { message: string; code: 'receipt_consent_required' };
