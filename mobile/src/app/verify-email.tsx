import { useQueryClient } from '@tanstack/react-query';
import { Link, Stack } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text } from 'react-native';

import { ApiError } from '../api/client';
import { ME_KEY, useSendVerificationCode, useVerifyEmail } from '../auth/hooks';
import { useSession } from '../auth/SessionProvider';
import { CodeField } from '../components/CodeField';
import { FormMessage } from '../components/FormMessage';
import { SubmitButton } from '../components/SubmitButton';
import { useCountdown } from '../hooks/useCountdown';
import { strings } from '../i18n/it';

/** Text for a refused code (422): the reason depends on `code_status`. */
function codeErrorMessage(error: ApiError): string {
  switch (error.codeStatus) {
    case 'exhausted':
      return strings.verifyEmail.exhaustedCode;
    case 'expired':
      return strings.verifyEmail.expiredCode;
    default: {
      const attempts = error.attemptsLeft;
      return attempts === null
        ? strings.verifyEmail.wrongCode
        : `${strings.verifyEmail.wrongCode} ${strings.verifyEmail.attemptsLeft(attempts)}`;
    }
  }
}

export default function VerifyEmailScreen() {
  const [code, setCode] = useState('');
  const { user, signOut } = useSession();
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
    verify.mutate({ code });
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

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
      <Stack.Screen options={{ title: strings.verifyEmail.title, headerShown: true }} />
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        {user ? <Text style={styles.text}>{strings.verifyEmail.sentTo(user.email)}</Text> : null}
        <CodeField label={strings.fields.code} value={code} onChangeText={setCode} error={codeError} />
        <FormMessage message={verifyNetworkMessage} type="error" />
        <SubmitButton
          title={strings.verifyEmail.submit}
          onPress={submit}
          loading={verify.isPending}
          disabled={code.length !== 6}
        />
        <FormMessage message={sentMessage} type="info" />
        <FormMessage message={resendNetworkMessage} type="error" />
        <FormMessage message={throttleMessage} type="error" />
        <SubmitButton
          title={countdown.isRunning ? strings.verifyEmail.resendIn(countdown.secondsLeft) : strings.verifyEmail.resend}
          onPress={sendNewCode}
          loading={resend.isPending}
          disabled={countdown.isRunning}
        />
        <Link href="/change-email" style={styles.link}>
          <Text>{strings.verifyEmail.changeEmail}</Text>
        </Link>
        <Link href="/delete-account" style={styles.link}>
          <Text>{strings.verifyEmail.deleteAccount}</Text>
        </Link>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={strings.verifyEmail.signOut}
          onPress={() => void signOut()}
          style={styles.signOut}
        >
          <Text style={styles.linkText}>{strings.verifyEmail.signOut}</Text>
        </Pressable>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  content: { gap: 16, padding: 20 },
  text: { fontSize: 16 },
  link: { color: '#1a56b0', fontSize: 16, minHeight: 44, paddingVertical: 10, textAlign: 'center' },
  signOut: { alignItems: 'center', justifyContent: 'center', minHeight: 44 },
  linkText: { color: '#1a56b0', fontSize: 16 },
});
