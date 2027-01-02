import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import BggSearch from '@/components/BggSearch.vue'
import { useGamesStore, type BggSearchResult } from '@/stores/games'
import { i18n } from '@/i18n'

const catan: BggSearchResult = {
  bgg_id: 13,
  name: 'Catan',
  year_published: 1995,
  is_expansion: false,
}

function mountSearch() {
  return mount(BggSearch, { global: { plugins: [i18n] } })
}

describe('BggSearch', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('searches with Enter without submitting the form around it, and picks a result', async () => {
    const search = vi
      .spyOn(useGamesStore(), 'searchBggGames')
      .mockResolvedValue([
        catan,
        { bgg_id: 926, name: 'Catan: Navegantes', year_published: null, is_expansion: true },
      ])
    const wrapper = mountSearch()
    await wrapper.find('input').setValue(' catan ')

    await wrapper.find('input').trigger('keydown', { key: 'Enter' })
    await flushPromises()

    expect(search).toHaveBeenCalledWith('catan', expect.any(AbortSignal))
    const results = wrapper.findAll('.bgg-result')
    expect(results.map((result) => result.text())).toEqual([
      'Catan1995',
      'Catan: NavegantesExpansión',
    ])

    await results[0].trigger('click')
    expect(wrapper.emitted('pick')).toEqual([[13]])
    expect(wrapper.find('.bgg-result').exists()).toBe(false)
  })

  it('says so when nothing matches, and shows why when BGG does not answer', async () => {
    const search = vi.spyOn(useGamesStore(), 'searchBggGames').mockResolvedValueOnce([])
    const wrapper = mountSearch()
    await wrapper.find('input').setValue('zzz')
    await wrapper.find('button').trigger('click')
    await flushPromises()
    expect(wrapper.find('[role="status"]').text()).toContain('BGG no encuentra')

    search.mockRejectedValueOnce(new Error('fallo'))
    await wrapper.find('button').trigger('click')
    await flushPromises()
    expect(wrapper.find('[role="alert"]').text()).toBe('No se ha podido buscar en BoardGameGeek.')
  })

  it('ignores the answer of a search replaced by a newer one', async () => {
    let answerFirst: (results: BggSearchResult[]) => void = () => {}
    const search = vi
      .spyOn(useGamesStore(), 'searchBggGames')
      .mockImplementationOnce(() => new Promise((resolve) => (answerFirst = resolve)))
      .mockResolvedValueOnce([catan])
    const wrapper = mountSearch()
    const input = wrapper.find('input')
    await input.setValue('root')
    await input.trigger('keydown', { key: 'Enter' })
    await input.setValue('catan')
    await input.trigger('keydown', { key: 'Enter' })
    await flushPromises()

    answerFirst([])
    await flushPromises()

    expect(search.mock.calls[0][1]?.aborted).toBe(true)
    expect(wrapper.findAll('.bgg-result')).toHaveLength(1)
  })

  it('does not search with a single letter', async () => {
    const search = vi.spyOn(useGamesStore(), 'searchBggGames')
    const wrapper = mountSearch()
    await wrapper.find('input').setValue('c')
    await wrapper.find('input').trigger('keydown', { key: 'Enter' })

    expect(search).not.toHaveBeenCalled()
  })
})
