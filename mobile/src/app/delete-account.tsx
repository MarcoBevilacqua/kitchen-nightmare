import { router, Stack } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';

import { formErrorMessage } from '../api/errors';
import { useDeleteAccount } from '../auth/hooks';
import { FormMessage } from '../components/FormMessage';
import { PasswordField } from '../components/PasswordField';
import { SubmitButton } from '../components/SubmitButton';
import { strings } from '../i18n/it';

/** AC-38 explain what is deleted and ask for the password, AC-39 delete, AC-41 wrong password. */
export default function DeleteAccountScreen() {
  const [password, setPassword] = useState('');
  const remove = useDeleteAccount();

  const error = remove.error;
  const passwordError = error?.isValidationError ? (error.errors.current_password?.[0] ?? null) : null;
  const networkMessage = formErrorMessage(error);

  function submit() {
    if (remove.isPending) {
      return;
    }
    remove.reset(); // clears the previous errors
    remove.mutate({ current_password: password });
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
      <Stack.Screen options={{ title: strings.deleteAccount.title, headerShown: true }} />
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Text style={styles.warning}>{strings.deleteAccount.warning}</Text>
        <View style={styles.list}>
          {strings.deleteAccount.consequences.map((item) => (
            <View key={item} style={styles.item}>
              <Text>•</Text>
              <Text style={styles.itemText}>{item}</Text>
            </View>
          ))}
        </View>
        <Text>{strings.deleteAccount.catalogNote}</Text>
        <PasswordField
          purpose="current"
          label={strings.fields.currentPassword}
          value={password}
          onChangeText={setPassword}
          error={passwordError}
        />
        <FormMessage message={networkMessage} type="error" />
        <SubmitButton
          title={strings.deleteAccount.submit}
          onPress={submit}
          loading={remove.isPending}
          variant="destructive"
        />
        <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.cancel}>
          <Text style={styles.cancelText}>{strings.common.cancel}</Text>
        </Pressable>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  content: { gap: 16, padding: 20 },
  warning: { fontSize: 16, fontWeight: '600' },
  list: { gap: 6 },
  item: { flexDirection: 'row', gap: 8 },
  itemText: { flex: 1 },
  cancel: { alignItems: 'center', justifyContent: 'center', minHeight: 44 },
  cancelText: { color: '#1a56b0', fontSize: 16 },
});
