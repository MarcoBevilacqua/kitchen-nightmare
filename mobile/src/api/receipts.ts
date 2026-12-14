/** Receipt endpoints (plan §4 of spec 002). Each function unwraps the `{ data }` envelope. */
import { File, Paths } from 'expo-file-system';

import { tokenStore } from '../auth/tokenStore';
import { apiBaseUrl, apiRequest, ApiError, notifyUnauthenticated } from './client';
import type {
  ConsentPayload,
  DataWrapper,
  PickedFile,
  Receipt,
  ReceiptConsent,
  ReceiptLinePayload,
  ReceiptSummary,
  UpdateReceiptPayload,
} from './types';

export async function listReceipts(): Promise<ReceiptSummary[]> {
  const res = await apiRequest<DataWrapper<ReceiptSummary[]>>('/receipts');
  return res.data;
}

export async function getReceipt(id: string): Promise<Receipt> {
  const res = await apiRequest<DataWrapper<Receipt>>(`/receipts/${id}`);
  return res.data;
}

export async function uploadReceipt(file: PickedFile): Promise<Receipt> {
  const form = new FormData();
  // React Native's FormData takes a file as `{ uri, name, type }`, not a browser Blob, but the DOM
  // typings only know Blob: hence the cast through `unknown`.
  form.append('file', { uri: file.uri, name: file.name, type: file.mimeType } as unknown as Blob);
  const res = await apiRequest<DataWrapper<Receipt>>('/receipts', { method: 'POST', body: form });
  return res.data;
}

export async function updateReceipt(id: string, payload: UpdateReceiptPayload): Promise<Receipt> {
  const res = await apiRequest<DataWrapper<Receipt>>(`/receipts/${id}`, { method: 'PATCH', body: payload });
  return res.data;
}

export async function addReceiptLine(id: string, payload: ReceiptLinePayload): Promise<Receipt> {
  const res = await apiRequest<DataWrapper<Receipt>>(`/receipts/${id}/lines`, { method: 'POST', body: payload });
  return res.data;
}

export async function updateReceiptLine(id: string, lineId: string, payload: ReceiptLinePayload): Promise<Receipt> {
  const res = await apiRequest<DataWrapper<Receipt>>(`/receipts/${id}/lines/${lineId}`, {
    method: 'PATCH',
    body: payload,
  });
  return res.data;
}

export async function deleteReceiptLine(id: string, lineId: string): Promise<Receipt> {
  const res = await apiRequest<DataWrapper<Receipt>>(`/receipts/${id}/lines/${lineId}`, { method: 'DELETE' });
  return res.data;
}

export async function confirmReceipt(id: string): Promise<Receipt> {
  const res = await apiRequest<DataWrapper<Receipt>>(`/receipts/${id}/confirm`, { method: 'POST' });
  return res.data;
}

export async function getReceiptConsent(): Promise<ReceiptConsent> {
  const res = await apiRequest<DataWrapper<ReceiptConsent>>('/receipt-consent');
  return res.data;
}

export async function acceptReceiptConsent(): Promise<ReceiptConsent> {
  const payload: ConsentPayload = { accepted: true };
  const res = await apiRequest<DataWrapper<ReceiptConsent>>('/receipt-consent', { method: 'PUT', body: payload });
  return res.data;
}

const FILE_EXTENSIONS: Record<string, string> = {
  'image/jpeg': 'jpg',
  'image/png': 'png',
  'image/webp': 'webp',
  'image/heic': 'heic',
  'image/heif': 'heif',
  'application/pdf': 'pdf',
};

/**
 * Downloads the original file of a Receipt (GET /receipts/{id}/file) into the cache directory and returns its
 * local `file://` uri. The endpoint needs the bearer token, so `Image source={{ uri: apiUrl }}` would not work:
 * the file is fetched here with the header, then shown from disk.
 * Uses the current expo-file-system API (`File`, `Paths`); the `legacy` one is deprecated in SDK 58.
 */
export async function downloadReceiptFile(receipt: Receipt): Promise<string> {
  const token = await tokenStore.get();
  const extension = FILE_EXTENSIONS[receipt.file.mime_type] ?? 'bin';
  const destination = new File(Paths.cache, `receipt-${receipt.id}.${extension}`);

  try {
    const file = await File.downloadFileAsync(`${apiBaseUrl()}/receipts/${receipt.id}/file`, destination, {
      headers: { ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      idempotent: true, // overwrite an earlier download of the same receipt
    });
    return file.uri;
  } catch (error) {
    // On a non-2xx answer expo-file-system rejects with a message that contains the HTTP status code.
    const message = error instanceof Error ? error.message : '';
    const status = Number(/\b([1-5]\d\d)\b/.exec(message)?.[1] ?? 0); // 0 = no response (network)
    if (status === 401 && token) {
      notifyUnauthenticated();
    }
    throw new ApiError(status, message || 'Download failed');
  }
}
