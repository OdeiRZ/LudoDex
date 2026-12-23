import { describe, expect, it } from 'vitest'
import { apiClient, LONG_REQUEST_TIMEOUT_MS, REQUEST_TIMEOUT_MS } from '@/lib/api'

describe('apiClient timeout', () => {
  it('gives up on a request that never answers instead of waiting forever', () => {
    expect(apiClient.defaults.timeout).toBe(REQUEST_TIMEOUT_MS)
    expect(REQUEST_TIMEOUT_MS).toBeGreaterThan(0)
  })

  it('leaves the long imports more time than the server allows them (300 s)', () => {
    expect(LONG_REQUEST_TIMEOUT_MS).toBeGreaterThan(300_000)
  })
})
