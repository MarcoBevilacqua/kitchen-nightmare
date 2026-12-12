import { StyleSheet, Text, View } from 'react-native';
import { useThemeColors } from '../theme/colors';

type Props = {
  message?: string | null;
  type?: 'error' | 'info';
};

/** A form-level message. Errors use the `alert` role (announced at once); info uses a polite live region. */
export function FormMessage({ message, type = 'info' }: Props) {
  const colors = useThemeColors(); // hooks must run before the early return below
  if (!message) {
    return null;
  }
  const isError = type === 'error';

  return (
    <View
      accessible={isError}
      accessibilityRole={isError ? 'alert' : undefined}
      style={[
        styles.box,
        isError
          ? { backgroundColor: colors.errorBackground, borderColor: colors.errorBorder }
          : { backgroundColor: colors.infoBackground, borderColor: colors.infoBorder },
      ]}
    >
      <Text accessibilityLiveRegion="polite" style={[styles.text, { color: isError ? colors.errorText : colors.infoText }]}>
        {message}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  box: { borderRadius: 8, borderWidth: 1, padding: 12 },
  text: { fontSize: 15 },
});
