import { useQuery } from '@tanstack/react-query';
import { Image } from 'expo-image';
import { Stack, useLocalSearchParams } from 'expo-router';
import * as Sharing from 'expo-sharing';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';

import { downloadReceiptFile } from '../../../../api/receipts';
import type { ApiError } from '../../../../api/client';
import type { Receipt } from '../../../../api/types';
import { FormMessage } from '../../../../components/FormMessage';
import { SubmitButton } from '../../../../components/SubmitButton';
import { formErrorMessage } from '../../../../api/errors';
import { strings } from '../../../../i18n/it';
import { useReceipt } from '../../../../receipts/hooks';
import { useThemeColors } from '../../../../theme/colors';

// Formats the in-app image view can draw; HEIC/HEIF and PDF are handed to the system viewer instead.
const INLINE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

function FileViewer({ receipt }: { receipt: Receipt }) {
  const colors = useThemeColors();
  const mimeType = receipt.file.mime_type;
  const download = useQuery<string, ApiError>({
    queryKey: ['receipts', receipt.id, 'file'],
    queryFn: () => downloadReceiptFile(receipt),
    retry: false, // the user retries with the Riprova button
    gcTime: 0, // do not keep the local uri of a file the system may clear from the cache
  });

  if (download.isPending) {
    return (
      <View style={styles.center}>
        <ActivityIndicator accessibilityLabel={strings.receipts.file.downloading} />
      </View>
    );
  }

  if (download.isError) {
    return (
      <View style={styles.center}>
        <FormMessage type="error" message={formErrorMessage(download.error)} />
        <SubmitButton title={strings.common.retry} onPress={() => void download.refetch()} />
      </View>
    );
  }

  const uri = download.data;
  if (INLINE_TYPES.includes(mimeType)) {
    return (
      <Image
        source={{ uri }}
        style={styles.image}
        contentFit="contain"
        accessibilityLabel={strings.receipts.file.imageLabel}
      />
    );
  }

  return (
    <View style={styles.center}>
      <Text style={{ color: colors.text }}>{strings.receipts.file.openHint}</Text>
      <SubmitButton title={strings.receipts.file.open} onPress={() => void Sharing.shareAsync(uri, { mimeType })} />
    </View>
  );
}

export default function ReceiptFileScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const receipt = useReceipt(id);

  return (
    <>
      <Stack.Screen options={{ title: strings.receipts.viewFile }} />
      {receipt.data ? (
        <FileViewer receipt={receipt.data} />
      ) : receipt.isError ? (
        <View style={styles.center}>
          <FormMessage type="error" message={formErrorMessage(receipt.error)} />
          <SubmitButton title={strings.common.retry} onPress={() => void receipt.refetch()} />
        </View>
      ) : (
        <View style={styles.center}>
          <ActivityIndicator accessibilityLabel={strings.receipts.file.downloading} />
        </View>
      )}
    </>
  );
}

const styles = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 16, padding: 24 },
  image: { flex: 1, width: '100%' },
});
