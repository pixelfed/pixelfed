import { QueryClient } from '@tanstack/vue-query'
import { AxiosError, AxiosHeaders } from 'axios'
import { afterEach, describe, expect, it } from 'vitest'
import { keys } from '@/api/keys'
import { removeAccountFromTimelines } from '@/composables/useStatusActions'
import type { Status } from '@/types/pixelfed'
import {
  rememberSensitiveProfile,
  sameSensitiveLabels,
  SENSITIVE_SEEN_MS,
  sensitiveLabelText,
  sensitiveProfileSeen,
  sensitiveWall,
} from '@/utils/sensitiveProfile'

function failure(status: number, data: unknown): AxiosError {
  const headers = new AxiosHeaders()
  return new AxiosError('failed', 'ERR', undefined, undefined, {
    status,
    statusText: '',
    headers,
    config: { headers },
    data,
  })
}

function post(id: string, accountId: string, reblogOf?: Status): Status {
  return { id, account: { id: accountId, acct: `a${accountId}` }, reblog: reblogOf ?? null } as unknown as Status
}

afterEach(() => {
  localStorage.clear()
})

describe('sensitiveLabelText', () => {
  it('lists labels in a fixed order with the other note', () => {
    expect(sensitiveLabelText({ labels: ['other', 'nudity', 'violence'], note: 'Medical imagery' })).toEqual([
      'Nudity',
      'Graphic violence',
      'Other: Medical imagery',
    ])
  })

  it('falls back to Other without a note', () => {
    expect(sensitiveLabelText({ labels: ['other'], note: null })).toEqual(['Other'])
    expect(sensitiveLabelText(null)).toEqual([])
  })
})

describe('sameSensitiveLabels', () => {
  it('ignores order', () => {
    expect(sameSensitiveLabels(['sexual', 'nudity'], ['nudity', 'sexual'])).toBe(true)
    expect(sameSensitiveLabels(['sexual'], ['nudity', 'sexual'])).toBe(false)
  })
})

describe('sensitive profile acceptance', () => {
  it('remembers a profile for 24 hours', () => {
    const now = 1_000_000
    expect(sensitiveProfileSeen('7', now)).toBe(false)

    rememberSensitiveProfile('7', now)

    expect(sensitiveProfileSeen('7', now + 1000)).toBe(true)
    expect(sensitiveProfileSeen('8', now + 1000)).toBe(false)
    expect(sensitiveProfileSeen('7', now + SENSITIVE_SEEN_MS + 1)).toBe(false)
  })

  it('drops expired entries when saving', () => {
    rememberSensitiveProfile('1', 0)
    rememberSensitiveProfile('2', SENSITIVE_SEEN_MS + 5)

    expect(Object.keys(JSON.parse(localStorage.getItem('pf:sensitive-profiles:seen') ?? '{}'))).toEqual(['2'])
  })

  it('survives broken storage', () => {
    localStorage.setItem('pf:sensitive-profiles:seen', 'nope')

    expect(sensitiveProfileSeen('1')).toBe(false)
    rememberSensitiveProfile('1')
    expect(sensitiveProfileSeen('1')).toBe(true)
  })
})

describe('sensitiveWall', () => {
  it('reads the login wall', () => {
    const wall = sensitiveWall(
      failure(403, { error: 'sensitive_profile', acct: 'wren', sensitive_profile: { labels: ['nudity'], note: null } }),
    )

    expect(wall).toEqual({ acct: 'wren', labels: { labels: ['nudity'], note: null } })
  })

  it('ignores other errors', () => {
    expect(sensitiveWall(failure(403, { error: 'private' }))).toBeNull()
    expect(sensitiveWall(failure(404, { error: 'sensitive_profile' }))).toBeNull()
    expect(sensitiveWall(new Error('x'))).toBeNull()
  })
})

describe('removeAccountFromTimelines', () => {
  it('drops posts and shares by the account from feeds', () => {
    const client = new QueryClient()
    const original = post('10', '5')
    client.setQueryData(keys.timeline('home'), {
      pages: [{ data: [post('1', '5'), post('2', '6'), post('3', '6', original), post('4', '5', post('11', '6'))] }],
      pageParams: [null],
    })
    client.setQueryData(keys.discoverFeed('trending'), {
      pages: [{ data: [post('20', '5'), post('21', '7')] }],
      pageParams: [null],
    })

    removeAccountFromTimelines(client, '5')

    const home = client.getQueryData<{ pages: { data: Status[] }[] }>(keys.timeline('home'))
    const discover = client.getQueryData<{ pages: { data: Status[] }[] }>(keys.discoverFeed('trending'))
    expect(home?.pages[0]?.data.map((item) => item.id)).toEqual(['2'])
    expect(discover?.pages[0]?.data.map((item) => item.id)).toEqual(['21'])
  })
})
