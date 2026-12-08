<script setup lang="ts">
import ImpexJsonNode from './ImpexJsonNode.vue'
import { serialiseJson } from './jsonDocument'
import type { JsonDocument } from './jsonDocument'

/**
 * The body editor of Edit and retry: a JSON body as a form. Every edit is
 * written back to the draft in the body's own layout, and an untouched form
 * gives back the body byte for byte. There is no raw text to edit.
 */
const props = defineProps<{
  document: JsonDocument
}>()

const draft = defineModel<string>({ required: true })

const { t } = useI18n()

/** The form's own copy, so the original stays as it came. */
const form = ref(structuredClone(toRaw(props.document)))
const base = markRaw(structuredClone(toRaw(props.document)).root)

watch(form, (document) => {
  draft.value = serialiseJson(document, base)
}, { deep: true })
</script>

<template>
  <div class="space-y-3" data-testid="impex-body-editor">
    <p class="text-sm text-muted">{{ t('impex.editor.json_hint') }}</p>
    <div class="max-h-[40rem] overflow-auto" data-testid="impex-json-form">
      <ImpexJsonNode :node="form.root" path="" />
    </div>
  </div>
</template>
