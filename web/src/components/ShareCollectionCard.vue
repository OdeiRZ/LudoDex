<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { getLocale } from '@/i18n'
import { useToastStore } from '@/stores/toast'
import {
  DEFAULT_EXPIRY_DAYS,
  EXPIRY_OPTIONS,
  publicUrl,
  useShareLinkStore,
} from '@/stores/shareLink'

const { t } = useI18n()
const store = useShareLinkStore()
const toast = useToastStore()

// La caducidad que se aplicará al crear o regenerar; 7 días por defecto.
const expiryDays = ref<number | null>(DEFAULT_EXPIRY_DAYS)
const busy = ref(false)
const confirmingStop = ref(false)

// Con el token (recién creado) se ve el enlace; tras recargar, el servidor solo guarda su hash.
const url = computed(() => (store.link?.token ? publicUrl(store.link.token) : ''))

function formatDate(iso: string): string {
  return new Date(iso).toLocaleDateString(getLocale(), {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  })
}

function optionLabel(days: number | null): string {
  return days === null ? t('share.expiryNever') : t('share.expiryDays', { days }, days)
}

async function run(action: () => Promise<void>, successMessage?: string) {
  busy.value = true
  try {
    await action()
    if (successMessage) toast.show(successMessage)
  } catch {
    toast.show(t('share.error'), 'error')
  } finally {
    busy.value = false
  }
}

const onCreate = () => run(() => store.create(expiryDays.value), t('share.created'))

async function onCopy() {
  try {
    await navigator.clipboard.writeText(url.value)
    toast.show(t('share.copied'))
  } catch {
    // Sin permiso de portapapeles: el campo es de solo lectura y se puede seleccionar.
    toast.show(t('share.copyFailed'), 'error')
  }
}

// El menú de compartir del móvil (WhatsApp, Telegram...). Donde no lo hay, queda "Copiar".
const canSend = typeof navigator !== 'undefined' && typeof navigator.share === 'function'

async function onSend() {
  try {
    await navigator.share({ title: t('share.title'), url: url.value })
  } catch (err) {
    // Cerrar el menú sin elegir nada también rechaza la promesa: no es un fallo.
    if (!(err instanceof DOMException && err.name === 'AbortError')) {
      toast.show(t('share.copyFailed'), 'error')
    }
  }
}

let confirmingStopTimeout: ReturnType<typeof setTimeout> | undefined
onUnmounted(() => clearTimeout(confirmingStopTimeout))

function onStop() {
  clearTimeout(confirmingStopTimeout)
  if (!confirmingStop.value) {
    confirmingStop.value = true
    confirmingStopTimeout = setTimeout(() => {
      confirmingStop.value = false
    }, 4000)
    return
  }
  confirmingStop.value = false
  run(() => store.remove(), t('share.stopped'))
}

onMounted(() => {
  if (!store.loaded) store.fetch()
})
</script>

<template>
  <section class="card share" data-testid="share-card">
    <h2>{{ $t('share.title') }}</h2>
    <p class="hint">{{ $t('share.hint') }}</p>

    <template v-if="store.error">
      <p class="error" role="alert">{{ $t('share.loadError') }}</p>
      <button type="button" class="btn" @click="store.fetch()">{{ $t('common.retry') }}</button>
    </template>

    <template v-else-if="store.loaded">
      <!-- Sin enlace: elegir la caducidad y crearlo. -->
      <div v-if="!store.link" class="renew">
        <label class="expiry">
          <span>{{ $t('share.expiryLabel') }}</span>
          <select v-model="expiryDays" :disabled="busy">
            <option v-for="days in EXPIRY_OPTIONS" :key="String(days)" :value="days">
              {{ optionLabel(days) }}
            </option>
          </select>
        </label>
        <button type="button" class="btn btn-primary" :disabled="busy" @click="onCreate">
          {{ $t('share.create') }}
        </button>
      </div>

      <!-- Con enlace: lo principal es copiarlo; renovarlo o quitarlo va aparte, debajo. -->
      <template v-else>
        <p v-if="store.link.expired" class="expired" role="status">{{ $t('share.expired') }}</p>

        <div class="url-row">
          <input
            :value="url"
            :placeholder="$t('share.hiddenLink')"
            readonly
            :aria-label="$t('share.linkLabel')"
            @focus="($event.target as HTMLInputElement).select()"
          />
          <button
            type="button"
            class="btn btn-primary copy"
            :disabled="busy || store.link.expired || !url"
            @click="onCopy"
          >
            {{ $t('share.copy') }}
          </button>
          <button
            v-if="canSend && url && !store.link.expired"
            type="button"
            class="btn send"
            @click="onSend"
          >
            {{ $t('share.send') }}
          </button>
        </div>

        <p class="status">
          <span v-if="store.link.expires_at">
            {{ $t('share.expiresOn', { date: formatDate(store.link.expires_at) }) }}
          </span>
          <span v-else>{{ $t('share.neverExpires') }}</span>
          <span class="dot" aria-hidden="true">·</span>
          <span>
            {{ $t('share.views', { count: store.link.views_count }, store.link.views_count) }}
          </span>
        </p>

        <div class="manage">
          <div class="renew">
            <label class="expiry">
              <span>{{ $t('share.expiryLabel') }}</span>
              <select v-model="expiryDays" :disabled="busy">
                <option v-for="days in EXPIRY_OPTIONS" :key="String(days)" :value="days">
                  {{ optionLabel(days) }}
                </option>
              </select>
            </label>
            <button type="button" class="btn" :disabled="busy" @click="onCreate">
              {{ $t('share.regenerate') }}
            </button>
          </div>
          <p class="hint small">{{ $t('share.regenerateHint') }}</p>

          <button type="button" class="btn btn-danger stop" :disabled="busy" @click="onStop">
            {{ confirmingStop ? $t('share.stopConfirm') : $t('share.stop') }}
          </button>
        </div>
      </template>
    </template>
  </section>
</template>

<style scoped>
.hint {
  color: var(--color-text-muted);
  font-size: 0.9rem;
  margin-bottom: var(--space-4);
}

.hint.small {
  font-size: 0.8rem;
  margin: var(--space-2) 0 var(--space-3);
}

.error,
.expired {
  color: var(--color-danger, #c0392b);
  margin-bottom: var(--space-3);
}

/* El enlace y "Copiar": lo principal de la tarjeta. */
.url-row {
  display: grid;
  grid-template-columns: 1fr;
  grid-auto-columns: auto;
  grid-auto-flow: column;
  gap: var(--space-2);
}

.url-row input {
  min-width: 0;
  text-overflow: ellipsis;
}

.status {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-1) var(--space-2);
  margin: var(--space-2) 0 var(--space-4);
  color: var(--color-text-muted);
  font-size: 0.9rem;
}

/* Renovar o dejar de compartir: aparte, con una línea que lo separa de lo anterior. */
.manage {
  border-top: 1px solid var(--color-border);
  padding-top: var(--space-4);
}

.renew {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: end;
  gap: var(--space-2);
}

.expiry {
  display: flex;
  flex-direction: column;
  gap: var(--space-1);
  font-size: 0.85rem;
  color: var(--color-text-muted);
}

.stop {
  width: 100%;
}

/* En pantallas estrechas el botón de copiar y el de generar pasan debajo, a todo el ancho. */
@media (max-width: 440px) {
  .url-row,
  .renew {
    grid-template-columns: 1fr;
    grid-auto-flow: row;
  }

  .copy,
  .send,
  .renew .btn {
    width: 100%;
  }
}
</style>
