<script setup lang="ts">
import ImpexCsvGrid from './ImpexCsvGrid.vue'
import ImpexJsonNode from './ImpexJsonNode.vue'
import ImpexLineEditor from './ImpexLineEditor.vue'
import { parseCsvDocument, serialiseCsv } from './csvDocument'
import type { CsvDocument } from './csvDocument'
import { parseJsonDocument, serialiseJson } from './jsonDocument'
import type { JsonDocument, JsonNode } from './jsonDocument'
import { checkSyntax } from './lineEditor'
import type { BodyFormat } from './bodyFormat'

/**
 * The body editor of Edit and retry. A JSON body opens as a form and a CSV
 * body as a grid; every edit is written back to the draft in the body's own
 * layout. Anything else opens in the line editor, and so can JSON and CSV
 * through "Advanced: edit raw". Switching back re-reads the text, and stays
 * on the text, with the reason, when it no longer parses.
 */
const props = defineProps<{
  format: BodyFormat
}>()

const draft = defineModel<string>({ required: true })

const { t } = useI18n()

const raw = ref(props.format === 'lines')
const json = ref<JsonDocument | null>(null)
const csv = ref<CsvDocument | null>(null)
const parseError = ref<string | null>(null)

/** The value loaded into the form, to tell an untouched form from an edited one. */
let jsonBase: JsonNode | undefined
let csvBase: Pick<CsvDocument, 'header' | 'rows'> | undefined

/** Reads the draft into the form or grid; the reason it cannot, otherwise. */
function load(text: string): string | null {
  if (props.format === 'json') {
    const document = parseJsonDocument(text)

    if (document === null) {
      const check = checkSyntax(text, 'json')

      return check.valid ? t('impex.editor.not_json') : check.message
    }

    jsonBase = markRaw(parseJsonDocument(text)!.root)
    json.value = document

    return null
  }

  const document = parseCsvDocument(text)

  if (document === null) {
    return t('impex.editor.not_csv')
  }

  csvBase = markRaw(parseCsvDocument(text)!)
  csv.value = document

  return null
}

if (props.format !== 'lines') {
  parseError.value = load(draft.value)
  raw.value = parseError.value !== null
}

watch(json, (document) => {
  if (document !== null && !raw.value) {
    draft.value = serialiseJson(document, jsonBase)
  }
}, { deep: true })

watch(csv, (document) => {
  if (document !== null && !raw.value) {
    draft.value = serialiseCsv(document, csvBase)
  }
}, { deep: true })

function editRaw(): void {
  parseError.value = null
  raw.value = true
}

function editStructured(): void {
  parseError.value = load(draft.value)
  raw.value = parseError.value !== null
}
</script>

<template>
  <div class="space-y-3" data-testid="impex-body-editor" :data-mode="raw ? 'raw' : format">
    <div v-if="format !== 'lines'" class="flex flex-wrap items-center justify-between gap-2">
      <p class="text-sm text-muted">
        {{ raw ? t('impex.editor.raw_hint') : t(`impex.editor.${format}_hint`) }}
      </p>
      <USwitch
        :model-value="raw"
        :label="t('impex.editor.edit_raw')"
        data-testid="impex-editor-raw"
        @update:model-value="$event ? editRaw() : editStructured()"
      />
    </div>

    <UAlert
      v-if="raw && format !== 'lines' && parseError === null"
      color="warning"
      variant="subtle"
      icon="i-lucide-triangle-alert"
      :description="t('impex.editor.raw_warning')"
      data-testid="impex-editor-raw-warning"
    />
    <UAlert
      v-if="parseError !== null"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="t(`impex.editor.${format === 'csv' ? 'csv' : 'json'}_unparsed`)"
      :description="parseError"
      data-testid="impex-editor-parse-error"
    />

    <ImpexLineEditor v-if="raw" v-model="draft" />
    <div v-else-if="format === 'json' && json" class="max-h-[40rem] overflow-auto" data-testid="impex-json-form">
      <ImpexJsonNode :node="json.root" path="" />
    </div>
    <ImpexCsvGrid v-else-if="format === 'csv' && csv" :document="csv" />
  </div>
</template>
