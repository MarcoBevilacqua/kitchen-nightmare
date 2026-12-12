import { StyleSheet, Text } from 'react-native';

import type { CatalogPrice } from '../../api/types';
import { formatReferenceMonth } from '../../format/money';
import { strings } from '../../i18n/it';

/** AC-9 / R10: "Fonte: MIMIT, ottobre 2026". */
export function SourceLine({ price }: { price: CatalogPrice }) {
  return (
    <Text style={styles.text}>{strings.catalog.source(price.source_name, formatReferenceMonth(price.reference_month))}</Text>
  );
}

const styles = StyleSheet.create({ text: { color: '#444', fontSize: 14 } });
