import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ImportBggView from '@/views/ImportBggView.vue'
import { useAuthStore } from '@/stores/auth'
import { useBggImportStore } from '@/stores/bggImport'
import { useGamesStore, type BggCsvImportResult, type BggImportStatus } from '@/stores/games'
import { usePlaysStore } from '@/stores/plays'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import { i18n } from '@/i18n'

// Only the query param matters here (used to preselect the Plays tab) -
// a real router is overkill when every other test in this file already
// gets by with RouterLink stubbed out.
let routeQuery: Record<string, string> = {}
vi.mock('vue-router', async (importOriginal) => {
  const actual = await importOriginal<typeof import('vue-router')>()
  return { ...actual, useRoute: () => ({ query: routeQuery }) }
})

const pendingImport: BggImportStatus = {
  id: 'import-1',
  bgg_username: 'odei',
  status: 'pending',
  imported_count: null,
  error_message: null,
}

function mountImport(bggUsername?: string | null) {
  setActivePinia(createPinia())
  const store = useGamesStore()
  const playsStore = usePlaysStore()
  const authStore = useAuthStore()
  if (bggUsername !== undefined) {
    authStore.user = {
      id: 1,
      name: 'Odei',
      email: 'odei@example.com',
      bgg_username: bggUsername,
      avatar_url: null,
      email_verified_at: null,
      discoverable: false,
      share_activity: true,
      interaction_feedback_enabled: true,
    }
  }

  const wrapper = mount(ImportBggView, {
    global: { stubs: { RouterLink: true }, plugins: [i18n] },
  })

  return { wrapper, store, playsStore, authStore }
}

async function submitUsername(
  wrapper: ReturnType<typeof mountImport>['wrapper'],
  username = 'odei',
) {
  await wrapper.find('#bgg_username').setValue(username)
  await wrapper.find('form').trigger('submit')
  await flushPromises()
}

async function submitCsv(wrapper: ReturnType<typeof mountImport>['wrapper']) {
  await wrapper.find('[role="tab"]:nth-of-type(2)').trigger('click')

  const file = new File(['objectname,objectid'], 'collection.csv', { type: 'text/csv' })
  const input = wrapper.find('#csv_file')
  Object.defineProperty(input.element, 'files', { value: [file] })
  await input.trigger('change')

  await wrapper.find('form').trigger('submit')
  await flushPromises()
}

async function submitPlaysUsername(
  wrapper: ReturnType<typeof mountImport>['wrapper'],
  username = 'odei',
) {
  await wrapper.find('[role="tab"]:nth-of-type(3)').trigger('click')
  await wrapper.find('#plays_bgg_username').setValue(username)
  await wrapper.find('form').trigger('submit')
  await flushPromises()
}

describe('ImportBggView', () => {
  beforeEach(() => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    // The pending-import id persisted to localStorage is what the next
    // couple of describe blocks are actually testing, but it would just
    // as easily leak in from any *other* test here that submits and never
    // reaches a terminal status (e.g. the unmount test below) - every test
    // in this file starts from a clean slate instead.
    localStorage.clear()
    setActivePinia(createPinia())
    useBggImportStore().cancel()
    routeQuery = {}
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('shows the pending state and keeps polling until the import completes', async () => {
    const { wrapper, store } = mountImport()
    vi.spyOn(store, 'startBggImport').mockResolvedValue({
      id: 'import-1',
      bgg_username: 'odei',
      status: 'pending',
      imported_count: null,
      error_message: null,
    })
    const pollSpy = vi.spyOn(store, 'pollBggImport').mockResolvedValue({
      id: 'import-1',
      bgg_username: 'odei',
      status: 'completed',
      imported_count: 12,
      error_message: null,
    })
    const fetchAllSpy = vi.spyOn(store, 'fetchAll').mockResolvedValue()

    await submitUsername(wrapper)

    expect(wrapper.find('[role="status"]').exists()).toBe(true)
    expect(pollSpy).not.toHaveBeenCalled()
    expect(localStorage.getItem('ludodex_pending_bgg_import')).toBe('import-1')

    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()

    expect(pollSpy).toHaveBeenCalledWith('import-1')
    expect(wrapper.text()).toContain('Importación completada: 12 juegos añadidos o actualizados.')
    expect(fetchAllSpy).toHaveBeenCalled()
    expect(localStorage.getItem('ludodex_pending_bgg_import')).toBeNull()
  })

  it('shows the failure state with the backend message when the import fails while pending', async () => {
    const { wrapper, store } = mountImport()
    vi.spyOn(store, 'startBggImport').mockResolvedValue({
      id: 'import-1',
      bgg_username: 'odei',
      status: 'pending',
      imported_count: null,
      error_message: null,
    })
    vi.spyOn(store, 'pollBggImport').mockResolvedValue({
      id: 'import-1',
      bgg_username: 'odei',
      status: 'failed',
      imported_count: null,
      error_message: 'Ese usuario de BGG no existe.',
    })

    await submitUsername(wrapper)
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()

    expect(wrapper.text()).toContain('Ese usuario de BGG no existe.')
    expect(wrapper.find('#bgg_username').exists()).toBe(true)
  })

  it('shows a generic error when starting the import is rejected outright', async () => {
    const { wrapper, store } = mountImport()
    vi.spyOn(store, 'startBggImport').mockRejectedValue({
      isAxiosError: true,
      response: { status: 422, data: {} },
    })

    await submitUsername(wrapper)

    expect(wrapper.text()).toContain('No se ha podido iniciar la importación.')
  })

  it('retries starting the import after a network hiccup instead of failing outright', async () => {
    const { wrapper, store } = mountImport()
    const startSpy = vi
      .spyOn(store, 'startBggImport')
      .mockRejectedValueOnce(new Error('network error'))
      .mockResolvedValueOnce({
        id: 'import-1',
        bgg_username: 'odei',
        status: 'pending',
        imported_count: null,
        error_message: null,
      })
    vi.spyOn(store, 'pollBggImport').mockResolvedValue({
      id: 'import-1',
      bgg_username: 'odei',
      status: 'pending',
      imported_count: null,
      error_message: null,
    })

    await submitUsername(wrapper)

    // Still the pending screen, not a form with an error - a dropped
    // connection while starting shouldn't read as "couldn't start" when it
    // may well have gone through.
    expect(wrapper.find('[role="status"]').exists()).toBe(true)
    expect(wrapper.find('#bgg_username').exists()).toBe(false)

    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()

    expect(startSpy).toHaveBeenCalledTimes(2)
    expect(localStorage.getItem('ludodex_pending_bgg_import')).toBe('import-1')

    // Otherwise this listener (stuck "pending" forever, since polling is
    // mocked to always resolve pending) leaks into every later test in
    // this file - see the same note on the "resuming a pending import"
    // tests above.
    wrapper.unmount()
  })

  // El sondeo es lo que hace avanzar la importación en el servidor: si parase al salir de la
  // pantalla, se quedaría a medias hasta volver a entrar.
  it('keeps polling after leaving the screen, and shows the form again when coming back once done', async () => {
    const { wrapper, store } = mountImport()
    vi.spyOn(store, 'startBggImport').mockResolvedValue(pendingImport)
    vi.spyOn(store, 'pollBggImport').mockResolvedValue({
      ...pendingImport,
      status: 'completed',
      imported_count: 12,
    })
    const fetchAllSpy = vi.spyOn(store, 'fetchAll').mockResolvedValue()

    await submitUsername(wrapper)
    wrapper.unmount()
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()

    expect(useBggImportStore().phase).toBe('completed')
    expect(fetchAllSpy).toHaveBeenCalledWith({ changed: true })

    const again = mount(ImportBggView, { global: { stubs: { RouterLink: true }, plugins: [i18n] } })
    expect(again.find('#bgg_username').exists()).toBe(true)
  })

  it('asks to remove the games no longer on BGG only when the box is ticked, and says how many', async () => {
    const { wrapper, store } = mountImport()
    const startSpy = vi.spyOn(store, 'startBggImport').mockResolvedValue({
      ...pendingImport,
      status: 'completed',
      imported_count: 12,
      removed_count: 2,
    })
    vi.spyOn(store, 'fetchAll').mockResolvedValue()

    await wrapper.find('#remove_missing').setValue(true)
    await submitUsername(wrapper)

    expect(startSpy).toHaveBeenCalledWith('odei', true)
    expect(wrapper.text()).toContain('2 juegos quitados porque ya no están en tu BGG.')
  })

  // A backgrounded tab getting suspended (or just reloaded to free memory)
  // loses every local ref - the persisted id in localStorage is the only
  // thing that survives, which is exactly what these cover.
  describe('resuming a pending import after a reload', () => {
    // mountImport() mounts as part of setup, which fires onMounted (and
    // so a real, unmocked pollBggImport call) before a spy attached
    // afterwards could intercept it - these need the store spied on
    // first, so setup is inlined instead of going through that helper.
    function mountWithPendingImport() {
      setActivePinia(createPinia())
      const store = useGamesStore()
      return {
        store,
        mount: () =>
          mount(ImportBggView, { global: { stubs: { RouterLink: true }, plugins: [i18n] } }),
      }
    }

    it('picks the import back up on mount instead of showing a blank form', async () => {
      localStorage.setItem('ludodex_pending_bgg_import', 'import-1')
      const { store, mount: doMount } = mountWithPendingImport()
      const pollSpy = vi.spyOn(store, 'pollBggImport').mockResolvedValue({
        id: 'import-1',
        bgg_username: 'odei',
        status: 'pending',
        imported_count: null,
        error_message: null,
      })

      const wrapper = doMount()
      await flushPromises()

      expect(pollSpy).toHaveBeenCalledWith('import-1')
      expect(wrapper.find('[role="status"]').exists()).toBe(true)
      expect(wrapper.find('#bgg_username').exists()).toBe(false)

      // Stays "pending" for the rest of this test (pollBggImport is mocked
      // to always resolve pending) - same beforeunload-listener leak the
      // "warns and shows a banner" test below already guards against.
      wrapper.unmount()
    })

    it('clears the persisted id once a resumed import reaches a terminal state', async () => {
      localStorage.setItem('ludodex_pending_bgg_import', 'import-1')
      const { store, mount: doMount } = mountWithPendingImport()
      vi.spyOn(store, 'pollBggImport').mockResolvedValue({
        id: 'import-1',
        bgg_username: 'odei',
        status: 'completed',
        imported_count: 493,
        error_message: null,
      })
      vi.spyOn(store, 'fetchAll').mockResolvedValue()

      const wrapper = doMount()
      await flushPromises()

      expect(wrapper.text()).toContain('493')
      expect(localStorage.getItem('ludodex_pending_bgg_import')).toBeNull()
    })

    it('does nothing on mount when there is no persisted import', () => {
      const { wrapper } = mountImport()

      expect(wrapper.find('#bgg_username').exists()).toBe(true)
    })
  })

  describe('a network hiccup while polling', () => {
    it('keeps retrying rather than failing outright', async () => {
      const { wrapper, store } = mountImport()
      vi.spyOn(store, 'startBggImport').mockResolvedValue({
        id: 'import-1',
        bgg_username: 'odei',
        status: 'pending',
        imported_count: null,
        error_message: null,
      })
      const pollSpy = vi
        .spyOn(store, 'pollBggImport')
        .mockRejectedValueOnce(new Error('network error'))
        .mockResolvedValueOnce({
          id: 'import-1',
          bgg_username: 'odei',
          status: 'completed',
          imported_count: 5,
          error_message: null,
        })
      // Reaching 'completed' triggers a real (unmocked) games.fetchAll()
      // call further down - without stubbing it too, that hits the network
      // for real, which CI has no backend to answer and fails as an
      // unhandled rejection even though every assertion here still passes.
      vi.spyOn(store, 'fetchAll').mockResolvedValue()

      await submitUsername(wrapper)
      await vi.advanceTimersByTimeAsync(3000)
      await flushPromises()

      // Still pending/polling, not the failure screen - a dropped
      // connection alone shouldn't lose track of the import.
      expect(wrapper.find('[role="status"]').exists()).toBe(true)
      expect(wrapper.find('#bgg_username').exists()).toBe(false)

      await vi.advanceTimersByTimeAsync(3000)
      await flushPromises()

      expect(pollSpy).toHaveBeenCalledTimes(2)
      expect(wrapper.text()).toContain('Importación completada: 5 juegos añadidos o actualizados.')
    })

    it('keeps polling after a 429 or a 5xx instead of dropping an import that may still be running', async () => {
      const { wrapper, store } = mountImport()
      vi.spyOn(store, 'startBggImport').mockResolvedValue({
        id: 'import-1',
        bgg_username: 'odei',
        status: 'pending',
        imported_count: null,
        error_message: null,
      })
      const pollSpy = vi
        .spyOn(store, 'pollBggImport')
        .mockRejectedValueOnce({ isAxiosError: true, response: { status: 429, data: {} } })
        .mockRejectedValueOnce({ isAxiosError: true, response: { status: 502, data: {} } })
        .mockResolvedValue({
          id: 'import-1',
          bgg_username: 'odei',
          status: 'pending',
          imported_count: null,
          error_message: null,
        })

      await submitUsername(wrapper)
      await vi.advanceTimersByTimeAsync(3000)
      await flushPromises()
      await vi.advanceTimersByTimeAsync(3000)
      await flushPromises()

      expect(wrapper.find('#bgg_username').exists()).toBe(false)
      expect(localStorage.getItem('ludodex_pending_bgg_import')).toBe('import-1')
      expect(pollSpy).toHaveBeenCalledTimes(2)
      // Sigue pendiente: desmontar quita su aviso de beforeunload para los demás tests.
      wrapper.unmount()
    })

    it('stops for good when the session ends, even with a poll still in flight', async () => {
      const { wrapper, store, authStore } = mountImport()
      vi.spyOn(store, 'startBggImport').mockResolvedValue(pendingImport)
      let resolvePoll!: (value: unknown) => void
      const pollSpy = vi
        .spyOn(store, 'pollBggImport')
        .mockReturnValue(new Promise((resolve) => (resolvePoll = resolve)) as never)

      await submitUsername(wrapper)
      await vi.advanceTimersByTimeAsync(3000)
      expect(pollSpy).toHaveBeenCalledTimes(1)

      authStore.clearSession()
      resolvePoll(pendingImport)
      await flushPromises()
      await vi.advanceTimersByTimeAsync(10000)

      expect(pollSpy).toHaveBeenCalledTimes(1)
      expect(useBggImportStore().phase).toBe('idle')
      expect(localStorage.getItem('ludodex_pending_bgg_import')).toBeNull()
    })

    it('stops and clears the persisted id when the server rejects the id outright', async () => {
      const { wrapper, store } = mountImport()
      vi.spyOn(store, 'startBggImport').mockResolvedValue({
        id: 'import-1',
        bgg_username: 'odei',
        status: 'pending',
        imported_count: null,
        error_message: null,
      })
      vi.spyOn(store, 'pollBggImport').mockRejectedValue({
        isAxiosError: true,
        response: { status: 404, data: {} },
      })

      await submitUsername(wrapper)
      await vi.advanceTimersByTimeAsync(3000)
      await flushPromises()

      expect(wrapper.find('#bgg_username').exists()).toBe(true)
      expect(localStorage.getItem('ludodex_pending_bgg_import')).toBeNull()
    })
  })

  it('imports a CSV file and shows the result summary', async () => {
    const { wrapper, store } = mountImport()
    const importSpy = vi.spyOn(store, 'importBggCsv').mockResolvedValue({
      imported_count: 107,
      skipped_expansions_count: 174,
      skipped_no_status_count: 0,
      warnings: [],
    })
    const fetchAllSpy = vi.spyOn(store, 'fetchAll').mockResolvedValue()

    await submitCsv(wrapper)

    expect(importSpy).toHaveBeenCalledWith(expect.objectContaining({ name: 'collection.csv' }))
    expect(wrapper.text()).toContain('Importados 107 juegos (174 expansiones omitidas por ahora).')
    expect(fetchAllSpy).toHaveBeenCalled()
  })

  it('shows a plain count, with no "expansions skipped" clause, when none were skipped', async () => {
    const { wrapper, store } = mountImport()
    vi.spyOn(store, 'importBggCsv').mockResolvedValue({
      imported_count: 42,
      skipped_expansions_count: 0,
      skipped_no_status_count: 0,
      warnings: [],
    })
    vi.spyOn(store, 'fetchAll').mockResolvedValue()

    await submitCsv(wrapper)

    expect(wrapper.text()).toContain('Importados 42 juegos.')
    expect(wrapper.text()).not.toContain('omitidas')
  })

  it('shows warnings returned alongside a successful CSV import', async () => {
    const { wrapper, store } = mountImport()
    vi.spyOn(store, 'importBggCsv').mockResolvedValue({
      imported_count: 1,
      skipped_expansions_count: 0,
      skipped_no_status_count: 0,
      warnings: ["Aeon's End: no se ha reconocido el modo/jugadores en el comentario privado."],
    })
    vi.spyOn(store, 'fetchAll').mockResolvedValue()

    await submitCsv(wrapper)

    expect(wrapper.text()).toContain('Avisos:')
    expect(wrapper.text()).toContain(
      "Aeon's End: no se ha reconocido el modo/jugadores en el comentario privado.",
    )
  })

  it('shows a generic error when the CSV import fails', async () => {
    const { wrapper, store } = mountImport()
    vi.spyOn(store, 'importBggCsv').mockRejectedValue(new Error('validation error'))

    await submitCsv(wrapper)

    expect(wrapper.text()).toContain('No se ha podido importar el archivo.')
    expect(wrapper.find('#csv_file').exists()).toBe(true)
  })

  it('imports plays and shows the success count', async () => {
    const { wrapper, playsStore } = mountImport()
    const importSpy = vi.spyOn(playsStore, 'importPlays').mockResolvedValue({ imported_count: 7 })
    const fetchPageSpy = vi.spyOn(playsStore, 'fetchPage').mockResolvedValue()
    vi.spyOn(playsStore, 'fetchStats').mockResolvedValue()

    await submitPlaysUsername(wrapper)

    expect(importSpy).toHaveBeenCalledWith('odei', false)
    expect(fetchPageSpy).toHaveBeenCalledWith(1)
    expect(wrapper.text()).toContain('7 partidas importadas.')
  })

  // Regression test: this refetch used to only cover fetchPage, leaving
  // PlaysView's own stats bar (total plays, top 3...) stale after an
  // import started from here specifically, since PlaysView's mount guard
  // only refetches stats when null - found via a caching audit, not
  // reported directly.
  it('also refreshes the plays stats after a successful import, not just the page', async () => {
    const { wrapper, playsStore } = mountImport()
    vi.spyOn(playsStore, 'importPlays').mockResolvedValue({ imported_count: 7 })
    vi.spyOn(playsStore, 'fetchPage').mockResolvedValue()
    const fetchStatsSpy = vi.spyOn(playsStore, 'fetchStats').mockResolvedValue()

    await submitPlaysUsername(wrapper)

    expect(fetchStatsSpy).toHaveBeenCalled()
  })

  it('uses the singular form for exactly one imported play', async () => {
    const { wrapper, playsStore } = mountImport()
    vi.spyOn(playsStore, 'importPlays').mockResolvedValue({ imported_count: 1 })
    vi.spyOn(playsStore, 'fetchPage').mockResolvedValue()
    vi.spyOn(playsStore, 'fetchStats').mockResolvedValue()

    await submitPlaysUsername(wrapper)

    expect(wrapper.text()).toContain('1 partida importada.')
    expect(wrapper.text()).not.toContain('1 partidas importadas.')
  })

  it('shows the reason given by the API when importing plays fails', async () => {
    const { wrapper, playsStore } = mountImport()
    vi.spyOn(playsStore, 'importPlays').mockRejectedValue({
      isAxiosError: true,
      response: { status: 422, data: { message: 'Ese usuario no existe en BGG.' } },
    })

    await submitPlaysUsername(wrapper)

    expect(wrapper.find('[role="alert"]').text()).toContain('Ese usuario no existe en BGG.')
  })

  it('says how many plays a full reimport removed', async () => {
    const { wrapper, playsStore } = mountImport()
    vi.spyOn(playsStore, 'importPlays').mockResolvedValue({ imported_count: 9, removed_count: 2 })
    vi.spyOn(playsStore, 'fetchPage').mockResolvedValue()
    vi.spyOn(playsStore, 'fetchStats').mockResolvedValue()

    await submitPlaysUsername(wrapper)

    expect(wrapper.text()).toContain('2 partidas quitadas porque ya no están en BGG.')
  })

  it('warns when BGG did not return the whole play history', async () => {
    const { wrapper, playsStore } = mountImport()
    vi.spyOn(playsStore, 'importPlays').mockResolvedValue({
      imported_count: 150,
      removed_count: 0,
      complete: false,
    })
    vi.spyOn(playsStore, 'fetchPage').mockResolvedValue()
    vi.spyOn(playsStore, 'fetchStats').mockResolvedValue()

    await submitPlaysUsername(wrapper)

    expect(wrapper.text()).toContain('BGG no ha devuelto el historial completo')
  })

  it('shows a generic error when importing plays fails', async () => {
    const { wrapper, playsStore } = mountImport()
    vi.spyOn(playsStore, 'importPlays').mockRejectedValue(new Error('network error'))

    await submitPlaysUsername(wrapper)

    expect(wrapper.find('[role="alert"]').text()).toContain(
      'No se han podido importar las partidas.',
    )
    expect(wrapper.find('#plays_bgg_username').exists()).toBe(true)
  })

  it('preselects the Plays tab when the route is given ?tab=plays', () => {
    routeQuery = { tab: 'plays' }
    const { wrapper } = mountImport()

    expect(wrapper.find('#plays_bgg_username').exists()).toBe(true)
    expect(wrapper.find('#bgg_username').exists()).toBe(false)
  })

  it("prefills both username fields from the profile's saved bgg_username", () => {
    routeQuery = { tab: 'plays' }
    const { wrapper } = mountImport('odei_bgg')

    expect((wrapper.find('#plays_bgg_username').element as HTMLInputElement).value).toBe('odei_bgg')
  })

  it('still lets the prefilled username be cleared', async () => {
    const { wrapper } = mountImport('odei_bgg')

    expect((wrapper.find('#bgg_username').element as HTMLInputElement).value).toBe('odei_bgg')

    await wrapper.find('#bgg_username').setValue('')

    expect((wrapper.find('#bgg_username').element as HTMLInputElement).value).toBe('')
  })

  it('leaves both username fields blank when the profile has no saved bgg_username', () => {
    routeQuery = { tab: 'plays' }
    const { wrapper } = mountImport(null)

    expect((wrapper.find('#plays_bgg_username').element as HTMLInputElement).value).toBe('')
  })

  // Neither import actually gets interrupted by in-app navigation (the
  // request keeps running regardless of which view is rendered) - the real
  // risk is closing the tab or reloading mid-request, which these guard
  // against with the browser's native confirmation prompt.
  describe('warning before closing the tab', () => {
    function dispatchBeforeUnload(): Event {
      const event = new Event('beforeunload', { cancelable: true })
      window.dispatchEvent(event)
      return event
    }

    it('does not warn while idle', () => {
      mountImport()

      expect(dispatchBeforeUnload().defaultPrevented).toBe(false)
    })

    // La importación por usuario se retoma sola al volver (stores/bggImport.ts).
    it('does not warn while a username import is pending, and says the page can be left', async () => {
      const { wrapper, store } = mountImport()
      vi.spyOn(store, 'startBggImport').mockResolvedValue(pendingImport)
      vi.spyOn(store, 'pollBggImport').mockResolvedValue(pendingImport)

      await submitUsername(wrapper)

      expect(wrapper.text()).toContain('Puedes seguir usando LudoDex mientras tanto')
      expect(dispatchBeforeUnload().defaultPrevented).toBe(false)
      wrapper.unmount()
    })

    it('warns and shows a banner while a CSV import is in flight', async () => {
      const { wrapper, store } = mountImport()
      let resolveImport: (value: BggCsvImportResult) => void = () => {}
      vi.spyOn(store, 'importBggCsv').mockImplementation(
        () =>
          new Promise<BggCsvImportResult>((resolve) => {
            resolveImport = resolve
          }),
      )
      // A successful import triggers a real (unmocked) games.fetchAll()
      // call further down in this test - without stubbing it too, that
      // hits the network for real, which CI has no backend to answer and
      // fails as an unhandled rejection even though every assertion here
      // still passes.
      vi.spyOn(store, 'fetchAll').mockResolvedValue()

      await wrapper.find('[role="tab"]:nth-of-type(2)').trigger('click')
      const file = new File(['objectname,objectid'], 'collection.csv', { type: 'text/csv' })
      const input = wrapper.find('#csv_file')
      Object.defineProperty(input.element, 'files', { value: [file] })
      await input.trigger('change')
      wrapper.find('form').trigger('submit')
      await flushPromises()

      expect(wrapper.text()).toContain('No cierres ni recargues esta pestaña mientras se importa.')
      expect(wrapper.find('.csv-submitting').findComponent(LoadingSpinner).exists()).toBe(true)
      expect(dispatchBeforeUnload().defaultPrevented).toBe(true)

      resolveImport({
        imported_count: 1,
        skipped_expansions_count: 0,
        skipped_no_status_count: 0,
        warnings: [],
      })
      await flushPromises()
      wrapper.unmount()
    })

    it('warns and shows a banner while a plays import is in flight', async () => {
      const { wrapper, playsStore } = mountImport()
      let resolveImport: (value: { imported_count: number }) => void = () => {}
      vi.spyOn(playsStore, 'importPlays').mockImplementation(
        () =>
          new Promise((resolve) => {
            resolveImport = resolve
          }),
      )
      vi.spyOn(playsStore, 'fetchPage').mockResolvedValue()
      vi.spyOn(playsStore, 'fetchStats').mockResolvedValue()

      await wrapper.find('[role="tab"]:nth-of-type(3)').trigger('click')
      await wrapper.find('#plays_bgg_username').setValue('odei')
      wrapper.find('form').trigger('submit')
      await flushPromises()

      expect(wrapper.text()).toContain('No cierres ni recargues esta pestaña mientras se importa.')
      expect(dispatchBeforeUnload().defaultPrevented).toBe(true)

      resolveImport({ imported_count: 1 })
      await flushPromises()
      wrapper.unmount()
    })

    it('stops warning once unmounted', async () => {
      const { wrapper, playsStore } = mountImport()
      vi.spyOn(playsStore, 'importPlays').mockReturnValue(new Promise(() => {}))

      await submitPlaysUsername(wrapper)
      expect(dispatchBeforeUnload().defaultPrevented).toBe(true)
      wrapper.unmount()

      expect(dispatchBeforeUnload().defaultPrevented).toBe(false)
    })
  })
})
