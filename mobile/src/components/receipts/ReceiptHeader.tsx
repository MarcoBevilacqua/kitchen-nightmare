import { StyleSheet, Text, View } from 'react-native';

import type { ReceiptSummary } from '../../api/types';
import { formatPrice } from '../../format/money';
import { strings } from '../../i18n/it';
import { formatPurchaseDate } from '../../receipts/format';
import { useThemeColors } from '../../theme/colors';
import { ReceiptStatusBadge } from './ReceiptStatusBadge';

/** Store, date, totals and status. `Pick` = the screen needs only these fields, so a list row works too. */
export function ReceiptHeader({
  receipt,
}: {
  receipt: Pick<ReceiptSummary, 'store_name' | 'purchase_date' | 'printed_total' | 'computed_total' | 'status'>;
}) {
  const colors = useThemeColors();
  return (
    <View style={styles.container}>
      <Text style={[styles.store, { color: colors.text }]}>{receipt.store_name ?? strings.receipts.unknownStore}</Text>
      <Text style={[styles.detail, { color: colors.secondaryText }]}>{formatPurchaseDate(receipt.purchase_date)}</Text>
      {receipt.printed_total !== null ? (
        <Text style={[styles.detail, { color: colors.text }]}>{strings.receipts.printedTotal(formatPrice(receipt.printed_total))}</Text>
      ) : null}
      <Text style={[styles.detail, { color: colors.text }]}>{strings.receipts.computedTotal(formatPrice(receipt.computed_total))}</Text>
      <ReceiptStatusBadge status={receipt.status} />
    </View>
  );
}

const styles = StyleSheet.create({
  container: { gap: 4 },
  store: { fontSize: 20, fontWeight: '700' },
  detail: { fontSize: 16 },
});
