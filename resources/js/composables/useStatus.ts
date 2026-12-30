import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type InfiniteData } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import {
  fetchComments,
  fetchStatus,
  postReply,
  type CommentPage,
  type CommentSort,
  type ReplyInput,
} from '@/api/statuses'
import { useQuietLanguage } from '@/composables/usePostLanguage'
import { patchStatus } from '@/composables/useStatusActions'
import type { Paginated } from '@/lib/pagination'
import type { Status } from '@/types/pixelfed'

type TimelineData = InfiniteData<Paginated<Status>, string | null>
type CommentData = InfiniteData<CommentPage, string | null>

export function useStatus(id: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean> = true) {
  const queryClient = useQueryClient()

  function cached(): Status | undefined {
    const target = toValue(id)
    for (const [, data] of queryClient.getQueriesData<TimelineData>({ queryKey: keys.timelines() })) {
      for (const page of data?.pages ?? []) {
        for (const item of page.data) {
          const status = item.reblog ?? item
          if (status.id === target) {
            return status
          }
        }
      }
    }
    return undefined
  }

  return useQuery({
    queryKey: computed(() => keys.status(toValue(id))),
    queryFn: () => fetchStatus(toValue(id)),
    initialData: cached,
    initialDataUpdatedAt: 0,
    staleTime: 30_000,
    enabled: computed(() => toValue(enabled)),
  })
}

export function uniqueStatuses(list: Status[]): Status[] {
  const seen = new Set<string>()
  return list.filter((item) => {
    const key = item.reblog?.id ?? item.id
    if (seen.has(key)) {
      return false
    }
    seen.add(key)
    return true
  })
}

export function useComments(
  id: MaybeRefOrGetter<string>,
  sort: MaybeRefOrGetter<CommentSort> = 'oldest',
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  const query = useInfiniteQuery({
    queryKey: computed(() => keys.commentList(toValue(id), toValue(sort))),
    queryFn: ({ pageParam }) => fetchComments(toValue(id), toValue(sort), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor,
    enabled: computed(() => toValue(enabled)),
    staleTime: 30_000,
  })

  const items = computed(() => uniqueStatuses(query.data.value?.pages.flatMap((page) => page.data) ?? []))

  return { query, items }
}

export function useReply(postId: MaybeRefOrGetter<string>, awaitsApproval: MaybeRefOrGetter<boolean> = false) {
  const queryClient = useQueryClient()
  const quietLanguage = useQuietLanguage()

  return useMutation({
    mutationFn: async ({ parentId, input }: { parentId: string; input: ReplyInput }) => {
      const created = await postReply(parentId, {
        ...input,
        language: input.language ?? (await quietLanguage(input.status)),
      })
      return toValue(awaitsApproval) ? { ...created, approval: 'pending' as const } : created
    },
    onSuccess: (reply, { parentId }) => {
      const topLevel = parentId === toValue(postId)

      queryClient.setQueriesData<CommentData>({ queryKey: keys.commentThread(parentId) }, (old) => {
        if (!old || old.pages.length === 0) {
          return old
        }
        const pages = [...old.pages]
        const index = topLevel ? 0 : pages.length - 1
        const page = pages[index]
        pages[index] = { ...page, data: topLevel ? [reply, ...page.data] : [...page.data, reply] }
        return { ...old, pages }
      })

      if (!reply.comment_state) {
        patchStatus(queryClient, parentId, (status) => ({ ...status, reply_count: (status.reply_count ?? 0) + 1 }))
      }
    },
  })
}
