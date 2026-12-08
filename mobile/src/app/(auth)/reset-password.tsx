import { Stack } from 'expo-router';
import { StyleSheet, Text, View } from 'react-native';

/** Placeholder: the real screen arrives in a later task of spec 000. */
export default function Screen() {
  return (
    <View style={styles.container}>
      <Stack.Screen options={{ title: 'Reimposta password', headerShown: true }} />
      <Text style={styles.title}>Reimposta password</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  title: { fontSize: 20, fontWeight: '600' },
});
