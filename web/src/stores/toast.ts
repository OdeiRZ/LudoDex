import { defineStore } from 'pinia'
import { useFeedback } from '@/composables/useFeedback'

// Un error hay que leerlo entero para saber qué hacer; una confirmación se entiende de un vistazo.
const DISPLAY_MS = { success: 3000, error: 7000 }

export type ToastType = 'success' | 'error'

interface ToastState {
  message: string | null
  type: ToastType
  timeoutId: ReturnType<typeof setTimeout> | null
}

export const useToastStore = defineStore('toast', {
  state: (): ToastState => ({
    message: null,
    type: 'success',
    timeoutId: null,
  }),

  actions: {
    // A single current message, not a queue: every caller so far is a
    // one-off confirmation right after a mutation (save, delete...), never
    // several at once, so a queue would be complexity nothing needs yet.
    // Showing a new one while another is visible just replaces it and
    // restarts the timer. Defaults to 'success' since most call sites
    // already were a success confirmation before `type` existed - found
    // via an audit that a couple of failure-path callers (Dashboard's
    // remove/clear errors) were passing an error message through here
    // too, rendered with the exact same green/role="status" styling as
    // an actual success, with nothing distinguishing the two.
    show(message: string, type: ToastType = 'success') {
      if (this.timeoutId) {
        clearTimeout(this.timeoutId)
      }

      this.message = message
      this.type = type
      this.timeoutId = setTimeout(() => {
        this.message = null
        this.timeoutId = null
      }, DISPLAY_MS[type])

      // Acompaña al gesto visual que ya existe (el dado girando en
      // App.vue, ver `diceRolling`) con un sonido/vibración a juego -
      // ningún otro sitio de este store vibraba antes, es una adición
      // limpia, no una migración de algo previo.
      const feedback = useFeedback()
      if (type === 'error') {
        feedback.error()
      } else {
        feedback.success()
      }
    },
  },
})
