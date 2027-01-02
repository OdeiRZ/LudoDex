import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ExportDataCard from '@/components/ExportDataCard.vue'
import { downloadFile, todayIso } from '@/lib/download'
import { useAuthStore } from '@/stores/auth'
import { useGamesStore } from '@/stores/games'
import { useToastStore } from '@/stores/toast'
import { makeEntry } from '@/stores/__tests__/gameFixtures'
import { i18n } from '@/i18n'

vi.mock('@/lib/download', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/download')>()),
  downloadFile: vi.fn(),
}))

function mountCard() {
  return mount(ExportDataCard, { global: { plugins: [i18n] } })
}

describe('ExportDataCard', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.mocked(downloadFile).mockReset()
  })

  it('downloads the collection, in alphabetical order, as CSV', async () => {
    const games = useGamesStore()
    games.loaded = true
    games.collection = [makeEntry({ name: 'Root' }), makeEntry({ name: 'Catan' })]

    await mountCard().findAll('button')[0].trigger('click')
    await flushPromises()

    const [name, content] = vi.mocked(downloadFile).mock.calls[0]
    expect(name).toBe(`ludodex-coleccion-${todayIso()}.csv`)
    expect(content.split('\r\n').map((row) => row.split(';')[0])).toEqual([
      '\uFEFFNombre',
      'Catan',
      'Root',
      '',
    ])
  })

  it('does not download an empty file when the collection cannot be loaded', async () => {
    vi.spyOn(useGamesStore(), 'fetchAll').mockResolvedValue()

    await mountCard().findAll('button')[0].trigger('click')
    await flushPromises()

    expect(downloadFile).not.toHaveBeenCalled()
    expect(useToastStore().type).toBe('error')
  })

  it('downloads everything the account stores as JSON', async () => {
    vi.spyOn(useAuthStore(), 'exportData').mockResolvedValue({ account: { name: 'Ana' } })

    await mountCard().findAll('button')[1].trigger('click')
    await flushPromises()

    const [name, content] = vi.mocked(downloadFile).mock.calls[0]
    expect(name).toBe(`ludodex-mis-datos-${todayIso()}.json`)
    expect(JSON.parse(content)).toEqual({ account: { name: 'Ana' } })
  })
})
