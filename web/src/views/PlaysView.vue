<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useGamesStore } from '@/stores/games'
import { usePlaysStore, type Play } from '@/stores/plays'
import { useToastStore } from '@/stores/toast'
import { useCountUp } from '@/composables/useCountUp'
import { useFeedback } from '@/composables/useFeedback'
import { requestErrorMessage } from '@/lib/errors'
import { formatDuration } from '@/lib/playFormat'
import ActivityChart from '@/components/ActivityChart.vue'
import GameDetailModal from '@/components/GameDetailModal.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PlayForm from '@/components/PlayForm.vue'
import PlayMonths from '@/components/PlayMonths.vue'
import TopPlayed from '@/components/TopPlayed.vue'

const auth = useAuthStore()
const games = useGamesStore()
const plays = usePlaysStore()
const toast = useToastStore()
const feedback = useFeedback()
const { t } = useI18n()

// Which play's own game detail is open, if any - same "one at a time"
// pattern as the picker/dashboard's own detailEntry.
const detailGame = ref<Play['game'] | null>(null)

// play.game isn't part of games.collection (see PlayResource/DetailGame's
// own comments), so the store action's own side effect of updating a
// matching collection entry never reaches it - without this, translating
// a game here would show the result while the modal stayed open, but
// closing and reopening the same play's modal later would show English
// again despite the DB already having the translation saved. Mutating
// detailGame.value here (this component's own ref, not a prop) is what
// makes it stick: it's the exact same object plays.entries holds, not a
// copy, so the list itself picks it up too, not just this one open modal.
function onDetailGameTranslated(descriptionEs: string | null) {
  if (detailGame.value) {
    detailGame.value.description_es = descriptionEs
  }
}

// Local, immediate-feedback copy of the search box's own value - the
// store's own plays.search only updates (and triggers a fetch) after the
// debounce below, so typing itself is never blocked waiting on a
// request.
const searchInput = ref(plays.search)
let searchDebounce: ReturnType<typeof setTimeout> | undefined

function onSearchInput() {
  clearTimeout(searchDebounce)
  searchDebounce = setTimeout(() => plays.setSearch(searchInput.value), 300)
}

onUnmounted(() => clearTimeout(searchDebounce))

// Falló "cargar más": el aviso va junto al botón, sin quitar de la pantalla la lista cargada.
const loadMoreFailed = computed(() => plays.loadError && (plays.failedPage ?? 1) > 1)

function loadMore() {
  plays.fetchPage(plays.currentPage + 1)
}

// A shortcut for the same "Partidas" import form ImportBggView already has,
// so re-checking BGG for new plays doesn't require leaving this page.
const reimportPanelOpen = ref(false)
const reimportUsername = ref('')
const reimportError = ref<string | null>(null)
const reimporting = ref(false)
// Off by default (the fast, common-case path) - only needed for a play
// backfilled on BGG with an old date, which the incremental reimport
// above can never reach on its own (see BggPlaysImportService's own
// doc comment on why - reported directly).
const reimportFull = ref(false)

function toggleReimportPanel() {
  if (reimportPanelOpen.value) {
    reimportPanelOpen.value = false
    return
  }

  // Prefilled from the profile's own saved bgg_username (asked for
  // directly), same as ImportBggView's own username fields - still a
  // plain editable/clearable local ref, reset on every open rather than
  // just once, so a username saved to the profile *after* this page was
  // first loaded still shows up next time the panel opens.
  reimportUsername.value = auth.user?.bgg_username ?? ''
  reimportError.value = null
  reimportFull.value = false
  reimportPanelOpen.value = true
}

// toggleReimportPanel() también abre el panel (botón de arriba) - esta
// envoltura es solo para el click de "Cancelar" en sí.
function onCancelReimport() {
  feedback.cancel()
  toggleReimportPanel()
}

async function onReimportConfirm() {
  reimporting.value = true
  reimportError.value = null

  try {
    const result = await plays.importPlays(reimportUsername.value, reimportFull.value)
    await Promise.all([plays.fetchPage(1), plays.fetchStats()])
    reimportPanelOpen.value = false
    const removed = result.removed_count ?? 0
    toast.show(
      [
        t('importBgg.playsCompleted', { count: result.imported_count }, result.imported_count),
        ...(removed > 0 ? [t('importBgg.playsRemoved', { count: removed }, removed)] : []),
        ...(result.complete === false ? [t('importBgg.playsIncomplete')] : []),
      ].join(' '),
    )
  } catch (err) {
    reimportError.value = requestErrorMessage(err, t('importBgg.playsGenericError'))
  } finally {
    reimporting.value = false
  }
}

// Apuntar una partida a mano. El formulario ofrece los juegos de la colección, que puede no estar
// cargada si se entró directamente en esta página.
const logPanelOpen = ref(false)
const editingPlayId = ref<string | null>(null)

function openLogPanel() {
  feedback.tap()
  editingPlayId.value = null
  logPanelOpen.value = !logPanelOpen.value
  if (logPanelOpen.value && !games.loaded) games.fetchAll()
}

function onEditPlay(playId: string) {
  feedback.tap()
  logPanelOpen.value = false
  editingPlayId.value = playId
}

// Mismo "toca otra vez para confirmar" que al quitar un juego de la colección.
const confirmingDeleteId = ref<string | null>(null)
const deletingId = ref<string | null>(null)
let confirmingDeleteTimeout: ReturnType<typeof setTimeout> | undefined

async function onDeletePlay(playId: string) {
  clearTimeout(confirmingDeleteTimeout)

  if (confirmingDeleteId.value !== playId) {
    feedback.tap()
    confirmingDeleteId.value = playId
    confirmingDeleteTimeout = setTimeout(() => {
      confirmingDeleteId.value = null
    }, 4000)
    return
  }

  confirmingDeleteId.value = null
  deletingId.value = playId
  try {
    await plays.deletePlay(playId)
    toast.show(t('plays.deleted'))
  } catch (err) {
    toast.show(requestErrorMessage(err, t('plays.deleteError')), 'error')
  } finally {
    deletingId.value = null
  }
}

onUnmounted(() => clearTimeout(confirmingDeleteTimeout))

// "n/d" when nothing has a known duration (a fresh import from an
// account that never logs play length, say) rather than "0 min" - total
// only ever sums rows that do have one (see PlayController::stats' own
// docblock), so 0 here is ambiguous between "genuinely nothing" and
// "unknown" without this flag.
// Tras importar o apuntar, cada cifra sube hasta la nueva y su casilla parpadea una vez.
const { display: displayTotalPlays, flashing: flashTotalPlays } = useCountUp(
  () => plays.stats?.total_plays,
)
const { display: displayDistinctGames, flashing: flashDistinctGames } = useCountUp(
  () => plays.stats?.distinct_games,
)
const { display: displayTotalMinutes, flashing: flashTotalTime } = useCountUp(
  () => plays.stats?.total_minutes,
)

const totalTimeLabel = computed(() => {
  const stats = plays.stats
  if (!stats || stats.duration_known_plays === 0) {
    return t('plays.statsNoDuration')
  }

  return formatDuration(displayTotalMinutes.value, t)
})

onMounted(() => {
  if (!plays.loaded) {
    plays.fetchPage(1)
  }

  if (!plays.stats) {
    plays.fetchStats()
  }
})
</script>

<template>
  <div class="plays">
    <div class="plays-header">
      <h1>{{ $t('plays.title') }}</h1>
      <button
        v-if="plays.loaded"
        v-press
        type="button"
        class="btn btn-primary log-play-btn"
        :aria-expanded="logPanelOpen"
        @click="openLogPanel"
      >
        {{ $t('plays.logPlay') }}
      </button>
      <!-- Same visibility rule as the search box below (see its own
      comment) - reimporting only makes sense once something's already
      been imported; before that, the empty state's own link to the
      standalone import form is the way in. -->
      <button
        v-if="plays.loaded && (plays.entries.length > 0 || plays.search)"
        type="button"
        class="btn reimport-btn"
        :aria-label="$t('plays.reimportButton')"
        :title="$t('plays.reimportButton')"
        :aria-expanded="reimportPanelOpen"
        @click="toggleReimportPanel"
      >
        <svg
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          aria-hidden="true"
        >
          <polyline points="23 4 23 10 17 10" stroke-linecap="round" stroke-linejoin="round" />
          <polyline points="1 20 1 14 7 14" stroke-linecap="round" stroke-linejoin="round" />
          <path
            d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"
            stroke-linecap="round"
            stroke-linejoin="round"
          />
        </svg>
      </button>
    </div>

    <div v-if="logPanelOpen" class="log-panel card">
      <h2>{{ $t('playForm.title') }}</h2>
      <PlayForm @saved="logPanelOpen = false" @cancel="logPanelOpen = false" />
    </div>

    <div
      v-if="reimportPanelOpen"
      class="reimport-panel card"
      role="dialog"
      :aria-label="$t('plays.reimportButton')"
    >
      <p>{{ $t('plays.reimportWarning') }}</p>
      <label for="reimport-username">{{ $t('importBgg.username') }}</label>
      <div class="reimport-row">
        <input
          id="reimport-username"
          v-model="reimportUsername"
          type="text"
          autocomplete="off"
          :disabled="reimporting"
        />
        <!-- Hidden rather than just disabled once reimporting starts
        (reported directly): "Importando..." is longer than "Importar",
        and .reimport-row input's own flex: 1 had to give up that extra
        width to the growing button, clipping the typed username -
        Cancelar is already irrelevant at this point (nothing left to
        back out of), so removing it instead of graying it out gives
        the input that room back instead of just wasting it on a button
        nobody can use anyway. -->
        <button v-if="!reimporting" type="button" class="btn" @click="onCancelReimport">
          {{ $t('common.cancel') }}
        </button>
        <button
          v-press
          type="button"
          class="btn btn-primary"
          :disabled="!reimportUsername.trim() || reimporting"
          @click="onReimportConfirm"
        >
          {{ reimporting ? $t('importBgg.playsSubmitting') : $t('plays.reimportSubmit') }}
        </button>
      </div>
      <label class="reimport-full-label">
        <input v-model="reimportFull" type="checkbox" :disabled="reimporting" />
        {{ $t('importBgg.playsFullLabel') }}
      </label>
      <p class="hint">{{ $t('importBgg.playsFullHint') }}</p>
      <p v-if="reimporting" class="alert alert-info reimport-submitting">
        <LoadingSpinner :size="28" />
        {{ $t('importBgg.dontCloseTab') }}
      </p>
      <p v-if="reimportError" role="alert" class="alert alert-error">{{ reimportError }}</p>
    </div>

    <!-- Aggregated server-side over the full history (see
    plays.fetchStats' own comment), not derived from plays.entries, which
    only ever holds whatever pages have been paged through so far. Hidden
    until there's at least one play, same as the search box below. -->
    <div v-if="plays.stats && plays.stats.total_plays > 0" class="stats-bar">
      <div class="stat-tile" :class="{ 'is-flash': flashTotalPlays }">
        <span class="stat-value">{{ displayTotalPlays }}</span>
        <span class="stat-label">{{ $t('plays.statsTotalPlays') }}</span>
      </div>
      <div class="stat-tile" :class="{ 'is-flash': flashDistinctGames }">
        <span class="stat-value">{{ displayDistinctGames }}</span>
        <span class="stat-label">{{ $t('plays.statsDistinctGames') }}</span>
      </div>
      <div class="stat-tile" :class="{ 'is-flash': flashTotalTime }">
        <span class="stat-value">{{ totalTimeLabel }}</span>
        <span class="stat-label">{{ $t('plays.statsTotalTime') }}</span>
      </div>
    </div>

    <ActivityChart
      v-if="plays.stats && plays.stats.total_plays > 0"
      :months="plays.stats.monthly_activity"
    />

    <TopPlayed
      v-if="plays.stats && plays.stats.top_played.length > 0"
      :entries="plays.stats.top_played"
    />

    <!-- Hidden only for the true "nothing imported yet" empty state below -
    plays.search is what tells the two apart, since an empty entries list
    means either that or a search with no matches (which keeps the box,
    so it can be cleared/changed). -->
    <div v-if="plays.loaded && (plays.entries.length > 0 || plays.search)" class="search-field">
      <label for="plays-search">{{ $t('plays.searchLabel') }}</label>
      <input
        id="plays-search"
        v-model="searchInput"
        type="search"
        :placeholder="$t('plays.searchPlaceholder')"
        @input="onSearchInput"
      />
    </div>

    <!-- Only for the very first fetch, before plays.loaded flips true -
    "load more" (later pages) also sets plays.loading, but shouldn't hide
    the list already on screen while it fetches, so this checks !loaded
    rather than plays.loading alone; that later loading state is covered
    by the load-more button's own disabled+label further down instead. -->
    <div v-if="plays.loadError && !loadMoreFailed" class="load-error">
      <p role="alert" class="alert alert-error">{{ $t('common.loadError') }}</p>
      <button type="button" class="btn" @click="plays.fetchPage(1)">
        {{ $t('common.retry') }}
      </button>
    </div>

    <p v-else-if="!plays.loaded" class="loading-state">
      <LoadingSpinner :size="36" />
      {{ $t('plays.loading') }}
    </p>

    <p v-else-if="plays.entries.length === 0 && !plays.search" class="empty-state">
      {{ $t('plays.empty') }}<br />
      <button type="button" class="link-button" @click="openLogPanel">
        {{ $t('plays.logFirst') }}
      </button>
      {{ $t('plays.emptyOr') }}
      <RouterLink :to="{ name: 'import-bgg', query: { tab: 'plays' } }">{{
        $t('plays.importLink')
      }}</RouterLink>.
    </p>

    <p v-else-if="plays.entries.length === 0" class="empty-state">
      {{ $t('plays.noMatches') }}
    </p>

    <PlayMonths
      v-else
      :plays="plays.entries"
      :has-more="plays.currentPage < plays.lastPage"
      @details="detailGame = $event.game"
    >
      <template #actions="{ play }">
        <!-- Las importadas de BGG se cambian allí: aquí volverían a su estado anterior. -->
        <div v-if="play.is_manual" v-show="editingPlayId !== play.id" class="play-actions">
          <button
            type="button"
            class="btn"
            :aria-label="$t('common.actionFor', { action: $t('plays.edit'), name: play.game.name })"
            @click="onEditPlay(play.id)"
          >
            {{ $t('plays.edit') }}
          </button>
          <button
            type="button"
            class="btn btn-danger"
            :class="{ 'btn-danger-confirm': confirmingDeleteId === play.id }"
            :aria-label="
              $t('common.actionFor', {
                action: $t(confirmingDeleteId === play.id ? 'plays.deleteConfirm' : 'plays.delete'),
                name: play.game.name,
              })
            "
            :disabled="deletingId === play.id"
            @click="onDeletePlay(play.id)"
          >
            {{ $t(confirmingDeleteId === play.id ? 'plays.deleteConfirm' : 'plays.delete') }}
          </button>
        </div>

        <PlayForm
          v-if="editingPlayId === play.id"
          class="play-edit"
          :play="play"
          @saved="editingPlayId = null"
          @cancel="editingPlayId = null"
        />
      </template>
    </PlayMonths>

    <p v-if="loadMoreFailed" role="alert" class="alert alert-error">
      {{ $t('common.loadError') }}
    </p>

    <button
      v-if="plays.loaded && plays.currentPage < plays.lastPage"
      v-press
      type="button"
      class="btn load-more"
      :disabled="plays.loading"
      @click="loadMore"
    >
      {{ $t('plays.loadMore') }}
    </button>

    <Transition name="modal">
      <GameDetailModal
        v-if="detailGame"
        :game="detailGame"
        @close="detailGame = null"
        @translated="onDetailGameTranslated"
      />
    </Transition>
  </div>
</template>

<style scoped>
.plays {
  max-width: 560px;
  margin: 0 auto;
}

h1 {
  margin: 0;
}

.plays-header {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  margin-bottom: var(--space-4);
}

.plays-header h1 {
  flex: 1;
  min-width: 0;
}

.log-play-btn {
  flex-shrink: 0;
}

.log-panel {
  margin-bottom: var(--space-4);
}

.log-panel h2 {
  margin-bottom: var(--space-3);
  font-size: 1rem;
}

/* Un botón con aspecto de enlace: abre el formulario en esta misma página. */
.link-button {
  padding: 0;
  border: none;
  background: none;
  color: var(--color-primary-hover);
  font: inherit;
  text-decoration: underline;
  cursor: pointer;
}

.stats-bar {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  margin-bottom: var(--space-4);
}

.stat-tile {
  flex: 1 1 auto;
  min-width: 7rem;
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  padding: var(--space-2) var(--space-3);
  background: var(--color-surface);
  border-radius: var(--radius);
}

.stat-tile.is-flash {
  animation: stat-tile-flash 0.7s ease;
}

@keyframes stat-tile-flash {
  0% {
    box-shadow: 0 0 0 0 color-mix(in srgb, var(--color-primary) 50%, transparent);
  }
  100% {
    box-shadow: 0 0 0 8px color-mix(in srgb, var(--color-primary) 0%, transparent);
  }
}

@media (prefers-reduced-motion: reduce) {
  .stat-tile.is-flash {
    animation: none;
  }
}

.stat-value {
  font-weight: 600;
  font-size: 1.1rem;
}

.stat-label {
  color: var(--color-text-muted);
  font-size: 0.8rem;
}

.search-field {
  margin-bottom: var(--space-4);
}

.reimport-btn {
  flex-shrink: 0;
  padding: var(--space-2);
}

.reimport-btn svg {
  width: 16px;
  height: 16px;
}

.reimport-panel {
  margin-bottom: var(--space-4);
}

.reimport-panel label {
  display: block;
  margin-top: var(--space-2);
}

.reimport-row {
  display: flex;
  gap: var(--space-2);
  margin-top: var(--space-1);
}

.reimport-row input {
  flex: 1;
  min-width: 0;
}

/* .reimport-panel's own "label { display: block }" rule (above) has
higher specificity (class + element vs. this class alone) and would
otherwise win over this - qualified with the same parent to match it. */
.reimport-panel .reimport-full-label {
  display: flex;
  align-items: center;
  gap: var(--space-2);
}

/* The global input { width: 100% } rule (meant for text inputs) is
normally countered by a fieldset-scoped override elsewhere in the app -
this checkbox isn't inside a fieldset, so without this it stretches to
the full row width instead of its own natural checkbox size. */
.reimport-full-label input[type='checkbox'] {
  width: auto;
  flex-shrink: 0;
}

.hint {
  color: var(--color-text-muted);
  font-size: 0.9rem;
}

.reimport-submitting {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  margin-top: var(--space-2);
}

/* En su propia línea, a la derecha: junto al nombre no cabían en un móvil. */
.play-actions {
  display: flex;
  flex-basis: 100%;
  justify-content: flex-end;
  gap: var(--space-2);
}

.play-actions .btn {
  padding: 0.3rem 0.7rem;
  font-size: 0.8rem;
}

.play-edit {
  flex-basis: 100%;
}

.load-more {
  display: block;
  margin: 0 auto;
}
</style>
