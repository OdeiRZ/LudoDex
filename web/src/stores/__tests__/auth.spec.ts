import { describe, it, expect, vi, beforeEach } from 'vitest'
import { AxiosError } from 'axios'
import { createPinia, setActivePinia } from 'pinia'
import { useAuthStore } from '@/stores/auth'
import { useFriendDetailStore } from '@/stores/friendDetail'
import { useFriendsStore } from '@/stores/friends'
import { useGamesStore } from '@/stores/games'
import { usePlaysStore } from '@/stores/plays'
import { useShareLinkStore } from '@/stores/shareLink'
import { apiClient } from '@/lib/api'

vi.mock('@/lib/api', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/lib/api')>()
  return {
    ...actual,
    apiClient: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
  }
})

const user = {
  id: 1,
  name: 'Odei',
  email: 'odei@example.com',
  bgg_username: null,
  avatar_url: null,
  email_verified_at: null,
  discoverable: false,
  share_activity: true,
  interaction_feedback_enabled: true,
}

describe('useAuthStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
    vi.mocked(apiClient.get).mockReset()
    vi.mocked(apiClient.post).mockReset()
    vi.mocked(apiClient.put).mockReset()
  })

  it('starts unauthenticated when there is no stored token', () => {
    const store = useAuthStore()

    expect(store.isAuthenticated).toBe(false)
    expect(store.user).toBeNull()
  })

  it('logs in, storing the user and token', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { user, token: 'abc123' } })
    const store = useAuthStore()

    await store.login({ email: user.email, password: 'secret' })

    expect(store.user).toEqual(user)
    expect(store.token).toBe('abc123')
    expect(store.isAuthenticated).toBe(true)
    expect(localStorage.getItem('ludodex_token')).toBe('abc123')
    expect(apiClient.post).toHaveBeenCalledWith('/login', {
      email: user.email,
      password: 'secret',
      device_name: 'LudoDex Web',
    })
  })

  it('registers, storing the user and token the same way as login', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { user, token: 'def456' } })
    const store = useAuthStore()

    await store.register({
      name: user.name,
      email: user.email,
      password: 'secret',
      password_confirmation: 'secret',
    })

    expect(store.user).toEqual(user)
    expect(store.token).toBe('def456')
  })

  it('clears the session on logout at once, without waiting for the API, which may fail', async () => {
    vi.mocked(apiClient.post).mockResolvedValueOnce({ data: { user, token: 'abc123' } })
    const store = useAuthStore()
    await store.login({ email: user.email, password: 'secret' })

    vi.mocked(apiClient.post).mockRejectedValueOnce(new Error('network error'))

    store.logout()

    expect(store.user).toBeNull()
    expect(store.token).toBeNull()
    expect(localStorage.getItem('ludodex_token')).toBeNull()
    // El token ya no está guardado: va a mano para que el servidor lo revoque.
    expect(apiClient.post).toHaveBeenLastCalledWith('/logout', null, {
      headers: { Authorization: 'Bearer abc123' },
    })
  })

  it("resets the games, plays and friends stores on logout, so the next account never sees the previous one's data", async () => {
    vi.mocked(apiClient.post).mockResolvedValueOnce({ data: { user, token: 'abc123' } })
    const auth = useAuthStore()
    await auth.login({ email: user.email, password: 'secret' })

    // Simulates what a real session leaves behind: a loaded collection,
    // play history and incoming friend requests sitting in memory, not
    // just the auth state.
    const games = useGamesStore()
    games.collection = [{ id: 'ug1' } as never]
    games.loaded = true
    const plays = usePlaysStore()
    plays.entries = [{ id: 'p1' } as never]
    plays.loaded = true
    const friends = useFriendsStore()
    friends.incomingRequests = [{ id: 1, user: { id: 2 } } as never]
    friends.loaded = true

    vi.mocked(apiClient.post).mockResolvedValueOnce({})
    await auth.logout()

    expect(games.collection).toEqual([])
    expect(games.loaded).toBe(false)
    expect(plays.entries).toEqual([])
    expect(plays.loaded).toBe(false)
    expect(friends.incomingRequests).toEqual([])
    expect(friends.loaded).toBe(false)
  })

  it('also forgets the share link, the friend detail and a pending BGG import on logout', async () => {
    vi.mocked(apiClient.post).mockResolvedValueOnce({ data: { user, token: 'abc123' } })
    const auth = useAuthStore()
    await auth.login({ email: user.email, password: 'secret' })

    const shareLink = useShareLinkStore()
    shareLink.link = { token: 'secreto-de-A' } as never
    shareLink.loaded = true
    const friendDetail = useFriendDetailStore()
    friendDetail.collectionLoaded = true
    localStorage.setItem('ludodex_pending_bgg_import', '42')

    vi.mocked(apiClient.post).mockResolvedValueOnce({})
    await auth.logout()

    expect(shareLink.link).toBeNull()
    expect(shareLink.loaded).toBe(false)
    expect(friendDetail.collectionLoaded).toBe(false)
    expect(localStorage.getItem('ludodex_pending_bgg_import')).toBeNull()
  })

  it('deletes the account sending the password, and clears the local session', async () => {
    vi.mocked(apiClient.delete).mockResolvedValue({ data: '' })
    const auth = useAuthStore()
    auth.setSession(user, 'tok')

    await auth.deleteAccount('secreto-123')

    expect(apiClient.delete).toHaveBeenCalledWith('/user', {
      data: { current_password: 'secreto-123' },
    })
    expect(auth.token).toBeNull()
    expect(auth.user).toBeNull()
  })

  it('updates the profile from the API response', async () => {
    const store = useAuthStore()
    const updated = { ...user, name: 'Nuevo nombre' }
    vi.mocked(apiClient.put).mockResolvedValue({ data: { user: updated } })

    await store.updateProfile({
      name: 'Nuevo nombre',
      email: user.email,
      discoverable: false,
      share_activity: true,
      interaction_feedback_enabled: true,
    })

    expect(store.user).toEqual(updated)
  })

  it('returns the backend message from forgotPassword/resetPassword', async () => {
    const store = useAuthStore()
    vi.mocked(apiClient.post).mockResolvedValue({ data: { message: 'Enviado.' } })

    const message = await store.forgotPassword(user.email)

    expect(message).toBe('Enviado.')
  })

  it('returns the backend message from resendVerificationEmail', async () => {
    const store = useAuthStore()
    vi.mocked(apiClient.post).mockResolvedValue({
      data: { message: 'Te hemos enviado un nuevo enlace de verificación.' },
    })

    const message = await store.resendVerificationEmail()

    expect(message).toBe('Te hemos enviado un nuevo enlace de verificación.')
    expect(apiClient.post).toHaveBeenCalledWith('/email/verification-notification')
  })

  describe('fetchCurrentUser', () => {
    it('does nothing when there is no token', async () => {
      const store = useAuthStore()

      await store.fetchCurrentUser()

      expect(apiClient.get).not.toHaveBeenCalled()
    })

    it('restores the user when the token is still valid', async () => {
      vi.mocked(apiClient.post).mockResolvedValueOnce({ data: { user, token: 'abc123' } })
      const store = useAuthStore()
      await store.login({ email: user.email, password: 'secret' })

      vi.mocked(apiClient.get).mockResolvedValueOnce({ data: user })
      await store.fetchCurrentUser()

      expect(store.user).toEqual(user)
    })

    it('clears the session when the stored token is rejected by the API', async () => {
      vi.mocked(apiClient.post).mockResolvedValueOnce({ data: { user, token: 'abc123' } })
      const store = useAuthStore()
      await store.login({ email: user.email, password: 'secret' })

      vi.mocked(apiClient.get).mockRejectedValueOnce(
        new AxiosError('Unauthorized', 'ERR_BAD_REQUEST', undefined, undefined, {
          status: 401,
        } as never),
      )
      await store.fetchCurrentUser()

      expect(store.user).toBeNull()
      expect(store.token).toBeNull()
    })

    it('keeps the session when /user fails for a reason other than a rejected token', async () => {
      vi.mocked(apiClient.post).mockResolvedValueOnce({ data: { user, token: 'abc123' } })
      const store = useAuthStore()
      await store.login({ email: user.email, password: 'secret' })

      vi.mocked(apiClient.get).mockRejectedValueOnce(new Error('Network Error'))
      await store.fetchCurrentUser()

      expect(store.token).toBe('abc123')
      expect(localStorage.getItem('ludodex_token')).toBe('abc123')
    })
  })
})
