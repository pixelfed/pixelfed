import { keepPreviousData, useInfiniteQuery } from '@tanstack/vue-query'
import { computed, ref, shallowRef, toValue, type MaybeRefOrGetter } from 'vue'
import { fetchRelationships } from '@/api/follows'
import { keys } from '@/api/keys'
import { fetchLikes } from '@/api/statuses'
import { seedFollowState } from '@/composables/useFollow'
import { useSession } from '@/composables/useSession'
import type { Status } from '@/types/pixelfed'

const target = shallowRef<Status | null>(null)
const noun = ref<'post' | 'comment'>('post')

export function useLikesModal() {
  return {
    status: target,
    noun,
    open: (status: Status, kind: 'post' | 'comment' = 'post') => {
      noun.value = kind
      target.value = status.reblog ?? status
    },
    close: () => {
      target.value = null
    },
  }
}

export function useLikes(statusId: MaybeRefOrGetter<string>, query: MaybeRefOrGetter<string>) {
  const { user } = useSession()

  return useInfiniteQuery({
    queryKey: computed(() => keys.likeList(toValue(statusId), toValue(query))),
    queryFn: async ({ pageParam }) => {
      const page = await fetchLikes(toValue(statusId), toValue(query), pageParam)

      if (user.value) {
        const ids = page.data.map((account) => account.id).filter((id) => id !== user.value?.id)
        const relationships = await fetchRelationships(ids).catch(() => [])
        relationships.forEach((relationship) => seedFollowState(relationship.id, relationship))
      }

      return page
    },
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta.next_cursor ?? undefined,
    placeholderData: keepPreviousData,
    staleTime: 0,
  })
}
