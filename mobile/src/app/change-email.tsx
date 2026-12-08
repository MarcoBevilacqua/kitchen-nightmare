import { router, Stack } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet } from 'react-native';

import { useChangeEmail } from '../auth/hooks';
import { FormMessage } from '../components/FormMessage';
import { PasswordField } from '../components/PasswordField';
import { SubmitButton } from '../components/SubmitButton';
import { TextField } from '../components/TextField';
import { strings } from '../i18n/it';

/** Change the email (AC-25 Unverified, AC-33 Verified). Needs the current password. */
export default function ChangeEmailScreen() {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const change = useChangeEmail();

  const error = change.error;
  // Field messages come straight from the 422 body; `?.[0]` is the first message or undefined.
  const emailError = error?.isValidationError ? (error.errors.email?.[0] ?? null) : null;
  const passwordError = error?.isValidationError ? (error.errors.current_password?.[0] ?? null) : null;
  const networkMessage = error?.isNetworkError ? strings.common.networkError : null;

  function submit() {
    if (change.isPending) {
      return;
    }
    change.reset(); // clears the previous errors
    change.mutate(
      { email: email.trim(), current_password: password },
      {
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
        <SubmitButton title={strings.changeEmail.submit} onPress={submit} loading={change.isPending} />
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  content: { gap: 16, padding: 20 },
});
