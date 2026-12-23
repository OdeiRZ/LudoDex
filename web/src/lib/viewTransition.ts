import { nextTick } from 'vue'
import { START_LOCATION, type Router } from 'vue-router'

// Transición entre pantallas con la API View Transitions del navegador: hace una
// foto de la pantalla que sale, Vue cambia la vista y el navegador funde la foto
// con la nueva (estilos en assets/main.css, `::view-transition-*`). Sustituye al
// <Transition mode="out-in"> del RouterView, que esperaba a que la vista vieja se
// desvaneciera antes de montar la nueva (un instante en blanco en cada cambio).
// Aquí la vista vieja se desmonta en el acto y lo que se anima es una captura, así
// que nunca hay dos vistas montadas a la vez.
//
// Sin la API (Firefox antiguo, Safari < 18), con movimiento reducido, en la primera
// carga o si solo cambia la query, la navegación es normal.

interface ViewTransitionLike {
  ready?: Promise<unknown>
  finished?: Promise<unknown>
  updateCallbackDone?: Promise<unknown>
}

type StartViewTransition = (update: () => Promise<void>) => ViewTransitionLike | undefined | void

interface Env {
  startViewTransition?: StartViewTransition
  prefersReducedMotion: () => boolean
  /** Pestaña en segundo plano: el navegador aborta la transición (InvalidStateError). */
  isHidden?: () => boolean
}

function browserEnv(): Env {
  const doc = typeof document === 'undefined' ? undefined : document
  return {
    startViewTransition: doc?.startViewTransition?.bind(doc) as StartViewTransition | undefined,
    prefersReducedMotion: () =>
      typeof window !== 'undefined' &&
      typeof window.matchMedia === 'function' &&
      window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    isHidden: () => typeof document !== 'undefined' && document.hidden,
  }
}

export function installViewTransitions(router: Router, env: Env = browserEnv()): void {
  const start = env.startViewTransition
  if (!start) return

  // Lo que deja terminar la transición en curso: se llama cuando Vue ya pintó la
  // vista nueva (o si la navegación no se completa).
  let finish: (() => void) | null = null

  router.beforeResolve((to, from) => {
    if (
      from === START_LOCATION ||
      to.path === from.path ||
      env.prefersReducedMotion() ||
      env.isHidden?.()
    ) {
      return
    }
    return new Promise<void>((resolve) => {
      const transition = start(
        () =>
          new Promise<void>((done) => {
            finish = done
            resolve()
          }),
      )
      // Si la pestaña pasa a segundo plano a mitad (o el navegador la salta) estas promesas
      // se rechazan con InvalidStateError y, sin atender, Sentry lo veía como error: la
      // navegación sigue igual, solo se pierde el fundido.
      if (transition) {
        for (const promise of [
          transition.ready,
          transition.finished,
          transition.updateCallbackDone,
        ]) {
          promise?.catch(() => {})
        }
      }
    })
  })

  // `afterEach` se llama también si la navegación falla o se cancela: la
  // transición nunca se queda esperando (el navegador congela la pantalla mientras).
  router.afterEach(async () => {
    if (!finish) return
    const done = finish
    finish = null
    await nextTick()
    done()
  })
}
