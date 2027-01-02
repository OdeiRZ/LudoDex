import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { AxiosError } from 'axios'
import { createPinia, setActivePinia } from 'pinia'
import PlayForm from '@/components/PlayForm.vue'
import { useGamesStore } from '@/stores/games'
import { usePlaysStore, type Play } from '@/stores/plays'
import { useToastStore } from '@/stores/toast'
import { todayIso } from '@/lib/download'
import { makeEntry } from '@/stores/__tests__/gameFixtures'
import { i18n } from '@/i18n'

function mountForm(props: InstanceType<typeof PlayForm>['$props'] = {}) {
  return mount(PlayForm, { props, global: { plugins: [i18n] } })
}

describe('PlayForm', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('logs a play of the given game today, once and without duration by default', async () => {
    const create = vi.spyOn(usePlaysStore(), 'createPlay').mockResolvedValue()
    const wrapper = mountForm({ gameId: 'g1' })
    expect(wrapper.find('select').exists()).toBe(false)

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(create).toHaveBeenCalledWith('g1', {
      played_at: todayIso(),
      quantity: 1,
      duration_minutes: null,
    })
    expect(wrapper.emitted('saved')).toHaveLength(1)
    expect(useToastStore().message).toBe('Partida apuntada.')
  })

  it('lets you choose the game, in alphabetical order, when none is given', async () => {
    const create = vi.spyOn(usePlaysStore(), 'createPlay').mockResolvedValue()
    useGamesStore().collection = [
      makeEntry({ id: 'g2', name: 'Root' }),
      makeEntry({ id: 'g1', name: 'Catan' }),
    ]
    const wrapper = mountForm()

    expect(wrapper.findAll('option').map((option) => option.text())).toEqual([
      'Elige un juego',
      'Catan',
      'Root',
    ])

    await wrapper.find('select').setValue('g2')
    await wrapper.findAll('input[type="number"]')[0].setValue(2)
    await wrapper.findAll('input[type="number"]')[1].setValue(90)
    await wrapper.find('form').trigger('submit')

    expect(create).toHaveBeenCalledWith(
      'g2',
      expect.objectContaining({ quantity: 2, duration_minutes: 90 }),
    )
  })

  it('edits an existing play, and clearing the minutes removes them', async () => {
    const update = vi.spyOn(usePlaysStore(), 'updatePlay').mockResolvedValue()
    const play = {
      id: 'p1',
      played_at: '2026-12-01T00:00:00.000000Z',
      quantity: 3,
      duration_minutes: 45,
      is_manual: true,
      game: { id: 'g1', name: 'Catan' },
    } as Play
    const wrapper = mountForm({ play })

    expect((wrapper.find('input[type="date"]').element as HTMLInputElement).value).toBe(
      '2026-12-01',
    )
    await wrapper.findAll('input[type="number"]')[1].setValue('')
    await wrapper.find('form').trigger('submit')

    expect(update).toHaveBeenCalledWith('p1', {
      played_at: '2026-12-01',
      quantity: 3,
      duration_minutes: null,
    })
  })

  it('takes the focus when it opens and gives it back when it closes', async () => {
    const opener = document.createElement('button')
    document.body.append(opener)
    opener.focus()

    const wrapper = mount(PlayForm, {
      props: { gameId: 'g1' },
      global: { plugins: [i18n] },
      attachTo: document.body,
    })
    expect(document.activeElement).toBe(wrapper.element)

    wrapper.unmount()
    await flushPromises()
    expect(document.activeElement).toBe(opener)
    opener.remove()
  })

  it('says so when there is no game in the collection to choose from', async () => {
    const games = useGamesStore()
    games.collection = []
    games.loaded = true

    const wrapper = mount(PlayForm, { global: { plugins: [i18n] } })
    expect(wrapper.find('.play-form-game [role="status"]').text()).toBe(
      i18n.global.t('playForm.noGames'),
    )
  })

  it('keeps the form open and shows why when the API rejects it', async () => {
    vi.spyOn(usePlaysStore(), 'createPlay').mockRejectedValue(
      new AxiosError('422', undefined, undefined, undefined, {
        status: 422,
        data: { message: 'La fecha no puede ser futura.' },
      } as never),
    )
    const wrapper = mountForm({ gameId: 'g1' })

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('[role="alert"]').text()).toBe('La fecha no puede ser futura.')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })
})
