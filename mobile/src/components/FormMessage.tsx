import { StyleSheet, Text, View } from 'react-native';

type Props = {
  message?: string | null;
  type?: 'error' | 'info';
};

/** A form-level message. Errors use the `alert` role (announced at once); info uses a polite live region. */
export function FormMessage({ message, type = 'info' }: Props) {
  if (!message) {
    return null;
  }
  const isError = type === 'error';

  return (
    <View
      accessible={isError}
      accessibilityRole={isError ? 'alert' : undefined}
      style={[styles.box, isError ? styles.errorBox : styles.infoBox]}
    >
      <Text accessibilityLiveRegion="polite" style={[styles.text, isError ? styles.errorText : styles.infoText]}>
        {message}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  box: { borderRadius: 8, borderWidth: 1, padding: 12 },
  errorBox: { backgroundColor: '#fdecea', borderColor: '#b3261e' },
  infoBox: { backgroundColor: '#e8f0fe', borderColor: '#1a56b0' },
  text: { fontSize: 15 },
  errorText: { color: '#7a1712' },
  infoText: { color: '#0f3a7d' },
});
