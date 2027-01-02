import { describe, expect, it } from 'vitest'
import { sortGames } from '@/lib/gameSort'
import { makeEntry } from '@/stores/__tests__/gameFixtures'

const names = (entries: ReturnType<typeof makeEntry>[]) => entries.map(({ game }) => game.name)

describe('sortGames', () => {
  it('sorts numbers inside names by value and ignores accents and case', () => {
    const entries = ['10 días', 'Ágora', 'azul', '7 Wonders'].map((name) => makeEntry({ name }))

    expect(names(sortGames(entries, 'name', 'asc'))).toEqual([
      '7 Wonders',
      '10 días',
      'Ágora',
      'azul',
    ])
  })

  it('keeps games without the value last in both directions, breaking ties by name', () => {
    const entries = [
      makeEntry({ name: 'Sin ranking', bgg_rank: null }),
      makeEntry({ name: 'Zombis', bgg_rank: 5 }),
      makeEntry({ name: 'Brass', bgg_rank: 5 }),
      makeEntry({ name: 'Root', bgg_rank: 40 }),
    ]

    expect(names(sortGames(entries, 'rank', 'asc'))).toEqual([
      'Brass',
      'Zombis',
      'Root',
      'Sin ranking',
    ])
    expect(names(sortGames(entries, 'rank', 'desc'))).toEqual([
      'Root',
      'Brass',
      'Zombis',
      'Sin ranking',
    ])
  })

  it('does not touch the array it receives', () => {
    const entries = [makeEntry({ name: 'B' }), makeEntry({ name: 'A' })]

    sortGames(entries, 'name', 'asc')

    expect(names(entries)).toEqual(['B', 'A'])
  })
})
