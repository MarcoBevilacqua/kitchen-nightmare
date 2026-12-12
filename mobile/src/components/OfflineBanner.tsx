import { StyleSheet, Text, View } from 'react-native';

import { strings } from '../i18n/it';
import { useIsOnline } from '../network/useIsOnline';
import { useThemeColors } from '../theme/colors';

/** Banner shown on every screen while the device is offline (AC-44); disappears when back online (AC-45). */
export function OfflineBanner() {
  const isOnline = useIsOnline();
  const colors = useThemeColors();

  if (isOnline) {
    return null;
  }

  return (
    // role "alert" + polite live region: screen readers announce it without interrupting.
    <View accessible accessibilityRole="alert" accessibilityLiveRegion="polite" style={[styles.banner, { backgroundColor: colors.bannerBackground }]}>
      <Text style={[styles.text, { color: colors.bannerText }]}>{strings.common.offlineBanner}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  banner: { paddingHorizontal: 16, paddingVertical: 8 },
  text: { fontSize: 14, textAlign: 'center' },
});
