import {
  useMutation,
  useQueryClient,
  type InfiniteData,
  type Query,
  type QueryClient,
  type QueryKey,
} from '@tanstack/vue-query'
import { keys } from '@/api/keys'
import { requireSignIn } from '@/lib/auth'
import {
  bookmark,
  deleteStatus,
  favourite,
  reblog,
  unbookmark,
  unfavourite,
  unreblog,
  type CommentPage,
} from '@/api/statuses'
import { forgetOwnPost } from '@/composables/useOwnPosts'
import { useToast } from '@/composables/useToast'
import type { Paginated } from '@/lib/pagination'
import type { Status } from '@/types/pixelfed'

type TimelineData = InfiniteData<Paginated<Status>, string | null>
type CommentData = InfiniteData<CommentPage, string | null>
type Patch = (status: Status) => Status
type Snapshot = [QueryKey, unknown][]

const MAX_DEPTH = 8

function isPlainObject(value: unknown): value is Record<string, unknown> {
  if (value === null || typeof value !== 'object') {
    return false
  }
  const proto = Object.getPrototypeOf(value)
  return proto === Object.prototype || proto === null
}

function isStatusWithId(value: Record<string, unknown>, id: string): boolean {
  return value.id === id && 'favourites_count' in value && isPlainObject(value.account)
}

function containsStatus(value: unknown, id: string, depth: number): boolean {
  if (depth > MAX_DEPTH) {
    return false
  }
  if (Array.isArray(value)) {
    return value.some((item) => containsStatus(item, id, depth + 1))
  }
  if (!isPlainObject(value)) {
    return false
  }
  return isStatusWithId(value, id) || Object.values(value).some((child) => containsStatus(child, id, depth + 1))
}

function patchTree(value: unknown, id: string, patch: Patch, depth: number): unknown {
  if (depth > MAX_DEPTH) {
    return value
  }
  if (Array.isArray(value)) {
    let changed = false
    const next = value.map((item) => {
      const result = patchTree(item, id, patch, depth + 1)
      changed ||= result !== item
      return result
    })
    return changed ? next : value
  }
  if (!isPlainObject(value)) {
    return value
  }
  let next = value
  for (const [key, child] of Object.entries(value)) {
    const result = patchTree(child, id, patch, depth + 1)
    if (result !== child) {
      next = next === value ? { ...value } : next
      next[key] = result
    }
  }
  return isStatusWithId(next, id) ? patch(next as unknown as Status) : next
}

function cachedQueries(queryClient: QueryClient) {
  const groups = keys.groups()[1]
  return queryClient.getQueryCache().findAll({ queryKey: keys.all, predicate: (query) => query.queryKey[1] !== groups })
}

function patchQueries(queryClient: QueryClient, queries: Query[], id: string, patch: Patch): Snapshot {
  const previous: Snapshot = []
  for (const query of queries) {
    const data = query.state.data
    const next = patchTree(data, id, patch, 0)
    if (next !== data) {
      previous.push([query.queryKey, data])
      queryClient.setQueryData(query.queryKey, next)
    }
  }
  return previous
}

export function patchStatus(queryClient: QueryClient, id: string, patch: Patch): Snapshot {
  return patchQueries(queryClient, cachedQueries(queryClient), id, patch)
}

export function removeStatus(queryClient: QueryClient, status: Status) {
  const keep = (item: Status) => item.id !== status.id && item.reblog?.id !== status.id

  queryClient.setQueriesData<TimelineData>({ queryKey: keys.timelines() }, (old) =>
    old ? { ...old, pages: old.pages.map((page) => ({ ...page, data: page.data.filter(keep) })) } : old,
  )
  queryClient.setQueriesData<CommentData>({ queryKey: keys.comments() }, (old) =>
    old ? { ...old, pages: old.pages.map((page) => ({ ...page, data: page.data.filter(keep) })) } : old,
  )
  queryClient.removeQueries({ queryKey: keys.status(status.id), exact: true })
  queryClient.removeQueries({ queryKey: keys.commentThread(status.id) })

  if (status.in_reply_to_id) {
    patchStatus(queryClient, status.in_reply_to_id, (parent) => ({
      ...parent,
      reply_count: Math.max(0, (parent.reply_count ?? 0) - 1),
    }))
  }

  queryClient.invalidateQueries({ queryKey: keys.accountStatuses(status.account.id) })
  queryClient.invalidateQueries({ queryKey: keys.profiles() })
}

export function removeAccountFromTimelines(queryClient: QueryClient, accountId: string) {
  const keep = (item: Status) => item.account?.id !== accountId && item.reblog?.account?.id !== accountId

  for (const queryKey of [keys.timelines(), keys.discoverFeeds()]) {
    queryClient.setQueriesData<TimelineData>({ queryKey }, (old) =>
      old?.pages
        ? {
            ...old,
            pages: old.pages.map((page) =>
              Array.isArray(page.data) ? { ...page, data: page.data.filter(keep) } : page,
            ),
          }
        : old,
    )
  }
}

export function useDeleteStatus() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: (status: Status) => deleteStatus(status.id),
    onSuccess: (_result, status) => {
      forgetOwnPost(status.id)
      removeStatus(queryClient, status)
      toast.show({ message: status.in_reply_to_id ? 'Comment deleted' : 'Post deleted', icon: 'trash-outline' })
    },
  })
}

function useOptimisticAction(run: (status: Status) => Promise<Status>, patch: Patch, remote?: 'like' | 'share') {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: run,
    onMutate: async (status: Status) => {
      if (!requireSignIn(remote ? { kind: remote, status } : undefined)) {
        throw new Error('Sign in required')
      }
      const queries = cachedQueries(queryClient).filter((query) => containsStatus(query.state.data, status.id, 0))
      await Promise.all(queries.map((query) => queryClient.cancelQueries({ queryKey: query.queryKey, exact: true })))
      return { previous: patchQueries(queryClient, queries, status.id, patch) }
    },
    onError: (_error, _status, context) => {
      context?.previous.forEach(([key, data]) => queryClient.setQueryData(key, data))
    },
  })
}

export function useFavourite() {
  return useOptimisticAction(
    (status) => (status.favourited ? unfavourite(status.id) : favourite(status.id)),
    (status) => ({
      ...status,
      favourited: !status.favourited,
      favourites_count: Math.max(0, status.favourites_count + (status.favourited ? -1 : 1)),
    }),
    'like',
  )
}

export function useReblog() {
  return useOptimisticAction(
    (status) => (status.reblogged ? unreblog(status.id) : reblog(status.id)),
    (status) => ({
      ...status,
      reblogged: !status.reblogged,
      reblogs_count: Math.max(0, status.reblogs_count + (status.reblogged ? -1 : 1)),
    }),
    'share',
  )
}

export function useShareToggle() {
  const share = useReblog()
  const toast = useToast()

  return (status: Status) => {
    const sharing = !status.reblogged

    share.mutate(status, {
      onSuccess: () => {
        if (!sharing) {
          return
        }
        toast.show({
          message: 'Shared to your followers',
          icon: 'sync',
          action: {
            label: 'Undo',
            run: () => share.mutate({ ...status, reblogged: true, reblogs_count: status.reblogs_count + 1 }),
          },
        })
      },
      onError: (error) => {
        if (error instanceof Error && error.message === 'Sign in required') {
          return
        }
        toast.show({ message: sharing ? 'Not shared. Try again.' : 'Share not removed. Try again.' })
      },
    })
  }
}

export function useBookmark() {
  return useOptimisticAction(
    (status) => (status.bookmarked ? unbookmark(status.id) : bookmark(status.id)),
    (status) => ({ ...status, bookmarked: !status.bookmarked }),
  )
}
