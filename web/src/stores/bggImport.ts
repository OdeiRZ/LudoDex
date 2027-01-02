import { isAxiosError } from 'axios'
import { defineStore } from 'pinia'
import { i18n } from '@/i18n'
import { requestErrorMessage } from '@/lib/errors'
import { useGamesStore, type BggImportStatus } from '@/stores/games'
import { storage } from '@/lib/storage'

const POLL_INTERVAL_MS = 3000

// BGG puede tardar minutos en preparar una colección grande y nada de esto sobrevive a una
// recarga (o a que el móvil suspenda la pestaña): con solo el id guardado, resume() retoma el
// sondeo en vez de dejar un formulario en blanco y una importación olvidada en el servidor.
const PENDING_IMPORT_KEY = 'ludodex_pending_bgg_import'

interface BggImportState {
  phase: 'idle' | 'pending' | 'completed' | 'failed'
  importedCount: number | null
  removedCount: number | null
  errorMessage: string | null
}

let pollTimer: ReturnType<typeof setTimeout> | undefined

// Sube al empezar otra importación o al cerrar la sesión: lo que siga en camino de la anterior
// ya no puede tocar el estado ni volver a armar el temporizador.
let run = 0

/**
 * La importación de la colección por usuario de BGG. Vive aquí y no en ImportBggView porque en el
 * servidor solo avanza con cada sondeo: al salir de aquella pantalla se quedaba parada hasta
 * volver a entrar.
 */
export const useBggImportStore = defineStore('bggImport', {
  state: (): BggImportState => ({
    phase: 'idle',
    importedCount: null,
    removedCount: null,
    errorMessage: null,
  }),

  actions: {
    async start(username: string, removeMissing = false) {
      this.cancel()
      this.phase = 'pending'
      this.errorMessage = null
      await this.attemptStart(username, removeMissing, run)
    },

    /** Retoma la que quedó a medias en una visita anterior, si la hay. */
    resume() {
      if (this.phase === 'pending') return

      const pendingId = storage.getItem(PENDING_IMPORT_KEY)
      if (!pendingId) return

      this.cancel()
      this.phase = 'pending'
      void this.poll(pendingId, run)
    },

    /** Al volver a la pantalla, una importación ya terminada deja paso al formulario. */
    dismissFinished() {
      if (this.phase !== 'pending') this.$reset()
    },

    /** Deja de sondear. El id guardado no se toca: lo borra quien cierra la sesión. */
    cancel() {
      run++
      clearTimeout(pollTimer)
    },

    schedule(fn: () => void, current: number) {
      if (current === run) pollTimer = setTimeout(fn, POLL_INTERVAL_MS)
    },

    async attemptStart(username: string, removeMissing: boolean, current: number) {
      try {
        this.handleResult(await useGamesStore().startBggImport(username, removeMissing), current)
      } catch (err) {
        if (current !== run) return

        if (isAxiosError(err) && err.response) {
          this.phase = 'failed'
          this.errorMessage = requestErrorMessage(err, i18n.global.t('importBgg.genericStartError'))
          return
        }

        // Una conexión caída no es "no se ha podido iniciar": puede que sí llegara, y el
        // servidor reutiliza la importación pendiente de ese usuario, así que se reintenta.
        this.schedule(() => void this.attemptStart(username, removeMissing, current), current)
      }
    },

    async poll(id: string, current: number) {
      try {
        this.handleResult(await useGamesStore().pollBggImport(id), current)
      } catch (err) {
        if (current !== run) return

        // Solo 403/404 son definitivos: este id no es nuestro o la fila ya no existe. Un 429,
        // un 502/503/504 (la API despertando) o una conexión caída son pasajeros, y la
        // importación puede seguir su curso en el servidor.
        const status = isAxiosError(err) ? err.response?.status : undefined

        if (status === 403 || status === 404) {
          storage.removeItem(PENDING_IMPORT_KEY)
          this.phase = 'failed'
          this.errorMessage = i18n.global.t('importBgg.genericFailedError')
          return
        }

        this.schedule(() => void this.poll(id, current), current)
      }
    },

    handleResult(result: BggImportStatus, current: number) {
      if (current !== run) return

      if (result.status === 'pending') {
        storage.setItem(PENDING_IMPORT_KEY, result.id)
        this.schedule(() => void this.poll(result.id, current), current)
        return
      }

      storage.removeItem(PENDING_IMPORT_KEY)
      this.importedCount = result.imported_count
      this.removedCount = result.removed_count ?? null
      this.errorMessage = result.error_message
      this.phase = result.status

      if (result.status === 'completed') void useGamesStore().fetchAll({ changed: true })
    },
  },
})
