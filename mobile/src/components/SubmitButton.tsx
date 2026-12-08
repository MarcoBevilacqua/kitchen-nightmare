import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';

import { strings } from '../i18n/it';
import { useIsOnline } from '../network/useIsOnline';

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
  // Offline always disables the button (AC-44); the screen's own reason wins over the generic one.
  const isDisabled = disabled || loading || !isOnline;
  const reason = !isOnline ? (disabledReason ?? strings.common.offlineReason) : disabled ? disabledReason : undefined;

  return (
    <View style={styles.container}>
      <Pressable
        accessibilityRole="button"
        testID={variant === 'destructive' ? 'submit-destructive' : undefined}
        accessibilityLabel={title}
        accessibilityState={{ disabled: isDisabled, busy: loading }}
        disabled={isDisabled}
        onPress={onPress}
        style={[
          styles.button,
          variant === 'destructive' ? styles.buttonDestructive : null,
          isDisabled ? (variant === 'destructive' ? styles.buttonDestructiveDisabled : styles.buttonDisabled) : null,
        ]}
      >
        {loading ? <ActivityIndicator color="#fff" /> : <Text style={styles.title}>{title}</Text>}
      </Pressable>
      {reason ? <Text style={styles.reason}>{reason}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  container: { gap: 6 },
  button: {
    alignItems: 'center',
    backgroundColor: '#1a56b0',
    borderRadius: 8,
    justifyContent: 'center',
    minHeight: 48,
    paddingHorizontal: 16,
  },
  buttonDisabled: { backgroundColor: '#7f9cc9' },
  buttonDestructive: { backgroundColor: '#b3261e' },
  buttonDestructiveDisabled: { backgroundColor: '#d9908b' },
  title: { color: '#fff', fontSize: 16, fontWeight: '700' },
  reason: { color: '#444', fontSize: 14, textAlign: 'center' },
});
