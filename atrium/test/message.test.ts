import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import MessagePage from '../src/pages/messages/[message].vue'
import { mockPackageApi, reply, settle } from '@refactor-circus/atrium/testing'
import { atriumApi, callsTo, leaveImpex, message, messageBody, mountImpexPage, page, resetImpex } from './support'
import { mockAtriumApi } from '@refactor-circus/atrium/testing'

/*
 * `impex.message` (AC 54, 56): one ledger entry from `impex.messages.show`,
 * with its body preview and the run it belongs to, and its replays: Retry
 * replays it unchanged, Edit and retry through the line editor, its syntax
 * check and a diff against the original.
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

    it('edits lines, shows the diff, and sends the edited body once confirmed', async () => {
      const calls = mockPackageApi('impex', routes())

      const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

      await wrapper.find('[data-testid="impex-message-edit"]').trigger('click')
      await settle()

      const textarea = wrapper.find('[data-testid="impex-line-editor"] textarea')

      expect((textarea.element as HTMLTextAreaElement).value).toBe(messageBody.body)
      expect(wrapper.findAll('[data-testid="impex-line-editor-gutter"] li')).toHaveLength(4)

      // Put the cursor on line 3 ("qty") and move it above line 2 ("sku").
      const element = textarea.element as HTMLTextAreaElement
      element.setSelectionRange(22, 22)
      await textarea.trigger('click')
      expect(wrapper.find('[data-testid="impex-line-editor-position"]').text()).toContain('Line 3 of 4')

      await wrapper.find('[data-testid="impex-line-editor-up"]').trigger('click')
      await wrapper.find('[data-testid="impex-line-editor-insert"]').trigger('click')
      await settle()

      expect((textarea.element as HTMLTextAreaElement).value).toBe('{\n  "qty": 1\n\n  "sku": "ABC-1",\n}')
      // The moved line left a trailing comma behind: no longer JSON.
      expect(wrapper.find('[data-testid="impex-replay-syntax"]').text()).toBe('Invalid JSON')
      expect(wrapper.find('[data-testid="impex-replay-review"]').attributes('disabled')).toBeDefined()

      await textarea.setValue('{\n  "qty": 2,\n  "sku": "ABC-1"\n}')
      expect(wrapper.find('[data-testid="impex-replay-syntax"]').text()).toBe('Valid JSON')

      await wrapper.find('[data-testid="impex-replay-review"]').trigger('click')

      expect(wrapper.find('[data-testid="impex-replay-diff-summary"]').text()).toBe('2 lines added, 2 lines removed.')
      expect(wrapper.findAll('[data-testid="impex-replay-diff"] [data-kind="added"]')).toHaveLength(2)
      expect(callsTo(calls, 'POST', '/messages/{message}/replay')).toHaveLength(0)

      await wrapper.find('[data-testid="impex-replay-send"]').trigger('click')
      await settle()

      const replays = callsTo(calls, 'POST', '/messages/{message}/replay')

      expect(replays).toHaveLength(1)
      expect(replays[0]!.body).toEqual({ body: '{\n  "qty": 2,\n  "sku": "ABC-1"\n}' })
      expect(wrapper.find('[data-testid="impex-replay-editor"]').exists()).toBe(false)
    })

    it('deletes the line the cursor is on', async () => {
      mockPackageApi('impex', routes())

      const wrapper = await mountImpexPage(MessagePage, '/impex/messages/msg-1')

      await wrapper.find('[data-testid="impex-message-edit"]').trigger('click')
      await settle()

      const textarea = wrapper.find('[data-testid="impex-line-editor"] textarea')
      ;(textarea.element as HTMLTextAreaElement).setSelectionRange(2, 2)
      await textarea.trigger('keyup')
      await wrapper.find('[data-testid="impex-line-editor-delete"]').trigger('click')
      await settle()

      expect((textarea.element as HTMLTextAreaElement).value).toBe('{\n  "qty": 1\n}')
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
  })
})
