<script setup lang="ts">
import {
  computed,
  nextTick,
  onBeforeUnmount,
  onMounted,
  reactive,
  ref,
  useId,
  useTemplateRef,
} from 'vue'
import { useI18n } from 'vue-i18n'
import { useGamesStore } from '@/stores/games'
import { usePlaysStore, type Play } from '@/stores/plays'
import { useToastStore } from '@/stores/toast'
import { useFeedback } from '@/composables/useFeedback'
import { todayIso } from '@/lib/download'
import { requestErrorMessage } from '@/lib/errors'
import { compareNames } from '@/lib/gameSort'

// Apuntar una partida a mano, o cambiar una ya apuntada (`play`). Con `gameId` el juego ya está
// decidido (se abre desde su ficha); sin él, se elige entre los de la colección.
const props = defineProps<{ gameId?: string; play?: Play }>()
const emit = defineEmits<{ saved: []; cancel: [] }>()

const games = useGamesStore()
const plays = usePlaysStore()
const toast = useToastStore()
const feedback = useFeedback()
const { t } = useI18n()

const id = useId()
const today = todayIso()

const form = reactive({
  gameId: props.play?.game.id ?? props.gameId ?? '',
  playedAt: props.play?.played_at.slice(0, 10) ?? today,
  quantity: props.play?.quantity ?? 1,
  // v-model.number deja '' al vaciar el campo.
  minutes: (props.play?.duration_minutes ?? '') as number | '',
})

const choosesGame = computed(() => !props.play && !props.gameId)

const options = computed(() =>
  [...new Map(games.collection.map(({ game }) => [game.id, game.name])).entries()].sort((a, b) =>
    compareNames(a[1], b[1]),
  ),
)

const saving = ref(false)
const error = ref<string | null>(null)

async function onSubmit() {
  saving.value = true
  error.value = null

  const payload = {
    played_at: form.playedAt,
    quantity: form.quantity,
    duration_minutes: form.minutes === '' ? null : form.minutes,
  }

  try {
    if (props.play) await plays.updatePlay(props.play.id, payload)
    else await plays.createPlay(form.gameId, payload)
    toast.show(t(props.play ? 'playForm.updated' : 'playForm.saved'))
    emit('saved')
  } catch (err) {
    error.value = requestErrorMessage(err, t('playForm.error'))
  } finally {
    saving.value = false
  }
}

// El botón que lo abre se esconde al hacerlo y el foco se perdía: con teclado había que volver a
// empezar desde arriba. Pasa al formulario y, al cerrarlo, vuelve a donde estaba.
const formRef = useTemplateRef('formRef')
let openedFrom: HTMLElement | null = null

onMounted(() => {
  openedFrom = document.activeElement as HTMLElement | null
  formRef.value?.focus()
})

onBeforeUnmount(() => {
  void nextTick(() => {
    if (openedFrom?.isConnected) openedFrom.focus()
  })
})

function onCancel() {
  feedback.cancel()
  emit('cancel')
}
</script>

<template>
  <form
    ref="formRef"
    class="play-form"
    tabindex="-1"
    :aria-label="$t(play ? 'playForm.editTitle' : 'playForm.title')"
    @submit.prevent="onSubmit"
  >
    <div v-if="choosesGame" class="play-form-game">
      <label :for="`${id}-game`">{{ $t('playForm.game') }}</label>
      <select :id="`${id}-game`" v-model="form.gameId" required>
        <option value="" disabled>{{ $t('playForm.chooseGame') }}</option>
        <option v-for="[gameId, name] in options" :key="gameId" :value="gameId">{{ name }}</option>
      </select>
      <p v-if="games.loaded && options.length === 0" role="status" class="play-form-hint">
        {{ $t('playForm.noGames') }}
      </p>
    </div>

    <div class="play-form-row">
      <div class="play-form-date">
        <label :for="`${id}-date`">{{ $t('playForm.date') }}</label>
        <input :id="`${id}-date`" v-model="form.playedAt" type="date" :max="today" required />
      </div>
      <div>
        <label :for="`${id}-quantity`">{{ $t('playForm.quantity') }}</label>
        <input
          :id="`${id}-quantity`"
          v-model.number="form.quantity"
          type="number"
          inputmode="numeric"
          min="1"
          max="99"
          required
        />
      </div>
      <div>
        <label :for="`${id}-minutes`">{{ $t('playForm.minutes') }}</label>
        <input
          :id="`${id}-minutes`"
          v-model.number="form.minutes"
          type="number"
          inputmode="numeric"
          min="1"
          max="6000"
        />
      </div>
    </div>

    <p v-if="!play" class="play-form-hint">{{ $t('playForm.duplicateHint') }}</p>
    <p v-if="error" role="alert" class="alert alert-error">{{ error }}</p>

    <div class="play-form-actions">
      <button type="button" class="btn" :disabled="saving" @click="onCancel">
        {{ $t('common.cancel') }}
      </button>
      <button v-press type="submit" class="btn btn-primary" :disabled="saving">
        {{ saving ? $t('common.saving') : $t('playForm.submit') }}
      </button>
    </div>
  </form>
</template>

<style scoped>
.play-form:focus {
  outline: none;
}

.play-form {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
}

.play-form-row {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-3);
  align-items: flex-end;
}

.play-form-row > * {
  flex: 1 1 5.5rem;
  min-width: 0;
}

.play-form-row > .play-form-date {
  flex: 2 1 9rem;
}

.play-form-hint {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

.play-form-actions {
  display: flex;
  justify-content: flex-end;
  gap: var(--space-2);
}
</style>
