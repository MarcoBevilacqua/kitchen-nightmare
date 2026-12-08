import { router, Stack } from 'expo-router';
import { useState } from 'react';
import { AccessibilityInfo, KeyboardAvoidingView, Platform, ScrollView, StyleSheet } from 'react-native';

import { formErrorMessage } from '../../../api/errors';
import { useChangePassword } from '../../../auth/hooks';
import { FormMessage } from '../../../components/FormMessage';
import { PasswordField } from '../../../components/PasswordField';
import { PasswordRulesHint } from '../../../components/PasswordRulesHint';
import { SubmitButton } from '../../../components/SubmitButton';
import { strings } from '../../../i18n/it';

/** AC-36 change the password (this device stays signed in), AC-37 field errors. */
export default function ChangePasswordScreen() {
  const [current, setCurrent] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  // Error found on the device before calling the API; cleared on every new attempt.
  const [mismatchError, setMismatchError] = useState<string | null>(null);
  const change = useChangePassword();

  const error = change.error;
  const serverError = (field: string): string | null =>
    error?.isValidationError ? (error.errors[field]?.[0] ?? null) : null;
  const networkMessage = formErrorMessage(error);

  function submit() {
    if (change.isPending) {
      return;
    }
    change.reset();
    if (password !== confirmation) {
      setMismatchError(strings.fields.passwordMismatch);
      return;
    }
    setMismatchError(null);
    change.mutate(
      { current_password: current, password, password_confirmation: confirmation },
      {
        onSuccess: () => {
          AccessibilityInfo.announceForAccessibility(strings.changePassword.done);
          router.replace('/profile');
        },
      },
    );
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
      <Stack.Screen options={{ title: strings.changePassword.title, headerShown: true }} />
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <PasswordField
          purpose="current"
          label={strings.fields.currentPassword}
          value={current}
          onChangeText={setCurrent}
          error={serverError('current_password')}
        />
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
        <SubmitButton title={strings.changePassword.submit} onPress={submit} loading={change.isPending} />
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  content: { gap: 16, padding: 20 },
});
