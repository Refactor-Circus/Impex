/*
 * A CSV body as an editable grid: the header row, then the rows. The parser
 * keeps the source's delimiter, line ending, final line ending and which
 * fields were quoted, so a cell nobody touched is written back as it came and
 * an unchanged grid writes the source text itself.
 */

export interface CsvCell {
  value: string
  quoted: boolean
}

export interface CsvDocument {
  source: string
  delimiter: string
  eol: string
  trailingEol: boolean
  /** Every field of the source was quoted, so new ones are too */
  allQuoted: boolean
  header: CsvCell[]
  rows: CsvCell[][]
}

const DELIMITERS = [',', ';', '\t', '|']

/** The delimiter of the first line: the candidate it holds most of outside quotes. */
function detectDelimiter(text: string): string | null {
  const counts = new Map<string, number>()
  let quoted = false

  for (const char of text) {
    if (char === '"') {
      quoted = !quoted
    } else if (!quoted && (char === '\n' || char === '\r')) {
      break
    } else if (!quoted && DELIMITERS.includes(char)) {
      counts.set(char, (counts.get(char) ?? 0) + 1)
    }
  }

  const [best] = [...counts.entries()].sort((a, b) => b[1] - a[1])

  return best?.[0] ?? null
}

/** The fields of a body, line by line, or null for an unterminated quote. */
function records(text: string, delimiter: string): CsvCell[][] | null {
  const rows: CsvCell[][] = []
  let row: CsvCell[] = []
  let at = 0

  while (at <= text.length) {
    let value = ''
    let quoted = false

    if (text[at] === '"') {
      quoted = true
      at++

      for (;;) {
        if (at >= text.length) {
          return null
        }

        if (text[at] === '"') {
          if (text[at + 1] === '"') {
            value += '"'
            at += 2
            continue
          }

          at++
          break
        }

        value += text[at]
        at++
      }
    }

    while (at < text.length && text[at] !== delimiter && text[at] !== '\n' && text[at] !== '\r') {
      value += text[at]
      at++
    }

    row.push({ value, quoted })

    if (text[at] === delimiter) {
      at++
      continue
    }

    rows.push(row)
    row = []

    if (at >= text.length) {
      break
    }

    at += text[at] === '\r' && text[at + 1] === '\n' ? 2 : 1

    if (at >= text.length) {
      break
    }
  }

  return rows
}

/**
 * A body as a grid, or null when it is not CSV: no delimiter, one column, a
 * header alone, an unterminated quote, or rows of differing widths.
 */
export function parseCsvDocument(text: string): CsvDocument | null {
  if (text.trim() === '' || /^\s*[{[<]/.test(text)) {
    return null
  }

  const delimiter = detectDelimiter(text)

  if (delimiter === null) {
    return null
  }

  const parsed = records(text, delimiter)

  if (parsed === null || parsed.length < 2) {
    return null
  }

  const [header, ...rows] = parsed

  if (header!.length < 2 || rows.some(row => row.length !== header!.length)) {
    return null
  }

  const cells = parsed.flat()

  return {
    source: text,
    delimiter,
    eol: text.includes('\r\n') ? '\r\n' : text.includes('\r') && !text.includes('\n') ? '\r' : '\n',
    trailingEol: /[\r\n]$/.test(text),
    allQuoted: cells.every(cell => cell.quoted),
    header: header!,
    rows
  }
}

function cellText(cell: CsvCell, document: CsvDocument): string {
  const needs = cell.value.includes(document.delimiter) || /["\r\n]/.test(cell.value)

  return cell.quoted || document.allQuoted || needs ? `"${cell.value.replaceAll('"', '""')}"` : cell.value
}

/** The grid's values, to compare two grids by. */
export function csvValues(document: Pick<CsvDocument, 'header' | 'rows'>): string {
  return JSON.stringify([document.header, ...document.rows].map(row => row.map(cell => cell.value)))
}

/**
 * The grid as text: the source itself when no value changed, otherwise every
 * row in the source's delimiter, quoting and line ending.
 */
export function serialiseCsv(document: CsvDocument, original?: Pick<CsvDocument, 'header' | 'rows'>): string {
  const before = original ?? parseCsvDocument(document.source)

  if (before !== null && csvValues(before) === csvValues(document)) {
    return document.source
  }

  const lines = [document.header, ...document.rows].map(row => row.map(cell => cellText(cell, document)).join(document.delimiter))

  return lines.join(document.eol) + (document.trailingEol ? document.eol : '')
}

/** A new, empty row as wide as the header. */
export function blankCsvRow(document: CsvDocument): CsvCell[] {
  return document.header.map(() => ({ value: '', quoted: false }))
}
