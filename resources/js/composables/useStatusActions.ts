import { useMutation, useQueryClient, type InfiniteData, type QueryClient, type QueryKey } from '@tanstack/vue-query'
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

export function patchStatus(queryClient: QueryClient, id: string, patch: Patch) {
  const apply = (status: Status): Status => {
    if (status.id === id) {
      return patch(status)
    }
    if (status.reblog?.id === id) {
      return { ...status, reblog: patch(status.reblog) }
    }
    return status
  }

  queryClient.setQueriesData<TimelineData>({ queryKey: keys.timelines() }, (old) => {
    if (!old) {
      return old
    }
    return {
      ...old,
      pages: old.pages.map((page) => ({ ...page, data: page.data.map(apply) })),
    }
  })

  queryClient.setQueriesData<Status>({ queryKey: keys.statuses() }, (old) => (old ? apply(old) : old))

  queryClient.setQueriesData<CommentData>({ queryKey: keys.comments() }, (old) => {
    if (!old) {
      return old
    }
    return {
      ...old,
      pages: old.pages.map((page) => ({ ...page, data: page.data.map(apply) })),
    }
  })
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

function snapshot(queryClient: QueryClient): Snapshot {
  return [
    ...queryClient.getQueriesData({ queryKey: keys.timelines() }),
    ...queryClient.getQueriesData({ queryKey: keys.statuses() }),
    ...queryClient.getQueriesData({ queryKey: keys.comments() }),
  ]
}

function useOptimisticAction(run: (status: Status) => Promise<Status>, patch: Patch, remote?: 'like' | 'share') {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: run,
    onMutate: async (status: Status) => {
      if (!requireSignIn(remote ? { kind: remote, status } : undefined)) {
        throw new Error('Sign in required')
      }
      await Promise.all([
        queryClient.cancelQueries({ queryKey: keys.timelines() }),
        queryClient.cancelQueries({ queryKey: keys.statuses() }),
        queryClient.cancelQueries({ queryKey: keys.comments() }),
      ])
      const previous = snapshot(queryClient)
      patchStatus(queryClient, status.id, patch)
      return { previous }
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
