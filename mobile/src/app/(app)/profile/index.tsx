import { Link, Stack } from 'expo-router';
import { useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';

import { formErrorMessage } from '../../../api/errors';
import { useSession } from '../../../auth/SessionProvider';
import { useUpdateName } from '../../../auth/hooks';
import { FormMessage } from '../../../components/FormMessage';
import { SubmitButton } from '../../../components/SubmitButton';
import { TextField } from '../../../components/TextField';
import { strings } from '../../../i18n/it';
import { useThemeColors } from '../../../theme/colors';

/** AC-31 profile, AC-32 inline name edit, AC-33 pending email notice, AC-16/AC-46 sign out. */
export default function ProfileScreen() {
  const colors = useThemeColors();
  const { user, signOut } = useSession();
  const [isEditing, setIsEditing] = useState(false);
  const [name, setName] = useState('');
  const update = useUpdateName();

  if (!user) {
    return null; // the route guard only shows this screen with a signed-in user
  }

  const nameError = update.error?.isValidationError ? (update.error.errors.name?.[0] ?? null) : null;
  const networkMessage = formErrorMessage(update.error);

  function startEditing() {
    update.reset();
    setName(user?.name ?? '');
    setIsEditing(true);
  }

  function cancelEditing() {
    update.reset();
    setIsEditing(false);
  }

  function save() {
    if (update.isPending) {
      return;
    }
    update.reset();
    update.mutate({ name: name.trim() }, { onSuccess: () => setIsEditing(false) });
  }

  return (
    <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
      <Stack.Screen options={{ title: strings.profile.title, headerShown: true }} />

      {isEditing ? (
        <View style={styles.block}>
          <TextField
            label={strings.fields.name}
            value={name}
            onChangeText={setName}
            error={nameError}
            autoComplete="name"
          />
          <FormMessage message={networkMessage} type="error" />
          <SubmitButton title={strings.profile.save} onPress={save} loading={update.isPending} />
          <Pressable accessibilityRole="button" onPress={cancelEditing} style={styles.action}>
            <Text style={[styles.actionText, { color: colors.link }]}>{strings.common.cancel}</Text>
          </Pressable>
        </View>
      ) : (
        <View style={styles.block}>
          <Text style={[styles.name, { color: colors.text }]}>{user.name}</Text>
          <Pressable accessibilityRole="button" onPress={startEditing} style={styles.action}>
            <Text style={[styles.actionText, { color: colors.link }]}>{strings.profile.editName}</Text>
          </Pressable>
        </View>
      )}

      <Text style={[styles.email, { color: colors.text }]}>{user.email}</Text>
      {user.pending_email ? (
        <View style={styles.block}>
          <Text style={{ color: colors.text }}>{strings.profile.pendingEmail(user.pending_email)}</Text>
          <Link href="/profile/confirm-email" style={[styles.link, { color: colors.link }]}>
            <Text>{strings.profile.enterCode}</Text>
          </Link>
        </View>
      ) : null}

      <Link href="/change-email" style={[styles.link, { color: colors.link }]}>
        <Text>{strings.profile.changeEmail}</Text>
      </Link>
      <Link href="/profile/change-password" style={[styles.link, { color: colors.link }]}>
        <Text>{strings.profile.changePassword}</Text>
      </Link>
      <Link href="/delete-account" style={[styles.link, { color: colors.link }]}>
        <Text>{strings.profile.deleteAccount}</Text>
      </Link>

      {/* A plain Pressable, not SubmitButton: signing out must keep working offline (AC-46). */}
      <Pressable accessibilityRole="button" onPress={() => void signOut()} style={styles.action}>
        <Text style={[styles.actionText, { color: colors.link }]}>{strings.profile.signOut}</Text>
      </Pressable>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  content: { gap: 16, padding: 20 },
  block: { gap: 8 },
  name: { fontSize: 22, fontWeight: '600' },
  email: { fontSize: 16 },
  action: { alignItems: 'center', justifyContent: 'center', minHeight: 44 },
  actionText: { fontSize: 16 },
  link: { fontSize: 16, minHeight: 44, paddingVertical: 10 },
});
