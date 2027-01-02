import { describe, it, expect, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import ProfileView from '@/views/ProfileView.vue'
import { useAuthStore } from '@/stores/auth'
import { i18n } from '@/i18n'

// Only "import-bgg" needs to exist here - the link to it (moved from the
// primary nav) is the only RouterLink this view renders.
function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/import', name: 'import-bgg', component: { template: '<div />' } }],
  })
}

const user = {
  id: 1,
  name: 'Odei',
  email: 'odei@example.com',
  bgg_username: 'odei_bgg',
  avatar_url: null,
  email_verified_at: null,
  discoverable: false,
  share_activity: true,
  interaction_feedback_enabled: true,
}

// Pre-seeding auth.user keeps onMounted from calling fetchCurrentUser()
// through the real apiClient.
function mountProfile() {
  setActivePinia(createPinia())
  const store = useAuthStore()
  store.user = { ...user }

  vi.spyOn(store, 'fetchSessions').mockResolvedValue([])

  const wrapper = mount(ProfileView, { global: { plugins: [makeRouter(), i18n] } })

  return { wrapper, store }
}

describe('ProfileView personal data form', () => {
  it('prefills the form from the current user', async () => {
    const { wrapper } = mountProfile()
    await flushPromises()

    expect((wrapper.find('#name').element as HTMLInputElement).value).toBe('Odei')
    expect((wrapper.find('#email').element as HTMLInputElement).value).toBe('odei@example.com')
    expect((wrapper.find('#bgg_username').element as HTMLInputElement).value).toBe('odei_bgg')
    expect((wrapper.find('#discoverable').element as HTMLInputElement).checked).toBe(false)
    expect((wrapper.find('#share_activity').element as HTMLInputElement).checked).toBe(true)
    expect(
      (wrapper.find('#interaction_feedback_enabled').element as HTMLInputElement).checked,
    ).toBe(true)
  })

  // En blanco y guardable, borraba el usuario de BGG y las opciones de privacidad.
  it('offers to retry instead of a blank form when the account could not be loaded', async () => {
    setActivePinia(createPinia())
    const store = useAuthStore()
    const fetchSpy = vi.spyOn(store, 'fetchCurrentUser').mockResolvedValue()
    const wrapper = mount(ProfileView, { global: { plugins: [makeRouter(), i18n] } })
    await flushPromises()

    expect(wrapper.find('#bgg_username').exists()).toBe(false)

    fetchSpy.mockImplementation(async () => {
      store.user = { ...user }
    })
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Reintentar')!
      .trigger('click')
    await flushPromises()

    expect((wrapper.find('#bgg_username').element as HTMLInputElement).value).toBe('odei_bgg')
  })

  it('saves the profile and shows a success message', async () => {
    const { wrapper, store } = mountProfile()
    await flushPromises()
    vi.spyOn(store, 'updateProfile').mockResolvedValue()

    await wrapper.find('#name').setValue('Nuevo nombre')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(store.updateProfile).toHaveBeenCalledWith({
      name: 'Nuevo nombre',
      email: 'odei@example.com',
      bgg_username: 'odei_bgg',
      discoverable: false,
      share_activity: true,
      interaction_feedback_enabled: true,
    })
    expect(wrapper.find('[role="status"]').text()).toBe('Cambios guardados.')
  })

  it('asks for the current password only when the email changes, and sends it with the change', async () => {
    const { wrapper, store } = mountProfile()
    await flushPromises()
    vi.spyOn(store, 'updateProfile').mockResolvedValue()

    expect(wrapper.find('#email_current_password').exists()).toBe(false)

    await wrapper.find('#email').setValue('nuevo@example.com')
    expect(wrapper.find('#email_current_password').exists()).toBe(true)

    await wrapper.find('#email_current_password').setValue('mi-clave')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(store.updateProfile).toHaveBeenCalledWith(
      expect.objectContaining({ email: 'nuevo@example.com', current_password: 'mi-clave' }),
    )
  })

  it('includes the discoverable flag when the checkbox is toggled on', async () => {
    const { wrapper, store } = mountProfile()
    await flushPromises()
    vi.spyOn(store, 'updateProfile').mockResolvedValue()

    await wrapper.find('#discoverable').setValue(true)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(store.updateProfile).toHaveBeenCalledWith({
      name: 'Odei',
      email: 'odei@example.com',
      bgg_username: 'odei_bgg',
      discoverable: true,
      share_activity: true,
      interaction_feedback_enabled: true,
    })
  })

  it('includes share_activity when toggled off', async () => {
    const { wrapper, store } = mountProfile()
    await flushPromises()
    vi.spyOn(store, 'updateProfile').mockResolvedValue()

    await wrapper.find('#share_activity').setValue(false)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(store.updateProfile).toHaveBeenCalledWith({
      name: 'Odei',
      email: 'odei@example.com',
      bgg_username: 'odei_bgg',
      discoverable: false,
      share_activity: false,
      interaction_feedback_enabled: true,
    })
  })

  it('includes interaction_feedback_enabled when toggled off', async () => {
    const { wrapper, store } = mountProfile()
    await flushPromises()
    vi.spyOn(store, 'updateProfile').mockResolvedValue()

    await wrapper.find('#interaction_feedback_enabled').setValue(false)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(store.updateProfile).toHaveBeenCalledWith({
      name: 'Odei',
      email: 'odei@example.com',
      bgg_username: 'odei_bgg',
      discoverable: false,
      share_activity: true,
      interaction_feedback_enabled: false,
    })
  })

  it('shows field errors from a 422 response instead of the success message', async () => {
    const { wrapper, store } = mountProfile()
    await flushPromises()
    vi.spyOn(store, 'updateProfile').mockRejectedValue({
      isAxiosError: true,
      response: { status: 422, data: { errors: { email: ['El email ya está en uso.'] } } },
    })

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.text()).toContain('El email ya está en uso.')
    expect(wrapper.find('[role="status"]').exists()).toBe(false)
  })

  it('shows a generic error for a non-validation failure', async () => {
    const { wrapper, store } = mountProfile()
    await flushPromises()
    vi.spyOn(store, 'updateProfile').mockRejectedValue(new Error('network error'))

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.text()).toContain('No se han podido guardar los cambios.')
  })

  // Moved here from the header nav (freed up room there) - applies
  // instantly on click, outside the "Guardar" form flow, same as it
  // always has. i18n is a shared module-level singleton (not reset per
  // test) - other describe blocks in this same file assert Spanish text,
  // so this restores 'es' afterwards instead of leaking 'en' into them.
  it('switches the language instantly, outside the save form', async () => {
    const { wrapper } = mountProfile()
    await flushPromises()

    expect(i18n.global.locale.value).toBe('es')

    const englishOption = wrapper
      .findAll('.segmented-control-btn')
      .find((button) => button.text() === 'English')
    await englishOption!.trigger('click')

    expect(i18n.global.locale.value).toBe('en')

    i18n.global.locale.value = 'es'
  })

  // Moved here from the primary nav for the same reason as the language
  // toggle above - the manual "add a game" form is a separate route
  // entirely, linked from Dashboard/Picker, unaffected by this move.
  it('links to the BGG import page', async () => {
    const { wrapper } = mountProfile()
    await flushPromises()

    expect(wrapper.find('a[href="/import"]').exists()).toBe(true)
  })
})

describe('ProfileView change password form', () => {
  function passwordForm(wrapper: ReturnType<typeof mountProfile>['wrapper']) {
    return wrapper.findAll('form')[1]!
  }

  it('changes the password, shows a success message and clears the fields', async () => {
    const { wrapper, store } = mountProfile()
    await flushPromises()
    // updatePassword receives the same reactive object the view clears right
    // after awaiting it, so a plain mock would only ever see the
    // already-cleared values - snapshot a shallow copy at call time instead.
    let receivedPayload: unknown
    vi.spyOn(store, 'updatePassword').mockImplementation((payload) => {
      receivedPayload = { ...payload }
      return Promise.resolve()
    })

    await wrapper.find('#current_password').setValue('old-password')
    await wrapper.find('#new_password').setValue('new-password')
    await wrapper.find('#new_password_confirmation').setValue('new-password')
    await passwordForm(wrapper).trigger('submit')
    await flushPromises()

    expect(receivedPayload).toEqual({
      current_password: 'old-password',
      password: 'new-password',
      password_confirmation: 'new-password',
    })
    expect(wrapper.text()).toContain('Contraseña actualizada.')
    expect((wrapper.find('#current_password').element as HTMLInputElement).value).toBe('')
    expect((wrapper.find('#new_password').element as HTMLInputElement).value).toBe('')
  })

  it('shows a field error when the current password is wrong', async () => {
    const { wrapper, store } = mountProfile()
    await flushPromises()
    vi.spyOn(store, 'updatePassword').mockRejectedValue({
      isAxiosError: true,
      response: {
        status: 422,
        data: { errors: { current_password: ['La contraseña actual no es correcta.'] } },
      },
    })

    await wrapper.find('#current_password').setValue('wrong')
    await wrapper.find('#new_password').setValue('new-password')
    await wrapper.find('#new_password_confirmation').setValue('new-password')
    await passwordForm(wrapper).trigger('submit')
    await flushPromises()

    expect(wrapper.text()).toContain('La contraseña actual no es correcta.')
  })

  it('does not clear the password fields when the request fails', async () => {
    const { wrapper, store } = mountProfile()
    await flushPromises()
    vi.spyOn(store, 'updatePassword').mockRejectedValue(new Error('network error'))

    await wrapper.find('#current_password').setValue('old-password')
    await wrapper.find('#new_password').setValue('new-password')
    await wrapper.find('#new_password_confirmation').setValue('new-password')
    await passwordForm(wrapper).trigger('submit')
    await flushPromises()

    expect((wrapper.find('#current_password').element as HTMLInputElement).value).toBe(
      'old-password',
    )
  })
})
