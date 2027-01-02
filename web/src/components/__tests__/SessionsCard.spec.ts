import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import SessionsCard from '@/components/SessionsCard.vue'
import { useAuthStore, type DeviceSession } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { i18n } from '@/i18n'

function session(overrides: Partial<DeviceSession>): DeviceSession {
  return {
    id: 1,
    device_name: 'Chrome · Windows',
    last_used_at: '2027-01-01T10:00:00Z',
    created_at: '2026-12-01T10:00:00Z',
    current: false,
    ...overrides,
  }
}

const phone = session({ id: 2, device_name: 'Safari · iPhone' })
const here = session({ id: 1, current: true })

async function mountCard(sessions: DeviceSession[]) {
  const auth = useAuthStore()
  const fetch = vi.spyOn(auth, 'fetchSessions').mockResolvedValue(sessions)
  const wrapper = mount(SessionsCard, { global: { plugins: [i18n] } })
  await flushPromises()
  return { wrapper, auth, fetch }
}

describe('SessionsCard', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('shows this device first and only lets you close the others', async () => {
    const { wrapper } = await mountCard([phone, here])
    const rows = wrapper.findAll('.session')

    expect(rows[0].text()).toBe('Chrome · WindowsEste dispositivo')
    expect(rows[0].find('button').exists()).toBe(false)
    expect(rows[1].find('button').attributes('aria-label')).toBe('Cerrar: Safari · iPhone')
  })

  it('closes one after a second click and loads the list again', async () => {
    const { wrapper, auth, fetch } = await mountCard([here, phone])
    const close = vi.spyOn(auth, 'closeSession').mockResolvedValue()
    const button = wrapper.find('.session button')

    await button.trigger('click')
    expect(close).not.toHaveBeenCalled()

    fetch.mockResolvedValue([here])
    await button.trigger('click')
    await flushPromises()

    expect(close).toHaveBeenCalledWith(2)
    expect(useToastStore().message).toBe('Sesión cerrada.')
    expect(wrapper.findAll('.session')).toHaveLength(1)
    expect(wrapper.find('.close-others').exists()).toBe(false)
  })

  it('closes all the others', async () => {
    const { wrapper, auth } = await mountCard([here, phone])
    const closeOthers = vi.spyOn(auth, 'closeOtherSessions').mockResolvedValue()

    await wrapper.find('.close-others').trigger('click')
    await wrapper.find('.close-others').trigger('click')
    await flushPromises()

    expect(closeOthers).toHaveBeenCalledOnce()
  })

  it('offers to retry when the list cannot be loaded', async () => {
    const auth = useAuthStore()
    const fetch = vi.spyOn(auth, 'fetchSessions').mockRejectedValueOnce(new Error('red'))
    const wrapper = mount(SessionsCard, { global: { plugins: [i18n] } })
    await flushPromises()

    fetch.mockResolvedValue([here])
    await wrapper.find('.retry').trigger('click')
    await flushPromises()

    expect(wrapper.findAll('.session')).toHaveLength(1)
  })
})
