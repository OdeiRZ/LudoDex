// localStorage puede no estar: con las cookies bloqueadas, solo nombrarlo lanza un SecurityError, y
// como el idioma se lee al arrancar, la app entera se quedaba en blanco (también las páginas que
// no necesitan sesión). Sin él se recuerda en memoria, hasta cerrar la pestaña.
const memory = new Map<string, string>()

export const storage = {
  getItem(key: string): string | null {
    try {
      return memory.get(key) ?? localStorage.getItem(key)
    } catch {
      return memory.get(key) ?? null
    }
  },
  setItem(key: string, value: string): void {
    try {
      localStorage.setItem(key, value)
      memory.delete(key)
    } catch {
      // También al llenarse la cuota: perder una preferencia no puede romper lo que la guarda.
      memory.set(key, value)
    }
  },
  removeItem(key: string): void {
    memory.delete(key)
    try {
      localStorage.removeItem(key)
    } catch {
      // Ya no está en memoria, que era el único sitio.
    }
  },
}
