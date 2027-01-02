import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { defineComponent, nextTick, ref } from 'vue'
import { useCountUp } from '@/composables/useCountUp'

function setup(initial?: number) {
  const source = ref<number | undefined>(initial)
  let result!: ReturnType<typeof useCountUp>
  const wrapper = mount(
    defineComponent({
      setup() {
        result = useCountUp(() => source.value)
        return () => null
      },
    }),
  )
  return { source, wrapper, ...result }
}

describe('useCountUp', () => {
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('shows the first number as it is and counts up to the next one', async () => {
    const { source, display, flashing, wrapper } = setup()
    source.value = 10
    await nextTick()
    expect(display.value).toBe(10)
    expect(flashing.value).toBe(false)

    source.value = 20
    await nextTick()
    vi.advanceTimersByTime(200)
    expect(display.value).toBeGreaterThan(10)
    expect(display.value).toBeLessThan(20)
    expect(flashing.value).toBe(true)

    vi.advanceTimersByTime(1000)
    expect(display.value).toBe(20)
    expect(flashing.value).toBe(false)
    wrapper.unmount()
  })

  it('jumps straight to the new number with reduced motion', async () => {
    vi.stubGlobal('matchMedia', () => ({ matches: true }))
    const { source, display, flashing, wrapper } = setup(10)

    source.value = 20
    await nextTick()

    expect(display.value).toBe(20)
    expect(flashing.value).toBe(false)
    wrapper.unmount()
  })
})
