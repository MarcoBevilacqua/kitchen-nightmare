import { Link, Stack } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';

import { strings } from '../../i18n/it';

/** Placeholder home screen. Real screens arrive with specs 001–003. */
export default function HomeScreen() {
  return (
    <View style={styles.container}>
      <Stack.Screen options={{ title: 'Kitchen Nightmare' }} />
      <Text style={styles.title}>Kitchen Nightmare</Text>
      <Link href="/reference-prices" style={styles.link}>
        <Text>{strings.catalog.homeLink}</Text>
      </Link>
      <Link href="/profile" style={styles.link}>
        <Text>{strings.profile.title}</Text>
      </Link>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 16 },
  title: { fontSize: 24, fontWeight: '600' },
  link: { color: '#1a56b0', fontSize: 16, minHeight: 44, paddingVertical: 10 },
});
