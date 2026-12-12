import { Pressable, StyleSheet, Text, View } from 'react-native';

import type { CatalogProduct } from '../../api/types';
import { formatRange, formatUnitPrice, unitLabel } from '../../format/money';
import { strings } from '../../i18n/it';
import { SourceLine } from './SourceLine';
import { useThemeColors } from '../../theme/colors';

/** Price block shared by the list row and the detail screen. Labels are text; colour is only extra (a11y). */
export function PriceSummary({ product }: { product: CatalogProduct }) {
  const colors = useThemeColors();
  const catalog = product.catalog_price;
  const range = catalog ? formatRange(catalog.min, catalog.max) : null;

  return (
    <View style={styles.summary}>
      {product.is_overridden && product.user_price !== null ? (
        <View style={styles.line}>
          <Text style={[styles.badge, { backgroundColor: colors.badgeBackground, color: colors.badgeText }]}>{strings.catalog.overriddenBadge}</Text>
          <Text style={[styles.price, { color: colors.text }]}>{strings.catalog.yourPriceValue(formatUnitPrice(product.user_price, product.unit))}</Text>
        </View>
      ) : null}
      {product.is_overridden && catalog ? (
        <Text style={[styles.detail, { color: colors.secondaryText }]}>{strings.catalog.referencePrice(formatUnitPrice(catalog.average, product.unit))}</Text>
      ) : null}
      {!product.is_overridden ? <Text style={[styles.price, { color: colors.text }]}>{formatUnitPrice(product.price, product.unit)}</Text> : null}
      {catalog?.is_roma_price ? <Text style={[styles.detail, { color: colors.secondaryText }]}>{strings.catalog.romaPrice}</Text> : null}
      {range ? (
        <Text style={[styles.detail, { color: colors.secondaryText }]}>{strings.catalog.rangeLine(`${range} €/${unitLabel(product.unit)}`)}</Text>
      ) : null}
      {catalog ? <SourceLine price={catalog} /> : null}
    </View>
  );
}

/** One entry of the Reference price list. */
export function PriceRow({ product, onPress }: { product: CatalogProduct; onPress: () => void }) {
  const colors = useThemeColors();
  return (
    <Pressable accessibilityRole="button" onPress={onPress} style={[styles.row, { borderBottomColor: colors.divider }]}>
      <Text style={[styles.name, { color: colors.text }]}>{product.name}</Text>
      <PriceSummary product={product} />
    </Pressable>
  );
}

const styles = StyleSheet.create({
  row: { borderBottomWidth: 1, gap: 4, minHeight: 56, paddingHorizontal: 20, paddingVertical: 12 },
  name: { fontSize: 18, fontWeight: '600' },
  summary: { gap: 2 },
  line: { alignItems: 'center', flexDirection: 'row', gap: 8 },
  price: { fontSize: 16 },
  detail: { fontSize: 14 },
  badge: { borderRadius: 4, fontSize: 13, fontWeight: '700', paddingHorizontal: 6, paddingVertical: 2 },
});
