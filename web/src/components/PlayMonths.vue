<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { Play } from '@/stores/plays'
import { getLocale } from '@/i18n'
import { FALLBACK_ICON_URL } from '@/lib/assets'
import { formatDuration, groupPlaysByMonth, playDate, type PlayMonthGroup } from '@/lib/playFormat'

// La lista de partidas, propias o de un amigo. Lo que se pueda hacer con cada una (editarla,
// borrarla) lo pone quien la usa en `actions`.
const props = defineProps<{ plays: Play[]; hasMore: boolean }>()
defineEmits<{ details: [play: Play] }>()

const { t } = useI18n()

// Lista agrupada por mes ("septiembre de 2026") y, en cada partida, solo el
// día de la semana y el número ("mar 1"): el mes ya va en la cabecera.
const playGroups = computed(() => groupPlaysByMonth(props.plays, props.hasMore))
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
</script>

<template>
  <!-- Agrupada por mes, como el gráfico de arriba: cada mes con sus partidas
    y su tiempo (ver groupPlaysByMonth). El último mes no enseña totales
    mientras queden páginas, porque podría seguir en la siguiente. -->
  <div class="play-months">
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
            @click="$emit('details', play)"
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

          <slot name="actions" :play="play" />
        </li>
      </TransitionGroup>
    </section>
  </div>
</template>

<style scoped>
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
  color: var(--color-primary-hover);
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
