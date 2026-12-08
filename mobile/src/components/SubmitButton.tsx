import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';

type Props = {
  title: string;
  onPress: () => void;
  loading?: boolean;
  disabled?: boolean;
  /** Shown as text under the button while it is disabled (e.g. "you are offline", AC-44). */
  disabledReason?: string;
};

/** Primary button. While `loading` it is disabled (no double submission) and flagged busy. */
export function SubmitButton({ title, onPress, loading = false, disabled = false, disabledReason }: Props) {
  const isDisabled = disabled || loading;

  return (
    <View style={styles.container}>
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={title}
        accessibilityState={{ disabled: isDisabled, busy: loading }}
        disabled={isDisabled}
        onPress={onPress}
        style={[styles.button, isDisabled ? styles.buttonDisabled : null]}
      >
        {loading ? <ActivityIndicator color="#fff" /> : <Text style={styles.title}>{title}</Text>}
      </Pressable>
      {disabled && disabledReason ? <Text style={styles.reason}>{disabledReason}</Text> : null}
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
  title: { color: '#fff', fontSize: 16, fontWeight: '700' },
  reason: { color: '#444', fontSize: 14, textAlign: 'center' },
});
