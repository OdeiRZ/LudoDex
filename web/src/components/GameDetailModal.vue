<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { isAxiosError } from 'axios'
import { useI18n } from 'vue-i18n'
import { useGamesStore, type Game } from '@/stores/games'
import { FALLBACK_ICON_URL } from '@/lib/assets'
import { formatRange } from '@/lib/gameMeta'
import { formatPlayDate } from '@/lib/playFormat'
import { getLocale } from '@/i18n'
import { translateCategory } from '@/i18n/bggCategories'
import { translateMechanic } from '@/i18n/bggMechanics'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PlayForm from '@/components/PlayForm.vue'

// Solo el id, el nombre y la imagen son seguros: una partida trae el juego resumido (ver
// PlayResource), y los demás datos salen de la colección si el juego está en ella.
export type DetailGame = Pick<Game, 'id' | 'name' | 'image_url'> & Partial<Game>

const props = defineProps<{ game: DetailGame }>()
const emit = defineEmits<{ close: []; translated: [descriptionEs: string | null] }>()
const games = useGamesStore()
const { t } = useI18n()

const collectionEntry = computed(() =>
  games.collection.find((entry) => entry.game.id === props.game.id),
)

interface Fact {
  key: string
  label: string
  value: string
}

const facts = computed<Fact[]>(() => {
  const game: DetailGame = { ...props.game, ...collectionEntry.value?.game }
  const decimals = new Intl.NumberFormat(getLocale(), { maximumFractionDigits: 1 })
  const minutes = formatRange(game.min_playtime_minutes, game.max_playtime_minutes)

  const rows: [string, string | null | undefined][] = [
    ['players', formatRange(game.min_players, game.max_players)],
    ['duration', minutes && t('dashboard.duration', { range: minutes })],
    ['age', game.min_age],
    [
      'weight',
      game.weight ? t('gameDetail.weightValue', { value: decimals.format(game.weight) }) : null,
    ],
    [
      'rating',
      game.rating ? t('gameDetail.ratingValue', { value: decimals.format(game.rating) }) : null,
    ],
    ['rank', game.bgg_rank ? `#${game.bgg_rank}` : null],
    ['year', game.year_published ? String(game.year_published) : null],
  ]

  // Solo de los juegos propios: de los de un amigo no se sabe cuánto se han jugado.
  const entry = collectionEntry.value
  if (entry?.plays_count) {
    rows.push(['plays', String(entry.plays_count)])
    if (entry.last_played_at) rows.push(['lastPlayed', formatPlayDate(entry.last_played_at)])
  } else if (entry?.plays_count === 0 && entry.status === 'owned') {
    rows.push(['plays', t('gameDetail.unplayed')])
  }

  return rows.flatMap(([key, value]) =>
    value ? [{ key, label: t(`gameDetail.${key}`), value }] : [],
  )
})

const tagGroups = computed(() => {
  const game: DetailGame = { ...props.game, ...collectionEntry.value?.game }
  const locale = getLocale()
  return [
    {
      key: 'categories',
      tags: (game.categories ?? []).map((value) => translateCategory(value, locale)),
    },
    {
      key: 'mechanics',
      tags: (game.mechanics ?? []).map((value) => translateMechanic(value, locale)),
    },
  ].filter((group) => group.tags.length > 0)
})

const bggId = computed(() => props.game.bgg_id ?? collectionEntry.value?.game.bgg_id ?? null)

const loggingPlay = ref(false)

// A local copy, seeded from the prop, rather than reading
// props.game.description_es directly everywhere below - lets
// displayDescription/isUntranslated update immediately off the store
// action's own return value without waiting on a prop change to flow
// back down.
const descriptionEs = ref<string | null | undefined>(props.game.description_es)

// Lo mismo para el texto original: las listas (colección, partidas, amigos) ya
// no llevan la sinopsis, que pesaba más de la mitad de la respuesta y solo se
// lee aquí. `undefined` = no vino en la lista y hay que pedirla al abrir.
const description = ref<string | null | undefined>(props.game.description)
const loadingDescription = ref(props.game.description === undefined)
const descriptionLoadFailed = ref(false)

async function loadDescription() {
  if (props.game.description !== undefined) return

  loadingDescription.value = true
  descriptionLoadFailed.value = false
  try {
    const loaded = await games.fetchDescription(props.game.id)
    description.value = loaded.description
    descriptionEs.value = loaded.description_es
  } catch {
    descriptionLoadFailed.value = true
  } finally {
    loadingDescription.value = false
  }
}

// Only prefers the Spanish translation when the app itself is in
// Spanish - description_es existing doesn't mean someone reading the
// app in English wants the Spanish text instead of the original, and
// falls back to English if a translation isn't there yet either way.
const displayDescription = computed(() =>
  getLocale() === 'es' ? descriptionEs.value || description.value : description.value,
)

// Neither the "still in English" badge nor the button to fix that mean
// anything to someone who's already set the app to English themselves -
// they can read the original just fine, and offering to translate it
// into Spanish for them specifically would be backwards.
const isUntranslated = computed(
  () => getLocale() === 'es' && !descriptionEs.value && !!description.value,
)

const translating = ref(false)
const translateFailed = ref(false)
// El texto del servidor cuando rechaza la traducción por el límite diario (429).
const translateLimitMessage = ref<string | null>(null)

// Also emits the result (rather than mutating props.game.description_es
// directly - Vue/ESLint flags mutating a prop, even a nested field of
// one) so a caller whose own list isn't already covered by the store
// action's own games.collection side effect can still persist it -
// Partidas' plays.entries never was covered by that (its own play.game
// isn't part of games.collection), so before this, closing and
// reopening this same game's modal there kept showing English again
// despite the DB already having the translation saved. Picker/
// Dashboard don't need to listen for this event themselves - their own
// entry already gets the collection-side mutation regardless.
async function onTranslateClick() {
  translating.value = true
  translateFailed.value = false
  translateLimitMessage.value = null

  try {
    descriptionEs.value = await games.translateDescription(props.game.id)
    emit('translated', descriptionEs.value)
  } catch (error) {
    translateFailed.value = true
    if (isAxiosError(error) && error.response?.status === 429) {
      const message = (error.response.data as { message?: unknown } | undefined)?.message
      translateLimitMessage.value = typeof message === 'string' && message !== '' ? message : null
    }
  } finally {
    translating.value = false
  }
}

const modalPanelRef = ref<HTMLElement | null>(null)

// Keeps Tab/Shift+Tab cycling inside the modal instead of escaping to
// whatever's behind the backdrop - without this, a keyboard user could
// tab straight past the close button into background content that's
// still technically focusable even though the modal visually covers it.
function getFocusableElements(): HTMLElement[] {
  if (!modalPanelRef.value) return []

  return Array.from(
    modalPanelRef.value.querySelectorAll<HTMLElement>(
      'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
    ),
  )
}

function onKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape') {
    // Con el formulario abierto, Escape cierra solo el formulario: no se pierde lo escrito de más.
    if (loggingPlay.value) loggingPlay.value = false
    else emit('close')

    return
  }

  if (event.key !== 'Tab') return

  const focusable = getFocusableElements()
  if (focusable.length === 0) return

  const first = focusable[0]!
  const last = focusable[focusable.length - 1]!

  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}

// Without this, scrolling inside the modal on a touch device (or over
// the backdrop with a wheel) also scrolls the page underneath - the
// backdrop covers the viewport but isn't itself scrollable, so the
// gesture bubbles straight through to it. Restores whatever the body's
// own overflow was before (rather than assuming it was the default
// 'visible') in case something else already set it.
let previousBodyOverflow = ''

// Without this, opening the modal gives no signal at all to a keyboard/
// screen-reader user that anything changed - focus stayed wherever it
// already was (typically the "ver detalles" button underneath), so the
// dialog's own role="dialog"/aria-label was never even announced. The
// panel itself (not the close button) is the target, tabindex="-1" in
// the template makes that legal - landing there announces the dialog's
// role/label first, before any of its controls.
let previouslyFocusedElement: HTMLElement | null = null

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  previousBodyOverflow = document.body.style.overflow
  document.body.style.overflow = 'hidden'
  previouslyFocusedElement = document.activeElement as HTMLElement | null
  modalPanelRef.value?.focus()
  loadDescription()
})

onUnmounted(() => {
  window.removeEventListener('keydown', onKeydown)
  document.body.style.overflow = previousBodyOverflow
  previouslyFocusedElement?.focus()
})
</script>

<template>
  <div class="modal-backdrop" @click.self="$emit('close')">
    <div
      ref="modalPanelRef"
      class="modal-panel card"
      role="dialog"
      aria-modal="true"
      tabindex="-1"
      :aria-label="game.name"
    >
      <button
        type="button"
        class="btn modal-close"
        :aria-label="$t('common.close')"
        :title="$t('common.close')"
        @click="$emit('close')"
      >
        <svg
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          aria-hidden="true"
        >
          <path stroke-linecap="round" stroke-linejoin="round" d="M18 6 6 18M6 6l12 12" />
        </svg>
      </button>

      <div class="modal-cover">
        <img v-if="game.image_url" :src="game.image_url" alt="" />
        <div v-else class="modal-cover-fallback">
          <img :src="FALLBACK_ICON_URL" alt="" />
        </div>
      </div>

      <h2>{{ game.name }}</h2>

      <dl v-if="facts.length" class="facts">
        <div v-for="fact in facts" :key="fact.key" class="fact">
          <dt>{{ fact.label }}</dt>
          <dd>{{ fact.value }}</dd>
        </div>
      </dl>

      <PlayForm
        v-if="loggingPlay"
        class="modal-play-form"
        :game-id="game.id"
        @saved="loggingPlay = false"
        @cancel="loggingPlay = false"
      />
      <!-- v-show y no v-else: al cerrar el formulario, el foco vuelve a este botón. -->
      <div v-show="!loggingPlay" class="modal-actions">
        <button v-press type="button" class="btn btn-primary log-play" @click="loggingPlay = true">
          {{ $t('gameDetail.logPlay') }}
        </button>
        <a
          v-if="bggId"
          class="btn"
          :href="`https://boardgamegeek.com/boardgame/${bggId}`"
          target="_blank"
          rel="noopener noreferrer"
          >{{ $t('gameDetail.bggLink') }}</a
        >
      </div>

      <p v-if="loadingDescription" class="modal-description-empty" role="status">
        <LoadingSpinner :size="22" />
      </p>
      <div v-else-if="descriptionLoadFailed" class="modal-load-error">
        <p role="alert" class="alert alert-error">{{ $t('picker.descriptionLoadError') }}</p>
        <button type="button" class="btn" @click="loadDescription">
          {{ $t('common.retry') }}
        </button>
      </div>
      <p v-else-if="displayDescription" class="modal-description">
        <span
          v-if="isUntranslated"
          class="badge badge-en"
          :title="$t('picker.descriptionUntranslated')"
          >{{ $t('picker.descriptionUntranslatedShort') }}</span
        >
        {{ displayDescription }}
      </p>
      <p v-else class="modal-description-empty">{{ $t('picker.noDescription') }}</p>

      <button
        v-if="isUntranslated"
        v-press
        type="button"
        class="btn modal-translate"
        :disabled="translating"
        @click="onTranslateClick"
      >
        <LoadingSpinner v-if="translating" :size="22" />
        {{ translating ? $t('picker.translating') : $t('picker.translateButton') }}
      </button>
      <p v-if="translateFailed" role="alert" class="alert alert-error modal-translate-error">
        {{ translateLimitMessage ?? $t('picker.translateError') }}
      </p>

      <section v-for="group in tagGroups" :key="group.key" class="tag-group">
        <h3>{{ $t(`gameDetail.${group.key}`) }}</h3>
        <ul>
          <li v-for="tag in group.tags" :key="tag" class="badge">{{ tag }}</li>
        </ul>
      </section>
    </div>
  </div>
</template>

<style scoped>
.modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 200;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: var(--space-4);
  background: rgba(15, 23, 42, 0.6);
}

/* The 4 call sites (Dashboard/Picker/Plays/FriendDetail) each wrap this
   component's own v-if in a <Transition name="modal"> - Vue applies the
   enter/leave classes straight to this component's root (.modal-backdrop),
   which is why a plain fade lives directly on it below, while the panel's
   own spring-in/out is a nested selector off that same class instead of
   its own separate Transition (a modal only ever has the one open/close
   moment, not independent backdrop/panel lifecycles worth splitting). */
.modal-enter-active,
.modal-leave-active {
  transition: opacity 0.2s ease;
}

.modal-enter-from,
.modal-leave-to {
  opacity: 0;
}

.modal-enter-active .modal-panel {
  animation: modal-panel-in 0.28s cubic-bezier(0.34, 1.2, 0.64, 1);
}

.modal-leave-active .modal-panel {
  animation: modal-panel-out 0.18s ease forwards;
}

@keyframes modal-panel-in {
  from {
    transform: scale(0.92) translateY(8px);
    opacity: 0;
  }
}

@keyframes modal-panel-out {
  to {
    transform: scale(0.96) translateY(4px);
    opacity: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .modal-enter-active,
  .modal-leave-active,
  .modal-enter-active .modal-panel,
  .modal-leave-active .modal-panel {
    transition: none;
    animation: none;
  }
}

.modal-panel {
  position: relative;
  width: 100%;
  max-width: 480px;
  max-height: 90vh;
  overflow-y: auto;
  /* Without this, dragging past the top/bottom of this panel's own
  scroll on a touch device chains into scrolling the page behind it
  instead of just stopping - the body's own overflow: hidden (see the
  script block) blocks the wheel/scrollbar path, but not this one. */
  overscroll-behavior: contain;
}

.modal-close {
  position: absolute;
  top: var(--space-3);
  right: var(--space-3);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 32px;
  height: 32px;
  padding: 0;
  border-radius: var(--radius-pill);
  background: var(--color-surface);
}

.modal-close svg {
  width: 16px;
  height: 16px;
}

.modal-cover {
  margin: calc(var(--space-4) * -1) calc(var(--space-4) * -1) var(--space-4);
  border-radius: var(--radius) var(--radius) 0 0;
  overflow: hidden;
  background: var(--color-surface-hover);
}

/* No fixed height/object-fit: cover here on purpose - unlike the grid
cards (which all need to line up at the same size), this is the one
place showing the cover at its own real proportions instead of cropped
to fit a box. max-height is just a safety net for an unusually tall
cover so it can't push the rest of the modal off-screen; object-fit:
contain only actually does anything once that cap kicks in (letterboxes
instead of cropping), since width: 100%/height: auto alone already
renders at the image's natural ratio with no mismatch to resolve. */
.modal-cover img {
  display: block;
  box-sizing: border-box;
  width: 100%;
  height: auto;
  max-height: 60vh;
  object-fit: contain;
  border-style: solid;
  border-color: transparent;
  border-width: 5px 5px 0 5px;
}

.modal-cover-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 180px;
}

.modal-cover-fallback img {
  width: 56px;
  height: 56px;
  object-fit: contain;
  opacity: 0.4;
}

h2 {
  padding-right: var(--space-6);
  margin-bottom: var(--space-3);
}

.facts {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(6.5rem, 1fr));
  gap: var(--space-2) var(--space-3);
  margin: 0 0 var(--space-4);
}

.fact dt {
  color: var(--color-text-muted);
  font-size: 0.75rem;
}

.fact dd {
  margin: 0;
  color: var(--color-heading);
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

.modal-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  margin-bottom: var(--space-4);
}

.modal-play-form {
  margin-bottom: var(--space-4);
  padding: var(--space-3);
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-sm);
}

.tag-group {
  margin-top: var(--space-4);
}

.tag-group h3 {
  margin-bottom: var(--space-2);
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

.tag-group ul {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-1);
  margin: 0;
  padding: 0;
  list-style: none;
}

/* Las mecánicas de BGG pueden ser largas ("Colocación de trabajadores con tipos distintos"). */
.tag-group .badge {
  white-space: normal;
  animation: none;
}

.modal-description {
  white-space: pre-line;
  color: var(--color-text);
  line-height: 1.6;
}

.modal-description-empty {
  color: var(--color-text-muted);
  font-style: italic;
}

/* Same small-badge sizing as the picker's expansion/status badges, but
its own color - "EN" isn't a status the rest of the app already has a
color for, and reusing one of those (teal/amber/violet) would wrongly
suggest a connection to owned/wishlist/expansion. */
.badge-en {
  display: inline-block;
  margin-right: var(--space-2);
  padding: 1px var(--space-2);
  border-radius: var(--radius-sm);
  background: var(--color-border-strong);
  color: var(--color-text);
  font-size: 0.75rem;
  font-weight: 600;
  vertical-align: text-top;
}

.modal-translate {
  margin-top: var(--space-4);
}

.modal-translate-error {
  margin-top: var(--space-2);
}
</style>
