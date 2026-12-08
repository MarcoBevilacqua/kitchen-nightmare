import { Link, Stack } from 'expo-router';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text } from 'react-native';

import { useSession } from '../auth/SessionProvider';
import { CodeField } from '../components/CodeField';
import { FormMessage } from '../components/FormMessage';
import { SubmitButton } from '../components/SubmitButton';
import { useCodeVerification } from '../hooks/useCodeVerification';
import { strings } from '../i18n/it';

export default function VerifyEmailScreen() {
  const { user, signOut } = useSession();
  const form = useCodeVerification();
  const { countdown } = form;

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
      <Stack.Screen options={{ title: strings.verifyEmail.title, headerShown: true }} />
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        {user ? <Text style={styles.text}>{strings.verifyEmail.sentTo(user.email)}</Text> : null}
        <CodeField label={strings.fields.code} value={form.code} onChangeText={form.setCode} error={form.codeError} />
        <FormMessage message={form.verifyNetworkMessage} type="error" />
        <SubmitButton
          title={strings.verifyEmail.submit}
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
