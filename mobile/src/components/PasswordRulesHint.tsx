import { StyleSheet, Text, View } from 'react-native';

import { strings } from '../i18n/it';
import { useThemeColors } from '../theme/colors';

/** The password rules (R5), shown under a new-password field before the User types. */
export function PasswordRulesHint() {
  const colors = useThemeColors();
  return (
    <View style={styles.container}>
      <Text style={[styles.title, { color: colors.secondaryText }]}>{strings.password.rulesTitle}</Text>
      {strings.password.rules.map((rule) => (
        <Text key={rule} style={[styles.rule, { color: colors.secondaryText }]}>
          {rule}
        </Text>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  container: { gap: 2 },
  title: { fontSize: 14 },
  rule: { fontSize: 14 },
});
