import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { AxiosError } from 'axios'
import { createPinia, setActivePinia } from 'pinia'
import GameDetailModal from '@/components/GameDetailModal.vue'
import { useGamesStore } from '@/stores/games'
import { makeGame, makeEntry } from '@/stores/__tests__/gameFixtures'
import { i18n, setLocale } from '@/i18n'

function mountModal(game: ReturnType<typeof makeGame>) {
  return mount(GameDetailModal, {
    props: { game },
    global: { plugins: [i18n] },
  })
}

describe('GameDetailModal', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  afterEach(() => {
    setLocale('es')
  })

  it('shows the empty state when the game has no description at all', () => {
    const wrapper = mountModal(makeGame({ description: null }))

    expect(wrapper.find('.modal-description-empty').exists()).toBe(true)
    expect(wrapper.find('.modal-description').exists()).toBe(false)
    expect(wrapper.find('.modal-translate').exists()).toBe(false)
  })

  it('shows the English text with an "EN" badge and a translate button when untranslated', () => {
    const wrapper = mountModal(
      makeGame({ description: 'A game about trade.', description_es: null }),
    )

    expect(wrapper.find('.modal-description').text()).toContain('A game about trade.')
    expect(wrapper.find('.badge-en').exists()).toBe(true)
    expect(wrapper.find('.modal-translate').exists()).toBe(true)
  })

  it('hides the "EN" badge and translate button when the app itself is set to English', () => {
    setLocale('en')

    const wrapper = mountModal(
      makeGame({ description: 'A game about trade.', description_es: null }),
    )

    expect(wrapper.find('.modal-description').text()).toContain('A game about trade.')
    expect(wrapper.find('.badge-en').exists()).toBe(false)
    expect(wrapper.find('.modal-translate').exists()).toBe(false)
  })

  it('shows the English original, not the Spanish translation, when the app is set to English', () => {
    setLocale('en')

    const wrapper = mountModal(
      makeGame({ description: 'A game about trade.', description_es: 'Un juego de comercio.' }),
    )

    expect(wrapper.find('.modal-description').text()).toBe('A game about trade.')
  })

  it('prefers the Spanish text and hides the badge/button once translated', () => {
    const wrapper = mountModal(
      makeGame({ description: 'A game about trade.', description_es: 'Un juego de comercio.' }),
    )

    expect(wrapper.find('.modal-description').text()).toBe('Un juego de comercio.')
    expect(wrapper.find('.badge-en').exists()).toBe(false)
    expect(wrapper.find('.modal-translate').exists()).toBe(false)
  })

  it('calls the store action and reflects the result once the translate button is clicked', async () => {
    // Sourced from the store's own reactive collection (rather than a
    // standalone makeGame() object) so a mutation on the same object
    // reference this test makes below is actually observable the same
    // way it would be for real - PickerView always passes an entry
    // straight out of games.collection, never a disconnected copy.
    const games = useGamesStore()
    games.collection = [
      makeEntry({ id: 'g1', description: 'A game about trade.', description_es: null }),
    ]
    const entry = games.collection[0]
    const wrapper = mountModal(entry.game)
    vi.spyOn(games, 'translateDescription').mockImplementation(async () => {
      entry.game.description_es = 'Un juego de comercio.'
      return 'Un juego de comercio.'
    })

    await wrapper.find('.modal-translate').trigger('click')
    await flushPromises()

    expect(games.translateDescription).toHaveBeenCalledWith('g1')
    expect(wrapper.find('.modal-description').text()).toBe('Un juego de comercio.')
    expect(wrapper.find('.modal-translate').exists()).toBe(false)
  })

  it("emits translated with the result, for callers whose own list isn't covered by the games.collection side effect", async () => {
    // A plain object, deliberately NOT part of games.collection - this is
    // what Partidas' own play.game looks like, since it's never added to
    // that store. Before this was fixed, the translation only ever
    // reached games.collection entries, so reopening this same object's
    // modal later (e.g. PlaysView keeping it in its own plays.entries
    // array) kept showing English despite the DB already having saved
    // the Spanish text - PlaysView listens for this event to update its
    // own entry instead (see its own test for that part).
    const standaloneGame = makeGame({
      id: 'g1',
      description: 'A game about trade.',
      description_es: null,
    })
    const wrapper = mountModal(standaloneGame)
    const games = useGamesStore()
    vi.spyOn(games, 'translateDescription').mockResolvedValue('Un juego de comercio.')

    await wrapper.find('.modal-translate').trigger('click')
    await flushPromises()

    expect(wrapper.find('.modal-description').text()).toBe('Un juego de comercio.')
    expect(wrapper.emitted('translated')).toEqual([['Un juego de comercio.']])
  })

  it('shows an error message instead of crashing when the translate request fails', async () => {
    const wrapper = mountModal(
      makeGame({ description: 'A game about trade.', description_es: null }),
    )
    const games = useGamesStore()
    vi.spyOn(games, 'translateDescription').mockRejectedValue(new Error('network error'))

    await wrapper.find('.modal-translate').trigger('click')
    await flushPromises()

    expect(wrapper.find('.modal-translate-error').exists()).toBe(true)
    expect(wrapper.find('.modal-translate').exists()).toBe(true)
  })

  it("shows the server's daily-limit message when the translation is refused with a 429", async () => {
    const wrapper = mountModal(
      makeGame({ description: 'A game about trade.', description_es: null }),
    )
    const games = useGamesStore()
    const limit = new AxiosError('Too Many Requests', '429', undefined, undefined, {
      status: 429,
      data: { message: 'Has llegado al límite de traducciones de sinopsis de hoy.' },
    } as never)
    vi.spyOn(games, 'translateDescription').mockRejectedValue(limit)

    await wrapper.find('.modal-translate').trigger('click')
    await flushPromises()

    expect(wrapper.find('.modal-translate-error').text()).toBe(
      'Has llegado al límite de traducciones de sinopsis de hoy.',
    )
  })

  it('emits close when the close button is clicked', async () => {
    const wrapper = mountModal(makeGame())

    await wrapper.find('.modal-close').trigger('click')

    expect(wrapper.emitted('close')).toHaveLength(1)
  })

  it('emits close when the Escape key is pressed', async () => {
    const wrapper = mountModal(makeGame())

    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await wrapper.vm.$nextTick()

    expect(wrapper.emitted('close')).toHaveLength(1)
  })

  it('emits close when the backdrop (not the panel itself) is clicked', async () => {
    const wrapper = mountModal(makeGame())

    await wrapper.find('.modal-backdrop').trigger('click')

    expect(wrapper.emitted('close')).toHaveLength(1)
  })

  it('does not emit close when clicking inside the panel', async () => {
    const wrapper = mountModal(makeGame())

    await wrapper.find('.modal-panel').trigger('click')

    expect(wrapper.emitted('close')).toBeUndefined()
  })

  it('locks body scroll while open and restores it on close', () => {
    document.body.style.overflow = ''
    const wrapper = mountModal(makeGame())

    expect(document.body.style.overflow).toBe('hidden')

    wrapper.unmount()

    expect(document.body.style.overflow).toBe('')
  })

  it('restores whatever overflow the body already had, not just the default', () => {
    document.body.style.overflow = 'scroll'
    const wrapper = mountModal(makeGame())

    wrapper.unmount()

    expect(document.body.style.overflow).toBe('scroll')
    document.body.style.overflow = ''
  })

  describe('details of the game', () => {
    it('shows what is known of the game, with its tags translated, and skips what is not', () => {
      const wrapper = mountModal(
        makeGame({
          bgg_id: 237182,
          min_players: 2,
          max_players: 4,
          min_playtime_minutes: 60,
          max_playtime_minutes: 90,
          weight: 3.816,
          bgg_rank: 27,
          categories: ['Card Game'],
        }),
      )

      const facts = wrapper.findAll('.fact').map((fact) => fact.text())
      expect(facts).toEqual([
        'Jugadores2–4',
        'Duración60–90 min',
        'Complejidad3,8 de 5',
        'Ranking BGG#27',
      ])
      expect(wrapper.find('.tag-group').text()).toContain('Juego de cartas')
      expect(wrapper.find('a').attributes('href')).toBe(
        'https://boardgamegeek.com/boardgame/237182',
      )
    })

    it('completes a play, which only carries the name, with the data of the collection', () => {
      useGamesStore().collection = [
        makeEntry({ id: 'g1', year_published: 1995 }, 'owned', {
          plays_count: 12,
          last_played_at: '2026-08-03',
        }),
      ]
      const wrapper = mount(GameDetailModal, {
        props: { game: { id: 'g1', name: 'Catan', image_url: null, description: null } },
        global: { plugins: [i18n] },
      })

      expect(wrapper.findAll('.fact').map((fact) => fact.text())).toEqual([
        'Año1995',
        'Partidas12',
        'Última partida3 de agosto de 2026',
      ])
    })

    it('says that an owned game has never been played', () => {
      const entry = makeEntry({ id: 'g1' }, 'owned', { plays_count: 0, last_played_at: null })
      useGamesStore().collection = [entry]

      expect(mountModal(entry.game).text()).toContain('Sin estrenar')
    })

    it('logs a play from here, and Escape closes the form before the dialog', async () => {
      const wrapper = mountModal(makeGame({ id: 'g1' }))

      await wrapper.find('.log-play').trigger('click')
      expect(wrapper.findComponent({ name: 'PlayForm' }).props('gameId')).toBe('g1')

      window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
      await wrapper.vm.$nextTick()
      expect(wrapper.findComponent({ name: 'PlayForm' }).exists()).toBe(false)
      expect(wrapper.emitted('close')).toBeUndefined()

      window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
      expect(wrapper.emitted('close')).toHaveLength(1)
    })
  })

  describe('focus management', () => {
    it('moves focus to the dialog panel itself when it opens', () => {
      const wrapper = mount(GameDetailModal, {
        props: { game: makeGame() },
        global: { plugins: [i18n] },
        attachTo: document.body,
      })

      expect(document.activeElement).toBe(wrapper.find('.modal-panel').element)

      wrapper.unmount()
    })

    it('returns focus to whatever triggered the modal once it closes', () => {
      const trigger = document.createElement('button')
      document.body.appendChild(trigger)
      trigger.focus()

      const wrapper = mount(GameDetailModal, {
        props: { game: makeGame() },
        global: { plugins: [i18n] },
        attachTo: document.body,
      })
      expect(document.activeElement).not.toBe(trigger)

      wrapper.unmount()

      expect(document.activeElement).toBe(trigger)
      trigger.remove()
    })

    it('wraps Tab from the last focusable element back to the first, instead of escaping the dialog', () => {
      const wrapper = mount(GameDetailModal, {
        props: { game: makeGame({ description: 'A game about trade.', description_es: null }) },
        global: { plugins: [i18n] },
        attachTo: document.body,
      })

      const closeButton = wrapper.find('.modal-close').element as HTMLElement
      const translateButton = wrapper.find('.modal-translate').element as HTMLElement
      translateButton.focus()
      expect(document.activeElement).toBe(translateButton)

      window.dispatchEvent(
        new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true }),
      )

      expect(document.activeElement).toBe(closeButton)

      wrapper.unmount()
    })

    it('wraps Shift+Tab from the first focusable element back to the last', () => {
      const wrapper = mount(GameDetailModal, {
        props: { game: makeGame({ description: 'A game about trade.', description_es: null }) },
        global: { plugins: [i18n] },
        attachTo: document.body,
      })

      const closeButton = wrapper.find('.modal-close').element as HTMLElement
      const translateButton = wrapper.find('.modal-translate').element as HTMLElement
      closeButton.focus()
      expect(document.activeElement).toBe(closeButton)

      window.dispatchEvent(
        new KeyboardEvent('keydown', {
          key: 'Tab',
          shiftKey: true,
          bubbles: true,
          cancelable: true,
        }),
      )

      expect(document.activeElement).toBe(translateButton)

      wrapper.unmount()
    })
  })

  describe('lazy description', () => {
    // Las listas ya no traen la sinopsis (era el 55 % de GET /api/games): llega sin
    // `description`, y el modal la pide al abrirse.
    function listGame(overrides = {}) {
      return makeGame({ id: 'g1', description: undefined, description_es: undefined, ...overrides })
    }

    it('fetches the description when it opens on a game that came without one, then shows it', async () => {
      const games = useGamesStore()
      const fetch = vi.spyOn(games, 'fetchDescription').mockResolvedValue({
        description: 'A game about trade.',
        description_es: 'Un juego de comercio.',
      })

      const wrapper = mountModal(listGame())

      expect(wrapper.find('[role="status"]').exists()).toBe(true) // cargando
      await flushPromises()

      expect(fetch).toHaveBeenCalledWith('g1')
      expect(wrapper.find('[role="status"]').exists()).toBe(false)
      expect(wrapper.find('.modal-description').text()).toBe('Un juego de comercio.')
    })

    it('offers the translate button when the fetched description has no Spanish version yet', async () => {
      const games = useGamesStore()
      vi.spyOn(games, 'fetchDescription').mockResolvedValue({
        description: 'A game about trade.',
        description_es: null,
      })

      const wrapper = mountModal(listGame())
      await flushPromises()

      expect(wrapper.find('.modal-description').text()).toContain('A game about trade.')
      expect(wrapper.find('.badge-en').exists()).toBe(true)
      expect(wrapper.find('.modal-translate').exists()).toBe(true)
    })

    it('shows the empty state when the fetched game has no description at all', async () => {
      const games = useGamesStore()
      vi.spyOn(games, 'fetchDescription').mockResolvedValue({
        description: null,
        description_es: null,
      })

      const wrapper = mountModal(listGame())
      await flushPromises()

      expect(wrapper.find('.modal-description-empty').exists()).toBe(true)
      expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    })

    it('does not fetch when the game already carries its description, even a null one', async () => {
      const games = useGamesStore()
      const fetch = vi.spyOn(games, 'fetchDescription')

      mountModal(makeGame({ description: 'Ya viene.', description_es: null }))
      mountModal(makeGame({ description: null, description_es: null }))
      await flushPromises()

      expect(fetch).not.toHaveBeenCalled()
    })

    it('shows an error, not "no description", when the request fails', async () => {
      const games = useGamesStore()
      vi.spyOn(games, 'fetchDescription').mockRejectedValue(new Error('network error'))

      const wrapper = mountModal(listGame())
      await flushPromises()

      expect(wrapper.find('[role="alert"]').text()).toContain('descripción')
      expect(wrapper.find('.modal-description-empty').exists()).toBe(false)
    })
  })
})
