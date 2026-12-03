import { useInfiniteQuery, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, watch, type MaybeRefOrGetter } from 'vue'
import { fetchAccountStatuses, fetchProfile, lookupAccount, type AccountFeed } from '@/api/accounts'
import { keys } from '@/api/keys'
import type { Paginated } from '@/lib/pagination'
import type { Status } from '@/types/pixelfed'

export function useAccount(acct: MaybeRefOrGetter<string>) {
  return useQuery({
    queryKey: computed(() => keys.accountLookup(toValue(acct))),
    queryFn: () => lookupAccount(toValue(acct)),
    staleTime: 60_000,
  })
}

export function useProfile(acct: MaybeRefOrGetter<string>) {
  const queryClient = useQueryClient()

  const query = useQuery({
    queryKey: computed(() => keys.profile(toValue(acct))),
    queryFn: () => fetchProfile(toValue(acct)),
    staleTime: 60_000,
  })

  watch(
    () => query.data.value,
    (profile) => {
      if (!profile) {
        return
      }
      const id = profile.account.id
      queryClient.setQueryData(keys.accountLookup(toValue(acct)), profile.account)
      if (profile.relationship) {
        queryClient.setQueryData(keys.relationship(id), profile.relationship)
      }
      const postsKey = [...keys.accountStatuses(id), 'posts']
      if (profile.can_view_posts && !queryClient.getQueryData(postsKey)) {
        queryClient.setQueryData<{ pages: Paginated<Status>[]; pageParams: (string | null)[] }>(postsKey, {
          pages: [{ data: profile.posts, next: null, prev: null }],
          pageParams: [null],
        })
      }
    },
    { immediate: true },
  )

  return query
}

function olderThan(id: string): string {
  try {
    return String(BigInt(id) - 1n)
  } catch {
    return id
  }
}

export function useAccountStatuses(
  id: MaybeRefOrGetter<string | undefined>,
  feed: MaybeRefOrGetter<AccountFeed>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  return useInfiniteQuery({
    queryKey: computed(() => [...keys.accountStatuses(toValue(id) ?? ''), toValue(feed)]),
    queryFn: ({ pageParam }) => fetchAccountStatuses(toValue(id) ?? '', toValue(feed), pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => {
      const last = lastPage.data.at(-1)
      return last ? olderThan(last.id) : null
    },
    enabled: computed(() => !!toValue(id) && toValue(enabled)),
    staleTime: 60_000,
  })
}
