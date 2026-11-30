import { useQuery } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { fetchPortfolioLink } from '@/api/portfolio'
import type { Account } from '@/types/pixelfed'

export function usePortfolioLink(account: MaybeRefOrGetter<Account | null | undefined>) {
  const username = computed(() => {
    const value = toValue(account)
    return value && !value.acct.includes('@') ? value.username : ''
  })

  return useQuery({
    queryKey: computed(() => keys.portfolioLink(username.value)),
    queryFn: () =>
      fetchPortfolioLink(username.value)
        .then((res) => res.url)
        .catch(() => null),
    enabled: computed(() => !!username.value),
    staleTime: 10 * 60_000,
    retry: false,
  })
}
