import { computed, watch, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { GameSortCriterion, SortOrder } from '@/lib/gameSort'

// La clave del texto que dice qué hará el botón: el orden contrario al que se ve.
const ACTION_KEYS: Record<GameSortCriterion, { asc: string; desc: string }> = {
  name: { asc: 'dashboard.sortDesc', desc: 'dashboard.sortAsc' },
  rank: { asc: 'dashboard.sortRankDesc', desc: 'dashboard.sortRankAsc' },
  year: { asc: 'dashboard.sortYearDesc', desc: 'dashboard.sortYearAsc' },
  plays: { asc: 'dashboard.sortPlaysDesc', desc: 'dashboard.sortPlaysAsc' },
  lastPlayed: { asc: 'dashboard.sortLastPlayedDesc', desc: 'dashboard.sortLastPlayedAsc' },
}

/** Textos y cambio de sentido del botón de orden, comunes a la colección y al selector. */
export function useGameSort(criterion: Ref<GameSortCriterion>, order: Ref<SortOrder>) {
  const { t } = useI18n()

  // Cada criterio empieza por su orden útil: de la A a la Z, pero los más jugados primero.
  watch(criterion, (value) => {
    order.value = value === 'plays' ? 'desc' : 'asc'
  })

  const sortToggleLabel = computed(() => {
    const ascending = order.value === 'asc'
    if (criterion.value === 'name') return ascending ? 'A → Z' : 'Z → A'
    if (criterion.value === 'rank') return ascending ? '1 → N' : 'N → 1'
    return ascending ? '▲' : '▼'
  })

  const sortToggleActionLabel = computed(() => t(ACTION_KEYS[criterion.value][order.value]))

  function toggleSort() {
    order.value = order.value === 'asc' ? 'desc' : 'asc'
  }

  return { sortToggleLabel, sortToggleActionLabel, toggleSort }
}
