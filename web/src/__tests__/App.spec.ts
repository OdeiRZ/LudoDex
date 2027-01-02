import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import App from '@/App.vue'
import { useAuthStore } from '@/stores/auth'
import { useFriendsStore } from '@/stores/friends'
import { useGamesStore } from '@/stores/games'
import { useToastStore } from '@/stores/toast'
import { i18n } from '@/i18n'
import { prefetchBootstrap } from '@/lib/bootstrap'

// La petición de arranque (usuario, colección, amigos... en una) tiene sus propias
// pruebas en lib/__tests__/bootstrap.spec.ts: aquí solo se comprueba CUÁNDO la
// arranca App.vue, sin que salga ninguna petición de verdad.
vi.mock('@/lib/bootstrap', () => ({
  prefetchBootstrap: vi.fn(),
  takeBootstrap: vi.fn().mockResolvedValue(null),
  resetBootstrap: vi.fn(),
}))

// Only the routes App.vue itself links to need to exist here - the routed
// view's own behaviour (data fetching, etc.) isn't what these tests cover.
function makeRouter(startPath: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'dashboard', component: { template: '<div>Dashboard</div>' } },
      { path: '/picker', name: 'picker', component: { template: '<div>Picker</div>' } },
      { path: '/plays', name: 'plays', component: { template: '<div>Plays</div>' } },
      { path: '/import', name: 'import-bgg', component: { template: '<div>Import</div>' } },
      { path: '/friends', name: 'friends', component: { template: '<div>Friends</div>' } },
      {
        path: '/friends/:friendId',
        name: 'friend-detail',
        component: { template: '<div>Friend detail</div>' },
      },
      { path: '/profile', name: 'profile', component: { template: '<div>Profile</div>' } },
      { path: '/login', name: 'login', component: { template: '<div>Login</div>' } },
      { path: '/register', name: 'register', component: { template: '<div>Register</div>' } },
      { path: '/privacidad', name: 'privacy', component: { template: '<div>Privacy</div>' } },
    ],
  })
  router.push(startPath)
  return router
}

describe('App', () => {
  // The auth token persists in localStorage across page loads (that's the
  // whole point being tested here) - clear it so one test's session doesn't
  // leak into the next one's "not authenticated" state.
  beforeEach(() => {
    localStorage.clear()
  })

  it('restores the logged-in user on mount, regardless of which page it lands on', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    const fetchSpy = vi.spyOn(auth, 'fetchCurrentUser').mockResolvedValue()
    vi.spyOn(useFriendsStore(), 'fetchAll').mockResolvedValue()

    const router = makeRouter('/picker')
    await router.isReady()
    mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(fetchSpy).toHaveBeenCalled()
  })

  it('does not fetch the user when not authenticated', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    const fetchSpy = vi.spyOn(auth, 'fetchCurrentUser')

    const router = makeRouter('/login')
    await router.isReady()
    mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(fetchSpy).not.toHaveBeenCalled()
  })

  it('shows a reminder to verify the email for an authenticated user who has not verified yet', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    auth.user = {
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
    vi.spyOn(useFriendsStore(), 'fetchAll').mockResolvedValue()

    const router = makeRouter('/')
    await router.isReady()
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(wrapper.find('.verify-banner').exists()).toBe(true)
    expect(wrapper.find('.verify-banner').text()).toContain('odei@example.com')
  })

  it('hides the verification reminder once the email is verified', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    auth.user = {
      id: 1,
      name: 'Odei',
      email: 'odei@example.com',
      bgg_username: null,
      avatar_url: null,
      email_verified_at: '2026-09-08T00:00:00.000000Z',
      discoverable: false,
      share_activity: true,
      interaction_feedback_enabled: true,
    }
    vi.spyOn(useFriendsStore(), 'fetchAll').mockResolvedValue()

    const router = makeRouter('/')
    await router.isReady()
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(wrapper.find('.verify-banner').exists()).toBe(false)
  })

  it('resends the verification email and shows the backend message', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    auth.user = {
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
    const resendSpy = vi
      .spyOn(auth, 'resendVerificationEmail')
      .mockResolvedValue('Te hemos enviado un nuevo enlace de verificación.')
    vi.spyOn(useFriendsStore(), 'fetchAll').mockResolvedValue()

    const router = makeRouter('/')
    await router.isReady()
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    await wrapper.find('.verify-banner button').trigger('click')
    await flushPromises()

    expect(resendSpy).toHaveBeenCalled()
    expect(wrapper.find('.verify-banner').text()).toContain(
      'Te hemos enviado un nuevo enlace de verificación.',
    )
  })

  it('does not re-fetch a user the store already has', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    auth.user = {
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
    const fetchSpy = vi.spyOn(auth, 'fetchCurrentUser')
    vi.spyOn(useFriendsStore(), 'fetchAll').mockResolvedValue()

    const router = makeRouter('/picker')
    await router.isReady()
    mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(fetchSpy).not.toHaveBeenCalled()
  })

  it('links the avatar to the profile once the user is fetched', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    vi.spyOn(auth, 'fetchCurrentUser').mockImplementation(async () => {
      auth.user = {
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
    })
    vi.spyOn(useFriendsStore(), 'fetchAll').mockResolvedValue()

    const router = makeRouter('/picker')
    await router.isReady()
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    // No name text next to it (asked for directly - see App.vue's own
    // comment on .user-name) - just the avatar itself, initial-fallback
    // here since avatar_url is null.
    const profileLink = wrapper.find('.user-name')
    expect(profileLink.attributes('href')).toBe('/profile')
    expect(profileLink.text()).toBe('O')
  })

  it('shows a friends nav link (in both primary and mobile nav) when authenticated', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    auth.user = {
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
    vi.spyOn(useFriendsStore(), 'fetchAll').mockResolvedValue()

    const router = makeRouter('/')
    await router.isReady()
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(wrapper.find('.primary-nav a[href="/friends"]').exists()).toBe(true)

    // The mobile nav is only rendered once the burger menu is open.
    await wrapper.find('.hamburger-btn').trigger('click')
    await flushPromises()
    expect(wrapper.find('.mobile-nav a[href="/friends"]').exists()).toBe(true)
  })

  it("marks the friends nav link active on a friend's own detail page too, not just /friends itself", async () => {
    // RouterLink's own router-link-exact-active only matches the
    // 'friends' route exactly - without App.vue's own extra check,
    // opening a friend's shared collection/plays looked like leaving
    // Amigos entirely in the nav.
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    auth.user = {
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
    vi.spyOn(useFriendsStore(), 'fetchAll').mockResolvedValue()

    const router = makeRouter('/friends/42')
    await router.isReady()
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(wrapper.find('.primary-nav a[href="/friends"]').classes()).toContain(
      'router-link-exact-active',
    )
  })

  it('does not show the friends nav link when not authenticated', async () => {
    setActivePinia(createPinia())

    const router = makeRouter('/login')
    await router.isReady()
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(wrapper.find('.primary-nav').exists()).toBe(false)
  })

  it('loads incoming friend requests on mount when authenticated', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    const friends = useFriendsStore()
    const fetchSpy = vi.spyOn(friends, 'fetchAll').mockResolvedValue()

    const router = makeRouter('/')
    await router.isReady()
    mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(fetchSpy).toHaveBeenCalled()
  })

  it('does not load friend requests when not authenticated', async () => {
    setActivePinia(createPinia())
    const friends = useFriendsStore()
    const fetchSpy = vi.spyOn(friends, 'fetchAll')

    const router = makeRouter('/login')
    await router.isReady()
    mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(fetchSpy).not.toHaveBeenCalled()
  })

  it('shows a notification dot on the friends nav link when there are incoming requests', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    const friends = useFriendsStore()
    vi.spyOn(friends, 'fetchAll').mockImplementation(async () => {
      friends.incomingRequests = [
        { id: 1, user: { id: 2, name: 'Friend One', bgg_username: null, avatar_url: null } },
      ]
    })

    const router = makeRouter('/')
    await router.isReady()
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(wrapper.find('.primary-nav .nav-badge').exists()).toBe(true)

    await wrapper.find('.hamburger-btn').trigger('click')
    await flushPromises()
    expect(wrapper.find('.mobile-nav .nav-badge').exists()).toBe(true)
  })

  it('does not show a notification dot when there are no incoming requests', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    const friends = useFriendsStore()
    vi.spyOn(friends, 'fetchAll').mockResolvedValue()

    const router = makeRouter('/')
    await router.isReady()
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(wrapper.find('.nav-badge').exists()).toBe(false)
  })

  it('refreshes incoming requests on every navigation, not just once on mount', async () => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'a-token'
    const friends = useFriendsStore()
    vi.spyOn(friends, 'fetchAll').mockResolvedValue()
    const refreshSpy = vi.spyOn(friends, 'refreshIncomingRequests').mockResolvedValue()

    const router = makeRouter('/')
    await router.isReady()
    mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()
    refreshSpy.mockClear()

    // A friend request arriving while already browsing never showed up
    // until an explicit page reload recreated the Pinia store from scratch
    // (found live) - the fix is this refetch on every in-app navigation,
    // not just the one-time fetchAll() on mount/login.
    await router.push('/plays')
    await flushPromises()

    expect(refreshSpy).toHaveBeenCalled()
  })

  it('does not refresh incoming requests on navigation when not authenticated', async () => {
    setActivePinia(createPinia())
    const friends = useFriendsStore()
    const refreshSpy = vi.spyOn(friends, 'refreshIncomingRequests')

    const router = makeRouter('/login')
    await router.isReady()
    mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    await router.push('/register')
    await flushPromises()

    expect(refreshSpy).not.toHaveBeenCalled()
  })

  it('rolls the brand dice when a success toast fires, not on an error one', async () => {
    setActivePinia(createPinia())
    const router = makeRouter('/login')
    await router.isReady()
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    const dice = () => wrapper.find('.brand-dice')
    expect(dice().classes()).not.toContain('roll')

    const toast = useToastStore()
    toast.show('Juego guardado.', 'success')
    await flushPromises()
    // requestAnimationFrame runs the class toggle outside Vue's own
    // microtask queue - flushPromises() alone doesn't wait for it.
    await new Promise((resolve) => requestAnimationFrame(resolve))
    await flushPromises()

    expect(dice().classes()).toContain('roll')
  })

  it('does not roll the brand dice for an error toast', async () => {
    setActivePinia(createPinia())
    const router = makeRouter('/login')
    await router.isReady()
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    const toast = useToastStore()
    toast.show('No se ha podido guardar.', 'error')
    await flushPromises()
    await new Promise((resolve) => requestAnimationFrame(resolve))
    await flushPromises()

    expect(wrapper.find('.brand-dice').classes()).not.toContain('roll')
  })

  describe('bootstrap request', () => {
    beforeEach(() => {
      vi.mocked(prefetchBootstrap).mockClear()
    })

    it('starts it once, before the friends store asks for its own data, when there is a session', async () => {
      setActivePinia(createPinia())
      const auth = useAuthStore()
      auth.token = 'a-token'
      vi.spyOn(auth, 'fetchCurrentUser').mockResolvedValue()
      const order: string[] = []
      vi.mocked(prefetchBootstrap).mockImplementation(() => void order.push('prefetch'))
      vi.spyOn(useFriendsStore(), 'fetchAll').mockImplementation(
        async () => void order.push('friends'),
      )

      const router = makeRouter('/picker')
      await router.isReady()
      mount(App, { global: { plugins: [router, i18n] } })
      await flushPromises()

      expect(prefetchBootstrap).toHaveBeenCalledTimes(1)
      expect(order).toEqual(['prefetch', 'friends'])
    })

    it('does not start it without a session', async () => {
      setActivePinia(createPinia())

      const router = makeRouter('/login')
      await router.isReady()
      mount(App, { global: { plugins: [router, i18n] } })
      await flushPromises()

      expect(prefetchBootstrap).not.toHaveBeenCalled()
    })
  })

  describe('moving between pages', () => {
    async function mountAt(path: string) {
      setActivePinia(createPinia())
      const auth = useAuthStore()
      auth.token = 'a-token'
      vi.spyOn(auth, 'fetchCurrentUser').mockResolvedValue()
      const friends = useFriendsStore()
      vi.spyOn(friends, 'fetchAll').mockResolvedValue()
      vi.spyOn(friends, 'refreshIncomingRequests').mockResolvedValue()

      const router = createRouter({
        history: createMemoryHistory(),
        routes: [
          ...['dashboard', 'plays', 'friends', 'profile', 'privacy'].map((name) => ({
            path: `/${name}`,
            name,
            component: { template: `<h1>${name}</h1><button>${name}</button>` },
            meta: { titleKey: `${name}.title` },
          })),
          { path: '/picker', name: 'picker', component: { template: '<p>picker</p>' } },
        ],
      })
      router.push(path)
      await router.isReady()
      const wrapper = mount(App, {
        attachTo: document.body,
        global: { plugins: [router, i18n] },
      })
      await flushPromises()
      return { wrapper, router, friends }
    }

    it('names each page in the title, in the active language', async () => {
      const { wrapper, router } = await mountAt('/plays')
      expect(document.title).toBe('Tus partidas · LudoDex')

      i18n.global.locale.value = 'en'
      await wrapper.vm.$nextTick()
      expect(document.title).toBe('Your plays · LudoDex')
      i18n.global.locale.value = 'es'

      await router.push('/picker')
      await flushPromises()
      expect(document.title).toBe('LudoDex')
      wrapper.unmount()
    })

    it('moves the focus to the heading of the new page, but not on the first load', async () => {
      const { wrapper, router } = await mountAt('/plays')
      expect(document.activeElement).toBe(document.body)

      await router.push('/friends')
      await flushPromises()
      expect(document.activeElement?.tagName).toBe('H1')
      expect(document.activeElement?.textContent).toBe('friends')

      // Sin título todavía (una vista que carga), el contenido.
      await router.push('/picker')
      await flushPromises()
      expect(document.activeElement?.id).toBe('content')

      // Solo cambia la consulta: se deja donde esté.
      wrapper.find<HTMLButtonElement>('.logout-btn').element.focus()
      await router.push('/picker?x=1')
      await flushPromises()
      expect(document.activeElement?.classList.contains('logout-btn')).toBe(true)
      wrapper.unmount()
    })

    it('offers to skip the navigation as the first thing with the keyboard', async () => {
      const { wrapper } = await mountAt('/plays')
      const link = wrapper.find('a')
      expect(link.text()).toBe('Saltar al contenido')

      await link.trigger('click')
      expect(document.activeElement?.textContent).toBe('plays')
      wrapper.unmount()
    })

    it('closes the mobile menu with Escape and gives the focus back to its button', async () => {
      const { wrapper } = await mountAt('/plays')
      const button = wrapper.find('.hamburger-btn')
      await button.trigger('click')
      const menu = wrapper.find('.mobile-nav')
      expect(button.attributes('aria-controls')).toBe(menu.attributes('id'))

      await menu.find('a').trigger('keydown', { key: 'Escape' })
      expect(wrapper.find('.mobile-nav').exists()).toBe(false)
      expect(document.activeElement).toBe(button.element)
      wrapper.unmount()
    })

    it('says how many friend requests the dot stands for', async () => {
      const { wrapper, friends } = await mountAt('/plays')
      friends.incomingRequests = [{ id: 1 }] as never
      await wrapper.vm.$nextTick()

      expect(wrapper.find('.primary-nav .nav-link-with-badge').text()).toContain(
        '(1 solicitud pendiente)',
      )
      wrapper.unmount()
    })
  })

  it('resumes a pending BGG import on any page and says when it is done', async () => {
    setActivePinia(createPinia())
    localStorage.setItem('ludodex_pending_bgg_import', 'import-1')
    const auth = useAuthStore()
    auth.token = 'a-token'
    vi.spyOn(auth, 'fetchCurrentUser').mockResolvedValue()
    vi.spyOn(useFriendsStore(), 'fetchAll').mockResolvedValue()
    vi.spyOn(useGamesStore(), 'fetchAll').mockResolvedValue()
    const pollSpy = vi.spyOn(useGamesStore(), 'pollBggImport').mockResolvedValue({
      id: 'import-1',
      bgg_username: 'odei',
      status: 'completed',
      imported_count: 12,
      removed_count: 1,
      error_message: null,
    })

    const router = makeRouter('/picker')
    await router.isReady()
    mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(pollSpy).toHaveBeenCalledWith('import-1')
    expect(useToastStore().message).toBe(
      'Importación completada: 12 juegos añadidos o actualizados. 1 juego quitado porque ya no está en tu BGG.',
    )
    expect(localStorage.getItem('ludodex_pending_bgg_import')).toBeNull()
  })
})
