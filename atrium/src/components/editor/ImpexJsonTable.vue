<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import ImpexJsonNode from './ImpexJsonNode.vue'
import ImpexJsonScalar from './ImpexJsonScalar.vue'
import { blankLike, blankRow, cellOf, isScalar, moveItem, tableColumns } from './jsonDocument'
import type { JsonNode, JsonScalar } from './jsonDocument'

/**
 * An array of objects (order lines, say) as a table: a column per key any
 * row has, a cell per value, and rows to delete, add and reorder. A cell
 * holding an object or array opens its own editor below the table rather
 * than being flattened into columns.
 */
const props = defineProps<{
  node: Extract<JsonNode, { kind: 'array' }>
  path: string
}>()

const { t } = useI18n()

const keys = computed(() => tableColumns(props.node.items))

const columns = computed<TableColumn<JsonNode>[]>(() => [
  ...keys.value.map((key, index) => ({ id: `c${index}`, header: key })),
  { id: 'actions', header: t('impex.editor.row_actions') }
])

/** A fresh array each time a row changes, so the table re-renders. */
const rows = computed(() => [...props.node.items])

/** The nested cell open below the table. */
const open = ref<{ row: number, key: string } | null>(null)

const testid = computed(() => `impex-json-${(props.path || 'root').replace(/\s+/g, '-')}`)

/** A row's value for a column, if it has one. */
function valueAt(row: number, key: string): JsonNode | undefined {
  const item = props.node.items[row]

  return item === undefined ? undefined : cellOf(item, key)?.value
}

function scalarAt(row: number, key: string): JsonScalar | undefined {
  const value = valueAt(row, key)

  return value !== undefined && isScalar(value) ? value : undefined
}

/** What a nested cell's button says: how many fields or items it holds. */
function nestedSummary(row: number, key: string): string {
  const value = valueAt(row, key)

  return value?.kind === 'array'
    ? t('impex.editor.items', { count: value.items.length })
    : t('impex.editor.fields', { count: value?.kind === 'object' ? value.entries.length : 0 })
}

function cellLabel(row: number, key: string): string {
  return t('impex.editor.cell', { row: row + 1, column: key })
}

function addCell(row: number, key: string): void {
  const item = props.node.items[row]
  const sample = props.node.items.map(other => cellOf(other, key)?.value).find(value => value !== undefined)

  if (item?.kind === 'object') {
    item.entries.push({ key, value: blankLike(sample) })
  }
}

function openAt(row: number, key: string): void {
  open.value = { row, key }
}

function closeNested(): void {
  open.value = null
}

function addRow(): void {
  props.node.items.push(blankRow(props.node.items))
}

function removeRow(index: number): void {
  open.value = null
  props.node.items.splice(index, 1)
}

function move(index: number, by: number): void {
  open.value = null
  moveItem(props.node.items, index, by)
}

const openCell = computed(() => open.value === null ? undefined : valueAt(open.value.row, open.value.key))
</script>

<template>
  <div class="space-y-2" :data-testid="`${testid}-table`">
    <UTable :data="rows" :columns="columns" class="rounded-md border border-default">
      <template v-for="(key, index) in keys" :key="key" #[`c${index}-cell`]="{ row }">
        <ImpexJsonScalar
          v-if="scalarAt(row.index, key)"
          :node="scalarAt(row.index, key)!"
          :label="cellLabel(row.index, key)"
          :testid="`${testid}-${row.index + 1}-${key}`"
        />
        <UButton
          v-else-if="valueAt(row.index, key)"
          size="xs"
          variant="outline"
          icon="i-lucide-pencil"
          :aria-label="t('impex.editor.open_cell', { row: row.index + 1, column: key })"
          :data-testid="`${testid}-${row.index + 1}-${key}-open`"
          @click="openAt(row.index, key)"
        >
          {{ nestedSummary(row.index, key) }}
        </UButton>
        <UButton
          v-else
          size="xs"
          variant="ghost"
          color="neutral"
          icon="i-lucide-plus"
          :aria-label="t('impex.editor.add_cell', { row: row.index + 1, column: key })"
          :data-testid="`${testid}-${row.index + 1}-${key}-add`"
          @click="addCell(row.index, key)"
        />
      </template>
      <template #actions-cell="{ row }">
        <div class="flex gap-1">
          <UButton size="xs" variant="ghost" color="neutral" icon="i-lucide-arrow-up" :disabled="row.index === 0" :aria-label="t('impex.editor.move_row_up', { row: row.index + 1 })" :data-testid="`${testid}-${row.index + 1}-up`" @click="move(row.index, -1)" />
          <UButton size="xs" variant="ghost" color="neutral" icon="i-lucide-arrow-down" :disabled="row.index === node.items.length - 1" :aria-label="t('impex.editor.move_row_down', { row: row.index + 1 })" :data-testid="`${testid}-${row.index + 1}-down`" @click="move(row.index, 1)" />
          <UButton size="xs" variant="ghost" color="error" icon="i-lucide-trash-2" :aria-label="t('impex.editor.delete_row', { row: row.index + 1 })" :data-testid="`${testid}-${row.index + 1}-delete`" @click="removeRow(row.index)" />
        </div>
      </template>
    </UTable>

    <UButton size="xs" variant="outline" icon="i-lucide-plus" :data-testid="`${testid}-add`" @click="addRow">
      {{ t('impex.editor.add_row') }}
    </UButton>

    <section v-if="open && openCell" class="space-y-3 rounded-md border border-default p-3" :aria-label="t('impex.editor.nested_title', { row: open.row + 1, column: open.key })" :data-testid="`${testid}-nested`">
      <div class="flex items-center justify-between gap-2">
        <h3 class="text-sm font-medium">{{ t('impex.editor.nested_title', { row: open.row + 1, column: open.key }) }}</h3>
        <UButton size="xs" variant="ghost" icon="i-lucide-x" :data-testid="`${testid}-nested-close`" @click="closeNested">
          {{ t('impex.editor.close') }}
        </UButton>
      </div>
      <ImpexJsonNode :node="openCell" :path="`${path}${path === '' ? '' : ' '}row ${open.row + 1} ${open.key}`" />
    </section>
  </div>
</template>
