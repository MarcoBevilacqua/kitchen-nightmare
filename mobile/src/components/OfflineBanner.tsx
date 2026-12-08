import { StyleSheet, Text, View } from 'react-native';

import { strings } from '../i18n/it';
import { useIsOnline } from '../network/useIsOnline';

/** Banner shown on every screen while the device is offline (AC-44); disappears when back online (AC-45). */
export function OfflineBanner() {
  const isOnline = useIsOnline();

  if (isOnline) {
    return null;
  }

  return (
    // role "alert" + polite live region: screen readers announce it without interrupting.
    <View accessible accessibilityRole="alert" accessibilityLiveRegion="polite" style={styles.banner}>
      <Text style={styles.text}>{strings.common.offlineBanner}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  banner: { backgroundColor: '#444', paddingHorizontal: 16, paddingVertical: 8 },
  text: { color: '#fff', fontSize: 14, textAlign: 'center' },
});
