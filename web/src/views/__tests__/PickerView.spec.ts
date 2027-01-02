import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import PickerView from '@/views/PickerView.vue'
import { useGamesStore, type UserGame } from '@/stores/games'
import { useFriendsStore, type FriendEntry } from '@/stores/friends'
import { useListFiltersStore } from '@/stores/listFilters'
import { makeEntry, makeGame } from '@/stores/__tests__/gameFixtures'
import { i18n } from '@/i18n'

// PickerView calls games.fetchAll()/friends.fetchAll() on mount unless
// each store already reports itself as loaded - marking both loaded
// upfront keeps these tests from making real HTTP requests through the
// stores' axios client (an unmocked one of these is exactly what broke
// CI for App.spec.ts: an unhandled network-error rejection that Vitest
// counts as a run failure even though every individual test still passes).
function mountPicker(entries: UserGame[], friendEntries: FriendEntry[] = []) {
  setActivePinia(createPinia())
  const games = useGamesStore()
  games.collection = entries
  games.loaded = true

  const friends = useFriendsStore()
  friends.friends = friendEntries
  friends.loaded = true

  return mount(PickerView, {
    global: { stubs: { RouterLink: true }, plugins: [i18n] },
  })
}

describe('PickerView', () => {
  // The density preference persists in localStorage across page loads -
  // clear it so one test's toggle doesn't leak into the next.
  beforeEach(() => {
    localStorage.clear()
  })

  describe('weight and random pick', () => {
    const entries = () => [
      makeEntry({ name: 'Ligero', weight: 1.4 }),
      makeEntry({ name: 'Medio', weight: 2 }),
      makeEntry({ name: 'Denso', weight: 3.9 }),
      makeEntry({ name: 'Sin dato', weight: null }),
    ]
    const names = (wrapper: ReturnType<typeof mountPicker>) =>
      wrapper.findAll('.game-card h2').map((h2) => h2.text())

    it('filters by weight without hiding the games BGG has no weight for', async () => {
      const wrapper = mountPicker(entries())

      await wrapper.find('.weight-field input[value="light"]').setValue()
      expect(names(wrapper)).toEqual(['Ligero', 'Sin dato'])

      await wrapper.find('.weight-field input[value="medium"]').setValue()
      expect(names(wrapper)).toEqual(['Medio', 'Sin dato'])

      await wrapper.find('.weight-field input[value="heavy"]').setValue()
      expect(names(wrapper)).toEqual(['Denso', 'Sin dato'])
    })

    it('picks one of the filtered games, never the same twice in a row', async () => {
      const wrapper = mountPicker(entries())
      await wrapper.find('input[type="search"]').setValue('o')
      const button = wrapper.find('.random-btn')
      expect(button.text()).toBe('Elige por mí')

      let previous = ''
      for (let i = 0; i < 12; i++) {
        await button.trigger('click')
        const picked = wrapper.find('.random-name').text()
        expect(names(wrapper)).toContain(picked)
        expect(picked).not.toBe(previous)
        previous = picked
      }
      expect(button.text()).toBe('Otro')
    })

    it('drops the pick when a new filter leaves it out, and opens its details on click', async () => {
      const wrapper = mountPicker([makeEntry({ name: 'Uno' }), makeEntry({ name: 'Dos' })])
      await wrapper.find('.random-btn').trigger('click')
      await wrapper.find('.random-name').trigger('click')
      expect(wrapper.findComponent({ name: 'GameDetailModal' }).exists()).toBe(true)

      const other = wrapper.find('.random-name').text() === 'Uno' ? 'dos' : 'uno'
      await wrapper.find('input[type="search"]').setValue(other)
      expect(wrapper.find('.random-name').exists()).toBe(false)
    })

    it('clears every filter at once when nothing matches', async () => {
      const wrapper = mountPicker([makeEntry({ name: 'Uno', min_players: 3, max_players: 4 })])
      expect(wrapper.find('.game-card').exists()).toBe(false)

      await wrapper.find('.clear-filters').trigger('click')
      expect(names(wrapper)).toEqual(['Uno'])
    })
  })

  it('forgets a friend left selected who is no longer a friend', async () => {
    const wrapper = mountPicker([makeEntry({ name: 'Root' })])
    useListFiltersStore().picker.selectedFriendIds = [99]
    wrapper.unmount()

    mount(PickerView, { global: { stubs: { RouterLink: true }, plugins: [i18n] } })

    expect(useListFiltersStore().picker.selectedFriendIds).toEqual([])
  })

  it('only lists owned games, never wishlist entries or expansions', () => {
    const owned = makeEntry({ name: 'Root' }, 'owned')
    const wishlisted = makeEntry({ name: 'Ark Nova' }, 'wishlist')
    const expansion = makeEntry({ name: 'Root: Riverfolk', base_game_id: owned.game.id }, 'owned')

    const wrapper = mountPicker([owned, wishlisted, expansion])

    const names = wrapper.findAll('.game-card h2').map((h2) => h2.text())
    expect(names).toEqual(['Root'])
  })

  it('extends the shown/filtered player count with an owned expansion that supports more players', async () => {
    const root = makeEntry({ id: 'root', name: 'Root', min_players: 2, max_players: 4 }, 'owned')
    const riverfolk = makeEntry(
      { name: 'Root: Riverfolk', base_game_id: 'root', min_players: 2, max_players: 6 },
      'owned',
    )

    const wrapper = mountPicker([root, riverfolk])

    expect(wrapper.find('.game-card .meta').text()).toContain('2–6 jugadores')

    await wrapper.find('#players').setValue('6')
    expect(wrapper.findAll('.game-card h2').map((h2) => h2.text())).toEqual(['Root'])

    await wrapper.find('#players').setValue('5')
    expect(wrapper.findAll('.game-card h2').map((h2) => h2.text())).toEqual(['Root'])
  })

  it('does not extend the player count from an expansion that is only wishlisted, not owned', async () => {
    const root = makeEntry({ id: 'root', name: 'Root', min_players: 2, max_players: 4 }, 'owned')
    const riverfolk = makeEntry(
      { name: 'Root: Riverfolk', base_game_id: 'root', min_players: 2, max_players: 6 },
      'wishlist',
    )

    const wrapper = mountPicker([root, riverfolk])

    expect(wrapper.find('.game-card .meta').text()).toContain('2–4 jugadores')

    await wrapper.find('#players').setValue('6')
    expect(wrapper.findAll('.game-card h2')).toHaveLength(0)
  })

  it('shows the campaign badge, and matches the campaign-only filter, from an owned expansion even when the base game has no campaign mode of its own', async () => {
    const spiritIsland = makeEntry(
      { id: 'si', name: 'Spirit Island', has_campaign: false },
      'owned',
    )
    const natureIncarnate = makeEntry(
      { name: 'Spirit Island: Nature Incarnate', base_game_id: 'si', has_campaign: true },
      'owned',
    )

    const wrapper = mountPicker([spiritIsland, natureIncarnate])

    expect(wrapper.find('.game-card .tags').text()).toContain('Campaña')

    await wrapper.find('input[type="checkbox"]').setValue(true)
    expect(wrapper.findAll('.game-card h2').map((h2) => h2.text())).toEqual(['Spirit Island'])
  })

  it('shows the empty state when nothing is owned yet', () => {
    const wrapper = mountPicker([makeEntry({ name: 'Ark Nova' }, 'wishlist')])

    expect(wrapper.text()).toContain('No tienes juegos marcados como "Lo tengo" todavía.')
  })

  it('shows the publication year alongside players/duration, and omits the row entirely when there is nothing to show', () => {
    const wrapper = mountPicker([
      makeEntry({ name: 'Root', year_published: 2018 }, 'owned'),
      makeEntry({ name: 'Ark Nova', year_published: null }, 'owned'),
    ])

    const cards = wrapper.findAll('.game-card')
    const rootCard = cards.find((card) => card.text().includes('Root'))
    const arkNovaCard = cards.find((card) => card.text().includes('Ark Nova'))

    expect(rootCard?.find('.meta').text()).toContain('2018')
    expect(arkNovaCard?.find('.meta').exists()).toBe(false)
  })

  describe('with a mixed collection', () => {
    let wrapper: ReturnType<typeof mountPicker>

    beforeEach(() => {
      wrapper = mountPicker([
        makeEntry({
          name: 'Root',
          min_players: 2,
          max_players: 4,
          min_playtime_minutes: 60,
          is_cooperative: true,
          is_competitive: true,
          has_campaign: true,
          categories: ['Control de territorio', 'Asimétrico'],
        }),
        makeEntry({
          name: 'Friday',
          min_players: 1,
          max_players: 1,
          min_playtime_minutes: 20,
          is_cooperative: true,
          categories: ['Cartas'],
        }),
        makeEntry({
          name: 'Catan',
          min_players: 3,
          max_players: 4,
          max_playtime_minutes: 25,
          is_competitive: true,
          categories: ['Control de territorio'],
        }),
      ])
    })

    function gameNames() {
      return wrapper.findAll('.game-card h2').map((h2) => h2.text())
    }

    it('defaults the player filter to 2 rather than starting empty', () => {
      expect((wrapper.find('#players').element as HTMLInputElement).value).toBe('2')
      // Only Root (2-4) fits that default; Friday and Catan don't.
      expect(gameNames()).toEqual(['Root'])
    })

    it('shows a count of the currently filtered results, not the full collection', async () => {
      // Default player filter (2) only matches Root.
      expect(wrapper.find('.count').text()).toBe('1 juego')

      await wrapper.find('#players').setValue('')

      expect(wrapper.find('.count').text()).toBe('3 juegos')
    })

    it('gives each result a details button that opens its description in a modal', async () => {
      await wrapper.find('#players').setValue('')

      const detailButtons = wrapper.findAll('.details-icon-button')

      expect(detailButtons).toHaveLength(3)
      expect(detailButtons.map((btn) => btn.attributes('aria-label'))).toEqual([
        'Ver detalles: Catan',
        'Ver detalles: Friday',
        'Ver detalles: Root',
      ])

      expect(wrapper.findComponent({ name: 'GameDetailModal' }).exists()).toBe(false)

      await detailButtons[0].trigger('click')

      expect(wrapper.findComponent({ name: 'GameDetailModal' }).exists()).toBe(true)
    })

    it('shows every owned game once the player filter is cleared', async () => {
      await wrapper.find('#players').setValue('')

      // Alphabetical by default, not collection/insertion order.
      expect(gameNames()).toEqual(['Catan', 'Friday', 'Root'])
    })

    it('filters by player count using each game min/max range', async () => {
      await wrapper.find('#players').setValue(4)

      // Root and Catan both allow 4, Friday tops out at 1.
      expect(gameNames()).toEqual(['Catan', 'Root'])
    })

    it('filters by duration using whichever playtime value is set, min preferred', async () => {
      await wrapper.find('#players').setValue('')
      await wrapper.find('input[type="radio"][value="30"]').setValue()

      // Root only has min_playtime_minutes (60) -> excluded. Friday only
      // has min_playtime_minutes (20) -> included. Catan only has
      // max_playtime_minutes (25, no min set) -> falls back to it and is
      // included too - this is the exact shape of data (one playtime
      // value, not a real min/max pair) that made this filter a no-op
      // before, since it only ever checked max_playtime_minutes.
      expect(gameNames()).toEqual(['Catan', 'Friday'])
    })

    it('filters to only games with a campaign when "Modo campaña" is checked', async () => {
      await wrapper.find('#players').setValue('')
      await wrapper.find('input[type="checkbox"]').setValue(true)

      // Only Root has has_campaign: true in this fixture set.
      expect(gameNames()).toEqual(['Root'])
    })

    it('filters by category through the "Género" select', async () => {
      await wrapper.find('#players').setValue('')
      await wrapper.find('#category').setValue('Cartas')

      expect(gameNames()).toEqual(['Friday'])
    })

    it('filters by name, case-insensitively', async () => {
      await wrapper.find('#players').setValue('')
      await wrapper.find('#search').setValue('ROOT')

      expect(gameNames()).toEqual(['Root'])
    })

    it('combines the name search with the other active filters', async () => {
      await wrapper.find('#players').setValue('')
      await wrapper.find('input[type="radio"][value="cooperative"]').setValue()
      await wrapper.find('#search').setValue('a')

      // "a" matches both Friday and Catan by name, but the cooperative
      // filter only leaves Friday - proving both filters apply together.
      expect(gameNames()).toEqual(['Friday'])
    })

    it('only offers categories that appear on an owned game', () => {
      const options = wrapper.findAll('#category option').map((option) => option.text())
      expect(options).toEqual(['Cualquiera', 'Asimétrico', 'Cartas', 'Control de territorio'])
    })

    it('toggles compact density for the results grid, persisting the choice', async () => {
      expect(wrapper.find('.results').classes()).not.toContain('compact')

      await wrapper.find('.density-toggle').trigger('click')

      expect(wrapper.find('.results').classes()).toContain('compact')
      expect(localStorage.getItem('ludodex-collection-density')).toBe('compact')
    })

    it('filters by cooperative/competitive mode', async () => {
      await wrapper.find('#players').setValue('')
      await wrapper.find('input[type="radio"][value="cooperative"]').setValue()

      expect(gameNames()).toEqual(['Friday', 'Root'])
    })

    it('sets players to 1 and hides the mode filter when "Solo" is clicked', async () => {
      expect(wrapper.find('input[type="radio"][value="cooperative"]').exists()).toBe(true)

      await wrapper.find('.players-row button').trigger('click')

      expect((wrapper.find('#players').element as HTMLInputElement).value).toBe('1')
      expect(wrapper.find('input[type="radio"][value="cooperative"]').exists()).toBe(false)
      expect(gameNames()).toEqual(['Friday'])
    })

    it('returns to the default player count when "Solo" is toggled off', async () => {
      const soloButton = wrapper.find('.players-row button')
      await soloButton.trigger('click')
      await soloButton.trigger('click')

      expect((wrapper.find('#players').element as HTMLInputElement).value).toBe('2')
      expect(gameNames()).toEqual(['Root'])
    })

    it('drops an active mode filter once "Solo" is selected', async () => {
      await wrapper.find('#players').setValue('')
      await wrapper.find('input[type="radio"][value="competitive"]').setValue()
      expect(gameNames()).toEqual(['Catan', 'Root'])

      await wrapper.find('.players-row button').trigger('click')

      // Mode radios are hidden and ignored while solo, so Friday (the only
      // game that fits 1 player) is back regardless of the mode picked above.
      expect(gameNames()).toEqual(['Friday'])
    })
  })

  describe('sort controls', () => {
    function gameNames(wrapper: ReturnType<typeof mountPicker>) {
      return wrapper.findAll('.game-card h2').map((h2) => h2.text())
    }

    it('sorts alphabetically by default', async () => {
      const wrapper = mountPicker([
        makeEntry({ name: 'Root' }),
        makeEntry({ name: 'Ark Nova' }),
        makeEntry({ name: 'Catan' }),
      ])
      await wrapper.find('#players').setValue('')

      expect(gameNames(wrapper)).toEqual(['Ark Nova', 'Catan', 'Root'])
    })

    it('reverses the order when the sort button is clicked, and back again on a second click', async () => {
      const wrapper = mountPicker([
        makeEntry({ name: 'Root' }),
        makeEntry({ name: 'Ark Nova' }),
        makeEntry({ name: 'Catan' }),
      ])
      await wrapper.find('#players').setValue('')

      const sortButton = wrapper.find('.sort-toggle')
      await sortButton.trigger('click')
      expect(gameNames(wrapper)).toEqual(['Root', 'Catan', 'Ark Nova'])

      await sortButton.trigger('click')
      expect(gameNames(wrapper)).toEqual(['Ark Nova', 'Catan', 'Root'])
    })

    it('sorts by BGG rank when that criterion is selected, best rank first', async () => {
      const wrapper = mountPicker([
        makeEntry({ name: 'Mid', bgg_rank: 50 }),
        makeEntry({ name: 'Best', bgg_rank: 1 }),
        makeEntry({ name: 'Worst', bgg_rank: 200 }),
      ])
      await wrapper.find('#players').setValue('')

      await wrapper.find('#sort-criterion').setValue('rank')

      expect(gameNames(wrapper)).toEqual(['Best', 'Mid', 'Worst'])
    })

    it('always sinks games with no BGG rank to the bottom, in either direction', async () => {
      const wrapper = mountPicker([
        makeEntry({ name: 'Unranked', bgg_rank: null }),
        makeEntry({ name: 'Best', bgg_rank: 1 }),
        makeEntry({ name: 'Mid', bgg_rank: 50 }),
      ])
      await wrapper.find('#players').setValue('')

      await wrapper.find('#sort-criterion').setValue('rank')
      expect(gameNames(wrapper)).toEqual(['Best', 'Mid', 'Unranked'])

      await wrapper.find('.sort-toggle').trigger('click')
      expect(gameNames(wrapper)).toEqual(['Mid', 'Best', 'Unranked'])
    })

    it('sorts by publication year when that criterion is selected, oldest first', async () => {
      const wrapper = mountPicker([
        makeEntry({ name: 'Mid', year_published: 2010 }),
        makeEntry({ name: 'Oldest', year_published: 1995 }),
        makeEntry({ name: 'Newest', year_published: 2022 }),
      ])
      await wrapper.find('#players').setValue('')

      await wrapper.find('#sort-criterion').setValue('year')

      expect(gameNames(wrapper)).toEqual(['Oldest', 'Mid', 'Newest'])
    })

    it('always sinks games with no known publication year to the bottom, in either direction', async () => {
      const wrapper = mountPicker([
        makeEntry({ name: 'Unknown', year_published: null }),
        makeEntry({ name: 'Oldest', year_published: 1995 }),
        makeEntry({ name: 'Mid', year_published: 2010 }),
      ])
      await wrapper.find('#players').setValue('')

      await wrapper.find('#sort-criterion').setValue('year')
      expect(gameNames(wrapper)).toEqual(['Oldest', 'Mid', 'Unknown'])

      await wrapper.find('.sort-toggle').trigger('click')
      expect(gameNames(wrapper)).toEqual(['Mid', 'Oldest', 'Unknown'])
    })

    it('keeps sorting applied on top of the active search filter', async () => {
      const wrapper = mountPicker([makeEntry({ name: 'Catan' }), makeEntry({ name: 'Ark Nova' })])
      await wrapper.find('#players').setValue('')

      await wrapper.find('.sort-toggle').trigger('click')
      await wrapper.find('#search').setValue('a')

      expect(gameNames(wrapper)).toEqual(['Catan', 'Ark Nova'])
    })
  })

  describe('genre translation', () => {
    // BGG's category vocabulary is always in English, regardless of the
    // app's own language - unlike the fixtures above (arbitrary strings,
    // not BGG's real names), these use BGG's actual category names to
    // exercise the translation table itself.
    it('shows BGG categories translated to Spanish, still sorted by the translated label', () => {
      const wrapper = mountPicker([
        makeEntry({ name: 'Catan', categories: ['Negotiation'] }),
        makeEntry({ name: 'Root', categories: ['Card Game'] }),
      ])

      const options = wrapper.findAll('#category option').map((option) => option.text())

      // "Juego de cartas" sorts before "Negociación" in Spanish, the
      // opposite of "Card Game"/"Negotiation" in English - proves the sort
      // itself uses the translated label, not the raw stored value.
      expect(options).toEqual(['Cualquiera', 'Juego de cartas', 'Negociación'])
    })

    it('filters by the underlying English value even though the option shows the Spanish label', async () => {
      const wrapper = mountPicker([
        makeEntry({ name: 'Catan', categories: ['Negotiation'] }),
        makeEntry({ name: 'Root', categories: ['Card Game'] }),
      ])

      await wrapper.find('#players').setValue('')
      await wrapper.find('#category').setValue('Card Game')

      const names = wrapper.findAll('.game-card h2').map((h2) => h2.text())
      expect(names).toEqual(['Root'])
    })

    it('falls back to the original name for a category not in the translation table', () => {
      const wrapper = mountPicker([
        makeEntry({ name: 'Homebrew', categories: ['Not A Real BGG Category'] }),
      ])

      const options = wrapper.findAll('#category option').map((option) => option.text())
      expect(options).toEqual(['Cualquiera', 'Not A Real BGG Category'])
    })
  })

  describe('expansion badge', () => {
    it('shows an expansion count badge on a base game, counting owned and wishlisted expansions alike', () => {
      const root = makeEntry({ name: 'Root' }, 'owned')
      const expansion = makeEntry(
        { name: 'Root: Riverfolk', base_game_id: root.game.id },
        'wishlist',
      )

      const wrapper = mountPicker([root, expansion])

      expect(wrapper.find('.game-card').text()).toContain('+1 expansión')
    })

    it('never shows the badge for a game with no expansions in the collection', () => {
      const wrapper = mountPicker([makeEntry({ name: 'Root' }, 'owned')])

      expect(wrapper.find('.game-card').text()).not.toContain('expansi')
    })
  })

  describe('jugar con amigos', () => {
    const friendEntry: FriendEntry = {
      id: 10,
      user: { id: 2, name: 'Ana', bgg_username: null, avatar_url: null },
    }
    const friendEntry2: FriendEntry = {
      id: 11,
      user: { id: 3, name: 'Bea', bgg_username: null, avatar_url: null },
    }

    // Los checkboxes se listan en el mismo orden que friends.friends.
    function friendCheckbox(wrapper: ReturnType<typeof mountPicker>, index: number) {
      return wrapper.findAll('.play-with-field input[type="checkbox"]')[index]
    }

    it('defaults the player count to you plus everyone selected, and back down when deselected', async () => {
      const wrapper = mountPicker(
        [makeEntry({ name: 'Root' }, 'owned')],
        [friendEntry, friendEntry2],
      )
      const friends = useFriendsStore()
      vi.spyOn(friends, 'fetchCollectionComparison').mockResolvedValue({
        friend: friendEntry.user,
        shared: [],
        mineOnly: [],
        theirsOnly: [],
      })

      expect(wrapper.find<HTMLInputElement>('#players').element.value).toBe('2')

      await friendCheckbox(wrapper, 0).setValue(true)
      await flushPromises()
      expect(wrapper.find<HTMLInputElement>('#players').element.value).toBe('2')

      await friendCheckbox(wrapper, 1).setValue(true)
      await flushPromises()
      expect(wrapper.find<HTMLInputElement>('#players').element.value).toBe('3')

      await friendCheckbox(wrapper, 1).setValue(false)
      await flushPromises()
      expect(wrapper.find<HTMLInputElement>('#players').element.value).toBe('2')
    })

    it("drops the redundant player-count chip from the collapsed summary once it's just you + friends", async () => {
      const wrapper = mountPicker(
        [makeEntry({ name: 'Root' }, 'owned')],
        [friendEntry, friendEntry2],
      )
      const friends = useFriendsStore()
      vi.spyOn(friends, 'fetchCollectionComparison').mockResolvedValue({
        friend: friendEntry.user,
        shared: [],
        mineOnly: [],
        theirsOnly: [],
      })

      await friendCheckbox(wrapper, 0).setValue(true)
      await flushPromises()
      await wrapper.find('.filters-toggle-open').trigger('click')

      // "2 jugadores" ya lo dice "Ana" - un solo amigo elegido.
      expect(wrapper.find('.filters-summary').text()).toContain('Con Ana')
      expect(wrapper.find('.filters-summary').text()).not.toContain('jugadores')

      // Un número escrito a mano que ya no coincide con "tú + amigos"
      // sí es información real, y vuelve a aparecer.
      await wrapper.find('.filters-summary .filters-toggle').trigger('click')
      await wrapper.find('#players').setValue('5')
      await wrapper.find('.filters-toggle-open').trigger('click')

      expect(wrapper.find('.filters-summary').text()).toContain('5 jugadores')
    })

    it('only shows the friend selector when there is at least one accepted friend', () => {
      const withoutFriends = mountPicker([makeEntry({ name: 'Root' }, 'owned')])
      expect(withoutFriends.find('.play-with-field').exists()).toBe(false)

      const withFriends = mountPicker([makeEntry({ name: 'Root' }, 'owned')], [friendEntry])
      expect(withFriends.find('.play-with-field').exists()).toBe(true)
    })

    it('hides the friend selector and drops the selection in solo mode', async () => {
      const wrapper = mountPicker([makeEntry({ name: 'Root' }, 'owned')], [friendEntry])
      const friends = useFriendsStore()
      const fetchSpy = vi.spyOn(friends, 'fetchCollectionComparison').mockResolvedValue({
        friend: friendEntry.user,
        shared: [],
        mineOnly: [],
        theirsOnly: [makeGame({ name: 'Wingspan' })],
      })

      await friendCheckbox(wrapper, 0).setValue(true)
      await flushPromises()
      expect(wrapper.find('.play-with-field').exists()).toBe(true)
      expect(wrapper.findAll('.game-card h2').map((h2) => h2.text())).toContain('Wingspan')

      await wrapper.find('#players').setValue('1')

      expect(wrapper.find('.play-with-field').exists()).toBe(false)
      // No solo mode debe hablarse de la colección de un amigo: se
      // descarta la selección, no solo se esconde el checkbox.
      expect(wrapper.findAll('.game-card h2').map((h2) => h2.text())).not.toContain('Wingspan')

      // Volver a un número de jugadores real muestra el selector otra
      // vez, vacío - no recuerda la selección anterior.
      await wrapper.find('#players').setValue('2')
      expect(wrapper.find('.play-with-field').exists()).toBe(true)
      expect(wrapper.findAll('.play-with-field input[type="checkbox"]:checked')).toHaveLength(0)
      expect(fetchSpy).toHaveBeenCalledTimes(1)
    })

    it('mixes both collections once a friend is selected, tagging who owns what', async () => {
      // "Compartido" solo tiene sentido si el juego realmente está en tu
      // propia colección - el backend real siempre devuelve el mismo id
      // de catálogo en ambos lados, así que el fixture debe reflejarlo.
      const catan = makeEntry({ name: 'Catan' }, 'owned')
      const wrapper = mountPicker([makeEntry({ name: 'Root' }, 'owned'), catan], [friendEntry])
      const friends = useFriendsStore()
      vi.spyOn(friends, 'fetchCollectionComparison').mockResolvedValue({
        friend: friendEntry.user,
        shared: [catan.game],
        mineOnly: [],
        theirsOnly: [makeGame({ name: 'Wingspan' })],
      })

      await friendCheckbox(wrapper, 0).setValue(true)
      await flushPromises()
      await wrapper.find('#players').setValue('')

      const names = wrapper.findAll('.game-card h2').map((h2) => h2.text())
      expect(names).toEqual(['Catan', 'Root', 'Wingspan'])

      const cards = wrapper.findAll('.game-card')
      const catanCard = cards.find((card) => card.text().includes('Catan'))
      const rootCard = cards.find((card) => card.text().includes('Root'))
      const wingspanCard = cards.find((card) => card.text().includes('Wingspan'))

      expect(catanCard?.text()).toContain('Compartido con Ana')
      expect(wingspanCard?.text()).toContain('De Ana')
      // Yours alone is left unbadged on purpose - no "De ti" clutter.
      expect(rootCard?.text()).not.toContain('Compartido')
      expect(rootCard?.text()).not.toContain('De Ana')
    })

    it('combines three collections at once and lists every contributing name on a shared game', async () => {
      // Ambos amigos tienen el mismo Catan (mismo id de catálogo real,
      // como haría el backend) - ninguno de los dos aparece por separado.
      const catan = makeGame({ name: 'Catan' })
      const wrapper = mountPicker(
        [makeEntry({ name: 'Root' }, 'owned')],
        [friendEntry, friendEntry2],
      )
      const friends = useFriendsStore()
      vi.spyOn(friends, 'fetchCollectionComparison').mockImplementation(async (id) =>
        id === friendEntry.user.id
          ? { friend: friendEntry.user, shared: [], mineOnly: [], theirsOnly: [catan] }
          : { friend: friendEntry2.user, shared: [], mineOnly: [], theirsOnly: [catan] },
      )

      await friendCheckbox(wrapper, 0).setValue(true)
      await friendCheckbox(wrapper, 1).setValue(true)
      await flushPromises()
      await wrapper.find('#players').setValue('')

      const names = wrapper.findAll('.game-card h2').map((h2) => h2.text())
      expect(names).toEqual(['Catan', 'Root'])

      const catanCard = wrapper.findAll('.game-card').find((card) => card.text().includes('Catan'))
      expect(catanCard?.text()).toContain('De Ana y Bea')
    })

    it('goes back to only your own collection when the friend is deselected', async () => {
      const wrapper = mountPicker([makeEntry({ name: 'Root' }, 'owned')], [friendEntry])
      const friends = useFriendsStore()
      vi.spyOn(friends, 'fetchCollectionComparison').mockResolvedValue({
        friend: friendEntry.user,
        shared: [],
        mineOnly: [],
        theirsOnly: [makeGame({ name: 'Wingspan' })],
      })

      await friendCheckbox(wrapper, 0).setValue(true)
      await flushPromises()
      await wrapper.find('#players').setValue('')
      // Tu propia colección nunca desaparece al elegir un amigo - se une
      // a ella, no la sustituye.
      expect(wrapper.findAll('.game-card h2').map((h2) => h2.text())).toEqual(['Root', 'Wingspan'])

      await friendCheckbox(wrapper, 0).setValue(false)
      await flushPromises()

      expect(wrapper.findAll('.game-card h2').map((h2) => h2.text())).toEqual(['Root'])
    })

    it('deselecting one friend does not re-fetch a friend that stays selected', async () => {
      const wrapper = mountPicker(
        [makeEntry({ name: 'Root' }, 'owned')],
        [friendEntry, friendEntry2],
      )
      const friends = useFriendsStore()
      const fetchSpy = vi
        .spyOn(friends, 'fetchCollectionComparison')
        .mockImplementation(async (id) => ({
          friend: id === friendEntry.user.id ? friendEntry.user : friendEntry2.user,
          shared: [],
          mineOnly: [],
          theirsOnly: [],
        }))

      await friendCheckbox(wrapper, 0).setValue(true)
      await friendCheckbox(wrapper, 1).setValue(true)
      await flushPromises()
      expect(fetchSpy).toHaveBeenCalledTimes(2)

      await friendCheckbox(wrapper, 0).setValue(false)
      await flushPromises()

      expect(fetchSpy).toHaveBeenCalledTimes(2)
    })

    it("keeps showing your own collection when a selected friend's comparison is entirely empty", async () => {
      // La unión nunca esconde lo que ya tenías - a diferencia del
      // selector único de antes, elegir un amigo nunca puede vaciar el
      // pool mientras tú sigas teniendo algo.
      const wrapper = mountPicker([makeEntry({ name: 'Root' }, 'owned')], [friendEntry])
      const friends = useFriendsStore()
      vi.spyOn(friends, 'fetchCollectionComparison').mockResolvedValue({
        friend: friendEntry.user,
        shared: [],
        mineOnly: [],
        theirsOnly: [],
      })

      await friendCheckbox(wrapper, 0).setValue(true)
      await flushPromises()

      expect(wrapper.findAll('.game-card h2').map((h2) => h2.text())).toEqual(['Root'])
    })

    it('shows a full-page error state, not a crash, when every selected friend fails to load', async () => {
      const wrapper = mountPicker([makeEntry({ name: 'Root' }, 'owned')], [friendEntry])
      const friends = useFriendsStore()
      vi.spyOn(friends, 'fetchCollectionComparison').mockRejectedValue(new Error('network'))

      await friendCheckbox(wrapper, 0).setValue(true)
      await flushPromises()

      expect(wrapper.text()).toContain('No se ha podido cargar esta colección. Inténtalo de nuevo.')
      // Hallazgo de auditoria: antes se mostraba con la clase neutra
      // .empty-state (sin role), indistinguible de un "no hay
      // resultados" normal y sin anunciarse a lectores de pantalla.
      const errorEl = wrapper.find('[role="alert"]')
      expect(errorEl.exists()).toBe(true)
      expect(errorEl.classes()).toContain('alert-error')
    })

    it('shows a non-blocking notice, not a full-page error, when only some selected friends fail', async () => {
      const wrapper = mountPicker(
        [makeEntry({ name: 'Root' }, 'owned')],
        [friendEntry, friendEntry2],
      )
      const friends = useFriendsStore()
      vi.spyOn(friends, 'fetchCollectionComparison').mockImplementation(async (id) => {
        if (id === friendEntry2.user.id) throw new Error('network')
        return {
          friend: friendEntry.user,
          shared: [],
          mineOnly: [],
          theirsOnly: [makeGame({ name: 'Wingspan' })],
        }
      })

      await friendCheckbox(wrapper, 0).setValue(true)
      await friendCheckbox(wrapper, 1).setValue(true)
      await flushPromises()
      await wrapper.find('#players').setValue('')

      // El amigo que sí respondió sigue aportando su parte del pool.
      expect(wrapper.findAll('.game-card h2').map((h2) => h2.text())).toEqual(['Root', 'Wingspan'])
      expect(wrapper.text()).toContain('No se ha podido cargar la colección de Bea.')
      expect(wrapper.text()).not.toContain(
        'No se ha podido cargar esta colección. Inténtalo de nuevo.',
      )
    })

    it('offers a game the friend owns even when it is only on my wishlist', async () => {
      const wingspan = makeGame({ name: 'Wingspan' })
      const wrapper = mountPicker(
        [makeEntry({ name: 'Root' }, 'owned'), makeEntry(wingspan, 'wishlist')],
        [friendEntry],
      )
      const friends = useFriendsStore()
      vi.spyOn(friends, 'fetchCollectionComparison').mockResolvedValue({
        friend: friendEntry.user,
        shared: [],
        mineOnly: [],
        theirsOnly: [wingspan],
      })

      await friendCheckbox(wrapper, 0).setValue(true)
      await flushPromises()
      await wrapper.find('#players').setValue('')

      expect(wrapper.text()).toContain('Wingspan')
    })

    it('ignores a friend whose response arrives after they were deselected', async () => {
      const wrapper = mountPicker([makeEntry({ name: 'Root' }, 'owned')], [friendEntry])
      const friends = useFriendsStore()
      let resolveComparison!: (value: never) => void
      vi.spyOn(friends, 'fetchCollectionComparison').mockReturnValue(
        new Promise((resolve) => (resolveComparison = resolve)) as never,
      )

      await friendCheckbox(wrapper, 0).setValue(true)
      await friendCheckbox(wrapper, 0).setValue(false)
      resolveComparison({
        friend: friendEntry.user,
        shared: [],
        mineOnly: [],
        theirsOnly: [makeGame({ name: 'Wingspan' })],
      } as never)
      await flushPromises()
      await wrapper.find('#players').setValue('')

      expect(wrapper.text()).not.toContain('Wingspan')
    })

    it("keeps a translated description in the friend's game, not just the open modal", async () => {
      const wrapper = mountPicker([makeEntry({ name: 'Root' }, 'owned')], [friendEntry])
      const friends = useFriendsStore()
      const wingspan = makeGame({ name: 'Wingspan', description: 'In English' })
      vi.spyOn(friends, 'fetchCollectionComparison').mockResolvedValue({
        friend: friendEntry.user,
        shared: [],
        mineOnly: [],
        theirsOnly: [wingspan],
      })

      await friendCheckbox(wrapper, 0).setValue(true)
      await flushPromises()
      await wrapper.find('#players').setValue('')

      const wingspanCard = wrapper
        .findAll('.game-card')
        .find((card) => card.text().includes('Wingspan'))
      await wingspanCard?.find('.details-icon-button').trigger('click')
      await flushPromises()
      wrapper.findComponent({ name: 'GameDetailModal' }).vm.$emit('translated', 'En español')
      await flushPromises()

      expect(wingspan.description_es).toBe('En español')
    })
  })
})
