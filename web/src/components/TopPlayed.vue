<script setup lang="ts">
import { ref } from 'vue'
import type { PlaysStats } from '@/stores/plays'

// Los juegos más jugados, propios o de un amigo.
defineProps<{ entries: PlaysStats['top_played'] }>()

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
</script>

<template>
  <div class="top-played">
    <h2 class="top-played-title">{{ $t('plays.statsMostPlayed') }}</h2>
    <ol class="top-played-list">
      <li v-for="(entry, index) in entries" :key="entry.game.id" class="top-played-item">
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
          <li v-for="item in entry.breakdown" :key="item.game.id" class="top-played-breakdown-row">
            <span class="top-played-breakdown-name">{{ item.game.name }}</span>
            <span class="top-played-breakdown-count">
              {{ $t('plays.statsMostPlayedCount', { count: item.count }, item.count) }}
            </span>
          </li>
        </ul>
      </li>
    </ol>
  </div>
</template>

<style scoped>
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
</style>
