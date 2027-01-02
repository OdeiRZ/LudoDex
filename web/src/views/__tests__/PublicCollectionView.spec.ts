import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import PublicCollectionView from '@/views/PublicCollectionView.vue'
import { pageTitleOverride } from '@/composables/usePageTitle'
import { apiClient } from '@/lib/api'
import { makeGame } from '@/stores/__tests__/gameFixtures'
import { i18n } from '@/i18n'

vi.mock('@/lib/api', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/api')>()),
  apiClient: { get: vi.fn() },
}))

async function mountPublic() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/c/:token', component: PublicCollectionView }],
  })
  await router.push('/c/abc')
  const wrapper = mount(PublicCollectionView, { global: { plugins: [router, i18n] } })
  await flushPromises()
  return wrapper
}

const collection = {
  owner_name: 'Ana',
  expires_at: null,
  games: [
    makeGame({ id: 'catan', name: 'Catan', min_players: 3, max_players: 4 }),
    makeGame({
      id: 'plus',
      name: 'Catan 5-6',
      base_game_id: 'catan',
      min_players: 5,
      max_players: 6,
    }),
    makeGame({ id: 'duel', name: 'Duel', min_players: 2, max_players: 2 }),
  ],
}

describe('PublicCollectionView', () => {
  beforeEach(() => vi.mocked(apiClient.get).mockReset())

  it('lists the base games with the owner in the heading and in the page title', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: collection } })
    const wrapper = await mountPublic()

    expect(apiClient.get).toHaveBeenCalledWith('/public/collections/abc')
    expect(wrapper.find('h1').text()).toBe('Colección de Ana')
    expect(wrapper.findAll('.games h2').map((h2) => h2.text())).toEqual(['Catan', 'Duel'])
    expect(pageTitleOverride.value).toBe('Colección de Ana')

    wrapper.unmount()
    expect(pageTitleOverride.value).toBeNull()
  })

  it('counts an expansion that adds players towards its base game', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: collection } })
    const wrapper = await mountPublic()

    await wrapper.find('.players').setValue(6)
    expect(wrapper.findAll('.games h2').map((h2) => h2.text())).toEqual(['Catan'])
  })

  it('tells a dead link apart from a failed request, which can be retried', async () => {
    vi.mocked(apiClient.get).mockRejectedValueOnce({
      isAxiosError: true,
      response: { status: 404 },
    })
    expect((await mountPublic()).find('[data-testid="public-not-found"]').exists()).toBe(true)

    vi.mocked(apiClient.get).mockRejectedValueOnce(new Error('red'))
    const wrapper = await mountPublic()
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: collection } })
    await wrapper.find('[role="alert"] button').trigger('click')
    await flushPromises()
    expect(wrapper.find('h1').text()).toBe('Colección de Ana')
  })
})
