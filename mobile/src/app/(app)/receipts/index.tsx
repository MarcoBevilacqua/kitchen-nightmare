import { router, Stack, type Href } from 'expo-router';
import { ActivityIndicator, FlatList, Pressable, StyleSheet, Text, View } from 'react-native';

import { formErrorMessage } from '../../../api/errors';
import type { ReceiptSummary } from '../../../api/types';
import { FormMessage } from '../../../components/FormMessage';
import { ReceiptStatusBadge } from '../../../components/receipts/ReceiptStatusBadge';
import { SubmitButton } from '../../../components/SubmitButton';
import { formatPrice } from '../../../format/money';
import { strings } from '../../../i18n/it';
import { formatPurchaseDate } from '../../../receipts/format';
import { useReceipts } from '../../../receipts/hooks';
import { useThemeColors } from '../../../theme/colors';

/** The upload screen arrives with task M3; the cast goes away once the route exists. */
const UPLOAD_HREF = '/receipts/new' as Href;

/** One row: store, date, total (printed, else computed), item count and status. */
function ReceiptRow({ receipt }: { receipt: ReceiptSummary }) {
  const colors = useThemeColors();
  const total = receipt.printed_total ?? receipt.computed_total;

  return (
    <Pressable
      accessibilityRole="button"
      onPress={() => router.push(`/receipts/${receipt.id}`)}
      style={[styles.row, { borderBottomColor: colors.divider }]}
    >
      <Text style={[styles.store, { color: colors.text }]}>{receipt.store_name ?? strings.receipts.unknownStore}</Text>
      <Text style={[styles.detail, { color: colors.secondaryText }]}>{formatPurchaseDate(receipt.purchase_date)}</Text>
      <Text style={[styles.total, { color: colors.text }]}>{formatPrice(total)}</Text>
      <Text style={[styles.detail, { color: colors.secondaryText }]}>{strings.receipts.itemsCount(receipt.items_count)}</Text>
      <ReceiptStatusBadge status={receipt.status} />
    </Pressable>
  );
}

/** AC-42 the list (newest first, server order), AC-43 empty state, AC-36 date label. */
export default function ReceiptsScreen() {
  const colors = useThemeColors();
  const receipts = useReceipts();

  let body;
  if (receipts.isPending) {
    body = (
      <View style={styles.center}>
        <ActivityIndicator color={colors.text} />
        <Text style={{ color: colors.text }}>{strings.common.loading}</Text>
      </View>
    );
  } else if (receipts.isError) {
    body = (
      <View style={styles.center}>
        <FormMessage message={formErrorMessage(receipts.error) ?? strings.common.serverError} type="error" />
        <SubmitButton title={strings.common.retry} onPress={() => void receipts.refetch()} />
      </View>
    );
  } else if (receipts.data.length === 0) {
    body = (
      <View style={styles.center}>
        <Text style={[styles.empty, { color: colors.text }]}>{strings.receipts.emptyTitle}</Text>
        <SubmitButton title={strings.receipts.uploadFirst} onPress={() => router.push(UPLOAD_HREF)} />
      </View>
    );
  } else {
    body = (
      <FlatList
        data={receipts.data}
        keyExtractor={(receipt) => receipt.id}
        renderItem={({ item }) => <ReceiptRow receipt={item} />}
        refreshing={receipts.isRefetching}
        onRefresh={() => void receipts.refetch()}
      />
    );
  }

  return (
    <View style={styles.flex}>
      <Stack.Screen
        options={{
          title: strings.receipts.title,
          headerShown: true,
          headerRight: () => (
            <Pressable accessibilityRole="button" onPress={() => router.push(UPLOAD_HREF)} style={styles.headerButton}>
              <Text style={{ color: colors.link, fontSize: 16 }}>{strings.receipts.upload}</Text>
            </Pressable>
          ),
        }}
      />
      {body}
    </View>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { flex: 1, gap: 16, justifyContent: 'center', padding: 20 },
  empty: { fontSize: 18, textAlign: 'center' },
  row: { borderBottomWidth: 1, gap: 4, minHeight: 56, paddingHorizontal: 20, paddingVertical: 12 },
  store: { fontSize: 18, fontWeight: '600' },
  total: { fontSize: 16 },
  detail: { fontSize: 14 },
  headerButton: { justifyContent: 'center', minHeight: 44, paddingHorizontal: 8 },
});
