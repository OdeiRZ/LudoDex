import { getLocale } from '@/i18n'
import type { Game } from '@/stores/games'

export type GameSortCriterion = 'name' | 'rank' | 'year' | 'plays' | 'lastPlayed'
export type SortOrder = 'asc' | 'desc'

interface Sortable {
  game: Pick<Game, 'name' | 'bgg_rank' | 'year_published'>
  plays_count?: number
  last_played_at?: string | null
}

const collators = new Map<string, Intl.Collator>()

// Un solo Intl.Collator por idioma: localeCompare() crea uno en cada comparación y, con cientos de
// juegos, era lo más lento de ordenar. `numeric` pone "7 Wonders" antes que "10 días".
function collator(): Intl.Collator {
  const locale = getLocale()
  let found = collators.get(locale)
  if (!found) {
    found = new Intl.Collator(locale, { numeric: true, sensitivity: 'base' })
    collators.set(locale, found)
  }
  return found
}

export function compareNames(a: string, b: string): number {
  return collator().compare(a, b)
}

function sortValue(entry: Sortable, criterion: GameSortCriterion): number | string | null {
  switch (criterion) {
    case 'rank':
      return entry.game.bgg_rank
    case 'year':
      return entry.game.year_published
    case 'plays':
      return entry.plays_count ?? 0
    case 'lastPlayed':
      return entry.last_played_at?.slice(0, 10) ?? null
    default:
      return null
  }
}

/** Una copia ordenada. Lo que no tiene el dato (sin ranking, sin año, sin estrenar) va siempre al
 * final, en los dos sentidos, y los empates se resuelven por nombre. */
export function sortGames<T extends Sortable>(
  entries: T[],
  criterion: GameSortCriterion,
  order: SortOrder,
): T[] {
  const sign = order === 'asc' ? 1 : -1
  const byName = (a: T, b: T) => compareNames(a.game.name, b.game.name)

  if (criterion === 'name') return [...entries].sort((a, b) => sign * byName(a, b))

  return [...entries].sort((a, b) => {
    const valueA = sortValue(a, criterion)
    const valueB = sortValue(b, criterion)

    if (valueA === valueB) return byName(a, b)
    if (valueA === null) return 1
    if (valueB === null) return -1
    return valueA < valueB ? -sign : sign
  })
}
