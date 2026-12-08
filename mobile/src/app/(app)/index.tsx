import { Stack } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';

/** Placeholder home screen. Real screens arrive with specs 000–003. */
export default function HomeScreen() {
  return (
    <View style={styles.container}>
      <Stack.Screen options={{ title: 'Kitchen Nightmare' }} />
      <Text style={styles.title}>Kitchen Nightmare</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  title: { fontSize: 24, fontWeight: '600' },
});
