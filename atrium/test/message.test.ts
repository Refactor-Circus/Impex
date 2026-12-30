import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import MessagePage from '../src/pages/messages/[message].vue'
import { mockPackageApi, reply, settle } from '@refactor-circus/atrium/testing'
import { atriumApi, callsTo, leaveImpex, message, messageBody, mountImpexPage, page, resetImpex } from './support'
import { mockAtriumApi } from '@refactor-circus/atrium/testing'

/*
 * `impex.message` (AC 54, 56): one ledger entry from `impex.messages.show`,
 * with its body preview and the run it belongs to, and its replays: Retry
 * replays it unchanged, Edit and retry through a form (JSON only, no raw
 * text), with a plain-words summary of the changes.
 */

const { api } = vi.hoisted(() => ({ api: vi.fn() }))

mockAtriumApi(api)

describe('impex.message', () => {
  beforeEach(async () => {
    api.mockReset()
    api.mockImplementation(atriumApi)
    await resetImpex()
  })

  afterEach(leaveImpex)

  it('loads the message from impex.messages.show, linking to its run', async () => {
    const calls = mockPackageApi('impex', { 'GET /messages/{message}': { data: { ...message, signature_valid: true } } })

    const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

    expect(callsTo(calls, 'GET', '/messages/{message}').some(call => call.path === '/messages/msg-1')).toBe(true)
    expect(wrapper.find('[data-testid="impex-message-body"]').text()).toBe('{"ok":true}')
    expect(wrapper.find('[data-testid="impex-message-run"]').attributes('href')).toBe('/impex/runs/run-1')
    expect(wrapper.find('[data-testid="impex-message-started-run"]').attributes('href')).toBe('/impex/runs/run-2')
    expect(wrapper.find('[data-testid="impex-message-response"]').text()).toBe('{"accepted":true}')
    expect(wrapper.find('[data-testid="impex-message-signature"]').text()).toBe('Verified')
  })

  it('asks atrium.screens.show for impex.message with the message as record and the open tab', async () => {
    mockPackageApi('impex', { 'GET /messages/{message}': { data: message } })

    await mountImpexPage(MessagePage, '/impex/messages/msg-1?tab=keen.activity')

    expect(api).toHaveBeenCalledWith('/screens/impex.message', { query: { record: 'msg-1', tab: 'keen.activity' } })
  })

  it('shows the no-access state on a 403', async () => {
    mockPackageApi('impex', { 'GET /messages/{message}': reply(403) })

    const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

    expect(wrapper.find('[data-testid="atrium-no-access"]').exists()).toBe(true)
  })

  it('shows the not-found state on a 404', async () => {
    mockPackageApi('impex', { 'GET /messages/{message}': reply(404) })

    const wrapper = await mountImpexPage(MessagePage, '/impex/messages/missing')

    expect(wrapper.find('[data-testid="impex-not-found"]').exists()).toBe(true)
  })

  describe('replaying', () => {
    const failed = { ...message, status_code: 500, error: { message: 'The endpoint answered 500.' } }
    const replayed = { ...message, id: 'msg-2', replayed_from_id: 'msg-1', body_edited: true, status_code: 202 }

    function routes(overrides: Record<string, unknown> = {}) {
      return {
        'GET /messages/{message}': { data: failed },
        'GET /messages/{message}/body': { data: messageBody },
        'GET /messages': page([]),
        'POST /messages/{message}/replay': { data: replayed },
        ...overrides
      }
    }

    it('retries a message unchanged, then lists the replay', async () => {
      let retried = false
      const calls = mockPackageApi('impex', routes({
        'GET /messages': () => page(retried ? [replayed] : []),
        'POST /messages/{message}/replay': () => {
          retried = true
          return { data: replayed }
        }
      }))

      const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

      expect(wrapper.find('[data-testid="impex-message-replays"]').exists()).toBe(false)

      await wrapper.find('[data-testid="impex-message-retry"]').trigger('click')
      await settle()

      const replays = callsTo(calls, 'POST', '/messages/{message}/replay')

      expect(replays).toHaveLength(1)
      expect(replays[0]!.path).toBe('/messages/msg-1/replay')
      expect(replays[0]!.body).toEqual({})
      expect(wrapper.find('[data-testid="impex-notice"]').text()).toContain('msg-2')
      expect(wrapper.find('[data-testid="impex-message-replay-msg-2"]').attributes('href')).toBe('/impex/messages/msg-2')
    })

    it('shows the field errors of a 422 from the server\'s own check', async () => {
      mockPackageApi('impex', routes({ 'POST /messages/{message}/replay': reply(422, { message: 'Invalid.', errors: { message: ['This message\'s body was not kept.'] } }) }))

      const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

      await wrapper.find('[data-testid="impex-message-retry"]').trigger('click')
      await settle()

      expect(wrapper.find('[data-testid="impex-field-errors"] [data-field="message"]').text()).toContain('was not kept')
    })

    it('shows the no-access notice when the API refuses the replay', async () => {
      mockPackageApi('impex', routes({ 'POST /messages/{message}/replay': reply(403) }))

      const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

      await wrapper.find('[data-testid="impex-message-retry"]').trigger('click')
      await settle()

      expect(wrapper.find('[data-testid="atrium-no-access"]').exists()).toBe(true)
    })

    it('says why a body over the editing limit cannot be edited, and still offers Retry', async () => {
      mockPackageApi('impex', routes({ 'GET /messages/{message}/body': { data: { ...messageBody, editable: false, reason: 'too_large', body: null, bytes: 4000000 } } }))

      const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

      expect(wrapper.find('[data-testid="impex-message-edit"]').exists()).toBe(false)
      expect(wrapper.find('[data-testid="impex-message-retry"]').exists()).toBe(true)
      expect(wrapper.find('[data-testid="impex-message-not-editable"]').text()).toContain('over the 1048576-byte limit')
    })

    it('offers no replay when the body was not kept', async () => {
      mockPackageApi('impex', routes({ 'GET /messages/{message}/body': { data: { ...messageBody, available: false, editable: false, reason: 'not_kept', body: null } } }))

      const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

      expect(wrapper.find('[data-testid="impex-message-retry"]').exists()).toBe(false)
      expect(wrapper.find('[data-testid="impex-message-not-editable"]').text()).toContain('was not kept')
    })

    it('links a replay to the message it replays', async () => {
      mockPackageApi('impex', routes({ 'GET /messages/{message}': { data: replayed } }))

      const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-2')

      expect(wrapper.find('[data-testid="impex-message-details"]').text()).toContain('Replay of')
      expect(wrapper.find('[data-testid="impex-message-details"] a[href="/impex/messages/msg-1"]').exists()).toBe(true)
    })

    describe('the structured editor', () => {
      const order = '{\n    "id": "SO-1",\n    "paid": false,\n    "lines": [\n        {"sku": "A", "qty": 2},\n        {"sku": "B", "qty": 1, "options": {"gift": true}}\n    ]\n}'

      async function open(body: Record<string, unknown>) {
        const calls = mockPackageApi('impex', routes({ 'GET /messages/{message}/body': { data: { ...messageBody, ...body } } }))
        const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

        await wrapper.find('[data-testid="impex-message-edit"]').trigger('click')
        await settle()

        return { calls, wrapper }
      }

      type Page = Awaited<ReturnType<typeof open>>['wrapper']

      async function input(wrapper: Page, testid: string, value: string) {
        await wrapper.find(`[data-testid="${testid}"]`).setValue(value)
        await settle()
      }

      async function click(wrapper: Page, testid: string) {
        await wrapper.find(`[data-testid="${testid}"]`).trigger('click')
        await settle()
      }

      function changes(wrapper: Page): string[] {
        return wrapper.findAll('[data-testid="impex-replay-changes"] li').map(item => item.text())
      }

      function sent(calls: ReturnType<typeof mockPackageApi>): unknown {
        return callsTo(calls, 'POST', '/messages/{message}/replay')[0]?.body
      }

      function sentJson(calls: ReturnType<typeof mockPackageApi>): { lines: Record<string, unknown>[] } {
        return JSON.parse((sent(calls) as { body: string }).body) as { lines: Record<string, unknown>[] }
      }

      it('opens JSON as a form with typed fields, and sends an untouched form as the original bytes', async () => {
        const { calls, wrapper } = await open({})

        expect(wrapper.find('[data-testid="impex-json-form"]').exists()).toBe(true)
        expect((wrapper.find('[data-testid="impex-json-sku"]').element as HTMLInputElement).value).toBe('ABC-1')
        expect((wrapper.find('[data-testid="impex-json-qty"]').element as HTMLInputElement).value).toBe('1')
        expect(wrapper.find('[data-testid="impex-json-qty"]').attributes('aria-label')).toBe('qty')

        await click(wrapper, 'impex-replay-review')

        expect(wrapper.find('[data-testid="impex-replay-unchanged"]').exists()).toBe(true)

        await click(wrapper, 'impex-replay-send')

        expect(sent(calls)).toEqual({ body: messageBody.body })
      })

      it('keeps a number a number and a boolean a boolean, in the original layout', async () => {
        const { calls, wrapper } = await open({ body: order })

        await input(wrapper, 'impex-json-lines-1-qty', '3')
        await click(wrapper, 'impex-json-paid')
        await click(wrapper, 'impex-replay-review')

        expect(changes(wrapper)).toEqual(['paid: false → true', 'lines row 1 qty: 2 → 3'])

        await click(wrapper, 'impex-replay-send')

        const body = (sent(calls) as { body: string }).body

        expect(body).toContain('\n    "paid": true,\n')
        expect(body).toContain('\n            "qty": 3\n')
        expect(sentJson(calls).lines[0]).toEqual({ sku: 'A', qty: 3 })
      })

      it('deletes, adds and reorders table rows', async () => {
        const { calls, wrapper } = await open({ body: order })

        expect(wrapper.find('[data-testid="impex-json-lines-table"]').text()).toContain('options')

        await click(wrapper, 'impex-json-lines-1-delete')
        await click(wrapper, 'impex-json-lines-add')
        await input(wrapper, 'impex-json-lines-2-sku', 'C')
        await click(wrapper, 'impex-json-lines-2-up')
        await click(wrapper, 'impex-replay-review')

        // Row C shares no value with row A, so it reads as A removed and C added.
        expect(changes(wrapper)).toEqual(['lines: row 1 removed', 'lines: row 1 added'])

        await click(wrapper, 'impex-replay-send')

        expect(sentJson(calls).lines).toEqual([
          { sku: 'C', qty: 0, options: { gift: false } },
          { sku: 'B', qty: 1, options: { gift: true } }
        ])
      })

      it('opens a nested value in a table cell in its own editor', async () => {
        const { calls, wrapper } = await open({ body: order })

        await click(wrapper, 'impex-json-lines-2-options-open')

        expect(wrapper.find('[data-testid="impex-json-lines-nested"]').text()).toContain('Row 2, options')

        await click(wrapper, 'impex-json-lines-row-2-options.gift')
        await click(wrapper, 'impex-replay-review')

        expect(changes(wrapper)).toEqual(['lines row 2 options.gift: true → false'])

        await click(wrapper, 'impex-replay-send')

        expect(sentJson(calls).lines[1]!.options).toEqual({ gift: false })
      })

      it('refuses a number field anything but a number', async () => {
        const { wrapper } = await open({})

        await input(wrapper, 'impex-json-qty', 'two')

        expect(wrapper.find('[data-testid="impex-replay-invalid"]').exists()).toBe(true)
        expect(wrapper.find('[data-testid="impex-replay-review"]').attributes('disabled')).toBeDefined()
      })

      it('offers neither editing nor retrying for a body that is not JSON', async () => {
        mockPackageApi('impex', routes({ 'GET /messages/{message}/body': { data: { ...messageBody, editable: false, reason: 'not_json', body: null, content_type: 'application/xml' } } }))
        const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

        expect(wrapper.find('[data-testid="impex-message-edit"]').exists()).toBe(false)
        expect(wrapper.find('[data-testid="impex-message-retry"]').exists()).toBe(false)
        expect(wrapper.find('[data-testid="impex-message-not-editable"]').text()).toContain('channels carry JSON only')
      })

      it('retries an NDJSON body unchanged, without offering to edit it', async () => {
        mockPackageApi('impex', routes({ 'GET /messages/{message}/body': { data: { ...messageBody, editable: false, reason: 'ndjson', body: null, content_type: 'application/x-ndjson' } } }))
        const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

        expect(wrapper.find('[data-testid="impex-message-edit"]').exists()).toBe(false)
        expect(wrapper.find('[data-testid="impex-message-retry"]').exists()).toBe(true)
        expect(wrapper.find('[data-testid="impex-message-not-editable"]').text()).toContain('NDJSON')
      })

      it('offers no editing for a JSON body too large for the form', async () => {
        mockPackageApi('impex', routes({ 'GET /messages/{message}/body': { data: { ...messageBody, body: JSON.stringify(Array.from({ length: 6000 }, (_, n) => n)) } } }))
        const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

        expect(wrapper.find('[data-testid="impex-message-edit"]').exists()).toBe(false)
        expect(wrapper.find('[data-testid="impex-message-retry"]').exists()).toBe(true)
        expect(wrapper.find('[data-testid="impex-message-not-editable"]').text()).toContain('more fields than the editor can show')
      })
    })
  })
})
