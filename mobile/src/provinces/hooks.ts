/** TanStack Query hooks for provinces. Screens use these, never the API functions directly. */
import { useQuery } from '@tanstack/react-query';

import { listProvinces } from '../api/provinces';

const ONE_DAY_MS = 24 * 60 * 60 * 1000;

/** The province list, already sorted by the server. Works for Guests (Create account needs it). */
export function useProvinces() {
  return useQuery({
    queryKey: ['provinces'],
    queryFn: listProvinces,
    // The list almost never changes: keep it fresh for a day.
    staleTime: ONE_DAY_MS,
  });
}
