import { describe, expect, it } from 'vitest'
import es from '@/i18n/es'
import en from '@/i18n/en'

function keysOf(messages: Record<string, unknown>, prefix = ''): string[] {
  return Object.entries(messages).flatMap(([key, value]) =>
    value !== null && typeof value === 'object'
      ? keysOf(value as Record<string, unknown>, `${prefix}${key}.`)
      : [`${prefix}${key}`],
  )
}

// Un texto nuevo en un solo idioma sale como la clave cruda ("profile.foo") en el otro.
describe('locale parity', () => {
  it('has every Spanish key in English and vice versa', () => {
    const esKeys = keysOf(es)
    const enKeys = keysOf(en)

    expect(esKeys.filter((key) => !enKeys.includes(key))).toEqual([])
    expect(enKeys.filter((key) => !esKeys.includes(key))).toEqual([])
  })
})
