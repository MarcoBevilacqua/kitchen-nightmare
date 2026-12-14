import { Link, Stack } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';

import { strings } from '../../i18n/it';
import { useThemeColors } from '../../theme/colors';

/** Placeholder home screen. Real screens arrive with specs 001–003. */
export default function HomeScreen() {
  const colors = useThemeColors();
  return (
    <View style={styles.container}>
      <Stack.Screen options={{ title: 'Kitchen Nightmare' }} />
      <Text style={[styles.title, { color: colors.text }]}>Kitchen Nightmare</Text>
      <Link href="/reference-prices" style={[styles.link, { color: colors.link }]}>
        <Text>{strings.catalog.homeLink}</Text>
      </Link>
      <Link href="/receipts" style={[styles.link, { color: colors.link }]}>
        <Text>{strings.receipts.homeLink}</Text>
      </Link>
      <Link href="/profile" style={[styles.link, { color: colors.link }]}>
        <Text>{strings.profile.title}</Text>
      </Link>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 16 },
  title: { fontSize: 24, fontWeight: '600' },
  link: { fontSize: 16, minHeight: 44, paddingVertical: 10 },
});
