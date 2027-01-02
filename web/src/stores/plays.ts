import { defineStore } from 'pinia'
import { apiClient, LONG_REQUEST_TIMEOUT_MS } from '@/lib/api'
import { useGamesStore } from './games'

export interface Play {
  id: string
  played_at: string
  quantity: number
  duration_minutes: number | null
  /** Apuntada a mano en LudoDex: solo estas se pueden cambiar o borrar. */
  is_manual?: boolean
  game: {
    id: string
    bgg_id: number | null
    name: string
    image_url: string | null
    /** La portada pequeña; `null` hasta que se vuelva a importar el juego desde BGG. */
    thumbnail_url?: string | null
    // Ausentes en la lista (el modal de detalle los pide al abrirse); ver stores/games.ts.
    description?: string | null
    description_es?: string | null
    base_game_name: string | null
  }
}

/** Lo que se escribe al apuntar una partida a mano. */
export interface PlayPayload {
  /** "YYYY-MM-DD" */
  played_at: string
  quantity: number
  duration_minutes: number | null
}

export interface PlaysImportResult {
  imported_count: number
  /** Solo en una importación completa: las que ya no estaban en BGG. */
  removed_count?: number
  /** `false` si BGG no ha devuelto el historial entero (páginas vacías o cortadas). */
  complete?: boolean
}

export interface PlaysStats {
  total_plays: number
  distinct_games: number
  total_minutes: number
  duration_known_plays: number
  /** Last 12 calendar months, oldest first, zero-filled - always 12 entries. */
  monthly_activity: { month: string; count: number }[]
  /** Ranked by summed quantity, capped server-side at 3 entries. */
  top_played: {
    game: { id: string; name: string; image_url: string | null }
    count: number
    /**
     * The same total split back out by the specific game (base or one of
     * its expansions) each play was actually logged against - null when
     * there's only one contributing game, so a plain entry with no
     * expansions in the mix doesn't carry a redundant single-row array.
     */
    breakdown:
      { game: { id: string; name: string; image_url: string | null }; count: number }[] | null
  }[]
}

interface PlaysState {
  entries: Play[]
  loaded: boolean
  loading: boolean
  loadError: boolean
  /** La página que ha fallado: si no es la primera, la lista que ya se ve sigue valiendo. */
  failedPage: number | null
  currentPage: number
  lastPage: number
  search: string
  /** Se escribió una búsqueda mientras otra petición seguía en curso: al terminar
   * esa, hay que pedir la nueva (antes se descartaba y la lista quedaba con los
   * resultados del término anterior bajo un cuadro que decía otro). */
  searchDirty: boolean
  stats: PlaysStats | null
}

export const usePlaysStore = defineStore('plays', {
  state: (): PlaysState => ({
    entries: [],
    loaded: false,
    loading: false,
    loadError: false,
    failedPage: null,
    currentPage: 1,
    lastPage: 1,
    search: '',
    searchDirty: false,
    stats: null,
  }),

  actions: {
    /** Page 1 replaces the list (a fresh load, a refresh after importing,
     * or a new search term); later pages append, driving a "load more"
     * button rather than traditional pagination controls. Always sends
     * the currently active search term (empty string is fine - the
     * backend treats a blank ?search= the same as omitting it), so
     * "load more" keeps filtering by whatever the user last searched for
     * without needing to pass it in again itself. */
    // Guards against a fetch already in flight, not just the "load more"
    // button's own disabled-while-loading state - a fast enough
    // double-click can still fire two clicks before Vue re-renders that
    // disabled attribute, which without this guard fired two real
    // fetchPage(n) calls for the same page, both appending their own
    // copy of it to `entries` (found via a caching audit, not reported
    // directly).
    async fetchPage(page = 1) {
      if (this.loading) return
      this.loading = true
      this.loadError = false
      this.failedPage = null

      try {
        const { data } = await apiClient.get('/plays', { params: { page, search: this.search } })
        this.entries = page === 1 ? data.data : [...this.entries, ...data.data]
        this.currentPage = data.meta.current_page
        this.lastPage = data.meta.last_page
        this.loaded = true
      } catch {
        // Swallowed, not rethrown - see the identical comment in
        // games.ts's fetchAll() for why (fire-and-forget call sites with
        // no try/catch of their own, e.g. PlaysView's onMounted).
        // `loaded` stays false so PlaysView can distinguish "still
        // loading" from "failed" via `loadError`; re-callable to retry.
        this.loadError = true
        this.failedPage = page
      } finally {
        this.loading = false
      }

      if (this.searchDirty) {
        this.searchDirty = false
        await this.fetchPage(1)
      }
    },

    /** Sets the active search term and reloads from page 1 - a new term
     * needs a fresh fetch (not a client-side filter over what's already
     * loaded), since a match could easily be sitting on a page that
     * was never requested. */
    async setSearch(term: string) {
      this.search = term

      if (this.loading) {
        this.searchDirty = true
        return
      }

      await this.fetchPage(1)
    },

    /** Synchronous on the backend (unlike the collection import, /plays has
     * no BGG-side async export step to poll) - resolves with the final
     * result directly, same as importBggCsv(). `full` skips the backend's
     * own incremental window (only ever pulling plays newer than the
     * latest one already stored) and re-fetches the whole history instead
     * - the only way to reach a play backfilled on BGG with an old date,
     * which an ordinary reimport can never see no matter how many times
     * it reruns. */
    async importPlays(username: string, full = false): Promise<PlaysImportResult> {
      const { data } = await apiClient.post(
        '/bgg-plays-imports',
        { bgg_username: username, full },
        // El servidor se da hasta 300 s (BggPlaysImportService, set_time_limit).
        { timeout: LONG_REQUEST_TIMEOUT_MS },
      )
      void useGamesStore().refreshInBackground()
      return data.data
    },

    async createPlay(gameId: string, payload: PlayPayload) {
      await apiClient.post('/plays', { game_id: gameId, ...payload })
      await this.playsChanged()
    },

    async updatePlay(playId: string, payload: PlayPayload) {
      await apiClient.put(`/plays/${playId}`, payload)
      await this.playsChanged()
    },

    async deletePlay(playId: string) {
      await apiClient.delete(`/plays/${playId}`)
      await this.playsChanged()
    },

    /** Lista, totales y contador de cada juego salen del servidor: una fecha cambiada mueve la
     * partida de mes y una borrada corre las páginas, así que se vuelven a pedir los tres. */
    async playsChanged() {
      void useGamesStore().refreshInBackground()

      await Promise.all([this.stats ? this.fetchStats() : null, this.loaded ? this.reload() : null])
    },

    /** La primera página otra vez, aunque haya otra petición en curso. */
    async reload() {
      if (this.loading) {
        this.searchDirty = true
        return
      }

      await this.fetchPage(1)
    },

    /** Aggregated over the user's entire history server-side, never
     * derived from entries - that only ever holds whatever pages have
     * been paged through so far, which would make a "most played game"
     * or total wrong the moment there's more than one page. */
    async fetchStats() {
      try {
        const { data } = await apiClient.get('/plays/stats')
        this.stats = data.data
      } catch {
        // Swallowed: called fire-and-forget from PlaysView's onMounted,
        // with no try/catch of its own - a rejection here would
        // otherwise be an unhandled promise rejection. `stats` staying
        // null is already a state the template tolerates (it's null
        // until the first successful fetch too).
      }
    },
  },
})
