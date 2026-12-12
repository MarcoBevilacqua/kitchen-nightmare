import { StyleSheet, Text } from 'react-native';

import type { CatalogPrice } from '../../api/types';
import { formatReferenceMonth } from '../../format/money';
import { strings } from '../../i18n/it';
import { useThemeColors } from '../../theme/colors';

/** AC-9 / R10: "Fonte: MIMIT, ottobre 2026". */
export function SourceLine({ price }: { price: CatalogPrice }) {
  const colors = useThemeColors();
  return (
    <Text style={[styles.text, { color: colors.secondaryText }]}>{strings.catalog.source(price.source_name, formatReferenceMonth(price.reference_month))}</Text>
  );
}

const styles = StyleSheet.create({ text: { fontSize: 14 } });
