import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'
import { API_URL } from './constants'
import { addGame, createSession, PASSWORD, signIn } from './session'

// Apuntar partidas a mano, de punta a punta: desde la ficha del juego, corregirla, verla contada en
// la colección y borrarla. Y lo que la cuenta ofrece de sus datos: sesiones y descargas.

test('a play logged from a game can be corrected, counts in the collection and can be deleted', async ({
  page,
  request,
}) => {
  const session = await createSession(request)
  await addGame(request, session, { name: 'Root', status: 'owned' })
  await addGame(request, session, { name: 'Azul', status: 'owned' })
  await signIn(page, session)

  await page.goto('./')
  await page.getByRole('button', { name: 'Ver detalles: Root' }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByText('Sin estrenar')).toBeVisible()
  await dialog.getByRole('button', { name: 'Apuntar partida' }).click()
  await dialog.getByLabel('Veces').fill('2')
  await dialog.getByRole('button', { name: 'Guardar partida' }).click()
  await expect(page.getByText('Partida apuntada.')).toBeVisible()
  await expect(dialog.getByText('Sin estrenar')).toHaveCount(0)
  await page.keyboard.press('Escape')

  // La más jugada, primero.
  await page.getByLabel('Ordenar por').selectOption('plays')
  await expect(page.locator('.game-card h2').first()).toHaveText('Root')
  await expect(page.locator('.game-card').first()).toContainText('2 partidas')

  await page.getByRole('navigation').getByRole('link', { name: 'Partidas' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'Tus partidas' })).toBeFocused()
  await expect(page).toHaveTitle('Tus partidas · LudoDex')
  await page.getByRole('button', { name: 'Editar: Root' }).click()
  await page.getByLabel('Minutos').fill('90')
  await page.getByRole('button', { name: 'Guardar partida' }).click()
  await expect(page.locator('.play-duration')).toHaveText('1 h 30 min')

  await page.getByRole('button', { name: 'Borrar: Root' }).click()
  await page.getByRole('button', { name: '¿Seguro?: Root' }).click()
  await expect(page.getByText('Todavía no tienes partidas.')).toBeVisible()
})

test('the profile lists the open sessions, closes the others and downloads the data', async ({
  page,
  request,
}) => {
  const session = await createSession(request)
  await addGame(request, session, { name: 'Catán; edición especial', status: 'owned' })
  // Otro dispositivo con la misma cuenta.
  const other = await request.post(`${API_URL}/login`, {
    data: { email: session.email, password: PASSWORD, device_name: 'Móvil perdido' },
    headers: { Accept: 'application/json' },
  })
  const otherToken = (await other.json()).token as string
  await signIn(page, session)
  await page.goto('./profile')

  const sessions = page.locator('section', {
    has: page.getByRole('heading', { name: 'Sesiones abiertas' }),
  })
  await expect(sessions.getByText('Este dispositivo')).toBeVisible()
  await sessions.getByRole('button', { name: 'Cerrar: Móvil perdido' }).click()
  await sessions.getByRole('button', { name: '¿Seguro?: Móvil perdido' }).click()
  await expect(page.getByText('Sesión cerrada.')).toBeVisible()
  await expect(sessions.getByText('Móvil perdido')).toHaveCount(0)
  const rejected = await request.get(`${API_URL}/user`, {
    headers: { Authorization: `Bearer ${otherToken}`, Accept: 'application/json' },
  })
  expect(rejected.status()).toBe(401)

  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Colección (CSV)' }).click(),
  ])
  expect(download.suggestedFilename()).toMatch(/^ludodex-coleccion-\d{4}-\d{2}-\d{2}\.csv$/)
  expect(await readFile(await download.path(), 'utf8')).toContain('"Catán; edición especial"')
})
