import { isAxiosError, isCancel } from 'axios'
import { i18n } from '@/i18n'

/**
 * Por qué ha fallado una petición cuando no es culpa de lo escrito: sin conexión, demasiados
 * intentos o el servidor caído. `null` si no es ninguno de ellos. Sin esto, el inicio de sesión
 * decía "correo o contraseña incorrectos" también sin cobertura o con la API despertando.
 */
export function connectionErrorMessage(error: unknown): string | null {
  if (!isAxiosError(error) || isCancel(error)) return null
  const { t } = i18n.global
  if (!error.response) return t('common.networkError')
  if (error.response.status === 429) return t('common.tooManyRequests')
  if (error.response.status >= 500) return t('common.serverError')
  return null
}

/**
 * El mensaje para una petición fallida: el motivo que da la API cuando lo explica ("ese usuario
 * no existe en BGG", "ya hay una importación en marcha"...), el de la conexión o, si no hay nada
 * mejor, `fallback`.
 */
export function requestErrorMessage(error: unknown, fallback: string): string {
  if (isAxiosError(error) && [422, 429, 503].includes(error.response?.status ?? 0)) {
    const message: unknown = error.response?.data?.message
    // El 429 genérico de Laravel llega en inglés y no aclara nada.
    if (typeof message === 'string' && message !== '' && message !== 'Too Many Attempts.') {
      return message
    }
  }

  return connectionErrorMessage(error) ?? fallback
}
