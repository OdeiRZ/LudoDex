<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { FALLBACK_ICON_URL } from '@/lib/assets'

// La portada a 56 px de una lista: la miniatura de BGG (unos KB), la grande si no la hay (llega a
// pesar 3 MB) y el dado de la app si no carga ninguna.
const props = defineProps<{ game: { thumbnail_url?: string | null; image_url: string | null } }>()

const sources = computed(() =>
  [props.game.thumbnail_url, props.game.image_url].filter((url): url is string => !!url),
)
const failed = ref(0)
watch(sources, () => {
  failed.value = 0
})
const src = computed(() => sources.value[failed.value])
</script>

<template>
  <img
    v-if="src"
    :src="src"
    alt=""
    class="game-thumb"
    loading="lazy"
    decoding="async"
    @error="failed++"
  />
  <img v-else :src="FALLBACK_ICON_URL" alt="" class="game-thumb game-thumb-fallback" />
</template>

<style scoped>
/* `display: block`: en línea, deja bajo la imagen el hueco de la línea base. */
.game-thumb {
  display: block;
  width: 56px;
  height: 56px;
  object-fit: cover;
  border-radius: var(--radius-sm);
  flex-shrink: 0;
}

.game-thumb-fallback {
  object-fit: contain;
  padding: var(--space-1);
  opacity: 0.4;
  background: var(--color-surface-hover);
}
</style>
