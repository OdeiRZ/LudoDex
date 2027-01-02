import { expect, test } from '@playwright/test'
import { bggCsv, createSession, createShareLink, importCsv, signIn } from './session'

// Ninguna pantalla se sale por los lados, del móvil más estrecho a un escritorio, con nombres
// largos y una palabra que no se puede partir. Solo se ve con un navegador: jsdom no maqueta.
const WIDTHS = [320, 375, 560, 768, 1280]

test('no screen scrolls sideways at any width', async ({ page, request }) => {
  test.setTimeout(150_000)
  const session = await createSession(request, 'Una Persona Con Un Nombre Bastante Largo')
  await importCsv(
    request,
    session,
    bggCsv([
      { name: 'Donaudampfschifffahrtselektrizitätenhauptbetriebswerkbauunterbeamten', bggId: 13 },
      { name: 'Un juego con un nombre larguísimo: la edición del vigésimo aniversario', bggId: 14 },
      { name: 'Brass', bggId: 224517, wishlist: true },
    ]),
  )
  const token = await createShareLink(request, session)
  await signIn(page, session)

  const overflowing: string[] = []
  for (const screen of [
    './',
    './picker',
    './plays',
    './friends',
    './profile',
    './import',
    './games/new',
    './privacidad',
    `./c/${token}`,
  ]) {
    await page.goto(screen)
    await page.waitForLoadState('networkidle')
    for (const width of WIDTHS) {
      await page.setViewportSize({ width, height: 800 })
      const extra = await page.evaluate(
        () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
      )
      if (extra > 0) overflowing.push(`${screen} a ${width}px: sobran ${extra}px`)
    }
  }

  // El formulario de partida, abierto.
  await page.goto('./plays')
  await page.getByRole('button', { name: 'Apuntar partida' }).click()
  for (const width of WIDTHS) {
    await page.setViewportSize({ width, height: 800 })
    const extra = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    )
    if (extra > 0) overflowing.push(`formulario de partida a ${width}px: sobran ${extra}px`)
  }

  expect(overflowing).toEqual([])
})
