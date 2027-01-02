import { afterEach, describe, expect, it, vi } from 'vitest'
import { collectionCsv, downloadFile, todayIso } from '@/lib/download'
import { i18n } from '@/i18n'
import { makeEntry } from '@/stores/__tests__/gameFixtures'

const same = (value: string) => value

function csv(entry: ReturnType<typeof makeEntry>, locale: 'es' | 'en' = 'es') {
  const t = (key: string) => i18n.global.t(key, {}, { locale })
  return collectionCsv([entry], locale, t, same, same)
}

describe('collectionCsv', () => {
  it('uses the separator and decimals a Spanish spreadsheet expects, with the UTF-8 mark', () => {
    const text = csv(
      makeEntry({ name: 'Árbol', weight: 2.46, year_published: 2024 }, 'wishlist', {
        plays_count: 3,
        last_played_at: '2026-05-01T00:00:00Z',
      }),
    )
    const [header, row] = text.split('\r\n')

    expect(text.startsWith('\uFEFFNombre;Estado;Año;')).toBe(true)
    expect(row).toContain('Árbol;Lo quiero;2024;')
    expect(row).toContain(';2,46;')
    expect(row).toContain(';3;2026-05-01;')
    expect(row.split(';')).toHaveLength(header.split(';').length)
  })

  it('uses commas and dots in English', () => {
    expect(csv(makeEntry({ name: 'Root', weight: 3.8 }), 'en').split('\r\n')[1]).toMatch(
      /^Root,Own it,.*,3\.8,/,
    )
  })

  it('quotes separators, quotes and line breaks', () => {
    expect(csv(makeEntry({ name: 'Uno; "dos"\ntres' }))).toContain('"Uno; ""dos""\ntres"')
  })

  it('never leaves a name that a spreadsheet would run as a formula', () => {
    for (const name of ['=1+1', '+1', '-1', '@SUM(A1)']) {
      expect(csv(makeEntry({ name })).split('\r\n')[1].startsWith(`'${name}`)).toBe(true)
    }
  })
})

describe('downloadFile', () => {
  afterEach(() => vi.restoreAllMocks())

  it('clicks a link with the file name and leaves nothing in the page', () => {
    vi.stubGlobal('URL', { createObjectURL: () => 'blob:x', revokeObjectURL: vi.fn() })
    let name = ''
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (
      this: HTMLAnchorElement,
    ) {
      name = this.download
    })

    downloadFile('datos.json', '{}', 'application/json')

    expect(name).toBe('datos.json')
    expect(document.querySelector('a[download]')).toBeNull()
    vi.unstubAllGlobals()
  })
})

describe('todayIso', () => {
  it('uses the local day, not the UTC one', () => {
    expect(todayIso(new Date(2027, 0, 2, 0, 30))).toBe('2027-01-02')
    expect(todayIso(new Date(2027, 10, 30, 23, 59))).toBe('2027-11-30')
  })
})
