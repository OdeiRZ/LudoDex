<script setup lang="ts">
import { onUnmounted, ref, useId } from 'vue'
import { isCancel } from 'axios'
import { useI18n } from 'vue-i18n'
import { useGamesStore, type BggSearchResult } from '@/stores/games'
import { requestErrorMessage } from '@/lib/errors'

// Buscar un juego en BGG por su nombre, para no tener que ir allí a copiar el id. Está dentro del
// formulario del juego: por eso no es un <form> y Enter se atiende a mano.
defineProps<{ disabled?: boolean }>()
const emit = defineEmits<{ pick: [bggId: number] }>()

const games = useGamesStore()
const { t } = useI18n()
const id = useId()

const query = ref('')
const searching = ref(false)
const error = ref<string | null>(null)
const results = ref<BggSearchResult[] | null>(null)
let current: AbortController | undefined

async function onSearch() {
  if (query.value.trim().length < 2) return

  // Una segunda búsqueda sustituye a la primera, aunque la primera conteste después.
  current?.abort()
  const request = new AbortController()
  current = request
  searching.value = true
  error.value = null
  results.value = null

  try {
    const found = await games.searchBggGames(query.value.trim(), request.signal)
    if (current === request) results.value = found
  } catch (err) {
    if (current === request && !isCancel(err)) {
      error.value = requestErrorMessage(err, t('gameForm.bggSearchError'))
    }
  } finally {
    if (current === request) searching.value = false
  }
}

function onPick(result: BggSearchResult) {
  results.value = null
  query.value = ''
  emit('pick', result.bgg_id)
}

onUnmounted(() => current?.abort())
</script>

<template>
  <div class="bgg-search">
    <label :for="id">{{ $t('gameForm.bggSearchLabel') }}</label>
    <div class="bgg-search-row">
      <input
        :id="id"
        v-model="query"
        type="search"
        enterkeyhint="search"
        maxlength="100"
        :placeholder="$t('gameForm.bggSearchPlaceholder')"
        @keydown.enter.prevent="onSearch"
      />
      <button
        v-press
        type="button"
        class="btn"
        :disabled="searching || disabled || query.trim().length < 2"
        @click="onSearch"
      >
        {{ $t(searching ? 'gameForm.bggSearchSubmitting' : 'gameForm.bggSearchSubmit') }}
      </button>
    </div>

    <p v-if="error" role="alert" class="alert alert-error">{{ error }}</p>
    <p v-else-if="results?.length === 0" role="status" class="bgg-search-empty">
      {{ $t('gameForm.bggSearchEmpty') }}
    </p>
    <p v-if="results?.length" role="status" class="sr-only">
      {{ $t('gameForm.bggSearchCount', { count: results.length }, results.length) }}
    </p>
    <ul v-if="results?.length" class="bgg-results" :aria-label="$t('gameForm.bggSearchResults')">
      <li v-for="result in results" :key="result.bgg_id">
        <button type="button" class="bgg-result" :disabled="disabled" @click="onPick(result)">
          <span class="bgg-result-name">{{ result.name }}</span>
          <span v-if="result.year_published" class="bgg-result-year">{{
            result.year_published
          }}</span>
          <span v-if="result.is_expansion" class="badge">{{
            $t('gameForm.bggSearchExpansion')
          }}</span>
        </button>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.bgg-search {
  flex-basis: 100%;
  min-width: 0;
}

.bgg-search-row {
  display: flex;
  gap: var(--space-2);
}

.bgg-search-row input {
  flex: 1;
  min-width: 0;
}

.bgg-search .alert,
.bgg-search-empty,
.bgg-results {
  margin: var(--space-2) 0 0;
}

.bgg-search-empty {
  color: var(--color-text-muted);
  font-size: 0.9rem;
}

.bgg-results {
  max-height: 16rem;
  overflow-y: auto;
  padding: 0;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-sm);
  list-style: none;
}

.bgg-results li + li {
  border-top: 1px solid var(--color-border);
}

.bgg-result {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  width: 100%;
  min-height: 44px;
  padding: var(--space-2) var(--space-3);
  border: none;
  background: none;
  color: var(--color-text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.bgg-result:hover:not(:disabled) {
  background: var(--color-surface-hover);
}

.bgg-result-name {
  font-weight: 600;
  overflow-wrap: anywhere;
}

.bgg-result-year {
  color: var(--color-text-muted);
  font-variant-numeric: tabular-nums;
}

.bgg-result .badge {
  margin-left: auto;
  animation: none;
}
</style>
