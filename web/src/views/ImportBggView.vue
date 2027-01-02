<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { storeToRefs } from 'pinia'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useBggImportStore } from '@/stores/bggImport'
import { useGamesStore, type BggCsvImportResult } from '@/stores/games'
import { usePlaysStore, type PlaysImportResult } from '@/stores/plays'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import { useFeedback } from '@/composables/useFeedback'
import { requestErrorMessage } from '@/lib/errors'

const auth = useAuthStore()
const games = useGamesStore()
const plays = usePlaysStore()
const { t } = useI18n()
const route = useRoute()
const feedback = useFeedback()

const method = ref<'username' | 'csv' | 'plays'>(route.query.tab === 'plays' ? 'plays' : 'username')

// Prefilled from the profile's own saved bgg_username (asked for directly)
// so it doesn't have to be retyped on every visit - still a plain editable/
// clearable local ref, not bound back to the profile in any way.
const username = ref(auth.user?.bgg_username ?? '')
const removeMissing = ref(false)
const submitting = ref(false)

// El sondeo vive en el almacén, no aquí: sigue aunque se salga de esta pantalla (App.vue avisa
// al terminar).
const bggImport = useBggImportStore()
const { phase, importedCount, removedCount, errorMessage } = storeToRefs(bggImport)
bggImport.dismissFinished()

// Termina sin ningún clic de por medio (no pasa por v-press ni por un toast): necesita su propia
// llamada explícita.
watch(phase, (now, before) => {
  if (before !== 'pending') return
  if (now === 'completed') feedback.success()
  else if (now === 'failed') feedback.error()
})

async function onSubmit() {
  submitting.value = true
  await bggImport.start(username.value, removeMissing.value)
  submitting.value = false
}

// CSV import is a separate, independent flow: parsing a file is
// synchronous (no BGG 202-while-queued state to poll), so it only needs
// idle/submitting/done/failed, not the pending/poll machinery above.
const csvFile = ref<File | null>(null)
const csvSubmitting = ref(false)
const csvResult = ref<BggCsvImportResult | null>(null)
const csvErrorMessage = ref<string | null>(null)

function onCsvFileChange(event: Event) {
  csvFile.value = (event.target as HTMLInputElement).files?.[0] ?? null
}

async function onCsvSubmit() {
  if (!csvFile.value) {
    return
  }

  csvSubmitting.value = true
  csvErrorMessage.value = null

  try {
    csvResult.value = await games.importBggCsv(csvFile.value)
    games.fetchAll({ changed: true })
  } catch (err) {
    csvErrorMessage.value = requestErrorMessage(err, t('importBgg.csvGenericError'))
  } finally {
    csvSubmitting.value = false
  }
}

// Plays import is synchronous too (same reasoning as CSV above - /plays
// has no BGG-side async export step to poll), just driven by a username
// like the collection tab instead of a file. Prefilled the same way as
// that tab's own username ref, see its comment.
const playsUsername = ref(auth.user?.bgg_username ?? '')
const playsFull = ref(false)
const playsSubmitting = ref(false)
const playsResult = ref<PlaysImportResult | null>(null)
const playsErrorMessage = ref<string | null>(null)

async function onPlaysSubmit() {
  playsSubmitting.value = true
  playsErrorMessage.value = null

  try {
    playsResult.value = await plays.importPlays(playsUsername.value, playsFull.value)
    // Both, not just the page - PlaysView's own stats bar reads
    // `plays.stats` independently of `plays.entries`, and its mount guard
    // only refetches stats when null, so without this an import started
    // from here left the list fresh but the totals/top-3 stale until an
    // unrelated full reload (found via a caching audit, not reported
    // directly).
    await Promise.all([plays.fetchPage(1), plays.fetchStats()])
  } catch (err) {
    playsErrorMessage.value = requestErrorMessage(err, t('importBgg.playsGenericError'))
  } finally {
    playsSubmitting.value = false
  }
}

// In-app navigation never actually interrupts either import (the request
// keeps running regardless of which view is rendered, and the CSV side is
// wrapped in one DB transaction so it's all-or-nothing anyway) - the real
// risk is closing the tab or reloading mid-request, which genuinely aborts
// it. Warn only for that.
const isImporting = computed(() => csvSubmitting.value || playsSubmitting.value)

function warnBeforeUnload(event: BeforeUnloadEvent) {
  if (isImporting.value) {
    event.preventDefault()
    event.returnValue = ''
  }
}

onMounted(() => {
  window.addEventListener('beforeunload', warnBeforeUnload)
})

onUnmounted(() => {
  window.removeEventListener('beforeunload', warnBeforeUnload)
})

onMounted(() => bggImport.resume())
</script>

<template>
  <div class="import-bgg">
    <div class="card">
      <h1>{{ $t('importBgg.title') }}</h1>

      <div class="method-tabs" role="tablist">
        <button
          type="button"
          role="tab"
          :aria-selected="method === 'username'"
          :class="['method-tab', { active: method === 'username' }]"
          @click="method = 'username'"
        >
          {{ $t('importBgg.tabUsername') }}
        </button>
        <button
          type="button"
          role="tab"
          :aria-selected="method === 'csv'"
          :class="['method-tab', { active: method === 'csv' }]"
          @click="method = 'csv'"
        >
          {{ $t('importBgg.tabCsv') }}
        </button>
        <button
          type="button"
          role="tab"
          :aria-selected="method === 'plays'"
          :class="['method-tab', { active: method === 'plays' }]"
          @click="method = 'plays'"
        >
          {{ $t('importBgg.tabPlays') }}
        </button>
      </div>

      <template v-if="method === 'username'">
        <form v-if="phase === 'idle' || phase === 'failed'" class="form" @submit.prevent="onSubmit">
          <p class="hint">{{ $t('importBgg.usernameHint') }}</p>

          <div>
            <label for="bgg_username">{{ $t('importBgg.username') }}</label>
            <input
              id="bgg_username"
              v-model="username"
              type="text"
              required
              :disabled="submitting"
            />
          </div>

          <label class="plays-full-label">
            <input
              id="remove_missing"
              v-model="removeMissing"
              type="checkbox"
              :disabled="submitting"
            />
            {{ $t('importBgg.removeMissingLabel') }}
          </label>
          <p class="hint">{{ $t('importBgg.removeMissingHint') }}</p>

          <p v-if="phase === 'failed'" role="alert" class="alert alert-error">
            {{ errorMessage ?? $t('importBgg.genericFailedError') }}
          </p>

          <button v-press type="submit" class="btn btn-primary" :disabled="submitting">
            {{ $t('importBgg.submit') }}
          </button>
        </form>

        <div v-else-if="phase === 'pending'" role="status" class="status-block">
          <LoadingSpinner :size="36" />
          <p>
            {{ $t('importBgg.pending') }}
          </p>
          <p class="alert alert-info">{{ $t('importBgg.canLeavePage') }}</p>
        </div>

        <div v-else-if="phase === 'completed'" role="status" class="status-block">
          <p>{{ $t('importBgg.completed', { count: importedCount }) }}</p>
          <p v-if="removedCount">
            {{ $t('importBgg.removedMissing', { count: removedCount }, removedCount) }}
          </p>
          <RouterLink :to="{ name: 'dashboard' }" class="btn btn-primary">{{
            $t('importBgg.viewCollection')
          }}</RouterLink>
        </div>
      </template>

      <template v-else-if="method === 'csv'">
        <form v-if="!csvResult" class="form" @submit.prevent="onCsvSubmit">
          <p class="hint">{{ $t('importBgg.csvHint') }}</p>
          <p class="hint">{{ $t('importBgg.readOnlyNotice') }}</p>

          <div>
            <label for="csv_file">{{ $t('importBgg.csvFile') }}</label>
            <input
              id="csv_file"
              type="file"
              accept=".csv,text/csv"
              required
              :disabled="csvSubmitting"
              @change="onCsvFileChange"
            />
          </div>

          <p v-if="csvErrorMessage" role="alert" class="alert alert-error">
            {{ csvErrorMessage }}
          </p>

          <p v-if="csvSubmitting" class="alert alert-info csv-submitting">
            <LoadingSpinner :size="28" />
            {{ $t('importBgg.dontCloseTab') }}
          </p>

          <button
            v-press
            type="submit"
            class="btn btn-primary"
            :disabled="csvSubmitting || !csvFile"
          >
            {{ csvSubmitting ? $t('importBgg.csvSubmitting') : $t('importBgg.csvSubmit') }}
          </button>
        </form>

        <div v-else role="status" class="status-block">
          <p>
            {{
              csvResult.skipped_expansions_count > 0
                ? $t('importBgg.csvCompletedWithSkipped', {
                    count: csvResult.imported_count,
                    skipped: csvResult.skipped_expansions_count,
                  })
                : $t('importBgg.csvCompleted', { count: csvResult.imported_count })
            }}
          </p>

          <div v-if="csvResult.warnings.length" class="warnings">
            <p class="warnings-title">{{ $t('importBgg.csvWarningsTitle') }}</p>
            <ul>
              <li v-for="warning in csvResult.warnings" :key="warning">{{ warning }}</li>
            </ul>
          </div>

          <RouterLink :to="{ name: 'dashboard' }" class="btn btn-primary">{{
            $t('importBgg.viewCollection')
          }}</RouterLink>
        </div>
      </template>

      <template v-else>
        <form v-if="!playsResult" class="form" @submit.prevent="onPlaysSubmit">
          <p class="hint">{{ $t('importBgg.playsHint') }}</p>

          <div>
            <label for="plays_bgg_username">{{ $t('importBgg.username') }}</label>
            <input
              id="plays_bgg_username"
              v-model="playsUsername"
              type="text"
              required
              :disabled="playsSubmitting"
            />
          </div>

          <label class="plays-full-label">
            <input v-model="playsFull" type="checkbox" :disabled="playsSubmitting" />
            {{ $t('importBgg.playsFullLabel') }}
          </label>
          <p class="hint">{{ $t('importBgg.playsFullHint') }}</p>

          <p v-if="playsErrorMessage" role="alert" class="alert alert-error">
            {{ playsErrorMessage }}
          </p>

          <p v-if="playsSubmitting" class="alert alert-info csv-submitting">
            <LoadingSpinner :size="28" />
            {{ $t('importBgg.dontCloseTab') }}
          </p>

          <button
            v-press
            type="submit"
            class="btn btn-primary"
            :disabled="playsSubmitting || !playsUsername"
          >
            {{ playsSubmitting ? $t('importBgg.playsSubmitting') : $t('importBgg.playsSubmit') }}
          </button>
        </form>

        <div v-else role="status" class="status-block">
          <p>
            {{
              $t(
                'importBgg.playsCompleted',
                { count: playsResult.imported_count },
                playsResult.imported_count,
              )
            }}
          </p>
          <p v-if="playsResult.removed_count">
            {{
              $t(
                'importBgg.playsRemoved',
                { count: playsResult.removed_count },
                playsResult.removed_count,
              )
            }}
          </p>
          <p v-if="playsResult.complete === false" class="alert alert-info">
            {{ $t('importBgg.playsIncomplete') }}
          </p>
          <RouterLink :to="{ name: 'plays' }" class="btn btn-primary">{{
            $t('importBgg.viewPlays')
          }}</RouterLink>
        </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.import-bgg {
  max-width: 440px;
  margin: 0 auto;
}

h1 {
  margin-bottom: var(--space-4);
}

.method-tabs {
  display: flex;
  gap: var(--space-2);
  margin-bottom: var(--space-4);
  border-bottom: 1px solid var(--color-border-strong);
}

.method-tab {
  padding: var(--space-2) var(--space-3);
  border: none;
  background: none;
  color: var(--color-text-muted);
  border-bottom: 2px solid transparent;
  margin-bottom: -1px;
}

.method-tab.active {
  color: var(--color-heading);
  border-bottom-color: var(--color-primary);
  font-weight: 500;
}

.hint {
  color: var(--color-text-muted);
  font-size: 0.9rem;
  margin-bottom: var(--space-2);
}

.plays-full-label {
  display: flex;
  align-items: center;
  gap: var(--space-2);
}

/* The global input { width: 100% } rule (meant for text inputs) is
normally countered by a fieldset-scoped override elsewhere in the app -
this checkbox isn't inside a fieldset, so without this it stretches to
the full row width instead of its own natural checkbox size. */
.plays-full-label input[type='checkbox'] {
  width: auto;
  flex-shrink: 0;
}

.status-block {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
  align-items: center;
  text-align: center;
  color: var(--color-text-muted);
}

.csv-submitting {
  display: flex;
  align-items: center;
  gap: var(--space-2);
}

.warnings {
  font-size: 0.85rem;
}

.warnings-title {
  font-weight: 500;
  margin-bottom: var(--space-1);
}

.warnings ul {
  margin: 0;
  padding-left: var(--space-4);
}
</style>
