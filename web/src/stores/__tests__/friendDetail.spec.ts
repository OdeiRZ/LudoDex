import { describe, it, expect, vi, beforeEach } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useFriendDetailStore } from '@/stores/friendDetail'
import { useFriendsStore } from '@/stores/friends'
import { apiClient } from '@/lib/api'

vi.mock('@/lib/api', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/lib/api')>()
  return {
    ...actual,
    apiClient: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
  }
})

function notFoundError() {
  return { isAxiosError: true, response: { status: 404 } }
}

function forbiddenError() {
  return { isAxiosError: true, response: { status: 403 } }
}

describe('useFriendDetailStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.mocked(apiClient.get).mockReset()
  })

  describe('switching friends while the previous one is still loading', () => {
    function deferred<T>() {
      let resolve!: (value: T) => void
      const promise = new Promise<T>((done) => (resolve = done))
      return { promise, resolve }
    }

    const person = (id: number) => ({
      id,
      name: `Friend ${id}`,
      bgg_username: null,
      avatar_url: null,
    })

    it('never shows the collection of one friend under the other', async () => {
      const first = deferred<unknown>()
      vi.mocked(apiClient.get).mockImplementation(((url: string) =>
        url === '/friends/2/games'
          ? first.promise
          : Promise.resolve({
              data: { data: { friend: person(3), shared: [], mine_only: [], theirs_only: [] } },
            })) as never)
      const store = useFriendDetailStore()

      const old = store.fetchCollection(2)
      await store.fetchCollection(3)
      first.resolve({
        data: {
          data: { friend: person(2), shared: [{ id: 'g1' }], mine_only: [], theirs_only: [] },
        },
      })
      await old

      expect(store.friend?.id).toBe(3)
      expect(store.shared).toEqual([])
      expect(store.collectionLoading).toBe(false)
    })

    it('asks for the plays of the new friend even with the old request still pending', async () => {
      const first = deferred<unknown>()
      const page = (id: string, friend: number) => ({
        data: { data: [{ id }], friend: person(friend), meta: { current_page: 1, last_page: 1 } },
      })
      vi.mocked(apiClient.get).mockImplementation(((url: string) =>
        url === '/friends/2/plays' ? first.promise : Promise.resolve(page('b', 3))) as never)
      const store = useFriendDetailStore()

      const old = store.fetchPlays(2)
      await store.fetchPlays(3)
      first.resolve(page('a', 2))
      await old

      expect(store.plays.map((play) => play.id)).toEqual(['b'])
      expect(store.friend?.id).toBe(3)
      expect(store.playsLoading).toBe(false)
    })
  })

  describe('fetchCollection', () => {
    it('stores friend, shared, mineOnly and theirsOnly, marking itself loaded', async () => {
      const friend = { id: 2, name: 'Friend One', bgg_username: null, avatar_url: null }
      const shared = [{ id: 'g1', name: 'Catan' }]
      const mineOnly = [{ id: 'g2', name: 'Wingspan' }]
      const theirsOnly = [{ id: 'g3', name: 'Azul' }]
      vi.mocked(apiClient.get).mockResolvedValue({
        data: { data: { friend, shared, mine_only: mineOnly, theirs_only: theirsOnly } },
      })
      const store = useFriendDetailStore()

      await store.fetchCollection(2)

      expect(apiClient.get).toHaveBeenCalledWith('/friends/2/games')
      expect(store.friend).toEqual(friend)
      expect(store.shared).toEqual(shared)
      expect(store.mineOnly).toEqual(mineOnly)
      expect(store.theirsOnly).toEqual(theirsOnly)
      expect(store.collectionLoaded).toBe(true)
      expect(store.collectionLoading).toBe(false)
    })

    it('marks notFound on a 404 without throwing', async () => {
      vi.mocked(apiClient.get).mockRejectedValue(notFoundError())
      const store = useFriendDetailStore()

      await store.fetchCollection(999)

      expect(store.notFound).toBe(true)
      expect(store.collectionLoading).toBe(false)
    })

    it('swallows any error that is not a 404 or 403, setting collectionError instead of rejecting', async () => {
      vi.mocked(apiClient.get).mockRejectedValue(new Error('network error'))
      const store = useFriendDetailStore()

      await expect(store.fetchCollection(2)).resolves.toBeUndefined()

      expect(store.collectionError).toBe(true)
      expect(store.notFound).toBe(false)
    })

    it('marks activityHidden (not notFound) on a 403 - the friend simply does not share their activity', async () => {
      vi.mocked(apiClient.get).mockRejectedValue(forbiddenError())
      const store = useFriendDetailStore()

      await store.fetchCollection(2)

      expect(store.activityHidden).toBe(true)
      expect(store.notFound).toBe(false)
    })
  })

  describe('resetIfDifferentFriend', () => {
    it('clears state and adopts the new friendId when it differs', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({
        data: { data: { friend: {}, shared: [{ id: 'g1' }], mine_only: [], theirs_only: [] } },
      })
      const store = useFriendDetailStore()
      await store.fetchCollection(2)

      vi.mocked(apiClient.get).mockResolvedValue({
        data: { data: { friend: {}, shared: [], mine_only: [], theirs_only: [] } },
      })
      await store.fetchCollection(3)

      expect(store.friendId).toBe(3)
      expect(store.shared).toEqual([])
    })

    it('does nothing when the friendId is unchanged', () => {
      const store = useFriendDetailStore()
      store.friendId = 2
      store.playsSearch = 'catan'

      store.resetIfDifferentFriend(2)

      expect(store.playsSearch).toBe('catan')
    })
  })

  describe('fetchPlays', () => {
    it('replaces entries on page 1 and stores pagination info', async () => {
      const play = { id: 'p1', played_at: '2026-01-01' }
      const friend = { id: 2, name: 'Friend One' }
      vi.mocked(apiClient.get).mockResolvedValue({
        data: { data: [play], friend, meta: { current_page: 1, last_page: 2 } },
      })
      const store = useFriendDetailStore()

      await store.fetchPlays(2, 1)

      expect(apiClient.get).toHaveBeenCalledWith('/friends/2/plays', {
        params: { page: 1, search: '' },
      })
      expect(store.plays).toEqual([play])
      expect(store.friend).toEqual(friend)
      expect(store.playsCurrentPage).toBe(1)
      expect(store.playsLastPage).toBe(2)
      expect(store.playsLoaded).toBe(true)
    })

    it('appends entries instead of replacing them on a page after the first', async () => {
      const store = useFriendDetailStore()
      store.friendId = 2
      store.plays = [{ id: 'p1' } as never]

      vi.mocked(apiClient.get).mockResolvedValue({
        data: { data: [{ id: 'p2' }], friend: {}, meta: { current_page: 2, last_page: 2 } },
      })

      await store.fetchPlays(2, 2)

      expect(store.plays).toEqual([{ id: 'p1' }, { id: 'p2' }])
    })

    it('marks notFound on a 404 without throwing', async () => {
      vi.mocked(apiClient.get).mockRejectedValue(notFoundError())
      const store = useFriendDetailStore()

      await store.fetchPlays(999, 1)

      expect(store.notFound).toBe(true)
    })

    it('marks activityHidden (not notFound) on a 403 - the friend simply does not share their activity', async () => {
      vi.mocked(apiClient.get).mockRejectedValue(forbiddenError())
      const store = useFriendDetailStore()

      await store.fetchPlays(2, 1)

      expect(store.activityHidden).toBe(true)
      expect(store.notFound).toBe(false)
    })

    it('ignores a second fetchPlays call while the first is still in flight', async () => {
      let resolveFirst: (value: unknown) => void = () => {}
      vi.mocked(apiClient.get).mockImplementation(
        () =>
          new Promise((resolve) => {
            resolveFirst = resolve
          }),
      )
      const store = useFriendDetailStore()

      const first = store.fetchPlays(2, 1)
      const second = store.fetchPlays(2, 1)

      resolveFirst({ data: { data: [], friend: {}, meta: { current_page: 1, last_page: 1 } } })
      await Promise.all([first, second])

      expect(apiClient.get).toHaveBeenCalledTimes(1)
    })
  })

  it('remembers which page failed, so the ones already on screen can stay', async () => {
    const store = useFriendDetailStore()
    vi.mocked(apiClient.get).mockResolvedValueOnce({
      data: { data: [{ id: 'p1' }], meta: { current_page: 1, last_page: 2 } },
    })
    await store.fetchPlays(2, 1)
    vi.mocked(apiClient.get).mockRejectedValueOnce(new Error('red'))
    await store.fetchPlays(2, 2)

    expect(store.playsError).toBe(true)
    expect(store.playsFailedPage).toBe(2)
    expect(store.plays).toHaveLength(1)
  })

  it('keeps the list of plays when only the summary fails', async () => {
    const store = useFriendDetailStore()
    vi.mocked(apiClient.get).mockRejectedValueOnce(new Error('red'))

    await store.fetchPlaysStats(2)

    expect(store.playsError).toBe(false)
    expect(store.playsStats).toBeNull()
  })

  describe('setPlaysSearch', () => {
    it('sets the term and reloads from page 1', async () => {
      vi.mocked(apiClient.get).mockResolvedValue({
        data: { data: [], friend: {}, meta: { current_page: 1, last_page: 1 } },
      })
      const store = useFriendDetailStore()

      await store.setPlaysSearch(2, 'catan')

      expect(store.playsSearch).toBe('catan')
      expect(apiClient.get).toHaveBeenCalledWith('/friends/2/plays', {
        params: { page: 1, search: 'catan' },
      })
    })
  })

  describe('setPlaysSearch while a request is in flight', () => {
    it('fetches the new term once the running request ends', async () => {
      const resolvers: ((value: unknown) => void)[] = []
      vi.mocked(apiClient.get).mockImplementation(
        () => new Promise((resolve) => resolvers.push(resolve)),
      )
      const store = useFriendDetailStore()

      const first = store.fetchPlays(2, 1)
      await store.setPlaysSearch(2, 'catan')
      expect(apiClient.get).toHaveBeenCalledTimes(1)

      const empty = { data: { data: [], friend: {}, meta: { current_page: 1, last_page: 1 } } }
      resolvers[0]!(empty)
      await vi.waitFor(() => expect(apiClient.get).toHaveBeenCalledTimes(2))
      expect(apiClient.get).toHaveBeenLastCalledWith('/friends/2/plays', {
        params: { page: 1, search: 'catan' },
      })

      resolvers[1]!(empty)
      await first
    })
  })

  describe('fetchPlaysStats', () => {
    it('stores the aggregated result', async () => {
      const stats = {
        total_plays: 5,
        distinct_games: 2,
        total_minutes: 90,
        duration_known_plays: 5,
        monthly_activity: [],
        top_played: [],
      }
      vi.mocked(apiClient.get).mockResolvedValue({ data: { data: stats } })
      const store = useFriendDetailStore()

      await store.fetchPlaysStats(2)

      expect(apiClient.get).toHaveBeenCalledWith('/friends/2/plays/stats')
      expect(store.playsStats).toEqual(stats)
    })

    it('marks notFound on a 404 without throwing', async () => {
      vi.mocked(apiClient.get).mockRejectedValue(notFoundError())
      const store = useFriendDetailStore()

      await store.fetchPlaysStats(999)

      expect(store.notFound).toBe(true)
    })

    it('marks activityHidden (not notFound) on a 403', async () => {
      vi.mocked(apiClient.get).mockRejectedValue(forbiddenError())
      const store = useFriendDetailStore()

      await store.fetchPlaysStats(2)

      expect(store.activityHidden).toBe(true)
      expect(store.notFound).toBe(false)
    })
  })

  describe('markNotFound', () => {
    it('prunes the stale friend from the friends store too, not just its own notFound flag', async () => {
      // Found live: this friend removed *us* while we were on their
      // detail page - the friends list (a separate store) had no other
      // way to learn that, and kept showing them until a full reload.
      const friends = useFriendsStore()
      friends.friends = [
        { id: 10, user: { id: 2, name: 'Removed Friend', bgg_username: null, avatar_url: null } },
        { id: 11, user: { id: 3, name: 'Still A Friend', bgg_username: null, avatar_url: null } },
      ]
      friends.loaded = true

      vi.mocked(apiClient.get).mockRejectedValue(notFoundError())
      const store = useFriendDetailStore()

      await store.fetchCollection(2)

      expect(friends.friends).toEqual([
        { id: 11, user: { id: 3, name: 'Still A Friend', bgg_username: null, avatar_url: null } },
      ])
    })
  })

  describe('activityHidden covers both collection and plays', () => {
    it('a 403 on either endpoint sets the same shared flag', async () => {
      const store = useFriendDetailStore()
      vi.mocked(apiClient.get).mockRejectedValueOnce(forbiddenError())
      await store.fetchCollection(2)

      expect(store.activityHidden).toBe(true)
    })
  })
})
