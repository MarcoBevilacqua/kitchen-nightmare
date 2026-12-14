import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View } from 'react-native';

import { formErrorMessage } from '../../../../api/errors';
import type { Receipt } from '../../../../api/types';
import { FormMessage } from '../../../../components/FormMessage';
import { SubmitButton } from '../../../../components/SubmitButton';
import { TextField } from '../../../../components/TextField';
import { strings } from '../../../../i18n/it';
import { formatPurchaseDate, parseItalianDate } from '../../../../receipts/format';
import { useReceipt, useUpdateReceipt } from '../../../../receipts/hooks';
import { useThemeColors } from '../../../../theme/colors';

function EditForm({ receipt }: { receipt: Receipt }) {
  const update = useUpdateReceipt(receipt.id);
  // The form is filled from the Receipt once (useState initial values are read only on the first render).
  const [store, setStore] = useState(receipt.store_name ?? '');
  const [date, setDate] = useState(receipt.purchase_date === null ? '' : formatPurchaseDate(receipt.purchase_date));
  const [total, setTotal] = useState(receipt.printed_total === null ? '' : receipt.printed_total.replace('.', ','));
  const [dateError, setDateError] = useState<string | null>(null);

  const fieldErrors = update.error?.isValidationError ? update.error.errors : {};
  const generalError = formErrorMessage(update.error);

  async function save() {
    const purchaseDate = date.trim() === '' ? null : parseItalianDate(date);
    if (date.trim() !== '' && purchaseDate === null) {
      setDateError(strings.receipts.editForm.invalidDate);
      return;
    }
    setDateError(null);
    try {
      await update.mutateAsync({
        store_name: store.trim() === '' ? null : store.trim(),
        purchase_date: purchaseDate,
        printed_total: total.trim() === '' ? null : total.trim(),
      });
      router.back();
    } catch {
      // A rejected mutateAsync also lands in `update.error`, which the fields below display.
    }
  }

  return (
    <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
      <TextField label={strings.receipts.editForm.store} value={store} onChangeText={setStore} error={fieldErrors.store_name?.[0]} />
      <TextField
        label={strings.receipts.editForm.date}
        value={date}
        onChangeText={setDate}
        keyboardType="numbers-and-punctuation"
        error={dateError ?? fieldErrors.purchase_date?.[0]}
      />
      <TextField
        label={strings.receipts.editForm.printedTotal}
        value={total}
        onChangeText={setTotal}
        keyboardType="decimal-pad"
        error={fieldErrors.printed_total?.[0]}
      />
      <FormMessage message={generalError} type="error" />
      <SubmitButton title={strings.receipts.editForm.save} loading={update.isPending} onPress={() => void save()} />
    </ScrollView>
  );
}

/** AC-25 header fields: store, purchase date (gg/mm/aaaa) and printed total. 422 errors show under each field. */
export default function EditReceiptScreen() {
  const colors = useThemeColors();
  const { id } = useLocalSearchParams<{ id: string }>();
  const receipt = useReceipt(id);

  return (
    <View style={styles.flex}>
      <Stack.Screen options={{ title: strings.receipts.editForm.title, headerShown: true }} />
      {receipt.data ? (
        <EditForm receipt={receipt.data} />
      ) : receipt.isError ? (
        <View style={styles.center}>
          <FormMessage message={formErrorMessage(receipt.error) ?? strings.receipts.notFound} type="error" />
        </View>
      ) : (
        <View style={styles.center}>
          <ActivityIndicator color={colors.text} />
          <Text style={{ color: colors.text }}>{strings.common.loading}</Text>
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { flex: 1, gap: 16, justifyContent: 'center', padding: 20 },
  scroll: { gap: 16, padding: 20 },
});
