import { defineStore } from 'pinia'
import type { GameSortCriterion, SortOrder } from '@/lib/gameSort'

/** Por tipo o por estado, en un solo desplegable: la barra de la colección no da para otro. */
export type CollectionFilter = 'all' | 'base' | 'expansion' | 'owned' | 'wishlist' | 'unplayed'
export type DurationBucket = 'any' | '30' | '60' | '90' | '120'
export type ModeFilter = 'any' | 'cooperative' | 'competitive'
export type WeightFilter = 'any' | 'light' | 'medium' | 'heavy'

// Dos en vez de vacío: casi todos los grupos que miran el selector son más de una persona.
export const DEFAULT_PLAYERS = 2

interface ListFiltersState {
  dashboard: {
    search: string
    typeFilter: CollectionFilter
    sortCriterion: GameSortCriterion
    sortOrder: SortOrder
  }
  picker: {
    search: string
    players: number | null
    durationBucket: DurationBucket
    modeFilter: ModeFilter
    weightFilter: WeightFilter
    onlyCampaign: boolean
    categoryFilter: string
    selectedFriendIds: number[]
    filtersCollapsed: boolean
    sortCriterion: GameSortCriterion
    sortOrder: SortOrder
  }
}

/** Lo buscado, filtrado y ordenado en la colección y en el selector. Vive aquí, y no en cada vista,
 * para que editar un juego o abrir otra sección no lo borre; se olvida al cerrar la sesión. */
export const useListFiltersStore = defineStore('listFilters', {
  state: (): ListFiltersState => ({
    dashboard: {
      search: '',
      typeFilter: 'all',
      sortCriterion: 'name',
      sortOrder: 'asc',
    },
    picker: {
      search: '',
      players: DEFAULT_PLAYERS,
      durationBucket: 'any',
      modeFilter: 'any',
      weightFilter: 'any',
      onlyCampaign: false,
      categoryFilter: '',
      selectedFriendIds: [],
      filtersCollapsed: false,
      sortCriterion: 'name',
      sortOrder: 'asc',
    },
  }),
})
