import { countNodes, parseJsonDocument } from './jsonDocument'
import type { JsonDocument } from './jsonDocument'

/*
 * Whether a body opens in the JSON form. Messages are edited as JSON only:
 * a body the form cannot read, or one too large for it, is replayed
 * unchanged.
 */

/** The most values the JSON form renders. */
export const FORM_MAX_VALUES = 5000

export type FormBody =
  | { editable: true, document: JsonDocument }
  | { editable: false, reason: 'not_json' | 'too_complex' }

export function formBody(text: string): FormBody {
  const document = parseJsonDocument(text)

  if (document === null) {
    return { editable: false, reason: 'not_json' }
  }

  return countNodes(document.root) <= FORM_MAX_VALUES ? { editable: true, document } : { editable: false, reason: 'too_complex' }
}
