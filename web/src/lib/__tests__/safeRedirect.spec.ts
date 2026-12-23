import { describe, expect, it } from 'vitest'
import { safeRedirect } from '@/lib/safeRedirect'

describe('safeRedirect', () => {
  it('keeps a path inside the app, with its query', () => {
    expect(safeRedirect('/friends/7')).toBe('/friends/7')
    expect(safeRedirect('/plays?tab=stats')).toBe('/plays?tab=stats')
  })

  it('drops anything that could leave the app', () => {
    for (const value of [
      'https://evil.example',
      '//evil.example',
      '/\\evil.example',
      'javascript:alert(1)',
      'friends',
      '',
    ]) {
      expect(safeRedirect(value)).toBeNull()
    }
  })

  it('drops a non-string query value', () => {
    expect(safeRedirect(['/a', '/b'])).toBeNull()
    expect(safeRedirect(undefined)).toBeNull()
  })
})
