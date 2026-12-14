import { router } from 'expo-router';
import { useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';

import { ApiError } from '../../api/client';
import { formErrorMessage } from '../../api/errors';
import type { CatalogUnit, ReceiptLine, ReceiptLinePayload } from '../../api/types';
import { strings } from '../../i18n/it';
import { decimalToItalian } from '../../receipts/format';
import { useAddReceiptLine, useDeleteReceiptLine, useUpdateReceiptLine } from '../../receipts/hooks';
import { useThemeColors } from '../../theme/colors';
import { FormMessage } from '../FormMessage';
import { SubmitButton } from '../SubmitButton';
import { TextField } from '../TextField';
import { CatalogProductPicker } from './CatalogProductPicker';
import { QuantityText } from './QuantityText';

const UNITS: CatalogUnit[] = ['kg', 'l', 'piece'];

/** "3.96" -> "3,96" for an input field. */
const toInput = (decimal: string | null) => (decimal === null ? '' : decimal.replace('.', ','));

type Props = {
  receiptId: string;
  /** The line being edited (kept live from the cache); undefined = add a new line. */
  line?: ReceiptLine;
};

/** Edit one line, or add a new one. The server decides quantity source and estimates; we only send what changed. */
export function ReceiptLineForm({ receiptId, line }: Props) {
  const colors = useThemeColors();
  const update = useUpdateReceiptLine(receiptId);
  const add = useAddReceiptLine(receiptId);
  const remove = useDeleteReceiptLine(receiptId);

  // Initial values are read once (useState ignores them on later renders), so later server answers
  // do not overwrite what the owner is typing. They are also what "changed" is compared with.
  const [initial] = useState(() => ({
    description: line?.description ?? '',
    quantity: line?.quantity ? decimalToItalian(line.quantity).replace('.', ',') : '',
    unit: line?.unit ?? ('piece' as CatalogUnit),
    price: toInput(line?.line_price ?? null),
    discount: line ? toInput(line.discount) : '',
  }));
  const [description, setDescription] = useState(initial.description);
  const [quantity, setQuantity] = useState(initial.quantity);
  const [unit, setUnit] = useState<CatalogUnit>(initial.unit);
  const [price, setPrice] = useState(initial.price);
  const [discount, setDiscount] = useState(initial.discount);
  const [newProductId, setNewProductId] = useState<string | null>(null); // only used when adding

  const mutation = line ? update : add;
  const fieldErrors = mutation.error?.isValidationError ? mutation.error.errors : {};

  /** 409: the Receipt is no longer editable. Tell the owner, then leave the screen. */
  function handleError(error: unknown) {
    if (error instanceof ApiError && error.status === 409) {
      Alert.alert(error.message, undefined, [{ text: 'OK', onPress: () => router.back() }]);
    }
    // Other errors are shown by the form through `mutation.error`.
  }

  async function save() {
    try {
      if (line) {
        const payload: ReceiptLinePayload = {};
        if (description !== initial.description) payload.description = description;
        if (quantity !== initial.quantity) {
          payload.quantity = quantity.trim() === '' ? null : quantity.trim();
          payload.unit = quantity.trim() === '' ? null : unit;
        }
        if (price !== initial.price) payload.line_price = price.trim() === '' ? null : price.trim();
        if (discount !== initial.discount) payload.discount = discount.trim();
        if (Object.keys(payload).length > 0) {
          await update.mutateAsync({ lineId: line.id, payload });
        }
      } else {
        const payload: ReceiptLinePayload = {};
        if (description.trim() !== '') payload.description = description.trim();
        if (quantity.trim() !== '') {
          payload.quantity = quantity.trim();
          payload.unit = unit;
        }
        if (price.trim() !== '') payload.line_price = price.trim();
        if (discount.trim() !== '') payload.discount = discount.trim();
        if (newProductId !== null) payload.catalog_product = newProductId;
        await add.mutateAsync(payload);
      }
      router.back();
    } catch (error) {
      handleError(error);
    }
  }

  /** Linking changes the quantity on the server (AC-27), so an existing line is saved at once. */
  async function changeProduct(productId: string | null) {
    if (!line) {
      setNewProductId(productId);
      return;
    }
    try {
      await update.mutateAsync({ lineId: line.id, payload: { catalog_product: productId } });
    } catch (error) {
      handleError(error);
    }
  }

  function confirmDelete() {
    if (!line) return;
    Alert.alert(strings.receipts.line.deleteTitle, strings.receipts.line.deleteMessage, [
      { text: strings.common.cancel, style: 'cancel' },
      {
        text: strings.receipts.deleteLine,
        style: 'destructive',
        onPress: async () => {
          try {
            await remove.mutateAsync(line.id);
            router.back();
          } catch (error) {
            handleError(error);
          }
        },
      },
    ]);
  }

  return (
    <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
      {line ? <Text style={{ color: colors.secondaryText }}>{strings.receipts.line.rawText(line.raw_text)}</Text> : null}
      <TextField label={strings.receipts.line.description} value={description} onChangeText={setDescription} error={fieldErrors.description?.[0]} />

      {line ? (
        <View style={styles.current}>
          <Text style={[styles.label, { color: colors.text }]}>{strings.receipts.line.currentQuantity}</Text>
          <QuantityText quantity={line.quantity} unit={line.unit} source={line.quantity_source} />
        </View>
      ) : null}
      <TextField
        label={strings.receipts.line.quantity}
        value={quantity}
        onChangeText={setQuantity}
        keyboardType="decimal-pad"
        error={fieldErrors.quantity?.[0]}
      />
      <View style={styles.units} accessibilityLabel={strings.receipts.line.unit}>
        {UNITS.map((option) => (
          <Pressable
            key={option}
            accessibilityRole="button"
            accessibilityLabel={strings.receipts.line.units[option]}
            accessibilityState={{ selected: unit === option }}
            onPress={() => setUnit(option)}
            style={[styles.unit, { borderColor: unit === option ? colors.primary : colors.border, borderWidth: unit === option ? 2 : 1 }]}
          >
            <Text style={{ color: colors.text, fontWeight: unit === option ? '700' : '400' }}>{strings.receipts.line.units[option]}</Text>
          </Pressable>
        ))}
      </View>
      {fieldErrors.unit?.[0] ? <Text style={{ color: colors.error }}>{fieldErrors.unit[0]}</Text> : null}

      <TextField label={strings.receipts.line.price} value={price} onChangeText={setPrice} keyboardType="decimal-pad" error={fieldErrors.line_price?.[0]} />
      <TextField label={strings.receipts.line.discount} value={discount} onChangeText={setDiscount} keyboardType="decimal-pad" error={fieldErrors.discount?.[0]} />

      <CatalogProductPicker
        value={line ? (line.catalog_product?.id ?? null) : newProductId}
        onChange={(productId) => void changeProduct(productId)}
        error={fieldErrors.catalog_product?.[0]}
      />

      <FormMessage message={formErrorMessage(mutation.error) ?? formErrorMessage(remove.error)} type="error" />
      <SubmitButton title={strings.receipts.line.save} loading={mutation.isPending} onPress={() => void save()} />
      {line ? <SubmitButton title={strings.receipts.line.delete} variant="destructive" loading={remove.isPending} onPress={confirmDelete} /> : null}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  scroll: { gap: 16, padding: 20 },
  label: { fontSize: 16, fontWeight: '600' },
  current: { gap: 4 },
  units: { flexDirection: 'row', gap: 8 },
  unit: { alignItems: 'center', borderRadius: 8, flex: 1, justifyContent: 'center', minHeight: 48 },
});
