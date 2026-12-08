/**
 * One typed function per auth endpoint (plan §4 of spec 000).
 * `apiRequest` prepends `/api/v1` and adds the stored bearer token, so paths here start at `/auth/...`.
 * Resource endpoints return `{ data: ... }`: these functions unwrap it so callers get the plain object.
 */
import { apiRequest } from './client';
import type {
  ChangeEmailPayload,
  ChangePasswordPayload,
  DataWrapper,
  DeleteAccountPayload,
  ForgotPasswordPayload,
  LoginPayload,
  MessageResponse,
  NewSession,
  RegisterPayload,
  ResetPasswordPayload,
  UpdateNamePayload,
  User,
  VerificationCodeSentResponse,
  VerifyEmailPayload,
} from './types';

export async function register(payload: RegisterPayload): Promise<NewSession> {
  const res = await apiRequest<DataWrapper<NewSession>>('/auth/register', { method: 'POST', body: payload });
  return res.data;
}

export async function login(payload: LoginPayload): Promise<NewSession> {
  const res = await apiRequest<DataWrapper<NewSession>>('/auth/login', { method: 'POST', body: payload });
  return res.data;
}

/** 204 No Content. */
export async function logout(): Promise<void> {
  await apiRequest<void>('/auth/logout', { method: 'POST' });
}

/** Always answers 202 with the same message, whether or not the email exists. */
export function forgotPassword(payload: ForgotPasswordPayload): Promise<MessageResponse> {
  return apiRequest<MessageResponse>('/auth/forgot-password', { method: 'POST', body: payload });
}

export async function resetPassword(payload: ResetPasswordPayload): Promise<NewSession> {
  const res = await apiRequest<DataWrapper<NewSession>>('/auth/reset-password', {
    method: 'POST',
    body: payload,
  });
  return res.data;
}

export async function getMe(): Promise<User> {
  const res = await apiRequest<DataWrapper<User>>('/me');
  return res.data;
}

export async function updateName(payload: UpdateNamePayload): Promise<User> {
  const res = await apiRequest<DataWrapper<User>>('/me', { method: 'PATCH', body: payload });
  return res.data;
}

/** 204 No Content. */
export async function deleteAccount(payload: DeleteAccountPayload): Promise<void> {
  await apiRequest<void>('/me', { method: 'DELETE', body: payload });
}

export async function changeEmail(payload: ChangeEmailPayload): Promise<User> {
  const res = await apiRequest<DataWrapper<User>>('/me/email', { method: 'PUT', body: payload });
  return res.data;
}

/** 204 No Content. */
export async function changePassword(payload: ChangePasswordPayload): Promise<void> {
  await apiRequest<void>('/me/password', { method: 'PUT', body: payload });
}

export function sendVerificationCode(): Promise<VerificationCodeSentResponse> {
  return apiRequest<VerificationCodeSentResponse>('/email/verification-code', { method: 'POST' });
}

export async function verifyEmail(payload: VerifyEmailPayload): Promise<User> {
  const res = await apiRequest<DataWrapper<User>>('/email/verify', { method: 'POST', body: payload });
  return res.data;
}
