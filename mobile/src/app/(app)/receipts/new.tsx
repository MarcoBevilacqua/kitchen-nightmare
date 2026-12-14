import { router, Stack } from 'expo-router';
import { useState } from 'react';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View } from 'react-native';

import { formErrorMessage } from '../../../api/errors';
import type { PickedFile } from '../../../api/types';
import { FormMessage } from '../../../components/FormMessage';
import { ConsentNotice } from '../../../components/receipts/ConsentNotice';
import { SubmitButton } from '../../../components/SubmitButton';
import { strings } from '../../../i18n/it';
import { checkPickedFile } from '../../../receipts/limits';
import { useAcceptReceiptConsent, useReceiptConsent, useUploadReceipt } from '../../../receipts/hooks';
import { pickDocument, pickImage, takePhoto } from '../../../receipts/pickFile';
import { isConsentRequired } from '../../../receipts/uploadErrors';
import { useThemeColors } from '../../../theme/colors';

/** AC-50 consent, then AC-1 to AC-5: choose a file, check it locally, upload, go to the Receipt. */
export default function UploadReceiptScreen() {
  const colors = useThemeColors();
  const consent = useReceiptConsent();
  const acceptConsent = useAcceptReceiptConsent();
  const upload = useUploadReceipt();

  const [file, setFile] = useState<PickedFile | null>(null);
  const [message, setMessage] = useState<string | null>(null); // local errors (pre-checks, camera permission)
  // Set by a 403 receipt_consent_required: shows the notice again even if the cached consent says accepted.
  const [consentLost, setConsentLost] = useState(false);

  /** Runs one picker; a cancelled picker (`null`) keeps the current choice. */
  async function choose(picker: () => Promise<PickedFile | null>) {
    setMessage(null);
    upload.reset();
    try {
      const picked = await picker();
      if (picked) {
        setFile(picked);
      }
    } catch (error) {
      setMessage(error instanceof Error ? error.message : strings.common.serverError);
    }
  }

  async function submit() {
    if (!file) {
      setMessage(strings.receipts.uploadForm.noFile);
      return;
    }
    const problem = checkPickedFile(file);
    if (problem) {
      setMessage(problem);
      return;
    }
    setMessage(null);
    try {
      const receipt = await upload.mutateAsync(file);
      router.replace(`/receipts/${receipt.id}`);
    } catch (error) {
      if (isConsentRequired(error)) {
        setConsentLost(true);
      }
      // Other errors are in `upload.error`, shown below.
    }
  }

  async function accept() {
    try {
      await acceptConsent.mutateAsync();
      setConsentLost(false);
    } catch {
      // The error is in `acceptConsent.error`, shown below.
    }
  }

  const fileErrors = upload.error?.isValidationError ? upload.error.errors.file : undefined;
  const shownError =
    message ?? fileErrors?.[0] ?? (isConsentRequired(upload.error) ? null : formErrorMessage(upload.error));

  let body;
  if (consent.isPending) {
    body = (
      <View style={styles.center}>
        <ActivityIndicator color={colors.text} />
        <Text style={{ color: colors.text }}>{strings.common.loading}</Text>
      </View>
    );
  } else if (consent.isError) {
    body = (
      <View style={styles.center}>
        <FormMessage message={formErrorMessage(consent.error) ?? strings.common.serverError} type="error" />
        <SubmitButton title={strings.common.retry} onPress={() => void consent.refetch()} />
      </View>
    );
  } else if (!consent.data.accepted || consentLost) {
    body = (
      <>
        <ConsentNotice provider={consent.data.provider} onAccept={() => void accept()} loading={acceptConsent.isPending} />
        <FormMessage message={formErrorMessage(acceptConsent.error)} type="error" />
      </>
    );
  } else {
    body = (
      <>
        <Text style={[styles.limits, { color: colors.secondaryText }]}>{strings.receipts.uploadForm.limits}</Text>
        <SubmitButton title={strings.receipts.uploadForm.takePhoto} onPress={() => void choose(takePhoto)} />
        <SubmitButton title={strings.receipts.uploadForm.pickImage} onPress={() => void choose(pickImage)} />
        <SubmitButton title={strings.receipts.uploadForm.pickDocument} onPress={() => void choose(pickDocument)} />
        {file ? <Text style={[styles.fileName, { color: colors.text }]}>{file.name}</Text> : null}
        <FormMessage message={shownError} type="error" />
        <SubmitButton title={strings.receipts.upload} loading={upload.isPending} onPress={() => void submit()} />
      </>
    );
  }

  return (
    <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
      <Stack.Screen options={{ title: strings.receipts.uploadForm.title, headerShown: true }} />
      {body}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  scroll: { flexGrow: 1, gap: 16, padding: 20 },
  center: { flex: 1, gap: 16, justifyContent: 'center' },
  limits: { fontSize: 14 },
  fileName: { fontSize: 16, fontWeight: '600' },
});
