/** Shared logic of the two "enter the 6-digit email code" screens (Verify email and Confirm new email). */
import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { ApiError } from '../api/client';
import { ME_KEY, useSendVerificationCode, useVerifyEmail } from '../auth/hooks';
import { strings } from '../i18n/it';
import { useCountdown } from './useCountdown';

/** Text for a refused code (422): the reason depends on `code_status`; a refused address shows the server text. */
export function codeErrorMessage(error: ApiError): string {
  switch (error.codeStatus) {
    case 'exhausted':
      return strings.verifyEmail.exhaustedCode;
    case 'expired':
      return strings.verifyEmail.expiredCode;
    case 'rejected':
      // Password reset (AC-28): neutral text, never says why and never shows attempts left.
      return strings.resetPassword.codeRejected;
    default: {
      // No code_status but an `email` error: the new address was taken meanwhile, so it is not a wrong code.
      const emailMessage = error.errors.email?.[0];
      if (emailMessage) {
        return emailMessage;
      }
      const attempts = error.attemptsLeft;
      return attempts === null
        ? strings.verifyEmail.wrongCode
        : `${strings.verifyEmail.wrongCode} ${strings.verifyEmail.attemptsLeft(attempts)}`;
    }
  }
}

/**
 * Code entry, verification and "send a new code" with its countdown (AC-20..AC-22).
 * `onVerified` runs after a successful verification (the Confirm screen uses it to navigate).
 */
export function useCodeVerification({ onVerified }: { onVerified?: () => void } = {}) {
  const [code, setCode] = useState('');
  const queryClient = useQueryClient();
  const verify = useVerifyEmail();
  const resend = useSendVerificationCode();
  const countdown = useCountdown();

  // `error` is typed `ApiError | null` by the hooks; the checks below still guard against other thrown values.
  const verifyError = verify.error instanceof ApiError ? verify.error : null;
  const resendError = resend.error instanceof ApiError ? resend.error : null;

  const codeError = verifyError?.isValidationError ? codeErrorMessage(verifyError) : null;
  const verifyNetworkMessage = verifyError?.isNetworkError ? strings.common.networkError : null;
  const resendNetworkMessage = resendError?.isNetworkError ? strings.common.networkError : null;
  const throttleMessage =
    resendError?.status === 429 && countdown.isRunning ? strings.throttle.tryAgainIn(countdown.secondsLeft) : null;
  const sentMessage = resend.isSuccess ? strings.verifyEmail.codeSent : null;

  function submit() {
    if (verify.isPending || code.length !== 6) {
      return;
    }
    verify.reset();
    verify.mutate({ code }, { onSuccess: () => onVerified?.() });
  }

  function sendNewCode() {
    if (resend.isPending || countdown.isRunning) {
      return;
    }
    resend.reset();
    resend.mutate(undefined, {
      onSuccess: (response) => countdown.start(response.resend_available_in),
      onError: (error) => {
        if (error.status === 429) {
          countdown.start(error.retryAfter ?? 60);
        } else if (error.status === 409) {
          // Already verified elsewhere: refetch the user, the route guards then show home.
          void queryClient.invalidateQueries({ queryKey: ME_KEY });
        }
      },
    });
  }

  return {
    code,
    setCode,
    submit,
    sendNewCode,
    isVerifying: verify.isPending,
    isResending: resend.isPending,
    countdown,
    codeError,
    verifyNetworkMessage,
    resendNetworkMessage,
    throttleMessage,
    sentMessage,
  };
}
