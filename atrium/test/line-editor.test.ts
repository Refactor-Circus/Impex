import { describe, expect, it } from 'vitest'
import { checkSyntax, deleteLine, diffCounts, diffLines, editLine, fromLines, insertLine, lineAt, moveLine, offsetOf, toLines } from '../src/components/editor/lineEditor'

/*
 * The message page's line editor as plain functions: lines in and out, the
 * line operations, the diff against the original, and the syntax check the
 * API repeats before a replay.
 */

describe('the line editor', () => {
  const body = ['{', '  "sku": "ABC-1",', '  "qty": 1', '}']

  it('splits a body into lines and joins it back', () => {
    expect(toLines('a\nb\r\nc\rd')).toEqual(['a', 'b', 'c', 'd'])
    expect(fromLines(['a', 'b'])).toBe('a\nb')
    expect(toLines('')).toEqual([''])
  })

  it('finds the line a cursor is on, and where a line starts', () => {
    const text = fromLines(body)

    expect(lineAt(text, 0)).toBe(0)
    expect(lineAt(text, 2)).toBe(1)
    expect(lineAt(text, text.length)).toBe(3)
    expect(offsetOf(body, 2)).toBe(2 + 18)
  })

  it('edits, inserts, deletes and moves lines', () => {
    expect(editLine(body, 2, '  "qty": 2')).toEqual(['{', '  "sku": "ABC-1",', '  "qty": 2', '}'])
    expect(insertLine(body, 1, '  "note": "x",')).toEqual(['{', '  "sku": "ABC-1",', '  "note": "x",', '  "qty": 1', '}'])
    expect(insertLine(body, -1)).toEqual(['', ...body])
    expect(deleteLine(body, 2)).toEqual(['{', '  "sku": "ABC-1",', '}'])
    expect(deleteLine(['only'], 0)).toEqual([''])
    expect(moveLine(body, 2, -1)).toEqual(['{', '  "qty": 1', '  "sku": "ABC-1",', '}'])
    expect(moveLine(body, 0, -1)).toEqual(body)
    expect(moveLine(body, 3, 1)).toEqual(body)
  })

  it('diffs an edit against the original, line by line', () => {
    const edited = ['{', '  "sku": "ABC-2",', '  "qty": 1', '  "note": "x"', '}']
    const diff = diffLines(body, edited)

    expect(diff.map(line => `${line.kind === 'added' ? '+' : line.kind === 'removed' ? '-' : ' '}${line.text}`)).toEqual([
      ' {',
      '-  "sku": "ABC-1",',
      '+  "sku": "ABC-2",',
      '   "qty": 1',
      '+  "note": "x"',
      ' }'
    ])
    expect(diffCounts(diff)).toEqual({ added: 2, removed: 1 })
    expect(diff.find(line => line.text === '}')).toMatchObject({ before: 4, after: 5 })
  })

  it('diffs a moved line as removed and added, and nothing for no change', () => {
    expect(diffCounts(diffLines(body, moveLine(body, 2, -1)))).toEqual({ added: 1, removed: 1 })
    expect(diffLines(body, body).every(line => line.kind === 'same')).toBe(true)
    expect(diffCounts(diffLines([''], ['a', 'b']))).toEqual({ added: 2, removed: 1 })
  })

  it('checks JSON and XML syntax, and passes plain text', () => {
    expect(checkSyntax('{"sku":"ABC-1"}', 'json')).toEqual({ valid: true })
    expect(checkSyntax('{"sku":', 'json').valid).toBe(false)
    expect(checkSyntax('<order id="1"/>', 'xml')).toEqual({ valid: true })
    expect(checkSyntax('<order id="1">', 'xml').valid).toBe(false)
    expect(checkSyntax('', 'xml').valid).toBe(false)
    expect(checkSyntax('anything {', 'text')).toEqual({ valid: true })
  })
})
