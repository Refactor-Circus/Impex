import { describe, expect, it } from 'vitest'
import { structuredFormat } from '../src/components/editor/bodyFormat'
import { describeChange, summarise } from '../src/components/editor/changeSummary'
import type { Change } from '../src/components/editor/changeSummary'
import { blankCsvRow, parseCsvDocument, serialiseCsv } from '../src/components/editor/csvDocument'
import { blankRow, cellOf, moveItem, parseJsonDocument, serialiseJson, tableColumns } from '../src/components/editor/jsonDocument'
import type { JsonNode } from '../src/components/editor/jsonDocument'
import en from '../src/locales/impex.en.json'

/*
 * The structured editor's model: JSON and CSV read into an editable tree or
 * grid and written back in the source's own layout, byte for byte when
 * nothing changed, and the plain-words summary of what an edit changed.
 */

const order = `{
    "id": "SO-1",
    "total": 12.50,
    "paid": false,
    "note": null,
    "name": "Caf\\u00e9",
    "customer": { "email": "a@example.com", "vip": true },
    "tags": ["rush", "gift"],
    "lines": [
        { "sku": "A", "qty": 2, "price": 1.25 },
        { "sku": "B", "qty": 1, "options": { "gift": true } }
    ]
}
`

function field(node: JsonNode, key: string): JsonNode {
  const entry = node.kind === 'object' ? node.entries.find(candidate => candidate.key === key) : undefined

  if (entry === undefined) {
    throw new Error(`No ${key}`)
  }

  return entry.value
}

function items(node: JsonNode): JsonNode[] {
  if (node.kind !== 'array') {
    throw new Error('Not an array')
  }

  return node.items
}

const words = (change: Change): string => describeChange(change, (key, values) => {
  const template = key.split('.').reduce<unknown>((at, part) => (at as Record<string, unknown>)[part], en) as string

  return template.replace(/\{(\w+)\}/g, (_, name: string) => String(values[name]))
})

describe('the JSON document', () => {
  it('writes an untouched body back byte for byte', () => {
    for (const text of [order, '{"a":1,"b":[1,2,{"c":"x"}]}', '  [1, 2.0, 3e5]\r\n', '{\r\n\t"a": "\\u00e9"\r\n}']) {
      const document = parseJsonDocument(text)!

      expect(serialiseJson(document)).toBe(text)
      expect(summarise('json', text, serialiseJson(document))).toEqual([])
    }
  })

  it('writes an edit in the source layout, keeping key order and untouched values as they were', () => {
    const document = parseJsonDocument(order)!
    const qty = cellOf(items(field(document.root, 'lines'))[0]!, 'qty')!.value

    if (qty.kind === 'number') {
      qty.raw = '3'
    }

    const text = serialiseJson(document)

    expect(text).toContain('\n    "total": 12.50,\n')
    expect(text).toContain('"name": "Caf\\u00e9"')
    expect(text).toContain('"qty": 3')
    expect(text.endsWith('}\n')).toBe(true)
    expect(Object.keys(JSON.parse(text))).toEqual(['id', 'total', 'paid', 'note', 'name', 'customer', 'tags', 'lines'])
  })

  it('keeps a compact body compact', () => {
    const document = parseJsonDocument('{"a":1,"b":[true,null]}')!
    const a = field(document.root, 'a')

    if (a.kind === 'number') {
      a.raw = '2'
    }

    expect(serialiseJson(document)).toBe('{"a":2,"b":[true,null]}')
  })

  it('keeps each value\'s type', () => {
    const document = parseJsonDocument(order)!

    for (const [key, kind] of [['id', 'string'], ['total', 'number'], ['paid', 'boolean'], ['note', 'null']] as const) {
      expect(field(document.root, key).kind).toBe(kind)
    }

    const total = field(document.root, 'total')
    const paid = field(document.root, 'paid')

    if (total.kind === 'number' && paid.kind === 'boolean') {
      total.raw = '13'
      paid.value = true
    }

    const value = JSON.parse(serialiseJson(document)) as Record<string, unknown>

    expect(value.total).toBe(13)
    expect(value.paid).toBe(true)
    expect(value.note).toBeNull()
    expect(value.id).toBe('SO-1')
  })

  it('deletes, adds and reorders table rows, a new row having every column', () => {
    const document = parseJsonDocument(order)!
    const rows = items(field(document.root, 'lines'))

    expect(tableColumns(rows)).toEqual(['sku', 'qty', 'price', 'options'])

    rows.push(blankRow(rows))
    moveItem(rows, 2, -2)
    rows.splice(1, 1)

    const lines = (JSON.parse(serialiseJson(document)) as { lines: unknown[] }).lines

    expect(lines).toEqual([
      { sku: '', qty: 0, price: 0, options: { gift: false } },
      { sku: 'B', qty: 1, options: { gift: true } }
    ])
  })

  it('edits a value nested in a table cell without flattening it', () => {
    const document = parseJsonDocument(order)!
    const gift = field(cellOf(items(field(document.root, 'lines'))[1]!, 'options')!.value, 'gift')

    if (gift.kind === 'boolean') {
      gift.value = false
    }

    expect((JSON.parse(serialiseJson(document)) as { lines: { options?: unknown }[] }).lines[1]!.options).toEqual({ gift: false })
    expect(summarise('json', order, serialiseJson(document))!.map(words)).toEqual(['lines row 2 options.gift: true → false'])
  })

  it('is not a document when the text is not JSON', () => {
    expect(parseJsonDocument('{"a":1,}')).toBeNull()
    expect(parseJsonDocument('<a/>')).toBeNull()
  })
})

describe('the CSV document', () => {
  const text = 'sku,name,qty\r\nA,"Widget, large",2\r\nB,"Say ""hi""",1\r\n'

  it('reads quotes, commas and CRLF, and writes an untouched grid back byte for byte', () => {
    const document = parseCsvDocument(text)!

    expect(document.delimiter).toBe(',')
    expect(document.eol).toBe('\r\n')
    expect(document.rows[0]![1]!.value).toBe('Widget, large')
    expect(document.rows[1]![1]!.value).toBe('Say "hi"')
    expect(serialiseCsv(document)).toBe(text)
  })

  it('keeps the delimiter, quoting and line endings on an edit', () => {
    const document = parseCsvDocument(text)!

    document.rows[0]![2]!.value = '3'
    document.rows.push(blankCsvRow(document))
    document.rows[2]![0]!.value = 'C'
    document.rows[2]![1]!.value = 'a "new" one'
    moveItem(document.rows, 2, -1)

    expect(serialiseCsv(document)).toBe('sku,name,qty\r\nA,"Widget, large",3\r\nC,"a ""new"" one",\r\nB,"Say ""hi""",1\r\n')
  })

  it('keeps a semicolon delimiter and quoting every field when the source did', () => {
    const document = parseCsvDocument('"a";"b"\n"1";"2"')!

    document.rows[0]![1]!.value = '3'

    expect(serialiseCsv(document)).toBe('"a";"b"\n"1";"3"')
  })

  it('is not a grid without a header and rows of the same width', () => {
    expect(parseCsvDocument('just text')).toBeNull()
    expect(parseCsvDocument('a,b\n1')).toBeNull()
    expect(parseCsvDocument('a,b\n"1,2')).toBeNull()
    expect(parseCsvDocument('{"a":1,"b":2}')).toBeNull()
  })
})

describe('the change summary', () => {
  it('names each changed field and row in plain words', () => {
    const after = order
      .replace('"email": "a@example.com"', '"email": "b@example.com"')
      .replace('"qty": 2', '"qty": 3')
      .replace('"paid": false,\n', '')
      .replace('["rush", "gift"]', '["rush", "gift", "fragile"]')

    expect(summarise('json', order, after)!.map(words)).toEqual([
      'paid removed',
      'customer.email changed',
      'tags: row 3 added',
      'lines row 1 qty: 2 → 3'
    ])
  })

  it('reads a deleted row as that, not as every later row changing', () => {
    const before = '{"lines":[{"n":1},{"n":2},{"n":3}]}'
    const after = '{"lines":[{"n":1},{"n":3}]}'

    expect(summarise('json', before, after)!.map(words)).toEqual(['lines: row 2 removed'])
  })

  it('reads rows in a new order as reordered', () => {
    expect(summarise('json', '{"lines":[{"n":1},{"n":2}]}', '{"lines":[{"n":2},{"n":1}]}')!.map(words)).toEqual(['lines: rows reordered'])
    expect(summarise('csv', 'a,b\n1,2\n3,4\n', 'a,b\n3,4\n1,2\n')!.map(words)).toEqual(['Rows reordered'])
  })

  it('names CSV cells by their column', () => {
    expect(summarise('csv', 'sku,qty\nA,2\nB,1\n', 'sku,qty\nA,3\n')!.map(words)).toEqual(['row 1 qty: 2 → 3', 'Row 2 removed'])
  })

  it('has nothing to say when the edit no longer parses', () => {
    expect(summarise('json', order, '{')).toBeNull()
    expect(summarise('lines', 'a', 'b')).toBeNull()
  })
})

describe('the editor a body opens in', () => {
  it('opens JSON as a form, CSV as a grid, and anything else, or what does not parse, as lines', () => {
    expect(structuredFormat(order, 'json', 'application/json')).toBe('json')
    expect(structuredFormat('a,b\n1,2\n', 'text', 'text/csv')).toBe('csv')
    expect(structuredFormat('a;b\n1;2\n', 'text', null)).toBe('csv')
    expect(structuredFormat('{"a":', 'json', 'application/json')).toBe('lines')
    expect(structuredFormat('<order><sku>A,B</sku></order>', 'xml', 'application/xml')).toBe('lines')
    expect(structuredFormat('UNA:+.? \'UNB+UNOC:3', 'text', 'application/edifact')).toBe('lines')
  })
})
