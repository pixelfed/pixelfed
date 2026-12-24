import { describe, expect, it } from 'vitest'
import { applyFormat } from '@/utils/markdown'

describe('applyFormat list and quote', () => {
  it('starts a list on an empty line', () => {
    expect(applyFormat('list', '', 0, 0)).toEqual({ value: '- ', start: 2, end: 2 })
    expect(applyFormat('list', 'one\n\ntwo', 4, 4)).toEqual({ value: 'one\n- \ntwo', start: 6, end: 6 })
  })

  it('starts a quote on an empty line', () => {
    expect(applyFormat('quote', '', 0, 0)).toEqual({ value: '> ', start: 2, end: 2 })
  })

  it('still toggles marked lines off', () => {
    expect(applyFormat('list', '- one', 0, 5).value).toBe('one')
  })
})
