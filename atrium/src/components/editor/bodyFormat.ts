import { parseCsvDocument } from './csvDocument'
import { countNodes, parseJsonDocument } from './jsonDocument'

/*
 * Which editor a body opens in: the JSON form, the CSV grid, or the line
 * editor for everything else (XML, EDI, text) and for JSON or CSV that does
 * not parse or is too large for a form.
 */

export type BodyFormat = 'json' | 'csv' | 'lines'

/** The most values the JSON form renders; a larger body opens as text. */
export const FORM_MAX_VALUES = 5000

/** The most cells the CSV grid renders; a larger body opens as text. */
export const GRID_MAX_CELLS = 20000

export function structuredFormat(text: string, syntax: string, contentType: string | null): BodyFormat {
  const type = (contentType ?? '').toLowerCase()

  if (syntax === 'json' || type.includes('json')) {
    const document = parseJsonDocument(text)

    return document !== null && countNodes(document.root) <= FORM_MAX_VALUES ? 'json' : 'lines'
  }

  if (type.includes('csv') || (syntax === 'text' && !type.includes('xml'))) {
    const document = parseCsvDocument(text)

    return document !== null && (document.rows.length + 1) * document.header.length <= GRID_MAX_CELLS ? 'csv' : 'lines'
  }

  return 'lines'
}
