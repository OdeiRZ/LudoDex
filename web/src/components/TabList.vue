<script setup lang="ts" generic="T extends string">
import { nextTick, ref } from 'vue'

// Pestañas con el teclado que se espera de ellas: Tab entra en la activa y las flechas pasan de una
// a otra. El panel lo pone la vista: `role="tabpanel"`, `:id="panelId"` y
// `:aria-labelledby="`${panelId}-${activa}`"`.
const props = defineProps<{
  tabs: { value: T; label: string }[]
  panelId: string
  label: string
}>()
const active = defineModel<T>({ required: true })

const buttons = ref<HTMLButtonElement[]>([])

function onKeydown(event: KeyboardEvent) {
  const last = props.tabs.length - 1
  const index = props.tabs.findIndex((tab) => tab.value === active.value)
  const targets: Record<string, number> = {
    ArrowRight: index === last ? 0 : index + 1,
    ArrowLeft: index === 0 ? last : index - 1,
    Home: 0,
    End: last,
  }
  const target = targets[event.key]
  if (target === undefined) return

  event.preventDefault()
  active.value = props.tabs[target].value
  void nextTick(() => buttons.value[target]?.focus())
}
</script>

<template>
  <div class="tabs" role="tablist" :aria-label="label" @keydown="onKeydown">
    <button
      v-for="tab in tabs"
      :id="`${panelId}-${tab.value}`"
      :key="tab.value"
      ref="buttons"
      type="button"
      role="tab"
      :aria-selected="active === tab.value"
      :aria-controls="panelId"
      :tabindex="active === tab.value ? 0 : -1"
      :class="['tab', { active: active === tab.value }]"
      @click="active = tab.value"
    >
      {{ tab.label }}
    </button>
  </div>
</template>

<style scoped>
.tabs {
  display: flex;
  gap: var(--space-2);
  margin-bottom: var(--space-4);
  border-bottom: 1px solid var(--color-border-strong);
}

.tab {
  padding: var(--space-2) var(--space-3);
  border: none;
  background: none;
  color: var(--color-text-muted);
  border-bottom: 2px solid transparent;
  margin-bottom: -1px;
}

.tab.active {
  color: var(--color-heading);
  border-bottom-color: var(--color-primary);
  font-weight: 500;
}
</style>
