import { router, Stack, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, Alert, KeyboardAvoidingView, Platform, ScrollView, StyleSheet, Text, View } from 'react-native';

import { ApiError } from '../../../api/client';
import { formErrorMessage } from '../../../api/errors';
import type { CatalogProduct } from '../../../api/types';
import { useCatalogProduct, useRemoveOverride, useSetOverride } from '../../../catalog/hooks';
import { PriceSummary } from '../../../components/catalog/PriceRow';
import { FormMessage } from '../../../components/FormMessage';
import { SubmitButton } from '../../../components/SubmitButton';
import { TextField } from '../../../components/TextField';
import { formatAmount, unitLabel } from '../../../format/money';
import { strings } from '../../../i18n/it';
import { useThemeColors } from '../../../theme/colors';

/** AC-9 the catalog price with its source, AC-3 / AC-7 set my price, AC-8 remove it. Nothing about the product is editable (AC-17). */
export default function ReferencePriceDetailScreen() {
  const colors = useThemeColors();
  const { id } = useLocalSearchParams<{ id: string }>();
  const product = useCatalogProduct(id);
  const error = product.error;

  let body;
  if (error instanceof ApiError && error.status === 404) {
    body = (
      <View style={styles.center}>
        <Text style={[styles.title, { color: colors.text }]}>{strings.catalog.notFound}</Text>
        <SubmitButton title={strings.common.back} onPress={() => router.back()} />
      </View>
    );
  } else if (product.data) {
    body = <ProductDetail product={product.data} />;
  } else if (error) {
    body = (
      <View style={styles.center}>
        <FormMessage message={formErrorMessage(error) ?? strings.common.serverError} type="error" />
        <SubmitButton title={strings.common.retry} onPress={() => void product.refetch()} />
      </View>
    );
  } else {
    body = (
      <View style={styles.center}>
        <ActivityIndicator color={colors.text} />
        <Text style={{ color: colors.text }}>{strings.common.loading}</Text>
      </View>
    );
  }

  return (
    <>
      <Stack.Screen options={{ title: product.data?.name ?? strings.catalog.title, headerShown: true }} />
      {body}
    </>
  );
}

/** The price form lives here so its text starts from the loaded product (`useState` reads its initial value once). */
function ProductDetail({ product }: { product: CatalogProduct }) {
  const colors = useThemeColors();
  const [price, setPrice] = useState(product.user_price === null ? '' : formatAmount(product.user_price));
  const [saved, setSaved] = useState(false);
  const setOverride = useSetOverride(product.id);
  const removeOverride = useRemoveOverride(product.id);

  const fieldError = setOverride.error?.isValidationError ? (setOverride.error.errors.price?.[0] ?? null) : null;
  const message = formErrorMessage(setOverride.error) ?? formErrorMessage(removeOverride.error);

  function save() {
    if (setOverride.isPending) {
      return;
    }
    setOverride.reset();
    setSaved(false);
    setOverride.mutate(
      { price: price.trim() },
      {
        onSuccess: (updated) => {
          setPrice(updated.user_price === null ? '' : formatAmount(updated.user_price));
          setSaved(true);
        },
      },
    );
  }

  function confirmRemove() {
    // Plain confirmation (no consequences to explain in the MVP).
    Alert.alert(strings.catalog.removeTitle, strings.catalog.removeMessage, [
      { text: strings.common.cancel, style: 'cancel' },
      {
        text: strings.catalog.removeConfirm,
        style: 'destructive',
        onPress: () => {
          setSaved(false);
          removeOverride.mutate(undefined, { onSuccess: () => setPrice('') });
        },
      },
    ]);
  }

  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.flex}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Text style={[styles.title, { color: colors.text }]}>{product.name}</Text>
        <Text style={{ color: colors.text }}>{strings.catalog.unit(unitLabel(product.unit))}</Text>
        <PriceSummary product={product} />
        <TextField
          label={strings.catalog.yourPrice}
          value={price}
          onChangeText={setPrice}
          keyboardType="decimal-pad"
          error={fieldError}
        />
        <FormMessage message={message} type="error" />
        <FormMessage message={saved ? strings.catalog.saved : null} />
        <SubmitButton title={strings.catalog.save} onPress={save} loading={setOverride.isPending} />
        {product.is_overridden ? (
          <SubmitButton
            title={strings.catalog.remove}
            onPress={confirmRemove}
            loading={removeOverride.isPending}
            variant="destructive"
          />
        ) : null}
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { flex: 1, gap: 16, justifyContent: 'center', padding: 20 },
  content: { gap: 16, padding: 20 },
  title: { fontSize: 22, fontWeight: '600' },
});
