import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ShareCollectionCard from '@/components/ShareCollectionCard.vue'
import { publicUrl, useShareLinkStore } from '@/stores/shareLink'
import { useToastStore } from '@/stores/toast'
import { i18n } from '@/i18n'

function mountCard(token: string | undefined = 'abc') {
  const store = useShareLinkStore()
  store.loaded = true
  store.link = { token, expires_at: null, expired: false, views_count: 1 } as never
  return { wrapper: mount(ShareCollectionCard, { global: { plugins: [i18n] } }), store }
}

function stubShare(share?: () => Promise<void>) {
  Object.defineProperty(navigator, 'share', { value: share, configurable: true })
}

describe('ShareCollectionCard', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })
  afterEach(() => {
    stubShare(undefined)
    vi.useRealTimers()
  })

  it('offers the share menu only where the browser has one', async () => {
    expect(mountCard().wrapper.find('.send').exists()).toBe(false)

    const share = vi.fn().mockResolvedValue(undefined)
    stubShare(share)
    await mountCard().wrapper.find('.send').trigger('click')
    expect(share).toHaveBeenCalledWith({ title: 'Compartir mi colección', url: publicUrl('abc') })
  })

  it('says nothing when the share menu is closed without choosing', async () => {
    stubShare(() => Promise.reject(new DOMException('cerrado', 'AbortError')))
    await mountCard().wrapper.find('.send').trigger('click')
    await flushPromises()

    expect(useToastStore().message).toBeNull()
  })

  it('forgets a first click on "stop sharing" after a few seconds', async () => {
    vi.useFakeTimers()
    const { wrapper, store } = mountCard()
    const remove = vi.spyOn(store, 'remove').mockResolvedValue()

    await wrapper.find('.stop').trigger('click')
    vi.advanceTimersByTime(4000)
    await wrapper.find('.stop').trigger('click')
    expect(remove).not.toHaveBeenCalled()

    await wrapper.find('.stop').trigger('click')
    expect(remove).toHaveBeenCalledOnce()
  })

  it('offers to retry when the link cannot be loaded', async () => {
    const store = useShareLinkStore()
    const fetch = vi.spyOn(store, 'fetch').mockImplementation(async () => {
      store.error = true
    })
    const wrapper = mount(ShareCollectionCard, { global: { plugins: [i18n] } })
    await flushPromises()

    await wrapper.find('button').trigger('click')
    expect(fetch).toHaveBeenCalledTimes(2)
  })
})
