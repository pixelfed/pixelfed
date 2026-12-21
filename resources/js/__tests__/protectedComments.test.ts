import { describe, expect, it } from 'vitest'
import { closedReason, commentStateLabel, composerNote, waitingLabel } from '@/utils/protectedComments'

describe('commentStateLabel', () => {
  it('tells the author what happened to their comment', () => {
    expect(commentStateLabel('pending', 'nova')).toBe('Waiting for nova · only you can see this')
    expect(commentStateLabel('declined', 'nova')).toBe("nova didn't let this in · only you can see this")
    expect(commentStateLabel('removed', 'nova')).toBe('Removed by nova · only you can see this')
  })

  it('says nothing for admitted or withdrawn comments', () => {
    expect(commentStateLabel(undefined, 'nova')).toBe('')
    expect(commentStateLabel('withdrawn', 'nova')).toBe('')
  })
})

describe('composerNote', () => {
  it('only shows when comments need approval', () => {
    expect(composerNote('ask', 'nova')).toBe('nova approves comments here.')
    expect(composerNote('yes', 'nova')).toBe('')
    expect(composerNote(undefined, 'nova')).toBe('')
  })
})

describe('closedReason', () => {
  it('explains why the composer is closed', () => {
    expect(closedReason({ locked: true, policy: 'followers' }, 'nova')).toBe('Comments are locked.')
    expect(closedReason({ locked: false, policy: 'mentioned' }, 'nova')).toBe('Only people nova mentions can comment.')
    expect(closedReason({ locked: false, policy: 'circle' }, 'nova')).toBe("Only people in nova's circle can comment.")
    expect(closedReason({ locked: false, policy: 'followers' }, 'nova')).toBe("You can't comment on this post.")
    expect(closedReason(null, 'nova')).toBe('')
  })
})

describe('waitingLabel', () => {
  it('counts waiting comments', () => {
    expect(waitingLabel(1)).toBe('1 comment waiting for you')
    expect(waitingLabel(3)).toBe('3 comments waiting for you')
  })
})
