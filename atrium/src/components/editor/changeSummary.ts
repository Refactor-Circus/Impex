import { canonical, isScalar, parseJsonDocument } from './jsonDocument'
import type { JsonNode } from './jsonDocument'
import { parseCsvDocument } from './csvDocument'
import type { CsvCell } from './csvDocument'

/*
 * What an edit changed, per field and row, for the review step: "lines: row 2
 * removed", "lines row 1 qty: 2 → 3", "customer.email changed". Rows are
 * matched by content (a longest common subsequence), so deleting row 2 reads
 * as that, not as every later row changing; a row whose place changed with
 * nothing else reads as the rows being reordered.
 */

export type Change =
  | { kind: 'value', path: string, before: string, after: string }
  | { kind: 'changed', path: string }
  | { kind: 'added' | 'removed', path: string }
  | { kind: 'row-added' | 'row-removed', path: string, row: number }
  | { kind: 'reordered', path: string }

type Segment = { key: string } | { row: number }

/** A path as the summary names it: `customer.email`, `lines row 1 qty`. */
export function pathLabel(segments: readonly Segment[]): string {
  return segments.reduce((label, segment, index) => {
    if ('row' in segment) {
      return `${label}${label === '' ? '' : ' '}row ${segment.row}`
    }

    const previous = segments[index - 1]

    return label === '' ? segment.key : `${label}${previous !== undefined && 'row' in previous ? ' ' : '.'}${segment.key}`
  }, '')
}

/** One step of matching two lists: a pair kept, or a run of removed and added items between kept ones. */
type Step = { same: true } | { same: false, removed: number[], added: number[] }

/** Matches two lists by key: kept pairs, and the gaps between them. */
export function align(before: readonly string[], after: readonly string[]): Step[] {
  const n = before.length
  const m = after.length

  // A table too large to match row by row is compared position by position.
  if (n * m > 1_000_000) {
    const steps: Step[] = []

    for (let at = 0; at < Math.max(n, m); at++) {
      steps.push(at < n && at < m && before[at] === after[at]
        ? { same: true }
        : { same: false, removed: at < n ? [at] : [], added: at < m ? [at] : [] })
    }

    return steps
  }

  const lengths: number[][] = Array.from({ length: n + 1 }, () => new Array<number>(m + 1).fill(0))

  for (let i = n - 1; i >= 0; i--) {
    for (let j = m - 1; j >= 0; j--) {
      lengths[i]![j] = before[i] === after[j] ? lengths[i + 1]![j + 1]! + 1 : Math.max(lengths[i + 1]![j]!, lengths[i]![j + 1]!)
    }
  }

  const steps: Step[] = []
  let gap: { removed: number[], added: number[] } = { removed: [], added: [] }
  let i = 0
  let j = 0

  const flush = (): void => {
    if (gap.removed.length > 0 || gap.added.length > 0) {
      steps.push({ same: false, ...gap })
      gap = { removed: [], added: [] }
    }
  }

  while (i < n || j < m) {
    if (i < n && j < m && before[i] === after[j]) {
      flush()
      steps.push({ same: true })
      i++
      j++
    } else if (j >= m || (i < n && lengths[i + 1]![j]! >= lengths[i]![j + 1]!)) {
      gap.removed.push(i++)
    } else {
      gap.added.push(j++)
    }
  }

  flush()

  return steps
}

/**
 * The changes between two lists of rows: reordered when only the order
 * changed, otherwise removed and added rows, and a row edited in place (one
 * that kept a field's value) compared field by field.
 */
function listChanges<T>(before: readonly T[], after: readonly T[], key: (item: T) => string, path: Segment[], compare: (a: T, b: T, path: Segment[]) => Change[], similar: (a: T, b: T) => boolean): Change[] {
  const a = before.map(key)
  const b = after.map(key)

  if (a.join('\u0000') === b.join('\u0000')) {
    return []
  }

  if (a.length === b.length && [...a].sort().join('\u0000') === [...b].sort().join('\u0000')) {
    return [{ kind: 'reordered', path: pathLabel(path) }]
  }

  const changes: Change[] = []

  for (const step of align(a, b)) {
    if (step.same) {
      continue
    }

    let paired = 0

    while (paired < Math.min(step.removed.length, step.added.length) && similar(before[step.removed[paired]!]!, after[step.added[paired]!]!)) {
      paired++
    }

    for (let p = 0; p < paired; p++) {
      changes.push(...compare(before[step.removed[p]!]!, after[step.added[p]!]!, [...path, { row: step.added[p]! + 1 }]))
    }

    for (const index of step.removed.slice(paired)) {
      changes.push({ kind: 'row-removed', path: pathLabel(path), row: index + 1 })
    }

    for (const index of step.added.slice(paired)) {
      changes.push({ kind: 'row-added', path: pathLabel(path), row: index + 1 })
    }
  }

  return changes
}

/** A scalar as the summary shows it. Strings are not shown: they may be personal. */
function shown(node: JsonNode): string | null {
  switch (node.kind) {
    case 'number':
      return node.raw
    case 'boolean':
      return node.value ? 'true' : 'false'
    case 'null':
      return 'null'
    default:
      return null
  }
}

/** The changes between two JSON values. */
export function jsonChanges(before: JsonNode, after: JsonNode, path: Segment[] = []): Change[] {
  if (canonical(before) === canonical(after)) {
    return []
  }

  if (before.kind === 'object' && after.kind === 'object') {
    const changes: Change[] = []

    for (const entry of before.entries) {
      const match = after.entries.find(candidate => candidate.key === entry.key)

      changes.push(...(match === undefined
        ? [{ kind: 'removed', path: pathLabel([...path, { key: entry.key }]) } as Change]
        : jsonChanges(entry.value, match.value, [...path, { key: entry.key }])))
    }

    for (const entry of after.entries) {
      if (!before.entries.some(candidate => candidate.key === entry.key)) {
        changes.push({ kind: 'added', path: pathLabel([...path, { key: entry.key }]) })
      }
    }

    return changes
  }

  if (before.kind === 'array' && after.kind === 'array') {
    return listChanges(before.items, after.items, canonical, path, (a, b, at) => jsonChanges(a, b, at), sameRow)
  }

  const from = shown(before)
  const to = shown(after)

  return isScalar(before) && isScalar(after) && from !== null && to !== null
    ? [{ kind: 'value', path: pathLabel(path), before: from, after: to }]
    : [{ kind: 'changed', path: pathLabel(path) }]
}

/** Whether two items are one row edited: any two objects sharing a field's value, or two other values. */
function sameRow(a: JsonNode, b: JsonNode): boolean {
  if (a.kind !== 'object' || b.kind !== 'object') {
    return a.kind === b.kind || (isScalar(a) && isScalar(b))
  }

  return a.entries.some(entry => b.entries.some(other => other.key === entry.key && canonical(other.value) === canonical(entry.value)))
}

const NUMERIC = /^-?\d+(?:[.,]\d+)?$/

/** The changes between two CSV grids, named by the header's columns. */
export function csvChanges(header: readonly CsvCell[], before: readonly CsvCell[][], after: readonly CsvCell[][]): Change[] {
  const values = (row: readonly CsvCell[]): string => JSON.stringify(row.map(cell => cell.value))

  return listChanges(before, after, values, [], (a, b, path) => b.flatMap((cell, column) => {
    const was = a[column]?.value ?? ''

    if (was === cell.value) {
      return []
    }

    const at = pathLabel([...path, { key: header[column]?.value || `column ${column + 1}` }])

    return NUMERIC.test(was) && NUMERIC.test(cell.value)
      ? [{ kind: 'value', path: at, before: was, after: cell.value } as Change]
      : [{ kind: 'changed', path: at } as Change]
  }), (a, b) => a.some((cell, column) => b[column]?.value === cell.value))
}

/**
 * What changed between two bodies of a format, or null when either does not
 * parse as it (the raw diff is all there is then).
 */
export function summarise(format: 'json' | 'csv' | 'lines', before: string, after: string): Change[] | null {
  if (format === 'json') {
    const a = parseJsonDocument(before)
    const b = parseJsonDocument(after)

    return a && b ? jsonChanges(a.root, b.root) : null
  }

  if (format === 'csv') {
    const a = parseCsvDocument(before)
    const b = parseCsvDocument(after)

    if (!a || !b) {
      return null
    }

    return [
      ...(JSON.stringify(a.header.map(cell => cell.value)) === JSON.stringify(b.header.map(cell => cell.value)) ? [] : [{ kind: 'changed', path: 'header' } as Change]),
      ...csvChanges(b.header, a.rows, b.rows)
    ]
  }

  return null
}

type Translate = (key: string, values: Record<string, unknown>) => string

/** A change in plain words, through the `impex.changes` strings. */
export function describeChange(change: Change, t: Translate): string {
  const path = change.path === '' ? t('impex.changes.body', {}) : change.path

  switch (change.kind) {
    case 'value':
      return t('impex.changes.value', { path, before: change.before, after: change.after })
    case 'row-added':
    case 'row-removed':
      return t(`impex.changes.${change.kind === 'row-added' ? 'row_added' : 'row_removed'}${change.path === '' ? '_top' : ''}`, { path, row: change.row })
    case 'reordered':
      return t(`impex.changes.reordered${change.path === '' ? '_top' : ''}`, { path })
    default:
      return t(`impex.changes.${change.kind}`, { path })
  }
}
