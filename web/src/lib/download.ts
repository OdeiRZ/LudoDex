import type { Locale } from '@/i18n'
import type { UserGame } from '@/stores/games'

type Translate = (key: string) => string

/** Guarda un texto como fichero, sin pasar por ningún servidor. */
export function downloadFile(filename: string, content: string, type: string): void {
  const url = URL.createObjectURL(new Blob([content], { type }))
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  document.body.append(link)
  link.click()
  link.remove()
  // No al momento: Safari aún no ha empezado a leerlo cuando vuelve click().
  setTimeout(() => URL.revokeObjectURL(url), 10_000)
}

/** "2027-01-02", en la hora de quien descarga. */
export function todayIso(now = new Date()): string {
  const pad = (value: number) => String(value).padStart(2, '0')
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`
}

// Una hoja de cálculo ejecuta como fórmula lo que empieza así, y el nombre de un juego lo puede
// haber escrito otra persona (el catálogo es compartido): el apóstrofo lo deja en texto.
function cell(value: string, separator: string): string {
  const safe = /^[=+\-@\t\r]/.test(value) ? `'${value}` : value
  return safe.includes(separator) || /["\r\n]/.test(safe) ? `"${safe.replaceAll('"', '""')}"` : safe
}

/**
 * La colección en CSV, para abrirla con una hoja de cálculo: con la marca UTF-8 (sin ella Excel
 * rompe los acentos) y, en español, con punto y coma y coma decimal, que es lo que Excel espera.
 */
export function collectionCsv(
  entries: UserGame[],
  locale: Locale,
  t: Translate,
  translateCategory: (value: string) => string,
  translateMechanic: (value: string) => string,
): string {
  const separator = locale === 'es' ? ';' : ','
  const decimals = new Intl.NumberFormat(locale, { maximumFractionDigits: 2, useGrouping: false })
  const number = (value: number | null | undefined) =>
    value === null || value === undefined ? '' : decimals.format(value)

  const columns: [string, (entry: UserGame) => string][] = [
    ['csv.name', ({ game }) => game.name],
    ['csv.status', ({ status }) => t(`gameForm.${status}`)],
    ['csv.year', ({ game }) => number(game.year_published)],
    ['csv.minPlayers', ({ game }) => number(game.min_players)],
    ['csv.maxPlayers', ({ game }) => number(game.max_players)],
    ['csv.minMinutes', ({ game }) => number(game.min_playtime_minutes)],
    ['csv.maxMinutes', ({ game }) => number(game.max_playtime_minutes)],
    ['csv.minAge', ({ game }) => game.min_age ?? ''],
    ['csv.weight', ({ game }) => number(game.weight)],
    ['csv.rating', ({ game }) => number(game.rating)],
    ['csv.rank', ({ game }) => number(game.bgg_rank)],
    ['csv.baseGame', ({ game }) => game.base_game_name ?? ''],
    ['csv.plays', (entry) => number(entry.plays_count)],
    ['csv.lastPlayed', (entry) => entry.last_played_at?.slice(0, 10) ?? ''],
    ['csv.categories', ({ game }) => game.categories.map(translateCategory).join(', ')],
    ['csv.mechanics', ({ game }) => game.mechanics.map(translateMechanic).join(', ')],
    ['csv.bggId', ({ game }) => number(game.bgg_id)],
  ]

  const rows = [
    columns.map(([key]) => t(key)),
    ...entries.map((entry) => columns.map(([, read]) => read(entry))),
  ]

  return `\uFEFF${rows.map((row) => row.map((value) => cell(value, separator)).join(separator)).join('\r\n')}\r\n`
}
