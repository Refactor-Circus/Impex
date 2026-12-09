<script setup lang="ts">
import ImpexJsonScalar from './ImpexJsonScalar.vue'
import ImpexJsonTable from './ImpexJsonTable.vue'
import { blankLike, isScalar, isTable, moveItem } from './jsonDocument'
import type { JsonNode } from './jsonDocument'

/**
 * One JSON value in the form, and everything under it: an object's fields
 * by name (a nested object as a collapsible section), an array of objects as
 * a table, any other array as a list to add to, remove from and reorder.
 */
const props = defineProps<{
  node: JsonNode
  /** Where the value is, as the change summary names it (`customer.email`) */
  path: string
}>()

const { t } = useI18n()

/** The nested sections the user folded away, by path. */
const collapsed = reactive(new Set<string>())

function childPath(key: string): string {
  return props.path === '' ? key : `${props.path}.${key}`
}

/** An item's path: `tags item 2`. */
function itemPath(index: number): string {
  return `${props.path === '' ? '' : `${props.path} `}item ${index + 1}`
}

function toggle(path: string): void {
  if (collapsed.has(path)) {
    collapsed.delete(path)
  } else {
    collapsed.add(path)
  }
}

function addItem(): void {
  if (props.node.kind === 'array') {
    props.node.items.push(blankLike(props.node.items[0]))
  }
}

function removeItem(index: number): void {
  if (props.node.kind === 'array') {
    props.node.items.splice(index, 1)
  }
}

function move(index: number, by: number): void {
  if (props.node.kind === 'array') {
    moveItem(props.node.items, index, by)
  }
}

/** A test id from a path: spaces as dashes. */
function testid(path: string): string {
  return `impex-json-${path.replace(/\s+/g, '-')}`
}
</script>

<template>
  <ImpexJsonScalar v-if="isScalar(node)" :node="node" :label="path || t('impex.editor.value')" :testid="testid(path || 'value')" />

  <div v-else-if="node.kind === 'object'" class="space-y-3" :data-testid="testid(path || 'root')">
    <p v-if="node.entries.length === 0" class="text-sm text-muted">{{ t('impex.editor.empty_object') }}</p>
    <div v-for="entry in node.entries" :key="entry.key">
      <UFormField v-if="isScalar(entry.value)" :label="entry.key" :name="childPath(entry.key)">
        <ImpexJsonScalar :node="entry.value" :label="childPath(entry.key)" :testid="testid(childPath(entry.key))" />
      </UFormField>

      <section v-else class="rounded-md border border-default">
        <UButton
          variant="ghost"
          color="neutral"
          block
          class="justify-start font-medium"
          :icon="collapsed.has(childPath(entry.key)) ? 'i-lucide-chevron-right' : 'i-lucide-chevron-down'"
          :aria-expanded="!collapsed.has(childPath(entry.key))"
          :data-testid="`${testid(childPath(entry.key))}-toggle`"
          @click="toggle(childPath(entry.key))"
        >
          {{ entry.key }}
          <span class="text-xs font-normal text-muted">
            {{ entry.value.kind === 'array' ? t('impex.editor.items', { count: entry.value.items.length }) : t('impex.editor.fields', { count: entry.value.kind === 'object' ? entry.value.entries.length : 0 }) }}
          </span>
        </UButton>
        <div v-if="!collapsed.has(childPath(entry.key))" class="border-t border-default p-3">
          <ImpexJsonNode :node="entry.value" :path="childPath(entry.key)" />
        </div>
      </section>
    </div>
  </div>

  <ImpexJsonTable v-else-if="node.kind === 'array' && isTable(node)" :node="node" :path="path" />

  <div v-else-if="node.kind === 'array'" class="space-y-2" :data-testid="testid(path || 'root')">
    <p v-if="node.items.length === 0" class="text-sm text-muted">{{ t('impex.editor.empty_list') }}</p>
    <div v-for="(item, index) in node.items" :key="index" class="flex items-start gap-2">
      <span class="w-8 shrink-0 pt-1.5 text-right text-xs text-muted">{{ index + 1 }}</span>
      <div class="min-w-0 flex-1" :class="isScalar(item) ? '' : 'rounded-md border border-default p-3'">
        <ImpexJsonNode :node="item" :path="itemPath(index)" />
      </div>
      <UButton size="xs" variant="ghost" color="neutral" icon="i-lucide-arrow-up" :disabled="index === 0" :aria-label="t('impex.editor.move_item_up', { number: index + 1 })" :data-testid="`${testid(itemPath(index))}-up`" @click="move(index, -1)" />
      <UButton size="xs" variant="ghost" color="neutral" icon="i-lucide-arrow-down" :disabled="index === node.items.length - 1" :aria-label="t('impex.editor.move_item_down', { number: index + 1 })" :data-testid="`${testid(itemPath(index))}-down`" @click="move(index, 1)" />
      <UButton size="xs" variant="ghost" color="error" icon="i-lucide-trash-2" :aria-label="t('impex.editor.remove_item', { number: index + 1 })" :data-testid="`${testid(itemPath(index))}-remove`" @click="removeItem(index)" />
    </div>
    <UButton size="xs" variant="outline" icon="i-lucide-plus" :data-testid="`${testid(path || 'root')}-add`" @click="addItem">
      {{ t('impex.editor.add_item') }}
    </UButton>
  </div>
</template>
