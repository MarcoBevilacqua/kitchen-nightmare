import { router, Stack } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, FlatList, StyleSheet, Text, View } from 'react-native';

import { formErrorMessage } from '../../../api/errors';
import { useSession } from '../../../auth/SessionProvider';
import { filterByName } from '../../../catalog/filter';
import { useCatalogProducts } from '../../../catalog/hooks';
import { PriceRow } from '../../../components/catalog/PriceRow';
import { FormMessage } from '../../../components/FormMessage';
import { SubmitButton } from '../../../components/SubmitButton';
import { TextField } from '../../../components/TextField';
import { strings } from '../../../i18n/it';
import { useThemeColors } from '../../../theme/colors';

/** AC-5 the list (flat, in the server's order), AC-47 name filter, AC-38 and AC-9 labels inside each row. */
export default function ReferencePricesScreen() {
  const colors = useThemeColors();
  const { user } = useSession();
  const [filter, setFilter] = useState('');
  const products = useCatalogProducts();

  let body;
  if (products.isPending) {
    body = (
      <View style={styles.center}>
        <ActivityIndicator color={colors.text} />
        <Text style={{ color: colors.text }}>{strings.common.loading}</Text>
      </View>
    );
  } else if (products.isError) {
    body = (
      <View style={styles.center}>
        <FormMessage message={formErrorMessage(products.error) ?? strings.common.serverError} type="error" />
        <SubmitButton title={strings.common.retry} onPress={() => void products.refetch()} />
      </View>
    );
  } else {
    // The header is an element (not an inline component) so the filter keeps focus while typing.
    const header = (
      <View style={styles.header}>
        {user?.province ? <Text style={[styles.province, { color: colors.text }]}>{strings.catalog.provinceHeader(user.province.name)}</Text> : null}
        <TextField label={strings.catalog.filterLabel} value={filter} onChangeText={setFilter} autoCorrect={false} />
      </View>
    );
    body = (
      <FlatList
        data={filterByName(products.data, filter)}
        keyExtractor={(product) => product.id}
        keyboardShouldPersistTaps="handled"
        ListHeaderComponent={header}
        ListEmptyComponent={<Text style={[styles.empty, { color: colors.text }]}>{strings.catalog.noMatch}</Text>}
        renderItem={({ item }) => (
          <PriceRow
            product={item}
            onPress={() => router.push({ pathname: '/reference-prices/[id]', params: { id: item.id } })}
          />
        )}
        refreshing={products.isRefetching}
        onRefresh={() => void products.refetch()}
      />
    );
  }

  return (
    <View style={styles.flex}>
      <Stack.Screen options={{ title: strings.catalog.title, headerShown: true }} />
      {body}
    </View>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { flex: 1, gap: 16, justifyContent: 'center', padding: 20 },
  header: { gap: 12, padding: 20 },
  province: { fontSize: 16, fontWeight: '600' },
  empty: { fontSize: 16, padding: 20, textAlign: 'center' },
});
