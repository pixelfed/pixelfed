import { describe, expect, it } from 'vitest'
import type { ApplicationState } from '@/types/admin'
import { applicationInTab, formatWait } from '@/utils/admin'

const states: ApplicationState[] = ['waiting', 'replied', 'asked', 'approved', 'rejected', 'closed', 'unverified']

describe('applicationInTab', () => {
  it('puts closed applications with the decided ones', () => {
    const decided = states.filter((state) => applicationInTab('decided', { state }))
    expect(decided).toEqual(['approved', 'rejected', 'closed'])
  })

  it('keeps each state in exactly one tab', () => {
    for (const state of states) {
      const tabs = (['open', 'asked', 'decided', 'unverified'] as const).filter((tab) =>
        applicationInTab(tab, { state }),
      )
      expect(tabs).toHaveLength(1)
    }
  })
})

describe('formatWait', () => {
  it('shows days for long waits', () => {
    expect(formatWait(2 * 86400)).toBe('2d')
    expect(formatWait(null)).toBe('None yet')
  })
})
