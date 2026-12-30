import { deleteJson, getJson, postJson, putJson } from '@/lib/http'
import type {
  Collection,
  CollectionItem,
  CollectionSort,
  CollectionSync,
  CollectionVisibility,
  CursorPage,
} from '@/types/pixelfed'

const BASE = '/api/v1.2/collections'

export const MAX_COLLECTIONS_PER_POST = 10

export interface CollectionInput {
  title: string
  description: string | null
  visibility: CollectionVisibility
  sort: CollectionSort
  sensitive: boolean
  status_ids?: string[]
}

export interface StatusCollectionsPage extends CursorPage<Collection> {
  meta: {
    next_cursor: string | null
    status_id: string
    can_collect: boolean
    reason: string | null
  }
}

export interface StatusCollectionsResult {
  status_id: string
  added: string[]
  removed: string[]
  rejected: { collection_id: string; error: string }[]
  collection_ids: string[]
}

export interface AddItemsResult {
  added: string[]
  existing: string[]
  rejected: { status_id: string; error: string }[]
  collection: Collection
}

export interface CollectedByPage extends CursorPage<Collection> {
  meta: {
    next_cursor: string | null
    total: number
  }
}

function query(params: Record<string, string | number | null | undefined>): string {
  const search = new URLSearchParams()
  for (const [key, value] of Object.entries(params)) {
    if (value !== null && value !== undefined && value !== '') {
      search.set(key, String(value))
    }
  }
  const text = search.toString()
  return text ? `?${text}` : ''
}

export function fetchAccountCollections(accountId: string, cursor: string | null): Promise<CursorPage<Collection>> {
  return getJson<CursorPage<Collection>>(`/api/v1.2/accounts/${accountId}/collections${query({ cursor, limit: 18 })}`, {
    skipAuthRedirect: true,
  })
}

export async function fetchSelfCollections(): Promise<Collection[]> {
  const page = await getJson<CursorPage<Collection>>(`${BASE}/self${query({ limit: 40 })}`)
  return page.data
}

export function fetchCollection(id: string): Promise<Collection> {
  return getJson<Collection>(`${BASE}/${id}`, { skipAuthRedirect: true })
}

export function fetchCollectionSync(id: string): Promise<CollectionSync> {
  return getJson<CollectionSync>(`${BASE}/${id}/sync`, { skipAuthRedirect: true })
}

export function fetchCollectionItems(
  id: string,
  sort: CollectionSort | null,
  cursor: string | null,
): Promise<CursorPage<CollectionItem>> {
  return getJson<CursorPage<CollectionItem>>(`${BASE}/${id}/items${query({ sort, cursor, limit: 24 })}`, {
    skipAuthRedirect: true,
  })
}

export function createCollection(input: CollectionInput): Promise<Collection> {
  return postJson<Collection>(BASE, input)
}

export function updateCollection(id: string, input: Partial<CollectionInput>): Promise<Collection> {
  return putJson<Collection>(`${BASE}/${id}`, input)
}

export interface PinResult {
  id: string
  pinned: boolean
  pinned_collections: string[]
}

export function pinCollection(id: string): Promise<PinResult> {
  return postJson<PinResult>(`${BASE}/${id}/pin`, {})
}

export function unpinCollection(id: string): Promise<PinResult> {
  return deleteJson<PinResult>(`${BASE}/${id}/pin`)
}

export function deleteCollection(id: string): Promise<unknown> {
  return deleteJson(`${BASE}/${id}`)
}

export function addCollectionItems(id: string, statusIds: string[]): Promise<AddItemsResult> {
  return postJson<AddItemsResult>(`${BASE}/${id}/items`, { status_ids: statusIds })
}

export function removeCollectionItem(
  id: string,
  statusId: string,
): Promise<{ removed: string; collection: Collection }> {
  return deleteJson(`${BASE}/${id}/items/${statusId}`)
}

export function fetchStatusCollections(statusId: string, cursor: string | null): Promise<StatusCollectionsPage> {
  return getJson<StatusCollectionsPage>(`/api/v1.2/statuses/${statusId}/collections${query({ cursor, limit: 40 })}`)
}

export function updateStatusCollections(
  statusId: string,
  change: { add?: string[]; remove?: string[] },
): Promise<StatusCollectionsResult> {
  return postJson<StatusCollectionsResult>(`/api/v1.2/statuses/${statusId}/collections`, change)
}

export function fetchCollectedBy(statusId: string, cursor: string | null): Promise<CollectedByPage> {
  return getJson<CollectedByPage>(`/api/v1.2/statuses/${statusId}/collected_by${query({ cursor, limit: 20 })}`)
}

export function removeFromCollection(statusId: string, collectionId: string): Promise<unknown> {
  return deleteJson(`/api/v1.2/statuses/${statusId}/collected_by/${collectionId}`)
}

export function removeFromAllCollections(statusId: string): Promise<{ removed: number }> {
  return deleteJson(`/api/v1.2/statuses/${statusId}/collected_by`)
}
