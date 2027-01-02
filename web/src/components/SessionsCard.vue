<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore, type DeviceSession } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { useFeedback } from '@/composables/useFeedback'
import { getLocale } from '@/i18n'
import { requestErrorMessage } from '@/lib/errors'
import LoadingSpinner from '@/components/LoadingSpinner.vue'

// Los dispositivos con la sesión abierta, para cerrar la de un móvil perdido sin tener que cambiar
// la contraseña.
const auth = useAuthStore()
const toast = useToastStore()
const feedback = useFeedback()
const { t } = useI18n()

const sessions = ref<DeviceSession[] | null>(null)
const loadFailed = ref(false)
const busy = ref(false)

// Por uso, pero la de este dispositivo siempre arriba: es la que da sentido a las demás.
const sorted = computed(() =>
  [...(sessions.value ?? [])].sort((a, b) => Number(b.current) - Number(a.current)),
)
const hasOthers = computed(() => sorted.value.some((session) => !session.current))

async function load() {
  loadFailed.value = false
  try {
    sessions.value = await auth.fetchSessions()
  } catch {
    loadFailed.value = true
  }
}

function formatDate(iso: string): string {
  return new Date(iso).toLocaleString(getLocale(), { dateStyle: 'medium', timeStyle: 'short' })
}

// Como al borrar en el resto de la app: el primer toque avisa y el segundo lo hace.
const confirming = ref<number | 'others' | null>(null)
let confirmTimeout: ReturnType<typeof setTimeout> | undefined

function confirmed(target: number | 'others'): boolean {
  clearTimeout(confirmTimeout)
  if (confirming.value === target) {
    confirming.value = null
    return true
  }
  feedback.tap()
  confirming.value = target
  confirmTimeout = setTimeout(() => {
    confirming.value = null
  }, 4000)
  return false
}

async function run(action: () => Promise<void>, message: string) {
  busy.value = true
  try {
    await action()
    toast.show(message)
  } catch (err) {
    toast.show(requestErrorMessage(err, t('sessions.error')), 'error')
  } finally {
    busy.value = false
  }
  await load()
}

function onClose(id: number) {
  if (confirmed(id)) void run(() => auth.closeSession(id), t('sessions.closed'))
}

function onCloseOthers() {
  if (confirmed('others')) void run(() => auth.closeOtherSessions(), t('sessions.othersClosed'))
}

onMounted(load)
onUnmounted(() => clearTimeout(confirmTimeout))
</script>

<template>
  <section class="card">
    <h2>{{ $t('sessions.title') }}</h2>
    <p class="hint">{{ $t('sessions.hint') }}</p>

    <template v-if="loadFailed && !sessions">
      <p role="alert" class="alert alert-error">{{ $t('common.loadError') }}</p>
      <button type="button" class="btn retry" @click="load">{{ $t('common.retry') }}</button>
    </template>
    <p v-else-if="!sessions" role="status"><LoadingSpinner :size="24" /></p>

    <template v-else>
      <ul class="sessions">
        <li v-for="session in sorted" :key="session.id" class="session">
          <div class="session-info">
            <span class="session-device">{{ session.device_name }}</span>
            <span v-if="session.current" class="badge badge-primary">{{
              $t('sessions.current')
            }}</span>
            <span v-else-if="session.last_used_at" class="session-date">{{
              $t('sessions.lastUsed', { date: formatDate(session.last_used_at) })
            }}</span>
          </div>
          <button
            v-if="!session.current"
            type="button"
            class="btn btn-danger"
            :class="{ 'btn-danger-confirm': confirming === session.id }"
            :aria-label="
              $t('common.actionFor', {
                action: $t(confirming === session.id ? 'sessions.closeConfirm' : 'sessions.close'),
                name: session.device_name,
              })
            "
            :disabled="busy"
            @click="onClose(session.id)"
          >
            {{ $t(confirming === session.id ? 'sessions.closeConfirm' : 'sessions.close') }}
          </button>
        </li>
      </ul>

      <button
        v-if="hasOthers"
        type="button"
        class="btn btn-danger close-others"
        :class="{ 'btn-danger-confirm': confirming === 'others' }"
        :disabled="busy"
        @click="onCloseOthers"
      >
        {{ $t(confirming === 'others' ? 'sessions.closeConfirm' : 'sessions.closeOthers') }}
      </button>
    </template>
  </section>
</template>

<style scoped>
h2,
.hint {
  margin-bottom: var(--space-4);
}

.hint,
.session-date {
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

.sessions {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
  margin: 0;
  padding: 0;
  list-style: none;
}

.session {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  min-height: 2.5rem;
}

.session-info {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0 var(--space-2);
  min-width: 0;
}

.session-device {
  color: var(--color-heading);
  font-weight: 600;
  overflow-wrap: anywhere;
}

.session .btn {
  flex-shrink: 0;
}

.retry,
.close-others {
  margin-top: var(--space-4);
}
</style>
