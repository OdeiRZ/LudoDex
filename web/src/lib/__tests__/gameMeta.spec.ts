import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import { formatRange, fitsPlayers, statsWithExpansions } from '@/lib/gameMeta'
import GameMeta from '@/components/GameMeta.vue'
import { i18n } from '@/i18n'

describe('formatRange', () => {
  it('collapses equal ends and a missing end to a single number', () => {
    expect(formatRange(2, 2)).toBe('2')
    expect(formatRange(null, 5)).toBe('5')
    expect(formatRange(3, null)).toBe('3')
    expect(formatRange(1, 4)).toBe('1–4')
    expect(formatRange(null, null)).toBeNull()
    expect(formatRange(0, 0)).toBeNull()
  })
})

describe('GameMeta', () => {
  it('shows "2 jugadores", "30 min" and the year instead of "2–2 jugadores 30–30 min"', () => {
    const wrapper = mount(GameMeta, {
      props: { year: 2015, minPlayers: 2, maxPlayers: 2, minMinutes: 30, maxMinutes: 30 },
      global: { plugins: [i18n] },
    })

    expect(wrapper.text()).toContain('2 jugadores')
    expect(wrapper.text()).toContain('30 min')
    expect(wrapper.text()).not.toContain('–')
    expect(wrapper.text()).toContain('2015')
  })

  it('uses the singular for a solo game', () => {
    const wrapper = mount(GameMeta, {
      props: { minPlayers: 1, maxPlayers: 1 },
      global: { plugins: [i18n] },
    })

    expect(wrapper.find('.sr-only').text()).toBe('1 jugador')
  })

  it('renders nothing when there is no data', () => {
    const wrapper = mount(GameMeta, { props: {}, global: { plugins: [i18n] } })

    expect(wrapper.find('.meta').exists()).toBe(false)
  })
})

describe('statsWithExpansions and fitsPlayers', () => {
  const game = (
    id: string,
    min: number | null,
    max: number | null,
    base: string | null = null,
  ) => ({
    id,
    base_game_id: base,
    min_players: min,
    max_players: max,
    has_campaign: false,
  })

  it('widens the base game with its expansions', () => {
    const root = game('root', 2, 4)
    const stats = statsWithExpansions([root], [root, game('exp', 1, 6, 'root')])

    expect(stats.root).toEqual({ minPlayers: 1, maxPlayers: 6, hasCampaign: false })
  })

  it('does not rule out a game whose player count BGG does not know', () => {
    expect(fitsPlayers({ minPlayers: null, maxPlayers: null }, 5)).toBe(true)
    expect(fitsPlayers({ minPlayers: 2, maxPlayers: null }, 5)).toBe(true)
    expect(fitsPlayers({ minPlayers: 2, maxPlayers: 4 }, 5)).toBe(false)
    expect(fitsPlayers({ minPlayers: 2, maxPlayers: 4 }, 1)).toBe(false)
  })
})
