import { test, expect } from '@playwright/test'
import { API_URL } from './constants'
import { bggCsv, createSession, importCsv, signIn } from './session'

// Dos cuentas se hacen amigas y comparan colecciones: el flujo de amistad (buscar,
// solicitar, aceptar) y la comparación "en común / solo tú / solo el otro", que hasta ahora
// solo cubrían los tests de la API. Los juegos llegan por CSV (sin llamar a BGG) para que
// los dos compartan la misma ficha del catálogo.
test('two users become friends and compare their collections', async ({ page, request }) => {
  const ana = await createSession(request, 'Ana E2E')
  const bea = await createSession(request, 'Bea E2E')

  await importCsv(
    request,
    ana,
    bggCsv([
      { name: 'Catan', bggId: 13 },
      { name: 'Azul', bggId: 230802 },
    ]),
  )
  await importCsv(
    request,
    bea,
    bggCsv([
      { name: 'Catan', bggId: 13 },
      { name: 'Carcassonne', bggId: 822 },
    ]),
  )

  // Bea se deja encontrar.
  const madeDiscoverable = await request.put(`${API_URL}/user`, {
    data: { name: bea.name, email: bea.email, discoverable: true },
    headers: bea.authHeaders,
  })
  expect(madeDiscoverable.ok(), await madeDiscoverable.text()).toBeTruthy()

  // Ana la busca por email y le envía la solicitud desde la interfaz.
  await signIn(page, ana)
  await page.goto('./friends')
  await page.getByRole('textbox', { name: /ejemplo\.com/ }).fill(bea.email)
  await page.getByRole('button', { name: 'Buscar', exact: true }).click()
  await expect(page.getByText('Bea E2E')).toBeVisible()
  await page.getByRole('button', { name: 'Enviar solicitud' }).click()
  await expect(page.getByRole('heading', { name: 'Solicitudes enviadas' })).toBeVisible()

  // Bea la acepta.
  const pending = await request.get(`${API_URL}/friends/requests`, { headers: bea.authHeaders })
  const incoming = (await pending.json()).data.incoming as { id: number }[]
  expect(incoming).toHaveLength(1)
  const accepted = await request.post(`${API_URL}/friends/requests/${incoming[0]!.id}/accept`, {
    headers: bea.authHeaders,
  })
  expect(accepted.ok(), await accepted.text()).toBeTruthy()

  // Ana la ve entre sus amigos y abre la comparación.
  await page.reload()
  // El de la lista de amigos, no el "Colección" del menú.
  await page.getByRole('main').getByRole('link', { name: 'Colección' }).click()
  const section = (key: string) => page.locator(`[data-section-key="${key}"]`)
  await expect(section('shared')).toContainText('Catan')
  await expect(section('mineOnly')).toContainText('Azul')
  await expect(section('theirsOnly')).toContainText('Carcassonne')
  await expect(section('shared')).not.toContainText('Azul')
  await expect(section('theirsOnly')).not.toContainText('Catan')
})
