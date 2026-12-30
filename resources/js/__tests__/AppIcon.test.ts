import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import AppIcon from '@/components/AppIcon.vue'
import { ionicons } from '@/utils/ionicons'

describe('AppIcon', () => {
  it('renders the icon markup inside a decorative svg at the default size', () => {
    const wrapper = mount(AppIcon, { props: { name: 'home-outline' } })
    const svg = wrapper.find('svg')
    expect(svg.attributes('aria-hidden')).toBe('true')
    expect(svg.attributes('width')).toBe('24')
    expect(svg.attributes('height')).toBe('24')
    expect(svg.html()).toContain(ionicons['home-outline'].slice(0, 20))
  })

  it('applies a custom size', () => {
    const wrapper = mount(AppIcon, { props: { name: 'home-outline', size: 40 } })
    expect(wrapper.find('svg').attributes('width')).toBe('40')
    expect(wrapper.find('svg').attributes('height')).toBe('40')
  })
})
