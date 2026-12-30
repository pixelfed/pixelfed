import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import ChoiceChips from '@/components/ChoiceChips.vue'

const options = [
  { value: 'grid', label: 'Grid' },
  { value: 'list', label: 'List' },
]

describe('ChoiceChips', () => {
  it('renders a labelled group with the selected option pressed', () => {
    const wrapper = mount(ChoiceChips, { props: { label: 'Layout', options, modelValue: 'list' } })
    expect(wrapper.attributes('role')).toBe('group')
    expect(wrapper.attributes('aria-label')).toBe('Layout')
    const buttons = wrapper.findAll('button')
    expect(buttons.map((b) => b.text())).toEqual(['Grid', 'List'])
    expect(buttons.map((b) => b.attributes('aria-pressed'))).toEqual(['false', 'true'])
  })

  it('emits update:modelValue when another option is clicked', async () => {
    const wrapper = mount(ChoiceChips, { props: { label: 'Layout', options, modelValue: 'list' } })
    await wrapper.findAll('button')[0].trigger('click')
    expect(wrapper.emitted('update:modelValue')).toEqual([['grid']])
  })
})
