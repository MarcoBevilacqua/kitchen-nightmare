import { Link, router, Stack } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, Text } from 'react-native';

import { formErrorMessage } from '../../api/errors';
import { useForgotPassword } from '../../auth/hooks';
import { FormMessage } from '../../components/FormMessage';
import { SubmitButton } from '../../components/SubmitButton';
import { TextField } from '../../components/TextField';
import { useCountdown } from '../../hooks/useCountdown';
import { strings } from '../../i18n/it';
import { useThemeColors } from '../../theme/colors';

/** AC-26: ask for a reset code. The neutral confirmation is shown by the next screen (R7: no account hints). */
export default function ForgotPasswordScreen() {
  const colors = useThemeColors();
  const [email, setEmail] = useState('');
  const { mutate, isPending, error, reset } = useForgotPassword();
  const countdown = useCountdown();

  // 422: first message of the `email` field (Laravel shape `errors: { field: [messages] }`).
  const emailError = error?.isValidationError ? (error.errors.email?.[0] ?? null) : null;
  const networkMessage = formErrorMessage(error);
  const throttleMessage =
    error?.status === 429 && countdown.isRunning ? strings.throttle.tryAgainIn(countdown.secondsLeft) : null;

  function submit() {
    if (isPending || countdown.isRunning) {
      return;
    }
    const trimmed = email.trim();
    reset();
    mutate(
      { email: trimmed },
      {
        // Whatever the server answered, move on with the app's own text (R7).
        onSuccess: () => router.push({ pathname: '/reset-password', params: { email: trimmed } }),
        onError: (apiError) => {
          if (apiError.status === 429) {
            countdown.start(apiError.retryAfter ?? 60);
          }
        },
      },
    );
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
      <Stack.Screen options={{ title: strings.forgotPassword.title, headerShown: true }} />
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <TextField
          label={strings.fields.email}
          value={email}
          onChangeText={setEmail}
          error={emailError}
          keyboardType="email-address"
          autoCapitalize="none"
          autoCorrect={false}
          autoComplete="email"
          textContentType="emailAddress"
        />
        <FormMessage message={networkMessage} type="error" />
        <FormMessage message={throttleMessage} type="error" />
        <SubmitButton
          title={strings.forgotPassword.submit}
          onPress={submit}
          loading={isPending}
          disabled={countdown.isRunning}
        />
        <Link href="/login" style={[styles.link, { color: colors.link }]}>
          <Text>{strings.forgotPassword.backToLogin}</Text>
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
