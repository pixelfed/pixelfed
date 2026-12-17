import { AxiosError, type AxiosResponse } from 'axios'
import { describe, expect, it } from 'vitest'
import { queryClient, retryQuery } from '@/lib/queryClient'

function httpError(status: number): AxiosError {
  const error = new AxiosError('failed')
  error.response = { status } as AxiosResponse
  return error
}

describe('retryQuery', () => {
  it.each([400, 401, 403, 404, 410, 419, 422, 429])('never retries a %i response', (status) => {
    expect(retryQuery(0, httpError(status))).toBe(false)
  })

  it('retries other HTTP errors up to twice', () => {
    expect(retryQuery(0, httpError(500))).toBe(true)
    expect(retryQuery(1, httpError(503))).toBe(true)
    expect(retryQuery(2, httpError(500))).toBe(false)
  })

  it('retries network errors with no response', () => {
    expect(retryQuery(0, new AxiosError('Network Error'))).toBe(true)
    expect(retryQuery(2, new AxiosError('Network Error'))).toBe(false)
  })

  it('retries plain errors up to twice', () => {
    expect(retryQuery(1, new Error('boom'))).toBe(true)
    expect(retryQuery(2, new Error('boom'))).toBe(false)
  })
})

describe('queryClient defaults', () => {
  it('uses retryQuery for queries and never retries mutations', () => {
    const defaults = queryClient.getDefaultOptions()
    expect(defaults.queries?.retry).toBe(retryQuery)
    expect(defaults.mutations?.retry).toBe(false)
  })
})
