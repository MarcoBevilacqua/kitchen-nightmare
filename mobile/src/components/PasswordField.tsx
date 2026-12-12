import { useState } from 'react';
import { Pressable, StyleSheet, Text } from 'react-native';

import { strings } from '../i18n/it';
import { TextField, type TextFieldProps } from './TextField';
import { useThemeColors } from '../theme/colors';

type Props = Omit<TextFieldProps, 'secureTextEntry' | 'accessory' | 'autoComplete' | 'textContentType'> & {
  /** 'current' = an existing password (login); 'new' = one being chosen. Drives password-manager autofill. */
  purpose: 'current' | 'new';
};

/** Password input with a show/hide toggle. Visibility is local UI state, so it lives here. */
export function PasswordField({ purpose, ...fieldProps }: Props) {
  const [isVisible, setIsVisible] = useState(false);
  const colors = useThemeColors();
  const toggleLabel = isVisible ? strings.password.hide : strings.password.show;

  return (
    <TextField
      {...fieldProps}
      secureTextEntry={!isVisible}
      autoCapitalize="none"
      autoCorrect={false}
      autoComplete={purpose === 'new' ? 'new-password' : 'current-password'}
      textContentType={purpose === 'new' ? 'newPassword' : 'password'}
      accessory={
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={toggleLabel}
          onPress={() => setIsVisible((visible) => !visible)}
          style={styles.toggle}
        >
          <Text style={[styles.toggleText, { color: colors.link }]}>{isVisible ? strings.password.hideShort : strings.password.showShort}</Text>
        </Pressable>
      }
    />
  );
}

const styles = StyleSheet.create({
  toggle: { alignItems: 'center', justifyContent: 'center', minHeight: 44, minWidth: 44, paddingHorizontal: 12 },
  toggleText: { fontSize: 15, fontWeight: '600' },
});
