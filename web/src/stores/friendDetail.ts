import { defineStore } from 'pinia'
import { isAxiosError } from 'axios'
import { apiClient } from '@/lib/api'
import { useFriendsStore, type Friend } from './friends'
import type { Game } from './games'
import type { Play, PlaysStats } from './plays'

interface FriendDetailState {
  friendId: number | null
  friend: Friend | null
  notFound: boolean
  activityHidden: boolean
  collectionError: boolean
  playsError: boolean
  /** Ver plays.ts (failedPage): si no es la primera, la lista que ya se ve sigue valiendo. */
  playsFailedPage: number | null
  shared: Game[]
  mineOnly: Game[]
  theirsOnly: Game[]
  collectionLoading: boolean
  collectionLoaded: boolean
  plays: Play[]
  playsLoading: boolean
  playsLoaded: boolean
  playsCurrentPage: number
  playsLastPage: number
  playsSearch: string
  /** Ver plays.ts (searchDirty): una búsqueda escrita con una petición en curso. */
  playsSearchDirty: boolean
  playsStats: PlaysStats | null
}

// Sube cada vez que se cambia de amigo: una respuesta que llega con otra generación es de alguien
// que ya no está en pantalla, y se pintaba su colección bajo el nombre del que sí.
let generation = 0

export const useFriendDetailStore = defineStore('friendDetail', {
  state: (): FriendDetailState => ({
    friendId: null,
    friend: null,
    notFound: false,
    activityHidden: false,
    collectionError: false,
    playsError: false,
    playsFailedPage: null,
    shared: [],
    mineOnly: [],
    theirsOnly: [],
    collectionLoading: false,
    collectionLoaded: false,
    plays: [],
    playsLoading: false,
    playsLoaded: false,
    playsCurrentPage: 1,
    playsLastPage: 1,
    playsSearch: '',
    playsSearchDirty: false,
    playsStats: null,
  }),

  actions: {
    /** Navigating from one friend's detail page to another's without the
     * component unmounting (e.g. via router-link inside this same view)
     * would otherwise leave the previous friend's collection/plays
     * showing while the new ones load. */
    resetIfDifferentFriend(friendId: number) {
      if (this.friendId === friendId) return
      generation++
      this.$reset()
      this.friendId = friendId
    },

    /** Dice si lo que se pida ahora sigue siendo del amigo en pantalla cuando llegue. También deja
     * de serlo al cerrar la sesión ($reset() deja friendId a null). */
    currentGuard(friendId: number): () => boolean {
      const own = generation
      return () => own === generation && this.friendId === friendId
    },

    /** A 404 here means the friendship no longer exists (e.g. this
     * friend removed *us* while we were on their detail page - see
     * fetchCollection()'s own comment on what a 404 means). Without
     * this, the friends list (a separate store, fetched once and then
     * only re-fetched when not yet `loaded`) kept showing the friend who
     * just removed us until a full reload - found live: the friends list
     * doesn't itself learn about this 404, so it never had a reason to
     * drop the stale entry on its own. */
    markNotFound(friendId: number) {
      if (this.friendId === friendId) this.notFound = true

      const friends = useFriendsStore()
      friends.friends = friends.friends.filter((entry) => entry.user.id !== friendId)
    },

    async fetchCollection(friendId: number) {
      this.resetIfDifferentFriend(friendId)
      const isCurrent = this.currentGuard(friendId)
      this.collectionLoading = true
      this.collectionError = false
      try {
        const { data } = await apiClient.get(`/friends/${friendId}/games`)
        if (!isCurrent()) return
        this.friend = data.data.friend
        this.shared = data.data.shared
        this.mineOnly = data.data.mine_only
        this.theirsOnly = data.data.theirs_only
        this.collectionLoaded = true
      } catch (err) {
        // A 404 here is never distinguishable between "no such friend" and
        // "exists but isn't an accepted friend" - the backend already
        // guarantees that (see FriendshipService::resolveAcceptedFriend()),
        // so this never tries to show a different message per cause either.
        // A 403 is different: you ARE accepted friends (something this
        // page already knows independently, since you got here via the
        // friends list), but this friend has turned off activity sharing
        // - the whole page still isn't hidden, just the collection/plays
        // sections (see activityHidden vs. notFound, and
        // FriendCollectionController::index()'s own comment on why it's
        // 403 and not 404).
        if (isAxiosError(err) && err.response?.status === 404) {
          this.markNotFound(friendId)
        } else if (!isCurrent()) {
          return
        } else if (isAxiosError(err) && err.response?.status === 403) {
          this.activityHidden = true
        } else {
          // Swallowed, not rethrown: called fire-and-forget from
          // FriendDetailView's onMounted/watch, with no try/catch of its
          // own - see the identical reasoning in games.ts's fetchAll().
          // collectionLoaded stays false so the view can distinguish
          // "still loading" from "failed" via collectionError.
          this.collectionError = true
        }
      } finally {
        if (isCurrent()) this.collectionLoading = false
      }
    },

    async fetchPlays(friendId: number, page = 1) {
      this.resetIfDifferentFriend(friendId)
      if (this.playsLoading) return
      const isCurrent = this.currentGuard(friendId)
      this.playsLoading = true
      this.playsError = false
      try {
        const { data } = await apiClient.get(`/friends/${friendId}/plays`, {
          params: { page, search: this.playsSearch },
        })
        if (!isCurrent()) return
        this.friend = this.friend ?? data.friend
        this.plays = page === 1 ? data.data : [...this.plays, ...data.data]
        this.playsCurrentPage = data.meta.current_page
        this.playsLastPage = data.meta.last_page
        this.playsLoaded = true
      } catch (err) {
        // See fetchCollection()'s own comment for why 403 (activityHidden)
        // and 404 (notFound) are kept separate.
        if (isAxiosError(err) && err.response?.status === 404) {
          this.markNotFound(friendId)
        } else if (!isCurrent()) {
          return
        } else if (isAxiosError(err) && err.response?.status === 403) {
          this.activityHidden = true
        } else {
          // Swallowed, not rethrown - see fetchCollection()'s identical
          // reasoning. playsLoaded stays false so the view can tell
          // "still loading" from "failed" via playsError.
          this.playsError = true
          this.playsFailedPage = page
        }
      } finally {
        if (isCurrent()) this.playsLoading = false
      }

      if (isCurrent() && this.playsSearchDirty) {
        this.playsSearchDirty = false
        await this.fetchPlays(friendId, 1)
      }
    },

    async setPlaysSearch(friendId: number, term: string) {
      // resetIfDifferentFriend() first, not after: fetchPlays() below also
      // calls it, and if this is the very first call for this friendId
      // (friendId not set yet) that reset would otherwise wipe the search
      // term right back out immediately after setting it.
      this.resetIfDifferentFriend(friendId)
      this.playsSearch = term

      if (this.playsLoading) {
        this.playsSearchDirty = true
        return
      }

      await this.fetchPlays(friendId, 1)
    },

    async fetchPlaysStats(friendId: number) {
      this.resetIfDifferentFriend(friendId)
      const isCurrent = this.currentGuard(friendId)
      try {
        const { data } = await apiClient.get(`/friends/${friendId}/plays/stats`)
        if (!isCurrent()) return
        this.playsStats = data.data
      } catch (err) {
        if (isAxiosError(err) && err.response?.status === 404) {
          this.markNotFound(friendId)
        } else if (!isCurrent()) {
          return
        } else if (isAxiosError(err) && err.response?.status === 403) {
          this.activityHidden = true
        }
        // Cualquier otro fallo se calla: el resumen es un extra y se vuelve a pedir al abrir la
        // pestaña. Marcar playsError escondía la lista de partidas, que sí había llegado.
      }
    },
  },
})
