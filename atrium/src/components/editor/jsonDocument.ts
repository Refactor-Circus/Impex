/*
 * A JSON body as an editable tree for the structured editor.
 *
 * The parser keeps each number's and string's source text, so a value nobody
 * touched is written back exactly as it came (`1.50` stays `1.50`, `é`
 * stays escaped), and key order is the source's. Writing uses the source's
 * layout: pretty with its indent, or compact with its separators. A tree that
 * is unchanged writes the source text itself, byte for byte.
 */

export type JsonNode =
  | { kind: 'object', entries: JsonEntry[] }
  | { kind: 'array', items: JsonNode[] }
  | { kind: 'string', value: string, raw?: string }
  | { kind: 'number', raw: string }
  | { kind: 'boolean', value: boolean }
  | { kind: 'null' }

export interface JsonEntry {
  key: string
  /** The key's source text, quotes included */
  rawKey?: string
  value: JsonNode
}

export type JsonScalar = Extract<JsonNode, { kind: 'string' | 'number' | 'boolean' | 'null' }>

export interface JsonStyle {
  /** The indent unit, or null for a compact body */
  indent: string | null
  /** What follows a key, colon included */
  colon: string
  /** What follows a comma in a compact body */
  comma: string
  eol: string
  /** Whitespace before the value */
  leading: string
  /** Whitespace after the value */
  trailing: string
}

export interface JsonDocument {
  source: string
  style: JsonStyle
  root: JsonNode
}

/** A valid JSON number, as the editor accepts one. */
export const NUMBER = /^-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?$/

class Parser {
  private at = 0

  constructor(private readonly text: string) {}

  document(): JsonNode {
    this.space()
    const node = this.value()
    this.space()

    if (this.at !== this.text.length) {
      throw new SyntaxError(`Unexpected text at ${this.at}`)
    }

    return node
  }

  private space(): void {
    while (this.at < this.text.length && ' \t\r\n'.includes(this.text[this.at]!)) {
      this.at++
    }
  }

  private expect(char: string): void {
    if (this.text[this.at] !== char) {
      throw new SyntaxError(`Expected ${char} at ${this.at}`)
    }

    this.at++
  }

  private value(): JsonNode {
    const char = this.text[this.at]

    if (char === '{') {
      return this.object()
    }

    if (char === '[') {
      return this.array()
    }

    if (char === '"') {
      const raw = this.string()

      return { kind: 'string', value: JSON.parse(raw) as string, raw }
    }

    for (const [word, node] of [['true', { kind: 'boolean', value: true }], ['false', { kind: 'boolean', value: false }], ['null', { kind: 'null' }]] as const) {
      if (this.text.startsWith(word, this.at)) {
        this.at += word.length

        return { ...node }
      }
    }

    const number = /^-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?/.exec(this.text.slice(this.at, this.at + 64))

    if (number === null || number[0] === '' || number[0] === '-') {
      throw new SyntaxError(`Unexpected ${char ?? 'end'} at ${this.at}`)
    }

    this.at += number[0].length

    return { kind: 'number', raw: number[0] }
  }

  private string(): string {
    const start = this.at
    this.expect('"')

    while (this.at < this.text.length && this.text[this.at] !== '"') {
      this.at += this.text[this.at] === '\\' ? 2 : 1
    }

    this.expect('"')

    return this.text.slice(start, this.at)
  }

  private object(): JsonNode {
    this.expect('{')
    this.space()
    const entries: JsonEntry[] = []

    if (this.text[this.at] === '}') {
      this.at++

      return { kind: 'object', entries }
    }

    for (;;) {
      this.space()
      const rawKey = this.string()
      this.space()
      this.expect(':')
      this.space()
      entries.push({ key: JSON.parse(rawKey) as string, rawKey, value: this.value() })
      this.space()

      if (this.text[this.at] === ',') {
        this.at++
        continue
      }

      this.expect('}')

      return { kind: 'object', entries }
    }
  }

  private array(): JsonNode {
    this.expect('[')
    this.space()
    const items: JsonNode[] = []

    if (this.text[this.at] === ']') {
      this.at++

      return { kind: 'array', items }
    }

    for (;;) {
      this.space()
      items.push(this.value())
      this.space()

      if (this.text[this.at] === ',') {
        this.at++
        continue
      }

      this.expect(']')

      return { kind: 'array', items }
    }
  }
}

/** The layout a body is written in. */
export function detectStyle(text: string): JsonStyle {
  const eol = text.includes('\r\n') ? '\r\n' : '\n'
  const leading = /^\s*/.exec(text)![0]
  const trailing = /\s*$/.exec(text)![0]
  const body = text.trim()
  const pretty = /[\r\n]/.test(body)
  const colon = /"\s*(:[ \t]*)/.exec(body)?.[1] ?? (pretty ? ': ' : ':')

  if (!pretty) {
    const comma = /,([ \t]*)["{[\dtfn-]/.exec(body)?.[1] ?? ''

    return { indent: null, colon, comma: `,${comma}`, eol, leading, trailing }
  }

  const indented = /\r?\n([ \t]+)\S/.exec(body)

  return { indent: indented?.[1] ?? '  ', colon, comma: ',', eol, leading, trailing }
}

/** A body as a document, or null when it is not JSON. */
export function parseJsonDocument(text: string): JsonDocument | null {
  try {
    return { source: text, style: detectStyle(text), root: new Parser(text).document() }
  } catch {
    return null
  }
}

function stringText(node: Extract<JsonNode, { kind: 'string' }>, keepRaw: boolean): string {
  return keepRaw && node.raw !== undefined && JSON.parse(node.raw) === node.value ? node.raw : JSON.stringify(node.value)
}

function keyText(entry: JsonEntry, keepRaw: boolean): string {
  return keepRaw && entry.rawKey !== undefined && JSON.parse(entry.rawKey) === entry.key ? entry.rawKey : JSON.stringify(entry.key)
}

function write(node: JsonNode, style: JsonStyle, depth: number, keepRaw: boolean): string {
  switch (node.kind) {
    case 'string':
      return stringText(node, keepRaw)
    case 'number':
      return node.raw
    case 'boolean':
      return node.value ? 'true' : 'false'
    case 'null':
      return 'null'
  }

  const parts = node.kind === 'object'
    ? node.entries.map(entry => `${keyText(entry, keepRaw)}${style.colon}${write(entry.value, style, depth + 1, keepRaw)}`)
    : node.items.map(item => write(item, style, depth + 1, keepRaw))
  const [open, close] = node.kind === 'object' ? ['{', '}'] : ['[', ']']

  if (parts.length === 0) {
    return open + close
  }

  if (style.indent === null) {
    return open + parts.join(style.comma) + close
  }

  const inner = style.eol + style.indent.repeat(depth + 1)

  return open + inner + parts.join(`,${inner}`) + style.eol + style.indent.repeat(depth) + close
}

const CANONICAL: JsonStyle = { indent: null, colon: ':', comma: ',', eol: '\n', leading: '', trailing: '' }

/** A node as compact JSON with plain escapes, to compare two nodes by. */
export function canonical(node: JsonNode): string {
  return write(node, CANONICAL, 0, false)
}

/**
 * The document as text: the source itself when nothing changed, otherwise
 * the tree in the source's layout.
 */
export function serialiseJson(document: JsonDocument, original?: JsonNode): string {
  const before = original ?? parseJsonDocument(document.source)?.root

  if (before !== undefined && canonical(before) === canonical(document.root)) {
    return document.source
  }

  return document.style.leading + write(document.root, document.style, 0, true) + document.style.trailing
}

export function isScalar(node: JsonNode): node is JsonScalar {
  return node.kind !== 'object' && node.kind !== 'array'
}

/** Whether an array is a table: every item an object, and at least one. */
export function isTable(node: JsonNode): boolean {
  return node.kind === 'array' && node.items.length > 0 && node.items.every(item => item.kind === 'object')
}

/** A table's columns: every key of every row, in the order first seen. */
export function tableColumns(rows: readonly JsonNode[]): string[] {
  const columns: string[] = []

  for (const row of rows) {
    if (row.kind === 'object') {
      for (const entry of row.entries) {
        if (!columns.includes(entry.key)) {
          columns.push(entry.key)
        }
      }
    }
  }

  return columns
}

/** A row's value for a column, if it has one. */
export function cellOf(row: JsonNode, column: string): JsonEntry | undefined {
  return row.kind === 'object' ? row.entries.find(entry => entry.key === column) : undefined
}

/** An empty value of the same shape: '' for a string, 0, false, null, and objects with their keys emptied. */
export function blankLike(node: JsonNode | undefined): JsonNode {
  switch (node?.kind) {
    case 'number':
      return { kind: 'number', raw: '0' }
    case 'boolean':
      return { kind: 'boolean', value: false }
    case 'null':
      return { kind: 'null' }
    case 'object':
      return { kind: 'object', entries: node.entries.map(entry => ({ key: entry.key, value: blankLike(entry.value) })) }
    case 'array':
      return { kind: 'array', items: [] }
    default:
      return { kind: 'string', value: '' }
  }
}

/** A new table row with every column, each as blank as the column's first value. */
export function blankRow(rows: readonly JsonNode[]): JsonNode {
  return {
    kind: 'object',
    entries: tableColumns(rows).map(column => ({
      key: column,
      value: blankLike(rows.map(row => cellOf(row, column)?.value).find(value => value !== undefined))
    }))
  }
}

/** How many values a tree holds, to keep the form to bodies it can render. */
export function countNodes(node: JsonNode): number {
  return 1 + (node.kind === 'object'
    ? node.entries.reduce((count, entry) => count + countNodes(entry.value), 0)
    : node.kind === 'array' ? node.items.reduce((count, item) => count + countNodes(item), 0) : 0)
}

/** Swaps an item with its neighbour, within bounds. */
export function moveItem<T>(items: T[], index: number, by: number): void {
  const to = index + by

  if (index < 0 || index >= items.length || to < 0 || to >= items.length) {
    return
  }

  const [item] = items.splice(index, 1)
  items.splice(to, 0, item!)
}
