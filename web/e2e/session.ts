import { expect, type APIRequestContext, type Page } from '@playwright/test'
import { API_URL } from './constants'

// Cada test crea su propio usuario por la API (más rápido y estable que pasar
// por los formularios) e inyecta la sesión en el navegador, como si ya
// estuviera iniciada. Lo que se prueba por la interfaz es lo que importa.

export interface Session {
  token: string
  email: string
  name: string
  authHeaders: { Authorization: string; Accept: string }
}

let counter = 0

export const PASSWORD = 'prueba-e2e-123'

export async function createSession(
  request: APIRequestContext,
  name = 'Jugador E2E',
): Promise<Session> {
  counter += 1
  const email = `e2e-${Date.now()}-${counter}@example.test`
  const registered = await request.post(`${API_URL}/register`, {
    data: {
      name,
      email,
      password: PASSWORD,
      password_confirmation: PASSWORD,
      device_name: 'e2e',
    },
    headers: { Accept: 'application/json' },
  })
  expect(registered.ok(), await registered.text()).toBeTruthy()
  const { token } = await registered.json()

  return {
    token,
    email,
    name,
    authHeaders: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  }
}

export async function addGame(
  request: APIRequestContext,
  session: Session,
  game: Record<string, unknown>,
) {
  const created = await request.post(`${API_URL}/games`, {
    data: game,
    headers: session.authHeaders,
  })
  expect(created.ok(), await created.text()).toBeTruthy()
  return (await created.json()).data
}

export async function createShareLink(
  request: APIRequestContext,
  session: Session,
): Promise<string> {
  const created = await request.post(`${API_URL}/share-link`, { headers: session.authHeaders })
  expect(created.ok(), await created.text()).toBeTruthy()
  return (await created.json()).data.token as string
}

export async function signIn(page: Page, session: Session) {
  await page.addInitScript((token) => {
    localStorage.setItem('ludodex_token', token)
  }, session.token)
}

const CSV_HEADER = [
  'objectname',
  'objectid',
  'itemtype',
  'own',
  'wishlist',
  'privatecomment',
  'avgweight',
  'minplaytime',
  'maxplaytime',
  'yearpublished',
  'rank',
  'average',
  'bggrecagerange',
  'minplayers',
  'maxplayers',
].join(',')

/** Una exportación de BGG ("Export as CSV") mínima, solo con juegos base: no consulta BGG. */
export function bggCsv(rows: { name: string; bggId: number; wishlist?: boolean }[]): string {
  const lines = rows.map(
    (row) =>
      `${row.name},${row.bggId},standalone,${row.wishlist ? '0,1' : '1,0'},,2.5,30,60,2015,100,7.5,10+,2,4`,
  )
  return [CSV_HEADER, ...lines].join('\n') + '\n'
}

export async function importCsv(request: APIRequestContext, session: Session, csv: string) {
  const imported = await request.post(`${API_URL}/bgg-imports/csv`, {
    headers: session.authHeaders,
    multipart: {
      file: { name: 'collection.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) },
    },
  })
  expect(imported.ok(), await imported.text()).toBeTruthy()
}
