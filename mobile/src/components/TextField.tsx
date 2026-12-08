import { type ReactNode, useEffect } from 'react';
import { AccessibilityInfo, StyleSheet, Text, TextInput, type TextInputProps, View } from 'react-native';

export type TextFieldProps = Omit<TextInputProps, 'style'> & {
  label: string;
  error?: string | null;
  /** Optional element shown at the right of the input (e.g. the show/hide toggle). */
  accessory?: ReactNode;
};

/**
 * A controlled input: the parent owns `value` and updates it in `onChangeText` (like v-model).
 * `...inputProps` forwards every other TextInput prop (autoComplete, keyboardType, ...), so callers
 * can set autofill hints without this component listing them one by one.
 */
export function TextField({ label, error, accessory, ...inputProps }: TextFieldProps) {
  // Announce a new error to screen readers; the effect re-runs only when the message changes.
  useEffect(() => {
    if (error) {
      AccessibilityInfo.announceForAccessibility(error);
    }
  }, [error]);

  return (
    <View style={styles.container}>
      <Text style={styles.label}>{label}</Text>
      <View style={[styles.inputRow, error ? styles.inputRowError : null]}>
        <TextInput
          accessibilityLabel={label}
          aria-invalid={!!error}
          placeholderTextColor="#6b6b6b"
          style={styles.input}
          {...inputProps}
        />
        {accessory}
      </View>
      {/* The error is text (not colour only) and sits in a live region. */}
      {error ? (
        <Text accessibilityLiveRegion="polite" style={styles.error}>
          {error}
        </Text>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  container: { gap: 6 },
  label: { color: '#1c1c1c', fontSize: 16, fontWeight: '600' },
  inputRow: {
    alignItems: 'center',
    borderColor: '#767676',
    borderRadius: 8,
    borderWidth: 1,
    flexDirection: 'row',
    minHeight: 48,
  },
  inputRowError: { borderColor: '#b3261e', borderWidth: 2 },
  input: { color: '#1c1c1c', flex: 1, fontSize: 16, minHeight: 44, paddingHorizontal: 12 },
  error: { color: '#b3261e', fontSize: 14 },
});
