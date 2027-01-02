<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useGamesStore } from '@/stores/games'
import { useToastStore } from '@/stores/toast'
import { getLocale } from '@/i18n'
import { translateCategory } from '@/i18n/bggCategories'
import { translateMechanic } from '@/i18n/bggMechanics'
import { collectionCsv, downloadFile, todayIso } from '@/lib/download'
import { requestErrorMessage } from '@/lib/errors'
import { sortGames } from '@/lib/gameSort'

const auth = useAuthStore()
const games = useGamesStore()
const toast = useToastStore()
const { t } = useI18n()

const preparing = ref(false)

async function run(action: () => Promise<void>) {
  preparing.value = true
  try {
    await action()
  } catch (err) {
    toast.show(requestErrorMessage(err, t('exportData.error')), 'error')
  } finally {
    preparing.value = false
  }
}

const onExportCsv = () =>
  run(async () => {
    if (!games.loaded) await games.fetchAll()
    // fetchAll() no lanza: sin esto, sin conexión se descargaba un CSV vacío.
    if (!games.loaded) throw new Error('collection not loaded')

    const locale = getLocale()
    const csv = collectionCsv(
      sortGames(games.collection, 'name', 'asc'),
      locale,
      t,
      (value) => translateCategory(value, locale),
      (value) => translateMechanic(value, locale),
    )
    downloadFile(`${t('exportData.csvFilename')}-${todayIso()}.csv`, csv, 'text/csv;charset=utf-8')
  })

const onExportJson = () =>
  run(async () => {
    const data = await auth.exportData()
    downloadFile(
      `${t('exportData.jsonFilename')}-${todayIso()}.json`,
      JSON.stringify(data, null, 2),
      'application/json',
    )
  })
</script>

<template>
  <section class="card">
    <h2>{{ $t('exportData.title') }}</h2>
    <p class="hint">{{ $t('exportData.hint') }}</p>
    <div class="export-actions">
      <button v-press type="button" class="btn" :disabled="preparing" @click="onExportCsv">
        {{ $t('exportData.csv') }}
      </button>
      <button v-press type="button" class="btn" :disabled="preparing" @click="onExportJson">
        {{ $t('exportData.json') }}
      </button>
    </div>
  </section>
</template>

<style scoped>
h2,
.hint {
  margin-bottom: var(--space-4);
}

.hint {
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

.export-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}
</style>
