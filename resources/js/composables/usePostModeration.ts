import { useMutation, useQuery, useQueryClient, type InfiniteData, type QueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { actOnPost, fetchPost } from '@/api/admin'
import { keys } from '@/api/keys'
import { patchStatus, removeStatus } from '@/composables/useStatusActions'
import { useToast } from '@/composables/useToast'
import { getErrorMessage } from '@/lib/http'
import type { Paginated } from '@/lib/pagination'
import type { PostAction } from '@/types/admin'
import type { Status } from '@/types/pixelfed'
import type { IconName } from '@/utils/ionicons'

type TimelineData = InfiniteData<Paginated<Status>, string | null>

export type ModerationAction = Exclude<PostAction, 'delete'>

const PUBLIC_FEEDS = ['local', 'public']

const DONE: Record<ModerationAction, { message: string; icon: IconName }> = {
  cw: { message: 'Content warning added', icon: 'eye-off-outline' },
  uncw: { message: 'Content warning removed', icon: 'eye-outline' },
  unlist: { message: 'Removed from public feeds', icon: 'remove-circle-outline' },
}

function moderationPostQuery(id: string) {
  return {
    queryKey: keys.adminPost(id),
    queryFn: () => fetchPost(id),
    staleTime: 30_000,
    retry: false,
  }
}

export function prefetchModerationPost(queryClient: QueryClient, id: string) {
  void queryClient.prefetchQuery(moderationPostQuery(id))
}

export function useModerationPost(id: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.adminPost(toValue(id))),
    queryFn: () => fetchPost(toValue(id)),
    staleTime: 30_000,
    retry: false,
  })
}

function dropFromPublicFeeds(queryClient: QueryClient, id: string) {
  const keep = (item: Status) => item.id !== id && item.reblog?.id !== id
  for (const feed of PUBLIC_FEEDS) {
    queryClient.setQueryData<TimelineData>(keys.timeline(feed), (old) =>
      old ? { ...old, pages: old.pages.map((page) => ({ ...page, data: page.data.filter(keep) })) } : old,
    )
  }
}

export function useModeratePost() {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: ({ status, action }: { status: Status; action: PostAction }) => actOnPost(status.id, action),
    onSuccess: (result, { status, action }) => {
      void queryClient.invalidateQueries({ queryKey: keys.adminPosts(), refetchType: 'none' })
      if ('deleted' in result || action === 'delete') {
        queryClient.removeQueries({ queryKey: keys.adminPost(status.id) })
        removeStatus(queryClient, status)
        toast.show({ message: 'Post deleted', icon: 'trash-outline' })
        return
      }
      queryClient.setQueryData(keys.adminPost(status.id), result)
      patchStatus(queryClient, status.id, (item) => ({
        ...item,
        sensitive: result.sensitive,
        visibility: result.visibility,
      }))
      if (action === 'unlist') {
        dropFromPublicFeeds(queryClient, status.id)
      }
      toast.show(DONE[action])
    },
    onError: (error, { action }) => {
      if (action !== 'delete') {
        toast.show({ message: getErrorMessage(error, 'That did not work. Try again.') })
      }
    },
  })
}
