import { useInfiniteQuery, useQuery, useQueryClient, type QueryClient } from '@tanstack/vue-query'
import { computed, toValue, watch, type MaybeRefOrGetter } from 'vue'
import { fetchAccountStatuses, fetchProfile, lookupAccount, type AccountFeed } from '@/api/accounts'
import { keys } from '@/api/keys'
import { settleProfile } from '@/lib/followCounts'
import type { Paginated } from '@/lib/pagination'
import { rememberLayout } from '@/lib/profileLayouts'
import type { ProfilePage, Status } from '@/types/pixelfed'

export function forgetProfilePosts(queryClient: QueryClient, accountIds: string[]) {
  const ids = new Set(accountIds.filter(Boolean))
  if (ids.size === 0) {
    return
  }
  const profiles = {
    queryKey: keys.profiles(),
    predicate: (query: { state: { data: unknown } }) =>
      ids.has((query.state.data as ProfilePage | undefined)?.account.id ?? ''),
  }
  queryClient.removeQueries({ ...profiles, type: 'inactive' })
  void queryClient.invalidateQueries(profiles)
  for (const id of ids) {
    queryClient.removeQueries({ queryKey: keys.accountStatuses(id), type: 'inactive' })
    void queryClient.invalidateQueries({ queryKey: keys.accountStatuses(id) })
  }
}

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
    queryFn: () => fetchProfile(toValue(acct)).then(settleProfile),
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
      rememberLayout(toValue(acct), profile.layout)
      if (profile.portfolio_url !== undefined && !profile.account.acct.includes('@')) {
        queryClient.setQueryData(keys.portfolioLink(profile.account.username), profile.portfolio_url)
      }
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
