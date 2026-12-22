import { describe, expect, it } from 'vitest'
import { closedReason, commentState, composerNote, waitingLabel } from '@/utils/protectedComments'

const NOW = Date.parse('2026-12-22T12:00:00Z')

describe('commentState', () => {
  it('gives each hidden comment a short word and a fuller explanation', () => {
    expect(commentState('pending', 'nova', null, NOW)).toEqual({
      word: 'Waiting',
      icon: 'hourglass-outline',
      title: "Hasn't let your comment in yet",
      sentence: "nova hasn't let your comment in yet",
      summary: 'Waiting for nova. Only you can see this.',
      note: 'Only you can see it until then',
    })
    expect(commentState('declined', 'nova', null, NOW)?.word).toBe('Not let in')
    expect(commentState('declined', 'nova', null, NOW)?.summary).toBe('Not let in by nova. Only you can see this.')
    expect(commentState('removed', 'nova', null, NOW)?.summary).toBe('Removed by nova. Only you can see this.')
  })

  it('says when the owner decided', () => {
    expect(commentState('removed', 'nova', '2026-12-22T09:00:00Z', NOW)?.note).toBe(
      '3 hours ago · only you can see it now',
    )
    expect(commentState('declined', 'nova', '2026-12-22T11:59:50Z', NOW)?.note).toBe('Just now · only you can see it')
    expect(commentState('removed', 'nova', null, NOW)?.note).toBe('Only you can see it now')
  })

  it('names the author when the owner is unknown', () => {
    expect(commentState('removed', null, null, NOW)?.sentence).toBe('The author removed your comment')
    expect(commentState('removed', null, null, NOW)?.summary).toBe('Removed by the author. Only you can see this.')
  })

  it('says nothing for admitted or withdrawn comments', () => {
    expect(commentState(undefined, 'nova')).toBeNull()
    expect(commentState('withdrawn', 'nova')).toBeNull()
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
