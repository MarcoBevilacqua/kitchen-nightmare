import { useState } from 'react';
import { ActivityIndicator, FlatList, Modal, Pressable, StyleSheet, Text, View } from 'react-native';

import { formErrorMessage } from '../../api/errors';
import { filterByName } from '../../catalog/filter';
import { useCatalogProducts } from '../../catalog/hooks';
import { strings } from '../../i18n/it';
import { useThemeColors } from '../../theme/colors';
import { FormMessage } from '../FormMessage';
import { SubmitButton } from '../SubmitButton';
import { TextField } from '../TextField';

type Props = {
  /** Id of the linked Catalog product, or null. */
  value: string | null;
  /** Called with the tapped product's id, or null when the owner unlinks. */
  onChange: (productId: string | null) => void;
  error?: string | null;
};

/** Link a line to a Catalog product: a button opens a modal with a name filter over the catalog list. */
export function CatalogProductPicker({ value, onChange, error }: Props) {
  const colors = useThemeColors();
  const [open, setOpen] = useState(false);
  const [search, setSearch] = useState('');
  const products = useCatalogProducts();

  const linkedName = products.data?.find((product) => product.id === value)?.name ?? null;

  function close() {
    setOpen(false);
    setSearch('');
  }

  function choose(productId: string) {
    onChange(productId);
    close();
  }

  return (
    <View style={styles.container}>
      <Text style={[styles.value, { color: value ? colors.text : colors.secondaryText }]}>
        {value ? strings.receipts.line.linked(linkedName ?? '…') : strings.receipts.line.noProduct}
      </Text>
      <SubmitButton title={strings.receipts.line.linkProduct} onPress={() => setOpen(true)} />
      {value ? <SubmitButton title={strings.receipts.line.unlink} onPress={() => onChange(null)} /> : null}
      {error ? <Text style={[styles.error, { color: colors.error }]}>{error}</Text> : null}

      <Modal visible={open} animationType="slide" onRequestClose={close}>
        {/* A Modal is drawn outside the navigation theme, so it needs its own background. */}
        <View style={[styles.modal, { backgroundColor: colors.background }]}>
          <TextField label={strings.catalog.filterLabel} value={search} onChangeText={setSearch} autoCorrect={false} />
          {products.isPending ? (
            <ActivityIndicator color={colors.text} />
          ) : products.isError ? (
            <View style={styles.container}>
              <FormMessage message={formErrorMessage(products.error) ?? strings.common.serverError} type="error" />
              <SubmitButton title={strings.common.retry} onPress={() => void products.refetch()} />
            </View>
          ) : (
            <FlatList
              data={filterByName(products.data, search)}
              keyExtractor={(product) => product.id}
              keyboardShouldPersistTaps="handled"
              ListEmptyComponent={<Text style={{ color: colors.text }}>{strings.catalog.noMatch}</Text>}
              renderItem={({ item }) => (
                <Pressable accessibilityRole="button" accessibilityLabel={item.name} onPress={() => choose(item.id)} style={styles.row}>
                  <Text style={[styles.value, { color: colors.text }]}>{item.name}</Text>
                </Pressable>
              )}
            />
          )}
          <Pressable accessibilityRole="button" accessibilityLabel={strings.receipts.line.close} onPress={close} style={styles.row}>
            <Text style={[styles.value, { color: colors.link }]}>{strings.receipts.line.close}</Text>
          </Pressable>
        </View>
      </Modal>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { gap: 8 },
  value: { fontSize: 16 },
  error: { fontSize: 14 },
  modal: { flex: 1, gap: 16, padding: 20, paddingTop: 48 },
  row: { justifyContent: 'center', minHeight: 48, paddingVertical: 8 },
});
