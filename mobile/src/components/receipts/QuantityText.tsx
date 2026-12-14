import { StyleSheet, Text, View } from 'react-native';

import type { CatalogUnit, QuantitySource } from '../../api/types';
import { formatQuantity, quantitySourceLabel } from '../../receipts/format';
import { useThemeColors } from '../../theme/colors';

/** The source label as text ("stimata", "inserita da te", ...); colour is only extra (AC-35). */
export function QuantitySourceBadge({ source }: { source: QuantitySource }) {
  const colors = useThemeColors();
  const label = quantitySourceLabel(source);
  if (label === null) {
    return null;
  }
  return <Text style={[styles.badge, { backgroundColor: colors.badgeBackground, color: colors.badgeText }]}>{label}</Text>;
}

/** A quantity with its source label. An unknown quantity shows "—" plus "quantità sconosciuta" (AC-35). */
export function QuantityText({ quantity, unit, source }: { quantity: string | null; unit: CatalogUnit | null; source: QuantitySource }) {
  const colors = useThemeColors();
  return (
    <View style={styles.row}>
      <Text style={[styles.quantity, { color: colors.text }]}>{formatQuantity(quantity, unit)}</Text>
      <QuantitySourceBadge source={source} />
    </View>
  );
}

const styles = StyleSheet.create({
  row: { alignItems: 'center', flexDirection: 'row', gap: 8 },
  quantity: { fontSize: 16 },
  badge: { borderRadius: 4, fontSize: 13, fontWeight: '700', paddingHorizontal: 6, paddingVertical: 2 },
});
