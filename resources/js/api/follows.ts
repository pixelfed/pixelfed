import { getJson } from '@/lib/http'
import { getPaginated, type Paginated } from '@/lib/pagination'
import type { Account, Relationship } from '@/types/pixelfed'

export type FollowListKind = 'followers' | 'following'

export function fetchFollowList(
  accountId: string,
  kind: FollowListKind,
  pageUrl: string | null,
): Promise<Paginated<Account>> {
  return getPaginated<Account>(pageUrl ?? `/api/v1/accounts/${accountId}/${kind}?_pe=1&limit=40`, {
    skipAuthRedirect: true,
  })
}

const RELATIONSHIPS_PER_REQUEST = 20
const RELATIONSHIP_BATCH_WAIT = 10

interface RelationshipWaiter {
  resolve: (relationship: Relationship | null) => void
  reject: (reason: unknown) => void
}

const relationshipQueue = new Map<string, RelationshipWaiter[]>()
let relationshipTimer: ReturnType<typeof setTimeout> | undefined

export async function fetchRelationships(ids: string[]): Promise<Relationship[]> {
  const unique = [...new Set(ids)]
  const chunks: string[][] = []
  for (let index = 0; index < unique.length; index += RELATIONSHIPS_PER_REQUEST) {
    chunks.push(unique.slice(index, index + RELATIONSHIPS_PER_REQUEST))
  }
  const pages = await Promise.all(
    chunks.map((chunk) => {
      const query = chunk.map((id) => `id[]=${encodeURIComponent(id)}`).join('&')
      return getJson<Relationship[]>(`/api/v1/accounts/relationships?${query}`)
    }),
  )
  return pages.flat()
}

function flushRelationships() {
  relationshipTimer = undefined
  const batch = new Map(relationshipQueue)
  relationshipQueue.clear()
  fetchRelationships([...batch.keys()]).then(
    (list) => {
      const found = new Map(list.map((relationship) => [String(relationship.id), relationship]))
      batch.forEach((waiters, id) => waiters.forEach((waiter) => waiter.resolve(found.get(id) ?? null)))
    },
    (error: unknown) => batch.forEach((waiters) => waiters.forEach((waiter) => waiter.reject(error))),
  )
}

export function loadRelationship(id: string): Promise<Relationship | null> {
  return new Promise((resolve, reject) => {
    relationshipQueue.set(id, [...(relationshipQueue.get(id) ?? []), { resolve, reject }])
    relationshipTimer ??= setTimeout(flushRelationships, RELATIONSHIP_BATCH_WAIT)
  })
}
