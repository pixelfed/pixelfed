import { hashKey, useQueryClient } from '@tanstack/vue-query'
import { onScopeDispose } from 'vue'
import { keys } from '@/api/keys'
import { syncAdminRefresh } from '@/composables/useAdminRefresh'

type SharedName = 'counts' | 'overview'

interface SharedResult {
  name: SharedName
  data: unknown
  updatedAt: number
}

const CHANNEL = 'pf:admin'

const SHARED = {
  counts: keys.adminCounts(),
  overview: keys.adminOverview(),
} satisfies Record<SharedName, readonly unknown[]>

function queryKeyFor(name: unknown) {
  return name === 'counts' || name === 'overview' ? SHARED[name] : null
}

function sharedName(queryHash: string): SharedName | null {
  if (queryHash === hashKey(SHARED.counts)) {
    return 'counts'
  }
  if (queryHash === hashKey(SHARED.overview)) {
    return 'overview'
  }
  return null
}

/**
 * Keeps open admin tabs in step. When one tab fetches the sidebar counts or the Overview numbers, the other tabs
 * get the same result, so handling something in one tab clears its badge everywhere without extra requests.
 * Refresh choices made in another tab are picked up too.
 */
export function useAdminTabSync() {
  const queryClient = useQueryClient()

  window.addEventListener('storage', syncAdminRefresh)
  onScopeDispose(() => window.removeEventListener('storage', syncAdminRefresh))

  if (typeof BroadcastChannel === 'undefined') {
    return
  }

  const channel = new BroadcastChannel(CHANNEL)

  const unsubscribe = queryClient.getQueryCache().subscribe((event) => {
    if (event.type !== 'updated' || event.action.type !== 'success' || event.action.manual) {
      return
    }
    const name = sharedName(event.query.queryHash)
    if (!name || event.query.state.data === undefined) {
      return
    }
    const message: SharedResult = { name, data: event.query.state.data, updatedAt: event.query.state.dataUpdatedAt }
    try {
      channel.postMessage(message)
    } catch {}
  })

  channel.onmessage = (event: MessageEvent<Partial<SharedResult> | null>) => {
    const queryKey = queryKeyFor(event.data?.name)
    const updatedAt = event.data?.updatedAt
    if (!queryKey || event.data?.data == null || typeof updatedAt !== 'number') {
      return
    }
    if ((queryClient.getQueryState(queryKey)?.dataUpdatedAt ?? 0) >= updatedAt) {
      return
    }
    queryClient.setQueryData(queryKey, event.data.data, { updatedAt })
  }

  onScopeDispose(() => {
    unsubscribe()
    channel.close()
  })
}
