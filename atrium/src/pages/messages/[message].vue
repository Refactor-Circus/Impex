<script setup lang="ts">
import ImpexFlash from '../../components/ImpexFlash.vue'
import ImpexBodyEditor from '../../components/editor/ImpexBodyEditor.vue'
import ImpexState from '../../components/ImpexState.vue'
import { formBody } from '../../components/editor/bodyFormat'
import { describeChange, summarise } from '../../components/editor/changeSummary'
import { parseJsonDocument } from '../../components/editor/jsonDocument'
import { formatDate, messagePath, runPath, useImpexAction, useImpexResource } from '../../components/shared'
import type { AtriumDetailsItem } from '@refactor-circus/atrium'
import type { components } from '../../../../client/src/schema'

/**
 * `impex.message`: one ledger entry (`impex.messages.show`), with its
 * headers, its body preview, the run that caused it, the run it started (for
 * an outbound message, the one sending it), and its replays.
 *
 * Retry replays it unchanged (`impex.messages.replay`); Edit and retry loads
 * the full body (`impex.messages.body.show`) into a form (only a JSON body
 * can be edited, and never as raw text), lists what changed in plain words,
 * and replays it once confirmed. A body that is not JSON is offered neither:
 * channels carry JSON only. The original never changes: a replay is a new
 * message, linked both ways on this page. Who may replay is the API's to say
 * (D-031): a refusal shows the no-access notice.
 */
type MessageBody = components['schemas']['MessageBodyResource']

const { t } = useI18n()
const route = useRoute()

const id = computed(() => String(route.params.message ?? ''))

const message = useImpexResource(async client => integrationData(await client.GET('/messages/{message}', { params: { path: { message: id.value } } })).data, id)

const body = useImpexResource<MessageBody>(async client => integrationData(await client.GET('/messages/{message}/body', { params: { path: { message: id.value } } })).data, id)

const replays = useImpexResource(async client => integrationData(await client.GET('/messages', { params: { query: { replayed_from: id.value } } })).data, id)

const action = useImpexAction()

/** The editor: closed, editing, or reviewing the changes before sending. */
const mode = ref<'closed' | 'editing' | 'reviewing'>('closed')
const draft = ref('')

const signature = computed(() => {
  const valid = message.data.value?.signature_valid

  return valid === true ? t('impex.message.verified') : valid === false ? t('impex.message.bad_signature') : t('impex.message.unsigned')
})

/** The message's facts; the run it belongs to only when it has one, and what it replays when it is a replay. */
const details = computed<AtriumDetailsItem[]>(() => {
  const value = message.data.value

  if (!value) {
    return []
  }

  return [
    { key: 'when', label: t('impex.messages.when'), value: formatDate(value.occurred_at) },
    { key: 'transport', label: t('impex.messages.transport'), value: value.transport },
    { key: 'status_code', label: t('impex.messages.status_code'), value: value.status_code },
    { key: 'duration', label: t('impex.message.duration'), value: value.duration_ms === null ? null : t('impex.message.milliseconds', { count: value.duration_ms }) },
    { key: 'size', label: t('impex.message.size'), value: t('impex.message.bytes', { count: value.bytes }) },
    { key: 'signature', label: t('impex.message.signature'), value: signature.value, testid: 'impex-message-signature' },
    ...(value.direction === 'outbound' && value.started_run_id
      ? [{ key: 'sent_at', label: t('impex.message.sent_at'), value: formatDate(value.sent_at) ?? t('impex.message.not_sent'), testid: 'impex-message-sent-at' }]
      : []),
    ...(value.started_run_id ? [{ key: 'started_run', label: t('impex.message.started_run'), wide: true }] : []),
    ...(value.run_id ? [{ key: 'run', label: t('impex.message.run'), wide: true }] : []),
    ...(value.replayed_from_id
      ? [
          { key: 'replay_of', label: t('impex.replay.replay_of'), value: value.replayed_from_id, href: messagePath(value.replayed_from_id), mono: true, testid: 'impex-message-replay-of' },
          { key: 'body_edited', label: t('impex.replay.body_edited'), value: value.body_edited ? t('impex.replay.yes') : t('impex.replay.no') }
        ]
      : [])
  ]
})

const original = computed(() => body.data.value?.body ?? '')
/** The body as the form reads it, when the API says it can be edited. */
const form = computed(() => body.data.value?.editable ? formBody(original.value) : null)

/** Whether the body can be sent again: kept, and JSON, as every channel carries. */
const retryable = computed(() => body.data.value?.available === true && body.data.value.reason !== 'not_json' && body.data.value.reason !== 'binary')

/** Why the body cannot be edited, as the API or the form says, in words. */
const notEditable = computed(() => {
  const value = body.data.value

  if (!value) {
    return null
  }

  if (value.editable) {
    return form.value?.editable === false ? t(`impex.replay.reasons.${form.value.reason}`) : null
  }

  return value.reason === 'too_large'
    ? t('impex.replay.too_large', { bytes: value.bytes, max: value.editable_max_bytes })
    : t(`impex.replay.reasons.${value.reason ?? 'not_kept'}`)
})

/** The draft is JSON: a number field holding something else makes it not. */
const valid = computed(() => parseJsonDocument(draft.value) !== null)
const changed = computed(() => draft.value !== original.value)
const overLimit = computed(() => new TextEncoder().encode(draft.value).length > (body.data.value?.editable_max_bytes ?? Number.POSITIVE_INFINITY))
/** What changed, field by field and row by row. */
const changes = computed(() => summarise(original.value, draft.value) ?? [])

/** Opens, closes or switches the editor. */
function show(next: 'closed' | 'editing' | 'reviewing'): void {
  mode.value = next
}

function edit(): void {
  action.reset()
  draft.value = original.value
  mode.value = 'editing'
}

/** Replays the message, with the draft when one is given, then lists the replay. */
async function replay(edited?: string): Promise<void> {
  const client = message.client

  if (!client) {
    return
  }

  await action.run(
    async () => integrationData(await client.POST('/messages/{message}/replay', {
      params: { path: { message: id.value } },
      body: edited === undefined ? {} : { body: edited }
    })).data,
    async (replayed) => {
      mode.value = 'closed'
      await replays.reload()
      return t('impex.replay.done', { id: replayed.id })
    }
  )
}
</script>

<template>
  <div class="space-y-4" data-testid="impex-message">
    <AtriumIntegrationScreen screen-key="impex.message" :record="id">
      <ImpexState :error="message.error.value" :ready="message.data.value !== null">
        <div v-if="message.data.value" class="space-y-4">
          <AtriumPageHeader :title="`${t(`impex.directions.${message.data.value.direction}`)} · ${message.data.value.channel}`">
            <template #meta>
              <p class="font-mono">{{ message.data.value.method }} {{ message.data.value.endpoint }}</p>
            </template>
            <template v-if="retryable">
              <UButton variant="outline" icon="i-lucide-rotate-cw" :loading="action.busy.value" data-testid="impex-message-retry" @click="replay()">
                {{ t('impex.replay.retry') }}
              </UButton>
              <UButton v-if="form?.editable" variant="outline" icon="i-lucide-pencil" :disabled="mode !== 'closed'" data-testid="impex-message-edit" @click="edit">
                {{ t('impex.replay.edit') }}
              </UButton>
            </template>
          </AtriumPageHeader>

          <ImpexFlash :action="action" />

          <UAlert v-if="notEditable" color="neutral" variant="subtle" icon="i-lucide-info" :description="notEditable" data-testid="impex-message-not-editable" />

          <UCard v-if="mode !== 'closed'" data-testid="impex-replay-editor">
            <template #header>
              <h2 class="font-medium">{{ t('impex.replay.edit_title') }}</h2>
            </template>

            <div class="space-y-3">
              <ImpexBodyEditor v-if="form?.editable" v-show="mode === 'editing'" v-model="draft" :document="form.document" />

              <UAlert v-if="!valid" color="error" variant="subtle" icon="i-lucide-circle-alert" :description="t('impex.replay.invalid')" data-testid="impex-replay-invalid" />
              <UAlert v-if="overLimit" color="error" variant="subtle" icon="i-lucide-circle-alert" :description="t('impex.replay.too_large_edit', { max: body.data.value?.editable_max_bytes ?? 0 })" data-testid="impex-replay-over-limit" />

              <div v-if="mode === 'reviewing'" class="space-y-3" data-testid="impex-replay-review-step">
                <p v-if="!changed" class="text-sm text-muted" data-testid="impex-replay-unchanged">{{ t('impex.replay.unchanged') }}</p>
                <template v-else>
                  <h3 class="text-sm font-medium">{{ t('impex.replay.changes_title') }}</h3>
                  <ul class="list-disc space-y-1 pl-5 text-sm" data-testid="impex-replay-changes">
                    <li v-for="(change, index) in changes" :key="index">{{ describeChange(change, t) }}</li>
                  </ul>
                </template>
              </div>
            </div>

            <template #footer>
              <div class="flex flex-wrap justify-end gap-2">
                <UButton variant="ghost" data-testid="impex-replay-cancel" @click="show('closed')">
                  {{ t('impex.common.cancel') }}
                </UButton>
                <UButton v-if="mode === 'editing'" :disabled="!valid || overLimit" data-testid="impex-replay-review" @click="show('reviewing')">
                  {{ t('impex.replay.review') }}
                </UButton>
                <template v-else>
                  <UButton variant="outline" data-testid="impex-replay-back" @click="show('editing')">
                    {{ t('impex.replay.back') }}
                  </UButton>
                  <UButton icon="i-lucide-send" :disabled="!valid || overLimit" :loading="action.busy.value" data-testid="impex-replay-send" @click="replay(draft)">
                    {{ t('impex.replay.send') }}
                  </UButton>
                </template>
              </div>
            </template>
          </UCard>

          <UCard>
            <AtriumDetails :items="details" :columns="2" :empty="t('impex.common.none')" data-testid="impex-message-details">
              <template #started_run>
                <ULink :to="runPath(message.data.value.started_run_id ?? '')" class="atrium-mono" data-testid="impex-message-started-run">{{ message.data.value.started_run_id }}</ULink>
              </template>
              <template #run>
                <ULink :to="runPath(message.data.value.run_id ?? '')" class="atrium-mono" data-testid="impex-message-run">{{ message.data.value.run_id }}</ULink>
              </template>
            </AtriumDetails>
          </UCard>

          <UCard v-if="replays.data.value?.length" data-testid="impex-message-replays">
            <template #header>
              <h2 class="font-medium">{{ t('impex.replay.replays') }}</h2>
            </template>
            <ul class="space-y-1 text-sm">
              <li v-for="replayed in replays.data.value" :key="replayed.id" class="flex flex-wrap items-center gap-2">
                <ULink :to="messagePath(replayed.id)" class="atrium-mono" :data-testid="`impex-message-replay-${replayed.id}`">{{ replayed.id }}</ULink>
                <span class="text-muted">{{ formatDate(replayed.occurred_at) }}</span>
                <UBadge v-if="replayed.body_edited" color="warning" variant="subtle">{{ t('impex.replay.edited') }}</UBadge>
                <UBadge v-if="replayed.status_code !== null" :color="replayed.status_code >= 400 ? 'error' : 'success'" variant="subtle">{{ replayed.status_code }}</UBadge>
              </li>
            </ul>
          </UCard>

          <UCard v-if="message.data.value.headers && Object.keys(message.data.value.headers).length">
            <template #header>
              <h2 class="font-medium">{{ t('impex.message.headers') }}</h2>
            </template>
            <pre class="overflow-x-auto text-xs">{{ JSON.stringify(message.data.value.headers, null, 2) }}</pre>
          </UCard>

          <UCard>
            <template #header>
              <h2 class="font-medium">{{ t('impex.message.body') }}</h2>
            </template>
            <pre class="overflow-x-auto whitespace-pre-wrap text-xs" data-testid="impex-message-body">{{ message.data.value.body_preview || t('impex.message.empty_body') }}</pre>
            <p v-if="message.data.value.body_artifact_id" class="mt-2 text-sm text-muted">
              {{ t('impex.message.body_on_disk', { id: message.data.value.body_artifact_id }) }}
            </p>
          </UCard>

          <UCard v-if="message.data.value.response_preview">
            <template #header>
              <h2 class="font-medium">{{ t('impex.message.response') }}</h2>
            </template>
            <pre class="overflow-x-auto whitespace-pre-wrap text-xs" data-testid="impex-message-response">{{ message.data.value.response_preview }}</pre>
          </UCard>

          <UCard v-if="message.data.value.error">
            <template #header>
              <h2 class="font-medium">{{ t('impex.run.error') }}</h2>
            </template>
            <pre class="overflow-x-auto text-xs">{{ JSON.stringify(message.data.value.error, null, 2) }}</pre>
          </UCard>
        </div>
      </ImpexState>
    </AtriumIntegrationScreen>
  </div>
</template>
