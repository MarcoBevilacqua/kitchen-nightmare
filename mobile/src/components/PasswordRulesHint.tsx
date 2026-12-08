import { StyleSheet, Text, View } from 'react-native';

import { strings } from '../i18n/it';

/** The password rules (R5), shown under a new-password field before the User types. */
export function PasswordRulesHint() {
  return (
    <View style={styles.container}>
      <Text style={styles.title}>{strings.password.rulesTitle}</Text>
      {strings.password.rules.map((rule) => (
        <Text key={rule} style={styles.rule}>
          {rule}
        </Text>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  container: { gap: 2 },
  title: { color: '#444', fontSize: 14 },
  rule: { color: '#444', fontSize: 14 },
});
