/** Province endpoints (plan §4 of spec 001). `GET /provinces` is public: a Guest has no token, so no header is sent. */
import { apiRequest } from './client';
import type { DataWrapper, Province } from './types';

export async function listProvinces(): Promise<Province[]> {
  const res = await apiRequest<DataWrapper<Province[]>>('/provinces');
  return res.data;
}
