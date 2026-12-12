import { router, Stack } from 'expo-router';
import { KeyboardAvoidingView, Platform, ScrollView, StyleSheet, Text } from 'react-native';

import { useSession } from '../../../auth/SessionProvider';
import { CodeField } from '../../../components/CodeField';
import { FormMessage } from '../../../components/FormMessage';
import { SubmitButton } from '../../../components/SubmitButton';
import { useCodeVerification } from '../../../hooks/useCodeVerification';
import { strings } from '../../../i18n/it';
import { useThemeColors } from '../../../theme/colors';

/** Confirm a new email (Verified User): the code goes to `pending_email`; on success back to Profile. */
export default function ConfirmEmailScreen() {
  const colors = useThemeColors();
  const { user } = useSession();
  const form = useCodeVerification({ onVerified: () => router.replace('/profile') });
  const { countdown } = form;

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
      <Stack.Screen options={{ title: strings.confirmEmail.title, headerShown: true }} />
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        {user?.pending_email ? <Text style={[styles.text, { color: colors.text }]}>{strings.confirmEmail.sentTo(user.pending_email)}</Text> : null}
        <CodeField label={strings.fields.code} value={form.code} onChangeText={form.setCode} error={form.codeError} />
        <FormMessage message={form.verifyNetworkMessage} type="error" />
        <SubmitButton
          title={strings.confirmEmail.submit}
          onPress={form.submit}
          loading={form.isVerifying}
          disabled={form.code.length !== 6}
        />
        <FormMessage message={form.sentMessage} type="info" />
        <FormMessage message={form.resendNetworkMessage} type="error" />
        <FormMessage message={form.throttleMessage} type="error" />
        <SubmitButton
          title={countdown.isRunning ? strings.verifyEmail.resendIn(countdown.secondsLeft) : strings.verifyEmail.resend}
          onPress={form.sendNewCode}
          loading={form.isResending}
          disabled={countdown.isRunning}
        />
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  content: { gap: 16, padding: 20 },
  text: { fontSize: 16 },
});
