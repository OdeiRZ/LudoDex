import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick, ref } from 'vue'
import TabList from '@/components/TabList.vue'

function mountTabs() {
  const active = ref('one')
  const wrapper = mount(
    {
      components: { TabList },
      setup: () => ({
        active,
        tabs: ['one', 'two', 'three'].map((value) => ({ value, label: value })),
      }),
      template: '<TabList v-model="active" :tabs="tabs" panel-id="panel" label="Secciones" />',
    },
    { attachTo: document.body },
  )
  return { wrapper, active }
}

describe('TabList', () => {
  it('only lets Tab reach the active one and points to its panel', () => {
    const { wrapper } = mountTabs()
    const tabs = wrapper.findAll('[role="tab"]')

    expect(tabs.map((tab) => tab.attributes('tabindex'))).toEqual(['0', '-1', '-1'])
    expect(tabs[0].attributes()).toMatchObject({
      id: 'panel-one',
      'aria-controls': 'panel',
      'aria-selected': 'true',
    })
    wrapper.unmount()
  })

  it.each([
    ['ArrowRight', 'one', 'two'],
    ['ArrowRight', 'three', 'one'],
    ['ArrowLeft', 'one', 'three'],
    ['End', 'one', 'three'],
    ['Home', 'three', 'one'],
  ])('moves with %s from %s to %s, taking the focus along', async (key, from, to) => {
    const { wrapper, active } = mountTabs()
    active.value = from
    await nextTick()

    await wrapper.find('[role="tablist"]').trigger('keydown', { key })
    await nextTick()

    expect(active.value).toBe(to)
    expect(document.activeElement?.id).toBe(`panel-${to}`)
    wrapper.unmount()
  })
})
