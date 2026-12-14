import { Stack, useLocalSearchParams } from 'expo-router';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';

import { formErrorMessage } from '../../../../../api/errors';
import { FormMessage } from '../../../../../components/FormMessage';
import { ReceiptLineForm } from '../../../../../components/receipts/ReceiptLineForm';
import { strings } from '../../../../../i18n/it';
import { useReceipt } from '../../../../../receipts/hooks';
import { useThemeColors } from '../../../../../theme/colors';

/** AC-25, AC-27 to AC-29, AC-38: edit one line. The line is read from the Receipt cache. */
export default function EditLineScreen() {
  const colors = useThemeColors();
  const { id, lineId } = useLocalSearchParams<{ id: string; lineId: string }>();
  const receipt = useReceipt(id);
  const line = receipt.data?.lines?.find((candidate) => candidate.id === lineId);

  let body;
  if (line) {
    body = <ReceiptLineForm receiptId={id} line={line} />;
  } else if (receipt.isError) {
    body = <FormMessage message={formErrorMessage(receipt.error) ?? strings.common.serverError} type="error" />;
  } else if (receipt.isPending || receipt.isFetching) {
    body = (
      <>
        <ActivityIndicator color={colors.text} />
        <Text style={{ color: colors.text }}>{strings.common.loading}</Text>
      </>
    );
  } else {
    body = <Text style={{ color: colors.text }}>{strings.receipts.line.notFound}</Text>;
  }

  return (
    <View style={line ? styles.flex : styles.center}>
      <Stack.Screen options={{ title: strings.receipts.line.editTitle, headerShown: true }} />
      {body}
    </View>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { flex: 1, gap: 16, justifyContent: 'center', padding: 20 },
});
