import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import GameThumb from '@/components/GameThumb.vue'
import { FALLBACK_ICON_URL } from '@/lib/assets'

describe('GameThumb', () => {
  it('prefers the small cover, then the big one, then the icon of the app', async () => {
    const wrapper = mount(GameThumb, {
      props: { game: { thumbnail_url: 't.jpg', image_url: 'i.jpg' } },
    })
    expect(wrapper.find('img').attributes('src')).toBe('t.jpg')

    await wrapper.find('img').trigger('error')
    expect(wrapper.find('img').attributes('src')).toBe('i.jpg')

    await wrapper.find('img').trigger('error')
    expect(wrapper.find('img').attributes('src')).toBe(FALLBACK_ICON_URL)
  })

  it('uses the big cover while a game has no small one yet', () => {
    const wrapper = mount(GameThumb, {
      props: { game: { thumbnail_url: null, image_url: 'i.jpg' } },
    })
    expect(wrapper.find('img').attributes('src')).toBe('i.jpg')
  })
})
