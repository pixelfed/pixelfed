import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fetchRelationships, loadRelationship } from '@/api/follows'
import { getJson } from '@/lib/http'

vi.mock('@/lib/http', () => ({
  getJson: vi.fn(),
}))

const mockedGet = vi.mocked(getJson)

function idsOf(url: string): string[] {
  return [...new URL(url, 'http://local.test').searchParams.getAll('id[]')]
}

function relationship(id: string) {
  return { id, following: id === '2', followed_by: false, requested: false }
}

beforeEach(() => {
  mockedGet.mockImplementation(async (url: string) => idsOf(url).map(relationship))
})

afterEach(() => {
  mockedGet.mockReset()
})

describe('loadRelationship', () => {
  it('batches lookups made together into one request', async () => {
    const [one, two, again] = await Promise.all([loadRelationship('1'), loadRelationship('2'), loadRelationship('1')])

    expect(mockedGet).toHaveBeenCalledTimes(1)
    expect(idsOf(String(mockedGet.mock.calls[0][0]))).toEqual(['1', '2'])
    expect(one?.following).toBe(false)
    expect(two?.following).toBe(true)
    expect(again).toEqual(one)
  })

  it('resolves null for an account the server left out', async () => {
    mockedGet.mockResolvedValueOnce([])

    await expect(loadRelationship('9')).resolves.toBeNull()
  })

  it('rejects every waiter when the request fails', async () => {
    mockedGet.mockRejectedValueOnce(new Error('offline'))

    const results = await Promise.allSettled([loadRelationship('3'), loadRelationship('4')])

    expect(results.map((result) => result.status)).toEqual(['rejected', 'rejected'])
  })
})

describe('fetchRelationships', () => {
  it('splits large lists into requests of 20', async () => {
    const ids = Array.from({ length: 45 }, (_, index) => String(index + 1))

    const list = await fetchRelationships([...ids, '1'])

    expect(mockedGet).toHaveBeenCalledTimes(3)
    expect(mockedGet.mock.calls.map(([url]) => idsOf(String(url)).length)).toEqual([20, 20, 5])
    expect(list).toHaveLength(45)
  })

  it('skips the request for an empty list', async () => {
    await expect(fetchRelationships([])).resolves.toEqual([])
    expect(mockedGet).not.toHaveBeenCalled()
  })
})
