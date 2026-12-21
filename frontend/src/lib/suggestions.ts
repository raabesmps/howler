/*
 * Ready-made starting points for the note, by occasion. A blank 140 characters is intimidating; a suggestion is a push, not
 * an author: it is editable, it is only offered while the field is empty, and it never replaces what a person typed.
 * The words live in i18n.ts (a typed dictionary, both languages); this file holds the rules.
 */
import type { Key } from '../i18n'

export const OCCASIONS = ['friend', 'birthday', 'scold', 'wakeup', 'congrats', 'dinner'] as const
export type Occasion = (typeof OCCASIONS)[number]

export const labelKey = (o: Occasion): Key => `suggest_${o}_label` as Key
export const textKey = (o: Occasion): Key => `suggest_${o}_text` as Key

/** `count` occasions starting at `offset`, wrapping around: the offset is random per visit, so the offer rotates. */
export function pickOccasions(offset: number, count = 3): Occasion[] {
  const n = OCCASIONS.length
  return Array.from({ length: Math.min(count, n) }, (_, i) => OCCASIONS[(((offset + i) % n) + n) % n]!)
}

/** Suggestions are only offered while the field is completely empty (a single space counts as typed). */
export const canOffer = (current: string): boolean => current === ''

/** What the field becomes when a suggestion is tapped: the suggestion if the field is empty, otherwise nothing changes (null). */
export function applySuggestion(current: string, suggestion: string): string | null {
  return canOffer(current) ? suggestion : null
}
