import { describe, it, expect } from 'vitest'
import { searchText } from '@/lib/searchText'

describe('searchText', () => {
  it('ignores accents, case and surrounding spaces', () => {
    expect(searchText('  El SEÑOR de los Anillos ')).toBe('el senor de los anillos')
    expect(searchText('Señor').includes(searchText('sen'))).toBe(true)
  })
})
