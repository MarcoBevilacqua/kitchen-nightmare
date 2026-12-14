import type { ReactNode } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';

import type { ReceiptLine } from '../../api/types';
import { formatPrice } from '../../format/money';
import { strings } from '../../i18n/it';
import { formatPack } from '../../receipts/format';
import { useThemeColors } from '../../theme/colors';
import { QuantityText } from './QuantityText';

type Props = {
  line: ReceiptLine;
  /** Confirm errors for this line (AC-32). */
  errors?: string[];
  /** Makes the row pressable (opens the line screen). Omit for a read-only row. */
  onPress?: () => void;
  /** Action buttons shown under the row (Converti / Elimina). */
  children?: ReactNode;
};

/** One receipt line. An unrecognised line is highlighted by a border AND the text "Da risolvere". */
export function ReceiptLineRow({ line, errors = [], onPress, children }: Props) {
  const colors = useThemeColors();
  const isUnrecognised = line.kind === 'unrecognised';
  const hasDiscount = line.discount !== '0.00' && Number(line.discount) > 0;

  const content = (
    <View style={styles.content}>
      {isUnrecognised ? (
        <>
          <Text style={[styles.flag, { backgroundColor: colors.errorBackground, color: colors.errorText }]}>{strings.receipts.unresolved}</Text>
          <Text style={[styles.title, { color: colors.text }]}>{line.raw_text}</Text>
        </>
      ) : (
        <>
          <Text style={[styles.title, { color: colors.text }]}>{line.description || strings.receipts.noDescription}</Text>
          <QuantityText quantity={line.quantity} unit={line.unit} source={line.quantity_source} />
          {line.pack ? <Text style={[styles.detail, { color: colors.secondaryText }]}>{formatPack(line.pack)}</Text> : null}
          <Text style={[styles.price, { color: colors.text }]}>{line.line_price !== null ? formatPrice(line.line_price) : strings.receipts.noQuantity}</Text>
          {hasDiscount ? <Text style={[styles.detail, { color: colors.secondaryText }]}>{strings.receipts.discount(formatPrice(line.discount))}</Text> : null}
          {line.catalog_product ? (
            <Text style={[styles.detail, { color: colors.secondaryText }]}>{strings.receipts.linkedProduct(line.catalog_product.name)}</Text>
          ) : null}
        </>
      )}
      {errors.map((message) => (
        <Text key={message} style={[styles.error, { color: colors.error }]}>
          {message}
        </Text>
      ))}
    </View>
  );

  return (
    <View
      style={[
        styles.row,
        { borderBottomColor: colors.divider },
        isUnrecognised || errors.length > 0 ? { borderColor: colors.error, borderWidth: 2 } : null,
      ]}
    >
      {onPress ? (
        <Pressable accessibilityRole="button" onPress={onPress}>
          {content}
        </Pressable>
      ) : (
        content
      )}
      {children}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { borderBottomWidth: 1, borderRadius: 4, gap: 8, paddingHorizontal: 12, paddingVertical: 10 },
  content: { gap: 4, minHeight: 44 },
  title: { fontSize: 17, fontWeight: '600' },
  detail: { fontSize: 14 },
  price: { fontSize: 16 },
  error: { fontSize: 14 },
  flag: { alignSelf: 'flex-start', borderRadius: 4, fontSize: 13, fontWeight: '700', paddingHorizontal: 6, paddingVertical: 2 },
});
