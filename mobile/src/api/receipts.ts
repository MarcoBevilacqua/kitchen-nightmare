/** Receipt endpoints (plan §4 of spec 002). Each function unwraps the `{ data }` envelope. */
import { apiRequest } from './client';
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
