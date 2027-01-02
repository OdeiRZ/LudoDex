import type { Game } from '@/stores/games'

// Rango de jugadores o de duración tal como se enseña en las tarjetas: "1–4",
// o un solo número cuando los dos extremos coinciden ("2", no "2–2") o falta
// uno de ellos ("5", no "–5"). null cuando no hay ninguno.
export function formatRange(
  min: number | null | undefined,
  max: number | null | undefined,
): string | null {
  const low = min || null
  const high = max || null
  if (low === null && high === null) return null
  if (low === null || high === null || low === high) return String(low ?? high)
  return `${Math.min(low, high)}–${Math.max(low, high)}`
}

export interface EffectiveStats {
  minPlayers: number | null
  maxPlayers: number | null
  hasCampaign: boolean
}

type StatsGame = Pick<Game, 'id' | 'base_game_id' | 'min_players' | 'max_players' | 'has_campaign'>

// An owned expansion can extend the player count or add a campaign mode
// the base game doesn't have on its own - Root's "Ribereños"/
// "Subterráneos" expansions go from 4 to 6 players, Spirit Island's
// "Nature Incarnate" adds a campaign mode, and so on. BGG reports these on
// the expansion's own listing as the new combined range, not as a delta
// on top of the base game's, so this takes the wider of the two instead of
// just the base game's own printed numbers. Only expansions actually
// owned (not wishlisted) count, matching the same "your real shelf" rule
// the rest of the picker already applies - and only fills in whichever
// value the base game itself has, so a game not in this collection at all
// (an expansion's own base_game_id pointing outside it) is never touched.
export function statsWithExpansions(
  bases: StatsGame[],
  owned: StatsGame[],
): Record<string, EffectiveStats> {
  const stats: Record<string, EffectiveStats> = {}

  for (const game of bases) {
    stats[game.id] = {
      minPlayers: game.min_players,
      maxPlayers: game.max_players,
      hasCampaign: game.has_campaign,
    }
  }

  for (const expansion of owned) {
    const current = expansion.base_game_id !== null ? stats[expansion.base_game_id] : undefined
    if (!current) continue

    if (
      expansion.min_players !== null &&
      (current.minPlayers === null || expansion.min_players < current.minPlayers)
    ) {
      current.minPlayers = expansion.min_players
    }

    if (
      expansion.max_players !== null &&
      (current.maxPlayers === null || expansion.max_players > current.maxPlayers)
    ) {
      current.maxPlayers = expansion.max_players
    }

    if (expansion.has_campaign) current.hasCampaign = true
  }

  return stats
}

/** Un dato que BGG no da (null) no descarta el juego: no se sabe si sirve, y antes la colección
 * pública lo ocultaba mientras el selector de la app lo enseñaba. */
export function fitsPlayers(
  stats: Pick<EffectiveStats, 'minPlayers' | 'maxPlayers'>,
  players: number,
): boolean {
  if (stats.minPlayers !== null && players < stats.minPlayers) return false
  return stats.maxPlayers === null || players <= stats.maxPlayers
}
