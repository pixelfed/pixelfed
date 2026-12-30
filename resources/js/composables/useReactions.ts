import { keepPreviousData, useInfiniteQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref, shallowRef, toValue, type MaybeRefOrGetter } from 'vue'
import { fetchRelationships } from '@/api/follows'
import { keys } from '@/api/keys'
import { fetchQuotes, fetchReactions, type ReactionKind } from '@/api/statuses'
import { rememberRelationships } from '@/composables/useFollow'
import { useSession } from '@/composables/useSession'
import type { Status } from '@/types/pixelfed'

const target = shallowRef<Status | null>(null)
const kind = ref<ReactionKind>('likes')
const noun = ref<'post' | 'comment'>('post')

export function useReactionsModal() {
  return {
    status: target,
    kind,
    noun,
    open: (status: Status, which: ReactionKind = 'likes', what: 'post' | 'comment' = 'post') => {
      kind.value = which
      noun.value = what
      target.value = status.reblog ?? status
    },
    close: () => {
      target.value = null
    },
  }
}

export function useQuotes(statusId: MaybeRefOrGetter<string>, enabled: MaybeRefOrGetter<boolean>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.quotes(toValue(statusId))),
    queryFn: ({ pageParam }) => fetchQuotes(toValue(statusId), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor ?? undefined,
    enabled: computed(() => toValue(enabled) && !!toValue(statusId)),
    staleTime: 0,
  })
}

export function useReactions(
  statusId: MaybeRefOrGetter<string>,
  which: MaybeRefOrGetter<ReactionKind>,
  query: MaybeRefOrGetter<string>,
) {
  const { user } = useSession()
  const queryClient = useQueryClient()

  return useInfiniteQuery({
    queryKey: computed(() => keys.reactionList(toValue(statusId), toValue(which), toValue(query))),
    queryFn: async ({ pageParam }) => {
      const page = await fetchReactions(toValue(statusId), toValue(which), toValue(query), pageParam)

      if (user.value) {
        const ids = page.data.map((account) => account.id).filter((id) => id !== user.value?.id)
        const relationships = await fetchRelationships(ids).catch(() => [])
        rememberRelationships(queryClient, relationships)
      }

      return page
    },
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor ?? undefined,
    placeholderData: keepPreviousData,
    staleTime: 0,
  })
}
