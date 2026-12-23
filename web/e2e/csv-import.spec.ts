import { test, expect } from '@playwright/test'
import { bggCsv, createSession, signIn } from './session'

// La importación desde el CSV de BGG por la interfaz: subir el archivo, ver el resultado y
// encontrar los juegos en la colección.
test('importing a BGG CSV from the import page fills the collection', async ({ page, request }) => {
  const session = await createSession(request)
  await signIn(page, session)
  await page.goto('./import')

  await page.getByRole('tab', { name: 'Desde CSV' }).click()
  await page.getByLabel('Archivo CSV').setInputFiles({
    name: 'collection.csv',
    mimeType: 'text/csv',
    buffer: Buffer.from(
      bggCsv([
        { name: 'Catan', bggId: 13 },
        { name: 'Azul', bggId: 230802 },
      ]),
    ),
  })
  await page.getByRole('button', { name: 'Importar CSV' }).click()
  await expect(page.getByText('Importados 2 juegos.')).toBeVisible()

  await page.goto('./')
  await expect(page.getByText('Catan')).toBeVisible()
  await expect(page.getByText('Azul')).toBeVisible()
})
