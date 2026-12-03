import { useQuery, useQueryClient, type QueryClient } from '@tanstack/vue-query'
import { computed, onScopeDispose, toValue, watch, type MaybeRefOrGetter } from 'vue'
import { fetchCounts, markNotificationsRead, type UnreadCounts } from '@/api/counts'
import { keys } from '@/api/keys'
import { useSession } from '@/composables/useSession'
import { clearTitleCount, setAppBadge, setTitleCount } from '@/lib/titleBadge'

const POLL_MS = 60_000

let channel: BroadcastChannel | null = null

function sharedChannel(): BroadcastChannel | null {
  if (!channel && typeof BroadcastChannel !== 'undefined') {
    channel = new BroadcastChannel('pf:unread-counts')
  }
  return channel
}

export function useUnreadCounts(enabled: MaybeRefOrGetter<boolean> = true, poll = false) {
  const { user } = useSession()

  return useQuery({
    queryKey: keys.counts(),
    queryFn: fetchCounts,
    enabled: computed(() => !!user.value && toValue(enabled)),
    refetchInterval: poll ? POLL_MS : false,
    refetchOnWindowFocus: true,
    retry: false,
  })
}

export function shareCounts(queryClient: QueryClient, counts: UnreadCounts) {
  queryClient.setQueryData(keys.counts(), counts)
  sharedChannel()?.postMessage(counts)
}

export function patchCounts(queryClient: QueryClient, update: (counts: UnreadCounts) => UnreadCounts) {
  const current = queryClient.getQueryData<UnreadCounts>(keys.counts())
  if (current) {
    shareCounts(queryClient, update(current))
  }
}

export function refreshCounts(queryClient: QueryClient): Promise<void> {
  return queryClient
    .fetchQuery({ queryKey: keys.counts(), queryFn: fetchCounts, staleTime: 0 })
    .then((counts) => shareCounts(queryClient, counts))
    .catch(() => {})
}

export async function readNotifications(queryClient: QueryClient): Promise<number> {
  const before = await queryClient.ensureQueryData({ queryKey: keys.counts(), queryFn: fetchCounts }).catch(() => null)
  await markNotificationsRead()
    .then((counts) => shareCounts(queryClient, counts))
    .catch(() => {})
  return before?.notifications ?? 0
}

export function useUnreadBadges() {
  const queryClient = useQueryClient()
  const counts = useUnreadCounts(true, true)

  const total = computed(() => {
    const data = counts.data.value
    return data ? data.notifications + data.messages.primary : 0
  })

  watch(
    total,
    (value) => {
      setTitleCount(value)
      setAppBadge(value)
    },
    { immediate: true },
  )

  const listen = (event: MessageEvent<UnreadCounts>) => {
    if (typeof event.data?.notifications === 'number') {
      queryClient.setQueryData(keys.counts(), event.data)
    }
  }
  sharedChannel()?.addEventListener('message', listen)

  onScopeDispose(() => {
    sharedChannel()?.removeEventListener('message', listen)
    clearTitleCount()
    setAppBadge(0)
  })

  return counts
}
