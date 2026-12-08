<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import { blankCsvRow } from './csvDocument'
import type { CsvCell, CsvDocument } from './csvDocument'
import { moveItem } from './jsonDocument'

/**
 * A CSV body as a grid: the header row names the columns, every other row
 * is a row of cells to edit, and rows can be deleted, added and reordered.
 */
const props = defineProps<{
  document: CsvDocument
}>()

const { t } = useI18n()

const columns = computed<TableColumn<CsvCell[]>[]>(() => [
  ...props.document.header.map((cell, index) => ({ id: `c${index}`, header: cell.value || t('impex.editor.column', { number: index + 1 }) })),
  { id: 'actions', header: t('impex.editor.row_actions') }
])

/** A fresh array each time a row changes, so the table re-renders. */
const rows = computed(() => [...props.document.rows])

function columnName(index: number): string {
  return props.document.header[index]?.value || t('impex.editor.column', { number: index + 1 })
}

function setCell(row: number, column: number, value: unknown): void {
  const cell = props.document.rows[row]?.[column]

  if (cell !== undefined) {
    cell.value = String(value ?? '')
  }
}

function addRow(): void {
  props.document.rows.push(blankCsvRow(props.document))
}

function removeRow(index: number): void {
  props.document.rows.splice(index, 1)
}

function move(index: number, by: number): void {
  moveItem(props.document.rows, index, by)
}
</script>

<template>
  <div class="space-y-2" data-testid="impex-csv-grid">
    <UTable :data="rows" :columns="columns" class="rounded-md border border-default">
      <template v-for="(_, column) in document.header" :key="column" #[`c${column}-cell`]="{ row }">
        <UInput
          :model-value="document.rows[row.index]?.[column]?.value ?? ''"
          class="min-w-24"
          :aria-label="t('impex.editor.cell', { row: row.index + 1, column: columnName(column) })"
          :data-testid="`impex-csv-${row.index + 1}-${column + 1}`"
          @update:model-value="setCell(row.index, column, $event)"
        />
      </template>
      <template #actions-cell="{ row }">
        <div class="flex gap-1">
          <UButton size="xs" variant="ghost" color="neutral" icon="i-lucide-arrow-up" :disabled="row.index === 0" :aria-label="t('impex.editor.move_row_up', { row: row.index + 1 })" :data-testid="`impex-csv-${row.index + 1}-up`" @click="move(row.index, -1)" />
          <UButton size="xs" variant="ghost" color="neutral" icon="i-lucide-arrow-down" :disabled="row.index === document.rows.length - 1" :aria-label="t('impex.editor.move_row_down', { row: row.index + 1 })" :data-testid="`impex-csv-${row.index + 1}-down`" @click="move(row.index, 1)" />
          <UButton size="xs" variant="ghost" color="error" icon="i-lucide-trash-2" :aria-label="t('impex.editor.delete_row', { row: row.index + 1 })" :data-testid="`impex-csv-${row.index + 1}-delete`" @click="removeRow(row.index)" />
        </div>
      </template>
    </UTable>

    <UButton size="xs" variant="outline" icon="i-lucide-plus" data-testid="impex-csv-add" @click="addRow">
      {{ t('impex.editor.add_row') }}
    </UButton>
  </div>
</template>
