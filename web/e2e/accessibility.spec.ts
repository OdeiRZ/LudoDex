import AxeBuilder from '@axe-core/playwright'
import { expect, test, type Page } from '@playwright/test'
import { API_URL } from './constants'
import { bggCsv, createSession, createShareLink, importCsv, signIn } from './session'

// Accesibilidad (WCAG 2.1 AA) de las pantallas principales, en tema claro y oscuro, con axe
// en un Chrome real. Si falla, el mensaje dice qué regla, dónde y con qué colores.
const NO_MOTION =
  '*, *::before, *::after { transition: none !important; animation: none !important; }'
const PUBLIC_SCREENS = ['./login', './register', './forgot-password', './privacidad']
const PRIVATE_SCREENS = ['./', './picker', './plays', './import', './profile', './friends']

async function violations(page: Page): Promise<string[]> {
  await page.addStyleTag({ content: NO_MOTION })
  const result = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .analyze()

  return result.violations.flatMap((violation) =>
    violation.nodes.map((node) => {
      const data = node.any[0]?.data as
        { fgColor?: string; bgColor?: string; contrastRatio?: number } | undefined
      const colors = data?.fgColor
        ? ` (${data.fgColor} sobre ${data.bgColor} = ${data.contrastRatio})`
        : ''
      return `${violation.id}: ${node.target.join(' ')}${colors}`
    }),
  )
}

async function check(page: Page, where: string, found: string[]) {
  await expect(page.locator('main')).toBeVisible()
  await page.waitForLoadState('networkidle')
  found.push(...(await violations(page)).map((violation) => `${where} → ${violation}`))
}

for (const theme of ['light', 'dark'] as const) {
  test(`main screens pass axe in the ${theme} theme`, async ({ page, request }) => {
    test.setTimeout(150_000)
    const session = await createSession(request)
    // Uno que tiene y uno que quiere: cada uno lleva su etiqueta de color.
    await importCsv(
      request,
      session,
      bggCsv([
        { name: 'Catan', bggId: 13 },
        { name: 'Brass', bggId: 224517, wishlist: true },
      ]),
    )
    const token = await createShareLink(request, session)
    await page.addInitScript((value) => localStorage.setItem('ludodex-theme', value), theme)

    const found: string[] = []

    for (const screen of PUBLIC_SCREENS) {
      await page.goto(screen)
      await check(page, screen, found)
    }

    await page.goto(`./c/${token}`)
    await expect(page.getByText('Catan')).toBeVisible()
    await check(page, 'colección pública', found)

    // Una amiga con la que comparar colección (por la API: el flujo ya lo prueba friends.spec.ts).
    const friend = await createSession(request, 'Amiga E2E')
    await importCsv(request, friend, bggCsv([{ name: 'Azul', bggId: 230802 }]))
    await request.put(`${API_URL}/user`, {
      data: { name: friend.name, email: friend.email, discoverable: true },
      headers: friend.authHeaders,
    })
    const friendId = (
      await (await request.get(`${API_URL}/user`, { headers: friend.authHeaders })).json()
    ).id as number
    await request.post(`${API_URL}/friends/requests`, {
      data: { user_id: friendId },
      headers: session.authHeaders,
    })
    const pending = await request.get(`${API_URL}/friends/requests`, {
      headers: friend.authHeaders,
    })
    const requestId = (await pending.json()).data.incoming[0].id as number
    await request.post(`${API_URL}/friends/requests/${requestId}/accept`, {
      headers: friend.authHeaders,
    })
    const games = await request.get(`${API_URL}/games`, { headers: session.authHeaders })
    const entryId = (await games.json()).data[0].id as string

    await signIn(page, session)
    for (const screen of [
      ...PRIVATE_SCREENS,
      './games/new',
      `./games/${entryId}/edit`,
      `./friends/${friendId}`,
      './no-existe',
    ]) {
      await page.goto(screen)
      await check(page, screen, found)
    }

    // El detalle de un juego (modal) desde la colección.
    await page.goto('./')
    await page.getByRole('button', { name: 'Ver detalles' }).first().click()
    await expect(page.getByRole('dialog')).toBeVisible()
    await check(page, 'detalle del juego', found)

    expect(found).toEqual([])
  })
}
