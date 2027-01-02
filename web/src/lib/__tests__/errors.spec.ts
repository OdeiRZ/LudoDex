import { describe, expect, it } from 'vitest'
import { AxiosError, CanceledError } from 'axios'
import { connectionErrorMessage, requestErrorMessage } from '@/lib/errors'

function failure(status?: number, message?: string) {
  const error = new AxiosError('fallo')
  if (status) error.response = { status, data: { message } } as never
  return error
}

describe('connectionErrorMessage', () => {
  it('tells apart no connection, too many attempts and a server down', () => {
    expect(connectionErrorMessage(failure())).toContain('No hay conexión')
    expect(connectionErrorMessage(failure(429))).toContain('Demasiados intentos')
    expect(connectionErrorMessage(failure(503))).toContain('no responde')
  })

  it('says nothing when the problem is what was typed, or the request was cancelled', () => {
    expect(connectionErrorMessage(failure(422))).toBeNull()
    expect(connectionErrorMessage(new CanceledError())).toBeNull()
    expect(connectionErrorMessage(new Error('otra cosa'))).toBeNull()
  })
})

describe('requestErrorMessage', () => {
  it('shows the reason given by the API', () => {
    expect(requestErrorMessage(failure(422, 'Ese usuario no existe en BGG.'), 'x')).toBe(
      'Ese usuario no existe en BGG.',
    )
    expect(requestErrorMessage(failure(503, 'Hay demasiadas importaciones.'), 'x')).toBe(
      'Hay demasiadas importaciones.',
    )
  })

  it('never shows the internals of a 500 nor the untranslated limit message', () => {
    expect(requestErrorMessage(failure(500, 'SQLSTATE[42P01]'), 'x')).toContain('no responde')
    expect(requestErrorMessage(failure(429, 'Too Many Attempts.'), 'x')).toContain(
      'Demasiados intentos',
    )
  })

  it('falls back to the given text', () => {
    expect(requestErrorMessage(new Error('?'), 'No se ha podido.')).toBe('No se ha podido.')
  })
})
