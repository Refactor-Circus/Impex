<script setup lang="ts">
import { deleteLine, fromLines, insertLine, lineAt, moveLine, offsetOf, toLines } from './lineEditor'

/**
 * A raw text editor with line numbers, for a message body before a replay:
 * type in it as in any text field, and insert, delete or move the line the
 * cursor is on with the toolbar.
 */
const model = defineModel<string>({ required: true })

const { t } = useI18n()

const editor = useTemplateRef<HTMLElement>('editor')

/** The line the cursor is on, from 0. */
const current = ref(0)

const lines = computed(() => toLines(model.value))

/** Follows the cursor as the user clicks, types or selects. */
function track(event: Event): void {
  const target = event.target

  if (target instanceof HTMLTextAreaElement) {
    current.value = lineAt(target.value, target.selectionStart ?? 0)
  }
}

/** Applies a line operation, then puts the cursor on the line it leaves current. */
async function apply(next: string[], line: number): Promise<void> {
  model.value = fromLines(next)
  current.value = Math.max(0, Math.min(line, next.length - 1))

  await nextTick()

  const textarea = editor.value?.querySelector('textarea')

  if (textarea) {
    const offset = offsetOf(next, current.value)

    textarea.focus()
    textarea.setSelectionRange(offset, offset)
  }
}

function insertBelow(): Promise<void> {
  return apply(insertLine(lines.value, current.value), current.value + 1)
}

function remove(): Promise<void> {
  return apply(deleteLine(lines.value, current.value), current.value)
}

function move(by: number): Promise<void> {
  return apply(moveLine(lines.value, current.value, by), current.value + by)
}

/** Selects a line by its number in the gutter. */
function select(index: number): Promise<void> {
  return apply(lines.value, index)
}
</script>

<template>
  <div class="space-y-2" data-testid="impex-line-editor">
    <div class="flex flex-wrap items-center gap-2">
      <span class="text-sm text-muted" data-testid="impex-line-editor-position">
        {{ t('impex.replay.line_of', { line: current + 1, count: lines.length }) }}
      </span>
      <UButton size="xs" variant="outline" icon="i-lucide-plus" data-testid="impex-line-editor-insert" @click="insertBelow">
        {{ t('impex.replay.insert_line') }}
      </UButton>
      <UButton size="xs" variant="outline" icon="i-lucide-trash-2" data-testid="impex-line-editor-delete" @click="remove">
        {{ t('impex.replay.delete_line') }}
      </UButton>
      <UButton size="xs" variant="outline" icon="i-lucide-arrow-up" :disabled="current === 0" data-testid="impex-line-editor-up" @click="move(-1)">
        {{ t('impex.replay.move_up') }}
      </UButton>
      <UButton size="xs" variant="outline" icon="i-lucide-arrow-down" :disabled="current >= lines.length - 1" data-testid="impex-line-editor-down" @click="move(1)">
        {{ t('impex.replay.move_down') }}
      </UButton>
    </div>

    <div ref="editor" class="flex max-h-[32rem] overflow-auto rounded-md border border-default font-mono text-xs leading-5" @click.capture="track" @keyup.capture="track" @select.capture="track">
      <ol class="shrink-0 select-none border-r border-default bg-elevated/50 px-2 py-2 text-right text-muted" data-testid="impex-line-editor-gutter" :aria-label="t('impex.replay.line_numbers')">
        <li v-for="(_, index) in lines" :key="index" :class="index === current ? 'font-semibold text-highlighted' : ''" :data-line="index + 1" @click="select(index)">
          {{ index + 1 }}
        </li>
      </ol>
      <UTextarea
        v-model="model"
        :rows="Math.max(lines.length, 4)"
        autoresize
        variant="none"
        class="w-full"
        :ui="{ base: 'font-mono text-xs leading-5 whitespace-pre resize-none py-2' }"
        spellcheck="false"
        wrap="off"
        :aria-label="t('impex.replay.editor')"
        data-testid="impex-line-editor-text"
      />
    </div>
  </div>
</template>
