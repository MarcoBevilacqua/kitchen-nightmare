import { router, Stack, useLocalSearchParams, type Href } from 'expo-router';
import { useEffect, useRef } from 'react';
import { ActivityIndicator, ScrollView, type ScrollViewInstance, StyleSheet, Text, View } from 'react-native';

import { ApiError } from '../../../../api/client';
import { formErrorMessage } from '../../../../api/errors';
import type { Receipt, ReceiptLine } from '../../../../api/types';
import { FormMessage } from '../../../../components/FormMessage';
import { ReceiptHeader } from '../../../../components/receipts/ReceiptHeader';
import { ReceiptLineRow } from '../../../../components/receipts/ReceiptLineRow';
import { SubmitButton } from '../../../../components/SubmitButton';
import { strings } from '../../../../i18n/it';
import { lineErrors } from '../../../../receipts/confirmErrors';
import { useConfirmReceipt, useDeleteReceiptLine, useReceipt, useUpdateReceiptLine } from '../../../../receipts/hooks';
import { useThemeColors } from '../../../../theme/colors';

// `as Href`: the route has a dynamic segment built from a string, which typed routes cannot check.
const fileHref = (receiptId: string) => `/receipts/${receiptId}/file` as Href;

function Centered({ children }: { children: React.ReactNode }) {
  return <View style={styles.center}>{children}</View>;
}

/** The review (`to_review`) and the read-only (`confirmed`) views of a Receipt with lines. */
function ReceiptBody({ receipt }: { receipt: Receipt }) {
  const colors = useThemeColors();
  const isReview = receipt.status === 'to_review';
  const lines = receipt.lines ?? [];
  const unresolved = lines.filter((line) => line.kind === 'unrecognised');
  const items = lines.filter((line) => line.kind === 'item');

  const confirm = useConfirmReceipt(receipt.id);
  const convert = useUpdateReceiptLine(receipt.id);
  const discard = useDeleteReceiptLine(receipt.id);

  // Confirm answers 422 with keys like `lines.{id}.description`: group them per line (AC-31, AC-32).
  const errorsByLine = lineErrors(confirm.error);
  const scrollRef = useRef<ScrollViewInstance>(null);
  const rowY = useRef<Record<string, number>>({}); // y of each row, filled by onLayout

  // After a failed confirm, scroll to the first line (in display order) that has an error.
  useEffect(() => {
    const first = [...unresolved, ...items].find((line) => errorsByLine[line.id] !== undefined);
    const y = first ? rowY.current[first.id] : undefined;
    if (y !== undefined) {
      scrollRef.current?.scrollTo({ y, animated: true });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- run only when a new confirm error arrives
  }, [confirm.error]);

  const confirmMessage =
    confirm.error instanceof ApiError ? (formErrorMessage(confirm.error) ?? confirm.error.message) : formErrorMessage(confirm.error);
  const actionError = formErrorMessage(convert.error) ?? formErrorMessage(discard.error);

  const row = (line: ReceiptLine) => (
    <View key={line.id} onLayout={(event) => (rowY.current[line.id] = event.nativeEvent.layout.y)}>
      <ReceiptLineRow
        line={line}
        errors={errorsByLine[line.id]}
        onPress={isReview && line.kind === 'item' ? () => router.push(`/receipts/${receipt.id}/lines/${line.id}`) : undefined}
      >
        {isReview && line.kind === 'unrecognised' ? (
          <View style={styles.actions}>
            {line.is_void_or_return ? null : (
              <SubmitButton
                title={strings.receipts.convertToItem}
                loading={convert.isPending}
                onPress={() => convert.mutate({ lineId: line.id, payload: { kind: 'item' } })}
              />
            )}
            <SubmitButton
              title={strings.receipts.deleteLine}
              variant="destructive"
              loading={discard.isPending}
              onPress={() => discard.mutate(line.id)}
            />
          </View>
        ) : null}
      </ReceiptLineRow>
    </View>
  );

  return (
    <ScrollView ref={scrollRef} contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
      <ReceiptHeader receipt={receipt} />
      {isReview ? <SubmitButton title={strings.receipts.edit} onPress={() => router.push(`/receipts/${receipt.id}/edit`)} /> : null}
      <FormMessage message={actionError} type="error" />

      {lines.length === 0 ? <Text style={[styles.empty, { color: colors.text }]}>{strings.receipts.noItems}</Text> : null}

      {unresolved.length > 0 ? (
        <View style={styles.group}>
          <Text style={[styles.groupTitle, { color: colors.text }]}>{strings.receipts.unresolvedTitle}</Text>
          {unresolved.map(row)}
        </View>
      ) : null}
      <View style={styles.group}>{items.map(row)}</View>

      {isReview ? (
        <>
          <SubmitButton title={strings.receipts.addLine} onPress={() => router.push(`/receipts/${receipt.id}/lines/new`)} />
          <FormMessage message={confirmMessage} type="error" />
          <SubmitButton title={strings.receipts.confirm} loading={confirm.isPending} onPress={() => confirm.mutate()} />
        </>
      ) : (
        <SubmitButton title={strings.receipts.viewFile} onPress={() => router.push(fileHref(receipt.id))} />
      )}
    </ScrollView>
  );
}

/** Detail by status: processing (polled by `useReceipt`), failed, to_review, confirmed. */
export default function ReceiptDetailScreen() {
  const colors = useThemeColors();
  const { id } = useLocalSearchParams<{ id: string }>();
  const receipt = useReceipt(id);

  let body;
  if (receipt.isPending) {
    body = (
      <Centered>
        <ActivityIndicator color={colors.text} />
        <Text style={{ color: colors.text }}>{strings.common.loading}</Text>
      </Centered>
    );
  } else if (receipt.isError) {
    const notFound = receipt.error instanceof ApiError && receipt.error.status === 404;
    body = (
      <Centered>
        <FormMessage message={notFound ? strings.receipts.notFound : (formErrorMessage(receipt.error) ?? strings.common.serverError)} type="error" />
        {notFound ? null : <SubmitButton title={strings.common.retry} onPress={() => void receipt.refetch()} />}
      </Centered>
    );
  } else if (receipt.data.status === 'processing') {
    body = (
      <Centered>
        <ActivityIndicator color={colors.text} />
        <Text style={[styles.empty, { color: colors.text }]}>{strings.receipts.processing}</Text>
      </Centered>
    );
  } else if (receipt.data.status === 'failed') {
    body = (
      <Centered>
        <FormMessage
          message={strings.receipts.failure[receipt.data.failure_reason ?? 'extraction_failed']}
          type="error"
        />
      </Centered>
    );
  } else {
    body = <ReceiptBody receipt={receipt.data} />;
  }

  return (
    <View style={styles.flex}>
      <Stack.Screen options={{ title: strings.receipts.title, headerShown: true }} />
      {body}
    </View>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { flex: 1, gap: 16, justifyContent: 'center', padding: 20 },
  scroll: { gap: 16, padding: 20 },
  empty: { fontSize: 17, textAlign: 'center' },
  group: { gap: 8 },
  groupTitle: { fontSize: 18, fontWeight: '700' },
  actions: { gap: 8 },
});
