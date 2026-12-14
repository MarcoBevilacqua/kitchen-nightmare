import { StyleSheet, Text } from 'react-native';

import type { ReceiptStatus } from '../../api/types';
import { statusLabel } from '../../receipts/format';
import { useThemeColors } from '../../theme/colors';

/** The status is always written out; the colour is only extra (accessibility). */
export function ReceiptStatusBadge({ status }: { status: ReceiptStatus }) {
  const colors = useThemeColors();
  const isProblem = status === 'failed';

  return (
    <Text
      style={[
        styles.badge,
        isProblem
          ? { backgroundColor: colors.errorBackground, color: colors.errorText }
          : { backgroundColor: colors.badgeBackground, color: colors.badgeText },
      ]}
    >
      {statusLabel(status)}
    </Text>
  );
}

const styles = StyleSheet.create({
  badge: { alignSelf: 'flex-start', borderRadius: 4, fontSize: 13, fontWeight: '700', paddingHorizontal: 6, paddingVertical: 2 },
});
