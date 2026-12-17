import { deleteJson, getJson, postJson, putJson } from '@/lib/http'
import type { CustomFilter, FilterInput } from '@/types/settings'

export function fetchFilters(): Promise<CustomFilter[]> {
  return getJson<CustomFilter[]>('/api/v2/filters')
}

export function createFilter(input: FilterInput): Promise<CustomFilter> {
  return postJson<CustomFilter>('/api/v2/filters', input)
}

export function updateFilter(id: string | number, input: FilterInput): Promise<CustomFilter> {
  return putJson<CustomFilter>(`/api/v2/filters/${id}`, input)
}

export function deleteFilter(id: string | number): Promise<unknown> {
  return deleteJson(`/api/v2/filters/${id}`)
}
