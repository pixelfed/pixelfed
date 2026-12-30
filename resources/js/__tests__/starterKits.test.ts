import { describe, expect, it } from 'vitest'
import type { Account, StarterKitPickerKit } from '@/types/pixelfed'
import { cantAddReason, consentText, KIT_PICKER_REASONS, kitPickerOrder, kitPickerRow } from '@/utils/starterKits'

function kit(id: string, count: number, state: StarterKitPickerKit['item'] = null): StarterKitPickerKit {
  return { id, name: `Kit ${id}`, url: `/kits/${id}`, item_count: count, faces: [], item: state }
}

const open = { consent: null, max_items: 25 }

describe('kitPickerRow', () => {
  it('offers kits with room', () => {
    expect(kitPickerRow(kit('1', 12), open, null)).toEqual({ state: 'add', sub: '12 of 25 people' })
  })

  it('marks full kits', () => {
    expect(kitPickerRow(kit('1', 25), open, null)).toEqual({ state: 'full', sub: '25 of 25 people' })
  })

  it('shows where they already are', () => {
    expect(kitPickerRow(kit('1', 3, { id: '9', state: 'accepted' }), open, null).state).toBe('added')
    expect(kitPickerRow(kit('1', 3, { id: '9', state: 'pending' }), open, 'photog.example')).toEqual({
      state: 'waiting',
      sub: 'Waiting for photog.example to confirm',
    })
  })

  it('explains kits they can not join', () => {
    expect(kitPickerRow(kit('1', 3, { id: '9', state: 'revoked' }), open, null)).toEqual({
      state: 'no',
      sub: 'Removed themselves from this kit',
    })
    expect(kitPickerRow(kit('1', 3, { id: '9', state: 'rejected' }), open, null).sub).toBe('Their server said no')
    expect(kitPickerRow(kit('1', 3), { consent: 'followers', max_items: 25 }, null)).toEqual({
      state: 'no',
      sub: 'Only their followers can add them',
    })
  })

  it('keeps already added kits removable when they no longer allow kits', () => {
    expect(
      kitPickerRow(kit('1', 3, { id: '9', state: 'accepted' }), { consent: 'nobody', max_items: 25 }, null).state,
    ).toBe('added')
  })
})

describe('kitPickerOrder', () => {
  it('puts kits they are not in first, addable before full', () => {
    const kits = [
      kit('a', 4, { id: '1', state: 'accepted' }),
      kit('b', 25),
      kit('c', 3),
      kit('d', 2, { id: '2', state: 'pending' }),
      kit('e', 1),
    ]

    expect(kitPickerOrder(kits, open)).toEqual([
      { id: 'c', inside: false },
      { id: 'e', inside: false },
      { id: 'b', inside: false },
      { id: 'a', inside: true },
      { id: 'd', inside: true },
    ])
  })
})

describe('reasons', () => {
  it('maps consent reasons to copy', () => {
    expect(consentText('following')).toBe('Only people they follow can add them')
    expect(consentText('hidden')).toBe("Doesn't allow starter kits")
    expect(consentText(null)).toBe("Doesn't allow starter kits")
    expect(KIT_PICKER_REASONS.new_account).toBe('You can make starter kits once your account is 7 days old')
  })

  it('uses the reason in editor search results', () => {
    const account = { id: '1', acct: 'kwesi' } as Account

    expect(cantAddReason({ account, decision: 'denied', reason: 'followers', item: null })).toBe(
      'Only their followers can add them',
    )
    expect(cantAddReason({ account, decision: 'denied', item: null })).toBe("Doesn't allow starter kits")
    expect(cantAddReason({ account, decision: 'missing', reason: 'missing', item: null })).toBe(
      "Their server doesn't support starter kits",
    )
  })
})
