import { Link, Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, Text } from 'react-native';

import { formErrorMessage } from '../../api/errors';
import { useForgotPassword, useResetPassword } from '../../auth/hooks';
import { CodeField } from '../../components/CodeField';
import { FormMessage } from '../../components/FormMessage';
import { PasswordField } from '../../components/PasswordField';
import { PasswordRulesHint } from '../../components/PasswordRulesHint';
import { SubmitButton } from '../../components/SubmitButton';
import { codeErrorMessage } from '../../hooks/useCodeVerification';
import { useCountdown } from '../../hooks/useCountdown';
import { strings } from '../../i18n/it';
import { useThemeColors } from '../../theme/colors';

/** Seconds before another code can be requested after a successful resend. */
const RESEND_WAIT_SECONDS = 60;

/** AC-27..AC-29: enter the emailed code and the new password. Opened as `/reset-password?email=...`. */
export default function ResetPasswordScreen() {
  const colors = useThemeColors();
  // Route params come from the URL; `useLocalSearchParams<T>()` only types them, it does not validate them.
  const { email = '' } = useLocalSearchParams<{ email: string }>();
  const [code, setCode] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  // Error found on the device before calling the API; cleared on every new attempt.
  const [mismatchError, setMismatchError] = useState<string | null>(null);
  const reset = useResetPassword();
  const resend = useForgotPassword();
  const submitCountdown = useCountdown();
  const resendCountdown = useCountdown();

  const resetError = reset.error;
  // A 422 with `code_status` means the code was refused; without it the password rules failed (AC-28 vs AC-29).
  const codeRefused = resetError?.isValidationError === true && Boolean(resetError.codeStatus);
  const codeError = resetError && codeRefused ? codeErrorMessage(resetError) : null;
  const serverError = (field: string): string | null =>
    resetError?.isValidationError && !codeRefused ? (resetError.errors[field]?.[0] ?? null) : null;
  const networkMessage = formErrorMessage(resetError);
  const submitThrottle =
    resetError?.status === 429 && submitCountdown.isRunning
      ? strings.throttle.tryAgainIn(submitCountdown.secondsLeft)
      : null;

  const resendError = resend.error;
  const resendNetworkMessage = formErrorMessage(resendError);
  const resendThrottle =
    resendError?.status === 429 && resendCountdown.isRunning
      ? strings.throttle.tryAgainIn(resendCountdown.secondsLeft)
      : null;
  const sentMessage = resend.isSuccess ? strings.verifyEmail.codeSent : null;

  function submit() {
    if (reset.isPending || submitCountdown.isRunning) {
      return;
    }
    reset.reset();
    if (password !== confirmation) {
      setMismatchError(strings.fields.passwordMismatch);
      return;
    }
    setMismatchError(null);
    reset.mutate(
      { email, code, password, password_confirmation: confirmation },
      {
        onError: (error) => {
          if (error.status === 429) {
            submitCountdown.start(error.retryAfter ?? 60);
          }
        },
      },
    );
  }

  function sendNewCode() {
    if (resend.isPending || resendCountdown.isRunning) {
      return;
    }
    resend.reset();
    resend.mutate(
      { email },
      {
        onSuccess: () => resendCountdown.start(RESEND_WAIT_SECONDS),
        onError: (error) => {
          if (error.status === 429) {
            resendCountdown.start(error.retryAfter ?? RESEND_WAIT_SECONDS);
          }
        },
      },
    );
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
      <Stack.Screen options={{ title: strings.resetPassword.title, headerShown: true }} />
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <FormMessage message={strings.forgotPassword.sent} type="info" />
        <CodeField label={strings.fields.code} value={code} onChangeText={setCode} error={codeError} />
        <PasswordField
          purpose="new"
          label={strings.fields.newPassword}
          value={password}
          onChangeText={setPassword}
          error={serverError('password')}
        />
        <PasswordRulesHint />
        <PasswordField
          purpose="new"
          label={strings.fields.confirmNewPassword}
          value={confirmation}
          onChangeText={setConfirmation}
          error={mismatchError ?? serverError('password_confirmation')}
        />
        <FormMessage message={networkMessage} type="error" />
        <FormMessage message={submitThrottle} type="error" />
        <SubmitButton
          title={strings.resetPassword.submit}
          onPress={submit}
          loading={reset.isPending}
          disabled={submitCountdown.isRunning}
        />
        <FormMessage message={sentMessage} type="info" />
        <FormMessage message={resendNetworkMessage} type="error" />
        <FormMessage message={resendThrottle} type="error" />
        <SubmitButton
          title={
            resendCountdown.isRunning
              ? strings.verifyEmail.resendIn(resendCountdown.secondsLeft)
              : strings.verifyEmail.resend
          }
          onPress={sendNewCode}
          loading={resend.isPending}
          disabled={resendCountdown.isRunning}
        />
        <Link href="/login" style={[styles.link, { color: colors.link }]}>
          <Text>{strings.resetPassword.backToLogin}</Text>
        </Link>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  content: { gap: 16, padding: 20 },
  link: { fontSize: 16, minHeight: 44, paddingVertical: 10, textAlign: 'center' },
});
