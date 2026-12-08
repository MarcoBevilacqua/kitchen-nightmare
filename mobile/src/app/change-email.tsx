import { router, Stack } from 'expo-router';
import { useState } from 'react';
import { AccessibilityInfo, KeyboardAvoidingView, Platform, ScrollView, StyleSheet } from 'react-native';

import { formErrorMessage } from '../api/errors';
import { useChangeEmail } from '../auth/hooks';
import { FormMessage } from '../components/FormMessage';
import { PasswordField } from '../components/PasswordField';
import { SubmitButton } from '../components/SubmitButton';
import { TextField } from '../components/TextField';
import { useCountdown } from '../hooks/useCountdown';
import { strings } from '../i18n/it';

/** Change the email (AC-25 Unverified, AC-33 Verified). Needs the current password. */
export default function ChangeEmailScreen() {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const change = useChangeEmail();
  const countdown = useCountdown();

  const error = change.error;
  // Field messages come straight from the 422 body; `?.[0]` is the first message or undefined.
  const emailError = error?.isValidationError ? (error.errors.email?.[0] ?? null) : null;
  const passwordError = error?.isValidationError ? (error.errors.current_password?.[0] ?? null) : null;
  const networkMessage = formErrorMessage(error);
  const throttleMessage =
    error?.status === 429 && countdown.isRunning ? strings.throttle.tryAgainIn(countdown.secondsLeft) : null;

  function submit() {
    if (change.isPending || countdown.isRunning) {
      return;
    }
    change.reset(); // clears the previous errors
    change.mutate(
      { email: email.trim(), current_password: password },
      {
        onError: (apiError) => {
          if (apiError.status === 429) {
            const wait = apiError.retryAfter ?? 60;
            countdown.start(wait);
            // Announce once; the visible text changes every second and must not be re-read each tick.
            AccessibilityInfo.announceForAccessibility(strings.throttle.tryAgainIn(wait));
          }
        },
        // A Verified User has a `pending_email` to confirm; an Unverified User goes back to Verify email.
        onSuccess: (user) => router.replace(user.pending_email ? '/profile/confirm-email' : '/verify-email'),
      },
    );
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
      <Stack.Screen options={{ title: strings.changeEmail.title, headerShown: true }} />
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
        />
        <PasswordField
          purpose="current"
          label={strings.fields.currentPassword}
          value={password}
          onChangeText={setPassword}
          error={passwordError}
        />
        <FormMessage message={networkMessage} type="error" />
        <FormMessage message={throttleMessage} type="error" />
        <SubmitButton
          title={strings.changeEmail.submit}
          onPress={submit}
          loading={change.isPending}
          disabled={countdown.isRunning}
        />
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  content: { gap: 16, padding: 20 },
});
