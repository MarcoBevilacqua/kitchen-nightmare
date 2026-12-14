import { Stack, useLocalSearchParams } from 'expo-router';
import { View } from 'react-native';

import { ReceiptLineForm } from '../../../../../components/receipts/ReceiptLineForm';
import { strings } from '../../../../../i18n/it';

/** AC-20, AC-25: add a line by hand. */
export default function NewLineScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();

  return (
    <View style={{ flex: 1 }}>
      <Stack.Screen options={{ title: strings.receipts.line.newTitle, headerShown: true }} />
      <ReceiptLineForm receiptId={id} />
    </View>
  );
}
