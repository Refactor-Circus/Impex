import { describe, expect, it } from 'vitest'
import { FORM_MAX_VALUES, formBody } from '../src/components/editor/bodyFormat'
import { describeChange, summarise } from '../src/components/editor/changeSummary'
import type { Change } from '../src/components/editor/changeSummary'
import { blankRow, cellOf, moveItem, parseJsonDocument, serialiseJson, tableColumns } from '../src/components/editor/jsonDocument'
import type { JsonNode } from '../src/components/editor/jsonDocument'
import en from '../src/locales/impex.en.json'

/*
 * The JSON form's model: a body read into an editable tree and written back
 * in the source's own layout, byte for byte when nothing changed, and the
 * plain-words summary of what an edit changed.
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
      expect(summarise(text, serialiseJson(document))).toEqual([])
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
    expect(summarise(order, serialiseJson(document))!.map(words)).toEqual(['lines row 2 options.gift: true → false'])
  })

  it('is not a document when the text is not JSON', () => {
    expect(parseJsonDocument('{"a":1,}')).toBeNull()
    expect(parseJsonDocument('<a/>')).toBeNull()
  })
})

describe('the change summary', () => {
  it('names each changed field and row in plain words', () => {
    const after = order
      .replace('"email": "a@example.com"', '"email": "b@example.com"')
      .replace('"qty": 2', '"qty": 3')
      .replace('"paid": false,\n', '')
      .replace('["rush", "gift"]', '["rush", "gift", "fragile"]')

    expect(summarise(order, after)!.map(words)).toEqual([
      'paid removed',
      'customer.email changed',
      'tags: row 3 added',
      'lines row 1 qty: 2 → 3'
    ])
  })

  it('reads a deleted row as that, not as every later row changing', () => {
    const before = '{"lines":[{"n":1},{"n":2},{"n":3}]}'
    const after = '{"lines":[{"n":1},{"n":3}]}'

    expect(summarise(before, after)!.map(words)).toEqual(['lines: row 2 removed'])
  })

  it('reads rows in a new order as reordered', () => {
    expect(summarise('{"lines":[{"n":1},{"n":2}]}', '{"lines":[{"n":2},{"n":1}]}')!.map(words)).toEqual(['lines: rows reordered'])
    expect(summarise('[{"n":1},{"n":2}]', '[{"n":2},{"n":1}]')!.map(words)).toEqual(['Rows reordered'])
  })

  it('has nothing to say when the edit no longer parses', () => {
    expect(summarise(order, '{')).toBeNull()
  })
})

describe('the bodies the form opens', () => {
  it('opens JSON, and only JSON within the form\'s size', () => {
    expect(formBody(order).editable).toBe(true)
    expect(formBody('{"a":')).toEqual({ editable: false, reason: 'not_json' })
    expect(formBody('<order><sku>A</sku></order>')).toEqual({ editable: false, reason: 'not_json' })
    expect(formBody('sku,qty\nA,1\n')).toEqual({ editable: false, reason: 'not_json' })
    expect(formBody(JSON.stringify(Array.from({ length: FORM_MAX_VALUES }, (_, n) => n)))).toEqual({ editable: false, reason: 'too_complex' })
  })
})
