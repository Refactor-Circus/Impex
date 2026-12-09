<script setup lang="ts">
import { NUMBER } from './jsonDocument'
import type { JsonScalar } from './jsonDocument'

/**
 * One JSON value in the form, edited as its own type: text for a string (a
 * text area when it holds line breaks), a number field that keeps the value
 * a number, a switch for a boolean, and null shown as null.
 */
const props = defineProps<{
  node: JsonScalar
  /** What the value is, for its accessible name */
  label: string
  testid: string
}>()

const { t } = useI18n()

const invalidNumber = computed(() => props.node.kind === 'number' && !NUMBER.test(props.node.raw))

function setString(value: unknown): void {
  if (props.node.kind === 'string') {
    props.node.value = String(value ?? '')
  }
}

function setNumber(value: unknown): void {
  if (props.node.kind === 'number') {
    props.node.raw = String(value ?? '').trim()
  }
}

function setBoolean(value: unknown): void {
  if (props.node.kind === 'boolean') {
    props.node.value = value === true
  }
}
</script>

<template>
  <div class="min-w-0">
    <UTextarea
      v-if="node.kind === 'string' && /[\r\n]/.test(node.value)"
      :model-value="node.value"
      autoresize
      :rows="2"
      class="w-full"
      :aria-label="label"
      :data-testid="testid"
      @update:model-value="setString"
    />
    <UInput
      v-else-if="node.kind === 'string'"
      :model-value="node.value"
      class="w-full"
      :aria-label="label"
      :data-testid="testid"
      @update:model-value="setString"
    />
    <template v-else-if="node.kind === 'number'">
      <UInput
        :model-value="node.raw"
        inputmode="decimal"
        class="w-full"
        :color="invalidNumber ? 'error' : undefined"
        :aria-label="label"
        :aria-invalid="invalidNumber"
        :data-testid="testid"
        @update:model-value="setNumber"
      />
      <p v-if="invalidNumber" class="mt-1 text-xs text-error">{{ t('impex.editor.not_a_number') }}</p>
    </template>
    <USwitch
      v-else-if="node.kind === 'boolean'"
      :model-value="node.value"
      :label="node.value ? 'true' : 'false'"
      :aria-label="label"
      :data-testid="testid"
      @update:model-value="setBoolean"
    />
    <UBadge v-else color="neutral" variant="subtle" class="font-mono" :data-testid="testid">null</UBadge>
  </div>
</template>
