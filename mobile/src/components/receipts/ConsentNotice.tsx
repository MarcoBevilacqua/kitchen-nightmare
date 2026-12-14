import { StyleSheet, Text, View } from 'react-native';

import { strings } from '../../i18n/it';
import { useThemeColors } from '../../theme/colors';
import { SubmitButton } from '../SubmitButton';

type Props = {
  provider: string; // from the API, so a provider change changes the notice (AC-50)
  onAccept: () => void;
  loading?: boolean;
};

/** AC-50: names the external provider and asks for an explicit "Accetto" before the first upload. */
export function ConsentNotice({ provider, onAccept, loading = false }: Props) {
  const colors = useThemeColors();

  return (
    <View style={styles.container}>
      <Text style={[styles.text, { color: colors.text }]}>{strings.receipts.uploadForm.consentNotice(provider)}</Text>
      <SubmitButton title={strings.receipts.uploadForm.accept} onPress={onAccept} loading={loading} />
    </View>
  );
}

const styles = StyleSheet.create({
  container: { gap: 16 },
  text: { fontSize: 16 },
});
