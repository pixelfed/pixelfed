import { describe, expect, it } from 'vitest'
import type { Account, Circle, Status } from '@/types/pixelfed'
import {
  audienceHint,
  candidateNote,
  circleAbout,
  circleSubtitle,
  hasNewPosts,
  mergeCircles,
  peopleLabel,
  pickCircle,
  sortCircles,
} from '@/utils/circles'
import { canCollect } from '@/utils/collections'
import { canArchive, canEdit } from '@/utils/statuses'

const nova = { id: '2', username: 'nova', acct: 'nova', avatar: '' } as Account

function circ(overrides: Partial<Circle> = {}): Circle {
  return {
    id: '1',
    name: 'Climbing crew',
    owner: nova,
    members_count: 6,
    avatars: [],
    is_owner: false,
    muted: false,
    local: true,
    last_status_at: null,
    created_at: '2026-12-01T00:00:00Z',
    ...overrides,
  }
}

describe('circle labels', () => {
  it('counts people', () => {
    expect(peopleLabel(1)).toBe('1 person')
    expect(peopleLabel(12)).toBe('12 people')
  })

  it('says whose circle it is', () => {
    expect(circleSubtitle(circ())).toBe('nova · 6 people')
    expect(circleSubtitle(circ({ is_owner: true, members_count: 12 }))).toBe('Yours · 12 people')
    expect(circleSubtitle(circ(), true)).toBe('nova · 6')
  })

  it('explains the circle to the owner and to members', () => {
    expect(circleAbout(circ())).toBe(
      "You're one of 6 people in this circle. Only the circle can like and comment on its posts.",
    )
    expect(circleAbout(circ({ is_owner: true, members_count: 0 }))).toBe(
      "Nobody's in this circle yet. Add people to share with them.",
    )
  })

  it('describes who sees a circle post', () => {
    expect(audienceHint('members', 5, 'pixelfed.social')).toBe('Sent privately to the 5 people in it.')
    expect(audienceHint('members', 0, 'pixelfed.social')).toBe("Nobody's in it yet, so only you will see it.")
    expect(audienceHint('everyone', 5, 'pixelfed.social')).toBe(
      'Anyone on pixelfed.social can see it. Only the circle can like and comment.',
    )
  })

  it('notes why someone cannot be added', () => {
    expect(candidateNote({ acct: 'rina@mastodon.social' }, false)).toBe("Their server doesn't support circles")
    expect(candidateNote({ acct: 'maple' }, false)).toBe("Can't be added")
    expect(candidateNote({ acct: 'ridge@pixey.org' }, true, false)).toBe("Doesn't follow you")
    expect(candidateNote({ acct: 'juno' }, true, true)).toBe('')
  })
})

describe('new posts in a circle', () => {
  const posted = circ({ last_status_at: '2026-12-20T10:00:00Z' })

  it('shows a dot until the circle is seen', () => {
    expect(hasNewPosts(posted, {})).toBe(true)
    expect(hasNewPosts(posted, { 1: '2026-12-20T10:00:00Z' })).toBe(false)
    expect(hasNewPosts(posted, { 1: '2026-12-19T10:00:00Z' })).toBe(true)
  })

  it('never shows a dot on your own or muted circles', () => {
    expect(hasNewPosts({ ...posted, is_owner: true }, {})).toBe(false)
    expect(hasNewPosts({ ...posted, muted: true }, {})).toBe(false)
    expect(hasNewPosts(circ(), {})).toBe(false)
  })
})

describe('ordering circles', () => {
  it('puts recent circles first and muted ones last', () => {
    const quiet = circ({ id: 'a', last_status_at: null })
    const busy = circ({ id: 'b', last_status_at: '2026-12-20T10:00:00Z' })
    const muted = circ({ id: 'c', last_status_at: '2026-12-20T12:00:00Z', muted: true })

    expect(sortCircles([quiet, muted, busy]).map((item) => item.id)).toEqual(['b', 'a', 'c'])
  })

  it('merges your circles with the ones you are in', () => {
    const own = circ({ id: 'a', is_owner: true })
    const joined = circ({ id: 'b' })

    expect(mergeCircles([own], [joined, own]).map((item) => item.id)).toEqual(['a', 'b'])
  })

  it('falls back to the first circle', () => {
    const list = [circ({ id: 'a' }), circ({ id: 'b' })]

    expect(pickCircle(list, 'b')?.id).toBe('b')
    expect(pickCircle(list, 'gone')?.id).toBe('a')
    expect(pickCircle([], 'a')).toBeNull()
  })
})

describe('circle posts', () => {
  const post = {
    id: '9',
    account: { ...nova, id: '7' },
    visibility: 'unlisted',
    local: true,
    pf_type: 'photo',
    media_attachments: [{ id: '1', type: 'image' }],
    circle: { id: '1', name: 'Climbing crew', audience: 'everyone' },
  } as unknown as Status

  it('can be edited but not archived or collected', () => {
    expect(canEdit(post, '7')).toBe(true)
    expect(canEdit(post, '8')).toBe(false)
    expect(canArchive(post, '7')).toBe(false)
    expect(canCollect(post, '7')).toBe(false)
  })
})
