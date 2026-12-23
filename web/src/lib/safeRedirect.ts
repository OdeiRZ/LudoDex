/**
 * El destino guardado en `?redirect=` al mandar a alguien a iniciar sesión, solo si es una
 * ruta de la propia app. Viene de la URL (cualquiera puede escribirla), así que se descarta
 * todo lo que pueda salir de ella: `https://...`, `//otra-web`, `/\otra-web` (algunos
 * navegadores lo leen como `//`) o cualquier cosa que no empiece por `/`.
 */
export function safeRedirect(value: unknown): string | null {
  if (typeof value !== 'string' || !value.startsWith('/')) return null
  if (value.startsWith('//') || value.startsWith('/\\')) return null
  return value
}
