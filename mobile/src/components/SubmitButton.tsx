import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';

import { strings } from '../i18n/it';
import { useIsOnline } from '../network/useIsOnline';
import { useThemeColors } from '../theme/colors';

type Props = {
  title: string;
  onPress: () => void;
  loading?: boolean;
  disabled?: boolean;
  /** Shown as text under the button while it is disabled (e.g. "you are offline", AC-44). */
  disabledReason?: string;
  /** `destructive` (red) is for irreversible actions such as deleting the account. */
  variant?: 'primary' | 'destructive';
};

/** Primary button. While `loading` it is disabled (no double submission) and flagged busy. */
export function SubmitButton({ title, onPress, loading = false, disabled = false, disabledReason, variant = 'primary' }: Props) {
  const isOnline = useIsOnline();
  const colors = useThemeColors();
  // Offline always disables the button (AC-44); the screen's own reason wins over the generic one.
  const isDisabled = disabled || loading || !isOnline;
  const reason = !isOnline ? (disabledReason ?? strings.common.offlineReason) : disabled ? disabledReason : undefined;

  const isDestructive = variant === 'destructive';
  const backgroundColor = isDestructive
    ? isDisabled
      ? colors.destructiveDisabled
      : colors.destructive
    : isDisabled
      ? colors.primaryDisabled
      : colors.primary;

  return (
    <View style={styles.container}>
      <Pressable
        accessibilityRole="button"
        testID={variant === 'destructive' ? 'submit-destructive' : undefined}
        accessibilityLabel={title}
        accessibilityState={{ disabled: isDisabled, busy: loading }}
        disabled={isDisabled}
        onPress={onPress}
        style={[styles.button, { backgroundColor }]}
      >
        {loading ? <ActivityIndicator color={colors.onPrimary} /> : <Text style={[styles.title, { color: colors.onPrimary }]}>{title}</Text>}
      </Pressable>
      {reason ? <Text style={[styles.reason, { color: colors.secondaryText }]}>{reason}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  container: { gap: 6 },
  button: {
    alignItems: 'center',
    borderRadius: 8,
    justifyContent: 'center',
    minHeight: 48,
    paddingHorizontal: 16,
  },
  title: { fontSize: 16, fontWeight: '700' },
  reason: { fontSize: 14, textAlign: 'center' },
});
