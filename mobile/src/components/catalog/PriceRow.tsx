import { Pressable, StyleSheet, Text, View } from 'react-native';

import type { CatalogProduct } from '../../api/types';
import { formatRange, formatUnitPrice, unitLabel } from '../../format/money';
import { strings } from '../../i18n/it';
import { SourceLine } from './SourceLine';

/** Price block shared by the list row and the detail screen. Labels are text; colour is only extra (a11y). */
export function PriceSummary({ product }: { product: CatalogProduct }) {
  const catalog = product.catalog_price;
  const range = catalog ? formatRange(catalog.min, catalog.max) : null;

  return (
    <View style={styles.summary}>
      {product.is_overridden && product.user_price !== null ? (
        <View style={styles.line}>
          <Text style={styles.badge}>{strings.catalog.overriddenBadge}</Text>
          <Text style={styles.price}>{strings.catalog.yourPriceValue(formatUnitPrice(product.user_price, product.unit))}</Text>
        </View>
      ) : null}
      {product.is_overridden && catalog ? (
        <Text style={styles.detail}>{strings.catalog.referencePrice(formatUnitPrice(catalog.average, product.unit))}</Text>
      ) : null}
      {!product.is_overridden ? <Text style={styles.price}>{formatUnitPrice(product.price, product.unit)}</Text> : null}
      {catalog?.is_roma_price ? <Text style={styles.detail}>{strings.catalog.romaPrice}</Text> : null}
      {range ? (
        <Text style={styles.detail}>{strings.catalog.rangeLine(`${range} €/${unitLabel(product.unit)}`)}</Text>
      ) : null}
      {catalog ? <SourceLine price={catalog} /> : null}
    </View>
  );
}

/** One entry of the Reference price list. */
export function PriceRow({ product, onPress }: { product: CatalogProduct; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" onPress={onPress} style={styles.row}>
      <Text style={styles.name}>{product.name}</Text>
      <PriceSummary product={product} />
    </Pressable>
  );
}

const styles = StyleSheet.create({
  row: { borderBottomColor: '#ddd', borderBottomWidth: 1, gap: 4, minHeight: 56, paddingHorizontal: 20, paddingVertical: 12 },
  name: { color: '#1c1c1c', fontSize: 18, fontWeight: '600' },
  summary: { gap: 2 },
  line: { alignItems: 'center', flexDirection: 'row', gap: 8 },
  price: { color: '#1c1c1c', fontSize: 16 },
  detail: { color: '#444', fontSize: 14 },
  badge: { backgroundColor: '#e8f0fe', borderRadius: 4, color: '#0f3a7d', fontSize: 13, fontWeight: '700', paddingHorizontal: 6, paddingVertical: 2 },
});
