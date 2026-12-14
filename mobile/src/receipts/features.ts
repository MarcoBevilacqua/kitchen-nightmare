/**
 * MVP scope switch (spec 002, 2026-12-14): review edits (Modifica, Aggiungi riga, Converti, line edit screen)
 * are out of the MVP; only deleting a line stays. Task P13 re-enables them by setting this to `true`.
 * The edit screens themselves (edit.tsx, lines/*) are kept untouched.
 */
export const REVIEW_EDITS_ENABLED = false;
