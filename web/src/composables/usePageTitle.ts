import { onBeforeUnmount, ref, watchEffect } from 'vue'

/** Lo que una vista pone en el título en lugar del de su ruta (el nombre de un amigo, por ejemplo). */
export const pageTitleOverride = ref<string | null>(null)

export function usePageTitle(title: () => string | null | undefined): void {
  watchEffect(() => {
    pageTitleOverride.value = title() || null
  })

  // Antes de desmontar, no después: la vista siguiente ya puede haber puesto el suyo.
  onBeforeUnmount(() => {
    pageTitleOverride.value = null
  })
}
