/*
 * The message page's line editor, as plain functions: a body as lines, the
 * line operations (edit, insert, delete, move), a line diff against the
 * original, and the JSON or XML syntax check the API repeats before a replay.
 */

export type BodySyntax = 'json' | 'xml' | 'text'

/** A body as its lines. `\r\n` and `\r` count as line breaks too. */
export function toLines(text: string): string[] {
  return text.split(/\r\n|\n|\r/)
}

/** Lines back into a body, joined with `\n`. */
export function fromLines(lines: readonly string[]): string {
  return lines.join('\n')
}

/** The index of the line a cursor offset falls on. */
export function lineAt(text: string, offset: number): number {
  return toLines(text.slice(0, Math.max(0, Math.min(offset, text.length)))).length - 1
}

/** The offset where a line starts, to put the cursor back on it. */
export function offsetOf(lines: readonly string[], index: number): number {
  return lines.slice(0, Math.max(0, index)).reduce((offset, line) => offset + line.length + 1, 0)
}

/** The lines with one replaced. */
export function editLine(lines: readonly string[], index: number, text: string): string[] {
  return lines.map((line, at) => (at === index ? text : line))
}

/** The lines with an empty (or given) line inserted after `index`; -1 inserts first. */
export function insertLine(lines: readonly string[], index: number, text = ''): string[] {
  const at = Math.max(-1, Math.min(index, lines.length - 1)) + 1

  return [...lines.slice(0, at), text, ...lines.slice(at)]
}

/** The lines without one. A body always keeps one line, if empty. */
export function deleteLine(lines: readonly string[], index: number): string[] {
  if (index < 0 || index >= lines.length) {
    return [...lines]
  }

  const rest = [...lines.slice(0, index), ...lines.slice(index + 1)]

  return rest.length === 0 ? [''] : rest
}

/** The lines with one moved up (negative) or down (positive), within bounds. */
export function moveLine(lines: readonly string[], index: number, by: number): string[] {
  const to = Math.max(0, Math.min(lines.length - 1, index + by))

  if (index < 0 || index >= lines.length || to === index) {
    return [...lines]
  }

  const moved = [...lines]
  const [line] = moved.splice(index, 1)
  moved.splice(to, 0, line!)

  return moved
}

export interface DiffLine {
  kind: 'same' | 'added' | 'removed'
  text: string
  /** The line's number in the original, for kept and removed lines */
  before: number | null
  /** The line's number in the edit, for kept and added lines */
  after: number | null
}

/** More differing lines than this are shown as the whole middle replaced. */
const MAX_EDITS = 4000

/**
 * A line diff of the edit against the original (Myers), with the common
 * start and end kept as they are. An edit too far apart to diff quickly shows
 * as everything between them removed and added.
 */
export function diffLines(before: readonly string[], after: readonly string[]): DiffLine[] {
  let start = 0

  while (start < before.length && start < after.length && before[start] === after[start]) {
    start++
  }

  let end = 0

  while (end < before.length - start && end < after.length - start && before[before.length - 1 - end] === after[after.length - 1 - end]) {
    end++
  }

  const same = (from: number, to: number, offsetAfter: number): DiffLine[] =>
    before.slice(from, to).map((text, at) => ({ kind: 'same', text, before: from + at + 1, after: from + at + 1 + offsetAfter }))

  const middle = editScript(before.slice(start, before.length - end), after.slice(start, after.length - end), start)

  return [
    ...same(0, start, 0),
    ...middle,
    ...same(before.length - end, before.length, after.length - before.length)
  ]
}

/** The Myers shortest edit script between two runs of lines, numbered from `offset`. */
function editScript(a: readonly string[], b: readonly string[], offset: number): DiffLine[] {
  const n = a.length
  const m = b.length
  const max = n + m

  if (max === 0) {
    return []
  }

  const replaced = (): DiffLine[] => [
    ...a.map((text, at): DiffLine => ({ kind: 'removed', text, before: offset + at + 1, after: null })),
    ...b.map((text, at): DiffLine => ({ kind: 'added', text, before: null, after: offset + at + 1 }))
  ]

  const v = new Map<number, number>([[1, 0]])
  const trace: Map<number, number>[] = []
  let found = false

  for (let d = 0; d <= Math.min(max, MAX_EDITS) && !found; d++) {
    trace.push(new Map(v))

    for (let k = -d; k <= d; k += 2) {
      const down = k === -d || (k !== d && (v.get(k - 1) ?? -1) < (v.get(k + 1) ?? -1))
      let x = down ? (v.get(k + 1) ?? 0) : (v.get(k - 1) ?? 0) + 1
      let y = x - k

      while (x < n && y < m && a[x] === b[y]) {
        x++
        y++
      }

      v.set(k, x)

      if (x >= n && y >= m) {
        found = true
        break
      }
    }
  }

  if (!found) {
    return replaced()
  }

  // Walk the trace back from the end, collecting the script in reverse.
  const script: DiffLine[] = []
  let x = n
  let y = m

  for (let d = trace.length - 1; d >= 0; d--) {
    const vd = trace[d]!
    const k = x - y
    const down = k === -d || (k !== d && (vd.get(k - 1) ?? -1) < (vd.get(k + 1) ?? -1))
    const previousK = down ? k + 1 : k - 1
    const previousX = vd.get(previousK) ?? 0
    const previousY = previousX - previousK

    while (x > previousX && y > previousY) {
      x--
      y--
      script.push({ kind: 'same', text: a[x]!, before: offset + x + 1, after: offset + y + 1 })
    }

    if (d > 0) {
      if (down) {
        y--
        script.push({ kind: 'added', text: b[y]!, before: null, after: offset + y + 1 })
      } else {
        x--
        script.push({ kind: 'removed', text: a[x]!, before: offset + x + 1, after: null })
      }
    }
  }

  return script.reverse()
}

/** How many lines an edit adds and removes. */
export function diffCounts(diff: readonly DiffLine[]): { added: number, removed: number } {
  return {
    added: diff.filter(line => line.kind === 'added').length,
    removed: diff.filter(line => line.kind === 'removed').length
  }
}

export type SyntaxCheck = { valid: true } | { valid: false, message: string }

/**
 * Whether a body parses as its syntax, as the API checks before a replay.
 * Plain text always does.
 */
export function checkSyntax(text: string, syntax: BodySyntax): SyntaxCheck {
  if (syntax === 'json') {
    try {
      JSON.parse(text)

      return { valid: true }
    } catch (error) {
      return { valid: false, message: error instanceof Error ? error.message : String(error) }
    }
  }

  if (syntax === 'xml') {
    if (text.trim() === '') {
      return { valid: false, message: 'The body is empty.' }
    }

    const error = new DOMParser().parseFromString(text, 'application/xml').getElementsByTagName('parsererror')[0]

    return error === undefined
      ? { valid: true }
      : { valid: false, message: (error.textContent ?? '').trim() || 'The XML is not well formed.' }
  }

  return { valid: true }
}
