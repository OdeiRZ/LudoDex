import { onUnmounted, ref, watch } from 'vue'

const COUNT_MS = 400
const FLASH_MS = 700

/** Una cifra que, al cambiar, sube (o baja) poco a poco hasta la nueva y avisa con `flashing`. */
export function useCountUp(source: () => number | undefined) {
  const display = ref(0)
  const flashing = ref(false)
  let frame: number | undefined
  let flashTimer: ReturnType<typeof setTimeout> | undefined

  watch(
    source,
    (value, previous) => {
      if (value === undefined) return
      if (frame !== undefined) cancelAnimationFrame(frame)
      frame = undefined

      // La primera cifra no ha cambiado desde ninguna otra; con movimiento reducido, tampoco se anima.
      const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
      if (previous === undefined || reducedMotion) {
        display.value = value
        return
      }

      const start = performance.now()
      const tick = (now: number) => {
        const progress = Math.min(1, (now - start) / COUNT_MS)
        display.value = Math.round(previous + (value - previous) * progress)
        frame = progress < 1 ? requestAnimationFrame(tick) : undefined
      }
      frame = requestAnimationFrame(tick)

      // Se quita y se vuelve a poner en otro fotograma para que la animación empiece de nuevo.
      clearTimeout(flashTimer)
      flashing.value = false
      requestAnimationFrame(() => {
        flashing.value = true
        flashTimer = setTimeout(() => {
          flashing.value = false
        }, FLASH_MS)
      })
    },
    { immediate: true },
  )

  onUnmounted(() => {
    if (frame !== undefined) cancelAnimationFrame(frame)
    clearTimeout(flashTimer)
  })

  return { display, flashing }
}
