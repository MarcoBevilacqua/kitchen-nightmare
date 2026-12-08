import { openBrowserAsync } from 'expo-web-browser';
import { useEffect } from 'react';
import { AccessibilityInfo, Pressable, StyleSheet, Text, View } from 'react-native';

import { legalLinks } from '../config/legal';
import { strings } from '../i18n/it';

type Props = {
  checked: boolean;
  onChange: (checked: boolean) => void;
  error?: string | null;
};

/**
 * Age and Terms confirmation (R8). The checkbox and the text with the links are siblings, not nested:
 * a link press must open the browser without toggling the checkbox.
 */
export function ConsentCheckbox({ checked, onChange, error }: Props) {
  useEffect(() => {
    if (error) {
      AccessibilityInfo.announceForAccessibility(error);
    }
  }, [error]);

  return (
    <View style={styles.container}>
      <View style={styles.row}>
        <Pressable
          accessibilityRole="checkbox"
          accessibilityLabel={strings.consent.label}
          accessibilityState={{ checked }}
          onPress={() => onChange(!checked)}
          style={styles.touchTarget}
        >
          <View style={[styles.box, checked ? styles.boxChecked : null]}>
            {checked ? <Text style={styles.tick}>✓</Text> : null}
          </View>
        </Pressable>
        <Text style={styles.text}>
          {strings.consent.prefix}
          <Text
            accessibilityRole="link"
            onPress={() => openBrowserAsync(legalLinks.termsUrl)}
            style={styles.link}
          >
            {strings.consent.terms}
          </Text>
          {strings.consent.middle}
          <Text
            accessibilityRole="link"
            onPress={() => openBrowserAsync(legalLinks.privacyUrl)}
            style={styles.link}
          >
            {strings.consent.privacy}
          </Text>
          .
        </Text>
      </View>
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
  row: { alignItems: 'center', flexDirection: 'row', gap: 4 },
  touchTarget: { alignItems: 'center', justifyContent: 'center', minHeight: 44, minWidth: 44 },
  box: {
    alignItems: 'center',
    borderColor: '#767676',
    borderRadius: 4,
    borderWidth: 2,
    height: 24,
    justifyContent: 'center',
    width: 24,
  },
  boxChecked: { backgroundColor: '#1a56b0', borderColor: '#1a56b0' },
  tick: { color: '#fff', fontSize: 16, fontWeight: '700' },
  text: { color: '#1c1c1c', flex: 1, fontSize: 15 },
  link: { color: '#1a56b0', textDecorationLine: 'underline' },
  error: { color: '#b3261e', fontSize: 14 },
});
