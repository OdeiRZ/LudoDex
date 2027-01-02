<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useGamesStore } from '@/stores/games'
import { usePlaysStore, type Play } from '@/stores/plays'
import { useToastStore } from '@/stores/toast'
import { useFeedback } from '@/composables/useFeedback'
import { requestErrorMessage } from '@/lib/errors'
import { FALLBACK_ICON_URL } from '@/lib/assets'
import { getLocale } from '@/i18n'
import { formatDuration, groupPlaysByMonth, playDate, type PlayMonthGroup } from '@/lib/playFormat'
import ActivityChart from '@/components/ActivityChart.vue'
import GameDetailModal from '@/components/GameDetailModal.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PlayForm from '@/components/PlayForm.vue'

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
// Counts up to a changed stat instead of snapping to it, and flashes the
// tile that changed - a reimport can add several plays at once, and
// without this every tile just silently shows a bigger number with no
// sign of which one (if any) actually moved. Skipped on the very first
// render (nothing "changed" yet, there's no earlier value to animate
// from). `displayTotalMinutes` feeds the same hours/minutes formatting
// `totalTimeLabel` used to do directly off the store, so the label
// itself counts up too instead of only the two bare-integer tiles.
const displayTotalPlays = ref(0)
const displayDistinctGames = ref(0)
const displayTotalMinutes = ref(0)
const flashTotalPlays = ref(false)
const flashDistinctGames = ref(false)
const flashTotalTime = ref(false)

let totalPlaysFrame: number | undefined
let distinctGamesFrame: number | undefined
let totalMinutesFrame: number | undefined
let totalPlaysFlashTimer: ReturnType<typeof setTimeout> | undefined
let distinctGamesFlashTimer: ReturnType<typeof setTimeout> | undefined
let totalTimeFlashTimer: ReturnType<typeof setTimeout> | undefined

watch(
  () => plays.stats?.total_plays,
  (value, previous) => {
    if (value === undefined) return
    if (previous === undefined || previous === value) {
      displayTotalPlays.value = value
      return
    }

    if (totalPlaysFrame !== undefined) cancelAnimationFrame(totalPlaysFrame)
    const start = performance.now()
    const from = previous
    const tick = (now: number) => {
      const progress = Math.min(1, (now - start) / 400)
      displayTotalPlays.value = Math.round(from + (value - from) * progress)
      totalPlaysFrame = progress < 1 ? requestAnimationFrame(tick) : undefined
    }
    totalPlaysFrame = requestAnimationFrame(tick)

    clearTimeout(totalPlaysFlashTimer)
    flashTotalPlays.value = false
    requestAnimationFrame(() => {
      flashTotalPlays.value = true
      totalPlaysFlashTimer = setTimeout(() => {
        flashTotalPlays.value = false
      }, 700)
    })
  },
  { immediate: true },
)

watch(
  () => plays.stats?.distinct_games,
  (value, previous) => {
    if (value === undefined) return
    if (previous === undefined || previous === value) {
      displayDistinctGames.value = value
      return
    }

    if (distinctGamesFrame !== undefined) cancelAnimationFrame(distinctGamesFrame)
    const start = performance.now()
    const from = previous
    const tick = (now: number) => {
      const progress = Math.min(1, (now - start) / 400)
      displayDistinctGames.value = Math.round(from + (value - from) * progress)
      distinctGamesFrame = progress < 1 ? requestAnimationFrame(tick) : undefined
    }
    distinctGamesFrame = requestAnimationFrame(tick)

    clearTimeout(distinctGamesFlashTimer)
    flashDistinctGames.value = false
    requestAnimationFrame(() => {
      flashDistinctGames.value = true
      distinctGamesFlashTimer = setTimeout(() => {
        flashDistinctGames.value = false
      }, 700)
    })
  },
  { immediate: true },
)

watch(
  () => plays.stats?.total_minutes,
  (value, previous) => {
    if (value === undefined) return
    if (previous === undefined || previous === value) {
      displayTotalMinutes.value = value
      return
    }

    if (totalMinutesFrame !== undefined) cancelAnimationFrame(totalMinutesFrame)
    const start = performance.now()
    const from = previous
    const tick = (now: number) => {
      const progress = Math.min(1, (now - start) / 400)
      displayTotalMinutes.value = from + (value - from) * progress
      totalMinutesFrame = progress < 1 ? requestAnimationFrame(tick) : undefined
    }
    totalMinutesFrame = requestAnimationFrame(tick)

    clearTimeout(totalTimeFlashTimer)
    flashTotalTime.value = false
    requestAnimationFrame(() => {
      flashTotalTime.value = true
      totalTimeFlashTimer = setTimeout(() => {
        flashTotalTime.value = false
      }, 700)
    })
  },
  { immediate: true },
)

const totalTimeLabel = computed(() => {
  const stats = plays.stats
  if (!stats || stats.duration_known_plays === 0) {
    return t('plays.statsNoDuration')
  }

  return formatDuration(displayTotalMinutes.value, t)
})

// Lista agrupada por mes ("septiembre de 2026") y, en cada partida, solo el
// día de la semana y el número ("mar 1"): el mes ya va en la cabecera.
const playGroups = computed(() =>
  groupPlaysByMonth(plays.entries, plays.currentPage < plays.lastPage),
)
const monthFormatter = computed(
  () => new Intl.DateTimeFormat(getLocale(), { month: 'long', year: 'numeric' }),
)
const dayFormatter = computed(
  () => new Intl.DateTimeFormat(getLocale(), { weekday: 'short', day: 'numeric' }),
)

function monthLabel(key: string): string {
  return monthFormatter.value.format(playDate(`${key}-01`))
}

function dayLabel(playedAt: string): string {
  return dayFormatter.value.format(playDate(playedAt))
}

function monthTotal(group: PlayMonthGroup): string {
  const count = t('plays.monthCount', { count: group.count }, group.count)
  return group.minutes > 0 ? `${count} · ${formatDuration(group.minutes, t)}` : count
}

onUnmounted(() => {
  if (totalPlaysFrame !== undefined) cancelAnimationFrame(totalPlaysFrame)
  if (distinctGamesFrame !== undefined) cancelAnimationFrame(distinctGamesFrame)
  if (totalMinutesFrame !== undefined) cancelAnimationFrame(totalMinutesFrame)
  clearTimeout(totalPlaysFlashTimer)
  clearTimeout(distinctGamesFlashTimer)
  clearTimeout(totalTimeFlashTimer)
})

// Collapsed by default (asked for directly): a top_played entry with a
// breakdown (base + one or more expansions contributing to it) can be
// expanded to show it, one at a time isn't required here - unlike
// detailGame above, there's no reason only one of the (at most 3) rows
// could be open together. An entry with no breakdown has nothing to
// toggle, so its own id never ends up in this set either way.
const expandedTopPlayed = ref(new Set<string>())

function toggleTopPlayedBreakdown(gameId: string) {
  if (expandedTopPlayed.value.has(gameId)) {
    expandedTopPlayed.value.delete(gameId)
  } else {
    expandedTopPlayed.value.add(gameId)
  }

  // Set mutations don't trigger Vue's reactivity on their own - swapping
  // in a new Set (same contents) is what makes the template re-render.
  expandedTopPlayed.value = new Set(expandedTopPlayed.value)
}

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

    <div v-if="plays.stats && plays.stats.top_played.length > 0" class="top-played">
      <h2 class="top-played-title">{{ $t('plays.statsMostPlayed') }}</h2>
      <ol class="top-played-list">
        <li
          v-for="(entry, index) in plays.stats.top_played"
          :key="entry.game.id"
          class="top-played-item"
        >
          <!-- Only the entries with a breakdown (base + one or more
          expansions contributing to the total) are interactive - asked
          for directly, collapsed by default so the list reads as three
          plain rows until there's something to drill into. A plain
          <div> for the other two thirds/rare-case entries: making every
          row a <button> regardless would mean either a fake disabled
          one two thirds of the time, or a real one that does nothing
          when clicked - both worse than just not being interactive. -->
          <component
            :is="entry.breakdown ? 'button' : 'div'"
            :type="entry.breakdown ? 'button' : undefined"
            class="top-played-row"
            :class="{ 'top-played-row-expandable': entry.breakdown }"
            :aria-expanded="entry.breakdown ? expandedTopPlayed.has(entry.game.id) : undefined"
            @click="entry.breakdown && toggleTopPlayedBreakdown(entry.game.id)"
          >
            <span class="top-played-rank">{{ index + 1 }}</span>
            <span class="top-played-name">{{ entry.game.name }}</span>
            <span class="top-played-count">
              {{ $t('plays.statsMostPlayedCount', { count: entry.count }, entry.count) }}
            </span>
            <svg
              v-if="entry.breakdown"
              class="top-played-chevron"
              :class="{ 'top-played-chevron-expanded': expandedTopPlayed.has(entry.game.id) }"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              aria-hidden="true"
            >
              <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
            </svg>
          </component>
          <ul
            v-if="entry.breakdown && expandedTopPlayed.has(entry.game.id)"
            class="top-played-breakdown"
          >
            <li
              v-for="item in entry.breakdown"
              :key="item.game.id"
              class="top-played-breakdown-row"
            >
              <span class="top-played-breakdown-name">{{ item.game.name }}</span>
              <span class="top-played-breakdown-count">
                {{ $t('plays.statsMostPlayedCount', { count: item.count }, item.count) }}
              </span>
            </li>
          </ul>
        </li>
      </ol>
    </div>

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

    <!-- Agrupada por mes, como el gráfico de arriba: cada mes con sus partidas
    y su tiempo (ver groupPlaysByMonth). El último mes no enseña totales
    mientras queden páginas, porque podría seguir en la siguiente. -->
    <div v-else class="play-months">
      <section v-for="group in playGroups" :key="group.key" class="play-month">
        <h2 class="play-month-head">
          <span>{{ monthLabel(group.key) }}</span>
          <span v-if="group.complete" class="play-month-total">{{ monthTotal(group) }}</span>
        </h2>
        <TransitionGroup tag="ul" name="play-list" class="play-list">
          <li v-for="play in group.plays" :key="play.id" class="play-row">
            <button
              type="button"
              class="play-cover-button"
              :aria-label="
                $t('common.actionFor', { action: $t('picker.viewDetails'), name: play.game.name })
              "
              :title="$t('picker.viewDetails')"
              @click="detailGame = play.game"
            >
              <img
                v-if="play.game.image_url"
                :src="play.game.image_url"
                alt=""
                class="play-cover"
                loading="lazy"
                decoding="async"
              />
              <img v-else :src="FALLBACK_ICON_URL" alt="" class="play-cover play-cover-fallback" />
            </button>

            <div class="play-info">
              <span class="play-name">{{ play.game.name }}</span>
              <span v-if="play.game.base_game_name" class="play-base-game">
                {{ $t('dashboard.expansionOf', { name: play.game.base_game_name }) }}
              </span>
              <span class="play-meta">
                <time :datetime="play.played_at.slice(0, 10)">{{ dayLabel(play.played_at) }}</time>
                <template v-if="play.quantity > 1"> · ×{{ play.quantity }}</template>
              </span>
            </div>

            <span v-if="play.duration_minutes" class="play-duration">{{
              formatDuration(play.duration_minutes, t)
            }}</span>

            <!-- Las importadas de BGG se cambian allí: aquí volverían a su estado anterior. -->
            <div v-if="play.is_manual && editingPlayId !== play.id" class="play-actions">
              <button
                type="button"
                class="btn"
                :aria-label="
                  $t('common.actionFor', { action: $t('plays.edit'), name: play.game.name })
                "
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
                    action: $t(
                      confirmingDeleteId === play.id ? 'plays.deleteConfirm' : 'plays.delete',
                    ),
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
          </li>
        </TransitionGroup>
      </section>
    </div>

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
  color: var(--color-primary);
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

.top-played {
  margin-bottom: var(--space-4);
}

.top-played-title {
  font-size: 0.9rem;
  color: var(--color-text-muted);
  margin-bottom: var(--space-2);
}

.top-played-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: var(--space-1);
}

/* Background/radius live here rather than on .top-played-row (asked for
directly, once the breakdown list needed to sit inside the same card
instead of floating below it on the bare page background) - .top-played-row
itself is just the primary line's own flex layout now. */
.top-played-item {
  background: var(--color-surface);
  border-radius: var(--radius);
}

/* Rendered as a real <button> for entries with a breakdown (see the
template's :is binding) - the resets below undo the browser's own button
chrome so it still reads as a plain row and not a form control. */
.top-played-row {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  padding: var(--space-1) var(--space-3);
  width: 100%;
  border: none;
  background: none;
  font: inherit;
  color: inherit;
  text-align: left;
  cursor: default;
}

.top-played-row-expandable {
  cursor: pointer;
}

.top-played-row-expandable:hover {
  background: var(--color-surface-hover);
}

.top-played-chevron {
  flex-shrink: 0;
  width: 1rem;
  height: 1rem;
  color: var(--color-text-muted);
  transition: transform 0.15s ease;
}

.top-played-chevron-expanded {
  transform: rotate(180deg);
}

.top-played-rank {
  flex-shrink: 0;
  width: 1rem;
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

.top-played-name {
  font-family: var(--font-display);
  flex: 1;
  min-width: 0;
  font-weight: 500;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.top-played-count {
  flex-shrink: 0;
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

.top-played-breakdown {
  list-style: none;
  margin: 0;
  padding: 0 var(--space-3) var(--space-1);
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.top-played-breakdown-row {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  /* Lines up under .top-played-name, past .top-played-rank's own width
  and gap, so the breakdown reads as nested under the game it belongs
  to rather than starting flush with the row above it. */
  padding-left: calc(1rem + var(--space-3));
  color: var(--color-text-muted);
  font-size: 0.78rem;
}

.top-played-breakdown-name {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.top-played-breakdown-count {
  flex-shrink: 0;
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

.play-list {
  list-style: none;
  margin: 0 0 var(--space-4);
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

/* Rows fading/sliding in (a fresh search, a "cargar más" page landing)
   and out (search narrowing the list) instead of cutting - a plain
   flex column, so (unlike the collection grid's CSS-grid version of
   this same fix) the usual TransitionGroup `position: absolute` leave
   trick works fine here for a smooth reflow. */
.play-list-enter-active {
  animation: play-list-in 0.3s ease;
}

@keyframes play-list-in {
  from {
    opacity: 0;
    transform: translateY(-6px);
  }
}

.play-list-leave-active {
  transition:
    opacity 0.2s ease,
    transform 0.2s ease;
  position: absolute;
}

.play-list-leave-to {
  opacity: 0;
  transform: translateX(10px);
}

.play-list-move {
  transition: transform 0.3s ease;
}

@media (prefers-reduced-motion: reduce) {
  .play-list-enter-active,
  .play-list-leave-active,
  .play-list-move {
    animation: none;
    transition: none;
  }

  .play-list-leave-to {
    transform: none;
  }
}

.play-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-3);
  padding: var(--space-2) var(--space-3);
  background: var(--color-surface);
  border-radius: var(--radius);
  transition: background-color 0.15s ease;
}

.play-row:hover {
  background: var(--color-surface-hover);
}

.play-months {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
  margin-bottom: var(--space-4);
}

.play-month-head {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: var(--space-3);
  margin: 0 0 var(--space-2);
  font-family: var(--font-display);
  font-size: 0.78rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--color-text-muted);
}

.play-month-total {
  font-family: var(--font-sans);
  font-weight: 600;
  letter-spacing: 0;
  text-transform: none;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.play-months .play-list {
  margin-bottom: 0;
}

/* La duración a la derecha de cada fila, en el color de la marca, para que
las partidas largas se vean sin leer cada línea. */
.play-duration {
  margin-left: auto;
  flex-shrink: 0;
  font-size: 0.85rem;
  font-weight: 700;
  color: var(--color-primary);
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
/* No border/background/padding of its own beyond resetting the button
defaults - visually this should read as just the cover image sitting in
the row, same as before it became clickable, not as a distinct button. */
.play-cover-button {
  display: block;
  padding: 0;
  border: none;
  background: none;
  border-radius: var(--radius);
  flex-shrink: 0;
  cursor: pointer;
}

/* 56px (up from 40px, asked for directly) - same size already used for
compact-mode covers elsewhere in the app (GameCard.vue), rather than a
number picked just for this row. */
/* display: block is the fix - an <img> is inline by default, so without
this it sits on its container's own text baseline, leaving a ~6px
descender gap below it (the classic "mystery space under an image"
CSS quirk) - .play-cover-button ended up 62px tall instead of the
image's real 56px because of it, which is what read as extra padding
specifically below the cover in each row. */
.play-cover {
  display: block;
  width: 56px;
  height: 56px;
  object-fit: cover;
  border-radius: var(--radius-sm);
  flex-shrink: 0;
  transition:
    transform 0.15s ease,
    box-shadow 0.15s ease;
}

/* Same "this is clickable" language as GameCard's own hover (lift +
--shadow-card-hover), scaled down to fit a 56px thumbnail instead of a
full card - an outline ring at this size read as noisy rather than
inviting, a scale-up plus the shared shadow token reads the same way
without it. */
.play-cover-button:hover .play-cover {
  transform: scale(1.08);
  box-shadow: var(--shadow-card-hover);
}

.play-cover-fallback {
  object-fit: contain;
  padding: var(--space-1);
  opacity: 0.4;
  background: var(--color-surface-hover);
}

.play-info {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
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

.play-name {
  font-family: var(--font-display);
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* Text, not a second cover image next to the expansion's own one (asked
for directly, weighed against duplicating an image in a list that can
run to thousands of rows) - same "Expansión de {name}" wording the
collection/picker grids already use for the same relationship, just as
a plain muted line here instead of a colored badge, to match this
list's own denser row style. */
.play-base-game {
  color: var(--color-text-muted);
  font-size: 0.75rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.play-meta {
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

.load-more {
  display: block;
  margin: 0 auto;
}

@media (prefers-reduced-motion: reduce) {
  .play-row,
  .play-cover {
    transition: none;
  }

  .play-cover-button:hover .play-cover {
    transform: none;
  }
}
</style>
