<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue'
import { searchText } from '@/lib/searchText'

const props = withDefaults(
  defineProps<{
    modelValue: string[]
    suggestions: string[]
    label: string
    listId: string
    // Display-only: the stored value (in modelValue and every suggestion
    // in the list below) always stays whatever was passed in - only the
    // tag pill and suggestion button text run through this. Defaults to
    // the identity function for tag sets with nothing to translate (e.g.
    // free-form, non-BGG values).
    translate?: (value: string) => string
    // Runs on a value right before it's stored (typed free text or a
    // picked suggestion alike), so e.g. a hand-typed translation of a
    // known term can converge on the same stored value an import would
    // use instead of creating a second, disconnected tag. Defaults to the
    // identity function.
    normalize?: (value: string) => string
  }>(),
  { translate: (value: string) => value, normalize: (value: string) => value },
)

const emit = defineEmits<{
  'update:modelValue': [value: string[]]
}>()

const draft = ref('')
const isOpen = ref(false)
// La sugerencia marcada con las flechas; -1, ninguna (Intro añade entonces lo escrito).
const activeIndex = ref(-1)
const listRef = useTemplateRef('list')

// Shows every not-yet-picked suggestion on focus (not only once the user
// starts typing, unlike a plain <datalist>) while still narrowing as they
// type, and free text that matches nothing here still becomes a new tag on
// Enter/blur - see addTag. Matches against the translated label too, not
// just the raw stored value, so typing "cartas" finds "Card Game" via its
// Spanish translation "Juego de cartas".
const filteredSuggestions = computed(() => {
  const query = searchText(draft.value)

  return props.suggestions.filter(
    (suggestion) =>
      !props.modelValue.includes(suggestion) &&
      (query === '' ||
        searchText(suggestion).includes(query) ||
        searchText(props.translate(suggestion)).includes(query)),
  )
})

watch([draft, isOpen], () => {
  activeIndex.value = -1
})

function moveActive(step: 1 | -1) {
  const count = filteredSuggestions.value.length
  if (!isOpen.value || count === 0) {
    isOpen.value = true
    return
  }
  // -1 (el propio campo) es una parada más del recorrido.
  activeIndex.value = ((activeIndex.value + 1 + step + count + 1) % (count + 1)) - 1
  void nextTick(() => {
    listRef.value?.children[activeIndex.value]?.scrollIntoView?.({ block: 'nearest' })
  })
}

function addTag(value: string = draft.value) {
  const normalized = props.normalize(value.trim())

  if (normalized && !props.modelValue.includes(normalized)) {
    emit('update:modelValue', [...props.modelValue, normalized])
  }

  draft.value = ''
}

function selectSuggestion(suggestion: string) {
  addTag(suggestion)
  isOpen.value = false
}

function removeTag(tag: string) {
  emit(
    'update:modelValue',
    props.modelValue.filter((existing) => existing !== tag),
  )
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Enter' || event.key === ',') {
    event.preventDefault()
    addTag(event.key === 'Enter' ? filteredSuggestions.value[activeIndex.value] : undefined)
    isOpen.value = false
  } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    event.preventDefault()
    moveActive(event.key === 'ArrowDown' ? 1 : -1)
  } else if (event.key === 'Escape') {
    isOpen.value = false
  }
}

function onBlur() {
  addTag()
  isOpen.value = false
}
</script>

<template>
  <div class="tag-input">
    <label :for="listId">{{ label }}</label>

    <TransitionGroup v-if="modelValue.length" tag="ul" name="tag" class="tags">
      <!-- prettier-ignore -->
      <li v-for="tag in modelValue" :key="tag" class="badge"
        >{{ translate(tag) }}
        <button
          type="button"
          :aria-label="$t('tagInput.remove', { tag: translate(tag) })"
          @click="removeTag(tag)"
          >×</button
        ></li
      >
    </TransitionGroup>

    <div class="combobox">
      <input
        :id="listId"
        v-model="draft"
        type="text"
        role="combobox"
        aria-autocomplete="list"
        :aria-expanded="isOpen && filteredSuggestions.length > 0"
        :aria-controls="`${listId}-suggestions`"
        :aria-activedescendant="
          activeIndex >= 0 ? `${listId}-suggestion-${activeIndex}` : undefined
        "
        autocomplete="off"
        :placeholder="$t('tagInput.placeholder')"
        @keydown="onKeydown"
        @focus="isOpen = true"
        @input="isOpen = true"
        @click="isOpen = true"
        @blur="onBlur"
      />

      <ul
        v-if="isOpen && filteredSuggestions.length"
        :id="`${listId}-suggestions`"
        ref="list"
        class="suggestions"
        role="listbox"
        :aria-label="$t('tagInput.suggestions')"
      >
        <!-- mousedown.prevent deja el foco en el campo: si se fuera, @blur cerraría la lista antes
             de elegir. Con el teclado se recorren con las flechas, sin salir del campo. -->
        <li
          v-for="(suggestion, index) in filteredSuggestions"
          :id="`${listId}-suggestion-${index}`"
          :key="suggestion"
          role="option"
          :aria-selected="index === activeIndex"
          :class="['suggestion', { active: index === activeIndex }]"
          @mousedown.prevent="selectSuggestion(suggestion)"
        >
          {{ translate(suggestion) }}
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.tags {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  list-style: none;
  padding: 0;
  margin: var(--space-1) 0 var(--space-2);
}

/* .badge's own global pop-in (main.css) already covers a tag arriving -
   this only adds the leave half, which nothing handled before (removing
   a tag just cut it instantly). No `position: absolute` FLIP trick here
   (the usual TransitionGroup leave pattern) - .tags wraps with flex-wrap,
   and pulling a leaving tag out of flow there snaps it to the row's own
   start instead of holding its place, worse than just letting the row
   reflow immediately under the fading tag. */
.tag-leave-active {
  transition:
    opacity 0.18s ease,
    transform 0.18s ease;
}

.tag-leave-to {
  opacity: 0;
  transform: scale(0.85);
}

.tag-move {
  transition: transform 0.2s ease;
}

@media (prefers-reduced-motion: reduce) {
  .tag-leave-active,
  .tag-move {
    transition: none;
  }
}

.tags li {
  gap: var(--space-1);
}

.tags button {
  border: none;
  background: none;
  cursor: pointer;
  font-size: 1rem;
  line-height: 1;
  padding: 0;
  color: inherit;
}

.combobox {
  position: relative;
}

.suggestions {
  position: absolute;
  z-index: 10;
  top: calc(100% + var(--space-1));
  left: 0;
  right: 0;
  max-height: 220px;
  overflow-y: auto;
  margin: 0;
  padding: var(--space-1);
  list-style: none;
  background: var(--color-surface);
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-sm);
  box-shadow: var(--shadow-card);
}

.suggestion {
  padding: var(--space-2) var(--space-3);
  border-radius: var(--radius-sm);
  color: var(--color-text);
  cursor: pointer;
}

.suggestion:hover,
.suggestion.active {
  background: var(--color-surface-hover);
}

.suggestion.active {
  outline: 2px solid var(--color-primary-hover);
  outline-offset: -2px;
}
</style>
