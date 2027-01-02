import axios from 'axios'
import { getLocale, i18n } from '@/i18n'
import { requestFailedWithoutResponse, requestStarted, responseArrived } from '@/lib/apiWaking'
import router from '@/router'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { storage } from '@/lib/storage'

// Token lives in localStorage (not an httpOnly cookie): the SPA and the API
// are on different domains with free-tier hosting, so cookie-based Sanctum
// auth would fight with browsers' third-party cookie restrictions. Bearer
// tokens sidestep that at the cost of being readable by any script on the
// page (XSS risk) - an accepted tradeoff for a portfolio project with no
// sensitive data, revisited if that ever changes.
const TOKEN_STORAGE_KEY = 'ludodex_token'

export function getStoredToken(): string | null {
  return storage.getItem(TOKEN_STORAGE_KEY)
}

export function storeToken(token: string): void {
  storage.setItem(TOKEN_STORAGE_KEY, token)
}

let sessionRequests = new AbortController()

/** Además de olvidar el token, cancela lo que siga en camino: la respuesta llegaba después de
 * vaciar los stores y los volvía a llenar con los datos de la cuenta que acababa de salir. */
export function clearStoredToken(): void {
  storage.removeItem(TOKEN_STORAGE_KEY)
  sessionRequests.abort()
  sessionRequests = new AbortController()
}

// Axios no tiene tiempo máximo por defecto: una conexión que se queda muerta
// sin dar error (p. ej. tras un rato inactiva en el móvil) dejaba un guardado
// en "Guardando..." para siempre. 45 s cubren el arranque en frío de Render;
// las importaciones largas (CSV, partidas de BGG) pasan su propio tiempo.
export const REQUEST_TIMEOUT_MS = 45_000

/** Para las peticiones que el servidor puede tardar minutos en atender. */
export const LONG_REQUEST_TIMEOUT_MS = 330_000

export const apiClient = axios.create({
  baseURL: import.meta.env.VITE_API_URL ?? 'http://localhost:8000/api',
  timeout: REQUEST_TIMEOUT_MS,
})

apiClient.interceptors.request.use((config) => {
  config.signal ??= sessionRequests.signal

  const token = getStoredToken()

  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }

  // Lets the API return validation messages in whichever language the user
  // picked (see App\Http\Middleware\SetLocaleFromHeader), instead of always
  // Spanish regardless of the frontend's own language toggle.
  config.headers['Accept-Language'] = getLocale()

  requestStarted()
  return config
})

// Cualquier respuesta (también un 4xx/5xx) dice que la API ya está despierta
// (lib/apiWaking.ts). Va antes que el interceptor del 401 de abajo.
apiClient.interceptors.response.use(
  (response) => {
    responseArrived()
    return response
  },
  (error) => {
    if (axios.isAxiosError(error)) {
      // Sin respuesta (offline, DNS) no es una API dormida: el temporizador de 5 s
      // seguía armado y el aviso se quedaba fijo, diciendo que esperes un minuto.
      if (error.response) responseArrived()
      else requestFailedWithoutResponse()
    }
    return Promise.reject(error)
  },
)

// A 401 on an authenticated request means the token Sanctum issued has
// expired or been revoked server-side - without this, the stored token
// stayed in place and every subsequent request kept 401ing silently, with
// no indication the user needed to log in again. Only reacts when a token
// was actually attached (guards login/register's own failures, which are
// 422s anyway, from ever going through this path).
apiClient.interceptors.response.use(
  (response) => response,
  (error) => {
    const token = getStoredToken()
    // Solo si el rechazado es el token de ahora: el aviso de salida de la sesión anterior (o una
    // respuesta suya que llega tarde) no puede cerrar la que se acaba de abrir.
    if (
      axios.isAxiosError(error) &&
      error.response?.status === 401 &&
      token !== null &&
      error.config?.headers?.Authorization === `Bearer ${token}`
    ) {
      useAuthStore().clearSession()
      useToastStore().show(i18n.global.t('auth.sessionExpired'), 'error')
      router.push({ name: 'login' })
    }

    return Promise.reject(error)
  },
)
